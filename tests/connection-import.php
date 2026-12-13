<?php
/**
 * Focused QA for a one-time import. Synthetic accessors only; no real source keys.
 * Usage: php tests/connection-import.php <isolated wp-load.php> [--unsupported]
 */
$base = realpath(__DIR__.'/../.test-env');
$bootstrap = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$base || !$bootstrap || basename($bootstrap) !== 'wp-load.php'
    || !str_starts_with(strtolower($bootstrap), strtolower($base.DIRECTORY_SEPARATOR))) {
    fwrite(STDERR, "A project-local isolated wp-load.php is required.\n");
    exit(1);
}
require_once $bootstrap;
if (!defined('ESMS_QA') || ESMS_QA !== true
    || !in_array(parse_url(home_url(), PHP_URL_HOST), ['127.0.0.1','localhost'], true)
    || class_exists('NalApps_Notifications_NHN_Config', false)
    || defined('NALAPPS_NOTIFICATIONS_VERSION')) {
    fwrite(STDERR, "Synthetic loopback WordPress without NalApps Notifications is required.\n");
    exit(1);
}
use Eoingti\SmsCenter\ExistingConnection;
use Eoingti\SmsCenter\Admin;
use Eoingti\SmsCenter\Vault;
use function Eoingti\SmsCenter\settings;
use function Eoingti\SmsCenter\credentials;
use function Eoingti\SmsCenter\settings_snapshot;

if (!class_exists(ExistingConnection::class, false)) {
    fwrite(STDERR, "Install the candidate SMS Center ZIP before this test.\n");
    exit(1);
}
$count = 0;
$check = static function (bool $ok, string $name) use (&$count): void {
    if (!$ok) throw new RuntimeException('FAIL '.$name);
    $count++;
    echo 'PASS '.$name.PHP_EOL;
};
$reject = static function (callable $action, string $name) use ($check): void {
    try { $action(); } catch (InvalidArgumentException $error) {
        $check(!str_contains($error->getMessage(), 'fixture-sensitive-value'), $name);
        return;
    }
    throw new RuntimeException('FAIL '.$name);
};
$check(!ExistingConnection::available(), 'missing source plugin is unavailable');
$reject(static fn() => ExistingConnection::read(), 'missing source requires manual connection');

// Conditional declaration prevents an accidental class override on an installed site.
if (!class_exists('NalApps_Notifications_NHN_Config', false)) {
    final class NalApps_Notifications_NHN_Config {
        public static array $snapshot = [];
        public static string $app = 'fixture_app';
        public static string $secret = 'fixture_secret';
        public static string $fingerprint = '';
        public static int $constructs = 0;
        public static int $reads = 0;
        public static bool $throw = false;
        public function __construct() { self::$constructs++; }
        public function get(): array { self::$reads++; return self::$snapshot; }
        public function credential(string $field, ?array $settings = null): string {
            if (self::$throw) throw new RuntimeException('fixture-sensitive-value');
            if ($settings !== self::$snapshot) throw new RuntimeException('Snapshot was not reused');
            return $field === 'sms_app_key' ? self::$app : ($field === 'sms_secret_key' ? self::$secret : '');
        }
        public function fingerprint(string $channel, ?array $settings = null): string {
            if ($channel !== 'sms' || $settings !== self::$snapshot) throw new RuntimeException('Wrong source scope');
            return self::$fingerprint;
        }
        public function save(array $input): void { throw new RuntimeException('Source writes forbidden'); }
        public function mark_verified(string $channel): bool { throw new RuntimeException('Source writes forbidden'); }
    }
}
if (($argv[2] ?? '') === '--unsupported') {
    define('NALAPPS_NOTIFICATIONS_VERSION', '1.0.0-rc.6');
    $check(!ExistingConnection::available(), 'unreviewed source version is unavailable');
    $reject(static fn() => ExistingConnection::read(), 'unreviewed source version requires manual connection');
    $check(NalApps_Notifications_NHN_Config::$constructs === 0, 'unsupported source was not instantiated');
    echo 'CONNECTION_IMPORT_UNSUPPORTED_PASS '.$count.' assertions'.PHP_EOL;
    exit(0);
}
define('NALAPPS_NOTIFICATIONS_VERSION', '1.0.0-rc.5');
NalApps_Notifications_NHN_Config::$fingerprint = str_repeat('a',64);
NalApps_Notifications_NHN_Config::$snapshot = [
    'sms_app_key' => 'synthetic-encrypted-app', 'sms_secret_key' => 'synthetic-encrypted-secret',
    'send_no' => '0212345678', 'enabled' => true, 'sms_enabled' => true,
    'verified' => ['sms' => ['fingerprint' => str_repeat('a',64)]],
];
$sourceSnapshot = NalApps_Notifications_NHN_Config::$snapshot;
$check(ExistingConnection::available() && NalApps_Notifications_NHN_Config::$constructs === 0,
    'availability inspects API without reading credentials');
$source = ExistingConnection::read();
$check($source === ['app_key'=>'fixture_app','secret_key'=>'fixture_secret','sender'=>'0212345678'],
    'verified snapshot provides only SMS credentials and sender');
$check(NalApps_Notifications_NHN_Config::$reads === 1, 'source snapshot read once');
NalApps_Notifications_NHN_Config::$secret = 'invalid secret';
$reject(static fn() => ExistingConnection::read(), 'incompatible credential rejected');
NalApps_Notifications_NHN_Config::$secret = 'fixture_secret';
NalApps_Notifications_NHN_Config::$fingerprint = str_repeat('b',64);
$reject(static fn() => ExistingConnection::read(), 'changed unverified source rejected');
NalApps_Notifications_NHN_Config::$fingerprint = str_repeat('a',64);
NalApps_Notifications_NHN_Config::$snapshot['send_no'] = 'not-a-number';
$reject(static fn() => ExistingConnection::read(), 'invalid source sender rejected');
NalApps_Notifications_NHN_Config::$snapshot = $sourceSnapshot;
NalApps_Notifications_NHN_Config::$throw = true;
$reject(static fn() => ExistingConnection::read(), 'source exception details do not leak');
NalApps_Notifications_NHN_Config::$throw = false;
$check(NalApps_Notifications_NHN_Config::$snapshot === $sourceSnapshot, 'helper leaves source settings unchanged');

$pluginFile = WP_PLUGIN_DIR.'/eoingti-sms-center/eoingti-sms-center.php';
require_once dirname($pluginFile).'/includes/admin-ui.php';
require_once dirname($pluginFile).'/includes/admin.php';
$admin = new Admin($pluginFile);
$method = new ReflectionMethod(Admin::class, 'importConnection');
$method->setAccessible(true);
$previousUser = get_current_user_id();
$previousPost = $_POST;
$previousGet = $_GET;
global $wpdb;
$names = [Eoingti\SmsCenter\OPTION, 'esms_qa_state'];
$original = [];
foreach ($names as $name) {
    $original[$name] = $wpdb->get_row($wpdb->prepare(
        "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name=%s", $name), ARRAY_A);
}
$sourceRowsBefore = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name=%s", 'nalapps_notifications_nhn'));
if ($sourceRowsBefore !== 0) throw new RuntimeException('A real source option must not exist in the synthetic fixture');
final class ESMS_Import_QA_Redirect extends RuntimeException {}
$redirect = static function ($location) { throw new ESMS_Import_QA_Redirect((string)$location); };
$calls = ['get'=>0,'other'=>0];
$networkGuard = static function ($pre, $args, $url) use (&$calls) {
    $allowed = ($args['method'] ?? 'GET') === 'GET'
        && $url === 'https://sms.api.nhncloudservice.com/sms/v3.0/appKeys/fixture_app/sendNos?useYn=Y&blockYn=N&pageNum=1&pageSize=1000';
    if (!$allowed) {
        $calls['other']++;
        return new WP_Error('qa_network_blocked', 'Only synthetic sender lookup allowed');
    }
    $calls['get']++;
    if ($pre === false) return new WP_Error('qa_mock_required', 'Fixture HTTP mock missing');
    return $pre;
};
$exitCode = 0;
add_filter('wp_redirect', $redirect, 10, 1);
add_filter('pre_http_request', $networkGuard, PHP_INT_MAX, 3);
try {
    $user = get_user_by('login', 'qa_admin');
    if (!$user) throw new RuntimeException('Isolated QA administrator missing');
    wp_set_current_user($user->ID);
    delete_option(Eoingti\SmsCenter\OPTION);
    $_POST = ['settings_revision'=>settings_snapshot()['revision']];
    $reject(static fn() => $method->invoke($admin), 'handler requires explicit import confirmation');
    $_POST = ['confirm_import'=>'1','settings_revision'=>'stale'];
    $reject(static fn() => $method->invoke($admin), 'handler rejects stale settings revision');
    $_POST = ['confirm_import'=>'1','settings_revision'=>settings_snapshot()['revision']];
    $redirected = false;
    try { $method->invoke($admin); } catch (ESMS_Import_QA_Redirect $done) {
        $redirected = str_contains($done->getMessage(), 'notice=connection_imported');
    }
    $check($redirected, 'handler redirects after successful import');
    $saved = settings();
    $check($saved['enabled'] === false, 'import never enables real SMS sending');
    $check(credentials($saved) === ['app_key'=>'fixture_app','secret_key'=>'fixture_secret'],
        'import reseals credentials with SMS Center vault');
    $check($saved['sender'] === '0212345678' && $saved['numbers'] === ['0212345678'],
        'import uses freshly verified registered sender');
    $rawAfter = $wpdb->get_var($wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", Eoingti\SmsCenter\OPTION));
    $check(!str_contains($rawAfter, 'fixture_app') && !str_contains($rawAfter, 'fixture_secret'),
        'destination option contains no plaintext credentials');
    $_POST = ['confirm_import'=>'1','settings_revision'=>settings_snapshot()['revision']];
    $reject(static fn() => $method->invoke($admin), 'existing destination connection cannot be overwritten');
    $rawAgain = $wpdb->get_var($wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", Eoingti\SmsCenter\OPTION));
    $check($rawAgain === $rawAfter, 'overwrite rejection preserves destination exactly');
    $check($calls === ['get'=>1,'other'=>0], 'one sender lookup and no send requests');
    $sourceRowsAfter = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name=%s", 'nalapps_notifications_nhn'));
    $check($sourceRowsAfter === 0 && NalApps_Notifications_NHN_Config::$snapshot === $sourceSnapshot,
        'import leaves synthetic source settings and source option untouched');
    $beforeState = $original['esms_qa_state']
        ? maybe_unserialize($original['esms_qa_state']['option_value']) : ['posts'=>0];
    $afterState = get_option('esms_qa_state', ['posts'=>0]);
    $check((int)($afterState['posts'] ?? 0) === (int)($beforeState['posts'] ?? 0),
        'no real or mock SMS dispatch occurred');
    echo 'CONNECTION_IMPORT_PASS '.$count.' assertions'.PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    $exitCode = 1;
} finally {
    remove_filter('wp_redirect', $redirect, 10);
    remove_filter('pre_http_request', $networkGuard, PHP_INT_MAX);
    foreach ($original as $name=>$row) {
        if ($row === null) delete_option($name);
        else $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s,%s,%s) ON DUPLICATE KEY UPDATE option_value=VALUES(option_value), autoload=VALUES(autoload)",
            $name, $row['option_value'], $row['autoload']));
        wp_cache_delete($name, 'options');
    }
    wp_cache_delete('alloptions', 'options');
    wp_cache_delete('notoptions', 'options');
    wp_set_current_user($previousUser);
    $_POST = $previousPost;
    $_GET = $previousGet;
}
exit($exitCode);
