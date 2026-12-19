<?php
/**
 * Request log for studying new readers (Licorice). Records every request under
 * /codex-sync/kosync, including unknown routes and failed logins, so the first
 * synchronization shows exactly what the firmware sends. Secrets never stored:
 * the auth key is reduced to its shape and password-like JSON fields are hidden.
 */
defined('ABSPATH') || exit;
if (!defined('CODEX_KOSYNC_LAB') || CODEX_KOSYNC_LAB !== true) return;

const CODEX_KOSYNC_LOG_OPTION = 'codex_kosync_lab_log';
const CODEX_KOSYNC_LOG_UNTIL = 'codex_kosync_lab_log_until';
const CODEX_KOSYNC_LOG_MAX = 100;

/** On from the first load of this version for seven days, until switched off. */
function codex_kosync_log_active(): bool {
    $until = get_option(CODEX_KOSYNC_LOG_UNTIL, null);
    if ($until === null) { add_option(CODEX_KOSYNC_LOG_UNTIL, time() + 7 * DAY_IN_SECONDS, '', false); return true; }
    return (int)$until > time();
}

function codex_kosync_log_key_shape($key): string {
    if (!is_string($key) || $key === '') return 'ausente';
    if (preg_match('/^[a-f0-9]{32}$/D', $key)) return 'md5 en minúsculas (32 hex)';
    if (preg_match('/^[A-Fa-f0-9]{32}$/D', $key)) return 'md5 con mayúsculas (32 hex)';
    return 'otro formato, '.strlen($key).' caracteres';
}

function codex_kosync_log_redact($value) {
    if (!is_array($value)) return $value;
    $out = [];
    foreach ($value as $k => $v) {
        $out[$k] = (is_string($k) && preg_match('/pass|secret|token|^key$|_key$/i', $k)) ? '[oculto]' : codex_kosync_log_redact($v);
    }
    return $out;
}

function codex_kosync_log_body(string $raw, int $limit) {
    if ($raw === '') return null;
    $json = json_decode($raw, true);
    if (is_array($json)) {
        $text = wp_json_encode(codex_kosync_log_redact($json), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        $text = preg_replace('/(pass(word)?|key|token)=([^&\s]*)/i', '$1=[oculto]', $raw);
    }
    return strlen($text) > $limit ? substr($text, 0, $limit).'… ['.strlen($text).' bytes]' : $text;
}

add_filter('rest_post_dispatch', function ($response, $server, $request) {
    $route = $request->get_route();
    if (strpos($route, '/codex-sync/kosync') !== 0 || !codex_kosync_log_active()) return $response;
    $headers = [];
    foreach ($request->get_headers() as $name => $values) {
        $value = implode(', ', (array)$values);
        if ($name === 'x_auth_key') $value = codex_kosync_log_key_shape($value);
        elseif (in_array($name, ['x_forwarded_for', 'x_real_ip', 'cf_connecting_ip', 'true_client_ip'], true)) continue;
        elseif (in_array($name, ['authorization', 'cookie', 'x_wp_nonce', 'php_auth_pw'], true)) $value = '[oculto]';
        $headers[$name] = $value;
    }
    $status = $response->get_status();
    $entry = [
        'time' => time(),
        'method' => $request->get_method(),
        'route' => $route,
        'query' => codex_kosync_log_redact($request->get_query_params()),
        'https' => is_ssl(),
        'headers' => $headers,
        'body' => codex_kosync_log_body((string)$request->get_body(), 8192),
        'status' => $status,
        'response' => codex_kosync_log_body((string)wp_json_encode($response->get_data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 2048),
    ];
    $log = get_option(CODEX_KOSYNC_LOG_OPTION, []);
    if (!is_array($log)) $log = [];
    $log[] = $entry;
    if (count($log) > CODEX_KOSYNC_LOG_MAX) $log = array_slice($log, -CODEX_KOSYNC_LOG_MAX);
    if (!update_option(CODEX_KOSYNC_LOG_OPTION, $log, false)) add_option(CODEX_KOSYNC_LOG_OPTION, $log, '', false);
    return $response;
}, 20, 3);

/** Download as JSON, administrators only. */
add_action('admin_post_codex_kosync_log_download', function () {
    if (!current_user_can('manage_options')) wp_die('', 403);
    check_admin_referer('codex_kosync_log_download');
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="codex-sync-registro-'.wp_date('Y-m-d-His').'.json"');
    echo wp_json_encode(get_option(CODEX_KOSYNC_LOG_OPTION, []), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
});

/** Admin section; actions are handled by codex_kosync_lab_screen's POST branch. */
function codex_kosync_log_handle(string $action): ?string {
    if ($action === 'log_on') { update_option(CODEX_KOSYNC_LOG_UNTIL, time() + 7 * DAY_IN_SECONDS, false); return 'Registro activado durante 7 días.'; }
    if ($action === 'log_off') { update_option(CODEX_KOSYNC_LOG_UNTIL, 0, false); return 'Registro desactivado.'; }
    if ($action === 'log_clear') { delete_option(CODEX_KOSYNC_LOG_OPTION); return 'Registro vaciado.'; }
    return null;
}

function codex_kosync_log_screen(): void {
    $until = (int)get_option(CODEX_KOSYNC_LOG_UNTIL, 0);
    $log = get_option(CODEX_KOSYNC_LOG_OPTION, []);
    if (!is_array($log)) $log = [];
    echo '<h2>Registro de peticiones</h2><p>';
    echo codex_kosync_log_active() ? 'Activo hasta el '.esc_html(wp_date('Y-m-d H:i', $until)).'.' : 'Desactivado.';
    echo ' Guarda las últimas '.CODEX_KOSYNC_LOG_MAX.' peticiones del lector, también las que fallan o piden rutas desconocidas. Nunca guarda la contraseña ni la clave.</p>';
    echo '<form method="post" style="display:inline">';
    wp_nonce_field('codex_kosync_lab');
    echo '<button class="button" name="lab_action" value="log_on">Activar 7 días</button> <button class="button" name="lab_action" value="log_off">Desactivar</button> <button class="button" name="lab_action" value="log_clear">Vaciar</button></form> ';
    echo '<a class="button button-primary" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=codex_kosync_log_download'), 'codex_kosync_log_download')).'">Descargar JSON</a>';
    echo '<table class="widefat striped" style="margin-top:1em"><thead><tr><th>Fecha</th><th>Petición</th><th>Resultado</th><th>Detalle</th></tr></thead><tbody>';
    if (!$log) echo '<tr><td colspan="4">Sin peticiones todavía.</td></tr>';
    foreach (array_reverse($log) as $e) {
        $detail = ['Cabeceras' => $e['headers'] ?? [], 'Parámetros' => $e['query'] ?? [], 'Cuerpo' => $e['body'] ?? null, 'Respuesta' => $e['response'] ?? null];
        echo '<tr><td>'.esc_html(wp_date('Y-m-d H:i:s', (int)($e['time'] ?? 0))).'</td>';
        echo '<td><code>'.esc_html(($e['method'] ?? '').' '.($e['route'] ?? '')).'</code>'.(empty($e['https']) ? ' <strong>sin HTTPS</strong>' : '').'</td>';
        echo '<td>HTTP '.(int)($e['status'] ?? 0).'</td>';
        echo '<td><details><summary>Ver</summary><pre style="white-space:pre-wrap;max-width:60em">'.esc_html(wp_json_encode($detail, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)).'</pre></details></td></tr>';
    }
    echo '</tbody></table>';
}
