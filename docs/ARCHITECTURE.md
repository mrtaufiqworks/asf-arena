# ASF ARENA — Architecture

## 1. Context

```mermaid
flowchart LR
  P[Public visitors] -->|HTTPS| W
  C[Captains] -->|HTTPS| W
  PL[Players<br/>no account] -->|QR check-in, invitation link,<br/>certificate OTP| W
  M[Marshals<br/>phone at pitch] -->|HTTPS + offline queue| W
  A[Admins / Super Admin<br/>password + TOTP MFA] -->|HTTPS| W
  subgraph Namecheap cPanel
    W[public_html/index.php<br/>front controller] --> APP[ASF ARENA app<br/>outside public_html]
    APP --> DB[(MySQL<br/>operational data)]
    APP --> ST[storage/<br/>keys, logs, backups, outbox]
    CRON[cPanel cron<br/>scripts/cron.php] --> APP
  end
  APP -->|AES-256-GCM cells| GS[(Google Sheets<br/>Private Vault)]
  APP -->|encrypted files| GD[(Google Drive<br/>documents)]
  APP -->|SMTP TLS| MAIL[cPanel mail]
  APP -->|VAPID, empty payload| PUSH[Browser push services]
```

## 2. Layers

| Layer | Location | Notes |
|---|---|---|
| Front controller | `public/index.php` | Only PHP file in the web root. Finds the app folder outside `public_html`. |
| Kernel & routing | `app/Core/Kernel.php`, `Router.php`, `routes/web.php` | Session, locale, maintenance mode, Origin + CSRF checks, middleware (`auth`, `role:`, `perm:`, `stepup`, `throttle:`, `module:`), security headers. Deny-by-default. |
| Controllers | `app/Controllers` | Thin: validate input (`Validator`), call services, render views or JSON. |
| Services | `app/Services` | All business rules (registration, eligibility, payments, matches, substitutions, discipline, competition, awards…). Transactions and row locks live here. `Policy` performs object-level authorisation (IDOR protection). |
| Security | `app/Security` | `Keyring` (versioned keys), `Crypto` (AES-256-GCM envelopes, HMAC fingerprints), `Password` (Argon2id), `Totp`, `RateLimiter`, `UploadGuard`, `SecurityHeaders`. |
| Integrations | `app/Integrations` | Google OAuth/service account, Sheets vault, Drive store, SMTP mailer, Web Push, outbound HTTP allowlist. Local drivers exist for Testing. |
| Views | `resources/views` | Escaped by default (`e()`), no inline scripts/styles (CSP). |
| Assets | `public/assets` | `app.css`, `app.js`, page scripts (`live.js`, `marshal.js`, `checkin.js`, `qr.js`, `captain.js`, `marshal-checkin.js`), icon sprite, vendored QR library. |
| Jobs | `scripts/cron.php` → `JobService` | Outbox sync, e-mail/push delivery, reminders, retention, daily backup, cleanup, overdue payments. `flock` prevents overlap. |

## 3. Data split (privacy by design)

| Data | Where | Protection |
|---|---|---|
| Names, schools, teams, jerseys, events, scores, statistics, audit trail | MySQL | Access via RBAC; audit hash chain |
| MyKad, phone, e-mail, SPM index number, emergency contact, health declaration/notes, manager phone | Google Sheets Private Vault | Each cell encrypted with AES-256-GCM (AAD = collection + record ref + column) before it leaves the server; Google only sees ciphertext |
| MyKad lookup | MySQL `identities.mykad_fp` | HMAC-SHA256 fingerprint with a secret key (no raw MyKad) |
| E-mail lookup for sign-in | MySQL `users.email_lookup` | HMAC; masked hint for display |
| Documents (SPM certificate, photos, MyKad copy, payment evidence, protest evidence) | Google Drive | Re-encoded (images), validated (PDF), then encrypted ("ASFD1" blob) before upload; app-only `drive.file` scope; never shared publicly |
| Approved public images (team logo, player photo for public profile, branding) | `public_html/media` | Only re-encoded JPG/PNG with random names; PHP execution disabled in that folder |
| Keys | `storage/keys/keyring.json` (outside web root, mode 600) | Separate rings for data (`enc`), documents (`doc`), fingerprints (`fp`) plus e-mail, IP, device, backup and token keys |

### Transactional outbox
Writes to the Vault/Drive go through `integration_outbox` inside the same MySQL transaction as the business change. A registration stays `pending_sync` until its vault/document jobs succeed; approval is blocked until then (`RegistrationTest::testApprovalRefusedWhileVaultSyncPending`). If Google is unavailable, captains can still submit; jobs retry with back-off and Admins see the queue in *System → Jobs*.

## 4. Key flows

### Registration
Captain signs up (e-mail verification + Admin approval) → submits team **with** payment evidence (deposit RM900 or full RM1,800, both configurable) → Admin verifies payment (ledger entry + PDF receipt) and approves the team (slot allocation; waitlist when full) → players are added by the Captain or through single-use invitation links → Admin verifies each player (eligibility engine: exact birth year, Alumni/Import, max 5 imports, school rules, blacklist, duplicates) → Captain confirms the final squad (11–25) → Admin approves and locks it. Later changes go through amendment requests.

### Daily check-in
Marshal opens a session for a venue → a QR token (HMAC-signed, rotates every 10 s) is displayed → player scans → the phone asks for location immediately → server checks distance ≤ 300 m → MyKad entry within 60 s → server matches the HMAC fingerprint to an approved squad → one check-in per player and per device per day; no IP limit. Manual check-in by staff requires a reason and is audited.

### Match console
Server-authoritative: the clock is derived from `period_started_ms` and accumulated elapsed time, never trusted from the browser. Marshal prepares kits, enters line-ups (9–11 + GK), the Captain (or a teammate in front of the Marshal, with a reason) confirms, kick-off is allowed only when both are confirmed. Events, substitutions and shoot-out kicks carry a `client_op_id`; the browser queues them in `localStorage` while offline and replays them; the server applies each at most once. Scores are derived from events, so voiding an event recalculates everything. After full time both Captains confirm (or dispute) and the result is finalized; standings, statistics, suspensions and brackets are rebuilt deterministically.

### Live public data
`/api/public/live` and `/api/public/match/{id}` return PII-free snapshots with ETags and short caching. Browsers poll every 5–8 s and tick the clock locally between polls (no WebSockets needed on shared hosting).

## 5. Environments
Testing and Production are separated by `.env`: different databases, keyrings, Google Sheet and Drive folder, storage paths and URLs. `APP_ENV=testing` enables the Testing reset (also guarded by `TESTING_DB_GUARD` and Super Admin step-up). The mail driver must be SMTP in Production; local vault/document drivers are refused in Production unless explicitly overridden.

## 6. Offline & degraded operation
* Marshal console: offline queue with idempotent replay; sync indicator; controls that change match state (kick-off, periods) require connectivity so that the server clock stays authoritative.
* Check-in requires connectivity (location and identity must be verified server-side). The fallback is manual check-in by staff with a reason.
* Google outage: submissions continue (outbox), approvals wait for sync, health page shows the backlog.
* Printable team sheets and match sheets (PDF) allow a paper fallback.

## 7. Scalability notes
Pages are server-rendered and light; public live endpoints are stateless (no session), cacheable for 5 s and served with ETags so most polls return 304. Heavy work (e-mail, push, Google sync, backups) runs in cron, not in requests. Capacity on the actual Namecheap plan has **not** been measured; see the test report.
