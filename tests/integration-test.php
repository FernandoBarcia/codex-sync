<?php
/** Run ONLY against a disposable WordPress database. This creates test content. */
if (getenv('CODEX_SYNC_TEST_DISPOSABLE') !== 'yes') die("Set CODEX_SYNC_TEST_DISPOSABLE=yes for a disposable database.\n");
define('WP_INSTALLING',true);
define('WP_DISABLE_FATAL_ERROR_HANDLER',true);
$_SERVER['HTTPS']='on'; $_SERVER['HTTP_HOST']='codex-sync.test'; $_SERVER['REQUEST_METHOD']='GET';
require getenv('WP_ROOT').'/wp-load.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
add_filter('pre_wp_mail',fn()=>true);
if (!is_blog_installed()) wp_install('Codex Sync tests','codex-test','test@example.invalid',false,'',wp_generate_password(40));
require __DIR__.'/../wordpress/codex-sync/codex-sync.php';
$reference=getenv('CODEX_SYNC_LIBRARY_PLUGIN');
if ($reference && !function_exists('bcodex_meta')) throw new Exception('Load the reference library through WordPress (mu-plugin or activated plugin) before testing.');
if (!post_type_exists('fb_book')) register_post_type('fb_book',['public'=>false,'supports'=>['title','author']]);
$count=0;
function check($ok,$label) { global $count; $count++; if (!$ok) throw new Exception($label); }
$user=get_user_by('login','codex-test')->ID;
wp_set_current_user($user);
global $wpdb;
$legacy=$wpdb->prefix.'codex_sync_sessions';
$wpdb->query("CREATE TABLE IF NOT EXISTS $legacy (id int PRIMARY KEY, title text) ENGINE=InnoDB");
$wpdb->query("REPLACE INTO $legacy (id,title) VALUES (1,'legacy retained')");
codex_sync_install();
check($wpdb->get_var("SELECT title FROM $legacy WHERE id=1")==='legacy retained','scaffold table retained');
$table=codex_sync_table(); $links=codex_sync_table('links');
$wpdb->query("DELETE FROM $table"); $wpdb->query("DELETE FROM $links");
$base=['doc'=>str_repeat('a',32),'start'=>1760000000,'secs'=>120,'from'=>1500,'to'=>1600,'title'=>'<script>alert(1)</script>','path'=>'/Books/test.epub'];
$s=codex_sync_normalize($base);
check(codex_sync_store($user,'reader',$s),'insert');
check(!codex_sync_store($user,'reader',$s),'replay deduplicated');
try { codex_sync_store($user,'reader',codex_sync_normalize(array_replace($base,['secs'=>121]))); check(false,'conflict rejected'); } catch (DomainException $e) { check(true,'conflict'); }
check((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")===1,'one row after conflict');
check(codex_sync_store($user,'second-reader',$s),'device isolation');
$tmp=tempnam(sys_get_temp_dir(),'codex-import-');
file_put_contents($tmp,json_encode(array_replace($base,['start'=>1760000200]))."\n{bad\n");
try { codex_sync_import($tmp,$user,'reader'); check(false,'bad import rejected'); } catch (RuntimeException $e) { check(true,'bad import'); }
check((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")===2,'transaction rolled back earlier valid row');
file_put_contents($tmp,json_encode($base)."\n".json_encode(array_replace($base,['start'=>1760000200,'to'=>1700]))."\n");
check(str_contains(codex_sync_import($tmp,$user,'reader'),'1 sesiones nuevas; 1'),'mixed import');
check(str_contains(codex_sync_import($tmp,$user,'reader'),'0 sesiones nuevas; 2'),'repeat import');
unlink($tmp);
$book=wp_insert_post(['post_type'=>'fb_book','post_status'=>'private','post_author'=>$user,'post_title'=>'Existing book']);
update_post_meta($book,'_fb_book_status','reading'); update_post_meta($book,'_fb_book_rating','4');
$before=get_post_meta($book);
codex_sync_link($user,'reader',$base['doc'],$book);
check((int)$wpdb->get_var("SELECT book_id FROM $links") === $book,'existing book linked');
check(get_post_meta($book)===$before,'library metadata untouched');
$other=wp_insert_post(['post_type'=>'post','post_status'=>'publish','post_title'=>'Not a book']);
try { codex_sync_link($user,'reader',$base['doc'],$other); check(false,'non-book rejected'); } catch (InvalidArgumentException $e) { check(true,'post type guard'); }
$subscriber=wp_create_user('codex-subscriber',wp_generate_password(30),'subscriber@example.invalid');
if (is_wp_error($subscriber)) $subscriber=get_user_by('login','codex-subscriber')->ID;
codex_sync_store($subscriber,'reader',$s);
try { codex_sync_link($subscriber,'reader',$base['doc'],$book); check(false,'other owner rejected'); } catch (InvalidArgumentException $e) { check(true,'ownership'); }
wp_trash_post($book);
try { codex_sync_link($user,'reader',$base['doc'],$book); check(false,'trash rejected'); } catch (InvalidArgumentException $e) { check(true,'trash'); }
wp_untrash_post($book);
ob_start(); codex_sync_admin(); $html=ob_get_clean();
check(!str_contains($html,'<script>alert(1)</script>') && str_contains($html,'&lt;script&gt;'),'admin XSS escaping');
codex_sync_link($user,'reader',$base['doc'],0);
check((int)$wpdb->get_var("SELECT COUNT(*) FROM $links")===0,'unlink');
$token=bin2hex(random_bytes(32));
update_option('codex_sync_owner',$user,false); update_option('codex_sync_token_hash',hash('sha256',$token),false);
$request=new WP_REST_Request('POST','/codex-sync/v2/sessions');
$request->set_header('X-Codex-Token',$token);
check(codex_sync_permission($request)===true,'token auth');
$_SERVER['HTTPS']='off'; check(is_wp_error(codex_sync_permission($request)),'HTTP blocked'); $_SERVER['HTTPS']='on';
update_option('codex_sync_token_hash',hash('sha256','rotated'));
check(is_wp_error(codex_sync_permission($request)),'rotation revokes old token');
delete_option('codex_sync_token_hash'); check(is_wp_error(codex_sync_permission($request)),'revocation');
update_option('codex_sync_token_hash',hash('sha256',$token));
update_option('codex_sync_owner',$subscriber);
check(is_wp_error(codex_sync_permission($request)),'lost capability blocks token');
update_option('codex_sync_owner',$user);
$server=rest_get_server(); do_action('rest_api_init',$server);
$request->set_header('Content-Type','application/json');
$request->set_body(json_encode(['source'=>'reader','session'=>$base]));
check($server->dispatch($request)->get_status()===200,'REST duplicate');
$request->set_body(json_encode(['source'=>'reader','session'=>array_replace($base,['secs'=>121])]));
check($server->dispatch($request)->get_status()===409,'REST conflict');
$request->set_body(json_encode(['source'=>'reader','session'=>array_replace($base,['doc'=>'invalid'])]));
check($server->dispatch($request)->get_status()===400,'REST validation');
$request->set_body(json_encode(['source'=>'reader','session'=>array_replace($base,['title'=>str_repeat('x',8193)])]));
check($server->dispatch($request)->get_status()===413,'REST size bound');
$request->set_header('X-Codex-Token','invalid');
check($server->dispatch($request)->get_status()===401,'REST auth');
check(!isset($server->get_routes()['/codex-sync/v1/sessions']),'unsafe legacy contract retired');
if ($reference) check(isset($server->get_routes()['/fb-books/v1/books']), 'existing library API still registered');
echo "$count WordPress/MariaDB integration checks passed\n";
