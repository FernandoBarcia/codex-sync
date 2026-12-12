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
        }elseif($action==='link'){
            $book=absint($_POST['book_id']??0);
            $doc=sanitize_text_field(wp_unslash($_POST['document']??''));
            $notice=codex_kosync_lab_link_book($book,$doc)?'Book linked.':'Link rejected.';
        }
    }
    echo '<div class="wrap"><h1>Codex Sync Lab</h1><p>Disposable test site only. Reader TLS verification is not assured.</p>';
    if($notice!=='') echo '<p>'.esc_html($notice).'</p>';
    echo '<form method="post">';
    wp_nonce_field('codex_kosync_lab');
    echo '<button class="button" name="lab_action" value="rotate">Generate / rotate test credentials</button> <button class="button" name="lab_action" value="revoke">Revoke credentials</button></form>';
    echo '<h2>Link existing book</h2><form method="post">';
    wp_nonce_field('codex_kosync_lab');
    echo '<label>Book <select name="book_id" required><option value="">Select a book</option>';
    $books=get_posts(['post_type'=>'fb_book','post_status'=>['publish','private','draft'],'numberposts'=>500,'orderby'=>'title','order'=>'ASC']);
    foreach($books as $book){
        if(!current_user_can('edit_post',$book->ID)) continue;
        echo '<option value="'.esc_attr($book->ID).'">'.esc_html($book->post_title.' (#'.$book->ID.')').'</option>';
    }
    echo '</select></label> <label>Document hash <input name="document" pattern="[a-f0-9]{32}" required></label> <button class="button" name="lab_action" value="link">Link</button></form>';
    echo '<p>Showing up to 500 books.</p><h2>Linked books</h2><table class="widefat"><thead><tr><th>Book</th><th>Document</th><th>Progress</th></tr></thead><tbody>';
    $map=get_option('codex_kosync_lab_book_map',[]);
    foreach(is_array($map)?$map:[] as $id=>$doc){
        if(!current_user_can('edit_post',(int)$id)) continue;
        $p=codex_kosync_lab_book_progress((int)$id);
        echo '<tr><td>'.esc_html(get_the_title((int)$id)).'</td><td>'.esc_html($doc).'</td><td>'.esc_html($p?$p['percentage'].'%':'Not synced').'</td></tr>';
    }
    echo '</tbody></table>';
    echo '</div>';
}
