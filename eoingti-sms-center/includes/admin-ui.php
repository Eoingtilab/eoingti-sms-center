<?php
/**
 * NalApps Admin UI adapter — derived from NalApps WordPress Plugin Standard v4.7.0.
 * Copyright (c) 2026 EOINGTI Lab. GPL-2.0-or-later.
 */
namespace Eoingti\SmsCenter;

defined('ABSPATH') || exit;

final class NalAppsAdminUi
{
    private const HANDLE = 'eoingti-sms-nalapps-ui';
    private array $screens = [];

    public function __construct(private string $pluginFile, private array $tabs) {}

    public function register(): void
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets'], 20);
        add_filter('admin_body_class', [$this, 'bodyClass']);
        add_action('in_admin_header', [$this, 'renderHeader'], 20);
    }

    public function addScreen(string $tab, string|false $hook): void
    {
        if ($hook && isset($this->tabs[$tab])) $this->screens[$hook] = $tab;
    }

    private function active(string $hook = ''): ?string
    {
        if (!current_user_can('manage_options')) return null;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $id = $hook !== '' ? $hook : ($screen->id ?? '');
        return $this->screens[$id] ?? null;
    }

    public function enqueueAssets(string $hook): void
    {
        if ($this->active($hook) === null) return;
        $url = fn ($file) => plugins_url($file, $this->pluginFile);
        wp_enqueue_style(self::HANDLE, $url('assets/css/nalapps-admin-ui.css'), [], VERSION);
        wp_enqueue_style(self::HANDLE.'-typography', $url('assets/css/nalapps-admin-typography.css'), [self::HANDLE], VERSION);
        wp_enqueue_style('eoingti-sms', $url('assets/admin.css'), [self::HANDLE.'-typography'], VERSION);
        wp_enqueue_script(self::HANDLE, $url('assets/js/nalapps-admin-ui.js'), [], VERSION, true);
        wp_enqueue_script('eoingti-sms', $url('assets/admin.js'), [self::HANDLE], VERSION, true);
    }

    public function bodyClass(string $classes): string
    {
        return $this->active() === null ? $classes : $classes.' nalapps-admin-screen eoingti-sms-admin-screen';
    }

    public function renderHeader(): void
    {
        $active = $this->active();
        if ($active === null) return;
        $descriptions = [
            'send' => '받는 사람과 내용을 확인하고 안전하게 SMS·LMS를 발송합니다.',
            'contacts' => '주소록과 그룹, 파일 명단, 수신거부를 관리합니다.',
            'history' => '발송 요청과 수신 결과를 확인합니다.',
            'settings' => 'NHN Cloud 연결, 등록 발신번호와 예상 단가를 관리합니다.',
        ];
        ?>
        <div class="nalapps-shell esms-header">
            <div class="nalapps-global-nav">
                <div class="nalapps-brand">
                    <span class="nalapps-brand__mark" aria-hidden="true"><span class="dashicons dashicons-email-alt"></span></span>
                    <span class="nalapps-brand__text"><strong>어잉티 문자관리</strong><small>EOINGTI SMS CENTER</small></span>
                </div>
                <nav class="nalapps-nav" aria-label="문자관리 메뉴">
                    <?php foreach ($this->tabs as $tab => $title):
                        $url = add_query_arg('page', 'eoingti-sms'.($tab === 'send' ? '' : '-'.$tab), admin_url('admin.php')); ?>
                        <a class="<?= $tab === $active ? 'is-active' : '' ?>" href="<?= esc_url($url) ?>" <?= $tab === $active ? 'aria-current="page"' : '' ?>><?= esc_html($title) ?></a>
                    <?php endforeach; ?>
                </nav>
            </div>
            <div class="nalapps-page-header">
                <div class="nalapps-page-header__copy">
                    <span class="nalapps-page-kicker">EOINGTI LAB · NALAPPS</span>
                    <h1><?= esc_html($this->tabs[$active]) ?></h1>
                    <p><?= esc_html($descriptions[$active]) ?></p>
                </div>
                <?php if ($active !== 'send'): ?>
                    <div class="nalapps-page-actions"><a class="button button-primary" href="<?= esc_url(add_query_arg('page', 'eoingti-sms', admin_url('admin.php'))) ?>">문자 작성</a></div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}
