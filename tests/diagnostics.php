<?php
// Local-only Site Health fixtures. Run with PHP; no WordPress DB or NHN calls.
namespace Eoingti\SmsCenter;

if (isset($argv[1])) {
    // Integration mode is deliberately limited to this project's isolated WP.
    $base = realpath(__DIR__.'/../.test-env');
    $bootstrap = realpath($argv[1]);
    if (!$base || !$bootstrap || basename($bootstrap) !== 'wp-load.php'
        || !str_starts_with(strtolower($bootstrap), strtolower($base.DIRECTORY_SEPARATOR))) {
        fwrite(STDERR, "A project-local isolated wp-load.php is required.\n");
        exit(1);
    }
    $restore = null;
    $exitCode = 0;
    try {
        require_once $bootstrap;
        $restore = get_current_user_id();
        $user = get_user_by('login', 'qa_admin');
        if (!$user) throw new \RuntimeException('Isolated QA administrator missing');
        wp_set_current_user($user->ID);
        $count = 0;
        $check = static function ($ok, $label) use (&$count): void {
            if (!$ok) throw new \RuntimeException('FAIL '.$label);
            $count++;
            echo 'PASS '.$label.PHP_EOL;
        };
        $tests = apply_filters('site_status_tests', ['direct' => []]);
        foreach (['runtime', 'xlsx', 'retention'] as $kind) {
            $id = 'eoingti_sms_'.$kind;
            $callback = $tests['direct'][$id]['test'] ?? null;
            $check(is_callable($callback), 'WordPress registered '.$id);
            $result = call_user_func($callback);
            $check(($result['test'] ?? '') === $id && ($result['status'] ?? '') === 'good',
                'WordPress healthy '.$id);
            $check(isset($result['label'], $result['description'], $result['actions'], $result['badge']),
                'WordPress result contract '.$id);
        }
        $hook = 'plugin_action_links_eoingti-sms-center/eoingti-sms-center.php';
        $existing = ['deactivate' => '<a>Deactivate</a>'];
        $links = apply_filters($hook, $existing);
        $check(isset($links['eoingti_sms_settings'])
            && str_contains($links['eoingti_sms_settings'], 'page=eoingti-sms-settings')
            && $links['deactivate'] === $existing['deactivate'], 'WordPress plugin settings shortcut');
        wp_set_current_user(0);
        $check(apply_filters($hook, $existing) === $existing, 'WordPress settings shortcut permission');
        echo 'DIAGNOSTICS_WP_PASS '.$count.' assertions'.PHP_EOL;
    } catch (\Throwable $error) {
        fwrite(STDERR, $error->getMessage().PHP_EOL);
        $exitCode = 1;
    } finally {
        if ($restore !== null) wp_set_current_user($restore);
    }
    exit($exitCode);
}

if (!isset($argv[1])) {
define('ABSPATH', __DIR__.'/');
define('DAY_IN_SECONDS', 86400);
define(__NAMESPACE__.'\\MAINTENANCE', 'eoingti_sms_maintenance');
$GLOBALS['diag'] = [
    'manage' => true, 'network' => false, 'now' => 1800000000,
    'next' => 1800003600, 'filters' => [],
    'functions' => ['iconv' => true, 'openssl_encrypt' => true,
        'openssl_decrypt' => true, 'openssl_get_cipher_methods' => true,
        'simplexml_load_string' => true],
    'zip' => true, 'ciphers' => ['aes-256-gcm'],
];
function current_user_can($cap) { return $cap === 'manage_options' && $GLOBALS['diag']['manage']; }
function is_network_admin() { return $GLOBALS['diag']['network']; }
function admin_url($path) { return 'https://example.invalid/wp-admin/'.$path; }
function esc_url($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function plugin_basename($path) { return 'eoingti-sms-center/'.basename($path); }
function add_filter($hook, $callback) { $GLOBALS['diag']['filters'][$hook] = $callback; }
function function_exists($name) { return $GLOBALS['diag']['functions'][$name] ?? \function_exists($name); }
function class_exists($name) { return $name === 'ZipArchive' ? $GLOBALS['diag']['zip'] : \class_exists($name); }
function openssl_get_cipher_methods() { return $GLOBALS['diag']['ciphers']; }
function time() { return $GLOBALS['diag']['now']; }
function wp_next_scheduled($hook) {
    if ($hook !== MAINTENANCE) throw new \RuntimeException('Unexpected cron lookup');
    return $GLOBALS['diag']['next'];
}
require __DIR__.'/../eoingti-sms-center/includes/diagnostics.php';
$count = 0;
function check($ok, $name) {
    if (!$ok) throw new \RuntimeException('FAIL '.$name);
    $GLOBALS['count']++;
    echo 'PASS '.$name.PHP_EOL;
}
$diagnostics = new Diagnostics('/fixture/eoingti-sms-center.php');
$diagnostics->register();
check(isset($GLOBALS['diag']['filters']['plugin_action_links_eoingti-sms-center/eoingti-sms-center.php']),
    'settings link uses only this plugin basename');
$existing = ['deactivate' => '<a>Deactivate</a>'];
$links = $diagnostics->actionLinks($existing);
check(isset($links['eoingti_sms_settings']) && $links['deactivate'] === $existing['deactivate'],
    'settings shortcut preserves WordPress actions');
$GLOBALS['diag']['manage'] = false;
check($diagnostics->actionLinks($existing) === $existing, 'no shortcut without manage_options');
$GLOBALS['diag']['manage'] = true; $GLOBALS['diag']['network'] = true;
check($diagnostics->actionLinks($existing) === $existing, 'no site shortcut in network admin');
$GLOBALS['diag']['network'] = false;
$tests = $diagnostics->tests(['direct' => ['existing' => ['test' => 'fixture']]]);
check(isset($tests['direct']['existing']) && count($tests['direct']) === 4,
    'Site Health retains other tests');
foreach (['runtime', 'xlsx', 'retention'] as $name) {
    $response = $diagnostics->$name();
    check($response['status'] === 'good' && $response['test'] === 'eoingti_sms_'.$name
        && isset($response['label'], $response['description'], $response['actions'], $response['badge']),
        'healthy '.$name.' contract');
}
$GLOBALS['diag']['functions']['iconv'] = false;
check($diagnostics->runtime()['status'] === 'critical', 'missing required encoding is critical');
$GLOBALS['diag']['functions']['iconv'] = true;
$GLOBALS['diag']['ciphers'] = [];
check($diagnostics->runtime()['status'] === 'critical', 'missing AES-GCM is critical');
$GLOBALS['diag']['ciphers'] = ['aes-256-gcm'];
$GLOBALS['diag']['functions']['openssl_decrypt'] = false;
check($diagnostics->runtime()['status'] === 'critical', 'missing decryption is critical');
$GLOBALS['diag']['functions']['openssl_decrypt'] = true;
$GLOBALS['diag']['zip'] = false;
check($diagnostics->xlsx()['status'] === 'recommended'
    && str_contains($diagnostics->xlsx()['description'], 'CSV'), 'optional XLSX has CSV fallback');
$GLOBALS['diag']['zip'] = true;
$GLOBALS['diag']['functions']['simplexml_load_string'] = false;
check($diagnostics->xlsx()['status'] === 'recommended', 'SimpleXML is optional');
$GLOBALS['diag']['functions']['simplexml_load_string'] = true;
$GLOBALS['diag']['next'] = false;
check($diagnostics->retention()['status'] === 'recommended', 'missing retention schedule is visible');
$GLOBALS['diag']['next'] = $GLOBALS['diag']['now'] - 172801;
check($diagnostics->retention()['status'] === 'recommended', '48-hour overdue retention is visible');
$GLOBALS['diag']['next'] = $GLOBALS['diag']['now'] - 3600;
check($diagnostics->retention()['status'] === 'good', 'short traffic-related delay does not alarm');
define('DISABLE_WP_CRON', true);
check($diagnostics->retention()['status'] === 'good'
    && str_contains($diagnostics->retention()['description'], '외부 스케줄러'),
    'external cron configuration is not called a failure');
$GLOBALS['diag']['manage'] = false;
check($diagnostics->runtime()['actions'] === '', 'cron/no-user results omit admin action');
echo 'DIAGNOSTICS_PASS '.$count.' assertions'.PHP_EOL;

}
