# ASF ARENA — Requirements Traceability Matrix

Maps every question of the **Requirements Checklist (A01–Y10, 289 items)** and the **Soalan Susulan (A01–H06, 43 items)** to the implementation and the automated test evidence. The full table (with the organisers' answers) is in `RTM.csv`.

Status meanings: **Implemented** — built and covered by automated tests or the manual HTTP smoke runs listed in TEST_REPORT.md; **Implemented (configurable)** — built with the confirmed value as an editable, versioned rule; **Implemented — not verified on live service** — code exists but could not be exercised against the real external service (Google, SMTP, push) in the sandbox; **Partial** — see note; **Superseded** — replaced by a later answer; **Not required (decision)** — the organisers answered no; **Documented — not performed** — operational step for the organisers.

## Summary

| Status | Count |
|---|---|
| Implemented | 279 |
| Implemented (configurable) | 20 |
| Not required (decision) | 16 |
| Implemented — not verified on live service | 5 |
| Partial | 5 |
| Superseded | 4 |
| Documented — not performed | 3 |

## Matrix

| Src | ID | Component | Status | Note | Test evidence |
|---|---|---|---|---|---|
| Chec | A01 | Maklumat asas kejohanan | Implemented |  | DisciplineCompetitionTest::testRoundRobinAndKnockoutStructureDerivedFromConfig; RegistrationTest::testDuplicateSchoolPerCategoryRejected |
| Chec | A02 | Maklumat asas kejohanan | Implemented |  | DisciplineCompetitionTest::testRoundRobinAndKnockoutStructureDerivedFromConfig; RegistrationTest::testDuplicateSchoolPerCategoryRejected |
| Chec | A03 | Maklumat asas kejohanan | Implemented (configurable) | 16 teams per category, Admin-editable. | DisciplineCompetitionTest::testRoundRobinAndKnockoutStructureDerivedFromConfig; RegistrationTest::testDuplicateSchoolPerCategoryRejected |
| Chec | A04 | Maklumat asas kejohanan | Implemented |  | DisciplineCompetitionTest::testRoundRobinAndKnockoutStructureDerivedFromConfig; RegistrationTest::testDuplicateSchoolPerCategoryRejected |
| Chec | A05 | Maklumat asas kejohanan | Implemented |  | DisciplineCompetitionTest::testRoundRobinAndKnockoutStructureDerivedFromConfig; RegistrationTest::testDuplicateSchoolPerCategoryRejected |
| Chec | A06 | Maklumat asas kejohanan | Implemented |  | DisciplineCompetitionTest::testRoundRobinAndKnockoutStructureDerivedFromConfig; RegistrationTest::testDuplicateSchoolPerCategoryRejected |
| Chec | A07 | Maklumat asas kejohanan | Implemented |  | DisciplineCompetitionTest::testRoundRobinAndKnockoutStructureDerivedFromConfig; RegistrationTest::testDuplicateSchoolPerCategoryRejected |
| Chec | A08 | Maklumat asas kejohanan | Implemented | Historical editions entered by Admin; public site shows only the selected edition. | DisciplineCompetitionTest::testRoundRobinAndKnockoutStructureDerivedFromConfig; RegistrationTest::testDuplicateSchoolPerCategoryRejected |
| Chec | B01 | Akaun dan pendaftaran Captain | Implemented |  | HttpEndToEndTest::testBrowserFlowsOverRealHttp; SecurityTest::testLoginErrorsAreGenericAndAccountLocks |
| Chec | B02 | Akaun dan pendaftaran Captain | Implemented |  | HttpEndToEndTest::testBrowserFlowsOverRealHttp; SecurityTest::testLoginErrorsAreGenericAndAccountLocks |
| Chec | B03 | Akaun dan pendaftaran Captain | Implemented |  | HttpEndToEndTest::testBrowserFlowsOverRealHttp; SecurityTest::testLoginErrorsAreGenericAndAccountLocks |
| Chec | B04 | Akaun dan pendaftaran Captain | Implemented |  | HttpEndToEndTest::testBrowserFlowsOverRealHttp; SecurityTest::testLoginErrorsAreGenericAndAccountLocks |
| Chec | B05 | Akaun dan pendaftaran Captain | Superseded | Susulan A01 / R01: no Vice Captain account. | HttpEndToEndTest::testBrowserFlowsOverRealHttp; SecurityTest::testLoginErrorsAreGenericAndAccountLocks |
| Chec | B06 | Akaun dan pendaftaran Captain | Superseded | Susulan A01: no Vice Captain account. | HttpEndToEndTest::testBrowserFlowsOverRealHttp; SecurityTest::testLoginErrorsAreGenericAndAccountLocks |
| Chec | B07 | Akaun dan pendaftaran Captain | Implemented |  | HttpEndToEndTest::testBrowserFlowsOverRealHttp; SecurityTest::testLoginErrorsAreGenericAndAccountLocks |
| Chec | B08 | Akaun dan pendaftaran Captain | Implemented | Captain auto-registered as Alumni player (Susulan A02). | HttpEndToEndTest::testBrowserFlowsOverRealHttp; SecurityTest::testLoginErrorsAreGenericAndAccountLocks |
| Chec | B09 | Akaun dan pendaftaran Captain | Implemented |  | HttpEndToEndTest::testBrowserFlowsOverRealHttp; SecurityTest::testLoginErrorsAreGenericAndAccountLocks |
| Chec | C01 | Pendaftaran pasukan | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; RegistrationTest::testCapacityWaitlist; HttpEndToEndTest |
| Chec | C02 | Pendaftaran pasukan | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; RegistrationTest::testCapacityWaitlist; HttpEndToEndTest |
| Chec | C03 | Pendaftaran pasukan | Not required (decision) | Jersey design images not collected. | — (not built by decision) |
| Chec | C04 | Pendaftaran pasukan | Implemented | Team Manager name and phone only (Susulan A07); phone stored in vault. | RegistrationTest::testFullRegistrationToLockedSquad; RegistrationTest::testCapacityWaitlist; HttpEndToEndTest |
| Chec | C05 | Pendaftaran pasukan | Implemented | School list; Import players type their school name. | RegistrationTest::testFullRegistrationToLockedSquad; RegistrationTest::testCapacityWaitlist; HttpEndToEndTest |
| Chec | C06 | Pendaftaran pasukan | Implemented | Name/logo locked after approval; Admin can change. | RegistrationTest::testFullRegistrationToLockedSquad; RegistrationTest::testCapacityWaitlist; HttpEndToEndTest |
| Chec | C07 | Pendaftaran pasukan | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; RegistrationTest::testCapacityWaitlist; HttpEndToEndTest |
| Chec | C08 | Pendaftaran pasukan | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; RegistrationTest::testCapacityWaitlist; HttpEndToEndTest |
| Chec | C09 | Pendaftaran pasukan | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; RegistrationTest::testCapacityWaitlist; HttpEndToEndTest |
| Chec | C10 | Pendaftaran pasukan | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; RegistrationTest::testCapacityWaitlist; HttpEndToEndTest |
| Chec | D01 | Yuran dan pembayaran | Implemented (configurable) | RM1,800 default. | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Chec | D02 | Yuran dan pembayaran | Implemented (configurable) | RM900 default (Susulan B01). | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Chec | D03 | Yuran dan pembayaran | Implemented |  | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Chec | D04 | Yuran dan pembayaran | Implemented | Bank transfer and DuitNow QR; no payment gateway. | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Chec | D05 | Yuran dan pembayaran | Implemented |  | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Chec | D06 | Yuran dan pembayaran | Implemented |  | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Chec | D07 | Yuran dan pembayaran | Implemented |  | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Chec | D08 | Yuran dan pembayaran | Implemented |  | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Chec | D09 | Yuran dan pembayaran | Superseded | Susulan B02: payment evidence required at team registration; no reservation timer. | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Chec | D10 | Yuran dan pembayaran | Implemented | No refund; slot released (Susulan B03). | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Chec | D11 | Yuran dan pembayaran | Implemented |  | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Chec | D12 | Yuran dan pembayaran | Not required (decision) | No security deposit. | — (not built by decision) |
| Chec | D13 | Yuran dan pembayaran | Implemented |  | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Chec | E01 | Tempoh pendaftaran | Implemented |  | RegistrationTest::testSquadApprovalRules; RegistrationTest::testFullRegistrationToLockedSquad |
| Chec | E02 | Tempoh pendaftaran | Implemented |  | RegistrationTest::testSquadApprovalRules; RegistrationTest::testFullRegistrationToLockedSquad |
| Chec | E03 | Tempoh pendaftaran | Implemented |  | RegistrationTest::testSquadApprovalRules; RegistrationTest::testFullRegistrationToLockedSquad |
| Chec | E04 | Tempoh pendaftaran | Implemented |  | RegistrationTest::testSquadApprovalRules; RegistrationTest::testFullRegistrationToLockedSquad |
| Chec | E05 | Tempoh pendaftaran | Implemented |  | RegistrationTest::testSquadApprovalRules; RegistrationTest::testFullRegistrationToLockedSquad |
| Chec | E06 | Tempoh pendaftaran | Implemented |  | RegistrationTest::testSquadApprovalRules; RegistrationTest::testFullRegistrationToLockedSquad |
| Chec | E07 | Tempoh pendaftaran | Implemented |  | RegistrationTest::testSquadApprovalRules; RegistrationTest::testFullRegistrationToLockedSquad |
| Chec | E08 | Tempoh pendaftaran | Implemented |  | RegistrationTest::testSquadApprovalRules; RegistrationTest::testFullRegistrationToLockedSquad |
| Chec | F01 | Kelayakan dan bilangan pemain | Implemented |  | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Chec | F02 | Kelayakan dan bilangan pemain | Implemented |  | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Chec | F03 | Kelayakan dan bilangan pemain | Implemented |  | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Chec | F04 | Kelayakan dan bilangan pemain | Implemented |  | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Chec | F05 | Kelayakan dan bilangan pemain | Not required (decision) | No on-field import limit. | — (not built by decision) |
| Chec | F06 | Kelayakan dan bilangan pemain | Implemented | Alumni = school on SPM certificate. | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Chec | F07 | Kelayakan dan bilangan pemain | Implemented |  | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Chec | F08 | Kelayakan dan bilangan pemain | Implemented |  | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Chec | F09 | Kelayakan dan bilangan pemain | Implemented |  | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Chec | F10 | Kelayakan dan bilangan pemain | Implemented |  | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Chec | F11 | Kelayakan dan bilangan pemain | Implemented |  | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Chec | G01 | Maklumat pendaftaran pemain | Implemented | Required/optional fields per G01 option sheet. | RegistrationTest::testFullRegistrationToLockedSquad; CoreUnitTest::testMyKadNormalisationBirthYearAndMask; SecurityTest::testUploadGuardRejectsDangerousFiles; RegistrationTest::testInvitationSingleUseAndRevocation |
| Chec | G02 | Maklumat pendaftaran pemain | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; CoreUnitTest::testMyKadNormalisationBirthYearAndMask; SecurityTest::testUploadGuardRejectsDangerousFiles; RegistrationTest::testInvitationSingleUseAndRevocation |
| Chec | G03 | Maklumat pendaftaran pemain | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; CoreUnitTest::testMyKadNormalisationBirthYearAndMask; SecurityTest::testUploadGuardRejectsDangerousFiles; RegistrationTest::testInvitationSingleUseAndRevocation |
| Chec | G04 | Maklumat pendaftaran pemain | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; CoreUnitTest::testMyKadNormalisationBirthYearAndMask; SecurityTest::testUploadGuardRejectsDangerousFiles; RegistrationTest::testInvitationSingleUseAndRevocation |
| Chec | G05 | Maklumat pendaftaran pemain | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; CoreUnitTest::testMyKadNormalisationBirthYearAndMask; SecurityTest::testUploadGuardRejectsDangerousFiles; RegistrationTest::testInvitationSingleUseAndRevocation |
| Chec | G06 | Maklumat pendaftaran pemain | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; CoreUnitTest::testMyKadNormalisationBirthYearAndMask; SecurityTest::testUploadGuardRejectsDangerousFiles; RegistrationTest::testInvitationSingleUseAndRevocation |
| Chec | G07 | Maklumat pendaftaran pemain | Implemented | 5 MB per document. | RegistrationTest::testFullRegistrationToLockedSquad; CoreUnitTest::testMyKadNormalisationBirthYearAndMask; SecurityTest::testUploadGuardRejectsDangerousFiles; RegistrationTest::testInvitationSingleUseAndRevocation |
| Chec | G08 | Maklumat pendaftaran pemain | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; CoreUnitTest::testMyKadNormalisationBirthYearAndMask; SecurityTest::testUploadGuardRejectsDangerousFiles; RegistrationTest::testInvitationSingleUseAndRevocation |
| Chec | G09 | Maklumat pendaftaran pemain | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; CoreUnitTest::testMyKadNormalisationBirthYearAndMask; SecurityTest::testUploadGuardRejectsDangerousFiles; RegistrationTest::testInvitationSingleUseAndRevocation |
| Chec | G10 | Maklumat pendaftaran pemain | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; CoreUnitTest::testMyKadNormalisationBirthYearAndMask; SecurityTest::testUploadGuardRejectsDangerousFiles; RegistrationTest::testInvitationSingleUseAndRevocation |
| Chec | G11 | Maklumat pendaftaran pemain | Not required (decision) | No SPM format check (Susulan A05); stored encrypted. | — (not built by decision) |
| Chec | G12 | Maklumat pendaftaran pemain | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; CoreUnitTest::testMyKadNormalisationBirthYearAndMask; SecurityTest::testUploadGuardRejectsDangerousFiles; RegistrationTest::testInvitationSingleUseAndRevocation |
| Chec | G13 | Maklumat pendaftaran pemain | Implemented |  | RegistrationTest::testFullRegistrationToLockedSquad; CoreUnitTest::testMyKadNormalisationBirthYearAndMask; SecurityTest::testUploadGuardRejectsDangerousFiles; RegistrationTest::testInvitationSingleUseAndRevocation |
| Chec | H01 | Daily Check-in | Implemented |  | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | H02 | Daily Check-in | Implemented |  | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | H03 | Daily Check-in | Implemented | No IP limit; per-device limit instead. | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | H04 | Daily Check-in | Implemented |  | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | H05 | Daily Check-in | Implemented |  | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | H06 | Daily Check-in | Implemented |  | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | H07 | Daily Check-in | Implemented (configurable) | Radius 300 m (Susulan C01), Admin-editable per venue. | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | H08 | Daily Check-in | Implemented |  | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | H09 | Daily Check-in | Implemented |  | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | H10 | Daily Check-in | Implemented |  | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | H11 | Daily Check-in | Implemented |  | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | H12 | Daily Check-in | Implemented |  | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | H13 | Daily Check-in | Implemented |  | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | H14 | Daily Check-in | Implemented |  | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Chec | I01 | First Eleven (First-E) | Implemented |  | MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow; MatchEngineTest::testNotCheckedInPlayerCannotStart; MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf |
| Chec | I02 | First Eleven (First-E) | Implemented |  | MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow; MatchEngineTest::testNotCheckedInPlayerCannotStart; MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf |
| Chec | I03 | First Eleven (First-E) | Implemented |  | MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow; MatchEngineTest::testNotCheckedInPlayerCannotStart; MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf |
| Chec | I04 | First Eleven (First-E) | Implemented |  | MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow; MatchEngineTest::testNotCheckedInPlayerCannotStart; MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf |
| Chec | I05 | First Eleven (First-E) | Not required (decision) | No formation. | — (not built by decision) |
| Chec | I06 | First Eleven (First-E) | Implemented |  | MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow; MatchEngineTest::testNotCheckedInPlayerCannotStart; MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf |
| Chec | I07 | First Eleven (First-E) | Not required (decision) | No on-field captain selection. | — (not built by decision) |
| Chec | I08 | First Eleven (First-E) | Implemented |  | MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow; MatchEngineTest::testNotCheckedInPlayerCannotStart; MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf |
| Chec | I09 | First Eleven (First-E) | Implemented |  | MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow; MatchEngineTest::testNotCheckedInPlayerCannotStart; MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf |
| Chec | I10 | First Eleven (First-E) | Implemented |  | MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow; MatchEngineTest::testNotCheckedInPlayerCannotStart; MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf |
| Chec | I11 | First Eleven (First-E) | Implemented |  | MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow; MatchEngineTest::testNotCheckedInPlayerCannotStart; MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf |
| Chec | I12 | First Eleven (First-E) | Implemented |  | MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow; MatchEngineTest::testNotCheckedInPlayerCannotStart; MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf |
| Chec | I13 | First Eleven (First-E) | Implemented |  | MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow; MatchEngineTest::testNotCheckedInPlayerCannotStart; MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf |
| Chec | I14 | First Eleven (First-E) | Implemented |  | MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow; MatchEngineTest::testNotCheckedInPlayerCannotStart; MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf |
| Chec | I15 | First Eleven (First-E) | Implemented |  | MatchEngineTest::testLineupConfirmationRequiredAndRejectionFlow; MatchEngineTest::testNotCheckedInPlayerCannotStart; MatchEngineTest::testFirstHalfSuspendedOnBenchLockedUntilSecondHalf |
| Chec | J01 | Pertukaran pemain (Substitution) | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; ConcurrencyTest::testConcurrentSubstitutionsRespectQuota |
| Chec | J02 | Pertukaran pemain (Substitution) | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; ConcurrencyTest::testConcurrentSubstitutionsRespectQuota |
| Chec | J03 | Pertukaran pemain (Substitution) | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; ConcurrencyTest::testConcurrentSubstitutionsRespectQuota |
| Chec | J04 | Pertukaran pemain (Substitution) | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; ConcurrencyTest::testConcurrentSubstitutionsRespectQuota |
| Chec | J05 | Pertukaran pemain (Substitution) | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; ConcurrencyTest::testConcurrentSubstitutionsRespectQuota |
| Chec | J06 | Pertukaran pemain (Substitution) | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; ConcurrencyTest::testConcurrentSubstitutionsRespectQuota |
| Chec | J07 | Pertukaran pemain (Substitution) | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; ConcurrencyTest::testConcurrentSubstitutionsRespectQuota |
| Chec | J08 | Pertukaran pemain (Substitution) | Not required (decision) | Position swaps not recorded. | — (not built by decision) |
| Chec | J09 | Pertukaran pemain (Substitution) | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; ConcurrencyTest::testConcurrentSubstitutionsRespectQuota |
| Chec | J10 | Pertukaran pemain (Substitution) | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; ConcurrencyTest::testConcurrentSubstitutionsRespectQuota |
| Chec | K01 | Injury Substitution | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Chec | K02 | Injury Substitution | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Chec | K03 | Injury Substitution | Implemented | Unlimited injury substitutions. | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Chec | K04 | Injury Substitution | Implemented | No obligation to use unused substitutes first. | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Chec | K05 | Injury Substitution | Implemented | No re-entry. | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Chec | K06 | Injury Substitution | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Chec | K07 | Injury Substitution | Implemented | No referee approval step. | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Chec | K08 | Injury Substitution | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Chec | K09 | Injury Substitution | Implemented | No medic approval step. | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Chec | K10 | Injury Substitution | Implemented |  | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Chec | L01 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L02 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L03 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L04 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L05 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L06 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L07 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L08 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L09 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L10 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L11 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L12 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L13 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L14 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L15 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L16 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | L17 | Kad dan penggantungan pemain | Not required (decision) | Suspended players are not published. | — (not built by decision) |
| Chec | L18 | Kad dan penggantungan pemain | Implemented |  | DisciplineCompetitionTest (8 discipline tests) |
| Chec | M01 | Pengurusan perlawanan | Implemented (configurable) | 15 + 15 minutes. | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M02 | Pengurusan perlawanan | Implemented (configurable) | Knockout 15 + 15; Final 30 + 30. | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M03 | Pengurusan perlawanan | Implemented (configurable) | 2–5 minutes. | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M04 | Pengurusan perlawanan | Implemented | No injury time. | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M05 | Pengurusan perlawanan | Implemented |  | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M06 | Pengurusan perlawanan | Implemented |  | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M07 | Pengurusan perlawanan | Implemented |  | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M08 | Pengurusan perlawanan | Implemented |  | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M09 | Pengurusan perlawanan | Implemented (configurable) | QF 3, SF 5, Final 5; 3rd place 5 (assumption AS-06). | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M10 | Pengurusan perlawanan | Implemented |  | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M11 | Pengurusan perlawanan | Implemented (configurable) | 5-minute grace. | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M12 | Pengurusan perlawanan | Implemented |  | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M13 | Pengurusan perlawanan | Implemented (configurable) | Minimum 9; below minimum → interrupted for Admin (assumption AS-01). | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M14 | Pengurusan perlawanan | Implemented | Both absent = 0 points each (Susulan F03); knockout → Admin decision (AS-20). | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M15 | Pengurusan perlawanan | Implemented | Resume remaining time; Admin may shorten the half. | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M16 | Pengurusan perlawanan | Implemented |  | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M17 | Pengurusan perlawanan | Implemented |  | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M18 | Pengurusan perlawanan | Implemented |  | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M19 | Pengurusan perlawanan | Implemented |  | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | M20 | Pengurusan perlawanan | Implemented |  | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Chec | N01 | Match Events dan statistik | Implemented | All "Ya" events except Man of the Match (Susulan F06). | MatchEngineTest::testGoalsOwnGoalsAndCorrectionRecalculateScore; DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | N02 | Match Events dan statistik | Superseded | Susulan F01: minute optional (captured automatically when the clock runs). | MatchEngineTest::testGoalsOwnGoalsAndCorrectionRecalculateScore; DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | N03 | Match Events dan statistik | Implemented |  | MatchEngineTest::testGoalsOwnGoalsAndCorrectionRecalculateScore; DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | N04 | Match Events dan statistik | Implemented |  | MatchEngineTest::testGoalsOwnGoalsAndCorrectionRecalculateScore; DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | N05 | Match Events dan statistik | Implemented |  | MatchEngineTest::testGoalsOwnGoalsAndCorrectionRecalculateScore; DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | N06 | Match Events dan statistik | Implemented |  | MatchEngineTest::testGoalsOwnGoalsAndCorrectionRecalculateScore; DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | N07 | Match Events dan statistik | Implemented |  | MatchEngineTest::testGoalsOwnGoalsAndCorrectionRecalculateScore; DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | N08 | Match Events dan statistik | Not required (decision) | No clean-sheet statistic. | — (not built by decision) |
| Chec | N09 | Match Events dan statistik | Implemented |  | MatchEngineTest::testGoalsOwnGoalsAndCorrectionRecalculateScore; DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | O01 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O02 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O03 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O04 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O05 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O06 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O07 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O08 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O09 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O10 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O11 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O12 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O13 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O14 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O15 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O16 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | O17 | Group Stage dan Knockout | Implemented |  | DisciplineCompetitionTest::testStandingsTieBreakersHeadToHeadAndLots; DisciplineCompetitionTest::testHeadToHeadSeparatesTwoTiedTeams; DisciplineCompetitionTest::testKnockoutGenerationAndAdvancement |
| Chec | P01 | Pengurusan venue dan jadual | Implemented |  | Manual HTTP smoke (admin pages); seed-testing fixtures generation |
| Chec | P02 | Pengurusan venue dan jadual | Implemented (configurable) | 2 fields by default; any number allowed. | Manual HTTP smoke (admin pages); seed-testing fixtures generation |
| Chec | P03 | Pengurusan venue dan jadual | Implemented |  | Manual HTTP smoke (admin pages); seed-testing fixtures generation |
| Chec | P04 | Pengurusan venue dan jadual | Implemented |  | Manual HTTP smoke (admin pages); seed-testing fixtures generation |
| Chec | P05 | Pengurusan venue dan jadual | Implemented |  | Manual HTTP smoke (admin pages); seed-testing fixtures generation |
| Chec | P06 | Pengurusan venue dan jadual | Not required (decision) | Not blocking; non-blocking warning shown. | — (not built by decision) |
| Chec | P07 | Pengurusan venue dan jadual | Not required (decision) | No minimum rest enforced (auto-scheduler keeps a field buffer). | — (not built by decision) |
| Chec | P08 | Pengurusan venue dan jadual | Implemented |  | Manual HTTP smoke (admin pages); seed-testing fixtures generation |
| Chec | P09 | Pengurusan venue dan jadual | Implemented |  | Manual HTTP smoke (admin pages); seed-testing fixtures generation |
| Chec | P10 | Pengurusan venue dan jadual | Implemented | Carnival format. | Manual HTTP smoke (admin pages); seed-testing fixtures generation |
| Chec | Q01 | Anugerah kejohanan | Implemented |  | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | Q02 | Anugerah kejohanan | Implemented |  | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | Q03 | Anugerah kejohanan | Not required (decision) | Individual awards not split by division. | — (not built by decision) |
| Chec | Q04 | Anugerah kejohanan | Implemented |  | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | Q05 | Anugerah kejohanan | Implemented | Ties decided by Admin. | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | Q06 | Anugerah kejohanan | Implemented | MVP chosen by Admin. | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | Q07 | Anugerah kejohanan | Not required (decision) | No Man of the Match. | — (not built by decision) |
| Chec | Q08 | Anugerah kejohanan | Implemented |  | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | Q09 | Anugerah kejohanan | Implemented |  | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Chec | R01 | Role dan akses pengguna | Implemented |  | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; SecurityTest::testPermissionOverrideDenyBeatsRoleDefault; SecurityTest::testUnassignedMarshalCannotOperateMatch; SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor |
| Chec | R02 | Role dan akses pengguna | Not required (decision) | Players have no accounts (invitation links, OTP for certificates). | — (not built by decision) |
| Chec | R03 | Role dan akses pengguna | Implemented |  | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; SecurityTest::testPermissionOverrideDenyBeatsRoleDefault; SecurityTest::testUnassignedMarshalCannotOperateMatch; SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor |
| Chec | R04 | Role dan akses pengguna | Implemented |  | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; SecurityTest::testPermissionOverrideDenyBeatsRoleDefault; SecurityTest::testUnassignedMarshalCannotOperateMatch; SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor |
| Chec | R05 | Role dan akses pengguna | Implemented |  | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; SecurityTest::testPermissionOverrideDenyBeatsRoleDefault; SecurityTest::testUnassignedMarshalCannotOperateMatch; SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor |
| Chec | R06 | Role dan akses pengguna | Implemented |  | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; SecurityTest::testPermissionOverrideDenyBeatsRoleDefault; SecurityTest::testUnassignedMarshalCannotOperateMatch; SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor |
| Chec | R07 | Role dan akses pengguna | Implemented |  | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; SecurityTest::testPermissionOverrideDenyBeatsRoleDefault; SecurityTest::testUnassignedMarshalCannotOperateMatch; SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor |
| Chec | R08 | Role dan akses pengguna | Implemented |  | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; SecurityTest::testPermissionOverrideDenyBeatsRoleDefault; SecurityTest::testUnassignedMarshalCannotOperateMatch; SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor |
| Chec | R09 | Role dan akses pengguna | Implemented |  | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; SecurityTest::testPermissionOverrideDenyBeatsRoleDefault; SecurityTest::testUnassignedMarshalCannotOperateMatch; SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor |
| Chec | R10 | Role dan akses pengguna | Implemented |  | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; SecurityTest::testPermissionOverrideDenyBeatsRoleDefault; SecurityTest::testUnassignedMarshalCannotOperateMatch; SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor |
| Chec | S01 | Paparan awam (Public Portal) | Implemented | All "Ya" pages; Team Profile, Suspended Players and Gallery not built (decision). | HttpEndToEndTest (public pages); MatchEngineTest::testPublicSnapshotContainsNoPersonalData; manual PII scan of public pages |
| Chec | S02 | Paparan awam (Public Portal) | Implemented |  | HttpEndToEndTest (public pages); MatchEngineTest::testPublicSnapshotContainsNoPersonalData; manual PII scan of public pages |
| Chec | S03 | Paparan awam (Public Portal) | Implemented |  | HttpEndToEndTest (public pages); MatchEngineTest::testPublicSnapshotContainsNoPersonalData; manual PII scan of public pages |
| Chec | S04 | Paparan awam (Public Portal) | Implemented |  | HttpEndToEndTest (public pages); MatchEngineTest::testPublicSnapshotContainsNoPersonalData; manual PII scan of public pages |
| Chec | S05 | Paparan awam (Public Portal) | Implemented |  | HttpEndToEndTest (public pages); MatchEngineTest::testPublicSnapshotContainsNoPersonalData; manual PII scan of public pages |
| Chec | S06 | Paparan awam (Public Portal) | Implemented |  | HttpEndToEndTest (public pages); MatchEngineTest::testPublicSnapshotContainsNoPersonalData; manual PII scan of public pages |
| Chec | S07 | Paparan awam (Public Portal) | Implemented |  | HttpEndToEndTest (public pages); MatchEngineTest::testPublicSnapshotContainsNoPersonalData; manual PII scan of public pages |
| Chec | S08 | Paparan awam (Public Portal) | Implemented |  | HttpEndToEndTest (public pages); MatchEngineTest::testPublicSnapshotContainsNoPersonalData; manual PII scan of public pages |
| Chec | S09 | Paparan awam (Public Portal) | Implemented |  | HttpEndToEndTest (public pages); MatchEngineTest::testPublicSnapshotContainsNoPersonalData; manual PII scan of public pages |
| Chec | S10 | Paparan awam (Public Portal) | Implemented |  | HttpEndToEndTest (public pages); MatchEngineTest::testPublicSnapshotContainsNoPersonalData; manual PII scan of public pages |
| Chec | T01 | Notifikasi | Implemented |  | OperationsTest::testCronJobsRunAndAreRecorded; HttpEndToEndTest (verification e-mail via file driver) |
| Chec | T02 | Notifikasi | Implemented — not verified on live service | SMTP code tested with file/memory drivers only; not against a real mail server. | OperationsTest::testCronJobsRunAndAreRecorded; HttpEndToEndTest (verification e-mail via file driver) |
| Chec | T03 | Notifikasi | Not required (decision) | No WhatsApp. | — (not built by decision) |
| Chec | T04 | Notifikasi | Implemented — not verified on live service | Web Push (VAPID, empty payload) implemented; not tested on real devices/push services. | OperationsTest::testCronJobsRunAndAreRecorded; HttpEndToEndTest (verification e-mail via file driver) |
| Chec | T05 | Notifikasi | Implemented |  | OperationsTest::testCronJobsRunAndAreRecorded; HttpEndToEndTest (verification e-mail via file driver) |
| Chec | T06 | Notifikasi | Implemented |  | OperationsTest::testCronJobsRunAndAreRecorded; HttpEndToEndTest (verification e-mail via file driver) |
| Chec | T07 | Notifikasi | Implemented |  | OperationsTest::testCronJobsRunAndAreRecorded; HttpEndToEndTest (verification e-mail via file driver) |
| Chec | T08 | Notifikasi | Implemented |  | OperationsTest::testCronJobsRunAndAreRecorded; HttpEndToEndTest (verification e-mail via file driver) |
| Chec | T09 | Notifikasi | Implemented |  | OperationsTest::testCronJobsRunAndAreRecorded; HttpEndToEndTest (verification e-mail via file driver) |
| Chec | T10 | Notifikasi | Implemented |  | OperationsTest::testCronJobsRunAndAreRecorded; HttpEndToEndTest (verification e-mail via file driver) |
| Chec | T11 | Notifikasi | Implemented |  | OperationsTest::testCronJobsRunAndAreRecorded; HttpEndToEndTest (verification e-mail via file driver) |
| Chec | U01 | Laporan dan eksport data | Implemented |  | CoreUnitTest::testSpreadsheetExportsNeutraliseFormulaInjection; CoreUnitTest::testPdfWriterProducesValidDocument; manual download of 21 reports x PDF/XLSX/CSV |
| Chec | U02 | Laporan dan eksport data | Implemented |  | CoreUnitTest::testSpreadsheetExportsNeutraliseFormulaInjection; CoreUnitTest::testPdfWriterProducesValidDocument; manual download of 21 reports x PDF/XLSX/CSV |
| Chec | U03 | Laporan dan eksport data | Implemented |  | CoreUnitTest::testSpreadsheetExportsNeutraliseFormulaInjection; CoreUnitTest::testPdfWriterProducesValidDocument; manual download of 21 reports x PDF/XLSX/CSV |
| Chec | U04 | Laporan dan eksport data | Implemented |  | CoreUnitTest::testSpreadsheetExportsNeutraliseFormulaInjection; CoreUnitTest::testPdfWriterProducesValidDocument; manual download of 21 reports x PDF/XLSX/CSV |
| Chec | U05 | Laporan dan eksport data | Implemented |  | CoreUnitTest::testSpreadsheetExportsNeutraliseFormulaInjection; CoreUnitTest::testPdfWriterProducesValidDocument; manual download of 21 reports x PDF/XLSX/CSV |
| Chec | U06 | Laporan dan eksport data | Implemented |  | CoreUnitTest::testSpreadsheetExportsNeutraliseFormulaInjection; CoreUnitTest::testPdfWriterProducesValidDocument; manual download of 21 reports x PDF/XLSX/CSV |
| Chec | U07 | Laporan dan eksport data | Implemented | Branded PDF header on official reports. | CoreUnitTest::testSpreadsheetExportsNeutraliseFormulaInjection; CoreUnitTest::testPdfWriterProducesValidDocument; manual download of 21 reports x PDF/XLSX/CSV |
| Chec | V01 | Bantahan, rayuan dan insiden | Implemented |  | DisciplineCompetitionTest::testAppealDoesNotSuspendPunishmentAndUpheldOverturns |
| Chec | V02 | Bantahan, rayuan dan insiden | Implemented (configurable) | 1 hour after the match ends. | DisciplineCompetitionTest::testAppealDoesNotSuspendPunishmentAndUpheldOverturns |
| Chec | V03 | Bantahan, rayuan dan insiden | Implemented (configurable) | RM800, refunded if upheld (Susulan B04). | DisciplineCompetitionTest::testAppealDoesNotSuspendPunishmentAndUpheldOverturns |
| Chec | V04 | Bantahan, rayuan dan insiden | Implemented |  | DisciplineCompetitionTest::testAppealDoesNotSuspendPunishmentAndUpheldOverturns |
| Chec | V05 | Bantahan, rayuan dan insiden | Implemented |  | DisciplineCompetitionTest::testAppealDoesNotSuspendPunishmentAndUpheldOverturns |
| Chec | V06 | Bantahan, rayuan dan insiden | Implemented |  | DisciplineCompetitionTest::testAppealDoesNotSuspendPunishmentAndUpheldOverturns |
| Chec | V07 | Bantahan, rayuan dan insiden | Implemented |  | DisciplineCompetitionTest::testAppealDoesNotSuspendPunishmentAndUpheldOverturns |
| Chec | V08 | Bantahan, rayuan dan insiden | Implemented |  | DisciplineCompetitionTest::testAppealDoesNotSuspendPunishmentAndUpheldOverturns |
| Chec | V09 | Bantahan, rayuan dan insiden | Implemented |  | DisciplineCompetitionTest::testAppealDoesNotSuspendPunishmentAndUpheldOverturns |
| Chec | V10 | Bantahan, rayuan dan insiden | Implemented |  | DisciplineCompetitionTest::testAppealDoesNotSuspendPunishmentAndUpheldOverturns |
| Chec | W01 | Database dan teknologi | Implemented | Responsive web app + installable PWA. | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W02 | Database dan teknologi | Partial | PHP/JS/HTML/CSS. Automated security checks pass; no independent security audit or penetration test was performed. | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W03 | Database dan teknologi | Implemented — not verified on live service | Schema written for MySQL 8 / MariaDB; executed in tests on SQLite translation only. | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W04 | Database dan teknologi | Implemented — not verified on live service | Google Sheets vault driver implemented (encrypted cells); not exercised against live Google APIs. | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W05 | Database dan teknologi | Implemented — not verified on live service | Google Drive driver implemented (encrypted blobs); not exercised against live Google APIs. | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W06 | Database dan teknologi | Documented — not performed | Namecheap deployment guide provided; not deployed. | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W07 | Database dan teknologi | Documented — not performed | Configured for fiestav1.my; not deployed. | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W08 | Database dan teknologi | Implemented | No paid services required. | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W09 | Database dan teknologi | Implemented | Daily encrypted backups via cron + manual backup; restore via CLI. | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W10 | Database dan teknologi | Partial | Marshal console offline queue + PDF paper fallback; check-in itself needs connectivity (manual check-in fallback). | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W11 | Database dan teknologi | Not required (decision) | No data migration from the old system. | — (not built by decision) |
| Chec | W12 | Database dan teknologi | Implemented |  | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W13 | Database dan teknologi | Implemented |  | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W14 | Database dan teknologi | Partial | Designed for concurrency (locks, idempotency, cacheable public API); not load-tested on the target hosting plan. | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W15 | Database dan teknologi | Implemented | Source, SQL, tests and documentation delivered. | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W16 | Database dan teknologi | Implemented (configurable) | Documents deleted 180 days after the edition (configurable). | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | W17 | Database dan teknologi | Implemented |  | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Chec | X01 | Design dan User Interface | Implemented | Bahasa Melayu (Malaysia) default + English. | CoreUnitTest::testTranslationsCompleteAndConsistent; CoreUnitTest::testDynamicTranslationFamiliesAreComplete |
| Chec | X02 | Design dan User Interface | Implemented |  | CoreUnitTest::testTranslationsCompleteAndConsistent; CoreUnitTest::testDynamicTranslationFamiliesAreComplete |
| Chec | X03 | Design dan User Interface | Partial | Poster not provided; navy/gold theme; logo, banner and colours configurable by Admin. | CoreUnitTest::testTranslationsCompleteAndConsistent; CoreUnitTest::testDynamicTranslationFamiliesAreComplete |
| Chec | X04 | Design dan User Interface | Implemented |  | CoreUnitTest::testTranslationsCompleteAndConsistent; CoreUnitTest::testDynamicTranslationFamiliesAreComplete |
| Chec | X05 | Design dan User Interface | Implemented |  | CoreUnitTest::testTranslationsCompleteAndConsistent; CoreUnitTest::testDynamicTranslationFamiliesAreComplete |
| Chec | X06 | Design dan User Interface | Implemented |  | CoreUnitTest::testTranslationsCompleteAndConsistent; CoreUnitTest::testDynamicTranslationFamiliesAreComplete |
| Chec | X07 | Design dan User Interface | Implemented |  | CoreUnitTest::testTranslationsCompleteAndConsistent; CoreUnitTest::testDynamicTranslationFamiliesAreComplete |
| Chec | X08 | Design dan User Interface | Implemented |  | CoreUnitTest::testTranslationsCompleteAndConsistent; CoreUnitTest::testDynamicTranslationFamiliesAreComplete |
| Chec | X09 | Design dan User Interface | Implemented | Branded splash screen. | CoreUnitTest::testTranslationsCompleteAndConsistent; CoreUnitTest::testDynamicTranslationFamiliesAreComplete |
| Chec | X10 | Design dan User Interface | Partial | Goal/card sounds on live pages and console (opt-in); push uses the device notification sound; no separate announcement sound. | CoreUnitTest::testTranslationsCompleteAndConsistent; CoreUnitTest::testDynamicTranslationFamiliesAreComplete |
| Chec | Y01 | System Administration | Implemented |  | SecurityTest::testAuditChainDetectsTampering; MatchEngineTest::testResultConfirmationDisputeAndFinalization |
| Chec | Y02 | System Administration | Implemented |  | SecurityTest::testAuditChainDetectsTampering; MatchEngineTest::testResultConfirmationDisputeAndFinalization |
| Chec | Y03 | System Administration | Implemented | Last sign-in, active session count and revoke per user. | SecurityTest::testAuditChainDetectsTampering; MatchEngineTest::testResultConfirmationDisputeAndFinalization |
| Chec | Y04 | System Administration | Implemented |  | SecurityTest::testAuditChainDetectsTampering; MatchEngineTest::testResultConfirmationDisputeAndFinalization |
| Chec | Y05 | System Administration | Implemented |  | SecurityTest::testAuditChainDetectsTampering; MatchEngineTest::testResultConfirmationDisputeAndFinalization |
| Chec | Y06 | System Administration | Implemented |  | SecurityTest::testAuditChainDetectsTampering; MatchEngineTest::testResultConfirmationDisputeAndFinalization |
| Chec | Y07 | System Administration | Implemented |  | SecurityTest::testAuditChainDetectsTampering; MatchEngineTest::testResultConfirmationDisputeAndFinalization |
| Chec | Y08 | System Administration | Implemented |  | SecurityTest::testAuditChainDetectsTampering; MatchEngineTest::testResultConfirmationDisputeAndFinalization |
| Chec | Y09 | System Administration | Implemented |  | SecurityTest::testAuditChainDetectsTampering; MatchEngineTest::testResultConfirmationDisputeAndFinalization |
| Chec | Y10 | System Administration | Implemented |  | SecurityTest::testAuditChainDetectsTampering; MatchEngineTest::testResultConfirmationDisputeAndFinalization |
| Susu | A01 | Pendaftaran dan akaun | Implemented | No Vice Captain account. | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Susu | A02 | Pendaftaran dan akaun | Implemented | Captain auto-registered as player. | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Susu | A03 | Pendaftaran dan akaun | Implemented | Imports from any school. | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Susu | A04 | Pendaftaran dan akaun | Implemented | Allowed when the school plays in a different category. | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Susu | A05 | Pendaftaran dan akaun | Implemented | Free-format SPM number. | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Susu | A06 | Pendaftaran dan akaun | Implemented | Import removed; Admin and captain notified. | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Susu | A07 | Pendaftaran dan akaun | Implemented | Manager name + phone. | RegistrationTest::testAlumniImportClassificationAndQuota; RegistrationTest::testImportInvalidatedWhenOriginalSchoolJoinsSameCategory; RegistrationTest::testAgeEligibilityExactBirthYear |
| Susu | B01 | Pembayaran | Implemented (configurable) | Deposit editable. | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Susu | B02 | Pembayaran | Implemented | Payment uploaded at registration. | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Susu | B03 | Pembayaran | Implemented | No refunds. | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Susu | B04 | Pembayaran | Implemented (configurable) | Protest fee refunded if upheld. | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Susu | B05 | Pembayaran | Implemented | Outstanding fees/fines block line-up submission. | RegistrationTest::testPaymentLedgerReceiptAndIdempotency; RegistrationTest::testWithdrawalForfeitsPaymentsAndFreesSlot; RegistrationTest::testPlayerRegistrationBlockedUntilDepositVerified |
| Susu | C01 | Check-in | Implemented (configurable) | 300 m. | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Susu | C02 | Check-in | Implemented | Phone or computer. | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Susu | C03 | Check-in | Implemented | No photo on the player success screen. | CheckinTest (8 tests); ConcurrencyTest::testConcurrentManualCheckinCreatesOneAttendance |
| Susu | D01 | First Eleven dan Substitution | Implemented | Fill vacancies without quota. | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Susu | D02 | First Eleven dan Substitution | Implemented | No automatic walkover; Admin review. | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Susu | D03 | First Eleven dan Substitution | Implemented | Marshal/Admin record directly. | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Susu | D04 | First Eleven dan Substitution | Implemented | No re-entry. | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Susu | D05 | First Eleven dan Substitution | Implemented | Captain can reject the line-up. | MatchEngineTest::testSubstitutionQuotaMultiplePlayersAndNoReentry; MatchEngineTest::testLateArrivalsFillVacanciesWithoutQuota |
| Susu | E01 | Kad dan penggantungan | Implemented | Heaviest sanction only. | DisciplineCompetitionTest (8 discipline tests) |
| Susu | E02 | Kad dan penggantungan | Implemented | Bench red card does not reduce players on field. | DisciplineCompetitionTest (8 discipline tests) |
| Susu | E03 | Kad dan penggantungan | Implemented | Suspension remains during appeal. | DisciplineCompetitionTest (8 discipline tests) |
| Susu | E04 | Kad dan penggantungan | Implemented | Fixed-period blacklist. | DisciplineCompetitionTest (8 discipline tests) |
| Susu | F01 | Match Management | Implemented | Minute optional. | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Susu | F02 | Match Management | Implemented | Dispute → Admin. | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Susu | F03 | Match Management | Implemented | 0 points each. | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Susu | F04 | Match Management | Implemented (configurable) | Sudden death (AS-02). | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Susu | F05 | Match Management | Implemented (configurable) | Any squad member except sent off/suspended (AS-03). | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Susu | F06 | Match Management | Implemented | No Man of the Match. | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Susu | F07 | Match Management | Implemented | Clock counts up. | MatchEngineTest (15 tests); HTTP console API flow (manual smoke) |
| Susu | G01 | Standings dan anugerah | Implemented | 3rd place match in each division. | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Susu | G02 | Standings dan anugerah | Implemented | All matches. | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Susu | G03 | Standings dan anugerah | Implemented | Shoot-out goals excluded. | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Susu | G04 | Standings dan anugerah | Implemented | Admin decides using recorded data. | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Susu | G05 | Standings dan anugerah | Implemented (configurable) | Computed by system (weights AS-04). | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Susu | G06 | Standings dan anugerah | Implemented | Per division. | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Susu | H01 | Akses dan pengurusan data | Implemented | Marshal sees name/photo/jersey/eligibility only. | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; SecurityTest::testPermissionOverrideDenyBeatsRoleDefault; SecurityTest::testUnassignedMarshalCannotOperateMatch; SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor |
| Susu | H02 | Akses dan pengurusan data | Implemented | Captain sees own team private data (logged). | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; SecurityTest::testPermissionOverrideDenyBeatsRoleDefault; SecurityTest::testUnassignedMarshalCannotOperateMatch; SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor |
| Susu | H03 | Akses dan pengurusan data | Implemented | MyKad + e-mail OTP certificate download. | DisciplineCompetitionTest::testGoldenBootExcludesOwnGoalsAndShootouts |
| Susu | H04 | Akses dan pengurusan data | Implemented | Manual historical entry. | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; SecurityTest::testPermissionOverrideDenyBeatsRoleDefault; SecurityTest::testUnassignedMarshalCannotOperateMatch; SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor |
| Susu | H05 | Akses dan pengurusan data | Implemented | 180-day document deletion; stats kept. | OperationsTest (5 tests); SecurityTest::testTestingResetRefusedOutsideTestingEnvironment |
| Susu | H06 | Akses dan pengurusan data | Documented — not performed | Configured for fiestav1.my; not deployed. | SecurityTest::testDenyByDefaultAuthorisationAcrossRoles; SecurityTest::testPermissionOverrideDenyBeatsRoleDefault; SecurityTest::testUnassignedMarshalCannotOperateMatch; SecurityTest::testCaptainCannotReadAnotherTeamsPlayersIdor |
