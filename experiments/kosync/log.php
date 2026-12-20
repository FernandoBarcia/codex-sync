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

/** Readable name of what sent a group of requests: the reader's own name when its body says it. */
function codex_kosync_log_device(array $entries): string {
    foreach ($entries as $e) {
        $body = is_string($e['body'] ?? null) ? json_decode($e['body'], true) : null;
        $device = is_array($body) ? (string)($body['device'] ?? '') : '';
        if ($device === 'GanCao') return 'Licorice';
        if ($device !== '') return $device;
    }
    $agent = (string)($entries[0]['headers']['user_agent'] ?? '');
    if (strpos($agent, 'ESP32') === 0) return 'Xteink';
    if (strpos($agent, 'curl') === 0) return 'curl';
    if (strpos($agent, 'Mozilla') === 0) return 'Navegador';
    return $agent !== '' ? $agent : 'Desconocido';
}

/**
 * Routes Licorice asks for that Codex Sync leaves unanswered on purpose: the three stats reads
 * would only feed the reader back its own numbers (and wrong ones could overwrite its counters),
 * and the documents list repeats the metadata already sent with the progress.
 */
function codex_kosync_log_unused(string $method, string $path, int $status): bool {
    if ($status !== 404) return false;
    return ($method === 'PUT' && $path === '/api/v1/documents')
        || ($method === 'GET' && in_array($path, ['/api/v1/stats/summary', '/api/v1/stats/streak', '/api/v1/stats/books'], true));
}

/** Whether this version answers a route that failed before, so a fixed 404 stops being listed. */
function codex_kosync_log_route_exists(string $key): bool {
    [$method, $path] = explode(' ', $key, 2) + ['', ''];
    $path = '/codex-sync/kosync'.str_replace('{documento}', str_repeat('0', 32), $path);
    foreach (rest_get_server()->get_routes('codex-sync/kosync') as $route => $handlers) {
        if (!preg_match('@^'.$route.'$@i', $path)) continue;
        foreach ($handlers as $handler) if (!empty($handler['methods'][$method])) return true;
    }
    return false;
}

/** Requests one second to a minute and a half apart belong to the same synchronization. */
function codex_kosync_log_groups(array $log): array {
    usort($log, fn($a, $b) => (int)($a['time'] ?? 0) <=> (int)($b['time'] ?? 0));
    $groups = [];
    foreach ($log as $e) {
        $last = $groups ? end($groups[count($groups) - 1]) : null;
        $same = $last && (int)$e['time'] - (int)$last['time'] <= 90 && ($e['headers']['user_agent'] ?? '') === ($last['headers']['user_agent'] ?? '');
        if ($same) $groups[count($groups) - 1][] = $e; else $groups[] = [$e];
    }
    return array_reverse($groups);
}

/** One line on what a synchronization did: progress sent, reading time, failures. */
function codex_kosync_log_summary(array $entries): array {
    $parts = []; $failed = []; $unused = [];
    foreach ($entries as $e) {
        $path = substr((string)($e['route'] ?? ''), strlen('/codex-sync/kosync'));
        $status = (int)($e['status'] ?? 0);
        $body = is_string($e['body'] ?? null) ? json_decode($e['body'], true) : null;
        if (codex_kosync_log_unused((string)($e['method'] ?? ''), $path, $status)) { $unused[$path] = true; continue; }
        if ($status >= 400) { $failed[($e['method'] ?? '').' '.($path !== '' ? $path : '/')] = $status; continue; }
        if (($e['method'] ?? '') === 'PUT' && preg_match('~^/(syncs|api/v1)/progress$~', $path) && is_array($body) && isset($body['percentage'])) {
            $parts['progress'] = 'Progreso enviado: '.number_format_i18n(100 * (float)$body['percentage'], 1).' %';
        } elseif (preg_match('~^/(syncs|api/v1)/progress/~', $path) && !isset($parts['progress'])) {
            $parts['read'] = 'Progreso consultado';
        } elseif ($path === '/api/v1/stats/counters/books' && is_array($body)) {
            $seconds = 0;
            foreach ((array)($body['items'] ?? []) as $item) $seconds = max($seconds, (int)($item['seconds'] ?? 0));
            $parts['time'] = 'Tiempo del libro: '.codex_sync_duration($seconds);
        } elseif ($path === '/api/v1/stats/sessions' && is_array($body)) {
            $parts['time'] = count((array)($body['items'] ?? [])).' sesiones enviadas';
        } elseif ($path === '/users/auth') {
            $parts['auth'] = 'Sesión iniciada';
        }
    }
    if (isset($parts['progress'])) unset($parts['read']);
    $order = array_flip(['auth', 'read', 'progress', 'time']);
    uksort($parts, fn($a, $b) => $order[$a] <=> $order[$b]);
    return [array_values($parts), $failed, count($unused)];
}

function codex_kosync_log_screen(): void {
    $until = (int)get_option(CODEX_KOSYNC_LOG_UNTIL, 0);
    $log = get_option(CODEX_KOSYNC_LOG_OPTION, []);
    if (!is_array($log)) $log = [];
    $groups = codex_kosync_log_groups($log);
    $show_all = isset($_GET['registro']) && $_GET['registro'] === 'todo';
    $shown = $show_all ? $groups : array_slice($groups, 0, 8);

    echo '<style>
.cks-log{max-width:70em}
.cks-log details.cks-sync{border:1px solid #dcdcde;background:#fff;margin:0 0 6px;border-radius:4px}
.cks-log details.cks-sync>summary{cursor:pointer;padding:8px 12px;display:flex;flex-wrap:wrap;gap:4px 14px;align-items:baseline;list-style:none}
.cks-log details.cks-sync>summary::-webkit-details-marker{display:none}
.cks-log details.cks-sync>summary:before{content:"▸";color:#787c82}
.cks-log details.cks-sync[open]>summary:before{content:"▾"}
.cks-log .cks-when{font-weight:600;min-width:9.5em}
.cks-log .cks-who{color:#50575e;min-width:6em}
.cks-log .cks-what{flex:1}
.cks-log .cks-bad{color:#b32d2e}
.cks-log .cks-off{color:#8c8f94}
.cks-log table{border:0;border-top:1px solid #dcdcde}
.cks-log pre{white-space:pre-wrap;max-height:24em;overflow:auto;margin:4px 0 0;font-size:12px}
.cks-log .cks-missing{margin:0 0 12px;padding:8px 12px;background:#fcf9e8;border-left:4px solid #dba617}
</style>';
    echo '<div class="cks-log"><h2>Registro de peticiones</h2><p>';
    echo codex_kosync_log_active() ? 'Activo hasta el '.esc_html(wp_date('j \d\e F, H:i', $until)).'.' : 'Desactivado.';
    echo ' Guarda las últimas '.CODEX_KOSYNC_LOG_MAX.' peticiones, agrupadas por sincronización. Nunca guarda la contraseña ni la clave.</p>';
    echo '<form method="post" style="display:inline">';
    wp_nonce_field('codex_kosync_lab');
    echo codex_kosync_log_active()
        ? '<button class="button" name="lab_action" value="log_off">Desactivar</button> '
        : '<button class="button" name="lab_action" value="log_on">Activar 7 días</button> ';
    echo '<button class="button" name="lab_action" value="log_clear">Vaciar</button></form> ';
    echo '<a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=codex_kosync_log_download'), 'codex_kosync_log_download')).'">Descargar JSON</a>';

    if (!$log) { echo '<p>Sin peticiones todavía.</p></div>'; return; }

    // Routes the reader still asks for and Codex Sync does not answer: one that answered later is left out.
    $missing = []; $last = [];
    foreach (array_reverse($groups) as $entries) foreach ($entries as $e) {
        $key = ($e['method'] ?? '').' '.preg_replace('~/[a-f0-9]{32}$~', '/{documento}', substr((string)($e['route'] ?? ''), strlen('/codex-sync/kosync')));
        $last[$key] = (int)($e['status'] ?? 0);
        if (codex_kosync_log_unused((string)($e['method'] ?? ''), substr((string)($e['route'] ?? ''), strlen('/codex-sync/kosync')), $last[$key])) continue;
        if ($last[$key] === 404) $missing[$key] = ($missing[$key] ?? 0) + 1;
    }
    $missing = array_filter($missing, fn($n, $key) => $last[$key] === 404 && !codex_kosync_log_route_exists($key), ARRAY_FILTER_USE_BOTH);
    if ($missing) {
        arsort($missing);
        $items = [];
        foreach ($missing as $route => $n) $items[] = '<code>'.esc_html($route).'</code> ×'.(int)$n;
        echo '<p class="cks-missing" style="margin-top:12px"><strong>El lector pide y Codex Sync no tiene:</strong> '.implode(', ', $items).'</p>';
    } else {
        echo '<p></p>';
    }

    foreach ($shown as $index => $entries) {
        [$parts, $failed, $unused] = codex_kosync_log_summary($entries);
        $start = (int)$entries[0]['time'];
        $what = $parts ? implode(' · ', array_map('esc_html', $parts)) : count($entries).' peticiones';
        $bad = $failed ? ' <span class="cks-bad">· '.count($failed).(count($failed) === 1 ? ' fallo' : ' fallos').'</span>' : '';
        if ($unused) $bad .= ' <span class="cks-off">· '.$unused.' sin uso</span>';
        if (array_filter($entries, fn($e) => empty($e['https']))) $bad .= ' <strong class="cks-bad">· sin HTTPS</strong>';
        echo '<details class="cks-sync"'.($index === 0 ? ' open' : '').'><summary>';
        echo '<span class="cks-when">'.esc_html(wp_date('j M, H:i', $start)).'</span>';
        echo '<span class="cks-who">'.esc_html(codex_kosync_log_device($entries)).'</span>';
        echo '<span class="cks-what">'.$what.$bad.'</span>';
        echo '<span class="cks-who">'.count($entries).' pet.</span></summary>';
        echo '<table class="widefat striped"><tbody>';
        foreach ($entries as $e) {
            $status = (int)($e['status'] ?? 0);
            $path = substr((string)($e['route'] ?? ''), strlen('/codex-sync/kosync'));
            $detail = array_filter(['Cuerpo' => $e['body'] ?? null, 'Respuesta' => $e['response'] ?? null, 'Parámetros' => $e['query'] ?? [], 'Cabeceras' => $e['headers'] ?? []]);
            foreach (['Cuerpo', 'Respuesta'] as $k) {
                if (isset($detail[$k]) && is_string($detail[$k]) && is_array($json = json_decode($detail[$k], true))) $detail[$k] = $json;
            }
            echo '<tr><td style="width:5em">'.esc_html(wp_date('H:i:s', (int)$e['time'])).'</td>';
            echo '<td><code>'.esc_html(($e['method'] ?? '').' '.($path !== '' ? $path : '/')).'</code>';
            echo '<details><summary>Detalle</summary><pre>'.esc_html(wp_json_encode($detail, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)).'</pre></details></td>';
            if (codex_kosync_log_unused((string)($e['method'] ?? ''), $path, $status)) echo '<td style="width:7em" class="cks-off">'.$status.' · sin uso</td></tr>';
            else echo '<td style="width:7em"'.($status >= 400 ? ' class="cks-bad"' : '').'>'.$status.'</td></tr>';
        }
        echo '</tbody></table></details>';
    }
    if (!$show_all && count($groups) > count($shown)) {
        echo '<p><a href="'.esc_url(add_query_arg('registro', 'todo')).'">Ver las '.count($groups).' sincronizaciones</a></p>';
    } elseif ($show_all && count($groups) > 8) {
        echo '<p><a href="'.esc_url(remove_query_arg('registro')).'">Ver solo las últimas</a></p>';
    }
    echo '</div>';
}
