<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/contract.php';
// Explicit opt-in on a disposable test site only. Not loaded by production plugin.
if (!defined('CODEX_KOSYNC_LAB') || CODEX_KOSYNC_LAB !== true) return;
function codex_kosync_lab_auth($r) {
    $user=$r->get_header('x-auth-user');
    $key=$r->get_header('x-auth-key');
    $cfg=get_option('codex_kosync_lab_account',[]);
    $reason='';
    if(!is_ssl()) $reason='HTTPS no detectado';
    elseif(!is_array($cfg)||empty($cfg['username'])||empty($cfg['hash'])) $reason='Sin credenciales activas';
    elseif(!$user||!$key) $reason='Faltan cabeceras de autenticación';
    elseif(!is_string($key)||!preg_match('/^[a-f0-9]{32}$/D',$key)) $reason='Formato de clave incorrecto';
    elseif(!hash_equals($cfg['username'],(string)$user)||!password_verify($key,$cfg['hash'])) $reason='Credenciales incorrectas';
    if($reason!==''){
        if($r->get_route()==='/codex-sync/kosync/users/auth'){
            $old=get_option('codex_kosync_lab_diag_authentication',[]);
            if(time()-(int)($old['time']??0)>=15) update_option('codex_kosync_lab_diag_authentication',['status'=>401,'time'=>time(),'reason'=>$reason],false);
        }
        return new WP_Error('unauthorized','Unauthorized',['status'=>401]);
    }
    return true;
}
/** One save for /syncs/progress and CrossPoint Sync's /api/v1/progress (Licorice tries the latter first). */
function codex_kosync_lab_save_progress($r){
        if(strlen($r->get_body())>8192) return new WP_Error('too_large','Too large',['status'=>413]);
        try {
            $p=$r->get_json_params();
            if(!is_array($p)) throw new InvalidArgumentException('JSON');
            $v=codex_kosync_progress($p);
            $v['timestamp']=time();
            $position=codex_kosync_position($p['position']??null);
            $name='codex_kosync_lab_p_'.$v['document'];
            $old=get_option($name,[]);
            if(is_array($old)&&is_array($old['metadata']??null)) $v['metadata']=array_merge($old['metadata'],$v['metadata']??[]);
            // Only a position sent with this percentage: an older one would point another reader back.
            if($position!==null) $v['position']=$position;
            $ok=update_option($name,$v,false);
            if(!$ok && get_option($name)!==$v) return new WP_Error('storage','Storage failed',['status'=>500]);
            codex_sync_auto_link($v['document']);
            // For the library: it decides what a finished reading means (Biblioteca 1.60.7 marks the book read).
            do_action('codex_sync_progress_saved',$v['document'],(float)$v['percentage']);
            return ['document'=>$v['document'],'timestamp'=>$v['timestamp']];
        } catch(InvalidArgumentException $e){return new WP_Error('invalid','Invalid progress',['status'=>400]);}
}

add_action('rest_api_init',function(){
    $ns='codex-sync/kosync';
    register_rest_route($ns,'/users/auth',['methods'=>'GET','permission_callback'=>'codex_kosync_lab_auth','callback'=>fn()=>['authorized'=>'OK']]);
    register_rest_route($ns,'/syncs/progress',['methods'=>'PUT','permission_callback'=>'codex_kosync_lab_auth','callback'=>'codex_kosync_lab_save_progress']);
    register_rest_route($ns,'/api/v1/progress',['methods'=>'PUT','permission_callback'=>'codex_kosync_lab_auth','callback'=>'codex_kosync_lab_save_progress']);
    register_rest_route($ns,'/api/v1/progress/(?P<document>[a-f0-9]{32})',['methods'=>'GET','permission_callback'=>'codex_kosync_lab_auth','callback'=>function($r){
        // CrossPoint Sync shape: every device row, newest first. Codex Sync keeps the latest row only.
        $doc=$r['document'];
        $p=get_option('codex_kosync_lab_p_'.$doc,[]);
        $devices=[];
        if(is_array($p)&&($p['document']??null)===$doc&&isset($p['percentage'],$p['timestamp'])){
            $devices[]=['device_id'=>$p['device_id']??($p['device']??''),'device'=>$p['device']??'','percentage'=>(float)$p['percentage'],'progress'=>$p['progress']??'','position'=>is_array($p['position']??null)?$p['position']:null,'timestamp'=>(int)$p['timestamp']];
        }
        return ['document'=>$doc,'devices'=>$devices];
    }]);
    register_rest_route($ns,'/syncs/progress/(?P<document>[a-f0-9]{32})',['methods'=>'GET','permission_callback'=>'codex_kosync_lab_auth','callback'=>fn($r)=>rest_ensure_response(get_option('codex_kosync_lab_p_'.$r['document'],(object)[]))]);
});

/** Store immutable measured history separately from progress; never invent percentages. */
add_action('rest_api_init',function(){
    register_rest_route('codex-sync/kosync','/api/v1/stats/sessions',[
        'methods'=>'PUT','permission_callback'=>'codex_kosync_lab_auth',
        'callback'=>function($r){
            if(strlen($r->get_body())>32768) return new WP_Error('too_large','Too large',['status'=>413]);
            $p=$r->get_json_params();
            if(!is_array($p)||!isset($p['items'])||!is_array($p['items'])||count($p['items'])<1||count($p['items'])>20) return new WP_Error('invalid','Invalid batch',['status'=>403]);
            try {$device=codex_kosync_text($p['device_id']??null,128);} catch(InvalidArgumentException $e){return new WP_Error('invalid','Invalid device',['status'=>403]);}
            $now=time();$accepted=[];$refused=[];
            foreach($p['items'] as $item){
                $id=is_array($item)?($item['session_id']??null):null;
                if(!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$id)) return new WP_Error('invalid','Invalid session identifier',['status'=>422]);
                try {
                    if(!is_array($item)) throw new InvalidArgumentException('session');
                    $v=codex_kosync_history_item($item,$now);
                    $name='codex_kosync_lab_s_'.hash('sha256',$device.':'.$id);
                    if(!add_option($name,$v,'',false)){
                        $old=get_option($name);
                        if(!is_array($old)) return new WP_Error('storage','Storage failed',['status'=>500]);
                        if($old!==$v){
                            if($old['document']!==$v['document'] || $old['start']!==$v['start'] || $old['offset']!==$v['offset']) return new WP_Error('conflict','Session identity conflict',['status'=>409]);
                            $merged=$old;
                            $merged['end']=max($old['end'],$v['end']);
                            $merged['seconds']=max($old['seconds'],$v['seconds']);
                            if($merged!==$old){
                                global $wpdb;
                                $changed=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s",maybe_serialize($merged),$name,maybe_serialize($old)));
                                wp_cache_delete($name,'options');
                                if($changed!==1) return new WP_Error('retry','Concurrent update; retry batch',['status'=>503]);
                            }
                        }
                    }
                    $accepted[]=$id;
                } catch(InvalidArgumentException $e){
                    // Preserve the reader's outbox for unsupported clock correction.
                    return new WP_Error('invalid','Unsupported session; retained on reader',['status'=>422]);
                }
            }
            $known=get_option('codex_kosync_lab_session_devices',[]);
            if(!is_array($known)) $known=[];
            if($accepted&&!isset($known[$device])){$known[$device]=$now;update_option('codex_kosync_lab_session_devices',$known,false);}
            return ['until'=>$now,'accepted_session_ids'=>$accepted,'refused'=>$refused];
        }
    ]);
});

/**
 * Licorice (Xteink's stock firmware) sends reading time as CrossPoint Sync counter snapshots: per book, the seconds of
 * each local day, cumulative and resent as they grow. Each (device, book, day) becomes one session-shaped record, kept
 * at the largest value seen, so the library reads it like CrossPoint's sessions and nothing is counted twice.
 * A device that also sends real sessions is acknowledged but not stored here: its time already arrives that way.
 */
function codex_kosync_lab_daily_record(string $device,string $document,string $date,int $seconds,int $now): ?array {
    $tz=wp_timezone();
    $day=DateTimeImmutable::createFromFormat('!Y-m-d',$date,$tz);
    if(!$day||$day->format('Y-m-d')!==$date) return null;
    $from=$day->getTimestamp(); $to=$day->modify('+1 day')->getTimestamp()-1;
    if($from>$now||$from<$now-730*86400) return null;
    $end=min($now,$to);
    $seconds=min($seconds,$end-$from+1);
    if($seconds<10) return null;
    $name='codex_kosync_lab_s_'.hash('sha256',$device.':daily:'.$document.':'.$date);
    $old=get_option($name);
    if(is_array($old)&&isset($old['seconds'],$old['end'])){
        $seconds=max((int)$old['seconds'],$seconds);
        $end=max((int)$old['end'],$end);
    }
    $v=['document'=>$document,'session_id'=>'day-'.$date,'start'=>max($from,$end-$seconds),'end'=>$end,'seconds'=>$seconds,'offset'=>(int)round($tz->getOffset($day)/60),'daily'=>true];
    if(is_array($old)&&$old===$v) return $v;
    if(!update_option($name,$v,false)&&get_option($name)!==$v) return null;
    return $v;
}
add_action('rest_api_init',function(){
    $ack=fn()=>['until'=>time(),'counter_ids'=>1];
    register_rest_route('codex-sync/kosync','/api/v1/stats/counters/global',[
        'methods'=>'PUT','permission_callback'=>'codex_kosync_lab_auth',
        // The device's lifetime totals carry no book: nothing to keep, only the acknowledgment it waits for.
        'callback'=>fn($r)=>strlen($r->get_body())>65536?new WP_Error('too_large','Too large',['status'=>413]):$ack(),
    ]);
    register_rest_route('codex-sync/kosync','/api/v1/stats/counters/books',[
        'methods'=>'PUT','permission_callback'=>'codex_kosync_lab_auth',
        'callback'=>function($r)use($ack){
            if(strlen($r->get_body())>65536) return new WP_Error('too_large','Too large',['status'=>413]);
            $p=$r->get_json_params();
            if(!is_array($p)||!is_array($p['items']??null)||count($p['items'])>20) return new WP_Error('invalid','Invalid batch',['status'=>400]);
            try {$device=codex_kosync_text($p['device_id']??null,128);} catch(InvalidArgumentException $e){return new WP_Error('invalid','Invalid device',['status'=>400]);}
            $now=time(); $books=0; $days=0;
            $sessions=get_option('codex_kosync_lab_session_devices',[]);
            $skip=is_array($sessions)&&isset($sessions[$device]);
            foreach($p['items'] as $item){
                if(!is_array($item)) continue;
                try {$document=codex_kosync_document($item['document']??null);} catch(InvalidArgumentException $e){continue;}
                $books++;
                if($skip||!is_array($item['daily']??null)) continue;
                foreach(array_slice($item['daily'],0,20) as $d){
                    if(!is_array($d)||!is_string($d['date']??null)||!is_int($d['seconds']??null)||$d['seconds']<0) continue;
                    if(codex_kosync_lab_daily_record($device,$document,$d['date'],$d['seconds'],$now)!==null) $days++;
                }
            }
            return $ack()+['accepted'=>$books,'accepted_daily'=>$days];
        }
    ]);
});

/** Experimental probe only: never acknowledge or return a fabricated bookmark list. */
add_action('rest_api_init',function(){
    if(defined('CODEX_KOSYNC_SESSION_PROBE') && CODEX_KOSYNC_SESSION_PROBE!==true) return;
    register_rest_route('codex-sync/kosync','/api/v1/bookmarks/(?P<document>[a-f0-9]{32})',[
        'methods'=>['GET','PUT'],'permission_callback'=>'codex_kosync_lab_auth',
        'callback'=>function($r){
            if($r->get_method()==='GET' && (string)$r->get_param('cursor')==='0' && (string)$r->get_param('limit')==='1'){
                return ['sync_version'=>2];
            }
            return new WP_Error('unsupported','Bookmark synchronization is not implemented',['status'=>501]);
        }
    ]);
});

/** Last result per operation only; never retain credentials, payloads or book identifiers. */
add_filter('rest_post_dispatch',function($response,$server,$request){
    $route=$request->get_route();
    $prefix='/codex-sync/kosync/';
    if(strpos($route,$prefix)!==0) return $response;
    $path=substr($route,strlen($prefix));
    $kind=null;
    if($path==='users/auth') $kind='authentication';
    elseif($path==='syncs/progress'||$path==='api/v1/progress') $kind='progress_upload';
    elseif(preg_match('~^(syncs|api/v1)/progress/[a-f0-9]{32}$~D',$path)) $kind='progress_download';
    elseif($path==='api/v1/stats/sessions') $kind='sessions';
    elseif($path==='api/v1/stats/counters/books') $kind='sessions';
    elseif(strpos($path,'api/v1/bookmarks/')===0) $kind='extension_probe';
    if($kind===null) return $response;
    $status=$response->get_status();
    // Avoid unauthenticated writes and never record secrets.
    if($status===401 || $status===403) return $response;
    $entry=['status'=>$status,'time'=>time()];
    if($kind==='sessions' && $status===200){
        $data=$response->get_data();
        $entry['accepted']=isset($data['accepted_daily'])?(int)$data['accepted_daily']:count($data['accepted_session_ids']??[]);
    }
    update_option('codex_kosync_lab_diag_'.$kind,$entry,false);
    return $response;
},10,3);
