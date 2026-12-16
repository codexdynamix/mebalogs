# Meba Dental Clinic — Hostinger Shared Hosting (PHP + MySQLi)

This folder contains the complete, self-contained PHP 8.1+ and MySQL/MariaDB (`mysqli`) deployment package ready for Hostinger shared hosting (`public_html`).

## Included Structure
- `database/schema.sql` — MySQL 8 / MariaDB 10.6+ InnoDB schema (`clinic_users`, `clinic_workspace_state`, `clinic_accounting_state`, `clinic_accounting_audit`, `clinic_files`).
- `public_html/` — Upload the contents of this directory to your Hostinger domain root (`public_html/`) or a subfolder (for example `public_html/clinic/`):
  - `index.php` — Setup status check, first-run Practice owner registration, session login gate, and authenticated clinic app shell.
  - `includes/bootstrap.php` — `mysqli` database connector (works with or without `mysqlnd`), automatic schema verification, session cookies, and CSRF/origin enforcement.
  - `api/auth.php` — First-run owner account setup, login, session verification, and sign-out (`password_hash` / `password_verify` + strict PHP session cookies + CSRF validation).
  - `api/clinic.php` — Full clinic workspace persistence (`patients`, `appointments`, `invoices`, `payments`, `inventory`, `accounting`, `staff`, `profile`, `preferences`) with role-based access enforcement.
  - `api/accounting.php` — Accounting & monthly audit ledger sync.
  - `api/files.php` — Receipt & dental imaging upload/download/delete stored in `.htaccess`-protected `storage/uploads/` with MySQL metadata (`mysqli`), MIME allowlist (blocking SVG/HTML/PHP), and `X-Content-Type-Options: nosniff`.
  - `.htaccess` — Clean `/api/*` routing and direct-access protection for `config.php`, `includes/`, `storage/`, and SQL files.
  - `config.example.php` — Template for your Hostinger MySQL credentials.

## Deploy to Hostinger in 5 Steps
1. **Refresh the Hostinger assets** (whenever frontend files change):
   ```bash
   npm run build:hostinger
   ```
2. **Create a MySQL database in Hostinger hPanel**:
   Open **Databases → Management**, create a MySQL database and user, and note your database name (for example `u123456789_meba`), username, password, and host (`localhost` on Hostinger).
3. **Import the schema** *(optional — tables also auto-create on first request)*:
   Open **phpMyAdmin** in Hostinger hPanel, select your database, and import `hostinger/database/schema.sql`.
4. **Configure `config.php`**:
   Copy `hostinger/public_html/config.example.php` to `hostinger/public_html/config.php` and fill in `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS`.
5. **Upload to Hostinger**:
   Upload everything inside `hostinger/public_html/` (including hidden `.htaccess` files!) into `public_html/` via Hostinger File Manager or SFTP, then open your domain in a browser to create your **Practice owner** login.
