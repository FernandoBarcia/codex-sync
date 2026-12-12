<?php
defined('ABSPATH') || exit;
add_action('admin_menu',function () { add_options_page('Codex Sync','Codex Sync','manage_options','codex-sync','codex_sync_admin'); });
function codex_sync_import($file, $user, $source) {
    global $wpdb;
    codex_sync_source($source);
    if (!is_file($file) || filesize($file) > 8 * 1024 * 1024) throw new InvalidArgumentException('El archivo debe ocupar como máximo 8 MB.');
    $handle = fopen($file,'rb');
    if (!$handle) throw new RuntimeException('No se pudo leer el archivo.');
    $inserted = 0; $duplicates = 0; $line = 0;
    if ($wpdb->query('START TRANSACTION') === false) { fclose($handle); throw new RuntimeException('No se pudo iniciar la importación.'); }
    try {
        while (($text = fgets($handle,4098)) !== false) {
            $line++;
            if ($line > 20000 || strlen($text) > 4096) throw new InvalidArgumentException('Archivo o línea demasiado largos.');
            if (trim($text) === '') continue;
            $row = json_decode($text,true,16,JSON_THROW_ON_ERROR);
            $session = codex_sync_normalize($row);
            if (codex_sync_store($user,$source,$session)) $inserted++; else $duplicates++;
        }
        if (!feof($handle)) throw new RuntimeException('Lectura incompleta.');
        if ($inserted + $duplicates === 0) throw new InvalidArgumentException('El archivo no contiene sesiones.');
        if ($wpdb->query('COMMIT') === false) throw new RuntimeException('No se pudo confirmar la importación.');
    } catch (Throwable $e) {
        $wpdb->query('ROLLBACK');
        throw new RuntimeException('Línea ' . $line . ': ' . $e->getMessage() . ' Importación cancelada.');
    } finally { fclose($handle); }
    return "$inserted sesiones nuevas; $duplicates ya estaban registradas.";
}
function codex_sync_admin() {
    if (!current_user_can('manage_options')) return;
    global $wpdb;
    $user = get_current_user_id();
    $notice = ''; $error = ''; $token = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_admin_referer('codex_sync_admin');
        try {
            if (!is_ssl()) throw new RuntimeException('Abre la administración mediante HTTPS para importar o gestionar credenciales.');
            $action = sanitize_key(wp_unslash($_POST['action_name'] ?? ''));
            if ($action === 'import') {
                $upload = $_FILES['sessions'] ?? [];
                if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) throw new InvalidArgumentException('Selecciona un archivo JSONL válido.');
                $notice = codex_sync_import($upload['tmp_name'],$user,codex_sync_source(wp_unslash($_POST['source'] ?? '')));
            } elseif ($action === 'link') {
                $book = codex_sync_integer(wp_unslash($_POST['book_id'] ?? ''),0,PHP_INT_MAX);
                codex_sync_link($user,wp_unslash($_POST['source'] ?? ''),wp_unslash($_POST['document'] ?? ''),$book);
                $notice = $book ? 'Libro vinculado.' : 'Libro desvinculado. Las sesiones se conservan.';
            } elseif ($action === 'rotate') {
                $token = bin2hex(random_bytes(32));
                update_option('codex_sync_owner',$user,false);
                update_option('codex_sync_token_hash',hash('sha256',$token),false);
                $notice = 'Credencial creada. La anterior ya no es válida. Cópiala ahora: no volverá a mostrarse.';
            } elseif ($action === 'revoke') {
                delete_option('codex_sync_token_hash'); delete_option('codex_sync_owner');
                $notice = 'Credencial revocada.';
            }
        } catch (Throwable $e) { $error = $e->getMessage(); }
    }
    echo '<div class="wrap cs-wrap"><h1>Codex Sync <small>Experimental</small></h1><p>Tu lectura del Xteink, vinculada a tu biblioteca.</p>';
    echo '<style>.cs-wrap{max-width:1100px}.cs-wrap h1 small{font-size:13px;color:#646970}.cs-card{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:20px;margin:18px 0}.cs-card h2{margin-top:0}.cs-wrap code{overflow-wrap:anywhere}.cs-wrap td{vertical-align:middle}.cs-wrap input[type=number]{width:90px}.cs-inline{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.cs-muted{color:#646970}.cs-wrap table{margin-top:16px}</style>';
    if ($notice) echo '<div class="notice notice-success"><p>'.esc_html($notice).'</p></div>';
    if ($error) echo '<div class="notice notice-error"><p>'.esc_html($error).'</p></div>';
    if ($token) echo '<div class="cs-card"><code>'.esc_html($token).'</code></div>';
    echo '<div class="cs-card"><h2>1. Importar sesiones</h2><p>Exporta el historial desde Codex Sync en la web del lector o copia <code>/.crosspoint/reading_sessions.jsonl</code> desde la tarjeta SD.</p><p><strong>La captura es automática; el envío a WordPress es manual en esta versión.</strong> El historial completo requiere una versión oficial que lo genere; CrossPoint 2.0.0 no lo incluye. No se envían claves desde el lector.</p><form method="post" enctype="multipart/form-data">';
    wp_nonce_field('codex_sync_admin');
    echo '<input type="hidden" name="action_name" value="import"><p><label>Nombre del lector <input required name="source" value="xteink-x4-pro" pattern="[a-z0-9][a-z0-9_-]{0,39}" maxlength="40"></label></p><p class="description">Mantén este nombre en cada importación del mismo lector para evitar duplicados. Usa otro nombre para un segundo dispositivo.</p><p><label>Archivo de sesiones <input required type="file" name="sessions" accept=".jsonl,.ndjson"></label></p><button class="button button-primary">Importar sesiones</button></form></div>';
    $table = codex_sync_table(); $links = codex_sync_table('links');
    $page = max(1,absint($_GET['cs_page'] ?? 1)); $offset = ($page-1)*25;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT source,document,COUNT(*) AS count,SUM(seconds) AS seconds,MAX(started) AS latest FROM $table WHERE user_id=%d GROUP BY source,document ORDER BY latest DESC,source,document LIMIT 26 OFFSET %d",$user,$offset));
    echo '<div class="cs-card"><h2>2. Lecturas y vínculos</h2><p>No se crean libros ni se cambian valoraciones, estados o fechas de la biblioteca. El porcentaje es el de la sesión más reciente, no el máximo histórico.</p>';
    if (!post_type_exists('fb_book')) echo '<p><strong>Activa tu plugin de Biblioteca para poder vincular libros.</strong></p>';
    $search = sanitize_text_field(wp_unslash($_GET['cs_search'] ?? ''));
    $books = get_posts(['post_type'=>'fb_book','post_status'=>['publish','draft','private','pending','future'],'numberposts'=>50,'s'=>$search,'orderby'=>'title','order'=>'ASC']);
    echo '<form method="get"><input type="hidden" name="page" value="codex-sync"><label>Buscar libro <input type="search" name="cs_search" value="'.esc_attr($search).'"></label> <button class="button">Buscar</button></form><p class="description">Los selectores muestran hasta 50 resultados. Busca por título si falta un libro.</p>';
    echo '<p><a href="'.esc_url(admin_url('edit.php?post_type=fb_book')).'">Buscar un libro en la biblioteca</a> · Selecciona un libro para vincularlo.</p>';
    if (!$rows) echo '<p class="cs-muted">Aún no has importado sesiones.</p>';
    else {
        echo '<table class="widefat striped"><thead><tr><th>Lectura</th><th>Progreso</th><th>Sesiones / tiempo activo</th><th>Libro en WordPress</th></tr></thead><tbody>';
        foreach (array_slice($rows,0,25) as $r) {
            $last = $wpdb->get_row($wpdb->prepare("SELECT title,end_bp FROM $table WHERE user_id=%d AND source=%s AND document=%s ORDER BY started DESC LIMIT 1",$user,$r->source,$r->document));
            $book = (int)$wpdb->get_var($wpdb->prepare("SELECT book_id FROM $links WHERE user_id=%d AND source=%s AND document=%s",$user,$r->source,$r->document));
            $available = $book && get_post_type($book)==='fb_book' && !in_array(get_post_status($book),['trash','auto-draft'],true) && user_can($user,'edit_post',$book);
            echo '<tr><td><strong>'.esc_html($last->title).'</strong><br><span class="cs-muted">'.esc_html($r->source).'</span><br><small>'.esc_html($r->document).'</small></td><td>'.esc_html(number_format_i18n($last->end_bp/100,2)).' %</td><td>'.esc_html($r->count).' / '.esc_html(number_format_i18n($r->seconds/60,1)).' min</td><td>';
            echo '<p>'.esc_html($available?get_the_title($book):($book?'Libro no disponible':'Sin vincular')).'</p><form method="post" class="cs-inline">';
            wp_nonce_field('codex_sync_admin');
            echo '<input type="hidden" name="action_name" value="link"><input type="hidden" name="source" value="'.esc_attr($r->source).'"><input type="hidden" name="document" value="'.esc_attr($r->document).'"><select aria-label="Libro en WordPress" name="book_id"><option value="0">Sin vincular</option>';
            $options = $books;
            if ($available && !in_array($book,array_map(fn($p)=>(int)$p->ID,$options),true)) $options[] = get_post($book);
            foreach ($options as $option) if (user_can($user,'edit_post',$option->ID)) echo '<option value="'.esc_attr($option->ID).'" '.selected($book,$option->ID,false).'>'.esc_html($option->post_title).' (#'.esc_html($option->ID).')</option>';
            echo '</select><button class="button">Guardar vínculo</button></form></td></tr>';
        }
        echo '</tbody></table><p>';
        if ($page>1) echo '<a class="button" href="'.esc_url(add_query_arg('cs_page',$page-1)).'">Anterior</a> ';
        if (count($rows)>25) echo '<a class="button" href="'.esc_url(add_query_arg('cs_page',$page+1)).'">Siguiente</a>';
        echo '</p>';
    }
    echo '</div><details class="cs-card"><summary>API para clientes con HTTPS verificado</summary><p>Opcional. No hace falta para importar archivos. No copies esta credencial a CrossPoint: el transporte revisado no verifica certificados. La clave solo permite añadir sesiones a esta cuenta; no permite modificar libros.</p><p>Endpoint: <code>'.esc_html(rest_url('codex-sync/v2/sessions')).'</code></p><p>Estado: '.(get_option('codex_sync_token_hash')?'credencial activa':'sin credencial').'</p><form method="post">';
    wp_nonce_field('codex_sync_admin');
    echo '<button class="button" name="action_name" value="rotate">Crear / renovar clave</button> <button class="button" name="action_name" value="revoke">Revocar clave</button></form></details></div>';
}
