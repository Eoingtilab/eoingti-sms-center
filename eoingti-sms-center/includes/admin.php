<?php
namespace Eoingti\SmsCenter;

defined('ABSPATH') || exit;

final class Admin
{
    private const PAGE = 'eoingti-sms';
    private const CAP = 'manage_options';
    private const SLUG = ['send' => '문자 작성', 'contacts' => '주소록',
        'history' => '발송 내역', 'settings' => 'NHN 연결'];

    private NalAppsAdminUi $ui;

    public function __construct(private string $pluginFile)
    {
        $this->ui = new NalAppsAdminUi($pluginFile, self::SLUG);
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        $this->ui->register();
        add_action('admin_post_eoingti_sms', [$this, 'submit']);
    }

    public function menu(): void
    {
        $this->ui->addScreen('send', add_menu_page('어잉티 문자관리', '문자관리', self::CAP, self::PAGE, [$this, 'screen'], 'dashicons-email-alt'));
        add_submenu_page(self::PAGE, '문자 작성', '문자 작성', self::CAP, self::PAGE, [$this, 'screen']);
        foreach (array_slice(self::SLUG, 1, null, true) as $tab => $title) {
            $this->ui->addScreen($tab, add_submenu_page(self::PAGE, $title, $title, self::CAP, self::PAGE.'-'.$tab, [$this, 'screen']));
        }
    }

    public function screen(): void
    {
        $this->authorize();
        $page = $this->read($_GET, 'page', 60);
        $tab = substr($page, strlen(self::PAGE) + 1) ?: 'send';
        if (!isset(self::SLUG[$tab])) $tab = 'send';
        $this->render($tab);
    }

    public function submit(): void
    {
        $this->authorize();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('POST 요청만 가능합니다.', '', ['response' => 405]);
        $action = $this->read($_POST, 'operation', 40);
        check_admin_referer('eoingti_sms_'.$action);
        try {
            switch ($action) {
                case 'settings': $this->saveSettings(); break;
                case 'import_connection': $this->importConnection(); break;
                case 'contact': $this->saveContact(); break;
                case 'delete': $this->deleteContact(); break;
                case 'template': $this->downloadTemplate(); break;
                case 'import': $this->prepare(true); break;
                case 'import_commit': $this->importContacts(); break;
                case 'preview': $this->prepare(false); break;
                case 'dispatch': $this->dispatch(); break;
                case 'cancel_preview': $this->cancelPreview(); break;
                case 'refresh': $this->refresh(); break;
                default: wp_die('요청한 작업을 찾을 수 없습니다.', '', ['response' => 404]);
            }
        } catch (\InvalidArgumentException $error) {
            wp_die(esc_html($error->getMessage()), '문자관리', ['response' => 400, 'back_link' => true]);
        } catch (\Throwable $error) {
            wp_die('처리를 마치지 못했습니다. 발송을 요청했다면 먼저 발송 내역과 NHN 콘솔을 확인해 주세요.',
                '문자관리', ['response' => 500, 'back_link' => true]);
        }
    }

    private function authorize(): void
    {
        if (!current_user_can(self::CAP)) wp_die('문자관리 권한이 필요합니다.', '', ['response' => 403]);
    }

    private function read(array $input, string $field, int $limit): string
    {
        $value = $input[$field] ?? '';
        if (!is_string($value) || strlen($value) > $limit) return '';
        return trim(wp_unslash($value));
    }

    private function url(string $tab, array $query = []): string
    {
        return add_query_arg(['page' => self::PAGE.($tab === 'send' ? '' : '-'.$tab)] + $query, admin_url('admin.php'));
    }

    private function redirect(string $tab, array $query = []): void
    {
        wp_safe_redirect($this->url($tab, $query), 303);
        exit;
    }

    private function form(string $action): void
    {
        printf('<input type="hidden" name="action" value="eoingti_sms"><input type="hidden" name="operation" value="%s">', esc_attr($action));
        wp_nonce_field('eoingti_sms_'.$action);
    }

    private function saveSettings(): void
    {
        if ($this->read($_POST, 'disable_now', 1) === '1') {
            disable_sending();
            $this->redirect('settings', ['notice' => 'disabled']);
        }
        $snapshot = settings_snapshot();
        if (!hash_equals($snapshot['revision'], $this->read($_POST, 'settings_revision', 64))) {
            throw new \InvalidArgumentException('연결 설정이 다른 창이나 관리자에 의해 변경됐습니다. 새로고침 후 다시 저장해 주세요.');
        }
        $saved = $snapshot['settings'];
        $keys = credentials($saved);
        $changed = false;
        foreach (['app_key', 'secret_key'] as $name) {
            $value = $this->read($_POST, $name, 256);
            if (isset($_POST[$name]) && (!is_string($_POST[$name]) || strlen($_POST[$name]) > 256)
                || ($value !== '' && !preg_match('/^[a-zA-Z0-9_-]{1,256}$/D', $value))) {
                throw new \InvalidArgumentException('NHN 키 형식을 확인해 주세요.');
            }
            if ($value !== '') {
                $changed = $changed || $value !== ($keys[$name] ?? null);
                $keys[$name] = $value;
            }
        }
        foreach (['sms_cost', 'lms_cost'] as $name) {
            $price = $this->read($_POST, $name, 12);
            if (($price === '' && !empty($_POST[$name])) || ($price !== '' && !preg_match('/^\d{1,6}(?:\.\d{1,3})?$/D', $price))) {
                throw new \InvalidArgumentException('예상 단가는 0 이상의 금액이며 소수점 세 자리까지 입력할 수 있습니다.');
            }
            $saved[$name] = $price;
        }

        if (empty($keys['app_key']) || empty($keys['secret_key'])) {
            throw new \InvalidArgumentException('App Key와 Secret Key를 함께 입력해 주세요.');
        }
        $enable = !$changed && $this->read($_POST, 'enabled', 1) === '1';
        $response = provider($saved, $keys)->registeredSenders();
        if (!$response['ok']) {
            throw new \InvalidArgumentException('NHN 연결 또는 등록 발신번호 조회에 실패했습니다. 키와 NHN 콘솔 설정을 확인해 주세요.');
        }
        $numbers = $response['numbers'];
        $sender = $changed ? '' : $this->read($_POST, 'sender', 13);
        if (count($numbers) === 1) $sender = reset($numbers);
        if (!in_array($sender, $numbers, true)) $sender = '';
        if ($enable && $sender === '') {
            throw new \InvalidArgumentException('NHN에서 사용 가능한 발신번호를 선택한 다음 발송을 켜 주세요.');
        }
        $saved['secret'] = Vault::seal($keys, 'settings');
        $saved['sender'] = $sender;
        $saved['numbers'] = $numbers;
        $saved['enabled'] = $enable;
        $this->persistSettings($saved, $snapshot);
        $this->redirect('settings', ['notice' => 'settings']);
    }

    private function importConnection(): void
    {
        if ($this->read($_POST, 'confirm_import', 1) !== '1') {
            throw new \InvalidArgumentException('이 사이트의 기존 NHN 문자 연결을 가져오는 데 동의해 주세요.');
        }
        $snapshot = settings_snapshot();
        if (!hash_equals($snapshot['revision'], $this->read($_POST, 'settings_revision', 64))) {
            throw new \InvalidArgumentException('연결 설정이 변경됐습니다. 새로고침 후 다시 확인해 주세요.');
        }
        $saved = $snapshot['settings'];
        if ($saved['secret'] !== '') {
            throw new \InvalidArgumentException('이미 등록된 문자관리 연결은 가져오기로 덮어쓰지 않습니다. 연결 설정에서 직접 변경해 주세요.');
        }
        $source = ExistingConnection::read();
        $keys = ['app_key' => $source['app_key'], 'secret_key' => $source['secret_key']];
        $response = provider($saved, $keys)->registeredSenders();
        if (!$response['ok'] || !in_array($source['sender'], $response['numbers'], true)) {
            throw new \InvalidArgumentException('기존 NHN 연결의 등록 발신번호를 확인하지 못했습니다. 연결 설정을 직접 입력해 주세요.');
        }
        $saved['secret'] = Vault::seal($keys, 'settings');
        $saved['sender'] = $source['sender'];
        $saved['numbers'] = $response['numbers'];
        $saved['enabled'] = false;
        $this->persistSettings($saved, $snapshot);
        $this->redirect('settings', ['notice' => 'connection_imported']);
    }

    private function persistSettings(array $saved, array $snapshot): void
    {
        if (!save_settings_snapshot($snapshot, $saved)) {
            throw new \InvalidArgumentException('연결 확인 중 설정이 변경됐습니다. 새로고침 후 다시 저장해 주세요.');
        }
    }

    private function saveContact(): void
    {
        global $wpdb;
        $contact = RecipientFile::normalizeRecipient([
            'name' => $this->read($_POST, 'name', 200), 'phone' => $this->read($_POST, 'phone', 40),
            'group' => $this->read($_POST, 'group_name', 200),
        ]);
        if (!$contact || (isset($_POST['group_name']) && !is_string($_POST['group_name']))
            || strlen(wp_unslash($_POST['group_name'] ?? '')) > 200) {
            throw new \InvalidArgumentException('이름·휴대폰 번호·그룹의 형식을 확인해 주세요.');
        }
        $id = absint($this->read($_POST, 'id', 20));
        $table = table('contacts');
        $data = ['phone' => $contact['phone'], 'name' => $contact['name'], 'group_name' => $contact['group'],
            'opted_out' => (int) ($this->read($_POST, 'opted_out', 1) === '1')];
        if ($id) {
            $old = $this->contact($id);
            if (!$old) throw new \InvalidArgumentException('주소록 항목을 찾을 수 없습니다.');
            if ($old['phone'] !== $data['phone'] && (int) $old['opted_out'] === 1) {
                throw new \InvalidArgumentException('수신거부 번호를 유지하려면 새 번호를 별도 주소로 추가해 주세요.');
            }
            if ((int) $old['opted_out'] === 1 && $data['opted_out'] === 0
                && $this->read($_POST, 'confirm_opt_in', 1) !== '1') {
                throw new \InvalidArgumentException('수신거부를 해제하려면 수신자의 재동의를 확인해 주세요.');
            }
            $ok = $wpdb->update($table, $data, ['id' => $id, 'phone' => $old['phone'],
                'name' => $old['name'], 'group_name' => $old['group_name'], 'opted_out' => (int) $old['opted_out']]);
        } else {
            $ok = $wpdb->insert($table, $data);
        }
        if ($ok === false) throw new \InvalidArgumentException('주소를 저장할 수 없습니다. 이미 등록된 번호인지 확인해 주세요.');
        if ($id && $ok === 0) {
            $current = $this->contact($id);
            if (!$current || $current['phone'] !== $data['phone'] || $current['name'] !== $data['name']
                || $current['group_name'] !== $data['group_name'] || (int) $current['opted_out'] !== $data['opted_out']) {
                throw new \InvalidArgumentException('주소가 다른 요청에서 변경됐습니다. 새로고침 후 수정해 주세요.');
            }
        }
        $this->redirect('contacts', ['notice' => 'contact']);
    }

    private function deleteContact(): void
    {
        global $wpdb;
        $id = absint($this->read($_POST, 'id', 20));
        if ($this->read($_POST, 'confirm', 1) !== '1') throw new \InvalidArgumentException('삭제 확인을 선택해 주세요.');
        if ($wpdb->delete(table('contacts'), ['id' => $id, 'opted_out' => 0]) !== 1) {
            throw new \InvalidArgumentException('주소를 삭제할 수 없습니다. 수신거부 번호는 차단을 유지합니다.');
        }
        $this->redirect('contacts', ['notice' => 'deleted']);
    }

    private function contact(int $id): ?array
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.table('contacts').' WHERE id=%d', $id), ARRAY_A);
    }

    private function downloadTemplate(): void
    {
        $xlsx = $this->read($_POST, 'format', 5) === 'xlsx';
        $reader = new RecipientFile();
        $content = $xlsx ? $reader->templateXlsx() : $reader->templateCsv();
        if ($content === '') throw new \InvalidArgumentException('이 서버에서는 XLSX 양식을 만들 수 없습니다. CSV를 사용해 주세요.');
        nocache_headers();
        header('Content-Type: '.($xlsx ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=UTF-8'));
        header('Content-Disposition: attachment; filename="sms-contacts.'.($xlsx ? 'xlsx' : 'csv').'"');
        header('X-Content-Type-Options: nosniff');
        echo $content;
        exit;
    }

    private function uploaded(): array
    {
        $file = $_FILES['recipient_file'] ?? [];
        if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK
            || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])
            || !is_string($file['name'] ?? null)) {
            throw new \InvalidArgumentException('CSV 또는 XLSX 파일을 다시 선택해 주세요.');
        }
        $parsed = (new RecipientFile())->parseFile($file['tmp_name'], $file['name']);
        if ($parsed['errors']) throw new \InvalidArgumentException(implode(' ', array_slice($parsed['errors'], 0, 5)));
        return $parsed;
    }

    private function recipients(): array
    {
        global $wpdb;
        $mode = $this->read($_POST, 'mode', 12);
        $duplicates = 0;
        $groupExcluded = 0;
        if ($mode === 'file') {
            $parsed = $this->uploaded();
            $raw = array_column($parsed['recipients'], 'phone');
            $duplicates = $parsed['duplicates'];
        } elseif ($mode === 'group') {
            $group = $this->read($_POST, 'group', 200);
            if ($group === '') throw new \InvalidArgumentException('주소록 그룹을 선택해 주세요.');
            $raw = $wpdb->get_col($wpdb->prepare(
                'SELECT phone FROM '.table('contacts').' WHERE group_name=%s AND opted_out=0 ORDER BY id LIMIT 501', $group
            ));
            if ($wpdb->last_error !== '') throw new \RuntimeException('recipient lookup');
            $groupExcluded = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM '.table('contacts').' WHERE group_name=%s AND opted_out=1', $group
            ));
            if ($wpdb->last_error !== '') throw new \RuntimeException('recipient exclusion lookup');
        } elseif ($mode === 'selected') {
            $values = $_POST['contacts'] ?? null;
            if (!is_array($values) || !$values || count($values) > 500) {
                throw new \InvalidArgumentException('주소록에서 보낼 사람을 선택해 주세요.');
            }
            $ids = [];
            foreach ($values as $value) {
                if (!is_string($value) || !ctype_digit($value) || strlen($value) > 19) {
                    throw new \InvalidArgumentException('주소록 선택을 확인해 주세요.');
                }
                $ids[] = absint($value);
            }
            $ids = array_values(array_unique($ids));
            $slots = implode(',', array_fill(0, count($ids), '%d'));
            $raw = $wpdb->get_col($wpdb->prepare(
                'SELECT phone FROM '.table('contacts')." WHERE id IN ($slots) ORDER BY id", $ids
            ));
            if ($wpdb->last_error !== '') throw new \RuntimeException('recipient lookup');
            if (count($raw) !== count($ids)) throw new \InvalidArgumentException('주소록이 변경됐습니다. 다시 선택해 주세요.');
        } elseif ($mode === 'direct') {
            $raw = preg_split('/[\r\n,;]+/', $this->read($_POST, 'phones', 16000), -1, PREG_SPLIT_NO_EMPTY);
        } else {
            throw new \InvalidArgumentException('수신자 입력 방법을 선택해 주세요.');
        }
        if ($wpdb->last_error !== '' && in_array($mode, ['group','selected'], true)) throw new \RuntimeException('recipient lookup');
        if (!$raw || count($raw) > 500) throw new \InvalidArgumentException('수신자는 한 번에 1~500명까지 선택할 수 있습니다.');
        $phones = [];
        $invalid = 0;
        foreach ($raw as $number) {
            $phone = RecipientFile::normalizePhone($number);
            if ($phone === null) { $invalid++; continue; }
            if (isset($phones[$phone])) { $duplicates++; continue; }
            $phones[$phone] = $phone;
        }
        if ($invalid) throw new \InvalidArgumentException('형식이 올바르지 않은 번호 '.$invalid.'개를 수정해 주세요.');
        $blocked = blocked_phones(array_values($phones));
        $phones = array_values(array_diff($phones, $blocked));
        if (!$phones) throw new \InvalidArgumentException('수신거부 번호를 제외하면 발송 대상이 없습니다.');
        return ['phones' => $phones, 'excluded' => count($blocked) + $groupExcluded, 'duplicates' => $duplicates];
    }

    private function prepare(bool $import): void
    {
        global $wpdb;
        if ($import) {
            $parsed = $this->uploaded();
            $payload = ['contacts' => $parsed['recipients'], 'duplicates' => $parsed['duplicates']];
            if (!$payload['contacts']) throw new \InvalidArgumentException('가져올 주소가 없습니다.');
        } else {
            $payload = $this->recipients();
            $body = $this->read($_POST, 'body', 12000);
            $title = $this->read($_POST, 'title', 240);
            $format = NhnProvider::format($body, $this->read($_POST, 'type', 4));
            if (!$format) throw new \InvalidArgumentException('본문과 문자 길이를 확인해 주세요. SMS 90바이트, LMS 2,000바이트까지 가능합니다.');
            $titleBytes = @iconv('UTF-8', 'EUC-KR', $title);
            if ($format['type'] === 'lms' && ($titleBytes === false || strlen($titleBytes) < 1
                || strlen($titleBytes) > 40 || preg_match('/[\x00-\x1F\x7F]/', $title))) {
                throw new \InvalidArgumentException('장문 제목은 40바이트 이내로 입력해 주세요.');
            }
            $prefs = settings();
            $payload += $format + [
                'body' => $body, 'title' => $title, 'sender' => $prefs['sender'],
                'unit_cost' => $prefs[$format['type'].'_cost'],
                'identity' => provider($prefs, credentials($prefs))->identity(),
            ];
        }
        $kind = $import ? 'import' : 'send';
        $token = bin2hex(random_bytes(32));
        $now = gmdate('Y-m-d H:i:s');
        if (!$wpdb->insert(table('jobs'), ['token' => $token, 'actor' => get_current_user_id(),
            'kind' => $kind, 'state' => 'preview', 'payload' => Vault::seal($payload, $kind.':'.$token),
            'created' => $now, 'updated' => $now])) throw new \RuntimeException('preview storage');
        $this->redirect($import ? 'contacts' : 'send', ['preview' => $token]);
    }

    private function preview(string $kind, string $token): ?array
    {
        global $wpdb;
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return null;
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM '.table('jobs')." WHERE token=%s AND actor=%d AND kind=%s AND state='preview' AND created >= %s",
            $token, get_current_user_id(), $kind, gmdate('Y-m-d H:i:s', time() - 20 * MINUTE_IN_SECONDS)
        ), ARRAY_A);
        if (!$row) return null;
        $payload = Vault::open($row['payload'], $kind.':'.$token);
        return $payload ? ['row' => $row, 'data' => $payload] : null;
    }

    private function requirePreview(string $kind): array
    {
        $preview = $this->preview($kind, $this->read($_POST, 'token', 64));
        if (!$preview) throw new \InvalidArgumentException('미리보기가 만료되었거나 이미 처리되었습니다. 다시 작성해 주세요.');
        return $preview;
    }

    private function cancelPreview(): void
    {
        global $wpdb;
        $kind = $this->read($_POST, 'kind', 6);
        if (!in_array($kind, ['send','import'], true)) throw new \InvalidArgumentException('미리보기 종류를 확인해 주세요.');
        $preview = $this->requirePreview($kind);
        if ($wpdb->delete(table('jobs'), ['id' => $preview['row']['id'], 'actor' => get_current_user_id(),
            'kind' => $kind, 'state' => 'preview']) !== 1) {
            throw new \InvalidArgumentException('이미 처리되었거나 변경된 미리보기입니다.');
        }
        $this->redirect($kind === 'send' ? 'send' : 'contacts', ['notice' => 'cancelled']);
    }

    private function claim(array $row): void
    {
        global $wpdb;
        $won = $wpdb->update(table('jobs'), ['state' => 'processing', 'updated' => gmdate('Y-m-d H:i:s')],
            ['id' => $row['id'], 'actor' => get_current_user_id(), 'state' => 'preview']);
        if ($won !== 1) throw new \InvalidArgumentException('이미 처리 중이거나 완료된 요청입니다.');
    }

    private function importContacts(): void
    {
        global $wpdb;
        $preview = $this->requirePreview('import');
        $contacts = table('contacts');
        $jobs = table('jobs');
        $inserted = 0;
        if ($wpdb->query('START TRANSACTION') === false) throw new \RuntimeException('transaction');
        try {
            $this->claim($preview['row']);
            foreach ($preview['data']['contacts'] as $item) {
                $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM $contacts WHERE phone=%s", $item['phone']));
                if ($wpdb->last_error !== '') throw new \RuntimeException('import lookup');
                if ($existing !== null) continue;
                $written = $wpdb->insert($contacts, [
                    'phone' => $item['phone'], 'name' => $item['name'], 'group_name' => $item['group'],
                ]);
                if ($written !== 1) throw new \RuntimeException('import row');
                $inserted++;
            }
            if ($wpdb->delete($jobs, ['id' => $preview['row']['id'], 'state' => 'processing']) !== 1
                || $wpdb->query('COMMIT') === false) throw new \RuntimeException('import commit');
        } catch (\Throwable $error) {
            $wpdb->query('ROLLBACK');
            throw $error;
        }
        $this->redirect('contacts', ['notice' => 'import', 'added' => $inserted,
            'skipped' => count($preview['data']['contacts']) - $inserted]);
    }

    private function dispatch(): void
    {
        global $wpdb;
        if ($this->read($_POST, 'confirm', 1) !== '1') throw new \InvalidArgumentException('발송 확인을 선택해 주세요.');
        $preview = $this->requirePreview('send');
        $row = $preview['row'];
        $data = $preview['data'];
        $prefs = settings();
        $client = provider($prefs, credentials($prefs), function (array $phones) use ($data): bool {
            wp_cache_delete(OPTION, 'options');
            wp_cache_delete('alloptions', 'options');
            wp_cache_delete('notoptions', 'options');
            $latest = settings();
            return $latest['enabled'] && $latest[$data['type'].'_cost'] === $data['unit_cost']
                && hash_equals($data['identity'], provider($latest, credentials($latest))->identity())
                && blocked_phones($phones) === [];
        });
        if (!$prefs['enabled'] || !$client->ready() || $data['unit_cost'] !== $prefs[$data['type'].'_cost']
            || !hash_equals($data['identity'], $client->identity())) {
            throw new \InvalidArgumentException('발송이 꺼져 있거나 연결 설정이 바뀌었습니다. 설정을 확인하고 다시 미리보기를 열어 주세요.');
        }
        if (blocked_phones($data['phones'])) throw new \InvalidArgumentException('수신거부 대상이 달라졌습니다. 미리보기를 다시 만들어 주세요.');
        $recipients = [];
        foreach ($data['phones'] as $i => $phone) {
            $recipients[$i] = ['phone' => $phone, 'key' => hash('sha256', $row['token'].':'.$i)];
        }
        $this->claim($row);
        $response = $client->sendBatch($recipients, $data['body'], $data['type'], $data['title'], $row['token']);
        $results = [];
        foreach ($recipients as $i => $recipient) $results[$i] = $response[$recipient['key']] ?? ['state' => 'unknown'];
        if ($wpdb->update(table('jobs'), ['state' => 'complete', 'results' => wp_json_encode($results),
            'updated' => gmdate('Y-m-d H:i:s')], ['id' => $row['id'], 'state' => 'processing']) !== 1) {
            throw new \RuntimeException('send results storage');
        }
        $this->redirect('history', ['job' => $row['id']]);
    }

    private function historyRow(int $id): ?array
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM '.table('jobs')." WHERE id=%d AND kind='send' AND state IN ('processing','complete')", $id
        ), ARRAY_A);
    }

    private function refresh(): void
    {
        global $wpdb;
        $id = absint($this->read($_POST, 'id', 20));
        $rawIndex = $this->read($_POST, 'recipient', 6);
        if ($rawIndex === '' || !ctype_digit($rawIndex)) throw new \InvalidArgumentException('수신자 항목을 확인해 주세요.');
        $index = (int) $rawIndex;
        $row = $this->historyRow($id);
        $results = $row ? json_decode($row['results'] ?? '', true) : null;
        $entry = is_array($results) ? ($results[$index] ?? null) : null;
        if (!is_array($entry) || empty($entry['provider_id']) || !isset($entry['state'])) throw new \InvalidArgumentException('NHN 결과를 조회할 수 없는 발송입니다.');
        if (in_array($entry['state'], ['delivered','failed'], true)) $this->redirect('history', ['job' => $id]);
        $data = Vault::open($row['payload'], 'send:'.$row['token']);
        $prefs = settings();
        $client = provider($prefs, credentials($prefs));
        if (!$data || !isset($data['phones'][$index]) || !hash_equals($data['identity'], $client->identity())) {
            throw new \InvalidArgumentException('현재 NHN 연결이 과거 발송의 연결 정보와 다릅니다.');
        }
        $result = $client->lookup(['provider_id' => $entry['provider_id'],
            'expected_recipient_no' => $data['phones'][$index],
            'request_key' => hash('sha256', $row['token'].':'.$index)]);
        if (!$result) $this->redirect('history', ['job' => $id, 'notice' => 'unavailable']);
        $results[$index] = $result + ['provider_id' => $entry['provider_id']];
        $saved = $wpdb->update(table('jobs'), ['results' => wp_json_encode($results), 'updated' => gmdate('Y-m-d H:i:s')],
            ['id' => $id, 'results' => $row['results']]);
        if ($saved === false) throw new \RuntimeException('status storage');
        $this->redirect('history', ['job' => $id, 'notice' => $saved ? 'refreshed' : 'refresh_again']);
    }

    private function render(string $tab): void
    {
        require __DIR__.'/admin-view.php';
    }
}
