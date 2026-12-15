-- Clinic accounting & financial controls schema.
-- Compatible with both Postgres (Neon) and embedded PGLite.

CREATE TABLE IF NOT EXISTS clinic_accounting_state (
  workspace_id TEXT PRIMARY KEY,
  state_json JSONB NOT NULL,
  updated_by TEXT NOT NULL,
  updated_by_role TEXT NOT NULL,
  updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS clinic_accounting_audit (
  id TEXT PRIMARY KEY,
  workspace_id TEXT NOT NULL,
  occurred_on TEXT NOT NULL,
  action TEXT NOT NULL,
  record_type TEXT NOT NULL,
  record_id TEXT NOT NULL,
  details TEXT NOT NULL,
  actor_name TEXT NOT NULL,
  actor_role TEXT NOT NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS clinic_accounting_audit_ws_idx
  ON clinic_accounting_audit (workspace_id, occurred_on DESC, created_at DESC);
