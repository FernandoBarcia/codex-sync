<?php
/**
 * Plugin Name: Codex Sync (Experimental)
 * Description: Private reading session receiver for CrossPoint.
 * Version: 0.1.0-alpha
 * Requires PHP: 8.0
 * License: GPL-3.0-or-later
 */
defined('ABSPATH') || exit;

function codex_sync_table() {
    global $wpdb;
    return $wpdb->prefix . 'codex_sync_sessions';
}
register_activation_hook(__FILE__, function () {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = codex_sync_table();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint unsigned NOT NULL,
        session_id varchar(64) NOT NULL,
        book_key varchar(191) NOT NULL,
        title text NOT NULL,
        author text NOT NULL,
        progress decimal(6,3) NOT NULL,
        duration_seconds int unsigned NOT NULL,
        received_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY user_session (user_id,session_id)
    ) $charset;");
});
add_action('rest_api_init', function () {
    register_rest_route('codex-sync/v1', '/sessions', [
        'methods' => 'POST',
        'permission_callback' => function ($request) {
            if (!is_ssl()) return new WP_Error('https_required', 'HTTPS required', ['status'=>403]);
            $token = $request->get_header('x-codex-token');
            if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) return new WP_Error('unauthorized','Invalid token',['status'=>401]);
            $owner = (int) get_option('codex_sync_owner', 0);
            $hash = get_option('codex_sync_token_hash', '');
            if (!$owner || !user_can($owner,'edit_posts') || !$hash || !hash_equals($hash, hash('sha256',$token))) return new WP_Error('unauthorized','Invalid token',['status'=>401]);
            return true;
        },
        'callback' => 'codex_sync_receive'
    ]);
});
function codex_sync_receive(WP_REST_Request $request) {
    global $wpdb;
    if (strlen($request->get_body()) > 8192) return new WP_Error('too_large','Payload too large',['status'=>413]);
    $p = $request->get_json_params();
    if (!is_array($p)) return new WP_Error('invalid','JSON object required',['status'=>400]);
    foreach (['session_id'=>64,'book_key'=>191,'title'=>500,'author'=>500] as $key=>$max) {
        if (!isset($p[$key]) || !is_string($p[$key]) || strlen($p[$key])>$max || ($key!=='author' && trim($p[$key])==='')) return new WP_Error('invalid','Invalid '.$key,['status'=>400]);
    }
    if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D',$p['session_id']) || !isset($p['progress'],$p['duration_seconds']) || !(is_int($p['progress']) || is_float($p['progress'])) || $p['progress']<0 || $p['progress']>100 || !is_int($p['duration_seconds']) || $p['duration_seconds']<0 || $p['duration_seconds']>86400) return new WP_Error('invalid','Invalid session values',['status'=>400]);
    $table=codex_sync_table();
    $owner=(int)get_option('codex_sync_owner');
    $result=$wpdb->query($wpdb->prepare("INSERT INTO $table (user_id,session_id,book_key,title,author,progress,duration_seconds,received_at) VALUES (%d,%s,%s,%s,%s,%f,%d,%s) ON DUPLICATE KEY UPDATE id=id",$owner,$p['session_id'],sanitize_text_field($p['book_key']),sanitize_text_field($p['title']),sanitize_text_field($p['author']),$p['progress'],$p['duration_seconds'],current_time('mysql',true)));
    if ($result===false) return new WP_Error('storage_error','Storage failed',['status'=>500]);
    return new WP_REST_Response(['accepted'=>true,'duplicate'=>$result===0],$result===0?200:201);
}
add_action('admin_menu',function(){
    add_options_page('Codex Sync','Codex Sync','manage_options','codex-sync','codex_sync_admin');
});
function codex_sync_admin(){
    if (!current_user_can('manage_options')) return;
    echo '<div class="wrap"><h1>Codex Sync — Experimental</h1>';
    if (isset($_POST['codex_sync_action'])) {
        check_admin_referer('codex_sync_token');
        if ($_POST['codex_sync_action']==='generate') {
            $token=bin2hex(random_bytes(32));
            update_option('codex_sync_owner',get_current_user_id(),false);
            update_option('codex_sync_token_hash',hash('sha256',$token),false);
            echo '<p>Copy this token now. It will not be shown again.</p><code>'.esc_html($token).'</code>';
        } elseif ($_POST['codex_sync_action']==='revoke') {
            delete_option('codex_sync_token_hash');
            delete_option('codex_sync_owner');
            echo '<p>Token revoked.</p>';
        }
    }
    echo '<p>Endpoint: <code>'.esc_html(rest_url('codex-sync/v1/sessions')).'</code></p><form method="post">';
    wp_nonce_field('codex_sync_token');
    echo '<button class="button button-primary" name="codex_sync_action" value="generate">Generate / rotate token</button> <button class="button" name="codex_sync_action" value="revoke">Revoke token</button></form></div>';
}
