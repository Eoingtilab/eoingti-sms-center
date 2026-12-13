<?php
/**
 * Isolated QA mock. Never included in the release archive.
 */
if (!defined('ESMS_QA') || !ESMS_QA || !defined('ABSPATH')) exit;
add_filter('pre_http_request', function($pre,$args,$url) {
    $host=parse_url($url,PHP_URL_HOST);
    $prefix='/sms/v3.0/appKeys/fixture_app/';
    $path=parse_url($url,PHP_URL_PATH);
    if ($host!=='sms.api.nhncloudservice.com' || !str_starts_with((string)$path,$prefix)) {
        return new WP_Error('qa_network_blocked','Isolated QA: external HTTP disabled');
    }
    $headers=$args['headers']??[];
    if (($headers['X-Secret-Key']??'')!=='fixture_secret') return new WP_Error('qa_bad_credentials','Fixture credential only');
    $path=substr($path,strlen($prefix));
    $method=$args['method']??'GET';
    $state=get_option('esms_qa_state',['posts'=>0,'gets'=>0,'requests'=>[]]);
    $body=null;
    if ($method==='GET' && $path==='sendNos') {
        $state['gets']++;
        $body=['pageNum'=>1,'pageSize'=>1000,'totalCount'=>1,'data'=>[['sendNo'=>'0212345678','useYn'=>'Y','blockYn'=>'N']]];
    } elseif ($method==='POST' && in_array($path,['sender/sms','sender/mms'],true)) {
        $payload=json_decode($args['body']??'',true);
        if (!is_array($payload)||empty($payload['recipientList'])||$payload['sendNo']!=='0212345678') return new WP_Error('qa_bad_payload','Malformed fixture request');
        $id='qa_req_'.(++$state['posts']);$list=[];$saved=[];
        foreach($payload['recipientList'] as $i=>$r) {
            if (!preg_match('/^0100000000[0-9]$/D',$r['recipientNo'])) return new WP_Error('qa_nonfixture_number','Synthetic recipients only');
            $seq=$i+1;
            $list[]=['recipientNo'=>$r['recipientNo'],'recipientSeq'=>$seq,'resultCode'=>0,'recipientGroupingKey'=>$r['recipientGroupingKey']];
            $saved[$seq]=['requestId'=>$id,'recipientSeq'=>$seq,'sendNo'=>'0212345678','recipientNo'=>$r['recipientNo'],
                'messageType'=>$path==='sender/sms'?'SMS':'LMS','msgStatus'=>'3','resultCode'=>'1000',
                'recipientGroupingKey'=>$r['recipientGroupingKey']];
        }
        $state['requests'][$id]=$saved;
        $body=['data'=>['requestId'=>$id,'statusCode'=>'2','senderGroupingKey'=>$payload['senderGroupingKey'],'sendResultList'=>$list]];
    } elseif ($method==='GET' && preg_match('#^sender/(sms|mms)/(qa_req_[0-9]+)$#D',$path,$m)) {
        parse_str((string)parse_url($url,PHP_URL_QUERY),$q);
        $data=$state['requests'][$m[2]][(int)($q['recipientSeq']??0)]??null;
        if (!$data) return new WP_Error('qa_missing_result','Fixture result unavailable');
        $state['gets']++;
        $body=['data'=>$data];
    } else return new WP_Error('qa_unexpected_request','Unknown fixture route');
    update_option('esms_qa_state',$state,false);
    return ['headers'=>[],'body'=>wp_json_encode(['header'=>['isSuccessful'=>true,'resultCode'=>0,'resultMessage'=>'fixture'],'body'=>$body]),
        'response'=>['code'=>200,'message'=>'OK'],'cookies'=>[],'filename'=>null];
},10,3);
add_action('wp_ajax_esms_qa_state',function(){
    if (!current_user_can('manage_options')) wp_die('Forbidden','',['response'=>403]);
    global $wpdb;
    $s=get_option('esms_qa_state',['posts'=>0,'gets'=>0]);
    $rows=$wpdb->get_results("SELECT kind,state,COUNT(*) AS total FROM {$wpdb->prefix}eoingti_sms_jobs GROUP BY kind,state",ARRAY_A);
    wp_send_json(['posts'=>(int)$s['posts'],'gets'=>(int)$s['gets'],'jobs'=>$rows,
        'contacts'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}eoingti_sms_contacts")]);
});
