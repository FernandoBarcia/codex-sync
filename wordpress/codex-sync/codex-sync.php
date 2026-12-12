<?php
/**
 * Plugin Name: Codex Sync (Experimental)
 * Description: Importación segura de sesiones CrossPoint y vinculación con Biblioteca Codex.
 * Version: 0.1.0-alpha.1
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * License: GPL-3.0-or-later
 */
defined('ABSPATH') || exit;
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/admin.php';
define('CODEX_SYNC_VERSION', '0.1.0-alpha.1');
function codex_sync_table($kind = 'sessions') {
    global $wpdb;
    return $wpdb->prefix . 'codex_sync_v2_' . ($kind === 'links' ? 'links' : 'sessions');
}
function codex_sync_install() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $sessions = codex_sync_table();
    $links = codex_sync_table('links');
    dbDelta("CREATE TABLE $sessions (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint unsigned NOT NULL,
        source varchar(40) NOT NULL,
        document char(32) NOT NULL,
        started bigint unsigned NOT NULL,
        seconds int unsigned NOT NULL,
        start_bp smallint unsigned NOT NULL,
        end_bp smallint unsigned NOT NULL,
        payload_hash char(64) NOT NULL,
        title text NOT NULL,
        book_path text NOT NULL,
        received_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY session_identity (user_id,source,document,started)
    ) ENGINE=InnoDB $charset;");
    dbDelta("CREATE TABLE $links (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint unsigned NOT NULL,
        source varchar(40) NOT NULL,
        document char(32) NOT NULL,
        book_id bigint unsigned NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY document_identity (user_id,source,document)
    ) ENGINE=InnoDB $charset;");
    // The scaffold table stays untouched: it lacks trustworthy session dates.
    update_option('codex_sync_version', CODEX_SYNC_VERSION, false);
}
register_activation_hook(__FILE__, 'codex_sync_install');
add_action('admin_init', function () {
    if (current_user_can('manage_options') && get_option('codex_sync_version') !== CODEX_SYNC_VERSION) codex_sync_install();
});
function codex_sync_store($user, $source, $s) {
    global $wpdb;
    $table = codex_sync_table();
    $ok = $wpdb->query($wpdb->prepare("INSERT INTO $table (user_id,source,document,started,seconds,start_bp,end_bp,payload_hash,title,book_path,received_at) VALUES (%d,%s,%s,%d,%d,%d,%d,%s,%s,%s,%s) ON DUPLICATE KEY UPDATE id=id", $user,$source,$s['document'],$s['start'],$s['seconds'],$s['from'],$s['to'],$s['hash'],$s['title'],$s['path'],current_time('mysql',true)));
    if ($ok === false) throw new RuntimeException('No se pudo guardar la sesión.');
    $saved = $wpdb->get_var($wpdb->prepare("SELECT payload_hash FROM $table WHERE user_id=%d AND source=%s AND document=%s AND started=%d",$user,$source,$s['document'],$s['start']));
    if ($saved !== $s['hash']) throw new DomainException('Una sesión con la misma identidad contiene datos distintos. No se ha sobrescrito.');
    return $ok === 1;
}
function codex_sync_permission($request) {
    if (!is_ssl()) return new WP_Error('https_required','Se requiere HTTPS.',['status'=>403]);
    $token = $request->get_header('x-codex-token');
    $owner = (int) get_option('codex_sync_owner',0);
    $hash = get_option('codex_sync_token_hash','');
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D',$token) || !$hash || !hash_equals($hash,hash('sha256',$token)) || !$owner || !user_can($owner,'manage_options')) return new WP_Error('unauthorized','Credencial no válida o revocada.',['status'=>401]);
    return true;
}
add_action('rest_api_init', function () {
    register_rest_route('codex-sync/v2','/sessions',[
        'methods'=>'POST', 'permission_callback'=>'codex_sync_permission',
        'callback'=>function ($request) {
            if (strlen($request->get_body()) > 8192) return new WP_Error('too_large','Petición demasiado grande.',['status'=>413]);
            try {
                $p = $request->get_json_params();
                if (!is_array($p)) throw new InvalidArgumentException('JSON no válido.');
                $source = codex_sync_source($p['source'] ?? null);
                $session = codex_sync_normalize($p['session'] ?? null);
                $inserted = codex_sync_store((int)get_option('codex_sync_owner'),$source,$session);
                return new WP_REST_Response(['accepted'=>true,'duplicate'=>!$inserted],$inserted?201:200);
            } catch (InvalidArgumentException $e) { return new WP_Error('invalid',$e->getMessage(),['status'=>400]);
            } catch (DomainException $e) { return new WP_Error('conflict',$e->getMessage(),['status'=>409]);
            } catch (RuntimeException $e) { return new WP_Error('storage_error',$e->getMessage(),['status'=>500]); }
        }
    ]);
});
function codex_sync_link($user, $source, $document, $book) {
    global $wpdb;
    codex_sync_source($source);
    if (!is_string($document) || !preg_match('/^[a-f0-9]{32}$/D',$document)) throw new InvalidArgumentException('Libro de origen no válido.');
    $s = codex_sync_table();
    if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM $s WHERE user_id=%d AND source=%s AND document=%s LIMIT 1",$user,$source,$document))) throw new InvalidArgumentException('No hay sesiones para este libro.');
    $table = codex_sync_table('links');
    if ($book === 0) {
        if ($wpdb->delete($table,['user_id'=>$user,'source'=>$source,'document'=>$document]) === false) throw new RuntimeException('No se pudo desvincular.');
        return;
    }
    if (get_post_type($book) !== 'fb_book' || in_array(get_post_status($book),['trash','auto-draft'],true) || !user_can($user,'edit_post',$book)) throw new InvalidArgumentException('Libro no disponible o sin permiso para editarlo.');
    if ($wpdb->query($wpdb->prepare("INSERT INTO $table (user_id,source,document,book_id) VALUES (%d,%s,%s,%d) ON DUPLICATE KEY UPDATE book_id=VALUES(book_id)",$user,$source,$document,$book)) === false) throw new RuntimeException('No se pudo guardar el vínculo.');
}
