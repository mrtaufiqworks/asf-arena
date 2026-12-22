# ASF ARENA — Threat Model

Method: STRIDE per asset and trust boundary. This is the developer's own analysis, not an independent assessment. Residual risks are stated plainly; nothing here means the system is "100% secure".

## Assets
1. Players' and captains' private data: MyKad, phone, e-mail, SPM index number, emergency contact, health declaration (vault).
2. Identity documents and payment evidence (Drive).
3. Match integrity: line-ups, events, results, standings, discipline.
4. Money records: ledger, receipts, fines, refunds.
5. Admin accounts and permissions; encryption keys; Google credentials; backups.
6. Availability on tournament days (check-in, console, live scores).

## Trust boundaries
Internet ↔ web server · web server ↔ MySQL · web server ↔ Google APIs · web server ↔ SMTP/push · cPanel file system (`public_html` vs application folder) · staff device (Marshal phone with offline queue).

## Threats and controls

| # | STRIDE | Threat | Controls in this build | Residual risk / organiser action |
|---|---|---|---|---|
| T1 | S | Credential stuffing / brute force on sign-in | Argon2id; per-IP and per-account rate limits; progressive account lock; generic errors; dummy hash for unknown accounts | Captains choose passwords; encourage long passphrases |
| T2 | S | Admin account takeover | TOTP MFA mandatory for Admin/Super Admin; recovery codes (hashed, single use); step-up re-authentication for sensitive actions; session revocation; audit | Protect the authenticator device; review audit log |
| T3 | S | Session hijacking / fixation | HttpOnly, Secure, SameSite=Lax cookie; session ID regenerated on login; DB-stored hashed session IDs; idle (30 min) and absolute (12 h) expiry; HSTS in production | Shared/public computers: users must sign out |
| T4 | T | CSRF | Synchronizer token on every state change + Origin/Referer check; JSON API requires `X-CSRF-Token` | — |
| T5 | T | XSS | Contextual escaping by default; strict CSP without `unsafe-inline`; no inline handlers; uploaded SVG/HTML refused | Admin-entered page text is escaped (no rich HTML by design) |
| T6 | T/E | SQL injection | Prepared statements only; identifiers validated (`DB::ident`) | — |
| T7 | E | Broken access control / IDOR | Deny-by-default route middleware; per-object `Policy` checks (captain ↔ own team; marshal ↔ assigned match); permission overrides; automated tests | New routes must keep the pattern (unit test fails if a route lacks guards) |
| T8 | I | Private data exposure in MySQL dumps, logs or backups | Private fields never in MySQL; HMAC fingerprints for lookups; logs and audit reasons scrubbed of MyKad/e-mail patterns; backups encrypted with a separate key | Keyring must be backed up separately and never with backups |
| T9 | I | Google account compromise | Vault cells and documents encrypted before upload (Google stores ciphertext); `drive.file` scope; no public links | Enable 2-Step Verification on the Google account; restrict sharing of the Sheet/folder |
| T10 | I | Marshal over-exposure | Marshal views show name, photo, jersey, eligibility only; document access requires `document.view_confidential` + step-up and is audited | — |
| T11 | T | Malicious uploads (web shells, polyglots, PDF JavaScript, zip bombs) | Extension allowlist + MIME sniffing + magic bytes; double extensions rejected; images re-encoded (metadata and appended payloads removed); PDFs with JavaScript/launch actions rejected; size limits; random storage names; PHP disabled in `/media`; documents encrypted at rest | No antivirus engine on shared hosting unless ClamAV is available (`CLAMSCAN_PATH`) |
| T12 | T | Check-in fraud (proxy check-in, screenshot sharing, GPS spoofing) | QR rotates every 10 s with HMAC signature; 60-second window; location ≤ 300 m with accuracy limit; one device per day; generic failure messages; manual check-in audited | GPS can be spoofed on rooted phones; Marshals verify faces against photos |
| T13 | T | Match result manipulation | Server-authoritative clock and state machine; score derived from events; voids/corrections need reasons; captain confirmations; finalize/reopen audited; deterministic recalculation | Marshal devices must stay with authorised staff |
| T14 | R | Repudiation of admin actions | Append-only audit log with SHA-256 hash chain and verification tool; reasons mandatory for sensitive actions | Database administrators could still delete rows; export audit logs periodically |
| T15 | D | Traffic spikes / abusive polling | Stateless cacheable public API with ETag; rate limits per IP; heavy work in cron | Shared hosting limits (entry processes, CPU) — monitor on D-Day |
| T16 | D | Google/SMTP outage | Transactional outbox with retries; approvals wait; health page | Plan a manual fallback (paper sheets) |
| T17 | I | Secrets in the web root or repository | App outside `public_html`; `.htaccess` deny rules; `.gitignore`; keygen refuses keyring inside web root; health check warns | Follow the deployment guide exactly |
| T18 | T | Spreadsheet formula injection in exports | All string cells prefixed when starting with `= + - @ TAB CR` | — |
| T19 | S | Phishing via notification content | E-mails/push carry no personal data; push payload empty; links point to the app domain | Communicate the official domain to participants |
| T20 | E | Testing data reset used in production | Requires `APP_ENV=testing`, `TESTING_DB_GUARD`, Super Admin, step-up and a typed confirmation | Keep Testing and Production in different databases/folders |
| T21 | I | Enumeration of players / accounts | Generic messages for sign-up, password reset, certificate OTP and check-in failures | — |
| T22 | T | Replay of offline console commands | `client_op_id` unique per match; server ignores duplicates | — |

## Out of scope / not addressed by code
Physical security of staff devices; hosting provider security; DNS/registrar security; denial-of-service at network level; social engineering of organisers.
