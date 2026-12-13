<?php
namespace Eoingti\SmsCenter;

defined('ABSPATH') || exit;

/** NHN Cloud SMS v3. Only injected transports are used by offline tests.
 * Official contract: https://docs.nhncloud.com/ko/Notification/SMS/ko/api-guide/
 * Result codes: https://docs.nhncloud.com/ko/Notification/SMS/ko/error-code/
 */
class NhnProvider
{
    private $config;
    public function __construct(array $config){$this->config=$config;}
    public function setRecipientGuard(callable $guard){$this->config['recipient_guard']=$guard;}
    public function ready()
    {
        return $this->credentialsReady()&&preg_match('/^[0-9]{8,13}$/D',(string)($this->config['send_no']??''));
    }
    private function credentialsReady()
    {
        foreach(['app_key','secret_key'] as $key)if(!is_string($this->config[$key]??null)
            ||!preg_match('/^[a-zA-Z0-9_-]{1,256}$/D',$this->config[$key]))return false;
        return true;
    }
    public function registeredSenders()
    {
        $unavailable=['ok'=>false,'numbers'=>[],'code'=>'sender_lookup_unavailable'];
        if(!$this->credentialsReady())return $unavailable;
        try{$response=$this->request('GET','/sendNos?'.http_build_query([
            'useYn'=>'Y','blockYn'=>'N','pageNum'=>1,'pageSize'=>1000]),null);}
        catch(\Throwable $error){return $unavailable;}
        if(!$response||!self::successful($response))return $unavailable;
        $body=$response['data']['body']??null;
        if(!is_array($body)||($body['pageNum']??null)!==1||!is_int($body['pageSize']??null)
            ||$body['pageSize']<1||$body['pageSize']>1000||!is_int($body['totalCount']??null)
            ||$body['totalCount']<0||$body['totalCount']>1000||!is_array($body['data']??null)
            ||count($body['data'])!==$body['totalCount'])return $unavailable;
        $numbers=[];
        foreach($body['data'] as $row){
            if(!is_array($row)||!is_string($row['sendNo']??null)
                ||!preg_match('/^[0-9]{8,13}$/D',$row['sendNo'])
                ||!in_array($row['useYn']??null,['Y','N'],true)||!in_array($row['blockYn']??null,['Y','N'],true))return $unavailable;
            if($row['useYn']==='Y'&&$row['blockYn']==='N')$numbers[$row['sendNo']]=true;
        }
        return ['ok'=>true,'numbers'=>array_map('strval',array_keys($numbers)),'code'=>'sender_lookup_complete'];
    }
    public function identity()
    {
        return 'nhn-sms-v3:'.hash('sha256',json_encode([
            (string)($this->config['app_key']??''),(string)($this->config['secret_key']??''),
            (string)($this->config['send_no']??'')],JSON_UNESCAPED_SLASHES));
    }
    public static function format($body,$requested='auto')
    {
        if(!is_string($body)||trim($body)===''||!in_array($requested,['auto','sms','lms'],true)
            ||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$body))return null;
        $encoded=function_exists('iconv')?@iconv('UTF-8','EUC-KR',$body):false;
        if($encoded===false||strlen($encoded)>2000||($requested==='sms'&&strlen($encoded)>90))return null;
        return ['type'=>$requested==='lms'||strlen($encoded)>90?'lms':'sms','bytes'=>strlen($encoded)];
    }
    public static function parseId($id)
    {
        if(!is_string($id)||!preg_match('/^nhn:(sms|lms):([a-zA-Z0-9_-]{1,25}):([1-9][0-9]{0,9})$/D',$id,$m))return null;
        return ['type'=>$m[1],'request_id'=>$m[2],'recipient_seq'=>(int)$m[3]];
    }
    public function owns($providerId){return self::parseId($providerId)!==null;}
    private static function apiRejection($code)
    {
        // Documented validation/authorization refusals, not ambiguous system or
        // queue errors (-9999/-2021). Unknown responses must never enable retry.
        return is_int($code)&&in_array($code,[4,-1000,-1001,-1002,-1003,-1004,-1005,-1006,-1007,-1008,
            -9995,-9996,-9997,-9998,-2000,-2001,-2002,-2003,-2004,-2005,-2006,-2008,
            -2011,-2012,-2014,-2015,-2016,-2018,-2019,-2022,-2023,-2024,-6001,-6003,-6004],true);
    }
    private static function successful(array $response)
    {
        $header=$response['data']['header']??null;
        return $response['http_status']>=200&&$response['http_status']<300&&is_array($header)
            &&($header['isSuccessful']??null)===true&&($header['resultCode']??null)===0
            &&is_string($header['resultMessage']??null);
    }
    public function sendBatch(array $recipients,$body,$type,$title,$batchKey)
    {
        $results=[];foreach($recipients as $r)if(is_string($r['key']??null))$results[$r['key']]=['state'=>'unknown','code'=>'nhn_transport_unknown'];
        if(!$this->ready()||!self::format($body,$type)||!in_array($type,['sms','lms'],true)
            ||count($recipients)<1||count($recipients)>500||!is_string($batchKey)
            ||!preg_match('/^[a-f0-9]{64}$/D',$batchKey))return $results;
        $list=[];$byPhone=[];$keys=[];
        foreach($recipients as $r){
            if(!is_string($r['phone']??null)||!preg_match('/^01[016789][0-9]{7,8}$/D',$r['phone'])
                ||!is_string($r['key']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['key'])
                ||isset($byPhone[$r['phone']])||isset($keys[$r['key']]))return $results;
            $list[]=['recipientNo'=>$r['phone'],'countryCode'=>'82','recipientGroupingKey'=>$r['key']];
            $byPhone[$r['phone']]=$r['key'];$keys[$r['key']]=true;
        }
        $payload=['body'=>$body,'sendNo'=>$this->config['send_no'],'recipientList'=>$list,'senderGroupingKey'=>$batchKey];
        if($type==='lms'){
            $encoded=is_string($title)?@iconv('UTF-8','EUC-KR',$title):false;
            if($encoded===false||trim($title)===''||strlen($encoded)>40)return $results;
            $payload['title']=$title; // No attachment: NHN MMS endpoint sends LMS.
        }
        // Never trust a formerly saved sender or an earlier discovery response
        // after the number has been blocked/removed at NHN.
        $senders=$this->registeredSenders();
        if(!$senders['ok']||!in_array($this->config['send_no'],$senders['numbers'],true))return $results;
        if(isset($this->config['recipient_guard'])){
            try{$allowed=is_callable($this->config['recipient_guard'])&&call_user_func($this->config['recipient_guard'],array_keys($byPhone))===true;}
            catch(\Throwable $error){$allowed=false;}
            if(!$allowed){foreach($results as &$result)$result=['state'=>'failed','code'=>'recipient_policy_blocked'];unset($result);return $results;}
        }
        try{$response=$this->request('POST','/sender/'.($type==='sms'?'sms':'mms'),$payload);}
        catch(\Throwable $error){return $results;}
        if(!$response)return $results;
        if(!self::successful($response)){
            $header=$response['data']['header']??null;
            if($response['http_status']<500&&is_array($header)&&($header['isSuccessful']??null)===false
                &&self::apiRejection($header['resultCode']??null)){
                foreach($results as &$result)$result=['state'=>'failed','code'=>'nhn_api_'.$header['resultCode']];unset($result);
            }
            return $results;
        }
        $data=$response['data']['body']['data']??null;
        if(!is_array($data)||!is_string($data['requestId']??null)
            ||!preg_match('/^[a-zA-Z0-9_-]{1,25}$/D',$data['requestId'])
            ||!is_string($data['statusCode']??null)||!in_array($data['statusCode'],['1','2','3'],true)
            ||!is_array($data['sendResultList']??null)||count($data['sendResultList'])>500
            ||(isset($data['senderGroupingKey'])&&$data['senderGroupingKey']!==$batchKey))return $results;
        $seen=[];$seqKeys=[];
        foreach($data['sendResultList'] as $row){
            if(!is_array($row)||!is_string($row['recipientNo']??null)||!isset($byPhone[$row['recipientNo']]))return array_map(static function(){return ['state'=>'unknown','code'=>'nhn_unmatched_response'];},$results);
            $key=$byPhone[$row['recipientNo']];
            if(isset($seen[$key])){$results[$key]=['state'=>'unknown','code'=>'nhn_duplicate_response'];continue;}
            $seen[$key]=true;
            if(!is_int($row['resultCode']??null)||!is_int($row['recipientSeq']??null)||$row['recipientSeq']<1||$row['recipientSeq']>9999999999
                ||(isset($row['recipientGroupingKey'])&&$row['recipientGroupingKey']!==$key))continue;
            $seq=$row['recipientSeq'];
            if(isset($seqKeys[$seq])){
                $results[$key]=$results[$seqKeys[$seq]]=['state'=>'unknown','code'=>'nhn_duplicate_sequence'];continue;
            }
            $seqKeys[$seq]=$key;
            $id='nhn:'.$type.':'.$data['requestId'].':'.$seq;
            if($row['resultCode']===0&&$data['statusCode']==='2')$results[$key]=['state'=>'accepted','code'=>'nhn_accepted','provider_id'=>$id];
            elseif(self::apiRejection($row['resultCode']))$results[$key]=['state'=>'failed','code'=>'nhn_recipient_'.$row['resultCode'],'provider_id'=>$id];
            else $results[$key]=['state'=>'unknown','code'=>'nhn_request_pending','provider_id'=>$id];
        }
        return $results;
    }
    public function lookup(array $row)
    {
        $id=self::parseId($row['provider_id']??null);
        if(!$this->ready()||!$id)return null;
        try{$response=$this->request('GET','/sender/'.($id['type']==='sms'?'sms':'mms').'/'.$id['request_id']
            .'?'.http_build_query(['recipientSeq'=>$id['recipient_seq']]),null);}
        catch(\Throwable $error){return null;}
        if(!$response||!self::successful($response))return null;
        $data=$response['data']['body']['data']??null;
        if(!is_array($data)||($data['requestId']??null)!==$id['request_id']
            ||($data['recipientSeq']??null)!==$id['recipient_seq']
            ||($data['sendNo']??null)!==$this->config['send_no']
            ||($data['messageType']??null)!==strtoupper($id['type'])
            ||(isset($row['expected_recipient_no'])&&($data['recipientNo']??null)!==$row['expected_recipient_no'])
            ||!is_string($data['msgStatus']??null)
            ||(isset($data['recipientGroupingKey'])&&($row['request_key']??null)!==$data['recipientGroupingKey']))return null;
        $status=$data['msgStatus'];$code=$data['resultCode']??null;
        if($status==='3'&&$code==='1000'){
            if(isset($data['dlr']['dlrStatus'])&&$data['dlr']['dlrStatus']!=='DELIVERED')return null;
            return ['state'=>'delivered','code'=>'nhn_1000'];
        }
        if(in_array($status,['1','2','7'],true)&&($code===null||$code===''))return ['state'=>'accepted','code'=>'nhn_pending_'.$status];
        $failures=['1001','1002','1003','1019','2000','2001','2002','2003','2004','2005','2006','2007',
            '3000','3001','3002','3003','3004','3005','3006','3007','3008','3009','3010','3011','3012',
            '3013','3014','3015','3016','3017','3018','3019','E900','E911','E913','E915','E919','E999'];
        if(in_array($status,['0','3','4','5','6'],true)&&in_array($code,$failures,true))return ['state'=>'failed','code'=>'nhn_'.$code];
        return null; // Unknown or contradictory status never authorizes a retry.
    }
    private function request($method,$path,$payload)
    {
        $url='https://sms.api.nhncloudservice.com/sms/v3.0/appKeys/'.$this->config['app_key'].$path;
        $args = [
            'method' => $method, 'redirection' => 0, 'timeout' => 15,
            'sslverify' => true, 'limit_response_size' => 8388608,
            'headers' => ['Content-Type' => 'application/json;charset=UTF-8',
                'X-Secret-Key' => $this->config['secret_key']],
        ];
        if ($payload !== null) {
            $args['body'] = wp_json_encode($payload);
            if ($args['body'] === false) return null;
        }
        $raw = wp_safe_remote_request($url, $args);
        if (is_wp_error($raw)) return null;
        $response = ['http_status' => (int) wp_remote_retrieve_response_code($raw),
            'body' => wp_remote_retrieve_body($raw)];
        if(!is_array($response)||!is_int($response['http_status']??null)||!is_string($response['body']??null)||strlen($response['body'])>8388608)return null;
        $data=json_decode($response['body'],true);if(!is_array($data))return null;
        return ['http_status'=>$response['http_status'],'data'=>$data];
    }
}
