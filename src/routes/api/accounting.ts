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

const OWNER_ONLY_SCOPES = new Set(["settings", "budgets", "delete-goal"]);
const WRITE_ROLES = new Set<ClinicRole>(["Practice owner", "Front desk"]);

const receiptMetaSchema = z.object({
  id: z.string().min(1).max(120),
  name: z.string().min(1).max(200),
  mime: z.string().max(120).optional().default("application/octet-stream"),
  size: z.number().nonnegative().max(25_000_000).optional().default(0),
  uploadedAt: z.string().max(40).optional(),
});

const expenseSchema = z.object({
  id: z.string().min(1).max(120),
  title: z.string().min(1).max(200),
  category: z.string().min(1).max(80),
  vendor: z.string().max(160).optional().default(""),
  date: z.string().min(4).max(20),
  dueDate: z.string().max(20).optional().default(""),
  amount: z.number().nonnegative().max(10_000_000),
  status: z.enum(["Paid", "Pending", "Scheduled"]),
  method: z.string().max(60).optional().default("Bank transfer"),
  recurring: z.string().max(40).optional().default("One-time"),
  notes: z.string().max(1000).optional().default(""),
  receipts: z.array(receiptMetaSchema).max(20).optional().default([]),
  createdBy: z.string().max(120).optional(),
  createdByRole: z.string().max(60).optional(),
});

const goalSchema = z.object({
  id: z.string().min(1).max(120),
  name: z.string().min(1).max(200),
  type: z.string().min(1).max(80),
  targetAmount: z.number().positive().max(100_000_000),
  openingAmount: z.number().nonnegative().max(100_000_000).optional().default(0),
  monthlyTarget: z.number().nonnegative().max(10_000_000).optional().default(0),
  interestRate: z.number().nonnegative().max(100).optional().default(0),
  dueDate: z.string().max(20).optional().default(""),
  status: z.enum(["Active", "Paused"]),
  notes: z.string().max(1000).optional().default(""),
});

const goalEntrySchema = z.object({
  id: z.string().min(1).max(120),
  goalId: z.string().min(1).max(120),
  entryType: z.enum(["contribution", "withdrawal"]).optional().default("contribution"),
  date: z.string().min(4).max(20),
  amount: z.number().positive().max(100_000_000),
  principalAmount: z.number().nonnegative().max(100_000_000).optional(),
  interestAmount: z.number().nonnegative().max(100_000_000).optional(),
  method: z.string().max(60).optional().default("Bank transfer"),
  note: z.string().max(500).optional().default(""),
  actorName: z.string().max(120).optional(),
  actorRole: z.string().max(60).optional(),
});

const auditSchema = z.object({
  id: z.string().min(1).max(120),
  date: z.string().min(4).max(20),
  action: z.string().min(1).max(120),
  recordType: z.string().min(1).max(60),
  recordId: z.string().max(120).optional().default(""),
  details: z.string().max(1000),
  actorName: z.string().max(120).optional().default("Dr. Mebalarisha H Paswet"),
  actorRole: z.string().max(60).optional().default("Practice owner"),
});

const settingsSchema = z.object({
  openingCash: z.number().min(-10_000_000).max(100_000_000),
  openingBank: z.number().min(-10_000_000).max(100_000_000),
  taxReserveRate: z.number().min(0).max(100),
  commissionRate: z.number().min(0).max(100),
});

const syncPayloadSchema = z.object({
  scope: z.string().max(60).optional().default("general"),
  actorName: z.string().min(1).max(120),
  actorRole: z.enum(ALLOWED_ROLES),
  state: z.object({
    accountingExpenses: z.array(expenseSchema).max(5000),
    accountingGoals: z.array(goalSchema).max(500),
    accountingGoalEntries: z.array(goalEntrySchema).max(10000),
    accountingBudgets: z.record(z.string(), z.number().nonnegative().max(10_000_000)),
    accountingSettings: settingsSchema,
    accountingAudit: z.array(auditSchema).max(5000),
  }),
});

export const Route = createFileRoute("/api/accounting")({
  server: {
    handlers: {
      GET: async () => {
        try {
          const sql = await getSql();
          const rows = await sql<{
            state_json: unknown;
            updated_by: string;
            updated_by_role: string;
            updated_at: string;
          }>`
            SELECT state_json, updated_by, updated_by_role, updated_at::text
            FROM clinic_accounting_state
            WHERE workspace_id = ${WORKSPACE_ID}
            LIMIT 1
          `;
          if (!rows.length) {
            return Response.json({ ok: true, state: null });
          }
          const row = rows[0];
          return Response.json({
            ok: true,
            state: row.state_json,
            updatedBy: row.updated_by,
            updatedByRole: row.updated_by_role,
            updatedAt: row.updated_at,
          });
        } catch (err) {
          console.error("[api/accounting] GET failed:", err);
          return Response.json(
            { ok: false, error: "Could not load accounting data from database." },
            { status: 500 },
          );
        }
      },
      POST: async ({ request }) => {
        try {
          const body = await request.json();
          const parsed = syncPayloadSchema.safeParse(body);
          if (!parsed.success) {
            return Response.json(
              { ok: false, error: "Invalid accounting payload." },
              { status: 400 },
            );
          }

          const { scope, actorName, actorRole, state } = parsed.data;
          const sessionUser = await getSessionUser().catch(() => null);
          const effectiveActor = sessionUser?.email
            ? `${actorName} (${sessionUser.email})`
            : actorName;

          if (!WRITE_ROLES.has(actorRole)) {
            return Response.json(
              {
                ok: false,
                error: `${actorRole} access is read-only for accounting changes.`,
              },
              { status: 403 },
            );
          }

          if (OWNER_ONLY_SCOPES.has(scope) && actorRole !== "Practice owner") {
            return Response.json(
              {
                ok: false,
                error: "Only a Practice owner can update budgets, balances, or delete goals.",
              },
              { status: 403 },
            );
          }

          const sql = await getSql();
          await sql`
            INSERT INTO clinic_accounting_state (
              workspace_id, state_json, updated_by, updated_by_role, updated_at
            )
            VALUES (
              ${WORKSPACE_ID}, ${JSON.stringify(state)}::jsonb, ${effectiveActor}, ${actorRole}, now()
            )
            ON CONFLICT (workspace_id) DO UPDATE SET
              state_json = EXCLUDED.state_json,
              updated_by = EXCLUDED.updated_by,
              updated_by_role = EXCLUDED.updated_by_role,
              updated_at = now()
          `;

          const latestAudits = state.accountingAudit.slice(0, 15);
          for (const entry of latestAudits) {
            await sql`
              INSERT INTO clinic_accounting_audit (
                id, workspace_id, occurred_on, action, record_type, record_id, details, actor_name, actor_role
              )
              VALUES (
                ${entry.id}, ${WORKSPACE_ID}, ${entry.date}, ${entry.action}, ${entry.recordType},
                ${entry.recordId || ""}, ${entry.details}, ${entry.actorName || effectiveActor},
                ${entry.actorRole || actorRole}
              )
              ON CONFLICT (id) DO NOTHING
            `;
          }

          return Response.json({
            ok: true,
            updatedBy: effectiveActor,
            updatedByRole: actorRole,
            updatedAt: new Date().toISOString(),
          });
        } catch (err) {
          console.error("[api/accounting] POST failed:", err);
          return Response.json(
            { ok: false, error: "Could not save accounting data to database." },
            { status: 500 },
          );
        }
      },
    },
  },
});
