import { createFileRoute } from "@tanstack/react-router";
import { z } from "zod";
import { getSql } from "@/lib/db";

const WORKSPACE_ID = "meba-default";

const ALLOWED_MIME_TYPES = new Set([
  "image/png",
  "image/jpeg",
  "image/jpg",
  "image/webp",
  "image/gif",
  "application/pdf",
  "application/dicom",
  "application/octet-stream",
]);

const uploadFileSchema = z.object({
  id: z.string().min(1).max(120).regex(/^[a-zA-Z0-9_-]+$/),
  category: z.enum(["receipt", "imaging"]),
  name: z.string().min(1).max(200),
  mime: z.string().min(1).max(120),
  size: z.number().int().nonnegative().max(15 * 1024 * 1024),
  dataBase64: z.string().min(1).max(22 * 1024 * 1024),
});

const uploadBatchSchema = z.object({
  files: z.array(uploadFileSchema).min(1).max(20),
});

const deleteFilesSchema = z.object({
  ids: z.array(z.string().min(1).max(120).regex(/^[a-zA-Z0-9_-]+$/)).min(1).max(50),
});

export const Route = createFileRoute("/api/files")({
  server: {
    handlers: {
      GET: async ({ request }) => {
        try {
          const url = new URL(request.url);
          const id = url.searchParams.get("id") || "";
          if (!id || !/^[a-zA-Z0-9_-]+$/.test(id)) {
            return Response.json({ ok: false, error: "Invalid file ID." }, { status: 400 });
          }

          const sql = await getSql();
          const rows = await sql<{
            file_name: string;
            mime_type: string;
            data_base64: string;
          }>`
            SELECT file_name, mime_type, data_base64
            FROM clinic_files
            WHERE id = ${id} AND workspace_id = ${WORKSPACE_ID}
            LIMIT 1
          `;

          if (!rows.length) {
            return Response.json({ ok: false, error: "File not found." }, { status: 404 });
          }

          const row = rows[0];
          const bytes = Buffer.from(row.data_base64, "base64");
          const safeMime = ALLOWED_MIME_TYPES.has(row.mime_type)
            ? row.mime_type
            : "application/octet-stream";
          const safeFileName = row.file_name.replace(/["\\\r\n]/g, "_");
          const download = url.searchParams.get("download") === "1";

          return new Response(bytes, {
            status: 200,
            headers: {
              "content-type": safeMime,
              "content-length": String(bytes.byteLength),
              "x-content-type-options": "nosniff",
              "content-disposition": `${download ? "attachment" : "inline"}; filename="${safeFileName}"`,
            },
          });
        } catch (err) {
          console.error("[api/files] GET failed:", err);
          return Response.json({ ok: false, error: "Could not read file." }, { status: 500 });
        }
      },
      POST: async ({ request }) => {
        try {
          const body = await request.json();
          const parsed = uploadBatchSchema.safeParse(body);
          if (!parsed.success) {
            return Response.json({ ok: false, error: "Invalid file payload." }, { status: 400 });
          }

          const sql = await getSql();
          for (const file of parsed.data.files) {
            const normalizedMime = file.mime.toLowerCase();
            if (!ALLOWED_MIME_TYPES.has(normalizedMime)) {
              return Response.json(
                { ok: false, error: `Unsupported file type: ${file.mime}` },
                { status: 400 },
              );
            }
            await sql`
              INSERT INTO clinic_files (
                id, workspace_id, category, file_name, mime_type, file_size, data_base64
              )
              VALUES (
                ${file.id}, ${WORKSPACE_ID}, ${file.category}, ${file.name}, ${normalizedMime}, ${file.size}, ${file.dataBase64}
              )
              ON CONFLICT (id) DO NOTHING
            `;
          }

          return Response.json({ ok: true, count: parsed.data.files.length });
        } catch (err) {
          console.error("[api/files] POST failed:", err);
          return Response.json({ ok: false, error: "Could not store uploaded files." }, { status: 500 });
        }
      },
      DELETE: async ({ request }) => {
        try {
          const body = await request.json();
          const parsed = deleteFilesSchema.safeParse(body);
          if (!parsed.success) {
            return Response.json({ ok: false, error: "Invalid file delete request." }, { status: 400 });
          }

          const sql = await getSql();
          for (const id of parsed.data.ids) {
            await sql`
              DELETE FROM clinic_files
              WHERE id = ${id} AND workspace_id = ${WORKSPACE_ID}
            `;
          }

          return Response.json({ ok: true });
        } catch (err) {
          console.error("[api/files] DELETE failed:", err);
          return Response.json({ ok: false, error: "Could not delete files." }, { status: 500 });
        }
      },
    },
  },
});
