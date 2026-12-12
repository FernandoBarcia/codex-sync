<?php
defined('ABSPATH') || exit;
if (!defined('CODEX_KOSYNC_LAB') || CODEX_KOSYNC_LAB !== true) return;
/**
 * Explicit mapping only; never match by title or create books automatically.
 * Returns null for unmapped or unavailable progress.
 */
function codex_kosync_lab_book_progress(int $book_id): ?array {
    if ($book_id <= 0 || get_post_type($book_id) !== 'fb_book') return null;
    $map=get_option('codex_kosync_lab_book_map',[]);
    if (!is_array($map)) return null;
    $doc=$map[$book_id]??null;
    if (!is_string($doc)||!preg_match('/^[a-f0-9]{32}$/D',$doc)) return null;
    $p=get_option('codex_kosync_lab_p_'.$doc);
    if (!is_array($p)||($p['document']??null)!==$doc||!isset($p['percentage'],$p['timestamp'])) return null;
    if (!is_numeric($p['percentage'])||$p['percentage']<0||$p['percentage']>1) return null;
    return ['book_id'=>$book_id,'document'=>$doc,'percentage'=>round(100*(float)$p['percentage'],2),'updated_at'=>(int)$p['timestamp']];
}
/** Administrator-only mapping, with one book per document. */
function codex_kosync_lab_link_book(int $book_id,string $doc): bool {
    if (!current_user_can('manage_options')||!current_user_can('edit_post',$book_id)||get_post_type($book_id)!=='fb_book'||!preg_match('/^[a-f0-9]{32}$/D',$doc)) return false;
    $map=get_option('codex_kosync_lab_book_map',[]);
    if (!is_array($map)) return false;
    foreach($map as $id=>$existing) if ((int)$id!==$book_id && $existing===$doc) return false;
    $map[$book_id]=$doc;
    return update_option('codex_kosync_lab_book_map',$map,false)||get_option('codex_kosync_lab_book_map')===$map;
}
