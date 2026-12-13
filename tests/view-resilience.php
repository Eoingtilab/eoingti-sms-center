<?php
/** Focused isolated WordPress check: php tests/view-resilience.php <wp-load.php>. */
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Usage: php view-resilience.php <isolated wp-load.php>\n");
    exit(1);
}
require $argv[1];
if (!defined('ESMS_QA') || ESMS_QA !== true || !str_starts_with(DB_HOST, '127.0.0.1:')) {
    fwrite(STDERR, "Refusing to write a fixture outside the isolated QA database.\n");
    exit(1);
}
use Eoingti\SmsCenter\Admin;
use Eoingti\SmsCenter\Vault;
use function Eoingti\SmsCenter\table;

if (!class_exists(Admin::class)) {
    require WP_PLUGIN_DIR.'/eoingti-sms-center/includes/admin-ui.php';
    require WP_PLUGIN_DIR.'/eoingti-sms-center/includes/admin.php';
}
$oldGet = $_GET;
$oldUser = get_current_user_id();
$oldBufferLevel = ob_get_level();
$id = 0;
$token = bin2hex(random_bytes(32));
$status = 1;
try {
    $user = get_user_by('login', 'qa_admin');
    if (!$user) throw new RuntimeException('The synthetic QA administrator is missing');
    wp_set_current_user($user->ID);
    $payload = ['phones'=>['01000000001'], 'body'=>'Result display fixture', 'title'=>'',
        'type'=>'sms', 'bytes'=>22, 'sender'=>'01000000000', 'unit_cost'=>'', 'excluded'=>0, 'duplicates'=>0];
    $now = gmdate('Y-m-d H:i:s');
    $created = $wpdb->insert(table('jobs'), ['token'=>$token, 'actor'=>$user->ID,
        'kind'=>'send', 'state'=>'complete', 'payload'=>Vault::seal($payload, 'send:'.$token),
        'results'=>wp_json_encode([['state'=>['malformed'], 'code'=>'fixture_invalid_state']]),
        'created'=>$now, 'updated'=>$now]);
    if ($created !== 1) throw new RuntimeException('Cannot insert the synthetic history row');
    $id = (int) $wpdb->insert_id;
    $_GET = ['job'=>(string) $id, 'page'=>'eoingti-sms-history'];
    ob_start();
    $admin = new Admin(WP_PLUGIN_DIR.'/eoingti-sms-center/eoingti-sms-center.php');
    (new ReflectionMethod(Admin::class, 'render'))->invoke($admin, 'history');
    $html = ob_get_clean();
    if (!is_string($html) || !str_contains($html, '<span class="esms-result unknown">결과 미확인</span>')
        || !str_contains($html, 'Result display fixture')) {
        throw new RuntimeException('Malformed state did not render the unknown result in its history row');
    }
    $status = 0;
} catch (Throwable $error) {
    fwrite(STDERR, "VIEW_RESILIENCE_FAIL ".$error->getMessage().PHP_EOL);
} finally {
    while (ob_get_level() > $oldBufferLevel) ob_end_clean();
    if ($id && $wpdb->delete(table('jobs'), ['id'=>$id, 'token'=>$token]) !== 1) {
        fwrite(STDERR, "VIEW_RESILIENCE_FAIL could not remove the synthetic history row".PHP_EOL);
        $status = 1;
    }
    $_GET = $oldGet;
    wp_set_current_user($oldUser);
}
if ($status === 0) echo "VIEW_RESILIENCE_PASS malformed result state renders as unknown".PHP_EOL;
exit($status);
