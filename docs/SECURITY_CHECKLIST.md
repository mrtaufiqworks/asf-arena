# ASF ARENA — Security Checklist

Legend: ✅ **Verified by automated test** (named) · ☑️ **Implemented, checked by code review / manual run only** · 🔶 **Organiser action at deployment** · ❌ **Not done**

No independent security audit or penetration test has been performed. A professional assessment is recommended before collecting real personal data.

## Authentication & sessions
| Control | Status | Evidence |
|---|---|---|
| Passwords hashed with Argon2id; strength policy (≥12 chars, common/weak rejected) | ✅ | CoreUnitTest::testPasswordHashingIsArgon2idAndPolicyEnforced |
| Generic sign-in errors; lockout after repeated failures | ✅ | SecurityTest::testLoginErrorsAreGenericAndAccountLocks |
| Rate limiting (per IP / per account / per route) | ✅ | SecurityTest::testRateLimiterWindow; route `throttle:` middleware |
| TOTP MFA (RFC 6238) mandatory for Admin/Super Admin; replay of a used code refused | ✅ | CoreUnitTest::testTotpRfc6238VectorsAndReplayProtection; SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; HttpEndToEndTest (enrolment) |
| Step-up re-authentication for sensitive actions | ✅ | SecurityTest::testStepUpRequiredForSensitiveRoute |
| No default/admin password; first Super Admin via one-time CLI invite link | ✅ | HttpEndToEndTest (invite single-use) |
| Session cookie HttpOnly + SameSite=Lax (+ Secure in production) | ✅ | HttpEndToEndTest (cookie flags) |
| Session regeneration on sign-in, idle/absolute timeout, revoke other sessions, sign-out invalidates | ☑️ / ✅ | HttpEndToEndTest (logout) |
| E-mail verification and password-reset tokens: random, hashed at rest, single use, expiring | ☑️ | AuthService::issueEmailToken / consume |

## Authorisation
| Control | Status | Evidence |
|---|---|---|
| Deny-by-default; every non-public route has `auth` + role/permission | ✅ | CoreUnitTest::testEveryRouteHasAHandlerAndNonPublicRoutesAreGuarded |
| Role separation (Captain/Marshal/Admin) | ✅ | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles |
| Per-user permission overrides (deny wins) | ✅ | SecurityTest::testPermissionOverrideDenyBeatsRoleDefault |
| Object-level checks (IDOR) for captains and marshals | ✅ | SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor; testUnassignedMarshalCannotOperateMatch |
| Marshals see only name/photo/jersey/eligibility | ✅ | Manual PII scan of console & manual-search APIs (TEST_REPORT §4) |
| Confidential documents need permission + step-up; every view audited | ✅ | OperationsTest::testDocumentStorageIsEncryptedAtRest (audit); controller checks |

## Input / output
| Control | Status | Evidence |
|---|---|---|
| CSRF token + Origin check on all state-changing requests | ✅ | SecurityTest::testCsrfTokenRequiredOnStateChangingRequests; testCrossOriginPostRejectedEvenWithValidToken |
| Strict CSP (no inline script/style), X-Frame-Options DENY, nosniff, Referrer-Policy, Permissions-Policy | ✅ | SecurityTest::testSecurityHeadersOnEveryResponse; HttpEndToEndTest |
| Output escaping in all templates; no inline event handlers | ☑️ | grep check (no `style=`, `onclick=`, `javascript:` in views) |
| Prepared statements only | ☑️ | DB wrapper; no string-built SQL with user input |
| Server-side validation of every field (MyKad, phone, money in sen, dates in MYT→UTC) | ✅ | CoreUnitTest::testValidatorRulesAndMalaysiaTimeConversion |
| Path traversal rejected | ✅ | SecurityTest::testPathTraversalAndOversizedJsonAreRejected |
| Upload hardening (allowlist, MIME + magic bytes, re-encoding, PDF JavaScript, size, double extensions, SVG refused) | ✅ | SecurityTest::testUploadGuardRejectsDangerousFiles |
| Spreadsheet formula injection neutralised | ✅ | CoreUnitTest::testSpreadsheetExportsNeutraliseFormulaInjection |
| Error pages without stack traces/SQL in production | ✅ | SecurityTest::testSecurityHeadersOnEveryResponse (404 body); fatal handler |
| Malware scanning of uploads | 🔶 | Only if ClamAV exists on the host (`CLAMSCAN_PATH`); otherwise not available |

## Data protection
| Control | Status | Evidence |
|---|---|---|
| No raw MyKad/phone/e-mail/SPM no./emergency/health data in MySQL | ✅ | RegistrationTest::testFullRegistrationToLockedSquad; HttpEndToEndTest; manual raw-file scan of the SQLite database (TEST_REPORT §4) |
| AES-256-GCM with per-field AAD; tamper detection | ✅ | CoreUnitTest::testAesGcmEnvelopeRoundTripAadBindingAndTamper |
| Key versioning and rotation (enc/doc rings) | ✅ | CoreUnitTest::testKeyRotationKeepsOldCiphertextReadableAndReencrypts |
| Keyed HMAC fingerprints for MyKad/e-mail lookups | ✅ | CoreUnitTest::testFingerprintsAreKeyedAndDeterministic |
| Documents encrypted before storage (Drive/local) | ✅ | OperationsTest::testDocumentStorageIsEncryptedAtRest |
| Logs and audit reasons scrubbed of identifiers | ✅ | CoreUnitTest::testLoggerScrubsIdentifiersAndRedactsSecrets; SecurityTest::testAuditLogNeverStoresRawIdentifiers |
| Public pages/APIs free of private data | ✅ | MatchEngineTest::testPublicSnapshotContainsNoPersonalData; manual scan of 50 public responses |
| Retention: documents deleted 180 days after the edition; legal hold respected | ✅ | OperationsTest::testDocumentRetentionDeletesAfterWindowUnlessHeld |
| Data subject requests (access/correction/deletion) with e-mail verification | ☑️ | SelfServiceController::privacySubmit, Admin → Privacy |
| Keyring outside web root, mode 0600; not in backups | ✅ / 🔶 | OperationsTest::testEncryptedBackupVerifiesAndRestores (keys absent); keygen refuses web-root path; health check |
| Fingerprint (fp) key rotation | ❌ | Not supported in place (raw MyKad not stored in MySQL); needs a planned re-index from the vault |

## Integrity & auditing
| Control | Status | Evidence |
|---|---|---|
| Audit log hash chain + verification | ✅ | SecurityTest::testAuditChainDetectsTampering |
| Idempotency for offline/retried commands | ✅ | ConcurrencyTest::testReplayedOfflineEventIsAppliedOnce; RegistrationTest::testPaymentLedgerReceiptAndIdempotency |
| Race conditions (check-in, substitution quota) | ✅ | ConcurrencyTest (real processes) |
| Encrypted backups, verification, tamper detection, restore | ✅ | OperationsTest::testEncryptedBackupVerifiesAndRestores; testTamperedBackupFailsVerification |

## Deployment (organiser actions) 🔶
- [ ] Application folder outside `public_html`; only `public/` contents in the web root.
- [ ] `.env`, keyring, VAPID key, Google service-account file: mode 600, outside web root.
- [ ] AutoSSL certificate active; `HSTS_ENABLED=1` only after HTTPS works everywhere.
- [ ] `APP_DEBUG=0`, `APP_ENV=production`, `MAIL_DRIVER=smtp`, `VAULT_DRIVER=google`, `DOCUMENT_DRIVER=google` in Production.
- [ ] Separate Testing database, keyring, Google Sheet and Drive folder; Testing site password-protected.
- [ ] Google account with 2-Step Verification; Sheet and folder not shared with anyone else.
- [ ] Keyring backed up offline (two copies); restore drill performed in Testing.
- [ ] cron configured; *System → Health* shows no errors.
- [ ] PHP version supported (8.1+) with `display_errors=Off`.
- [ ] Independent security review / penetration test before real data (recommended).
