<?php
declare(strict_types=1);

/**
 * Route table. Authorization is DENY-BY-DEFAULT: every non-public route carries
 * `auth` plus a role and/or permission middleware. Object-level checks (IDOR)
 * are enforced again inside services via App\Services\Policy.
 *
 * Middleware: stateless | public_cache | guest | auth | role:a,b | perm:code |
 *             stepup | throttle:scope,max,windowSeconds | module:name
 */

use App\Controllers\AdminCompetitionController as AC;
use App\Controllers\AdminController as AD;
use App\Controllers\AdminRegistrationController as AR;
use App\Controllers\AdminSystemController as AS_;
use App\Controllers\AuthController as AU;
use App\Controllers\CaptainController as CP;
use App\Controllers\CheckinController as CK;
use App\Controllers\MarshalController as MR;
use App\Controllers\MatchApiController as MA;
use App\Controllers\PublicController as PB;
use App\Controllers\SelfServiceController as SS;
use App\Core\Router;

return static function (Router $r): void {
    // ------------------------------------------------------------------ public website
    $r->get('/', [PB::class, 'home']);
    foreach (['about', 'tournament', 'rules', 'faq', 'contact', 'privacy', 'terms'] as $p) {
        $r->get('/' . $p, [PB::class, 'page']);
    }
    $r->get('/announcements', [PB::class, 'announcements']);
    $r->get('/matches', [PB::class, 'matches']);
    $r->get('/live', [PB::class, 'live'], ['module:live']);
    $r->get('/match/{pid}', [PB::class, 'match']);
    $r->get('/standings', [PB::class, 'standings']);
    $r->get('/bracket', [PB::class, 'bracket']);
    $r->get('/teams', [PB::class, 'teams']);
    $r->get('/player/{pid}', [PB::class, 'player']);
    $r->get('/stats', [PB::class, 'stats']);
    $r->get('/top-scorers', [PB::class, 'topScorers']);
    $r->get('/awards', [PB::class, 'awards']);
    $r->get('/hall-of-fame', [PB::class, 'hallOfFame']);
    $r->get('/editions', [PB::class, 'editions']);
    $r->get('/register-team', [PB::class, 'registerInfo']);
    $r->get('/theme.css', [PB::class, 'themeCss'], ['stateless', 'public_cache']);
    $r->get('/verify-certificate/{code}', [PB::class, 'verifyCertificate'], ['throttle:certverify,30,300']);

    // Public JSON (no session, cacheable, PII-free snapshots)
    $r->get('/api/public/live', [PB::class, 'apiLive'], ['stateless', 'public_cache', 'module:live', 'throttle:apilive,240,60']);
    $r->get('/api/public/match/{pid}', [PB::class, 'apiMatch'], ['stateless', 'public_cache', 'throttle:apimatch,240,60']);

    // ------------------------------------------------------------------ authentication
    $r->get('/login', [AU::class, 'loginForm'], ['guest']);
    $r->post('/login', [AU::class, 'login'], ['guest', 'throttle:login,20,300', 'turnstile']);
    $r->get('/login/mfa', [AU::class, 'mfaForm']);
    $r->post('/login/mfa', [AU::class, 'mfa'], ['throttle:mfa,10,300']);
    $r->post('/logout', [AU::class, 'logout']);
    $r->get('/signup', [AU::class, 'signupForm'], ['guest', 'module:registration']);
    $r->post('/signup', [AU::class, 'signup'], ['guest', 'module:registration', 'throttle:signup,5,3600', 'turnstile']);
    $r->get('/verify/{token}', [AU::class, 'verify'], ['throttle:verify,20,300']);
    $r->post('/verify/resend', [AU::class, 'resendVerification'], ['throttle:resend,3,900']);
    $r->get('/forgot', [AU::class, 'forgotForm'], ['guest']);
    $r->post('/forgot', [AU::class, 'forgot'], ['guest', 'throttle:forgot,5,900', 'turnstile']);
    foreach (['reset', 'invite'] as $p) {
        $r->get('/' . $p . '/{token}', [AU::class, 'resetForm'], ['throttle:reset,30,900']);
        $r->post('/' . $p . '/{token}', [AU::class, 'reset'], ['throttle:resetpost,10,900']);
    }

    // ------------------------------------------------------------------ account (any signed-in user)
    $r->group(['auth'], function (Router $r) {
        $r->get('/account', [AU::class, 'account']);
        $r->post('/account', [AU::class, 'updateAccount']);
        $r->post('/account/password', [AU::class, 'changePassword'], ['throttle:pwchange,10,900']);
        $r->get('/account/mfa', [AU::class, 'mfaSetup']);
        $r->post('/account/mfa', [AU::class, 'mfaConfirm'], ['throttle:mfasetup,10,900']);
        $r->get('/account/step-up', [AU::class, 'stepUpForm']);
        $r->post('/account/step-up', [AU::class, 'stepUp'], ['throttle:stepup,10,900']);
        $r->get('/account/sessions', [AU::class, 'sessions']);
        $r->post('/account/sessions/revoke', [AU::class, 'revokeSessions']);
        $r->get('/notifications', [AU::class, 'notifications']);
        $r->post('/notifications/read', [AU::class, 'markRead']);
        $r->get('/api/notifications/latest', [AU::class, 'latestNotification'], ['throttle:notif,120,60']);
        $r->post('/api/push/subscribe', [AU::class, 'pushSubscribe'], ['module:push', 'throttle:push,20,3600']);
        $r->post('/api/push/unsubscribe', [AU::class, 'pushUnsubscribe']);
    });

    // ------------------------------------------------------------------ player self-service (no account)
    $r->get('/join/{token}', [SS::class, 'joinForm'], ['throttle:join,30,900']);
    $r->post('/join/{token}', [SS::class, 'join'], ['throttle:joinpost,10,900']);
    $r->get('/certificates', [SS::class, 'certificates'], ['module:certificates']);
    $r->post('/certificates/request', [SS::class, 'certificateRequest'], ['module:certificates', 'throttle:certreq,5,900', 'turnstile']);
    $r->post('/certificates/verify', [SS::class, 'certificateVerify'], ['module:certificates', 'throttle:certotp,10,900']);
    $r->get('/certificates/{pid}/download', [SS::class, 'certificateDownload'], ['module:certificates', 'throttle:certdl,30,900']);
    $r->post('/certificates/logout', [SS::class, 'certificateLogout']);
    $r->get('/privacy-request', [SS::class, 'privacyForm']);
    $r->post('/privacy-request', [SS::class, 'privacySubmit'], ['throttle:privacy,3,3600']);

    // ------------------------------------------------------------------ player check-in (QR → location → MyKad)
    $r->get('/c/{token}', [CK::class, 'scan'], ['module:checkin', 'throttle:scanip,1200,60', 'throttle:scan,30,60,session']);
    $r->get('/checkin', [CK::class, 'form'], ['module:checkin']);
    $r->post('/checkin/locate', [CK::class, 'locate'], ['module:checkin', 'throttle:locateip,1200,60', 'throttle:locate,30,60,session']);
    $r->post('/checkin/submit', [CK::class, 'submit'], ['module:checkin', 'throttle:checkinip,1500,300', 'throttle:checkin,10,300,session']);

    // ------------------------------------------------------------------ captain portal
    $r->group(['auth', 'role:captain'], function (Router $r) {
        $r->get('', [CP::class, 'dashboard']);
        $r->get('/team/register', [CP::class, 'teamForm'], ['module:registration']);
        $r->post('/team/register', [CP::class, 'teamRegister'], ['module:registration', 'throttle:teamreg,10,3600']);
        $r->get('/team', [CP::class, 'teamShow']);
        $r->post('/team', [CP::class, 'teamUpdate']);
        $r->post('/captain-change', [CP::class, 'captainChange']);
        $r->get('/payments', [CP::class, 'payments']);
        $r->post('/payments', [CP::class, 'paymentSubmit'], ['throttle:paysubmit,10,3600']);
        $r->get('/receipts/{id}', [CP::class, 'receipt']);
        $r->get('/squad', [CP::class, 'squad']);
        $r->post('/squad/confirm', [CP::class, 'squadConfirm']);
        $r->get('/players/new', [CP::class, 'playerForm']);
        $r->post('/players', [CP::class, 'playerCreate'], ['throttle:playercreate,60,3600']);
        $r->get('/players/{id}', [CP::class, 'playerShow']);
        $r->get('/players/{id}/edit', [CP::class, 'playerEditForm']);
        $r->post('/players/{id}/edit', [CP::class, 'playerEdit']);
        $r->post('/players/{id}/remove', [CP::class, 'playerRemove']);
        $r->post('/invitations', [CP::class, 'inviteCreate'], ['throttle:invite,30,3600']);
        $r->post('/invitations/{id}/revoke', [CP::class, 'inviteRevoke']);
        $r->post('/amendments', [CP::class, 'amendment']);
        $r->get('/attendance', [CP::class, 'attendance']);
        $r->get('/matches', [CP::class, 'matches']);
        $r->get('/matches/{id}', [CP::class, 'match']);
        $r->post('/lineups/{id}', [CP::class, 'lineupDecision']);
        $r->post('/matches/{id}/result', [CP::class, 'resultDecision']);
        $r->post('/matches/{id}/protest', [CP::class, 'protest'], ['module:protests']);
        $r->get('/discipline', [CP::class, 'discipline']);
        $r->post('/appeals', [CP::class, 'appeal'], ['module:appeals']);
        $r->get('/reports', [CP::class, 'reports']);
        $r->get('/reports/{code}', [CP::class, 'report'], ['throttle:capreport,60,3600']);
        $r->get('/team-sheet.pdf', [CP::class, 'teamSheet']);
    }, '/captain');
    $r->get('/api/captain/attendance', [CP::class, 'attendanceApi'], ['auth', 'role:captain', 'throttle:capatt,120,60']);

    // ------------------------------------------------------------------ marshal
    $staff = ['auth', 'role:super_admin,admin,marshal'];
    $r->group($staff, function (Router $r) {
        $r->get('', [MR::class, 'dashboard']);
        $r->get('/checkin', [MR::class, 'checkin'], ['perm:checkin.operate']);
        $r->post('/checkin/open', [MR::class, 'openSession'], ['perm:checkin.operate']);
        $r->post('/checkin/{id}/close', [MR::class, 'closeSession'], ['perm:checkin.operate']);
        $r->get('/checkin/{id}/display', [MR::class, 'display'], ['perm:checkin.operate']);
        $r->get('/photo/{id}', [MR::class, 'photo']);
        $r->get('/match/{id}', [MR::class, 'console'], ['perm:match.operate']);
        $r->get('/match/{id}/report.pdf', [MR::class, 'matchReport'], ['perm:match.operate']);
        $r->get('/match/{id}/sheet.pdf', [MR::class, 'matchSheet'], ['perm:match.operate']);
        $r->get('/incidents', [MR::class, 'incidents'], ['perm:incident.report']);
        $r->post('/incidents', [MR::class, 'incidentCreate'], ['perm:incident.report', 'throttle:incident,30,3600']);
    }, '/marshal');
    $r->group($staff, function (Router $r) {
        $r->get('/checkin/{id}/token', [MR::class, 'token'], ['perm:checkin.operate', 'throttle:qrtoken,120,60']);
        $r->get('/checkin/manual-search', [MR::class, 'manualSearch'], ['perm:checkin.manual', 'throttle:manualsearch,120,60']);
        $r->post('/checkin/manual', [MR::class, 'manual'], ['perm:checkin.manual']);
        // Match console API (server authoritative; Policy::requireMatchOperator checks assignment)
        $r->get('/match/{id}/console', [MA::class, 'console'], ['perm:match.operate', 'throttle:console,600,60']);
        $r->post('/match/{id}/prepare', [MA::class, 'prepare'], ['perm:match.operate']);
        $r->post('/match/{id}/lineup', [MA::class, 'lineup'], ['perm:match.operate']);
        $r->post('/match/{id}/lineup-teammate', [MA::class, 'lineupTeammate'], ['perm:match.operate']);
        $r->post('/match/{id}/control', [MA::class, 'control'], ['perm:match.operate']);
        $r->post('/match/{id}/event', [MA::class, 'event'], ['perm:match.operate']);
        $r->post('/match/{id}/event/void', [MA::class, 'voidEvent'], ['perm:match.operate']);
        $r->post('/match/{id}/substitution', [MA::class, 'substitution'], ['perm:match.operate']);
        $r->post('/match/{id}/substitution/revert', [MA::class, 'revertSub'], ['perm:match.operate']);
        $r->post('/match/{id}/shootout', [MA::class, 'shootout'], ['perm:match.operate']);
    }, '/api');

    // ------------------------------------------------------------------ administration
    $r->group(['auth', 'role:super_admin,admin'], function (Router $r) {
        $r->get('', [AD::class, 'dashboard']);

        // Editions, categories, windows, rules, knockout structure
        $r->get('/editions', [AD::class, 'editions'], ['perm:edition.manage']);
        $r->post('/editions', [AD::class, 'editionCreate'], ['perm:edition.manage']);
        $r->get('/editions/{id}', [AD::class, 'edition'], ['perm:edition.manage']);
        $r->post('/editions/{id}', [AD::class, 'editionUpdate'], ['perm:edition.manage']);
        $r->post('/editions/{id}/action', [AD::class, 'editionAction'], ['perm:edition.manage']);
        $r->post('/editions/{id}/categories', [AD::class, 'categorySave'], ['perm:edition.manage']);
        $r->post('/editions/{id}/windows', [AD::class, 'windowsSave'], ['perm:edition.manage']);
        $r->post('/editions/{id}/rules', [AD::class, 'rulesSave'], ['perm:edition.manage', 'stepup']);
        $r->post('/editions/{id}/knockout', [AD::class, 'knockoutSave'], ['perm:edition.manage']);

        // Directory: schools, aliases, venues, fields
        $r->get('/directory', [AD::class, 'directory']);
        $r->post('/schools', [AD::class, 'schoolCreate'], ['perm:school.manage']);
        $r->post('/schools/{id}/alias', [AD::class, 'schoolAlias'], ['perm:school.manage']);
        $r->post('/schools/{id}/toggle', [AD::class, 'schoolToggle'], ['perm:school.manage']);
        $r->post('/venues', [AD::class, 'venueSave'], ['perm:venue.manage']);
        $r->post('/fields', [AD::class, 'fieldSave'], ['perm:venue.manage']);
        $r->post('/fields/{id}/toggle', [AD::class, 'fieldToggle'], ['perm:venue.manage']);

        // Registration verification
        $r->get('/captains', [AR::class, 'captains'], ['perm:captain.approve']);
        $r->post('/captains/{id}/decide', [AR::class, 'captainDecide'], ['perm:captain.approve']);
        $r->get('/captains/{id}/photo', [AR::class, 'captainPhoto'], ['perm:captain.approve']);
        $r->get('/teams', [AR::class, 'teams'], ['perm:team.manage']);
        $r->get('/teams/new', [AR::class, 'teamNewForm'], ['perm:team.manage']);
        $r->post('/teams/new', [AR::class, 'teamNew'], ['perm:team.manage']);
        $r->get('/teams/{id}', [AR::class, 'team'], ['perm:team.manage']);
        $r->post('/teams/{id}/action', [AR::class, 'teamAction'], ['perm:team.manage']);
        $r->get('/teams/{id}/players/new', [AR::class, 'playerNewForm'], ['perm:team.manage']);
        $r->post('/teams/{id}/players', [AR::class, 'playerNew'], ['perm:team.manage']);
        $r->get('/players', [AR::class, 'players'], ['perm:player.verify']);
        $r->get('/players/{id}', [AR::class, 'player'], ['perm:player.verify']);
        $r->post('/players/{id}/action', [AR::class, 'playerAction'], ['perm:player.verify']);
        $r->get('/documents/{id}', [AR::class, 'document'], ['perm:player.verify']);
        $r->post('/documents/{id}/action', [AR::class, 'documentAction'], ['perm:player.verify']);
        $r->get('/amendments', [AR::class, 'amendments'], ['perm:player.verify']);
        $r->post('/amendments/{id}', [AR::class, 'amendmentDecide'], ['perm:player.verify']);

        // Payments & finance
        $r->get('/payments', [AR::class, 'payments'], ['perm:payment.verify']);
        $r->post('/payments/{id}', [AR::class, 'paymentDecide'], ['perm:payment.verify']);
        $r->get('/payments/{id}/receipt', [AR::class, 'receipt'], ['perm:payment.verify']);
        $r->post('/fines/{id}/waive', [AR::class, 'fineWaive'], ['perm:payment.verify', 'stepup']);
        $r->post('/refunds/{id}/processed', [AR::class, 'refundProcessed'], ['perm:payment.verify', 'stepup']);

        // Competition
        $r->get('/competition', [AC::class, 'competition'], ['perm:match.schedule']);
        $r->post('/competition', [AC::class, 'competitionAction'], ['perm:match.schedule']);
        $r->get('/matches', [AC::class, 'matches'], ['perm:match.schedule']);
        $r->post('/matches/auto-schedule', [AC::class, 'autoSchedule'], ['perm:match.schedule']);
        $r->get('/matches/{id}', [AC::class, 'match'], ['perm:match.schedule']);
        $r->post('/matches/{id}/schedule', [AC::class, 'schedule'], ['perm:match.schedule']);
        $r->post('/matches/{id}/marshal', [AC::class, 'assignMarshal'], ['perm:match.assign']);
        $r->post('/matches/{id}/action', [AC::class, 'matchAction'], ['perm:match.admin']);
        $r->get('/discipline', [AC::class, 'discipline'], ['perm:discipline.manage']);
        $r->post('/discipline', [AC::class, 'disciplineAction'], ['perm:discipline.manage']);
        $r->get('/awards', [AC::class, 'awards'], ['perm:award.manage']);
        $r->post('/awards', [AC::class, 'awardsAction'], ['perm:award.manage']);

        // Users & permissions
        $r->get('/users', [AS_::class, 'users'], ['perm:system.users']);
        $r->post('/users', [AS_::class, 'userCreate'], ['perm:system.users', 'stepup']);
        $r->get('/users/{id}', [AS_::class, 'userShow'], ['perm:system.users']);
        $r->post('/users/{id}/action', [AS_::class, 'userAction'], ['perm:system.users']);

        // Content
        $r->get('/content', [AS_::class, 'content'], ['perm:content.manage']);
        $r->post('/content/announce', [AS_::class, 'announce'], ['perm:content.manage']);
        $r->post('/content/announcements/{id}/unpublish', [AS_::class, 'announcementDelete'], ['perm:content.manage']);
        $r->post('/content/sponsors', [AS_::class, 'sponsorSave'], ['perm:content.manage']);
        $r->post('/content/sponsors/{id}/toggle', [AS_::class, 'sponsorToggle'], ['perm:content.manage']);
        $r->post('/content/pages', [AS_::class, 'pagesSave'], ['perm:content.manage']);

        // Reports
        $r->get('/reports', [AS_::class, 'reports'], ['perm:report.view']);
        $r->get('/reports/{code}', [AS_::class, 'report'], ['perm:report.view', 'throttle:adminreport,120,3600']);

        // Privacy requests
        $r->get('/privacy', [AS_::class, 'privacy'], ['perm:privacy.manage']);
        $r->post('/privacy/{id}/close', [AS_::class, 'privacyClose'], ['perm:privacy.manage', 'stepup']);

        // System
        $r->get('/system', [AS_::class, 'system'], ['perm:system.health']);
        $r->post('/system', [AS_::class, 'systemSave'], ['perm:system.settings']);
        $r->get('/system/health', [AS_::class, 'health'], ['perm:system.health']);
        $r->get('/system/audit', [AS_::class, 'audit'], ['perm:system.audit']);
        $r->get('/system/jobs', [AS_::class, 'jobs'], ['perm:system.health']);
        $r->post('/system/jobs/run', [AS_::class, 'jobsRun'], ['perm:system.health', 'throttle:jobsrun,10,600']);
        $r->post('/system/jobs/{id}/retry', [AS_::class, 'jobRetry'], ['perm:system.health']);
        $r->get('/system/backups', [AS_::class, 'backups'], ['perm:system.backup']);
        $r->post('/system/backups', [AS_::class, 'backupCreate'], ['perm:system.backup', 'throttle:backup,5,3600']);
        $r->get('/system/backups/{id}/download', [AS_::class, 'backupDownload'], ['perm:system.backup']);
        $r->get('/system/google/connect', [AS_::class, 'googleConnect'], ['role:super_admin', 'perm:system.security']);
        $r->get('/system/google/callback', [AS_::class, 'googleCallback'], ['role:super_admin', 'perm:system.security']);
        $r->post('/system/testing-reset', [AS_::class, 'testingReset'], ['role:super_admin', 'perm:system.testing_reset']);
    }, '/admin');
};
