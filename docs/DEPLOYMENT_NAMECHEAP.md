# ASF ARENA — Deployment Guide (Namecheap shared hosting / cPanel)

Domain: **fiestav1.my** (Production). Suggested Testing host: **testing.fiestav1.my** (assumption AS-15). Time zone for display: Asia/Kuala_Lumpur (the server and database store UTC).

> This guide has not yet been executed on the actual Namecheap account. Follow it on **Testing first**, then repeat for Production. Keep a copy of every secret in a password manager.

## 0. Requirements check (cPanel → *Select PHP Version*)
* PHP **8.1 or newer** (8.2/8.3 recommended).
* Extensions enabled: `pdo_mysql`, `openssl`, `mbstring`, `gd`, `fileinfo`, `zip`, `curl`, `json`, `intl` (optional), `sodium` (optional).
* PHP options: `display_errors = Off`, `upload_max_filesize = 12M`, `post_max_size = 64M`, `memory_limit ≥ 256M`, `max_execution_time ≥ 60`.
* Argon2id support (`password_hash` with `PASSWORD_ARGON2ID`) — *System → Health* will confirm after installation.

## 1. Folder layout
```
/home/CPUSER/
├── asf_arena/                ← whole repository EXCEPT the contents of public/
│   ├── app/ bootstrap/ database/ docs/ resources/ routes/ scripts/ storage/ tests/
│   ├── .env                  ← chmod 600
│   └── storage/keys/keyring.json   ← chmod 600 (created by keygen)
└── public_html/              ← contents of public/  (index.php, .htaccess, assets/, media/, manifest, service-worker.js, robots.txt)
```
For Testing use `/home/CPUSER/asf_arena_testing/` and the sub-domain document root (e.g. `/home/CPUSER/testing.fiestav1.my/`). `public/index.php` finds the application automatically when it is in `../asf_arena`; otherwise set `ASF_APP_ROOT` (cPanel → *Environment Variables* is not available on all plans — instead edit the `$appRoot` line at the top of `index.php`).

## 2. Upload
1. cPanel → *File Manager* → upload `ASF_ARENA_COMPLETE_SYSTEM.zip` to `/home/CPUSER/` and extract.
2. Move/rename the extracted folder to `asf_arena`.
3. Move **the contents** of `asf_arena/public/` into `public_html/` (keep `.htaccess` files — enable *Show Hidden Files*).
4. Delete `asf_arena/public/` afterwards (optional) — nothing else in `asf_arena` must be web-reachable. The root `.htaccess` (`Require all denied`) is a safety net.
5. Permissions: folders 755, files 644, `asf_arena/storage` and sub-folders 700, `.env` and keys 600, `public_html/media` 755.

## 3. Database
1. cPanel → *MySQL Databases*: create `CPUSER_asf_prod` and a user `CPUSER_asfprod` with a long random password; add the user to the database with **ALL PRIVILEGES on that database only**.
2. (Testing) repeat with `CPUSER_asf_test` / `CPUSER_asftest` and a **different** password.
3. Character set utf8mb4 is set by the schema.

## 4. Configuration
1. Copy `.env.production.example` → `/home/CPUSER/asf_arena/.env` and edit values (paths with your cPanel user name, DB credentials, SMTP).
2. `chmod 600 .env`.
3. cPanel → *Terminal* (or SSH):
```bash
cd ~/asf_arena
php scripts/keygen.php            # creates storage/keys/keyring.json (0600) — BACK IT UP OFFLINE NOW
php scripts/keygen.php --vapid    # optional: Web Push keys; copy the printed lines into .env
php scripts/migrate.php           # creates tables, seeds permissions
php scripts/bootstrap-admin.php --name="NAMA PENUH" --email=admin@fiestav1.my
```
If *Terminal* is disabled on the plan, ask Namecheap support to enable SSH, or run the same commands through temporary cron jobs (one at a time) and delete them afterwards.

4. Open the printed one-time link (valid 30 minutes) → set password → sign in → enrol MFA with an authenticator app → store the recovery codes safely.

## 5. HTTPS
* cPanel → *SSL/TLS Status* → run AutoSSL for `fiestav1.my`, `www.fiestav1.my` (and `testing.fiestav1.my`).
* The `.htaccess` redirects HTTP → HTTPS. After confirming every page loads over HTTPS, keep `HSTS_ENABLED=1` in Production.

## 6. E-mail
* cPanel → *Email Accounts*: create `no-reply@fiestav1.my`.
* Use the SMTP host/port shown in *Connect Devices* (usually `mail.fiestav1.my`, port 465 SSL) in `.env`.
* Add SPF/DKIM (cPanel → *Email Deliverability*) so verification e-mails are not marked as spam.
* Test: *Admin → Users → create Marshal* sends an invitation e-mail.

## 7. Google Sheets vault & Google Drive documents (free tier)
1. Sign in to a dedicated Google account for ASF (enable **2-Step Verification**).
2. <https://console.cloud.google.com> → new project "ASF ARENA" → *APIs & Services → Library*: enable **Google Sheets API** and **Google Drive API**.
3. *OAuth consent screen*: User type External, app name "ASF ARENA", add the ASF Google account as a test user (publishing to production is optional; refresh tokens of apps in "Testing" status can expire after 7 days — publish the app to avoid this).
4. *Credentials → Create OAuth client ID → Web application*. Authorised redirect URI: `https://fiestav1.my/admin/system/google/callback` (Testing: `https://testing.fiestav1.my/admin/system/google/callback`).
5. Put the client ID/secret into `.env` (`GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_AUTH_MODE=oauth`).
6. Sign in as Super Admin → *System → Connect Google account* → approve with the ASF Google account. The refresh token is stored encrypted in `storage/keys/`.
7. Run `php scripts/google-setup.php` → it creates the vault spreadsheet and the documents folder **owned by that account** and prints two IDs. Put them in `.env` (`GOOGLE_SHEETS_VAULT_ID`, `GOOGLE_DRIVE_FOLDER_ID`), then run `php scripts/google-setup.php` again to create the tabs and `php scripts/google-setup.php --check` to verify.
8. Do not edit or share the spreadsheet/folder. Their content is ciphertext and is only readable with the keyring.
Quotas: Sheets API allows 300 read and 300 write requests per minute per project; the outbox batches and retries, which is sufficient for 32 teams × 25 players. Drive storage counts against the account's free 15 GB.

Alternative: service account (`GOOGLE_AUTH_MODE=service_account`, `GOOGLE_SA_FILE` outside the web root, chmod 600). Note that service accounts have no Drive storage quota of their own on free accounts; OAuth with the ASF account is recommended.

## 8. Cron (cPanel → *Cron Jobs*)
```
* * * * *  /usr/local/bin/php /home/CPUSER/asf_arena/scripts/cron.php >/dev/null 2>&1
```
(Use the PHP path shown in cPanel; for ea-php: `/opt/cpanel/ea-php83/root/usr/bin/php`.) The job runner uses a lock file, so overlapping runs are skipped. It syncs the vault/Drive outbox, sends e-mails/push, sends reminders, enforces retention, creates the daily encrypted backup and cleans expired sessions.

## 9. Testing environment specifics
* Separate DB, `.env`, keyring, Google project resources (or `VAULT_DRIVER=local`, `DOCUMENT_DRIVER=local`), and `MAIL_DRIVER=file`.
* Password-protect the Testing document root (cPanel → *Directory Privacy*) and keep `robots.txt` disallowing everything there.
* Seed synthetic data: `php scripts/seed-testing.php --teams=16 --fixtures`.
* *Admin → System → Reset Testing data* wipes operational data (Testing only, Super Admin + step-up + typed confirmation).

## 10. Backups & restore
* Automatic: daily encrypted backup in `storage/backups/` (kept 30 days by default; download from *System → Backups* and store off-site).
* Manual: `php scripts/backup.php`.
* Restore drill (Testing): `php scripts/restore.php --file=NAME --confirm="RESTORE NAME"`. Production restores additionally require `--force-production`.
* The keyring is **not** in the backup. Without it, backups and vault data cannot be decrypted.
* Also enable cPanel *JetBackup*/*Backup* if the plan offers it (it complements, not replaces, the application backups).

## 11. Go-live
Work through `RELEASE_CHECKLIST.md`. On tournament days keep *System → Health* and *System → Jobs* open on an Admin laptop.

## 12. Updating the application
1. Enable *Maintenance mode* (System → Settings).
2. `php scripts/backup.php`.
3. Upload new files (do not overwrite `.env`, `storage/`, `public_html/media/`).
4. `php scripts/migrate.php`.
5. Check *System → Health*, then disable maintenance mode.

## Troubleshooting
| Symptom | Check |
|---|---|
| Blank page / 500 | `storage/logs/app-*.log`; PHP version/extensions; `.env` path; keyring permissions |
| "Keyring not found" | `KEYRING_PATH` in `.env`; file mode 600 and owned by the cPanel user |
| Styles missing | `public_html/assets` uploaded; `.htaccess` present; `PUBLIC_PATH` correct |
| Uploads fail | `upload_max_filesize`/`post_max_size`; `storage/private` writable |
| E-mails not arriving | SMTP credentials; SPF/DKIM; *System → Jobs → delivery queue* |
| Players stuck "Processing" | Google connection; *System → Jobs → integration queue*; run `php scripts/cron.php --only=outbox` |
| Check-in says outside area | Venue coordinates and radius in *Directory → Venues*; player's GPS enabled |
