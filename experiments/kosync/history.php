<?php
defined('ABSPATH') || exit;
/** Read-only history, with periods based on session end in WordPress timezone. */
function codex_sync_history_panel(): void {
 if (!current_user_can('manage_options')) return;
 global $wpdb;
 $map=get_option('codex_kosync_lab_book_map',[]);
 $titles=[]; foreach(is_array($map)?$map:[] as $id=>$doc) if(current_user_can('edit_post',(int)$id)) $titles[$doc]=get_the_title((int)$id);
 $now=new DateTimeImmutable('now',wp_timezone());
 $bounds=[$now->setTime(0,0)->getTimestamp(),$now->modify('monday this week')->setTime(0,0)->getTimestamp(),$now->modify('first day of this month')->setTime(0,0)->getTimestamp(),$now->setDate((int)$now->format('Y'),1,1)->setTime(0,0)->getTimestamp()];
 $totals=[0,0,0,0]; $counts=[0,0,0,0]; $recent=[];$cursor=0;
 do {
  $rows=$wpdb->get_results($wpdb->prepare("SELECT option_id,option_value FROM {$wpdb->options} WHERE option_id>%d AND option_name LIKE %s ORDER BY option_id LIMIT 250",$cursor,$wpdb->esc_like('codex_kosync_lab_s_').'%'));
  if(!is_array($rows)||$wpdb->last_error){echo '<p>No se pudo consultar el historial.</p>';return;}
  foreach($rows as $row){
   $cursor=(int)$row->option_id;$s=maybe_unserialize($row->option_value);
   if(!is_array($s)||!isset($s['document'],$s['start'],$s['end'],$s['seconds'])||!is_string($s['document'])||!is_numeric($s['seconds'])||!is_numeric($s['end'])) continue;
   $end=(int)$s['end'];$seconds=(int)$s['seconds'];if($seconds<10||$end>$now->getTimestamp())continue;
   foreach($bounds as $i=>$bound) if($end>=$bound){$totals[$i]+=$seconds;$counts[$i]++;}
   $recent[]=$s; if(count($recent)>=200){usort($recent,static function($a,$b){return $b['end']<=>$a['end'];});$recent=array_slice($recent,0,100);}
  }
 }while(count($rows)===250);
 usort($recent,static function($a,$b){return $b['end']<=>$a['end'];});
 echo '<h2>Actividad de lectura</h2><p>Sesiones recibidas, vinculadas o no. Cada sesión se atribuye al periodo en que termina, según la zona horaria de WordPress.</p><table class="widefat striped"><thead><tr><th>Periodo</th><th>Tiempo</th><th>Sesiones</th></tr></thead><tbody>';
 foreach(['Hoy','Esta semana','Este mes','Este año'] as $i=>$label) echo '<tr><td>'.esc_html($label).'</td><td>'.esc_html(codex_sync_duration($totals[$i])).'</td><td>'.esc_html((string)$counts[$i]).'</td></tr>';
 echo '</tbody></table><h2>Últimas 100 sesiones</h2><table class="widefat striped"><thead><tr><th>Libro / documento</th><th>Inicio</th><th>Fin</th><th>Tiempo activo</th></tr></thead><tbody>';
 foreach(array_slice($recent,0,100) as $s){$doc=$s['document'];$p=get_option('codex_kosync_lab_p_'.$doc,[]);$label=$titles[$doc]??($p['metadata']['title']??$doc);echo '<tr><td>'.esc_html($label).'</td><td>'.esc_html(wp_date('d/m/Y H:i:s',(int)$s['start'])).'</td><td>'.esc_html(wp_date('d/m/Y H:i:s',(int)$s['end'])).'</td><td>'.esc_html(codex_sync_duration((int)$s['seconds'])).'</td></tr>';}
 if(!$recent)echo '<tr><td colspan="4">Sin sesiones recibidas.</td></tr>';
 echo '</tbody></table>';
}
