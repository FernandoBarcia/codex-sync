<?php
/** Pure normalization shared by the REST receiver and offline importer. */
function codex_sync_integer($value, $min, $max) {
    if (is_string($value) && preg_match('/^(0|[1-9][0-9]{0,11})$/D', $value)) $value = (int) $value;
    if (!is_int($value) || $value < $min || $value > $max) throw new InvalidArgumentException('Valor entero fuera de rango.');
    return $value;
}
function codex_sync_normalize($row, $now = null) {
    if (!is_array($row)) throw new InvalidArgumentException('Se esperaba un objeto JSON.');
    if (isset($row['e'])) {
        if ($row['e'] !== 'reader.session' || !isset($row['vars']) || !is_array($row['vars'])) throw new InvalidArgumentException('Evento no compatible.');
        $row = $row['vars'];
    }
    $history = array_key_exists('doc', $row);
    $keys = $history ? ['doc','start','secs','from','to'] : ['document','start_time','duration_seconds','start_progress_bp','end_progress_bp'];
    foreach ($keys as $key) if (!array_key_exists($key, $row)) throw new InvalidArgumentException('Falta el campo ' . $key . '.');
    $document = $row[$keys[0]];
    if (!is_string($document) || !preg_match('/^[a-f0-9]{32}$/D', $document)) throw new InvalidArgumentException('Identificador de libro no válido.');
    $start = codex_sync_integer($row[$keys[1]], 946684800, ($now ?? time()) + 300);
    $seconds = codex_sync_integer($row[$keys[2]], 10, 604800);
    $from = codex_sync_integer($row[$keys[3]], 0, 10000);
    $to = codex_sync_integer($row[$keys[4]], $from, 10000);
    if (!$history) {
        if (isset($row['progress_scale']) && codex_sync_integer($row['progress_scale'],10000,10000) !== 10000) throw new InvalidArgumentException('Escala incorrecta.');
        if (isset($row['end_time']) && codex_sync_integer($row['end_time'],0,999999999999) !== $start + $seconds) throw new InvalidArgumentException('Final de sesión incoherente.');
    }
    $path = $row[$history ? 'path' : 'book'] ?? '';
    $title = $row['title'] ?? '';
    foreach ([$path, $title] as $text) {
        if (!is_string($text) || strlen($text) > 1024 || preg_match('/[\x00-\x1f\x7f]/', $text)) throw new InvalidArgumentException('Texto no válido.');
    }
    if ($title === '') $title = $path === '' ? $document : basename($path);
    // Metadata can change after a rename. Only measured values define a replay.
    $hash = hash('sha256', implode(':', [$document, $start, $seconds, $from, $to]));
    return compact('document','start','seconds','from','to','path','title','hash');
}
function codex_sync_source($value) {
    if (!is_string($value) || !preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/D', $value)) throw new InvalidArgumentException('Usa un nombre de lector de 1–40 caracteres: minúsculas, números, guion o guion bajo.');
    return $value;
}
