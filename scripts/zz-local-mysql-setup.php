<?php
declare(strict_types=1);
/**
 * ZZ: VERSI MYSQL (XAMPP) bagi local-setup.php — pangkalan data zz_asfarena, DATA REKAAN SAHAJA.
 * Dijalankan oleh zz_setup.bat (yang memadam & mencipta semula DB zz_asfarena dahulu).
 * Tetapan diambil daripada fail .env di akar projek.
 *
 * (asal) ONE-STEP LOCAL TEST SETUP (your own computer, synthetic data only).
 * Normally started by local/start-local.bat (Windows) or local/start-local.sh (macOS/Linux).
 *
 *   php scripts/local-setup.php            # set up once (re-uses existing local data)
 *   php scripts/local-setup.php --reset    # wipe local test data and start again
 *   php scripts/local-setup.php --port=8080
 *
 * Creates local-data/ (SQLite database, keyring, encrypted local vault & documents, mails),
 * seeds 16 synthetic teams per category with fixtures, a Super Admin invitation link
 * and demo Captain/Marshal logins with a password YOU type. Never use real personal data here.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
$base = dirname(__DIR__);
$data = $base . DIRECTORY_SEPARATOR . 'local-data';
$port = 8080;
foreach ($argv as $a) {
    if (preg_match('/^--port=(\d{2,5})$/', $a, $m)) {
        $port = (int)$m[1];
    }
}
$reset = true; // ZZ: sentiasa mula semula (DB sudah dikosongkan oleh zz_setup.bat)
// A previous run that did not finish (no LOGIN-INFO.txt) is wiped automatically.
if (is_dir($data) && !is_file($data . '/LOGIN-INFO.txt')) {
    $reset = true;
}
$say = fn(string $s) => fwrite(STDOUT, $s . PHP_EOL);
$fail = function (string $s) {
    fwrite(STDERR, PHP_EOL . 'MASALAH / PROBLEM: ' . $s . PHP_EOL);
    exit(1);
};

$say('================ ASF ARENA — ujian tempatan / local test ================');
// ---------------------------------------------------------------- 1. PHP checks
if (PHP_VERSION_ID < 80100) {
    $fail('PHP 8.1 atau lebih baharu diperlukan. Versi anda: ' . PHP_VERSION);
}
$need = ['pdo_mysql', 'openssl', 'mbstring', 'gd', 'fileinfo', 'curl', 'zip'];
$missing = array_values(array_filter($need, fn($e) => !extension_loaded($e)));
if ($missing) {
    $ini = php_ini_loaded_file() ?: '(tiada php.ini — salin php.ini-development kepada php.ini dalam folder PHP)';
    $fail("Extension PHP tidak aktif: " . implode(', ', $missing) . "\nBuka fail: $ini\nBuang tanda ';' di depan baris berikut, simpan, dan jalankan semula:\n" .
        implode("\n", array_map(fn($e) => '   extension=' . $e, $missing)) . (PHP_OS_FAMILY === 'Windows' ? "\n   (pastikan juga: extension_dir = \"ext\")" : ''));
}
if (!defined('PASSWORD_ARGON2ID')) {
    $fail('PHP ini tidak menyokong Argon2id (password hashing). Gunakan PHP rasmi dari windows.php.net (8.1+) atau aktifkan extension=sodium.');
}
$say('[1/6] PHP ' . PHP_VERSION . ' OK');

// ---------------------------------------------------------------- 2. local environment
if ($reset && is_dir($data)) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($data, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($data);
    foreach (glob($base . '/public/media/*/*') ?: [] as $f) {
        @unlink($f);
    }
    $say('      Data tempatan lama dipadam (--reset).');
}
$fresh = true;
foreach (['', '/storage', '/storage/keys', '/storage/logs', '/storage/cache', '/storage/mail', '/storage/backups', '/storage/private/vault', '/storage/private/documents', '/storage/private/outbox'] as $d) {
    if (!is_dir($data . $d)) {
        mkdir($data . $d, 0700, true);
    }
}
$p = fn(string $x) => str_replace('\\', '/', $x);
$envFile = $base . '/.env'; // ZZ: guna .env projek (MySQL zz_asfarena)
putenv('ASF_ENV_FILE=' . $envFile);
$_ENV['ASF_ENV_FILE'] = $envFile;
require $base . '/bootstrap/app.php';
require $base . '/tests/Fixtures.php';

use App\Core\DB;
use App\Core\Migrator;
use App\Integrations\Vault;
use App\Security\Keyring;
use App\Security\Password;
use App\Services\AccountService;
use App\Services\AuthService;
use App\Services\CompetitionService;
use App\Services\OutboxService;
use App\Services\PermissionService;
use Tests\Fixtures;

$say('[2/6] Folder data tempatan: ' . $data);

if (!$fresh) {
    $say('[3/6] Data sedia ada digunakan semula (guna --reset untuk mula semula).');
    goto done;
}

// ---------------------------------------------------------------- 3. keys + database
$kp = $data . '/storage/keys/keyring.json';
if (!is_file($kp)) {
    file_put_contents($kp, json_encode(Keyring::generate(), JSON_PRETTY_PRINT));
    @chmod($kp, 0600);
}
$db = DB::connection();
Migrator::migrate($db);
PermissionService::seed($db);
$say('[3/6] Kunci penyulitan dan pangkalan data MySQL zz_asfarena dicipta.');

// ---------------------------------------------------------------- 4. synthetic tournament
$say('[4/6] Menjana data rekaan (32 pasukan, ~384 pemain, jadual) — sila tunggu 30–90 saat...');
\App\Security\UploadGuard::$requireHttpUpload = false;
$_SESSION = [];
$ed = Fixtures::edition(2027);
$schools = [];
foreach (['ALFA', 'BETA', 'GAMMA', 'DELTA', 'EPSILON', 'ZETA', 'ETA', 'THETA', 'IOTA', 'KAPPA', 'LAMBDA', 'MU', 'NU', 'XI', 'OMICRON', 'PI', 'RHO', 'SIGMA'] as $n) {
    $schools[] = Fixtures::school('SEKOLAH UJIAN ' . $n);
}
$admin = Fixtures::user('admin');
$db->update('auth_credentials', ['password_hash' => Password::hash(random_token(40))], 'user_id = :u', ['u' => $admin['id']]);
$firstCaptain = null;
foreach (['c06', 'c07'] as $ck) {
    for ($i = 0; $i < 16; $i++) {
        $bundle = Fixtures::approvedTeam($ed, (int)$ed[$ck], $schools[$i], $admin);
        $firstCaptain ??= $bundle['captain'];
        if ($bundle['captain']['id'] !== $firstCaptain['id']) {
            $db->update('auth_credentials', ['password_hash' => Password::hash(random_token(40))], 'user_id = :u', ['u' => $bundle['captain']['id']]);
        }
        Fixtures::lockedSquad($bundle, $admin, 12);
        OutboxService::flushPending();
        fwrite(STDOUT, '.');
    }
    Fixtures::actingAs($admin);
    CompetitionService::autoDraw((int)$ed[$ck]);
    CompetitionService::generateGroupFixtures((int)$ed[$ck]);
}
fwrite(STDOUT, PHP_EOL);
// Schedule the group matches from the next full hour today (Malaysia time) on both fields.
Fixtures::actingAs($admin);
$fields = array_map('intval', array_column($db->all('SELECT id FROM fields ORDER BY id'), 'id'));
$startKl = new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur'));
$startKl = $startKl->setTime((int)$startKl->format('H') + 1, 0);
$scheduled = CompetitionService::autoSchedule((int)$ed['id'], $startKl->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'), $fields, 40);
$say("      $scheduled perlawanan dijadualkan bermula " . $startKl->format('d/m/Y H:i') . ' (waktu Malaysia).');

// ---------------------------------------------------------------- 5. logins
$say('[5/6] Akaun ujian');
$pw = (string)(getenv('ASF_DEMO_PASSWORD') ?: '');
$pwNote = $pw !== '' ? 'kata laluan: ' . $pw : 'kata laluan yang anda taip';
if ($pw !== '' && Password::strengthError($pw) !== null) {
    $pw = '';
}
while ($pw === '') {
    fwrite(STDOUT, '      Taip kata laluan untuk akaun demo Kapten & Marshal (min 12 aksara, contoh: Ujian-Tempatan-2027): ');
    $pw = trim((string)fgets(STDIN));
    $err = Password::strengthError($pw);
    if ($err !== null) {
        $pw = '';
        $say('      ✗ Kata laluan terlalu lemah/pendek, cuba lagi.');
    }
}
$marshal = Fixtures::user('marshal');
$db->update('auth_credentials', ['password_hash' => Password::hash($pw)], 'user_id = :u', ['u' => $marshal['id']]);
$db->insert('user_permissions', ['user_id' => $marshal['id'], 'permission_code' => 'match.operate_any', 'effect' => 'grant', 'granted_by' => $admin['id'], 'created_at' => now_utc()]);
$db->update('auth_credentials', ['password_hash' => Password::hash($pw)], 'user_id = :u', ['u' => $firstCaptain['id']]);
$capEmail = Vault::get('account', (string)$db->val('SELECT vault_ref FROM users WHERE id = :u', ['u' => $firstCaptain['id']]))['email'] ?? '';
AuthService::setUserForTesting(null);
$invite = AccountService::bootstrapSuperAdmin('SUPER ADMIN UJIAN', 'superadmin@local.test');
file_put_contents($data . '/LOGIN-INFO.txt', implode(PHP_EOL, [
    'ASF ARENA — maklumat log masuk ujian tempatan (data rekaan sahaja)',
    'Laman: http://127.0.0.1:' . $port,
    '',
    'SUPER ADMIN: buka pautan sekali-guna ini (sah 30 minit dari ' . (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('H:i') . ' waktu Malaysia), tetapkan kata laluan, kemudian daftar MFA dengan aplikasi pengesah di telefon:',
    $invite,
    'E-mel log masuk Super Admin: superadmin@local.test',
    'Jika pautan tamat: jalankan semula dengan --reset.',
    '',
    'KAPTEN demo : ' . $capEmail . '   (' . $pwNote . ')',
    'MARSHAL demo: ' . $marshal['email'] . '   (' . $pwNote . '; boleh kendali semua perlawanan)',
    '',
    'E-mel (pengesahan, jemputan, OTP sijil) disimpan sebagai fail dalam: ' . $data . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'mail',
]) . PHP_EOL);

done:
$info = is_file($data . '/LOGIN-INFO.txt') ? file_get_contents($data . '/LOGIN-INFO.txt') : '';
$say('[6/6] Siap.');
$say('------------------------------------------------------------------------');
$say(trim((string)$info));
$say('------------------------------------------------------------------------');
$say('(Maklumat ini juga disimpan dalam local-data' . DIRECTORY_SEPARATOR . 'LOGIN-INFO.txt)');
