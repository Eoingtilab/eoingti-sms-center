<?php
namespace Eoingti\SmsCenter;

defined('ABSPATH') || exit;

/**
 * Read-only bridge to the reviewed NalApps Notifications 1.0.0-rc.5 API.
 * No source-option writes, network calls, rendering, or automatic activation.
 */
final class ExistingConnection
{
    public static function available(): bool
    {
        if (!defined('NALAPPS_NOTIFICATIONS_VERSION')
            || NALAPPS_NOTIFICATIONS_VERSION !== '1.0.0-rc.5'
            || !class_exists('NalApps_Notifications_NHN_Config', false)) return false;
        foreach (['get', 'credential', 'fingerprint'] as $method) {
            if (!method_exists('NalApps_Notifications_NHN_Config', $method)) return false;
            $reflection = new \ReflectionMethod('NalApps_Notifications_NHN_Config', $method);
            if (!$reflection->isPublic() || $reflection->isStatic()) return false;
        }
        return true;
    }

    public static function read(): array
    {
        if (!self::available()) {
            throw new \InvalidArgumentException('가져오기는 NalApps Notifications 1.0.0-rc.5의 저장된 문자 연결을 지원합니다. 현재 연결은 키와 발신번호를 직접 입력해 주세요.');
        }
        try {
            $source = new \NalApps_Notifications_NHN_Config();
            $snapshot = $source->get();
        } catch (\Throwable $error) {
            throw new \InvalidArgumentException('기존 문자 연결을 읽지 못했습니다. 키와 발신번호를 직접 입력해 주세요.');
        }
        // Use one source snapshot throughout; never copy its encrypted values.
        $sender = $snapshot['send_no'] ?? null;
        $verified = $snapshot['verified']['sms']['fingerprint'] ?? null;
        if (!is_string($sender) || !preg_match('/^[0-9]{8,13}$/D', $sender)
            || !is_string($snapshot['sms_app_key'] ?? null)
            || !is_string($snapshot['sms_secret_key'] ?? null)
            || !is_string($verified) || !preg_match('/^[a-f0-9]{64}$/D', $verified)) {
            throw new \InvalidArgumentException('기존 문자 연결의 저장 및 연결 확인을 먼저 완료하거나, 키와 발신번호를 직접 입력해 주세요.');
        }
        try {
            $appKey = $source->credential('sms_app_key', $snapshot);
            $secretKey = $source->credential('sms_secret_key', $snapshot);
            $fingerprint = $source->fingerprint('sms', $snapshot);
        } catch (\Throwable $error) {
            throw new \InvalidArgumentException('기존 문자 연결을 안전하게 읽지 못했습니다. 키와 발신번호를 직접 입력해 주세요.');
        }
        foreach ([$appKey, $secretKey] as $key) {
            if (!is_string($key) || !preg_match('/^[a-zA-Z0-9_-]{1,256}$/D', $key)) {
                throw new \InvalidArgumentException('기존 NHN 키를 문자관리에서 사용할 수 없습니다. 연결 설정에서 키를 직접 입력해 주세요.');
            }
        }
        if (!is_string($fingerprint) || !preg_match('/^[a-f0-9]{64}$/D', $fingerprint)
            || !hash_equals($verified, $fingerprint)) {
            throw new \InvalidArgumentException('기존 문자 연결이 변경되어 연결 확인이 필요합니다. 기존 연결을 확인하거나 키와 발신번호를 직접 입력해 주세요.');
        }
        return ['app_key' => $appKey, 'secret_key' => $secretKey, 'sender' => $sender];
    }
}
