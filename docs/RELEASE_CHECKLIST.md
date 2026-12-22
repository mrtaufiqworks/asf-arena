# ASF ARENA — Release Checklist

Tick each item in **Testing** first, then in **Production**. Record who checked and when.

## A. Build
- [ ] `php tests/run.php` passes (all suites) on the release package; `tests/results/latest.json` archived.
- [ ] `php scripts/build-lang.php` run after any text change; translation tests pass.
- [ ] Package does not contain `.env`, keyrings, `storage/private/*`, backups, logs or real data.

## B. Hosting & configuration
- [ ] PHP ≥ 8.1 with required extensions; `display_errors=Off`.
- [ ] Application outside `public_html`; only `public/` contents in the web root; `.htaccess` files present.
- [ ] `.env` from the right template; `APP_ENV`, `APP_URL`, DB, SMTP, Google values correct; mode 600.
- [ ] Keyring generated **per environment**, mode 600, backed up offline (2 copies) — restore drill done.
- [ ] `php scripts/migrate.php` applied; *System → Health*: no errors.
- [ ] AutoSSL valid; HTTP → HTTPS redirect works; HSTS enabled in Production.
- [ ] SPF/DKIM configured; test e-mail received (not in spam).
- [ ] Google connected; `php scripts/google-setup.php --check` OK; a test player registration syncs (no item stuck in *Jobs*).
- [ ] Cron every minute; *Jobs* shows recent successful runs; daily backup present and verified.
- [ ] Testing site password-protected and not indexed.

## C. Accounts & access
- [ ] First Super Admin created via `bootstrap-admin.php`; MFA enrolled; recovery codes stored.
- [ ] Second Super Admin (backup person) created and MFA enrolled.
- [ ] Admin and Marshal accounts invited; permissions reviewed; unused accounts suspended.
- [ ] Google account protected by 2-Step Verification; Sheet/folder not shared.

## D. Tournament setup
- [ ] Edition, categories (birth years), groups, venues (coordinates & radius verified on site), fields.
- [ ] Rules reviewed: fees, deposit, protest fee, durations, shoot-out kicks, check-in radius.
- [ ] *Policies to review* acknowledged (see ASSUMPTIONS_REGISTER.md).
- [ ] Registration windows and balance deadline set; bank details and payment QR uploaded.
- [ ] Public pages (About, Rules, FAQ, Contact, Privacy notice, Terms) written in BM and EN.
- [ ] Privacy notice reviewed against PDPA 2010 obligations by the organisers.

## E. Dry run (Testing, synthetic data)
- [ ] Captain sign-up → approval → team + payment → players (incl. invitation link) → squad lock.
- [ ] Check-in with real phones at the venue (inside and outside the radius; second player on the same phone refused).
- [ ] Full match on a phone: line-ups, goals, cards, both substitution types, interruption, offline mode (airplane mode) and resync, shoot-out, captain confirmations, finalize.
- [ ] Standings, knockout generation, awards, certificates, reports (PDF/Excel/CSV), receipts.
- [ ] Push notifications on Android Chrome and iOS Safari (home-screen app) if used.
- [ ] Load rehearsal: several staff and phones polling live pages simultaneously; hosting resource usage checked in cPanel.
- [ ] Testing data reset works; Production unaffected.

## F. Go-live
- [ ] Maintenance mode off; modules enabled as planned.
- [ ] Backup taken immediately before opening registration.
- [ ] Contact person on duty for each tournament day; printed match sheets available as fallback.
- [ ] After the event: archive edition, publish awards/certificates, confirm 180-day document deletion schedule.
