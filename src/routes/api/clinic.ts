import { createFileRoute } from "@tanstack/react-router";
import { z } from "zod";
import { getSql } from "@/lib/db";
import { getSessionUser } from "@/lib/auth/verify.server";

const WORKSPACE_ID = "meba-default";

const ALLOWED_ROLES = [
  "Practice owner",
  "Front desk",
  "Dentist",
  "Dental hygienist",
] as const;

type ClinicRole = (typeof ALLOWED_ROLES)[number];

const OWNER_ONLY_SCOPES = new Set(["settings", "budgets", "delete-goal", "team"]);
const FINANCIAL_SCOPES = new Set(["accounting", "billing", "inventory", "expense", "goal"]);
const FINANCE_ROLES = new Set<ClinicRole>(["Practice owner", "Front desk"]);

const clinicSyncSchema = z.object({
  scope: z.string().max(60).optional().default("general"),
  actorName: z.string().min(1).max(120),
  actorRole: z.enum(ALLOWED_ROLES),
  state: z.object({
    patients: z.array(z.record(z.string(), z.unknown())).max(10000),
    appointments: z.array(z.record(z.string(), z.unknown())).max(20000),
    invoices: z.array(z.record(z.string(), z.unknown())).max(20000),
    payments: z.array(z.record(z.string(), z.unknown())).max(30000),
    paymentReversals: z.array(z.record(z.string(), z.unknown())).max(10000),
    billingAudit: z.array(z.record(z.string(), z.unknown())).max(20000),
    inventory: z.array(z.record(z.string(), z.unknown())).max(5000),
    suppliers: z.array(z.record(z.string(), z.unknown())).max(2000),
    purchases: z.array(z.record(z.string(), z.unknown())).max(10000),
    inventoryHistory: z.array(z.record(z.string(), z.unknown())).max(30000),
    patientCharts: z.record(z.string(), z.record(z.string(), z.unknown())),
    clinicalNotes: z.array(z.record(z.string(), z.unknown())).max(30000),
    imaging: z.array(z.record(z.string(), z.unknown())).max(20000),
    prescriptions: z.array(z.record(z.string(), z.unknown())).max(20000),
    staff: z.array(z.record(z.string(), z.unknown())).max(500),
    treatmentPlans: z.array(z.record(z.string(), z.unknown())).max(20000),
    communications: z.array(z.record(z.string(), z.unknown())).max(20000),
    accountingExpenses: z.array(z.record(z.string(), z.unknown())).max(10000),
    accountingGoals: z.array(z.record(z.string(), z.unknown())).max(1000),
    accountingGoalEntries: z.array(z.record(z.string(), z.unknown())).max(20000),
    accountingBudgets: z.record(z.string(), z.number().nonnegative().max(10_000_000)),
    accountingSettings: z.object({
      openingCash: z.number().min(-10_000_000).max(100_000_000),
      openingBank: z.number().min(-10_000_000).max(100_000_000),
      taxReserveRate: z.number().min(0).max(100),
      commissionRate: z.number().min(0).max(100),
    }),
    accountingAudit: z.array(z.record(z.string(), z.unknown())).max(10000),
    accountingOperatorId: z.string().min(1).max(120),
  }),
  profile: z.object({
    name: z.string().min(1).max(120),
    email: z.string().max(254),
    phone: z.string().max(40).optional().default(""),
    photo: z.string().max(2_000_000).optional().default(""),
  }).optional(),
  preferences: z.object({
    billingReminders: z.boolean(),
    appointmentReminders: z.boolean(),
    weeklySummary: z.boolean(),
  }).optional(),
});

export const Route = createFileRoute("/api/clinic")({
  server: {
    handlers: {
      GET: async () => {
        try {
          const sql = await getSql();
          const rows = await sql<{
            state_json: unknown;
            profile_json: unknown;
            preferences_json: unknown;
            updated_by: string;
            updated_by_role: string;
            updated_at: string;
          }>`
            SELECT state_json, profile_json, preferences_json, updated_by, updated_by_role, updated_at::text
            FROM clinic_workspace_state
            WHERE workspace_id = ${WORKSPACE_ID}
            LIMIT 1
          `;
          if (!rows.length) {
            return Response.json({ ok: true, state: null, profile: null, preferences: null });
          }
          const row = rows[0];
          return Response.json({
            ok: true,
            state: row.state_json,
            profile: row.profile_json,
            preferences: row.preferences_json,
            updatedBy: row.updated_by,
            updatedByRole: row.updated_by_role,
            updatedAt: row.updated_at,
          });
        } catch (err) {
          console.error("[api/clinic] GET failed:", err);
          return Response.json(
            { ok: false, error: "Could not load clinic workspace from database." },
            { status: 500 },
          );
        }
      },
      POST: async ({ request }) => {
        try {
          const body = await request.json();
          const parsed = clinicSyncSchema.safeParse(body);
          if (!parsed.success) {
            return Response.json(
              { ok: false, error: "Invalid clinic workspace payload." },
              { status: 400 },
            );
          }

          const { scope, actorName, actorRole, state, profile, preferences } = parsed.data;
          const sessionUser = await getSessionUser().catch(() => null);
          const effectiveActor = sessionUser?.email
            ? `${actorName} (${sessionUser.email})`
            : actorName;

          if (OWNER_ONLY_SCOPES.has(scope) && actorRole !== "Practice owner") {
            return Response.json(
              {
                ok: false,
                error: "Only a Practice owner can update team access, budgets, balances, or delete goals.",
              },
              { status: 403 },
            );
          }

          if (FINANCIAL_SCOPES.has(scope) && !FINANCE_ROLES.has(actorRole)) {
            return Response.json(
              {
                ok: false,
                error: `${actorRole} access is read-only for financial and inventory changes.`,
              },
              { status: 403 },
            );
          }

          const sql = await getSql();
          await sql`
            INSERT INTO clinic_workspace_state (
              workspace_id, state_json, profile_json, preferences_json, updated_by, updated_by_role, updated_at
            )
            VALUES (
              ${WORKSPACE_ID},
              ${JSON.stringify(state)}::jsonb,
              ${JSON.stringify(profile || {})}::jsonb,
              ${JSON.stringify(preferences || {})}::jsonb,
              ${effectiveActor},
              ${actorRole},
              now()
            )
            ON CONFLICT (workspace_id) DO UPDATE SET
              state_json = EXCLUDED.state_json,
              profile_json = CASE
                WHEN ${profile !== undefined} THEN EXCLUDED.profile_json
                ELSE clinic_workspace_state.profile_json
              END,
              preferences_json = CASE
                WHEN ${preferences !== undefined} THEN EXCLUDED.preferences_json
                ELSE clinic_workspace_state.preferences_json
              END,
              updated_by = EXCLUDED.updated_by,
              updated_by_role = EXCLUDED.updated_by_role,
              updated_at = now()
          `;

          return Response.json({
            ok: true,
            updatedBy: effectiveActor,
            updatedByRole: actorRole,
            updatedAt: new Date().toISOString(),
          });
        } catch (err) {
          console.error("[api/clinic] POST failed:", err);
          return Response.json(
            { ok: false, error: "Could not save clinic workspace to database." },
            { status: 500 },
          );
        }
      },
    },
  },
});
