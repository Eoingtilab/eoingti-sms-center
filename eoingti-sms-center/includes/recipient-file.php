<?php
namespace Eoingti\SmsCenter;

defined('ABSPATH') || exit;

/** Bounded contact-file reader. No original file, cell formula or raw row is saved. */
class RecipientFile
{
    private const FILE_LIMIT = 2097152;
    private const EXPANDED_LIMIT = 8388608;
    private const XML_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public function templateCsv()
    {
        return "\xEF\xBB\xBF이름,휴대폰,그룹\r\n";
    }

    /** Return a blank workbook; column B is explicitly Text to retain leading 0. */
    public function templateXlsx()
    {
        if (!class_exists('ZipArchive')) return '';
        $path = tempnam(sys_get_temp_dir(), 'eoingti-sms-template-');
        if ($path === false) return '';
        $zip = new \ZipArchive();
        $opened = false;
        try {
            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) return '';
            $opened = true;
            $parts = [
                '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
                '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml' => '<workbook xmlns="'.self::XML_NS.'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="수신자" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
                'xl/styles.xml' => '<styleSheet xmlns="'.self::XML_NS.'"><fonts count="1"><font><sz val="11"/><name val="맑은 고딕"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs></styleSheet>',
                'xl/worksheets/sheet1.xml' => '<worksheet xmlns="'.self::XML_NS.'"><cols><col min="1" max="1" width="20" customWidth="1"/><col min="2" max="2" width="20" customWidth="1" style="1"/><col min="3" max="3" width="20" customWidth="1"/></cols><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>이름</t></is></c><c r="B1" t="inlineStr"><is><t>휴대폰</t></is></c><c r="C1" t="inlineStr"><is><t>그룹</t></is></c></row></sheetData></worksheet>',
            ];
            foreach ($parts as $name => $text) {
                if (!$zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8"?>'.$text)) return '';
            }
            $closed = $zip->close(); $opened = false;
            if (!$closed) return '';
            $bytes = file_get_contents($path);
            return $bytes === false ? '' : $bytes;
        } finally {
            if ($opened) $zip->close();
            if (is_file($path)) unlink($path);
        }
    }

    public static function normalizePhone($value)
    {
        if (!is_string($value)) return null;
        $phone = preg_replace('/[- ()]/', '', trim($value));
        if (strpos($phone, '+82') === 0) $phone = '0'.substr($phone, 3);
        if (preg_match("/^'01[016789][0-9]{7,8}$/D", $phone)) $phone = substr($phone, 1);
        return preg_match('/^01[016789][0-9]{7,8}$/D', $phone) ? $phone : null;
    }

    public static function normalizeRecipient(array $row)
    {
        $out = [];
        foreach (['name', 'group'] as $field) {
            if (!is_string($row[$field] ?? null)) return null;
            $value = trim($row[$field]);
            if (strlen($value) > 200 || !preg_match('//u', $value)
                || preg_match('/[\p{C}<>]/u', $value)
                || preg_match('/^[=+@\-]/u', $value)
                || (function_exists('mb_strlen') && mb_strlen($value, 'UTF-8') > 50)) return null;
            if ($field === 'name' && $value === '') return null;
            $out[$field] = $value;
        }
        $out['phone'] = self::normalizePhone($row['phone'] ?? null);
        return $out['phone'] === null ? null : $out;
    }

    public function parseFile($temporaryPath, $originalName)
    {
        $result = ['recipients' => [], 'errors' => [], 'duplicates' => 0];
        if (!is_string($temporaryPath) || !is_string($originalName)
            || !is_file($temporaryPath) || is_link($temporaryPath)
            || !is_readable($temporaryPath) || filesize($temporaryPath) < 1
            || filesize($temporaryPath) > self::FILE_LIMIT) {
            $result['errors'][] = '파일은 2MB 이하의 CSV 또는 XLSX여야 합니다.';
            return $result;
        }
        try {
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if ($ext === 'csv') $rows = $this->csvRows($temporaryPath);
            elseif ($ext === 'xlsx') $rows = $this->xlsxRows($temporaryPath);
            else throw new \RuntimeException('CSV 또는 XLSX 파일만 사용할 수 있습니다.');
            if (!$rows || array_shift($rows) !== ['이름', '휴대폰', '그룹'])
                throw new \RuntimeException('첫 행은 이름, 휴대폰, 그룹 순서의 헤더여야 합니다.');
            $seen = []; $count = 0;
            foreach ($rows as $i => $row) {
                if (count($row) === 3 && implode('', $row) === '') continue;
                if (++$count > 500) throw new \RuntimeException('한 번에 최대 500행을 올릴 수 있습니다.');
                $recipient = count($row) === 3 ? self::normalizeRecipient([
                    'name' => $row[0], 'phone' => $row[1], 'group' => $row[2],
                ]) : null;
                if ($recipient === null) {
                    $result['errors'][] = ($i + 2).'행의 이름·휴대폰·그룹을 확인해 주세요. 휴대폰은 앞의 0을 포함한 텍스트로 입력해 주세요.';
                    continue;
                }
                if (isset($seen[$recipient['phone']])) { $result['duplicates']++; continue; }
                $seen[$recipient['phone']] = true;
                $result['recipients'][] = $recipient;
            }
            if (!$count) $result['errors'][] = '수신자 행이 없습니다.';
        } catch (\RuntimeException $error) {
            // Messages are fixed validation text; raw cells, paths and phones never enter an error log.
            $result['errors'][] = $error->getMessage();
        } catch (\Throwable $error) {
            $result['errors'][] = '파일을 읽지 못했습니다. 양식을 확인해 주세요.';
        }
        if ($result['errors']) $result['recipients'] = [];
        return $result;
    }

    private function csvRows($path)
    {
        $data = file_get_contents($path);
        if (substr($data, 0, 3) === "\xEF\xBB\xBF") $data = substr($data, 3);
        if (!preg_match('//u', $data)) {
            $converted = function_exists('iconv') ? @iconv('CP949', 'UTF-8', $data) : false;
            if ($converted === false || @iconv('UTF-8', 'CP949', $converted) !== $data)
                throw new \RuntimeException('CSV는 UTF-8 또는 EUC-KR 형식으로 저장해 주세요.');
            $data = $converted;
        }
        if (strpos($data, "\0") !== false) throw new \RuntimeException('CSV 문자 형식을 확인해 주세요.');
        $stream = fopen('php://temp', 'w+');
        if (!$stream) throw new \RuntimeException('CSV를 읽지 못했습니다.');
        try {
            fwrite($stream, $data); rewind($stream); $rows = [];
            while (($row = fgetcsv($stream, 8193, ',', '"', '')) !== false) {
                if (count($rows) >= 1000 || count($row) > 3)
                    throw new \RuntimeException('CSV 행이나 열이 양식 범위를 초과했습니다.');
                foreach ($row as &$cell) {
                    $cell = $cell === null ? '' : $cell;
                    if (strlen($cell) > 1024) throw new \RuntimeException('너무 긴 셀이 있습니다.');
                }
                unset($cell);
                if (count($row) === 1 && $row[0] === '') continue;
                $rows[] = $row;
            }
            return $rows;
        } finally { fclose($stream); }
    }

    private function xml($text)
    {
        if (strpos($text, "\0") !== false || !preg_match('//u', $text)
            || stripos($text, '<!DOCTYPE') !== false || stripos($text, '<!ENTITY') !== false)
            throw new \RuntimeException('외부 참조가 포함된 XLSX는 사용할 수 없습니다.');
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = simplexml_load_string($text, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT);
            if ($doc === false) throw new \RuntimeException('XLSX 문서 구조가 올바르지 않습니다.');
            return $doc;
        } finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    }

    private function xlsxRows($path)
    {
        if (!class_exists('ZipArchive') || !function_exists('simplexml_load_string'))
            throw new \RuntimeException('서버 XLSX 읽기 기능을 준비해야 합니다. CSV를 이용해 주세요.');
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) throw new \RuntimeException('XLSX 압축 구조가 올바르지 않습니다.');
        try {
            if ($zip->numFiles > 64) throw new \RuntimeException('XLSX 내부 파일이 너무 많습니다.');
            $total = 0; $names = []; $documents = []; $sheets = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i); $name = $stat['name'];
                if (substr($name, -1) === '/') continue;
                if (isset($names[strtolower($name)]) || strpos($name, '..') !== false
                    || strpos($name, '\\') !== false || substr($name, 0, 1) === '/'
                    || !preg_match('/\.(xml|rels)$/iD', $name)
                    || preg_match('#externalLinks|vba|macro|activeX|embeddings|connections|queryTables#i', $name)
                    || !empty($stat['encryption_method']))
                    throw new \RuntimeException('매크로·외부 참조·중복 파일이 포함된 XLSX는 사용할 수 없습니다.');
                $names[strtolower($name)] = true; $size = (int)$stat['size'];
                $total += $size;
                if ($size > self::FILE_LIMIT || $total > self::EXPANDED_LIMIT
                    || ($size > 102400 && $size > max(1, (int)$stat['comp_size']) * 200))
                    throw new \RuntimeException('XLSX 압축 해제 크기가 허용 범위를 초과했습니다.');
                $text = $zip->getFromIndex($i);
                if ($text === false || strlen($text) !== $size) throw new \RuntimeException('XLSX 파일을 읽지 못했습니다.');
                if ($name === '[Content_Types].xml' && preg_match('/macroEnabled|vbaProject/i', $text))
                    throw new \RuntimeException('매크로 형식의 XLSX는 사용할 수 없습니다.');
                $doc = $this->xml($text);
                foreach ($doc->xpath('//*[local-name()="Relationship"]') as $relation) {
                    if (strtolower((string)$relation['TargetMode']) === 'external'
                        || preg_match('#^(?:[a-z][a-z0-9+.-]*:|//|\\\\)#i', (string)$relation['Target']))
                        throw new \RuntimeException('외부 링크가 포함된 XLSX는 사용할 수 없습니다.');
                }
                if ($doc->xpath('//*[local-name()="f" or starts-with(local-name(),"formula") or local-name()="definedName" or local-name()="externalReference"]'))
                    throw new \RuntimeException('수식이 포함된 XLSX는 사용할 수 없습니다. 값만 붙여 넣어 주세요.');
                $documents[$name] = $doc;
                if (preg_match('#^xl/worksheets/sheet[0-9]+\.xml$#D', $name)) $sheets[] = $name;
            }
            if (count($sheets) !== 1 || !isset($documents['[Content_Types].xml'], $documents['xl/workbook.xml']))
                throw new \RuntimeException('수신자 시트 한 개만 포함된 XLSX를 이용해 주세요.');
            $workbook = $documents['xl/workbook.xml'];
            $workbook->registerXPathNamespace('x', self::XML_NS);
            $tabs = $workbook->xpath('//x:sheets/x:sheet');
            if (count($tabs) !== 1 || in_array((string)$tabs[0]['state'], ['hidden', 'veryHidden'], true))
                throw new \RuntimeException('숨김 시트가 없는 단일 시트 양식을 이용해 주세요.');
            $strings = [];
            if (isset($documents['xl/sharedStrings.xml'])) {
                $shared = $documents['xl/sharedStrings.xml']; $shared->registerXPathNamespace('x', self::XML_NS);
                foreach ($shared->xpath('//x:si') as $si) {
                    $si->registerXPathNamespace('x', self::XML_NS); $value = '';
                    foreach ($si->xpath('.//x:t') as $t) $value .= (string)$t;
                    if (count($strings) >= 2000 || strlen($value) > 1024)
                        throw new \RuntimeException('XLSX 문자열 범위를 초과했습니다.');
                    $strings[] = $value;
                }
            }
            $sheet = $documents[$sheets[0]]; $sheet->registerXPathNamespace('x', self::XML_NS); $rows = []; $last = 0;
            foreach ($sheet->xpath('//x:sheetData/x:row') as $row) {
                $index = (string)$row['r'];
                if (!preg_match('/^[1-9][0-9]{0,3}$/D', $index) || (int)$index <= $last || (int)$index > 1000)
                    throw new \RuntimeException('XLSX 행 범위가 올바르지 않습니다.');
                $last = (int)$index; $row->registerXPathNamespace('x', self::XML_NS);
                $values = ['', '', '']; $seen = [];
                foreach ($row->xpath('./x:c') as $cell) {
                    $reference = (string)$cell['r'];
                    if (!preg_match('/^([ABC])'.preg_quote($index, '/').'$/D', $reference, $match) || isset($seen[$reference]))
                        throw new \RuntimeException('XLSX는 A~C 세 열만 사용할 수 있습니다.');
                    $seen[$reference] = true; $cell->registerXPathNamespace('x', self::XML_NS);
                    $type = (string)$cell['t'];
                    if (!in_array($type, ['', 'n', 's', 'str', 'inlineStr'], true))
                        throw new \RuntimeException('XLSX의 셀 형식을 확인해 주세요.');
                    $value = (string)$cell->v;
                    if ($type === 's') {
                        if (!preg_match('/^[0-9]{1,4}$/D', $value) || !array_key_exists((int)$value, $strings))
                            throw new \RuntimeException('XLSX 문자열 참조가 올바르지 않습니다.');
                        $value = $strings[(int)$value];
                    } elseif ($type === 'inlineStr') {
                        $value = ''; foreach ($cell->xpath('./x:is//x:t') as $t) $value .= (string)$t;
                    }
                    if (strlen($value) > 1024) throw new \RuntimeException('너무 긴 셀이 있습니다.');
                    $values[ord($match[1]) - 65] = $value;
                }
                if (implode('', $values) !== '') $rows[] = $values;
                if (count($rows) > 501) throw new \RuntimeException('한 번에 최대 500행을 올릴 수 있습니다.');
            }
            return $rows;
        } finally { $zip->close(); }
    }
}
