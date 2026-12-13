<?php
require __DIR__.'/contract.php';
function check($ok) { if (!$ok) throw new RuntimeException('Assertion failed'); }
function rejects($fn) { try { $fn(); } catch (InvalidArgumentException $e) { return; } throw new RuntimeException('Expected rejection'); }
$d=str_repeat('a',32);
$p=['document'=>$d,'device'=>'CrossPoint','device_id'=>'x4','progress'=>'/body/1','percentage'=>0.42];
check(codex_kosync_progress($p)['percentage']===0.42);
rejects(fn()=>codex_kosync_progress(array_replace($p,['percentage'=>1.01])));
rejects(fn()=>codex_kosync_progress(array_replace($p,['document'=>'invalid'])));
$s=['document'=>$d,'session_id'=>'session_1','started_at'=>1609502400,'ended_at'=>1609503000,'seconds'=>500,'utc_offset_minutes'=>60];
$r=codex_kosync_history_item($s,1609503100);
check($r['seconds']===500 && !isset($r['from']));
rejects(fn()=>codex_kosync_history_item(array_replace($s,['seconds'=>601]),1609503100));
rejects(fn()=>codex_kosync_history_item($s,1609502999));
$m=codex_kosync_progress($p+['metadata'=>['title'=>'Mort','authors'=>'Terry Pratchett','series'=>'Mundodisco','series_index'=>4,'asin'=>'x']])['metadata'];
check($m['series']==='Mundodisco' && $m['series_index']===4.0 && !isset($m['asin']));
check(!isset(codex_kosync_progress($p+['metadata'=>['title'=>'Mort','series_index'=>-1]])['metadata']['series_index']));
echo "OK\n";
