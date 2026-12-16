-- Full clinic workspace state and uploaded file storage schema.
-- Compatible with both Postgres (Neon) and embedded PGLite.

CREATE TABLE IF NOT EXISTS clinic_workspace_state (
  workspace_id TEXT PRIMARY KEY,
  state_json JSONB NOT NULL,
  profile_json JSONB NOT NULL DEFAULT '{}'::jsonb,
  preferences_json JSONB NOT NULL DEFAULT '{}'::jsonb,
  updated_by TEXT NOT NULL,
  updated_by_role TEXT NOT NULL,
  updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS clinic_files (
  id TEXT PRIMARY KEY,
  workspace_id TEXT NOT NULL,
  category TEXT NOT NULL,
  file_name TEXT NOT NULL,
  mime_type TEXT NOT NULL,
  file_size INTEGER NOT NULL,
  data_base64 TEXT NOT NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS clinic_files_ws_idx
  ON clinic_files (workspace_id, category, created_at DESC);
