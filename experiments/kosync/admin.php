<?php
defined('ABSPATH') || exit;
if (!defined('CODEX_KOSYNC_LAB') || CODEX_KOSYNC_LAB !== true) return;
require_once __DIR__.'/library.php';
require_once __DIR__.'/history.php';
add_action('admin_menu',function(){
    add_management_page('Codex Sync','Codex Sync','manage_options','codex-kosync-lab','codex_kosync_lab_screen');
});
function codex_kosync_lab_screen(){
    if(!current_user_can('manage_options')) return;
    $notice='';
    $credentials=null;
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_admin_referer('codex_kosync_lab');
        $action=sanitize_key($_POST['lab_action']??'');
        if($action==='auto_link_setting'){
            update_option('codex_sync_auto_link_enabled',isset($_POST['auto_link_enabled'])?1:0,false); // 1 or 0: update_option() does not store false for an option not saved yet.
            update_option('codex_sync_mark_read_enabled',isset($_POST['mark_read_enabled'])?1:0,false);
            update_option('codex_sync_create_enabled',isset($_POST['create_enabled'])?1:0,false);
            $notice='Preferencia guardada.';
        }elseif(($log_notice=codex_kosync_log_handle($action))!==null){
            $notice=$log_notice;
        }elseif($action==='rotate'){
            $username='codex-'.bin2hex(random_bytes(3));
            $password=bin2hex(random_bytes(8));
            $cfg=['username'=>$username,'hash'=>password_hash(md5($password),PASSWORD_DEFAULT)];
            if(update_option('codex_kosync_lab_account',$cfg,false)){
                $credentials=[$username,$password];
                $notice='Credenciales renovadas. Las anteriores ya no son válidas.';
            }else{$notice='No se pudieron guardar las credenciales.';}
        }elseif($action==='revoke'){
            delete_option('codex_kosync_lab_account');
            $notice='Credenciales revocadas.';
        }elseif($action==='unlink'){
            $notice=codex_kosync_lab_unlink_book(absint($_POST['book_id']??0))?'Libro desvinculado; historial conservado.':'No se pudo desvincular.';
        }elseif($action==='link_suggested'){
            $doc=sanitize_text_field(wp_unslash($_POST['document']??''));
            $ids=codex_kosync_lab_isbn_candidates($doc);
            if(!$ids) $ids=codex_kosync_lab_title_candidates($doc);
            $map=get_option('codex_kosync_lab_book_map',[]);
            $notice=count($ids)===1 && is_array($map) && !isset($map[$ids[0]]) && !in_array($doc,$map,true) && codex_kosync_lab_link_book($ids[0],$doc)?'Libro vinculado mediante sugerencia.':'No hay una coincidencia única libre; confirma manualmente.';
        }elseif($action==='link'){
            $book=absint($_POST['book_id']??0);
            $doc=sanitize_text_field(wp_unslash($_POST['document']??''));
            $notice=codex_kosync_lab_link_book($book,$doc)?'Libro vinculado.':'No se pudo vincular.';
        }
    }
    echo '<div class="wrap"><h1>Codex Sync</h1><p>Versión experimental. El lector no garantiza la validación del certificado TLS.</p>';
    echo '<p>URL del servidor: <code>'.esc_html(rest_url('codex-sync/kosync')).'</code></p><p>Compatibilidad experimental con sesiones: '.((!defined('CODEX_KOSYNC_SESSION_PROBE')||CODEX_KOSYNC_SESSION_PROBE===true)?'Activada':'Desactivada').'</p>';
    if($notice!=='') echo '<p>'.esc_html($notice).'</p>';
    if($credentials!==null){
        echo '<p>Usuario: <code>'.esc_html($credentials[0]).'</code></p><p><label>Contraseña: <input id="codex-sync-password" type="password" readonly autocomplete="off" value="'.esc_attr($credentials[1]).'"></label> <button type="button" class="button" onclick="var p=document.getElementById(\'codex-sync-password\');p.type=p.type===\'text\'?\'password\':\'text\';">Mostrar / ocultar</button></p><p>Guarda la contraseña ahora. No se volverá a mostrar.</p>';
    }
    echo '<form method="post">';
    wp_nonce_field('codex_kosync_lab');
    echo '<button class="button" name="lab_action" value="rotate">Generar o renovar credenciales</button> <button class="button" name="lab_action" value="revoke">Revocar credenciales</button></form>';
    codex_kosync_log_screen();
    echo '<h2>Diagnóstico de conexión</h2><table class="widefat"><thead><tr><th>Operación</th><th>Último resultado</th><th>Fecha</th></tr></thead><tbody>';
    foreach(['authentication','progress_upload','progress_download','sessions','extension_probe'] as $kind){
        $entry=get_option('codex_kosync_lab_diag_'.$kind,[]);
        $result=isset($entry['status'])?'HTTP '.(int)$entry['status']:'Sin datos';
        if($kind==='extension_probe' && (int)($entry['status']??0)===501) $result.=' — Marcadores no compatibles (esperado)';
        if(isset($entry['reason'])) $result.=' — '.$entry['reason'];
        if(isset($entry['accepted'])) $result.=' — '.(int)$entry['accepted'].' aceptadas';
        echo '<tr><td>'.esc_html(['authentication'=>'Autenticación','progress_upload'=>'Envío del progreso','progress_download'=>'Descarga del progreso','sessions'=>'Sesiones','extension_probe'=>'Extensiones'][$kind]).'</td><td>'.esc_html($result).'</td><td>'.esc_html(isset($entry['time'])?wp_date('Y-m-d H:i:s',(int)$entry['time']):'—').'</td></tr>';
    }
    echo '</tbody></table>';
    echo '<h2>Automático</h2><form method="post">';
    wp_nonce_field('codex_kosync_lab');
    echo '<label><input type="checkbox" name="auto_link_enabled" '.checked(get_option('codex_sync_auto_link_enabled',true),true,false).'> Vincular automáticamente por ISBN o título y autor inequívocos</label><br><label><input type="checkbox" name="mark_read_enabled" '.checked(get_option('codex_sync_mark_read_enabled',true),true,false).'> Marcar como leído al llegar a la última página en el Xteink (lo hace Biblioteca 1.60.7 o posterior)</label><br><label><input type="checkbox" name="create_enabled" '.checked(get_option('codex_sync_create_enabled',true),true,false).'> Crear en Leyendo los libros nuevos y pasar a Leyendo los de Por leer o la Desiderata al empezarlos en el Xteink, desde el 1 % (Biblioteca 1.61.0 o posterior)</label> <button class="button" name="lab_action" value="auto_link_setting">Guardar</button></form>';
    echo '<h2>Vincular libro existente</h2><form method="post">';
    wp_nonce_field('codex_kosync_lab');
    echo '<label>Libro <select name="book_id"><option value="">Seleccionar libro</option>';
    $books=get_posts(['post_type'=>'fb_book','post_status'=>['publish','private','draft'],'numberposts'=>500,'orderby'=>'title','order'=>'ASC']);
    foreach($books as $book){
        if(!current_user_can('edit_post',$book->ID)) continue;
        echo '<option value="'.esc_attr($book->ID).'">'.esc_html($book->post_title.' (#'.$book->ID.')').'</option>';
    }
    echo '</select></label> <label>Documento recibido <select name="document" required><option value="">Seleccionar documento</option>';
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
        if(count($candidates)===1) $label.=' — Sugerencia ('.$match_type.'): '.get_the_title($candidates[0]).' (#'.$candidates[0].')';
        elseif(count($candidates)>1) $label.=' — Varias coincidencias; confirmar manualmente';
        echo '<option value="'.esc_attr($doc).'">'.esc_html($label).'</option>';
    }
    echo '</select></label> <button class="button" name="lab_action" value="link">Vincular</button> <button class="button" name="lab_action" value="link_suggested">Vincular sugerencia</button></form><p>Sincroniza primero el libro deseado. Se muestran hasta 500 documentos recibidos, con título e ISBN si el lector los proporciona.</p>';
    echo '<p>Se muestran hasta 500 libros.</p><h2>Libros vinculados</h2><table class="widefat"><thead><tr><th>Libro</th><th>Documento</th><th>Progreso</th><th>Tiempo de lectura</th><th>Sesiones</th><th>Acciones</th></tr></thead><tbody>';
    $map=get_option('codex_kosync_lab_book_map',[]);
    foreach(is_array($map)?$map:[] as $id=>$doc){
        if(!current_user_can('edit_post',(int)$id)) continue;
        $p=codex_kosync_lab_book_progress((int)$id);
        $stats=codex_kosync_lab_book_stats((int)$id);
        echo '<tr><td>'.esc_html(get_the_title((int)$id)).'</td><td>'.esc_html($doc).'</td><td>'.esc_html($p?$p['percentage'].'%':'Sin sincronizar').'</td><td>'.esc_html($stats?codex_sync_duration($stats['seconds']):'—').'</td><td>'.esc_html($stats?(string)$stats['sessions']:'—').'</td><td><form method="post">'.wp_nonce_field('codex_kosync_lab','_wpnonce',true,false).'<input type="hidden" name="book_id" value="'.esc_attr($id).'"><button class="button" name="lab_action" value="unlink">Desvincular</button></form></td></tr>';
    }
    echo '</tbody></table>';
    codex_sync_history_panel();
    echo '</div>';
}
