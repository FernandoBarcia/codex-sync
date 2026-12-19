<?php
/** Experimental native protocol validators. No network routes registered. */
function codex_kosync_document($v): string {
    if (!is_string($v) || !preg_match('/^[a-f0-9]{32}$/D', $v)) throw new InvalidArgumentException('document');
    return $v;
}
function codex_kosync_text($v, $max): string {
    if (!is_string($v) || $v === '' || strlen($v) > $max || preg_match('/[\x00-\x1f\x7f]/', $v)) throw new InvalidArgumentException('text');
    return $v;
}
function codex_kosync_progress(array $p): array {
    $document = codex_kosync_document($p['document'] ?? null);
    $device = codex_kosync_text($p['device'] ?? null,128);
    $device_id = codex_kosync_text($p['device_id'] ?? $device,128);
    $progress = codex_kosync_text($p['progress'] ?? null,4096);
    $percentage = $p['percentage'] ?? null;
    if ((!is_int($percentage) && !is_float($percentage)) || !is_finite((float)$percentage) || $percentage < 0 || $percentage > 1) throw new InvalidArgumentException('percentage');
    $result=compact('document','device','device_id','progress','percentage');
    $metadata=[];
    if(is_array($p['metadata']??null)){
        foreach(['filename'=>512,'title'=>512,'authors'=>512,'isbn'=>32,'series'=>512] as $field=>$limit){
            try{$metadata[$field]=codex_kosync_text($p['metadata'][$field]??null,$limit);}
            catch(InvalidArgumentException $e){/* Optional metadata must not block progress. */}
        }
        // CrossPoint sends the EPUB's place in its series as a float (calibre:series_index); 0.2.5 keeps it.
        $index=$p['metadata']['series_index']??null;
        if((is_int($index)||is_float($index))&&is_finite((float)$index)&&$index>0&&$index<=10000) $metadata['series_index']=(float)$index;
    }
    if($metadata) $result['metadata']=$metadata;
    return $result;
}
function codex_kosync_history_item(array $p, int $now): array {
    $document = codex_kosync_document($p['document'] ?? null);
    $session_id = $p['session_id'] ?? null;
    if (!is_string($session_id) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$session_id)) throw new InvalidArgumentException('session_id');
    foreach (['started_at','ended_at','seconds','utc_offset_minutes'] as $k) if (!isset($p[$k]) || !is_int($p[$k])) throw new InvalidArgumentException($k);
    $start=$p['started_at']; $end=$p['ended_at']; $seconds=$p['seconds']; $offset=$p['utc_offset_minutes'];
    if ($start < 946684800 || $end > $now || $end <= $start || $end-$start > 604800 || $seconds < 10 || $seconds > $end-$start || abs($offset)>840) throw new InvalidArgumentException('session range');
    // No progress fields: unknown is not zero. Keep separate from detailed events.
    return compact('document','session_id','start','end','seconds','offset');
}

/** CrossPoint Sync's optional `position` (CompactPosition). Unknown or invalid fields are dropped; never blocks progress. */
function codex_kosync_position($p): ?array {
    if (!is_array($p)) return null;
    $out=[];
    $ints=['pctQ'=>1000000,'spine'=>65535,'page'=>65535,'pages'=>65535,'para'=>65535,'li'=>65535];
    foreach ($ints as $k=>$max) if (isset($p[$k]) && is_int($p[$k]) && $p[$k]>=0 && $p[$k]<=$max) $out[$k]=$p[$k];
    foreach (['anchor'=>48,'xpath'=>4096] as $k=>$max) {
        try { if (isset($p[$k])) $out[$k]=codex_kosync_text($p[$k],$max); } catch (InvalidArgumentException $e) {}
    }
    return isset($out['pctQ']) ? $out : null;
}

