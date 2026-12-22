# ASF ARENA — HTTP Routes Reference

Generated from `routes/web.php` (202 routes). Authorisation is deny-by-default: every non-public route carries `auth` plus a role and/or permission middleware, and object-level checks are repeated in services (`App\Services\Policy`). JSON request/response formats are described in `API.md`.

Middleware legend: `auth` signed-in user (Admins must have MFA enrolled) · `role:a,b` allowed roles · `perm:code` RBAC permission · `stepup` recent re-authentication (5 min) · `throttle:scope,max,seconds` rate limit per IP · `module:name` module switch · `stateless` no session cookie · `public_cache` cacheable response.

All state-changing requests require a CSRF token (`_csrf` form field or `X-CSRF-Token` header) **and** a same-origin `Origin`/`Referer`.

## Public website

| Method | Path | Middleware | Handler |
|---|---|---|---|
| GET | `/` | — | `PublicController::home` |
| GET | `/about` | — | `PublicController::page` |
| GET | `/tournament` | — | `PublicController::page` |
| GET | `/rules` | — | `PublicController::page` |
| GET | `/faq` | — | `PublicController::page` |
| GET | `/contact` | — | `PublicController::page` |
| GET | `/privacy` | — | `PublicController::page` |
| GET | `/terms` | — | `PublicController::page` |
| GET | `/announcements` | — | `PublicController::announcements` |
| GET | `/matches` | — | `PublicController::matches` |
| GET | `/live` | `module:live` | `PublicController::live` |
| GET | `/match/{pid}` | — | `PublicController::match` |
| GET | `/standings` | — | `PublicController::standings` |
| GET | `/bracket` | — | `PublicController::bracket` |
| GET | `/teams` | — | `PublicController::teams` |
| GET | `/player/{pid}` | — | `PublicController::player` |
| GET | `/stats` | — | `PublicController::stats` |
| GET | `/top-scorers` | — | `PublicController::topScorers` |
| GET | `/awards` | — | `PublicController::awards` |
| GET | `/hall-of-fame` | — | `PublicController::hallOfFame` |
| GET | `/editions` | — | `PublicController::editions` |
| GET | `/register-team` | — | `PublicController::registerInfo` |
| GET | `/theme.css` | `stateless` `public_cache` | `PublicController::themeCss` |
| GET | `/verify-certificate/{code}` | `throttle:certverify,30,300` | `PublicController::verifyCertificate` |

## Public JSON API

| Method | Path | Middleware | Handler |
|---|---|---|---|
| GET | `/api/public/live` | `stateless` `public_cache` `module:live` `throttle:apilive,240,60` | `PublicController::apiLive` |
| GET | `/api/public/match/{pid}` | `stateless` `public_cache` `throttle:apimatch,240,60` | `PublicController::apiMatch` |

## Authentication & account

| Method | Path | Middleware | Handler |
|---|---|---|---|
| GET | `/login` | `guest` | `AuthController::loginForm` |
| POST | `/login` | `guest` `throttle:login,20,300` | `AuthController::login` |
| GET | `/login/mfa` | — | `AuthController::mfaForm` |
| POST | `/login/mfa` | `throttle:mfa,10,300` | `AuthController::mfa` |
| POST | `/logout` | — | `AuthController::logout` |
| GET | `/signup` | `guest` `module:registration` | `AuthController::signupForm` |
| POST | `/signup` | `guest` `module:registration` `throttle:signup,5,3600` | `AuthController::signup` |
| GET | `/verify/{token}` | `throttle:verify,20,300` | `AuthController::verify` |
| POST | `/verify/resend` | `throttle:resend,3,900` | `AuthController::resendVerification` |
| GET | `/forgot` | `guest` | `AuthController::forgotForm` |
| POST | `/forgot` | `guest` `throttle:forgot,5,900` | `AuthController::forgot` |
| GET | `/reset/{token}` | `throttle:reset,30,900` | `AuthController::resetForm` |
| POST | `/reset/{token}` | `throttle:resetpost,10,900` | `AuthController::reset` |
| GET | `/invite/{token}` | `throttle:reset,30,900` | `AuthController::resetForm` |
| POST | `/invite/{token}` | `throttle:resetpost,10,900` | `AuthController::reset` |
| GET | `/account` | `auth` | `AuthController::account` |
| POST | `/account` | `auth` | `AuthController::updateAccount` |
| POST | `/account/password` | `auth` `throttle:pwchange,10,900` | `AuthController::changePassword` |
| GET | `/account/mfa` | `auth` | `AuthController::mfaSetup` |
| POST | `/account/mfa` | `auth` `throttle:mfasetup,10,900` | `AuthController::mfaConfirm` |
| GET | `/account/step-up` | `auth` | `AuthController::stepUpForm` |
| POST | `/account/step-up` | `auth` `throttle:stepup,10,900` | `AuthController::stepUp` |
| GET | `/account/sessions` | `auth` | `AuthController::sessions` |
| POST | `/account/sessions/revoke` | `auth` | `AuthController::revokeSessions` |
| GET | `/notifications` | `auth` | `AuthController::notifications` |
| POST | `/notifications/read` | `auth` | `AuthController::markRead` |

## Other JSON endpoints

| Method | Path | Middleware | Handler |
|---|---|---|---|
| GET | `/api/notifications/latest` | `auth` `throttle:notif,120,60` | `AuthController::latestNotification` |
| POST | `/api/push/subscribe` | `auth` `module:push` `throttle:push,20,3600` | `AuthController::pushSubscribe` |
| POST | `/api/push/unsubscribe` | `auth` | `AuthController::pushUnsubscribe` |
| GET | `/api/captain/attendance` | `auth` `role:captain` `throttle:capatt,120,60` | `CaptainController::attendanceApi` |
| GET | `/api/checkin/{id}/token` | `auth` `role:super_admin,admin,marshal` `perm:checkin.operate` `throttle:qrtoken,120,60` | `MarshalController::token` |
| GET | `/api/checkin/manual-search` | `auth` `role:super_admin,admin,marshal` `perm:checkin.manual` `throttle:manualsearch,120,60` | `MarshalController::manualSearch` |
| POST | `/api/checkin/manual` | `auth` `role:super_admin,admin,marshal` `perm:checkin.manual` | `MarshalController::manual` |

## Player self-service (no account)

| Method | Path | Middleware | Handler |
|---|---|---|---|
| GET | `/join/{token}` | `throttle:join,30,900` | `SelfServiceController::joinForm` |
| POST | `/join/{token}` | `throttle:joinpost,10,900` | `SelfServiceController::join` |
| GET | `/certificates` | `module:certificates` | `SelfServiceController::certificates` |
| POST | `/certificates/request` | `module:certificates` `throttle:certreq,5,900` | `SelfServiceController::certificateRequest` |
| POST | `/certificates/verify` | `module:certificates` `throttle:certotp,10,900` | `SelfServiceController::certificateVerify` |
| GET | `/certificates/{pid}/download` | `module:certificates` `throttle:certdl,30,900` | `SelfServiceController::certificateDownload` |
| POST | `/certificates/logout` | — | `SelfServiceController::certificateLogout` |
| GET | `/privacy-request` | — | `SelfServiceController::privacyForm` |
| POST | `/privacy-request` | `throttle:privacy,3,3600` | `SelfServiceController::privacySubmit` |

## Player check-in

| Method | Path | Middleware | Handler |
|---|---|---|---|
| GET | `/c/{token}` | `module:checkin` `throttle:scan,30,60` | `CheckinController::scan` |
| GET | `/checkin` | `module:checkin` | `CheckinController::form` |
| POST | `/checkin/locate` | `module:checkin` `throttle:locate,30,60` | `CheckinController::locate` |
| POST | `/checkin/submit` | `module:checkin` `throttle:checkin,20,300` | `CheckinController::submit` |

## Captain portal

| Method | Path | Middleware | Handler |
|---|---|---|---|
| GET | `/captain` | `auth` `role:captain` | `CaptainController::dashboard` |
| GET | `/captain/team/register` | `auth` `role:captain` `module:registration` | `CaptainController::teamForm` |
| POST | `/captain/team/register` | `auth` `role:captain` `module:registration` `throttle:teamreg,10,3600` | `CaptainController::teamRegister` |
| GET | `/captain/team` | `auth` `role:captain` | `CaptainController::teamShow` |
| POST | `/captain/team` | `auth` `role:captain` | `CaptainController::teamUpdate` |
| POST | `/captain/captain-change` | `auth` `role:captain` | `CaptainController::captainChange` |
| GET | `/captain/payments` | `auth` `role:captain` | `CaptainController::payments` |
| POST | `/captain/payments` | `auth` `role:captain` `throttle:paysubmit,10,3600` | `CaptainController::paymentSubmit` |
| GET | `/captain/receipts/{id}` | `auth` `role:captain` | `CaptainController::receipt` |
| GET | `/captain/squad` | `auth` `role:captain` | `CaptainController::squad` |
| POST | `/captain/squad/confirm` | `auth` `role:captain` | `CaptainController::squadConfirm` |
| GET | `/captain/players/new` | `auth` `role:captain` | `CaptainController::playerForm` |
| POST | `/captain/players` | `auth` `role:captain` `throttle:playercreate,60,3600` | `CaptainController::playerCreate` |
| GET | `/captain/players/{id}` | `auth` `role:captain` | `CaptainController::playerShow` |
| GET | `/captain/players/{id}/edit` | `auth` `role:captain` | `CaptainController::playerEditForm` |
| POST | `/captain/players/{id}/edit` | `auth` `role:captain` | `CaptainController::playerEdit` |
| POST | `/captain/players/{id}/remove` | `auth` `role:captain` | `CaptainController::playerRemove` |
| POST | `/captain/invitations` | `auth` `role:captain` `throttle:invite,30,3600` | `CaptainController::inviteCreate` |
| POST | `/captain/invitations/{id}/revoke` | `auth` `role:captain` | `CaptainController::inviteRevoke` |
| POST | `/captain/amendments` | `auth` `role:captain` | `CaptainController::amendment` |
| GET | `/captain/attendance` | `auth` `role:captain` | `CaptainController::attendance` |
| GET | `/captain/matches` | `auth` `role:captain` | `CaptainController::matches` |
| GET | `/captain/matches/{id}` | `auth` `role:captain` | `CaptainController::match` |
| POST | `/captain/lineups/{id}` | `auth` `role:captain` | `CaptainController::lineupDecision` |
| POST | `/captain/matches/{id}/result` | `auth` `role:captain` | `CaptainController::resultDecision` |
| POST | `/captain/matches/{id}/protest` | `auth` `role:captain` `module:protests` | `CaptainController::protest` |
| GET | `/captain/discipline` | `auth` `role:captain` | `CaptainController::discipline` |
| POST | `/captain/appeals` | `auth` `role:captain` `module:appeals` | `CaptainController::appeal` |
| GET | `/captain/reports` | `auth` `role:captain` | `CaptainController::reports` |
| GET | `/captain/reports/{code}` | `auth` `role:captain` `throttle:capreport,60,3600` | `CaptainController::report` |
| GET | `/captain/team-sheet.pdf` | `auth` `role:captain` | `CaptainController::teamSheet` |

## Marshal

| Method | Path | Middleware | Handler |
|---|---|---|---|
| GET | `/marshal` | `auth` `role:super_admin,admin,marshal` | `MarshalController::dashboard` |
| GET | `/marshal/checkin` | `auth` `role:super_admin,admin,marshal` `perm:checkin.operate` | `MarshalController::checkin` |
| POST | `/marshal/checkin/open` | `auth` `role:super_admin,admin,marshal` `perm:checkin.operate` | `MarshalController::openSession` |
| POST | `/marshal/checkin/{id}/close` | `auth` `role:super_admin,admin,marshal` `perm:checkin.operate` | `MarshalController::closeSession` |
| GET | `/marshal/checkin/{id}/display` | `auth` `role:super_admin,admin,marshal` `perm:checkin.operate` | `MarshalController::display` |
| GET | `/marshal/photo/{id}` | `auth` `role:super_admin,admin,marshal` | `MarshalController::photo` |
| GET | `/marshal/match/{id}` | `auth` `role:super_admin,admin,marshal` `perm:match.operate` | `MarshalController::console` |
| GET | `/marshal/match/{id}/report.pdf` | `auth` `role:super_admin,admin,marshal` `perm:match.operate` | `MarshalController::matchReport` |
| GET | `/marshal/match/{id}/sheet.pdf` | `auth` `role:super_admin,admin,marshal` `perm:match.operate` | `MarshalController::matchSheet` |
| GET | `/marshal/incidents` | `auth` `role:super_admin,admin,marshal` `perm:incident.report` | `MarshalController::incidents` |
| POST | `/marshal/incidents` | `auth` `role:super_admin,admin,marshal` `perm:incident.report` `throttle:incident,30,3600` | `MarshalController::incidentCreate` |

## Match console JSON API (Marshal/Admin)

| Method | Path | Middleware | Handler |
|---|---|---|---|
| GET | `/api/match/{id}/console` | `auth` `role:super_admin,admin,marshal` `perm:match.operate` `throttle:console,600,60` | `MatchApiController::console` |
| POST | `/api/match/{id}/prepare` | `auth` `role:super_admin,admin,marshal` `perm:match.operate` | `MatchApiController::prepare` |
| POST | `/api/match/{id}/lineup` | `auth` `role:super_admin,admin,marshal` `perm:match.operate` | `MatchApiController::lineup` |
| POST | `/api/match/{id}/lineup-teammate` | `auth` `role:super_admin,admin,marshal` `perm:match.operate` | `MatchApiController::lineupTeammate` |
| POST | `/api/match/{id}/control` | `auth` `role:super_admin,admin,marshal` `perm:match.operate` | `MatchApiController::control` |
| POST | `/api/match/{id}/event` | `auth` `role:super_admin,admin,marshal` `perm:match.operate` | `MatchApiController::event` |
| POST | `/api/match/{id}/event/void` | `auth` `role:super_admin,admin,marshal` `perm:match.operate` | `MatchApiController::voidEvent` |
| POST | `/api/match/{id}/substitution` | `auth` `role:super_admin,admin,marshal` `perm:match.operate` | `MatchApiController::substitution` |
| POST | `/api/match/{id}/substitution/revert` | `auth` `role:super_admin,admin,marshal` `perm:match.operate` | `MatchApiController::revertSub` |
| POST | `/api/match/{id}/shootout` | `auth` `role:super_admin,admin,marshal` `perm:match.operate` | `MatchApiController::shootout` |

## Administration

| Method | Path | Middleware | Handler |
|---|---|---|---|
| GET | `/admin` | `auth` `role:super_admin,admin` | `AdminController::dashboard` |
| GET | `/admin/editions` | `auth` `role:super_admin,admin` `perm:edition.manage` | `AdminController::editions` |
| POST | `/admin/editions` | `auth` `role:super_admin,admin` `perm:edition.manage` | `AdminController::editionCreate` |
| GET | `/admin/editions/{id}` | `auth` `role:super_admin,admin` `perm:edition.manage` | `AdminController::edition` |
| POST | `/admin/editions/{id}` | `auth` `role:super_admin,admin` `perm:edition.manage` | `AdminController::editionUpdate` |
| POST | `/admin/editions/{id}/action` | `auth` `role:super_admin,admin` `perm:edition.manage` | `AdminController::editionAction` |
| POST | `/admin/editions/{id}/categories` | `auth` `role:super_admin,admin` `perm:edition.manage` | `AdminController::categorySave` |
| POST | `/admin/editions/{id}/windows` | `auth` `role:super_admin,admin` `perm:edition.manage` | `AdminController::windowsSave` |
| POST | `/admin/editions/{id}/rules` | `auth` `role:super_admin,admin` `perm:edition.manage` `stepup` | `AdminController::rulesSave` |
| POST | `/admin/editions/{id}/knockout` | `auth` `role:super_admin,admin` `perm:edition.manage` | `AdminController::knockoutSave` |
| GET | `/admin/directory` | `auth` `role:super_admin,admin` | `AdminController::directory` |
| POST | `/admin/schools` | `auth` `role:super_admin,admin` `perm:school.manage` | `AdminController::schoolCreate` |
| POST | `/admin/schools/{id}/alias` | `auth` `role:super_admin,admin` `perm:school.manage` | `AdminController::schoolAlias` |
| POST | `/admin/schools/{id}/toggle` | `auth` `role:super_admin,admin` `perm:school.manage` | `AdminController::schoolToggle` |
| POST | `/admin/venues` | `auth` `role:super_admin,admin` `perm:venue.manage` | `AdminController::venueSave` |
| POST | `/admin/fields` | `auth` `role:super_admin,admin` `perm:venue.manage` | `AdminController::fieldSave` |
| POST | `/admin/fields/{id}/toggle` | `auth` `role:super_admin,admin` `perm:venue.manage` | `AdminController::fieldToggle` |
| GET | `/admin/captains` | `auth` `role:super_admin,admin` `perm:captain.approve` | `AdminRegistrationController::captains` |
| POST | `/admin/captains/{id}/decide` | `auth` `role:super_admin,admin` `perm:captain.approve` | `AdminRegistrationController::captainDecide` |
| GET | `/admin/captains/{id}/photo` | `auth` `role:super_admin,admin` `perm:captain.approve` | `AdminRegistrationController::captainPhoto` |
| GET | `/admin/teams` | `auth` `role:super_admin,admin` `perm:team.manage` | `AdminRegistrationController::teams` |
| GET | `/admin/teams/new` | `auth` `role:super_admin,admin` `perm:team.manage` | `AdminRegistrationController::teamNewForm` |
| POST | `/admin/teams/new` | `auth` `role:super_admin,admin` `perm:team.manage` | `AdminRegistrationController::teamNew` |
| GET | `/admin/teams/{id}` | `auth` `role:super_admin,admin` `perm:team.manage` | `AdminRegistrationController::team` |
| POST | `/admin/teams/{id}/action` | `auth` `role:super_admin,admin` `perm:team.manage` | `AdminRegistrationController::teamAction` |
| GET | `/admin/teams/{id}/players/new` | `auth` `role:super_admin,admin` `perm:team.manage` | `AdminRegistrationController::playerNewForm` |
| POST | `/admin/teams/{id}/players` | `auth` `role:super_admin,admin` `perm:team.manage` | `AdminRegistrationController::playerNew` |
| GET | `/admin/players` | `auth` `role:super_admin,admin` `perm:player.verify` | `AdminRegistrationController::players` |
| GET | `/admin/players/{id}` | `auth` `role:super_admin,admin` `perm:player.verify` | `AdminRegistrationController::player` |
| POST | `/admin/players/{id}/action` | `auth` `role:super_admin,admin` `perm:player.verify` | `AdminRegistrationController::playerAction` |
| GET | `/admin/documents/{id}` | `auth` `role:super_admin,admin` `perm:player.verify` | `AdminRegistrationController::document` |
| POST | `/admin/documents/{id}/action` | `auth` `role:super_admin,admin` `perm:player.verify` | `AdminRegistrationController::documentAction` |
| GET | `/admin/amendments` | `auth` `role:super_admin,admin` `perm:player.verify` | `AdminRegistrationController::amendments` |
| POST | `/admin/amendments/{id}` | `auth` `role:super_admin,admin` `perm:player.verify` | `AdminRegistrationController::amendmentDecide` |
| GET | `/admin/payments` | `auth` `role:super_admin,admin` `perm:payment.verify` | `AdminRegistrationController::payments` |
| POST | `/admin/payments/{id}` | `auth` `role:super_admin,admin` `perm:payment.verify` | `AdminRegistrationController::paymentDecide` |
| GET | `/admin/payments/{id}/receipt` | `auth` `role:super_admin,admin` `perm:payment.verify` | `AdminRegistrationController::receipt` |
| POST | `/admin/fines/{id}/waive` | `auth` `role:super_admin,admin` `perm:payment.verify` `stepup` | `AdminRegistrationController::fineWaive` |
| POST | `/admin/refunds/{id}/processed` | `auth` `role:super_admin,admin` `perm:payment.verify` `stepup` | `AdminRegistrationController::refundProcessed` |
| GET | `/admin/competition` | `auth` `role:super_admin,admin` `perm:match.schedule` | `AdminCompetitionController::competition` |
| POST | `/admin/competition` | `auth` `role:super_admin,admin` `perm:match.schedule` | `AdminCompetitionController::competitionAction` |
| GET | `/admin/matches` | `auth` `role:super_admin,admin` `perm:match.schedule` | `AdminCompetitionController::matches` |
| POST | `/admin/matches/auto-schedule` | `auth` `role:super_admin,admin` `perm:match.schedule` | `AdminCompetitionController::autoSchedule` |
| GET | `/admin/matches/{id}` | `auth` `role:super_admin,admin` `perm:match.schedule` | `AdminCompetitionController::match` |
| POST | `/admin/matches/{id}/schedule` | `auth` `role:super_admin,admin` `perm:match.schedule` | `AdminCompetitionController::schedule` |
| POST | `/admin/matches/{id}/marshal` | `auth` `role:super_admin,admin` `perm:match.assign` | `AdminCompetitionController::assignMarshal` |
| POST | `/admin/matches/{id}/action` | `auth` `role:super_admin,admin` `perm:match.admin` | `AdminCompetitionController::matchAction` |
| GET | `/admin/discipline` | `auth` `role:super_admin,admin` `perm:discipline.manage` | `AdminCompetitionController::discipline` |
| POST | `/admin/discipline` | `auth` `role:super_admin,admin` `perm:discipline.manage` | `AdminCompetitionController::disciplineAction` |
| GET | `/admin/awards` | `auth` `role:super_admin,admin` `perm:award.manage` | `AdminCompetitionController::awards` |
| POST | `/admin/awards` | `auth` `role:super_admin,admin` `perm:award.manage` | `AdminCompetitionController::awardsAction` |
| GET | `/admin/users` | `auth` `role:super_admin,admin` `perm:system.users` | `AdminSystemController::users` |
| POST | `/admin/users` | `auth` `role:super_admin,admin` `perm:system.users` `stepup` | `AdminSystemController::userCreate` |
| GET | `/admin/users/{id}` | `auth` `role:super_admin,admin` `perm:system.users` | `AdminSystemController::userShow` |
| POST | `/admin/users/{id}/action` | `auth` `role:super_admin,admin` `perm:system.users` | `AdminSystemController::userAction` |
| GET | `/admin/content` | `auth` `role:super_admin,admin` `perm:content.manage` | `AdminSystemController::content` |
| POST | `/admin/content/announce` | `auth` `role:super_admin,admin` `perm:content.manage` | `AdminSystemController::announce` |
| POST | `/admin/content/announcements/{id}/unpublish` | `auth` `role:super_admin,admin` `perm:content.manage` | `AdminSystemController::announcementDelete` |
| POST | `/admin/content/sponsors` | `auth` `role:super_admin,admin` `perm:content.manage` | `AdminSystemController::sponsorSave` |
| POST | `/admin/content/sponsors/{id}/toggle` | `auth` `role:super_admin,admin` `perm:content.manage` | `AdminSystemController::sponsorToggle` |
| POST | `/admin/content/pages` | `auth` `role:super_admin,admin` `perm:content.manage` | `AdminSystemController::pagesSave` |
| GET | `/admin/reports` | `auth` `role:super_admin,admin` `perm:report.view` | `AdminSystemController::reports` |
| GET | `/admin/reports/{code}` | `auth` `role:super_admin,admin` `perm:report.view` `throttle:adminreport,120,3600` | `AdminSystemController::report` |
| GET | `/admin/privacy` | `auth` `role:super_admin,admin` `perm:privacy.manage` | `AdminSystemController::privacy` |
| POST | `/admin/privacy/{id}/close` | `auth` `role:super_admin,admin` `perm:privacy.manage` `stepup` | `AdminSystemController::privacyClose` |
| GET | `/admin/system` | `auth` `role:super_admin,admin` `perm:system.health` | `AdminSystemController::system` |
| POST | `/admin/system` | `auth` `role:super_admin,admin` `perm:system.settings` | `AdminSystemController::systemSave` |
| GET | `/admin/system/health` | `auth` `role:super_admin,admin` `perm:system.health` | `AdminSystemController::health` |
| GET | `/admin/system/audit` | `auth` `role:super_admin,admin` `perm:system.audit` | `AdminSystemController::audit` |
| GET | `/admin/system/jobs` | `auth` `role:super_admin,admin` `perm:system.health` | `AdminSystemController::jobs` |
| POST | `/admin/system/jobs/run` | `auth` `role:super_admin,admin` `perm:system.health` `throttle:jobsrun,10,600` | `AdminSystemController::jobsRun` |
| POST | `/admin/system/jobs/{id}/retry` | `auth` `role:super_admin,admin` `perm:system.health` | `AdminSystemController::jobRetry` |
| GET | `/admin/system/backups` | `auth` `role:super_admin,admin` `perm:system.backup` | `AdminSystemController::backups` |
| POST | `/admin/system/backups` | `auth` `role:super_admin,admin` `perm:system.backup` `throttle:backup,5,3600` | `AdminSystemController::backupCreate` |
| GET | `/admin/system/backups/{id}/download` | `auth` `role:super_admin,admin` `perm:system.backup` | `AdminSystemController::backupDownload` |
| GET | `/admin/system/google/connect` | `auth` `role:super_admin,admin` `role:super_admin` `perm:system.security` | `AdminSystemController::googleConnect` |
| GET | `/admin/system/google/callback` | `auth` `role:super_admin,admin` `role:super_admin` `perm:system.security` | `AdminSystemController::googleCallback` |
| POST | `/admin/system/testing-reset` | `auth` `role:super_admin,admin` `role:super_admin` `perm:system.testing_reset` | `AdminSystemController::testingReset` |

