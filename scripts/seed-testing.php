<?php
declare(strict_types=1);
/**
 * Seed the TESTING environment with SYNTHETIC data (no real people, MyKad numbers,
 * phone numbers or e-mails). Refuses to run unless APP_ENV=testing and
 * TESTING_DB_GUARD is set (guards against seeding Production by mistake).
 *   php scripts/seed-testing.php                 # edition 2027 + categories, venue, schools
 *   php scripts/seed-testing.php --teams=8       # also N approved teams per category with locked squads
 *   php scripts/seed-testing.php --teams=16 --fixtures   # + groups drawn and group fixtures generated
 * Seeded accounts get random, undisclosed passwords; use bootstrap-admin / invitations to sign in.
 */
require __DIR__ . '/_cli.php';
require dirname(__DIR__) . '/tests/Fixtures.php';

use App\Core\Config;
use App\Core\DB;
use App\Core\Env;
use App\Security\Password;
use App\Services\AuthService;
use App\Services\CompetitionService;
use App\Services\OutboxService;
use Tests\Fixtures;

if (Config::env() !== 'testing' || Env::get('TESTING_DB_GUARD', '') === '') {
    cli_fail('Refusing: seeding is only allowed with APP_ENV=testing and TESTING_DB_GUARD set.');
}
$db = DB::connection();
if ($db->val('SELECT 1 FROM editions WHERE year = 2027')) {
    cli_fail('An edition for 2027 already exists. Use the Testing reset in /admin/system first.');
}
\App\Security\UploadGuard::$requireHttpUpload = false;
$_SESSION = [];

$ed = Fixtures::edition(2027);
$schools = [];
foreach (['SEKOLAH UJIAN ALFA', 'SEKOLAH UJIAN BETA', 'SEKOLAH UJIAN GAMMA', 'SEKOLAH UJIAN DELTA', 'SEKOLAH UJIAN EPSILON', 'SEKOLAH UJIAN ZETA', 'SEKOLAH UJIAN ETA', 'SEKOLAH UJIAN THETA',
    'SEKOLAH UJIAN IOTA', 'SEKOLAH UJIAN KAPPA', 'SEKOLAH UJIAN LAMBDA', 'SEKOLAH UJIAN MU', 'SEKOLAH UJIAN NU', 'SEKOLAH UJIAN XI', 'SEKOLAH UJIAN OMICRON', 'SEKOLAH UJIAN PI', 'SEKOLAH UJIAN RHO', 'SEKOLAH UJIAN SIGMA'] as $n) {
    $schools[] = Fixtures::school($n);
}
cli_out('Edition 2027 (ASF06 / ASF07), venue, 2 fields and ' . count($schools) . ' synthetic schools created.');

$teams = (int)(cli_opt('teams', '0') ?? 0);
if ($teams > 0) {
    $teams = min($teams, 16);
    $admin = Fixtures::user('admin');
    $db->update('auth_credentials', ['password_hash' => Password::hash(random_token(40))], 'user_id = :u', ['u' => $admin['id']]);
    foreach (['c06', 'c07'] as $ck) {
        for ($i = 0; $i < $teams; $i++) {
            $bundle = Fixtures::approvedTeam($ed, (int)$ed[$ck], $schools[$i], $admin);
            $db->update('auth_credentials', ['password_hash' => Password::hash(random_token(40))], 'user_id = :u', ['u' => $bundle['captain']['id']]);
            Fixtures::lockedSquad($bundle, $admin, 12);
            OutboxService::flushPending();
        }
        cli_out("$teams approved teams with locked 12-player squads in " . strtoupper(substr($ck, 1)) . '.');
        if (cli_opt('fixtures') && $teams === 16) {
            Fixtures::actingAs($admin);
            CompetitionService::autoDraw((int)$ed[$ck]);
            $n = CompetitionService::generateGroupFixtures((int)$ed[$ck]);
            cli_out("Groups drawn and $n group fixtures generated.");
        }
    }
    AuthService::setUserForTesting(null);
}
cli_out('Done. All data is synthetic. Sign in as staff via bootstrap-admin / user invitations.');
