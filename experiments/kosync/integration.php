<?php
if (!defined('WP_CLI') || !WP_CLI) exit;
$_SERVER['HTTPS']='on';
define('CODEX_KOSYNC_SESSION_PROBE',true);
$GLOBALS['key']=md5('disposable-integration');
$key=$GLOBALS['key'];
update_option('codex_kosync_lab_account',['username'=>'lab','hash'=>password_hash($key,PASSWORD_DEFAULT)],false);
// Linking is tested here; creating books belongs to Biblioteca 1.61.0 and its own test.
update_option('codex_sync_create_enabled',0,false);
function lab_request($method,$path,$data=null){
    global $key;
    $r=new WP_REST_Request($method,'/codex-sync/kosync'.$path);
    $r->set_header('x-auth-user','lab');
    $r->set_header('x-auth-key',$key);
    if($data!==null){$r->set_header('content-type','application/json');$r->set_body(wp_json_encode($data));}
    $response=rest_get_server()->dispatch($r);
    if($response->get_status()!==200) throw new RuntimeException(wp_json_encode($response->get_data()));
    return $response->get_data();
}
function lab_check($ok){if(!$ok) throw new RuntimeException('Assertion failed');}
$d=str_repeat('b',32);
lab_request('PUT','/syncs/progress',['document'=>$d,'device'=>'X4','device_id'=>'x4','progress'=>'/body/1','percentage'=>0.42,'metadata'=>['title'=>'Synthetic book','authors'=>'Test Author','isbn'=>'9780306406157']]);
lab_check(lab_request('GET','/syncs/progress/'.$d)['percentage']===0.42);
$probe=new WP_REST_Request('GET','/codex-sync/kosync/api/v1/bookmarks/'.$d);
$probe->set_query_params(['cursor'=>'0','limit'=>'1']);
$probe->set_header('x-auth-user','lab');
$probe->set_header('x-auth-key',$key);
lab_check(rest_get_server()->dispatch($probe)->get_data()['sync_version']===2);
$probe->set_method('PUT');
lab_check(rest_get_server()->dispatch($probe)->get_status()===501);
$t=time()-1000;
$item=['session_id'=>'test_1','document'=>$d,'started_at'=>$t,'ended_at'=>$t+100,'seconds'=>80,'utc_offset_minutes'=>60];
$batch=['device_id'=>'x4','device_time'=>time(),'items'=>[$item]];
lab_check(lab_request('PUT','/api/v1/stats/sessions',$batch)['accepted_session_ids']===['test_1']);
lab_request('PUT','/api/v1/stats/sessions',$batch);
$batch['items'][0]['ended_at']=$t+200;
$batch['items'][0]['seconds']=160;
lab_request('PUT','/api/v1/stats/sessions',$batch);
lab_request('PUT','/api/v1/stats/sessions',['device_id'=>'x4','items'=>[$item]]);
lab_check(get_option('codex_kosync_lab_s_'.hash('sha256','x4:test_1'))['seconds']===160);
register_post_type('fb_book',['public'=>false]);
wp_set_current_user(get_user_by('login','labadmin')->ID);
$id=wp_insert_post(['post_type'=>'fb_book','post_title'=>'Synthetic book','post_status'=>'publish']);
lab_check($id>0);
update_post_meta($id,'_fb_book_author','Test Author');
$other=wp_insert_post(['post_type'=>'fb_book','post_title'=>'Synthetic book','post_status'=>'publish']);
update_post_meta($other,'_fb_book_author','Different Author');
lab_check(codex_kosync_lab_title_candidates($d)===[$id]);
update_post_meta($id,'_fb_book_isbn','0306406152');
lab_check(codex_kosync_lab_isbn_candidates($d)===[$id]);
lab_check(codex_kosync_lab_isbn_variants('9780306406158')===[]);
lab_check(codex_kosync_lab_link_book($id,$d));
lab_check(codex_kosync_lab_book_progress($id)['percentage']===42.0);
$stats=codex_kosync_lab_book_stats($id);
lab_check($stats['sessions']===1 && $stats['seconds']===160 && $stats['last_read_at']===$t+200);
lab_check(!codex_kosync_lab_link_book($other,$d));
lab_check(codex_kosync_lab_unlink_book($id));
lab_check(codex_kosync_lab_book_progress($id)===null);
lab_check(codex_kosync_lab_book_stats($id)===null);
lab_check(codex_kosync_lab_link_book($id,$d));
lab_check(codex_kosync_lab_book_stats($id)===$stats);
// iOS contract: the reader's fraction is kept as sent and each linked book appears once.
lab_check(codex_kosync_lab_book_progress($id)['fraction']===0.42);
lab_request('PUT','/syncs/progress',['document'=>$d,'device'=>'X4','device_id'=>'x4','progress'=>'/body/2','percentage'=>0.4319123]);
$precise=codex_kosync_lab_book_progress($id);
lab_check($precise['fraction']===0.4319123 && $precise['percentage']===43.19);
lab_request('PUT','/syncs/progress',['document'=>$d,'device'=>'X4','device_id'=>'x4','progress'=>'/body/2','percentage'=>0.4319123]);
$linked=codex_sync_linked_progress();
lab_check(array_keys($linked)===[$id] && $linked[$id]['fraction']===0.4319123);
lab_check(count(get_option('codex_kosync_lab_book_map'))===1);
wp_set_current_user(0);
lab_check(codex_sync_linked_progress()===[]);
wp_set_current_user(get_user_by('login','labadmin')->ID);
// Offline replay: sessions queued while offline arrive later, partly repeated; each session is stored once.
$o=time()-7200;
$queued=[];
foreach([0,1,2] as $n) $queued[]=['session_id'=>'offline_'.$n,'document'=>$d,'started_at'=>$o+$n*1200,'ended_at'=>$o+$n*1200+600,'seconds'=>500,'utc_offset_minutes'=>60];
lab_check(lab_request('PUT','/api/v1/stats/sessions',['device_id'=>'x4','items'=>array_slice($queued,0,2)])['accepted_session_ids']===['offline_0','offline_1']);
$queued[]=['session_id'=>'offline_3','document'=>$d,'started_at'=>$o+3600,'ended_at'=>$o+4200,'seconds'=>300,'utc_offset_minutes'=>60];
lab_check(lab_request('PUT','/api/v1/stats/sessions',['device_id'=>'x4','items'=>$queued])['accepted_session_ids']===['offline_0','offline_1','offline_2','offline_3']);
$after=codex_kosync_lab_book_stats($id);
lab_check($after['sessions']===$stats['sessions']+4 && $after['seconds']===$stats['seconds']+1800);
// A session from a clock in the future is refused whole, so the reader keeps its outbox.
$future=new WP_REST_Request('PUT','/codex-sync/kosync/api/v1/stats/sessions');
$future->set_header('x-auth-user','lab');$future->set_header('x-auth-key',$key);$future->set_header('content-type','application/json');
$future->set_body(wp_json_encode(['device_id'=>'x4','items'=>[['session_id'=>'clock_ahead','document'=>$d,'started_at'=>time()+60,'ended_at'=>time()+700,'seconds'=>500,'utc_offset_minutes'=>60]]]));
lab_check(rest_get_server()->dispatch($future)->get_status()===422);
lab_check(codex_kosync_lab_book_stats($id)===$after);
delete_option('codex_kosync_lab_account');
echo "Integration OK\n";
