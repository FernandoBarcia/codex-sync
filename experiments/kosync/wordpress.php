<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/contract.php';
// Explicit opt-in on a disposable test site only. Not loaded by production plugin.
if (!defined('CODEX_KOSYNC_LAB') || CODEX_KOSYNC_LAB !== true) return;
function codex_kosync_lab_auth($r) {
    $user=$r->get_header('x-auth-user');
    $key=$r->get_header('x-auth-key');
    $cfg=get_option('codex_kosync_lab_account',[]);
    if (!is_ssl() || !is_array($cfg) || empty($cfg['username']) || empty($cfg['hash']) || !is_string($key) || !preg_match('/^[a-f0-9]{32}$/D',$key) || !hash_equals($cfg['username'],(string)$user) || !password_verify($key,$cfg['hash'])) return new WP_Error('unauthorized','Unauthorized',['status'=>401]);
    return true;
}
add_action('rest_api_init',function(){
    $ns='codex-sync/kosync';
    register_rest_route($ns,'/users/auth',['methods'=>'GET','permission_callback'=>'codex_kosync_lab_auth','callback'=>fn()=>['authorized'=>'OK']]);
    register_rest_route($ns,'/syncs/progress',['methods'=>'PUT','permission_callback'=>'codex_kosync_lab_auth','callback'=>function($r){
        if(strlen($r->get_body())>8192) return new WP_Error('too_large','Too large',['status'=>413]);
        try {
            $p=$r->get_json_params();
            if(!is_array($p)) throw new InvalidArgumentException('JSON');
            $v=codex_kosync_progress($p);
            $v['timestamp']=time();
            $name='codex_kosync_lab_p_'.$v['document'];
            $ok=update_option($name,$v,false);
            if(!$ok && get_option($name)!==$v) return new WP_Error('storage','Storage failed',['status'=>500]);
            return ['document'=>$v['document'],'timestamp'=>$v['timestamp']];
        } catch(InvalidArgumentException $e){return new WP_Error('invalid','Invalid progress',['status'=>400]);}
    }]);
    register_rest_route($ns,'/syncs/progress/(?P<document>[a-f0-9]{32})',['methods'=>'GET','permission_callback'=>'codex_kosync_lab_auth','callback'=>fn($r)=>rest_ensure_response(get_option('codex_kosync_lab_p_'.$r['document'],(object)[]))]);
});
