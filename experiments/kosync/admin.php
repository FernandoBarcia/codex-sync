<?php
defined('ABSPATH') || exit;
if (!defined('CODEX_KOSYNC_LAB') || CODEX_KOSYNC_LAB !== true) return;
require_once __DIR__.'/library.php';
add_action('admin_menu',function(){
    add_management_page('Codex Sync Lab','Codex Sync Lab','manage_options','codex-kosync-lab','codex_kosync_lab_screen');
});
function codex_kosync_lab_screen(){
    if(!current_user_can('manage_options')) return;
    $notice='';
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_admin_referer('codex_kosync_lab');
        $action=sanitize_key($_POST['lab_action']??'');
        if($action==='rotate'){
            $username='codex-'.bin2hex(random_bytes(6));
            $password=bin2hex(random_bytes(24));
            $cfg=['username'=>$username,'hash'=>password_hash(md5($password),PASSWORD_DEFAULT)];
            if(update_option('codex_kosync_lab_account',$cfg,false)){
                $notice='One-time credentials: '.$username.' / '.$password;
            }else{$notice='Credential storage failed.';}
        }elseif($action==='revoke'){
            delete_option('codex_kosync_lab_account');
            $notice='Account revoked.';
        }elseif($action==='unlink'){
            $notice=codex_kosync_lab_unlink_book(absint($_POST['book_id']??0))?'Book unlinked; history retained.':'Unlink rejected.';
        }elseif($action==='link'){
            $book=absint($_POST['book_id']??0);
            $doc=sanitize_text_field(wp_unslash($_POST['document']??''));
            $notice=codex_kosync_lab_link_book($book,$doc)?'Book linked.':'Link rejected.';
        }
    }
    echo '<div class="wrap"><h1>Codex Sync Lab</h1><p>Disposable test site only. Reader TLS verification is not assured.</p>';
    echo '<p>Server URL: <code>'.esc_html(rest_url('codex-sync/kosync')).'</code></p><p>Session probe: '.(defined('CODEX_KOSYNC_SESSION_PROBE')&&CODEX_KOSYNC_SESSION_PROBE===true?'Enabled':'Disabled').'</p>';
    if($notice!=='') echo '<p>'.esc_html($notice).'</p>';
    echo '<form method="post">';
    wp_nonce_field('codex_kosync_lab');
    echo '<button class="button" name="lab_action" value="rotate">Generate / rotate test credentials</button> <button class="button" name="lab_action" value="revoke">Revoke credentials</button></form>';
    echo '<h2>Connection diagnostics</h2><table class="widefat"><thead><tr><th>Operation</th><th>Last result</th><th>Time</th></tr></thead><tbody>';
    foreach(['authentication','progress_upload','progress_download','sessions','extension_probe'] as $kind){
        $entry=get_option('codex_kosync_lab_diag_'.$kind,[]);
        $result=isset($entry['status'])?'HTTP '.(int)$entry['status']:'Not received';
        if(isset($entry['accepted'])) $result.=' — '.(int)$entry['accepted'].' accepted';
        echo '<tr><td>'.esc_html(str_replace('_',' ',$kind)).'</td><td>'.esc_html($result).'</td><td>'.esc_html(isset($entry['time'])?wp_date('Y-m-d H:i:s',(int)$entry['time']):'—').'</td></tr>';
    }
    echo '</tbody></table>';
    echo '<h2>Link existing book</h2><form method="post">';
    wp_nonce_field('codex_kosync_lab');
    echo '<label>Book <select name="book_id" required><option value="">Select a book</option>';
    $books=get_posts(['post_type'=>'fb_book','post_status'=>['publish','private','draft'],'numberposts'=>500,'orderby'=>'title','order'=>'ASC']);
    foreach($books as $book){
        if(!current_user_can('edit_post',$book->ID)) continue;
        echo '<option value="'.esc_attr($book->ID).'">'.esc_html($book->post_title.' (#'.$book->ID.')').'</option>';
    }
    echo '</select></label> <label>Received document <select name="document" required><option value="">Select a document</option>';
    global $wpdb;
    $prefix='codex_kosync_lab_p_';
    $names=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 500",$wpdb->esc_like($prefix).'%'));
    foreach($names as $name){
        $doc=substr($name,strlen($prefix));
        if(!preg_match('/^[a-f0-9]{32}$/D',$doc)) continue;
        $p=get_option($name);
        if(!is_array($p)||($p['document']??null)!==$doc) continue;
        $meta=is_array($p['metadata']??null)?$p['metadata']:[];
        $description=implode(' — ',array_filter([$meta['title']??$meta['filename']??'', $meta['authors']??'', $meta['isbn']??'']));
        $label=($description!==''?$description.' — ':'').$doc.' — '.round(100*(float)($p['percentage']??0),2).'% — '.wp_date('Y-m-d H:i',(int)($p['timestamp']??0));
        $candidates=codex_kosync_lab_isbn_candidates($doc);
        $match_type=$candidates?'ISBN':'title';
        if(!$candidates) $candidates=codex_kosync_lab_title_candidates($doc);
        if(count($candidates)===1) $label.=' — Suggested ('.$match_type.'): '.get_the_title($candidates[0]).' (#'.$candidates[0].')';
        elseif(count($candidates)>1) $label.=' — Multiple matches; confirm manually';
        echo '<option value="'.esc_attr($doc).'">'.esc_html($label).'</option>';
    }
    echo '</select></label> <button class="button" name="lab_action" value="link">Link</button></form><p>Sync the desired book first. Up to 500 received documents are shown; Titles and ISBNs are shown when supplied by the reader.</p>';
    echo '<p>Showing up to 500 books.</p><h2>Linked books</h2><table class="widefat"><thead><tr><th>Book</th><th>Document</th><th>Progress</th><th>Reading time</th><th>Sessions</th><th>Actions</th></tr></thead><tbody>';
    $map=get_option('codex_kosync_lab_book_map',[]);
    foreach(is_array($map)?$map:[] as $id=>$doc){
        if(!current_user_can('edit_post',(int)$id)) continue;
        $p=codex_kosync_lab_book_progress((int)$id);
        $stats=codex_kosync_lab_book_stats((int)$id);
        echo '<tr><td>'.esc_html(get_the_title((int)$id)).'</td><td>'.esc_html($doc).'</td><td>'.esc_html($p?$p['percentage'].'%':'Not synced').'</td><td>'.esc_html($stats?sprintf('%dh %02dm',intdiv($stats['seconds'],3600),intdiv($stats['seconds']%3600,60)):'—').'</td><td>'.esc_html($stats?(string)$stats['sessions']:'—').'</td><td><form method="post">'.wp_nonce_field('codex_kosync_lab','_wpnonce',true,false).'<input type="hidden" name="book_id" value="'.esc_attr($id).'"><button class="button" name="lab_action" value="unlink">Unlink</button></form></td></tr>';
    }
    echo '</tbody></table>';
    echo '</div>';
}
