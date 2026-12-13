<?php
namespace Eoingti\SmsCenter;

defined('ABSPATH') || exit;

function table(string $kind): string
{
    global $wpdb;
    return $wpdb->prefix.($kind === 'contacts' ? 'eoingti_sms_contacts' : 'eoingti_sms_jobs');
}

function activate($networkWide = false): void
{
    if ($networkWide) wp_die('사이트별 관리자 화면에서 어잉티 문자관리를 활성화해 주세요.');
    if (!function_exists('iconv') || !function_exists('openssl_encrypt')
        || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
        wp_die('어잉티 문자관리에는 PHP iconv 및 OpenSSL AES-256-GCM이 필요합니다.');
    }

    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $contacts = table('contacts');
    $jobs = table('jobs');
    dbDelta("CREATE TABLE $contacts (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        phone varchar(15) NOT NULL,
        name varchar(191) NOT NULL,
        group_name varchar(191) NOT NULL DEFAULT '',
        opted_out tinyint(1) NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        UNIQUE KEY phone (phone),
        KEY group_name (group_name)
    ) ENGINE=InnoDB $charset;");
    dbDelta("CREATE TABLE $jobs (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        token char(64) NOT NULL,
        actor bigint(20) unsigned NOT NULL,
        kind varchar(12) NOT NULL,
        state varchar(12) NOT NULL,
        payload longtext NOT NULL,
        results longtext NULL,
        created datetime NOT NULL,
        updated datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY token (token),
        KEY kind_state_created (kind,state,created)
    ) ENGINE=InnoDB $charset;");
    foreach ([$contacts, $jobs] as $name) {
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($name))) !== $name) {
            wp_die('문자관리 저장소를 만들지 못했습니다. 데이터베이스 권한을 확인해 주세요.');
        }
    }
    if (!wp_next_scheduled(MAINTENANCE)) wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', MAINTENANCE);
}

function deactivate(): void
{
    wp_clear_scheduled_hook(MAINTENANCE);
}

function cleanup(): void
{
    global $wpdb;
    $jobs = table('jobs');
    $wpdb->query($wpdb->prepare(
        "DELETE FROM $jobs WHERE ((state IN ('preview','expired') OR kind='import') AND created < %s)
            OR (kind='send' AND created < %s) LIMIT 5000",
        gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS),
        gmdate('Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS)
    ));
}

final class Vault
{
    private static function key(): string
    {
        return hash_hmac('sha256', 'eoingti-sms-v1:'.get_current_blog_id(), wp_salt('auth'), true);
    }

    public static function seal(array $payload, string $purpose): string
    {
        if (!function_exists('openssl_encrypt')) throw new \RuntimeException('OpenSSL extension unavailable');
        $iv = random_bytes(12);
        $json = wp_json_encode($payload);
        $cipher = $json === false ? false : openssl_encrypt(
            $json, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, $purpose, 16
        );
        if ($cipher === false) throw new \RuntimeException('암호화 저장에 실패했습니다.');
        return base64_encode($iv.$tag.$cipher);
    }

    public static function open(string $sealed, string $purpose): ?array
    {
        if (!function_exists('openssl_decrypt')) return null;
        $bytes = base64_decode($sealed, true);
        if ($bytes === false || strlen($bytes) <= 28) return null;
        $json = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA,
            substr($bytes, 0, 12), substr($bytes, 12, 16), $purpose);
        $data = $json === false ? null : json_decode($json, true);
        return is_array($data) ? $data : null;
    }
}

function settings(): array
{
    $saved = get_option(OPTION, []);
    $saved = is_array($saved) ? $saved : [];
    $settings = [
        'secret' => is_string($saved['secret'] ?? null) ? $saved['secret'] : '',
        'sender' => is_string($saved['sender'] ?? null) ? $saved['sender'] : '',
        'numbers' => [],
        'enabled' => false, 'sms_cost' => '', 'lms_cost' => '',
    ];
    foreach (is_array($saved['numbers'] ?? null) ? $saved['numbers'] : [] as $number) {
        if (is_string($number) && preg_match('/^[0-9]{8,13}$/D', $number)) $settings['numbers'][] = $number;
    }
    $settings['numbers'] = array_values(array_unique($settings['numbers']));
    foreach (['sms_cost', 'lms_cost'] as $field) {
        $price = $saved[$field] ?? null;
        if (is_string($price) && preg_match('/^\d{1,6}(?:\.\d{1,3})?$/D', $price)) $settings[$field] = $price;
    }
    $settings['enabled'] = ($saved['enabled'] ?? false) === true
        && in_array($settings['sender'], $settings['numbers'], true)
        && provider($settings, credentials($settings))->ready();
    return $settings;
}

function credentials(array $settings): array
{
    $keys = Vault::open($settings['secret'], 'settings') ?? [];
    $out = [];
    foreach (['app_key','secret_key'] as $field) {
        if (!is_string($keys[$field] ?? null) || !preg_match('/^[a-zA-Z0-9_-]{1,256}$/D', $keys[$field])) return [];
        $out[$field] = $keys[$field];
    }
    return $out;
}

function provider(array $settings, array $keys, ?callable $guard = null): NhnProvider
{
    $config = $keys + ['send_no' => $settings['sender']];
    if ($guard !== null) $config['recipient_guard'] = $guard;
    return new NhnProvider($config);
}

function blocked_phones(array $phones): array
{
    global $wpdb;
    if (!$phones) return [];
    $contacts = table('contacts');
    $placeholder = implode(',', array_fill(0, count($phones), '%s'));
    $blocked = $wpdb->get_col($wpdb->prepare(
        "SELECT phone FROM $contacts WHERE opted_out=1 AND phone IN ($placeholder)", $phones
    ));
    if ($wpdb->last_error !== '') throw new \RuntimeException('수신거부 목록을 확인하지 못했습니다.');
    return $blocked;
}
