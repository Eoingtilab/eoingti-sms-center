<?php
// Offline tests: only synthetic fixtures and a fake WordPress HTTP transport.
define('ABSPATH', __DIR__.'/');
define('Eoingti\\SmsCenter\\OPTION','eoingti_sms_settings');
function wp_json_encode($x) { return json_encode($x, JSON_UNESCAPED_UNICODE); }
function get_current_blog_id() { return 7; }
function wp_salt($scheme) { return 'offline-qa-fixture-salt-not-for-production'; }
function get_option($name, $default=[]) { return $GLOBALS['fixture_option'] ?? $default; }
function wp_safe_remote_request($url, $args) {
    $GLOBALS['calls'][]=[$url,$args];
    if (!$GLOBALS['responses']) throw new RuntimeException('Unexpected outbound request');
    return array_shift($GLOBALS['responses']);
}
function is_wp_error($x) { return $x===false; }
function wp_remote_retrieve_response_code($x) { return $x['status']; }
function wp_remote_retrieve_body($x) { return $x['body']; }
require __DIR__.'/../eoingti-sms-center/includes/nhn-provider.php';
require __DIR__.'/../eoingti-sms-center/includes/recipient-file.php';
require __DIR__.'/../eoingti-sms-center/includes/storage.php';
use Eoingti\SmsCenter\NhnProvider as NHN;
use Eoingti\SmsCenter\RecipientFile as RF;
use Eoingti\SmsCenter\Vault;
use function Eoingti\SmsCenter\settings;
use function Eoingti\SmsCenter\credentials;
$count=0;
function check($ok,$name) {
    global $count;
    if (!$ok) throw new RuntimeException('FAIL '.$name);
    $count++; echo "PASS $name\n";
}
function equal($actual,$expected,$name) { check($actual===$expected,$name); }
function resetHttp($responses=[]) { $GLOBALS['responses']=$responses;$GLOBALS['calls']=[]; }
function response($body,$code=0,$ok=true,$status=200) {
    return ['status'=>$status,'body'=>json_encode(['header'=>['isSuccessful'=>$ok,'resultCode'=>$code,'resultMessage'=>'fixture'],'body'=>$body])];
}
function senders($rows=null) {
    $rows=$rows??[['sendNo'=>'0212345678','useYn'=>'Y','blockYn'=>'N']];
    return response(['pageNum'=>1,'pageSize'=>1000,'totalCount'=>count($rows),'data'=>$rows]);
}
function parsed($text,$name='fixture.csv') {
    $path=tempnam(__DIR__.'/../.test-env','csv');
    try { file_put_contents($path,$text);return (new RF)->parseFile($path,$name); }
    finally { unlink($path); }
}
equal(RF::normalizePhone('010-0000-0001'),'01000000001','phone domestic');
equal(RF::normalizePhone('+82 10 0000 0001'),'01000000001','phone international prefix');
equal(RF::normalizePhone("'01000000001"),'01000000001','phone spreadsheet apostrophe');
foreach (['0100000000e1','0100000000111','12345','+1 5555555555','010.0000.0001',[]] as $i=>$v) equal(RF::normalizePhone($v),null,'invalid phone '.$i);
equal(RF::normalizeRecipient(['name'=>'','group'=>'','phone'=>'01000000001']),null,'empty name');
equal(RF::normalizeRecipient(['name'=>'=FORMULA','group'=>'','phone'=>'01000000001']),null,'formula-like name');
equal(RF::normalizeRecipient(['name'=>'테스트','group'=>'업무','phone'=>'01000000001'])['name'],'테스트','Korean contact');
$head=(new RF)->templateCsv();
$csv=$head."테스트,01000000001,업무\r\n중복,01000000001,업무\r\n두번째,01000000002,\r\n";
$a=parsed($csv);equal(count($a['recipients']),2,'CSV valid contacts');equal($a['duplicates'],1,'CSV dedupe');equal($a['errors'],[],'CSV errors empty');
$cp=iconv('UTF-8','CP949',substr($csv,3));equal(count(parsed($cp)['recipients']),2,'CP949 CSV');
check(parsed($head."테스트,wrong,업무\r\n")['errors']!==[],'CSV invalid fails');
equal(parsed($head."테스트,wrong,업무\r\n")['recipients'],[],'CSV fail closed');
check(parsed('wrong,header,fields') ['errors']!==[],'CSV header validation');
check(parsed($head,'fixture.xls')['errors']!==[],'unsupported extension');
check(parsed($head."테스트,01000000001,업무,extra")['errors']!==[],'extra column rejected');
check(parsed($head)['errors']!==[],'empty template rejected as import');
check(parsed($head.str_repeat("테스트,01000000001,업무\r\n",501))['errors']!==[],'CSV row bound');
$xlsx=(new RF)->templateXlsx();check(strlen($xlsx)>0,'XLSX template generation');
$path=tempnam(__DIR__.'/../.test-env','xlsx');file_put_contents($path,$xlsx);
try {
    $z=new ZipArchive();check($z->open($path)===true,'XLSX ZIP integrity');
    $xml=$z->getFromName('xl/worksheets/sheet1.xml');
    $row='<row r="2"><c r="A2" t="inlineStr"><is><t>테스트</t></is></c><c r="B2" t="inlineStr"><is><t>01000000003</t></is></c><c r="C2" t="inlineStr"><is><t>업무</t></is></c></row>';
    $z->addFromString('xl/worksheets/sheet1.xml',str_replace('</sheetData>',$row.'</sheetData>',$xml));$z->close();
    $x=(new RF)->parseFile($path,'fixture.xlsx');equal($x['errors'],[],'XLSX parse');equal($x['recipients'][0]['phone'],'01000000003','XLSX preserves zero');
    $z->open($path);$z->addFromString('xl/worksheets/sheet1.xml',str_replace('</sheetData>','<row r="3"><c r="A3"><f>1+1</f><v>2</v></c></row></sheetData>',str_replace('</sheetData>',$row.'</sheetData>',$xml)));$z->close();
    check((new RF)->parseFile($path,'fixture.xlsx')['errors']!==[],'XLSX formula rejected');
} finally {unlink($path);}
equal(NHN::format(str_repeat('a',90)),['type'=>'sms','bytes'=>90],'SMS boundary');
equal(NHN::format(str_repeat('a',91)),['type'=>'lms','bytes'=>91],'auto LMS');
equal(NHN::format(str_repeat('가',45)),['type'=>'sms','bytes'=>90],'Korean SMS boundary');
equal(NHN::format(str_repeat('가',46),'sms'),null,'forced SMS overflow');
equal(NHN::format(str_repeat('가',1000)),['type'=>'lms','bytes'=>2000],'LMS max');
equal(NHN::format(str_repeat('가',1001)),null,'LMS overflow');
equal(NHN::format('','auto'),null,'empty body');
equal(NHN::format('😀','auto'),null,'unsupported emoji');
equal(NHN::format("x\x01"),null,'control char');
equal(NHN::format('x','mms'),null,'unsupported message type');
$keys=['app_key'=>'fixture_app','secret_key'=>'fixture_secret'];
$sealed=Vault::seal($keys,'settings');equal(Vault::open($sealed,'settings'),$keys,'vault roundtrip');
equal(Vault::open($sealed,'other'),null,'vault purpose isolation');
$bytes=base64_decode($sealed);$bytes[29]=chr(ord($bytes[29])^1);equal(Vault::open(base64_encode($bytes),'settings'),null,'vault tamper rejection');
equal(Vault::open('invalid!!','settings'),null,'invalid vault');
check(Vault::seal($keys,'settings')!==$sealed,'random IV');
$GLOBALS['fixture_option']=['enabled'=>true,'secret'=>'invalid!!','numbers'=>['0212345678'],'sender'=>'0212345678'];
equal(settings()['enabled'],false,'corrupt credentials disable');
$GLOBALS['fixture_option']=['enabled'=>true,'secret'=>$sealed,'numbers'=>['0212345678',123,'bad'],'sender'=>'0212345678','sms_cost'=>'9.50'];
equal(settings()['enabled'],true,'legacy valid settings compatible');
equal(settings()['numbers'],['0212345678'],'sender normalization');
equal(settings()['sms_cost'],'9.50','legacy price preserved');
equal(credentials(['secret'=>Vault::seal($keys+['send_no'=>'999'],'settings')]),$keys,'credential allowlist');
$nhn=new NHN($keys+['send_no'=>'0212345678']);
check($nhn->ready(),'provider ready');
resetHttp([senders()]);equal($nhn->registeredSenders()['numbers'],['0212345678'],'registered sender success');equal(count($GLOBALS['calls']),1,'one sender request');
resetHttp([senders([['sendNo'=>'0212345678','useYn'=>'Y','blockYn'=>'Y']])]);equal($nhn->registeredSenders()['numbers'],[],'blocked sender excluded');
resetHttp([response(['pageNum'=>1,'pageSize'=>1000,'totalCount'=>2,'data'=>[]])]);equal($nhn->registeredSenders()['ok'],false,'partial sender list fails');
$key=str_repeat('a',64);$batch=str_repeat('b',64);$rcpt=[['phone'=>'01000000001','key'=>$key]];
$accept=response(['data'=>['requestId'=>'fixture_request','statusCode'=>'2','senderGroupingKey'=>$batch,'sendResultList'=>[['recipientNo'=>'01000000001','recipientSeq'=>1,'resultCode'=>0,'recipientGroupingKey'=>$key]]]]);
resetHttp([senders(),$accept]);$sent=$nhn->sendBatch($rcpt,'업무 안내','sms','',$batch);
equal($sent[$key]['state'],'accepted','send accepted not delivered');equal($sent[$key]['provider_id'],'nhn:sms:fixture_request:1','provider ID');
equal(count($GLOBALS['calls']),2,'one lookup one POST');equal($GLOBALS['calls'][1][1]['method'],'POST','SMS method');
check(str_ends_with($GLOBALS['calls'][1][0],'/sender/sms'),'SMS endpoint');
equal($GLOBALS['calls'][1][1]['redirection'],0,'no redirects with secret');
equal($GLOBALS['calls'][1][1]['sslverify'],true,'TLS verification');
$guarded=new NHN($keys+['send_no'=>'0212345678','recipient_guard'=>fn()=>false]);
resetHttp([senders()]);equal($guarded->sendBatch($rcpt,'업무','sms','',$batch)[$key]['code'],'recipient_policy_blocked','late optout guard');equal(count($GLOBALS['calls']),1,'guard prevents POST');
resetHttp([senders(),false]);equal($nhn->sendBatch($rcpt,'업무','sms','',$batch)[$key]['state'],'unknown','transport unknown');equal(count($GLOBALS['calls']),2,'no automatic retry');
resetHttp([senders(),response(null,-1000,false,400)]);equal($nhn->sendBatch($rcpt,'업무','sms','',$batch)[$key]['state'],'failed','documented refusal');
resetHttp([senders(),response(null,-9999,false,500)]);equal($nhn->sendBatch($rcpt,'업무','sms','',$batch)[$key]['state'],'unknown','ambiguous server error');
resetHttp([]);equal($nhn->sendBatch([$rcpt[0],$rcpt[0]],'업무','sms','',$batch)[$key]['state'],'unknown','duplicate rejected');equal(count($GLOBALS['calls']),0,'duplicate no transport');
resetHttp([senders(),$accept]);$nhn->sendBatch($rcpt,str_repeat('가',46),'lms','안내',$batch);check(str_ends_with($GLOBALS['calls'][1][0],'/sender/mms'),'LMS endpoint');
equal(json_decode($GLOBALS['calls'][1][1]['body'],true)['title'],'안내','LMS title');
$lookup=['provider_id'=>'nhn:sms:fixture_request:1','expected_recipient_no'=>'01000000001','request_key'=>$key];
$data=['requestId'=>'fixture_request','recipientSeq'=>1,'sendNo'=>'0212345678','recipientNo'=>'01000000001','messageType'=>'SMS','msgStatus'=>'3','resultCode'=>'1000','recipientGroupingKey'=>$key];
resetHttp([response(['data'=>$data])]);equal($nhn->lookup($lookup)['state'],'delivered','delivery lookup');
resetHttp([response(['data'=>array_replace($data,['recipientNo'=>'01000000002'])])]);equal($nhn->lookup($lookup),null,'wrong recipient rejected');
resetHttp([response(['data'=>array_replace($data,['dlr'=>['dlrStatus'=>'FAILED']])])]);equal($nhn->lookup($lookup),null,'contradictory DLR rejected');
resetHttp([response(['data'=>array_replace($data,['msgStatus'=>'2','resultCode'=>''])])]);equal($nhn->lookup($lookup)['state'],'accepted','pending lookup');
resetHttp([response(['data'=>array_replace($data,['msgStatus'=>'3','resultCode'=>'3001'])])]);equal($nhn->lookup($lookup)['state'],'failed','failed delivery');
echo "OFFLINE_PASS $count assertions\n";
