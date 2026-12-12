<?php
require __DIR__.'/../wordpress/codex-sync/includes/session.php';
$count = 0;
function check($ok,$label) { global $count; $count++; if (!$ok) throw new Exception($label); }
function rejects($fn,$label) { try { $fn(); } catch (InvalidArgumentException $e) { check(true,$label); return; } check(false,$label); }
$base = ['doc'=>str_repeat('a',32),'start'=>1760000000,'secs'=>120,'from'=>1500,'to'=>1600,'title'=>'Materia oscura','path'=>'/Books/Materia.epub'];
$s = codex_sync_normalize($base,1800000000);
check($s['to'] === 1600 && $s['seconds'] === 120,'real history schema');
$event = ['e'=>'reader.session','vars'=>['document'=>$base['doc'],'start_time'=>'1760000000','end_time'=>'1760000120','duration_seconds'=>'120','start_progress_bp'=>'1500','end_progress_bp'=>'1600','progress_scale'=>'10000','book'=>'/renamed.epub']];
check(codex_sync_normalize($event,1800000000)['hash'] === $s['hash'],'history/event replay equivalence');
foreach (['secs'=>-1,'from'=>10001,'to'=>1499,'doc'=>'../bad','start'=>1800000500,'title'=>['invalid'],'path'=>"a\0b"] as $key=>$value) rejects(fn()=>codex_sync_normalize(array_replace($base,[$key=>$value]),1800000000),$key);
foreach ([true,1.5,'1e2','-1',' 10','01',null] as $v) rejects(fn()=>codex_sync_integer($v,0,10000),'strict integer');
$bad=$event; $bad['vars']['end_time']='1760000130'; rejects(fn()=>codex_sync_normalize($bad,1800000000),'compact end');
check(codex_sync_source('xteink-x4-pro')==='xteink-x4-pro','device identity');
foreach (['','A','../../','with spaces',str_repeat('x',41)] as $v) rejects(fn()=>codex_sync_source($v),'invalid source');
check(codex_sync_normalize(array_replace($base,['title'=>'Renamed']),1800000000)['hash']===$s['hash'],'rename stable');
echo "$count normalization checks passed\n";
