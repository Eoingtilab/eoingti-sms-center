<?php
/** Run only against isolated WordPress: php tests/settings-concurrency.php <wp-load.php>. */
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Usage: php settings-concurrency.php <isolated wp-load.php>\n");
    exit(1);
}
require $argv[1];
if (!defined('ESMS_QA') || ESMS_QA !== true || !str_starts_with(DB_HOST, '127.0.0.1:')) {
    fwrite(STDERR, "Refusing to modify settings outside the isolated QA database.\n");
    exit(1);
}
if (!function_exists('Eoingti\\SmsCenter\\settings_snapshot')) {
    fwrite(STDERR, "Install the updated plugin ZIP before this focused test.\n");
    exit(1);
}
use Eoingti\SmsCenter\Admin;
use Eoingti\SmsCenter\Vault;
use const Eoingti\SmsCenter\OPTION;
use function Eoingti\SmsCenter\{settings, settings_snapshot, save_settings_snapshot, disable_sending, clear_settings_cache, credentials};

if (!class_exists(Admin::class)) {
    require WP_PLUGIN_DIR.'/eoingti-sms-center/includes/admin-ui.php';
    require WP_PLUGIN_DIR.'/eoingti-sms-center/includes/admin.php';
}
$original = $wpdb->get_row($wpdb->prepare("SELECT * FROM $wpdb->options WHERE option_name=%s", OPTION), ARRAY_A);
$originalPost = $_POST;
$checks = 0;
$activeHooks = [];
function qa_check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    $checks++;
    echo "PASS ".$label.PHP_EOL;
}
function qa_fixture(array $value): void {
    global $wpdb;
    $wpdb->delete($wpdb->options, ['option_name'=>OPTION]);
    if ($wpdb->insert($wpdb->options, ['option_name'=>OPTION, 'option_value'=>maybe_serialize($value), 'autoload'=>'no']) !== 1) {
        throw new RuntimeException('Cannot seed isolated option');
    }
    clear_settings_cache();
}
function qa_hook(string $name, callable $callback, int $args = 3): void {
    global $activeHooks;
    add_filter($name, $callback, PHP_INT_MAX, $args);
    $activeHooks[] = [$name, $callback];
}
function qa_unhook(): void {
    global $activeHooks;
    foreach ($activeHooks as [$name, $callback]) remove_filter($name, $callback, PHP_INT_MAX);
    $activeHooks = [];
}
function qa_conflict(callable $run, string $label): void {
    $conflict = false;
    try { $run(); } catch (InvalidArgumentException $error) { $conflict = true; }
    qa_check($conflict, $label);
}
$status = 1;
try {
    $legacy = ['secret'=>Vault::seal(['app_key'=>'fixture_app','secret_key'=>'fixture_secret'], 'settings'),
        'sender'=>'01000000000', 'numbers'=>['01000000000'], 'enabled'=>true, 'sms_cost'=>'9.5', 'lms_cost'=>'25'];
    qa_fixture($legacy);
    $before = settings_snapshot();
    qa_check($before['value'] === $legacy && $before['settings']['enabled'], 'legacy option reads without a stored revision');
    $expectedKeys = credentials($before['settings']);

    disable_sending();
    qa_check(!save_settings_snapshot($before, $legacy), 'late ordinary save cannot overwrite emergency stop');
    qa_check(settings()['enabled'] === false && get_option(OPTION)['enabled'] === false, 'stop visible through WordPress option cache');
    qa_check(credentials(settings()) === $expectedKeys, 'emergency stop preserves encrypted legacy keys');

    $off = settings_snapshot();
    $enable = $off['value']; $enable['enabled'] = true;
    disable_sending();
    qa_check(!save_settings_snapshot($off, $enable), 'already-off stop invalidates an in-flight enable');
    qa_check(settings_snapshot()['revision'] !== $off['revision'], 'stop advances revision even when already off');

    qa_fixture($legacy);
    $called = 0;
    qa_hook('pre_update_option_'.OPTION, function ($value) use (&$called, $legacy) {
        global $wpdb;
        if ($called++ === 0) {
            $changed = $legacy; $changed['sms_cost'] = '19';
            $wpdb->update($wpdb->options, ['option_value'=>maybe_serialize($changed)], ['option_name'=>OPTION]);
        }
        return $value;
    });
    disable_sending();
    qa_unhook();
    qa_check($called === 2 && settings()['enabled'] === false && settings()['sms_cost'] === '19',
        'stop retries one CAS conflict and preserves the newer settings');

    qa_fixture($legacy + ['_revision'=>'ABC']);
    $caseSnapshot = settings_snapshot();
    $caseValue = $caseSnapshot['value']; $caseValue['_revision'] = 'abc';
    $wpdb->update($wpdb->options, ['option_value'=>maybe_serialize($caseValue)], ['option_name'=>OPTION]);
    qa_check(!save_settings_snapshot($caseSnapshot, $legacy), 'CAS compares serialized option bytes case-sensitively');

    $wpdb->delete($wpdb->options, ['option_name'=>OPTION]); clear_settings_cache();
    $missingA = settings_snapshot(); $missingB = settings_snapshot();
    qa_check(save_settings_snapshot($missingA, $legacy), 'first settings insert succeeds');
    $loser = $legacy; $loser['sms_cost'] = '88';
    qa_check(!save_settings_snapshot($missingB, $loser) && settings()['sms_cost'] === '9.5',
        'concurrent initial insert never overwrites the first settings');

    $updated = 0;
    qa_hook('pre_update_option_'.OPTION, function ($value) { $value['lms_cost'] = '42'; return $value; });
    qa_hook('updated_option', function ($option) use (&$updated) { if ($option === OPTION) $updated++; }, 1);
    qa_check(save_settings_snapshot(settings_snapshot(), $legacy), 'WordPress settings filter update succeeds');
    qa_unhook();
    qa_check($updated === 1 && get_option(OPTION)['lms_cost'] === '42', 'WordPress option filter, notification and cache remain usable');
    $autoload = $wpdb->get_var($wpdb->prepare("SELECT autoload FROM $wpdb->options WHERE option_name=%s", OPTION));
    qa_check(in_array($autoload, ['no','off','auto-off'], true), 'credentials option remains outside autoload');

    $admin = new Admin(WP_PLUGIN_DIR.'/eoingti-sms-center/eoingti-sms-center.php');
    $save = new ReflectionMethod(Admin::class, 'saveSettings');
    qa_fixture($legacy);
    $stale = settings_snapshot();
    disable_sending();
    $_POST = ['settings_revision'=>$stale['revision'], 'enabled'=>'1', 'sms_cost'=>'9.5', 'lms_cost'=>'25', 'sender'=>'01000000000'];
    qa_hook('wp_redirect', static function () { throw new RuntimeException('Unexpected successful settings redirect'); }, 1);
    qa_conflict(static fn () => $save->invoke($admin), 'stale browser form cannot re-enable sending');
    qa_check(settings()['enabled'] === false, 'stale form leaves stop in effect');
    qa_unhook();

    qa_fixture($legacy);
    $_POST = ['settings_revision'=>settings_snapshot()['revision'], 'enabled'=>'1', 'sms_cost'=>'9.5', 'lms_cost'=>'25', 'sender'=>'01000000000'];
    $httpCalls = 0;
    qa_hook('pre_http_request', function ($preempt, $args, $url) use (&$httpCalls) {
        if (!str_contains($url, '/sendNos?')) return new WP_Error('qa_network_blocked', 'External HTTP blocked');
        $httpCalls++;
        disable_sending();
        return ['headers'=>[], 'body'=>wp_json_encode(['header'=>['isSuccessful'=>true,'resultCode'=>0,'resultMessage'=>'success'],
            'body'=>['pageNum'=>1,'pageSize'=>1000,'totalCount'=>1,'data'=>[['sendNo'=>'01000000000','useYn'=>'Y','blockYn'=>'N']]]]),
            'response'=>['code'=>200,'message'=>'OK'], 'cookies'=>[]];
    });
    qa_hook('wp_redirect', static function () { throw new RuntimeException('Unexpected successful settings redirect'); }, 1);
    qa_conflict(static fn () => $save->invoke($admin), 'stop during NHN lookup rejects the delayed settings save');
    qa_check($httpCalls === 1 && settings()['enabled'] === false, 'NHN response cannot re-enable the stopped option');
    qa_unhook();

    qa_fixture($legacy);
    $attempts = 0;
    qa_hook('pre_update_option_'.OPTION, function ($value) use (&$attempts, $legacy) {
        global $wpdb;
        $competing = $legacy; $competing['_revision'] = 'competing-'.++$attempts;
        $wpdb->update($wpdb->options, ['option_value'=>maybe_serialize($competing)], ['option_name'=>OPTION]);
        return $value;
    });
    qa_conflict(static fn () => disable_sending(), 'persistent conflicts report failure instead of a false stop success');
    qa_unhook();
    qa_check($attempts === 3, 'emergency conflict retries are bounded');
    $status = 0;
} catch (Throwable $error) {
    fwrite(STDERR, "SETTINGS_CONCURRENCY_FAIL ".$error->getMessage().PHP_EOL);
} finally {
    qa_unhook();
    $_POST = $originalPost;
    $wpdb->delete($wpdb->options, ['option_name'=>OPTION]);
    if ($original !== null && $wpdb->insert($wpdb->options, $original) !== 1) {
        fwrite(STDERR, "SETTINGS_CONCURRENCY_FAIL could not restore isolated fixture".PHP_EOL);
        $status = 1;
    }
    clear_settings_cache();
}
if ($status === 0) echo "SETTINGS_CONCURRENCY_PASS ".$checks." assertions".PHP_EOL;
exit($status);
