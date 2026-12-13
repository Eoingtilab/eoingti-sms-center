<?php
namespace Eoingti\SmsCenter;

defined('ABSPATH') || exit;
global $wpdb;

$post = admin_url('admin-post.php');
$settingsSnapshot = $tab === 'settings' ? settings_snapshot() : null;
$prefs = $settingsSnapshot ? $settingsSnapshot['settings'] : settings();
$notice = $this->read($_GET, 'notice', 30);
$token = $this->read($_GET, 'preview', 64);
$preview = $token !== '' && in_array($tab, ['send','contacts'], true)
    ? $this->preview($tab === 'send' ? 'send' : 'import', $token) : null;
$messages = [
    'settings' => 'NHN 연결 설정을 저장했습니다.', 'disabled' => '실제 발송을 껐습니다.',
    'connection_imported' => '기존 NHN 연결을 가져왔습니다. 실제 발송은 꺼져 있습니다. 발신번호와 예상 단가를 확인한 뒤 발송을 켜 주세요.',
    'contact' => '주소를 저장했습니다.', 'deleted' => '주소를 삭제했습니다.',
    'import' => sprintf('가져오기 완료 · 새 주소 %d개 · 기존 주소 %d개 유지',
        absint($this->read($_GET, 'added', 5)), absint($this->read($_GET, 'skipped', 5))),
    'cancelled' => '미리보기를 취소했습니다. 실제 발송하거나 주소를 저장하지 않았습니다.',
    'refreshed' => 'NHN 결과를 저장했습니다.', 'unavailable' => 'NHN에서 새 결과를 확인하지 못했습니다.',
    'refresh_again' => '다른 조회가 먼저 반영되었습니다. 현재 결과를 확인해 주세요.',
];
$help = [
    'send' => '수신자와 본문을 입력하고 ‘발송 미리보기’를 누릅니다. 대상·발신번호·예상 요금을 확인한 뒤 ‘문자 보내기’를 눌러야 실제 발송합니다. 결과는 발송 내역에서 확인합니다.',
    'contacts' => '주소를 추가하거나 CSV·엑셀을 가져올 수 있습니다. 파일은 미리보기에서 확인한 뒤 저장합니다. 기존 전화번호의 정보와 수신거부는 유지됩니다. 목록에서 필요한 행을 선택해 메시지를 작성할 수 있습니다.',
    'history' => '접수는 NHN이 요청을 받았다는 뜻입니다. ‘결과 확인’은 NHN 상태를 조회합니다. 결과 미확인은 NHN 콘솔에서 확인한 뒤 다시 발송할지 판단해 주세요.',
    'settings' => 'NHN 키를 저장하면 등록 발신번호를 불러옵니다. 번호가 여럿이면 선택한 뒤 실제 발송을 켜세요. 단가는 예상액 계산용입니다. 외부 서비스에 전달되는 항목과 데이터 보관 방식은 설치 안내에 있습니다.',
];
$escape = static fn ($value) => esc_html((string) $value);
$mask = static fn ($phone) => substr($phone, 0, 3).'-****-'.substr($phone, -4);
$states = ['accepted'=>'접수', 'delivered'=>'전달 완료', 'failed'=>'실패', 'unknown'=>'결과 미확인'];
$summarize = static function ($results, $total = 0) use ($states): array {
    $counts = array_fill_keys(array_keys($states), 0);
    foreach (is_array($results) ? $results : [] as $result) {
        $key = is_array($result) && is_string($result['state'] ?? null) ? $result['state'] : 'unknown';
        $counts[isset($counts[$key]) ? $key : 'unknown']++;
    }
    $counts['unknown'] += max(0, $total - array_sum($counts));
    return $counts;
};
?>
<div class="wrap esms nalapps-has-global-header">
    <details class="esms-help"><summary>이 화면 사용법</summary><p><?= $escape($help[$tab]) ?></p></details>
    <?php if (isset($messages[$notice])): ?>
        <div class="notice notice-info inline"><p><?= $escape($messages[$notice]) ?></p></div>
    <?php endif; ?>
    <?php if ($token !== '' && !$preview): ?>
        <div class="notice notice-warning inline"><p>미리보기가 만료되었거나 이미 처리되었습니다.</p></div>
    <?php endif; ?>

    <?php if ($tab === 'settings'):
        $registered = credentials($prefs);
    ?>
        <?php if ($prefs['secret'] === '' && ExistingConnection::available()): ?>
            <section class="nalapps-panel esms-card esms-settings">
                <div class="nalapps-panel-heading"><h2>이 사이트의 NHN 연결 사용</h2></div>
                <p>NalApps Notifications에 저장된 문자 연결을 한 번 가져올 수 있습니다. 기존 알림 설정과 발송 상태는 그대로 유지됩니다.</p>
                <form action="<?= esc_url($post) ?>" method="post">
                    <?php $this->form('import_connection'); ?>
                    <input type="hidden" name="settings_revision" value="<?= esc_attr($settingsSnapshot['revision']) ?>">
                    <label><input type="checkbox" name="confirm_import" value="1" required> 저장된 NHN 문자 연결을 이 문자관리에 가져옵니다.</label>
                    <p class="nalapps-help">등록 발신번호만 확인하며 실제 문자는 보내지 않습니다. 새 문자관리는 발송이 꺼진 상태로 저장됩니다.</p>
                    <div class="nalapps-inline-actions esms-actions"><button class="button">기존 NHN 연결 가져오기</button></div>
                </form>
            </section>
        <?php endif; ?>
        <form class="nalapps-panel esms-card esms-settings" action="<?= esc_url($post) ?>" method="post">
            <?php $this->form('settings'); ?>
            <input type="hidden" name="settings_revision" value="<?= esc_attr($settingsSnapshot['revision']) ?>">
            <div class="nalapps-panel-heading"><h2>연결 설정</h2></div>
            <p><span class="esms-status <?= $prefs['enabled'] ? 'is-on' : 'is-off' ?>"><?= $prefs['enabled'] ? '실제 발송 켜짐' : '실제 발송 꺼짐' ?></span></p>
            <?php if ($prefs['secret'] !== '' && !$registered): ?>
                <div class="nalapps-notice is-danger" role="alert">저장된 연결 키를 읽을 수 없습니다. 발송은 차단되며 App Key와 Secret Key를 다시 등록해야 합니다.</div>
            <?php endif; ?>
            <?php foreach (['app_key'=>'App Key', 'secret_key'=>'Secret Key'] as $name => $label): ?>
                <label class="esms-field"><?= $escape($label) ?>
                    <input type="password" name="<?= esc_attr($name) ?>" maxlength="256" autocomplete="new-password"
                        placeholder="<?= isset($registered[$name]) ? '등록됨 · 비우면 기존 키 유지' : 'NHN 콘솔에서 복사' ?>">
                </label>
            <?php endforeach; ?>
            <label class="esms-field">등록 발신번호
                <select name="sender" <?= !$prefs['numbers'] ? 'disabled' : '' ?>>
                    <option value="">선택</option>
                    <?php foreach ($prefs['numbers'] as $number): ?>
                        <option value="<?= esc_attr($number) ?>" <?php selected($prefs['sender'], $number); ?>><?= $escape($number) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <p class="description">키를 처음 저장하거나 변경하면 실제 발송은 꺼진 상태로 저장됩니다.</p>
            <div class="nalapps-grid nalapps-grid-2 esms-grid">
                <?php foreach (['sms_cost'=>'SMS 예상 단가 (원)', 'lms_cost'=>'LMS 예상 단가 (원)'] as $name=>$label): ?>
                    <label class="esms-field"><?= $escape($label) ?>
                        <input name="<?= esc_attr($name) ?>" type="text" inputmode="decimal" maxlength="10" value="<?= esc_attr($prefs[$name]) ?>" placeholder="미입력 시 금액 미표시">
                    </label>
                <?php endforeach; ?>
            </div>
            <label><input type="checkbox" name="enabled" value="1" <?php checked($prefs['enabled']); ?>> 실제 문자 발송 켜기</label>
            <div class="nalapps-inline-actions esms-actions">
                <button class="button button-primary">연결 확인 및 저장</button>
                <?php if ($prefs['enabled']): ?><button class="button" name="disable_now" value="1" formnovalidate>즉시 발송 끄기</button><?php endif; ?>
            </div>
        </form>
        <section class="nalapps-panel esms-card esms-settings">
            <div class="nalapps-panel-heading"><h2>사용 환경</h2></div>
            <dl class="esms-system">
                <dt>플러그인 버전</dt><dd><?= $escape(VERSION) ?></dd>
                <dt>문자 인코딩</dt><dd><?= function_exists('iconv') ? '사용 가능' : 'iconv 필요' ?></dd>
                <dt>암호화</dt><dd><?= function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true) ? '사용 가능' : 'OpenSSL 필요' ?></dd>
                <dt>엑셀 가져오기</dt><dd><?= class_exists('\ZipArchive') && function_exists('simplexml_load_string') ? '사용 가능' : 'CSV만 사용 가능' ?></dd>
                <dt>등록 발신번호</dt><dd><?= count($prefs['numbers']) ?>개</dd>
                <dt>실제 발송</dt><dd><?= $prefs['enabled'] ? '켜짐' : '꺼짐' ?></dd>
            </dl>
            <p class="nalapps-help">암호화된 기록을 복구하려면 DB와 기존 WordPress 인증 키·salt를 함께 보존해 주세요.</p>
        </section>
    <?php elseif ($tab === 'send'):
        $selected = isset($_GET['select']) && is_string($_GET['select'])
            ? array_filter(explode(',', $this->read($_GET, 'select', 1500)), 'ctype_digit') : [];
        $selected = array_slice(array_values(array_unique(array_map('absint', $selected))), 0, 60);
        $groups = $wpdb->get_col("SELECT DISTINCT group_name FROM ".table('contacts')." WHERE group_name<>'' AND opted_out=0 ORDER BY group_name LIMIT 500");
        $draft = $preview['data'] ?? [];
        $reuse = absint($this->read($_GET, 'reuse', 20));
        $reuseUnavailable = false;
        if (!$preview && $reuse) {
            $source = $this->historyRow($reuse);
            $past = $source ? Vault::open($source['payload'], 'send:'.$source['token']) : null;
            if ($past && isset($past['body'], $past['title'], $past['type'])) {
                $draft = array_intersect_key($past, array_flip(['body','title','type']));
                $selected = [];
            } else $reuseUnavailable = true;
        }
        $formId = 'esms-compose';
    ?>
        <div class="nalapps-kpi-grid esms-kpis">
            <div class="nalapps-kpi-card"><span class="nalapps-kpi-label">발송 상태</span><strong class="nalapps-kpi-value"><?= $prefs['enabled'] ? '사용 중' : '미리보기' ?></strong><p>발송은 최종 확인 후에만 진행합니다.</p></div>
            <div class="nalapps-kpi-card"><span class="nalapps-kpi-label">선택 발신번호</span><strong class="nalapps-kpi-value"><?= $escape($prefs['sender'] ?: '미설정') ?></strong><p>NHN 등록 번호만 사용합니다.</p></div>
            <div class="nalapps-kpi-card"><span class="nalapps-kpi-label">예상 단가</span><strong class="nalapps-kpi-value esms-rates"><?= $escape($prefs['sms_cost'] === '' ? 'SMS —' : 'SMS '.$prefs['sms_cost'].'원') ?></strong><p><?= $escape($prefs['lms_cost'] === '' ? 'LMS 단가 미설정' : 'LMS '.$prefs['lms_cost'].'원') ?></p></div>
        </div>
        <?php if ($reuseUnavailable): ?><div class="nalapps-notice is-warning" role="alert">이전 문자 내용을 불러올 수 없습니다.</div>
        <?php elseif ($reuse && !$preview): ?><div class="nalapps-notice">이전 문자 내용만 불러왔습니다. 받는 사람은 새로 선택해 주세요.</div><?php endif; ?>
        <?php if (!$prefs['enabled']): ?>
            <div class="notice notice-warning inline"><p>현재 미리보기만 사용할 수 있습니다. <a href="<?= esc_url($this->url('settings')) ?>">NHN 연결 설정</a></p></div>
        <?php endif; ?>
        <?php if ($preview): ?>
            <section class="nalapps-panel esms-card">
                <div class="nalapps-panel-heading"><h2>발송 확인</h2></div>
                <?php
                $count = count($draft['phones']);
                $cost = $draft['unit_cost'] === '' ? '단가 미설정' : number_format((float)$draft['unit_cost'] * $count, 3).'원';
                ?>
                <p><strong><?= $escape(strtoupper($draft['type'])) ?> · <?= $count ?>명</strong> · <?= $escape($draft['bytes']) ?>바이트 · 예상 <?= $escape($cost) ?></p>
                <p>발신번호 <?= $escape($draft['sender'] ?: '미설정') ?> · 중복 <?= $escape($draft['duplicates']) ?>명 · 수신거부 <?= $escape($draft['excluded']) ?>명 제외</p>
                <?php if ($draft['type'] === 'lms'): ?><p><strong><?= $escape($draft['title']) ?></strong></p><?php endif; ?>
                <div class="esms-message"><?= $escape($draft['body']) ?></div>
                <details><summary>수신자 목록 (<?= $count ?>명, 일부 번호 가림)</summary>
                    <p class="esms-numbers"><?= $escape(implode(' · ', array_map($mask, $draft['phones']))) ?></p>
                </details>
                <p class="nalapps-notice is-warning" data-preview-stale role="status" aria-live="polite" hidden>작성 내용을 변경했습니다. 새 미리보기를 만든 뒤 발송해 주세요.</p>
                <form action="<?= esc_url($post) ?>" method="post" class="esms-confirm" data-confirm-preview>
                    <?php $this->form('dispatch'); ?>
                    <input type="hidden" name="token" value="<?= esc_attr($token) ?>">
                    <label><input type="checkbox" name="confirm" value="1" required <?= $prefs['enabled'] ? '' : 'disabled' ?>> 발송 대상과 문구를 확인했습니다.</label>
                    <button class="button button-primary" <?= $prefs['enabled'] ? '' : 'disabled' ?>>문자 보내기</button>
                    <a class="button" href="#esms-compose">아래에서 내용 수정</a>
                </form>
                <form action="<?= esc_url($post) ?>" method="post" class="esms-cancel">
                    <?php $this->form('cancel_preview'); ?>
                    <input type="hidden" name="kind" value="send"><input type="hidden" name="token" value="<?= esc_attr($token) ?>">
                    <button class="button">미리보기 취소</button>
                </form>
            </section>
        <?php endif; ?>
        <form id="<?= esc_attr($formId) ?>" action="<?= esc_url($post) ?>" method="post" enctype="multipart/form-data">
            <?php $this->form('preview'); ?>
            <div class="nalapps-grid nalapps-grid-2 esms-grid">
                <section class="nalapps-panel esms-card">
                    <div class="nalapps-panel-heading"><h2>받는 사람</h2></div>
                    <label class="esms-field">입력 방법
                        <select name="mode" data-recipient-mode>
                            <?php foreach (['direct'=>'번호 직접 입력', 'group'=>'주소록 그룹', 'file'=>'CSV·엑셀 파일', 'selected'=>'주소록에서 선택한 대상'] as $mode=>$label):
                                if ($mode === 'selected' && !$selected) continue; ?>
                                <option value="<?= esc_attr($mode) ?>" <?php selected($selected ? 'selected' : 'direct', $mode); ?>><?= $escape($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="esms-field" data-mode="direct">휴대폰 번호
                        <textarea name="phones" rows="8" maxlength="16000" placeholder="한 줄에 한 번호, 최대 500명"><?= esc_textarea(implode("\n", $draft['phones'] ?? [])) ?></textarea>
                    </label>
                    <label class="esms-field" data-mode="group">주소록 그룹
                        <select name="group"><option value="">그룹 선택</option>
                            <?php foreach ($groups as $group): ?><option value="<?= esc_attr($group) ?>"><?= $escape($group) ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label class="esms-field" data-mode="file">수신자 명단
                        <input type="file" name="recipient_file" accept=".csv,.xlsx">
                        <small>이름·휴대폰·그룹 순서, 최대 500행 / 2MB</small>
                    </label>
                    <?php if ($selected): ?><div data-mode="selected">주소록에서 <?= count($selected) ?>명 선택
                        <?php foreach ($selected as $id): ?><input type="hidden" name="contacts[]" value="<?= $id ?>"><?php endforeach; ?>
                    </div><?php endif; ?>
                    <p class="description">중복 번호와 수신거부 번호를 제외한 인원은 미리보기에서 확인할 수 있습니다.</p>
                </section>
                <section class="nalapps-panel esms-card">
                    <div class="nalapps-panel-heading"><h2>문자 내용</h2></div>
                    <label class="esms-field">문자 형식 <select name="type" data-message-type>
                        <option value="auto">자동 전환</option>
                        <option value="sms" <?php selected($draft['type'] ?? '', 'sms'); ?>>SMS · 90바이트</option>
                        <option value="lms" <?php selected($draft['type'] ?? '', 'lms'); ?>>LMS · 2,000바이트</option>
                    </select></label>
                    <label class="esms-field">제목 <small>LMS일 때 필요</small>
                        <input type="text" name="title" maxlength="40" data-message-title aria-describedby="esms-title-count" value="<?= esc_attr($draft['title'] ?? '') ?>">
                        <small id="esms-title-count" data-title-count>장문 제목은 40바이트 이내입니다.</small>
                    </label>
                    <label class="esms-field">본문
                        <textarea name="body" rows="8" maxlength="2000" required data-message-body><?= esc_textarea($draft['body'] ?? '') ?></textarea>
                    </label>
                    <p class="esms-byte-count" data-byte-count role="status" aria-live="polite"></p>
                    <p class="nalapps-help">예상 바이트이며, 실제 EUC-KR 변환 결과와 발송 가능 여부는 서버에서 확인합니다.</p>
                    <div class="esms-preview"><span class="nalapps-section-kicker">MESSAGE PREVIEW</span><div class="esms-message" data-message-preview>작성한 내용이 표시됩니다.</div></div>
                </section>
            </div>
            <p class="nalapps-help">안내·업무용 일반 문자만 지원합니다. 광고 문자 전용 발송·080 수신거부 연동은 이 버전의 지원 범위가 아닙니다.</p>
            <div class="nalapps-inline-actions esms-actions"><button class="button button-primary">발송 미리보기</button></div>
        </form>
    <?php elseif ($tab === 'contacts'):
        $search = $this->read($_GET, 'q', 200);
        $group = $this->read($_GET, 'group', 200);
        $edit = absint($this->read($_GET, 'edit', 20));
        $item = ($edit ? $this->contact($edit) : null) ?? ['id'=>0, 'name'=>'', 'phone'=>'', 'group_name'=>'', 'opted_out'=>0];
        $groups = $wpdb->get_col("SELECT DISTINCT group_name FROM ".table('contacts')." WHERE group_name<>'' ORDER BY group_name LIMIT 500");
        $page = max(1, min(1000000, absint($this->read($_GET, 'paged', 7))));
        $like = '%'.$wpdb->esc_like($search).'%';
        $sql = 'SELECT * FROM '.table('contacts')." WHERE (%s='' OR group_name=%s) AND (name LIKE %s OR phone LIKE %s OR group_name LIKE %s)";
        $rows = $wpdb->get_results($wpdb->prepare($sql.' ORDER BY id DESC LIMIT 51 OFFSET %d',
            $group, $group, $like, $like, $like, ($page-1)*50), ARRAY_A);
        $endpoint = $this->url('contacts', ['q'=>$search,'group'=>$group]);
    ?>
        <?php if ($preview): ?>
            <section class="nalapps-panel esms-card">
                <div class="nalapps-panel-heading"><h2>주소 가져오기 확인</h2></div>
                <p><?= count($preview['data']['contacts']) ?>개 주소 · 파일 안 중복 <?= $escape($preview['data']['duplicates']) ?>개. 기존 번호의 정보와 수신거부는 유지합니다.</p>
                <details><summary>파일에 있는 주소 확인</summary>
                    <ul><?php foreach ($preview['data']['contacts'] as $row): ?><li><?= $escape($row['name'].' · '.$mask($row['phone']).' · '.$row['group']) ?></li><?php endforeach; ?></ul>
                </details>
                <form action="<?= esc_url($post) ?>" method="post">
                    <?php $this->form('import_commit'); ?>
                    <input type="hidden" name="token" value="<?= esc_attr($token) ?>">
                    <div class="nalapps-inline-actions esms-actions"><button class="button button-primary">새 주소 저장</button></div>
                </form>
                <form action="<?= esc_url($post) ?>" method="post" class="esms-cancel">
                    <?php $this->form('cancel_preview'); ?>
                    <input type="hidden" name="kind" value="import"><input type="hidden" name="token" value="<?= esc_attr($token) ?>">
                    <button class="button">가져오기 취소</button>
                </form>
            </section>
        <?php endif; ?>
        <div class="nalapps-grid nalapps-grid-2 esms-grid">
            <form class="nalapps-panel esms-card" action="<?= esc_url($post) ?>" method="post">
                <div class="nalapps-panel-heading"><h2><?= $item['id'] ? '주소 수정' : '주소 추가' ?></h2></div>
                <?php $this->form('contact'); ?>
                <input type="hidden" name="id" value="<?= esc_attr($item['id']) ?>">
                <label class="esms-field">이름 <input type="text" name="name" required maxlength="50" value="<?= esc_attr($item['name']) ?>"></label>
                <label class="esms-field">휴대폰 <input name="phone" type="tel" required maxlength="24" value="<?= esc_attr($item['phone']) ?>"></label>
                <label class="esms-field">그룹 <input type="text" name="group_name" maxlength="50" value="<?= esc_attr($item['group_name']) ?>" list="esms-groups"></label>
                <datalist id="esms-groups"><?php foreach ($groups as $name): ?><option value="<?= esc_attr($name) ?>"><?php endforeach; ?></datalist>
                <label><input type="checkbox" name="opted_out" value="1" <?php checked($item['opted_out'], 1); ?>> 수신거부</label>
                <?php if ((int) $item['opted_out'] === 1): ?>
                    <p class="nalapps-help">수신거부를 해제할 때만 아래 재동의 확인을 선택해 주세요.</p>
                    <label><input type="checkbox" name="confirm_opt_in" value="1"> 수신자의 재동의를 확인했습니다.</label>
                <?php endif; ?>
                <div class="nalapps-inline-actions esms-actions"><button class="button button-primary">주소 저장</button>
                <?php if ($item['id']): ?><a class="button" href="<?= esc_url($endpoint) ?>">취소</a><?php endif; ?></div>
            </form>
            <section class="nalapps-panel esms-card">
                <div class="nalapps-panel-heading"><h2>파일로 가져오기</h2></div>
                <form action="<?= esc_url($post) ?>" method="post" enctype="multipart/form-data">
                    <?php $this->form('import'); ?>
                    <label class="esms-field">CSV·엑셀 명단<input name="recipient_file" type="file" accept=".csv,.xlsx" required></label>
                    <p class="description">최대 500행 / 2MB. 첫 줄을 이름·휴대폰·그룹 순으로 유지해 주세요.</p>
                    <div class="nalapps-inline-actions esms-actions"><button class="button button-primary">가져오기 미리보기</button></div>
                </form>
                <form class="nalapps-inline-actions esms-actions" action="<?= esc_url($post) ?>" method="post">
                    <?php $this->form('template'); ?>
                    <button class="button" name="format" value="csv">CSV 양식</button>
                    <?php if (class_exists('\ZipArchive') && function_exists('simplexml_load_string')): ?><button class="button" name="format" value="xlsx">엑셀 양식</button><?php endif; ?>
                </form>
            </section>
        </div>
        <section class="nalapps-panel esms-card">
            <div class="nalapps-panel-heading"><h2>저장된 주소</h2></div>
            <form class="nalapps-inline-actions esms-actions" method="get" action="<?= esc_url(admin_url('admin.php')) ?>">
                <input type="hidden" name="page" value="eoingti-sms-contacts">
                <label>그룹 <select name="group"><option value="">전체</option>
                    <?php foreach ($groups as $name): ?><option value="<?= esc_attr($name) ?>" <?php selected($name, $group); ?>><?= $escape($name) ?></option><?php endforeach; ?>
                </select></label>
                <label>검색 <input type="search" name="q" value="<?= esc_attr($search) ?>" placeholder="이름 또는 번호"></label>
                <button class="button">검색</button>
            </form>
            <div class="nalapps-inline-actions esms-actions"><button class="button" type="button" data-compose-selected disabled
                data-url="<?= esc_url($this->url('send')) ?>">선택한 주소에 문자 작성</button></div>
            <div class="esms-table"><table class="wp-list-table widefat striped">
                <thead><tr><th scope="col"><input type="checkbox" data-select-all aria-label="현재 페이지 전체 선택"></th>
                    <th scope="col">이름</th><th scope="col">휴대폰</th><th scope="col">그룹</th><th scope="col">상태</th><th scope="col">관리</th></tr></thead>
                <tbody>
                <?php if (!$rows): ?><tr><td colspan="6">표시할 주소가 없습니다.</td></tr><?php endif; ?>
                <?php foreach (array_slice($rows ?: [], 0, 50) as $row): $id = (int)$row['id']; ?>
                    <tr><td><input type="checkbox" data-contact-id value="<?= $id ?>" aria-label="<?= esc_attr($row['name'].' 선택') ?>" <?= $row['opted_out'] ? 'disabled' : '' ?>></td>
                        <td><?= $escape($row['name']) ?></td><td><?= $escape($row['phone']) ?></td><td><?= $escape($row['group_name'] ?: '—') ?></td>
                        <td><?= $row['opted_out'] ? '수신거부' : '수신 가능' ?></td>
                        <td><a href="<?= esc_url(add_query_arg('edit', $id, $endpoint)) ?>">수정</a>
                            <?php if (!$row['opted_out']): ?> · <a href="<?= esc_url($this->url('send', ['select'=>$id])) ?>">문자 작성</a>
                            <details><summary>삭제</summary><form action="<?= esc_url($post) ?>" method="post"><?php $this->form('delete'); ?>
                                <input type="hidden" name="id" value="<?= $id ?>">
                                <label><input name="confirm" type="checkbox" value="1" required> 삭제 확인</label><button class="button">주소 삭제</button>
                            </form></details><?php endif; ?>
                        </td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <div class="nalapps-inline-actions esms-actions">
                <?php if ($page > 1): ?><a class="button" href="<?= esc_url(add_query_arg('paged', $page-1, $endpoint)) ?>">이전</a><?php endif; ?>
                <?php if (count($rows ?: []) > 50): ?><a class="button" href="<?= esc_url(add_query_arg('paged', $page+1, $endpoint)) ?>">다음</a><?php endif; ?>
            </div>
        </section>
    <?php elseif ($tab === 'history'):
        $id = absint($this->read($_GET, 'job', 20));
        $row = $id ? $this->historyRow($id) : null;
        $page = max(1, min(1000000, absint($this->read($_GET, 'paged', 7))));
        if ($row):
            $data = Vault::open($row['payload'], 'send:'.$row['token']);
            $decoded = json_decode($row['results'] ?? '', true);
            $results = is_array($decoded) ? $decoded : [];
        ?>
            <section class="nalapps-panel esms-card">
                <p><a href="<?= esc_url($this->url('history')) ?>">← 발송 목록</a></p>
                <div class="nalapps-panel-heading"><h2>발송 #<?= $id ?></h2></div>
                <?php if ($data): ?>
                    <p class="esms-history-meta"><?= $escape(get_date_from_gmt($row['created'], 'Y-m-d H:i:s')) ?> · <?= $escape(strtoupper($data['type'])) ?> · <?= $escape(count($data['phones'])) ?>명 · <?= $escape($data['bytes']) ?>바이트</p>
                    <div class="nalapps-inline-actions esms-actions"><a class="button" href="<?= esc_url($this->url('send', ['reuse'=>$id])) ?>">내용만 다시 작성</a></div>
                    <div class="esms-result-grid">
                    <?php foreach ($summarize($results, count($data['phones'])) as $key => $count): ?>
                        <div class="nalapps-kpi-card"><span class="nalapps-kpi-label"><?= $escape($states[$key]) ?></span><strong class="nalapps-kpi-value"><?= $count ?></strong></div>
                    <?php endforeach; ?></div>
                    <?php if ($data['type'] === 'lms'): ?><p><strong><?= $escape($data['title']) ?></strong></p><?php endif; ?>
                    <?php if ($row['state'] === 'processing'): ?><p>처리 중이거나 응답을 기록하지 못했습니다. 시간이 지나도 유지되면 NHN 콘솔의 발송 내역을 확인해 주세요.</p><?php endif; ?>
                    <div class="esms-message"><?= $escape($data['body']) ?></div>
                    <div class="esms-table"><table class="wp-list-table widefat striped">
                        <thead><tr><th scope="col">수신자</th><th scope="col">상태</th><th scope="col">관리</th></tr></thead>
                        <tbody><?php foreach ($data['phones'] as $i => $phone):
                            $result = is_array($results[$i] ?? null) ? $results[$i] : ['state'=>'unknown'];
                            $resultState = is_string($result['state'] ?? null) && isset($states[$result['state']]) ? $result['state'] : 'unknown'; ?>
                            <tr><td><?= $escape($mask($phone)) ?></td><td><span class="esms-result <?= esc_attr($resultState) ?>"><?= $escape($states[$resultState]) ?></span>
                                <?php if (is_string($result['code'] ?? null) && preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $result['code'])): ?><details><summary>진단 코드</summary><code><?= $escape($result['code']) ?></code></details><?php endif; ?></td>
                                <td><?php if (!empty($result['provider_id']) && in_array($resultState, ['accepted','unknown'], true)): ?>
                                    <form action="<?= esc_url($post) ?>" method="post"><?php $this->form('refresh'); ?>
                                        <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="recipient" value="<?= (int)$i ?>">
                                        <button class="button">결과 확인</button>
                                    </form><?php endif; ?></td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                <?php else: ?><p>보관된 내용을 복호화하지 못했습니다. 사이트의 인증 키와 백업을 확인해 주세요.</p><?php endif; ?>
            </section>
        <?php else:
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT id,actor,state,created,results FROM '.table('jobs')." WHERE kind='send' AND state IN ('processing','complete') ORDER BY id DESC LIMIT 31 OFFSET %d",
                ($page-1)*30
            ), ARRAY_A);
        ?>
            <section class="nalapps-panel esms-card">
                <div class="nalapps-panel-heading"><h2>최근 발송 요청</h2></div>
                <div class="esms-table"><table class="wp-list-table widefat striped">
                    <thead><tr><th scope="col">요청</th><th scope="col">요청 시각</th><th scope="col">상태</th></tr></thead>
                    <tbody>
                    <?php if (!$rows): ?><tr><td colspan="3">표시할 발송 내역이 없습니다.</td></tr><?php endif; ?>
                    <?php foreach (array_slice($rows ?: [], 0, 30) as $job):
                        $summary = $summarize(json_decode($job['results'] ?? '', true));
                        $labels = [];
                        foreach ($states as $key => $label) if (!empty($summary[$key])) $labels[] = $label.' '.$summary[$key].'건';
                    ?>
                        <tr><td><a href="<?= esc_url($this->url('history', ['job'=>(int)$job['id']])) ?>">발송 #<?= (int)$job['id'] ?></a></td>
                            <td><?= $escape(get_date_from_gmt($job['created'], 'Y-m-d H:i:s')) ?></td>
                            <td><?= $escape($job['state'] === 'processing' ? '처리 중 / 결과 확인 필요' : (implode(' · ', $labels) ?: '결과 미확인')) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <div class="nalapps-inline-actions esms-actions">
                    <?php if ($page > 1): ?><a class="button" href="<?= esc_url($this->url('history', ['paged'=>$page-1])) ?>">이전</a><?php endif; ?>
                    <?php if (count($rows ?: []) > 30): ?><a class="button" href="<?= esc_url($this->url('history', ['paged'=>$page+1])) ?>">다음</a><?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>
