# ASF ARENA — Test Report

**Executed:** 2026-12-09T06:09:37+00:00 (UTC) · **PHP** 8.3.6 · **OS** Linux 6.18.44-fc-v1422 · **Database** SQLite 3.45.1 (MySQL schema translated)  
**Result:** 93 passed, 0 failed, 93 total (`php tests/run.php`; raw results in `tests/results/latest.json`).

Everything in this report was actually executed in the build sandbox. Nothing was run against the real Namecheap server, a real MySQL server, real Google APIs, a real SMTP server, real push services or real phones. These tests were written by the developer; they are **not** an independent audit or penetration test.

## 1. Automated suites

| Suite | Tests | Passed | Focus |
|---|---|---|---|
| Unit | 14 | 14 | MyKad/phone parsing, AES-GCM envelopes, key rotation, HMAC fingerprints, TOTP (RFC 6238 vectors), Argon2id, validation & MYT→UTC, spreadsheet injection, log scrubbing, PDF, translations, route guards |
| Integration | 59 | 59 | Registration & eligibility, payments/ledger/receipts, match engine, substitutions, discipline, standings/tie-breakers, knockouts, awards, QR/location check-in, backups/restore, retention, encrypted documents, cron |
| Security | 15 | 15 | CSRF, Origin, security headers, deny-by-default authorisation, permission overrides, IDOR, unassigned marshal, upload attacks, login lockout, rate limits, audit hash chain, audit scrubbing, step-up, path traversal, testing-reset guard |
| EndToEnd | 1 | 1 | Real HTTP via PHP built-in server: public pages, cookie flags, Super Admin invite→password→MFA, captain sign-up with photo upload, e-mail verification link, approval, team registration with logo + evidence (multipart), idempotent resubmission, payment verification, receipt PDF, captain pages, access denial, logout |
| Performance | 4 | 4 | Real OS processes (pcntl_fork) racing on one database: duplicate check-in, replayed offline event, substitution quota; in-process throughput of the public live endpoint |

Measured (sandbox, in-process, SQLite — **not** a production capacity figure): public_live_ms_per_request = 1.43.

### Test list

| Suite | Test | Result | ms |
|---|---|---|---|
| Unit | `CoreUnitTest::testMyKadNormalisationBirthYearAndMask` | ✅ pass | 146 |
| Unit | `CoreUnitTest::testMalaysianPhoneNormalisation` | ✅ pass | 136 |
| Unit | `CoreUnitTest::testAesGcmEnvelopeRoundTripAadBindingAndTamper` | ✅ pass | 177 |
| Unit | `CoreUnitTest::testKeyRotationKeepsOldCiphertextReadableAndReencrypts` | ✅ pass | 123 |
| Unit | `CoreUnitTest::testFingerprintsAreKeyedAndDeterministic` | ✅ pass | 153 |
| Unit | `CoreUnitTest::testTotpRfc6238VectorsAndReplayProtection` | ✅ pass | 143 |
| Unit | `CoreUnitTest::testPasswordHashingIsArgon2idAndPolicyEnforced` | ✅ pass | 687 |
| Unit | `CoreUnitTest::testValidatorRulesAndMalaysiaTimeConversion` | ✅ pass | 113 |
| Unit | `CoreUnitTest::testSpreadsheetExportsNeutraliseFormulaInjection` | ✅ pass | 136 |
| Unit | `CoreUnitTest::testLoggerScrubsIdentifiersAndRedactsSecrets` | ✅ pass | 168 |
| Unit | `CoreUnitTest::testPdfWriterProducesValidDocument` | ✅ pass | 123 |
| Unit | `CoreUnitTest::testTranslationsCompleteAndConsistent` | ✅ pass | 140 |
| Unit | `CoreUnitTest::testDynamicTranslationFamiliesAreComplete` | ✅ pass | 159 |
| Unit | `CoreUnitTest::testEveryRouteHasAHandlerAndNonPublicRoutesAreGuarded` | ✅ pass | 131 |
| Integration | `CheckinTest::testHappyPathAndAlreadyCheckedIn` | ✅ pass | 773 |
| Integration | `CheckinTest::testQrTokenRotatesAndExpires` | ✅ pass | 691 |
| Integration | `CheckinTest::testLocationRequiredAndRadiusEnforced` | ✅ pass | 747 |
| Integration | `CheckinTest::testWrongMykadGenericErrorSingleUseScanAndSixtySecondWindow` | ✅ pass | 720 |
| Integration | `CheckinTest::testOneCheckinPerDevicePerDayButNoIpLimit` | ✅ pass | 935 |
| Integration | `CheckinTest::testDailyResetAllowsNextDayCheckin` | ✅ pass | 692 |
| Integration | `CheckinTest::testManualCheckinRequiresApprovedSquadAndIsAudited` | ✅ pass | 931 |
| Integration | `CheckinTest::testClosedSessionRejectsScans` | ✅ pass | 838 |
| Integration | `DisciplineCompetitionTest::testConsecutiveYellowsGiveFirstHalfSuspension` | ✅ pass | 1857 |
| Integration | `DisciplineCompetitionTest::testNonConsecutiveYellowsNoSuspension` | ✅ pass | 1828 |
| Integration | `DisciplineCompetitionTest::testMissedIntermediateMatchBreaksConsecutiveRun` | ✅ pass | 1969 |
| Integration | `DisciplineCompetitionTest::testDirectRedTwoMatchesAndSecondYellowOneMatch` | ✅ pass | 1696 |
| Integration | `DisciplineCompetitionTest::testOverlapAppliesOnlyHeaviestSanction` | ✅ pass | 1852 |
| Integration | `DisciplineCompetitionTest::testYellowThenDirectRedYellowNotCounted` | ✅ pass | 1900 |
| Integration | `DisciplineCompetitionTest::testWalkoverDoesNotServeSuspension` | ✅ pass | 1614 |
| Integration | `DisciplineCompetitionTest::testEventCorrectionRecalculatesSuspension` | ✅ pass | 1714 |
| Integration | `DisciplineCompetitionTest::testAppealDoesNotSuspendPunishmentAndUpheldOverturns` | ✅ pass | 2017 |
| Integration | `DisciplineCompetitionTest::testRoundRobinAndKnockoutStructureDerivedFromConfig` | ✅ pass | 174 |
| Integration | `DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots` | ✅ pass | 356 |
| Integration | `DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams` | ✅ pass | 130 |
| Integration | `DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement` | ✅ pass | 364 |
| Integration | `DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts` | ✅ pass | 1783 |
| Integration | `MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow` | ✅ pass | 2008 |
| Integration | `MatchEngineTest::testNotCheckedInPlayerCannotStart` | ✅ pass | 1948 |
| Integration | `MatchEngineTest::testTimerServerAuthoritativePauseResume` | ✅ pass | 2889 |
| Integration | `MatchEngineTest::testGoalsOwnGoalsAndCorrectionRecalculateScore` | ✅ pass | 1943 |
| Integration | `MatchEngineTest::testSecondYellowSendsOffAndCannotBeReplaced` | ✅ pass | 1965 |
| Integration | `MatchEngineTest::testBelowMinimumPlayersInterruptsForAdminReviewNotWalkover` | ✅ pass | 2055 |
| Integration | `MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry` | ✅ pass | 2427 |
| Integration | `MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota` | ✅ pass | 1965 |
| Integration | `MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf` | ✅ pass | 1917 |
| Integration | `MatchEngineTest::testResultConfirmationDisputeAndFinalization` | ✅ pass | 2134 |
| Integration | `MatchEngineTest::testInvalidStateTransitionsRejected` | ✅ pass | 2054 |
| Integration | `MatchEngineTest::testKnockoutDrawGoesToShootoutWithSuddenDeath` | ✅ pass | 2065 |
| Integration | `MatchEngineTest::testShootoutDecisionFunction` | ✅ pass | 198 |
| Integration | `MatchEngineTest::testWalkoverGraceAndScore` | ✅ pass | 1902 |
| Integration | `MatchEngineTest::testPublicSnapshotContainsNoPersonalData` | ✅ pass | 1835 |
| Integration | `OperationsTest::testEncryptedBackupVerifiesAndRestores` | ✅ pass | 729 |
| Integration | `OperationsTest::testTamperedBackupFailsVerification` | ✅ pass | 175 |
| Integration | `OperationsTest::testDocumentRetentionDeletesAfterWindowUnlessHeld` | ✅ pass | 934 |
| Integration | `OperationsTest::testDocumentStorageIsEncryptedAtRest` | ✅ pass | 635 |
| Integration | `OperationsTest::testCronJobsRunAndAreRecorded` | ✅ pass | 157 |
| Integration | `RegistrationTest::testFullRegistrationToLockedSquad` | ✅ pass | 1022 |
| Integration | `RegistrationTest::testDuplicateSchoolPerCategoryRejected` | ✅ pass | 1055 |
| Integration | `RegistrationTest::testCaptainWrongBirthYearRejected` | ✅ pass | 357 |
| Integration | `RegistrationTest::testNonHostSchoolCannotRegisterTeam` | ✅ pass | 337 |
| Integration | `RegistrationTest::testCapacityWaitlist` | ✅ pass | 1113 |
| Integration | `RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified` | ✅ pass | 391 |
| Integration | `RegistrationTest::testAgeEligibilityExactBirthYear` | ✅ pass | 654 |
| Integration | `RegistrationTest::testJerseyUniquenessPerSetIndependently` | ✅ pass | 808 |
| Integration | `RegistrationTest::testDuplicateIdentityOnePlayerOneTeamPerEdition` | ✅ pass | 807 |
| Integration | `RegistrationTest::testAlumniImportClassificationAndQuota` | ✅ pass | 784 |
| Integration | `RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory` | ✅ pass | 1194 |
| Integration | `RegistrationTest::testImportFromAliasSpellingStillDetected` | ✅ pass | 861 |
| Integration | `RegistrationTest::testSquadApprovalRules` | ✅ pass | 701 |
| Integration | `RegistrationTest::testApprovalRefusedWhileVaultSyncPending` | ✅ pass | 738 |
| Integration | `RegistrationTest::testInvitationSingleUseAndRevocation` | ✅ pass | 546 |
| Integration | `RegistrationTest::testPaymentLedgerReceiptAndIdempotency` | ✅ pass | 673 |
| Integration | `RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot` | ✅ pass | 979 |
| Security | `SecurityTest::testCsrfTokenRequiredOnStateChangingRequests` | ✅ pass | 393 |
| Security | `SecurityTest::testCrossOriginPostRejectedEvenWithValidToken` | ✅ pass | 384 |
| Security | `SecurityTest::testSecurityHeadersOnEveryResponse` | ✅ pass | 156 |
| Security | `SecurityTest::testDenyByDefaultAuthorisationAcrossRoles` | ✅ pass | 826 |
| Security | `SecurityTest::testPermissionOverrideDenyBeatsRoleDefault` | ✅ pass | 337 |
| Security | `SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor` | ✅ pass | 795 |
| Security | `SecurityTest::testUnassignedMarshalCannotOperateMatch` | ✅ pass | 1064 |
| Security | `SecurityTest::testUploadGuardRejectsDangerousFiles` | ✅ pass | 156 |
| Security | `SecurityTest::testLoginErrorsAreGenericAndAccountLocks` | ✅ pass | 2607 |
| Security | `SecurityTest::testRateLimiterWindow` | ✅ pass | 170 |
| Security | `SecurityTest::testAuditChainDetectsTampering` | ✅ pass | 392 |
| Security | `SecurityTest::testAuditLogNeverStoresRawIdentifiers` | ✅ pass | 443 |
| Security | `SecurityTest::testStepUpRequiredForSensitiveRoute` | ✅ pass | 412 |
| Security | `SecurityTest::testPathTraversalAndOversizedJsonAreRejected` | ✅ pass | 159 |
| Security | `SecurityTest::testTestingResetRefusedOutsideTestingEnvironment` | ✅ pass | 369 |
| EndToEnd | `HttpEndToEndTest::testBrowserFlowsOverRealHttp` | ✅ pass | 2037 |
| Performance | `ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance` | ✅ pass | 1218 |
| Performance | `ConcurrencyTest::testReplayedOfflineEventIsAppliedOnce` | ✅ pass | 2459 |
| Performance | `ConcurrencyTest::testConcurrentSubstitutionsRespectQuota` | ✅ pass | 2599 |
| Performance | `ConcurrencyTest::testPublicLiveEndpointThroughput` | ✅ pass | 2149 |

## 2. Manual smoke runs over HTTP (executed, scripted)

A separate Testing environment was built from the release code with `scripts/keygen.php`, `scripts/migrate.php`, `scripts/seed-testing.php --teams=16 --fixtures` (32 synthetic teams, 384 synthetic players, 48 group fixtures) and served by PHP's built-in web server. Scripted HTTP clients then performed:

| Run | What was done | Outcome |
|---|---|---|
| Admin onboarding | `bootstrap-admin.php` link → set password → sign in → forced MFA enrolment (TOTP) → dashboard | Passed |
| Role crawls | Breadth-first crawl of every reachable link (max 2 URLs per pattern) for Super Admin (574 pages), Captain (300), Marshal (200) and anonymous visitor (400), flagging HTTP ≥ 500, 403/404 links and PHP warnings/notices | No errors in the final run (earlier runs found defects — see §5) |
| Reports | All 21 admin reports × PDF/XLSX/CSV (63 downloads) validated by file signature; captain reports and team sheet | 63/63 valid; captain correctly refused admin-only reports (403) |
| Match console API | Manual check-in of both squads, kit selection, line-ups, teammate confirmations, kick-off, goal with assist, **replayed goal with the same `client_op_id` (applied once)**, yellow card, normal substitution, pause/resume, half-time, second half, voiding an event, full time, captain confirmations by both captains, finalize | Passed; admin finalize correctly refused before both confirmations |
| QR check-in | Session opened; rotating token fetched; scan → location inside radius → MyKad → success; scan from a second phone allowed (many players scan the same QR); location 2 km away refused | Passed |
| Privacy scans | (a) 769 private values from the vault (MyKad, e-mail, phone) searched in 50 public pages/API responses; (b) Marshal console and manual-search API responses; (c) 804 private values searched in the **raw SQLite database file**; (d) application logs | 0 occurrences in all four checks |
| Server log | PHP built-in server log scanned for warnings/notices/fatals after all runs | None |

## 3. Not tested / limitations (read before go-live)

| Area | Status |
|---|---|
| MySQL / MariaDB | The schema targets MySQL 8 / MariaDB 10.6+. All tests ran on **SQLite** using an automatic translation of the same migration. MySQL-specific behaviour (row locks `FOR UPDATE`, strict SQL mode, collations) was not executed. **Run the suite or the dry run on the Testing MySQL database after deployment.** |
| Namecheap hosting | Not deployed. `.htaccess` rules, cron, PHP-FPM/LiteSpeed limits, AutoSSL and file permissions are untested on the real account. |
| Google Sheets / Drive | Drivers implemented against the public REST APIs but **never called against Google** (no credentials in the sandbox). Tests used the encrypted local drivers. `scripts/google-setup.php --check` must pass in Testing. |
| SMTP e-mail | Tested with the `memory` and `file` drivers only. |
| Web Push | VAPID signing code not exercised against FCM/Mozilla/Apple; no device tests. |
| Browsers & phones | JavaScript was syntax-checked (`node --check`) and the server endpoints it calls were exercised over HTTP, but the UI was **not** clicked through in real browsers, iOS Safari, Android Chrome, screen readers or on real GPS hardware. Visual layout was not reviewed on devices. |
| Offline console | Server-side idempotency is tested; the browser `localStorage` queue/replay logic was not executed in a browser. |
| Load / capacity | No load test against the hosting plan. The only figure (≈1–2 ms per in-process request to the public live API on SQLite) says nothing about production capacity. |
| Malware scanning | No antivirus engine in the sandbox; uploads are validated, re-encoded and encrypted, but not virus-scanned unless ClamAV is available on the host. |
| PHPUnit | Not available (Packagist unreachable); a minimal dependency-free runner (`tests/TestCase.php`) was used. |
| PHP versions | Executed on PHP 8.3 only; code avoids 8.2+/8.3-only features (checked by search), but PHP 8.1 itself was not run. |
| Security assurance | Automated checks only. No independent security audit, code review by a third party or penetration test. |
| Legal | The privacy notice/terms text is placeholder; PDPA 2010 compliance of the organisers' processes was not assessed. |

## 4. Coverage of high-risk rules (where to look)
* Eligibility (exact birth year, Alumni/Import, 5-import cap, school participation, aliases): `RegistrationTest`.
* Payments & refunds (ledger, receipts, idempotency, forfeiture): `RegistrationTest`.
* Check-in (10 s QR, 60 s window, 300 m, device/day, no IP limit, manual with reason): `CheckinTest`, `ConcurrencyTest`.
* Match state machine, timer, events, substitutions (2 opportunities, unlimited players, no re-entry, injury quota, late arrivals), interruptions below 9 players, walkover 3–0, shoot-outs (3/5/5 + sudden death): `MatchEngineTest`.
* Discipline (consecutive yellows → first half; 2nd yellow 1 match; red 2 matches; heaviest only; walkovers don't serve; corrections recalculate; appeals): `DisciplineCompetitionTest`.
* Standings tie-breakers (points → GD → GF → H2H → fair play → lots), knockout generation & advancement, Golden Boot rules: `DisciplineCompetitionTest`.

## 5. Defects found during testing and fixed before packaging
| # | Found by | Defect | Fix |
|---|---|---|---|
| 1 | Class-loading check / crawl | Two controller actions had the same name as base-controller helpers (`edition()`, `user()`), causing a fatal error on load | Helper renamed; handler renamed `userShow`; a test now loads all routes' handlers |
| 2 | Crawl | Content page crashed when optional page settings were missing | Null-safe defaults |
| 3 | Security test | Free-text audit reasons could store a raw MyKad/e-mail typed by staff | Audit reasons and before/after values are scrubbed |
| 4 | Security test | Header removal emitted a warning when output had started (CLI) | Guarded with `headers_sent()` |
| 5 | HTTP run | "Back" redirects ignored the Referer when the host had a port; POST-only action URLs were used as fallback targets | Host comparison without port; fallback to the form page or parent page |
| 6 | Crawl | Signed-in users opening `/login` or `/signup` got a 403 page | Redirect to the user's home |
| 7 | Crawl | Admin "add player" form's Cancel link pointed to the captain portal | Context-specific cancel link |
| 8 | Requirements review | Theme colours and home banner set by Admin were stored but not applied | `/theme.css` (CSP-safe) and banner on the home page |
| 9 | Requirements review | Upload hints said 10 MB while the limit (G07) is 5 MB | Texts corrected |
| 10 | Console API run | Console offered "Finalize (admin)" before captains confirmed, which the server (correctly) refused | Button shown only for disputed results |
| 11 | Crawl tool | The first crawl missed PHP errors printed in HTML (`<b>Fatal error</b>`) | Detection fixed and all crawls re-run |

## 6. How to reproduce
```bash
php tests/run.php                       # automated suites
php scripts/seed-testing.php --teams=16 --fixtures   # with APP_ENV=testing, then use the site manually
```
