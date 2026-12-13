<?php
namespace Eoingti\SmsCenter;

defined('ABSPATH') || exit;

/**
 * Local, read-only installation checks. Never opens credentials or calls NHN.
 * WordPress contracts: site_status_tests and plugin_action_links_{$plugin_file}.
 */
final class Diagnostics
{
    public function __construct(private string $pluginFile) {}

    public function register(): void
    {
        add_filter('plugin_action_links_'.plugin_basename($this->pluginFile), [$this, 'actionLinks']);
        add_filter('site_status_tests', [$this, 'tests']);
    }

    public function actionLinks(array $links): array
    {
        if (!current_user_can('manage_options') || is_network_admin()) return $links;
        return ['eoingti_sms_settings' => '<a href="'.esc_url(admin_url('admin.php?page=eoingti-sms-settings')).'">NHN 연결</a>'] + $links;
    }

    public function tests(array $tests): array
    {
        $tests['direct']['eoingti_sms_runtime'] = [
            'label' => '어잉티 문자관리 필수 서버 기능',
            'test' => [$this, 'runtime'],
        ];
        $tests['direct']['eoingti_sms_xlsx'] = [
            'label' => '어잉티 문자관리 XLSX 읽기',
            'test' => [$this, 'xlsx'],
        ];
        $tests['direct']['eoingti_sms_retention'] = [
            'label' => '어잉티 문자관리 기록 정리 일정',
            'test' => [$this, 'retention'],
        ];
        return $tests;
    }

    private function result(string $test, string $label, string $status, array $paragraphs): array
    {
        $description = '';
        foreach ($paragraphs as $paragraph) $description .= '<p>'.esc_html($paragraph).'</p>';
        return [
            'label' => $label,
            'status' => $status,
            'badge' => ['label' => '어잉티 문자관리', 'color' => 'blue'],
            'description' => $description,
            'actions' => current_user_can('manage_options') && !is_network_admin()
                ? '<p><a href="'.esc_url(admin_url('admin.php?page=eoingti-sms-settings')).'">문자관리 연결 설정 열기</a></p>'
                : '',
            'test' => $test,
        ];
    }

    public function runtime(): array
    {
        $missing = [];
        if (!function_exists('iconv')) $missing[] = 'iconv';
        $openssl = function_exists('openssl_encrypt') && function_exists('openssl_decrypt')
            && function_exists('openssl_get_cipher_methods');
        if (!$openssl || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
            $missing[] = 'OpenSSL AES-256-GCM';
        }
        if ($missing) {
            return $this->result('eoingti_sms_runtime', '문자관리의 필수 서버 기능을 사용할 수 없습니다.', 'critical', [
                '사용할 수 없는 기능: '.implode(', ', $missing).'.',
                '호스팅 관리자에게 해당 PHP 기능의 활성화를 요청해 주세요. 문자 인코딩과 암호화 저장에 필요합니다.',
                '이 검사는 서버 기능만 확인하며 실제 문자를 보내거나 NHN 연결을 확인하지 않습니다.',
            ]);
        }
        return $this->result('eoingti_sms_runtime', '문자관리의 필수 서버 기능을 사용할 수 있습니다.', 'good', [
            'iconv와 OpenSSL AES-256-GCM을 사용할 수 있습니다.',
            '실제 발송을 사용하려면 문자관리 → NHN 연결에서 키와 등록 발신번호를 확인하고 발송을 켜 주세요.',
        ]);
    }

    public function xlsx(): array
    {
        $missing = [];
        if (!class_exists('ZipArchive')) $missing[] = 'ZipArchive';
        if (!function_exists('simplexml_load_string')) $missing[] = 'SimpleXML';
        if ($missing) {
            return $this->result('eoingti_sms_xlsx', 'XLSX 주소록을 사용하려면 선택 기능이 필요합니다.', 'recommended', [
                '사용할 수 없는 선택 기능: '.implode(', ', $missing).'.',
                'CSV 주소록과 직접 입력은 계속 사용할 수 있습니다. XLSX가 필요하면 호스팅 관리자에게 해당 PHP 기능의 활성화를 요청해 주세요.',
            ]);
        }
        return $this->result('eoingti_sms_xlsx', 'XLSX 주소록을 읽을 수 있습니다.', 'good', [
            'ZipArchive와 SimpleXML을 사용할 수 있습니다. CSV도 지원합니다.',
            '주소록 양식의 휴대폰 열은 앞의 0이 유지되도록 텍스트 형식으로 입력해 주세요.',
        ]);
    }

    public function retention(): array
    {
        $next = wp_next_scheduled(MAINTENANCE);
        $policy = '매일 실행되는 정리 작업은 1일이 지난 미확정 미리보기와 90일이 지난 발송 기록을 정리합니다. 주소록은 이 작업으로 삭제하지 않습니다.';
        $external = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
        $cron = $external
            ? '자동 WP-Cron 호출이 꺼져 있습니다. 서버의 외부 스케줄러가 wp-cron.php 또는 WP-CLI cron을 정기적으로 실행하는지 확인해 주세요. 이 설정만으로 정리 실패를 판정하지는 않습니다.'
            : 'WP-Cron은 사이트 방문에 따라 실행되므로 방문이 적으면 정리가 지연될 수 있습니다.';
        if ($next === false) {
            return $this->result('eoingti_sms_retention', '문자관리 기록 정리 일정이 없습니다.', 'recommended', [
                $policy,
                '플러그인을 비활성화한 뒤 다시 활성화하면 정리 일정이 등록됩니다. 기존 설정과 주소록은 유지됩니다.',
                $cron,
            ]);
        }
        if ($next < time() - 2 * DAY_IN_SECONDS) {
            return $this->result('eoingti_sms_retention', '문자관리 기록 정리가 48시간 넘게 지연되고 있습니다.', 'recommended', [
                $policy,
                '호스팅 관리자에게 WP-Cron 또는 외부 스케줄러의 실행 상태를 확인해 달라고 요청해 주세요.',
                $cron,
            ]);
        }
        return $this->result('eoingti_sms_retention', '문자관리 기록 정리 일정이 등록되어 있습니다.', 'good', [
            $policy,
            $cron,
            '이 검사는 일정만 읽으며 정리 작업이나 문자 발송을 실행하지 않습니다.',
        ]);
    }
}
