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
    // fraction keeps the reader's value untouched (0-1); percentage stays rounded for the admin screens.
    return ['book_id'=>$book_id,'document'=>$doc,'percentage'=>round(100*(float)$p['percentage'],2),'fraction'=>(float)$p['percentage'],'updated_at'=>(int)$p['timestamp']];
}

/** The book linked to a document, or 0. */
function codex_sync_book_for_document(string $doc): int {
    $map=get_option('codex_kosync_lab_book_map',[]);
    if(!is_array($map)||!preg_match('/^[a-f0-9]{32}$/D',$doc)) return 0;
    $id=array_search($doc,$map,true);
    return $id===false?0:(int)$id;
}

/**
 * Progress of every linked book the current user may edit, keyed by book ID: one entry per book, never per document.
 * Books without a valid progress record are left out, so callers can tell «not linked» from «0 %».
 */
function codex_sync_linked_progress(): array {
    $map=get_option('codex_kosync_lab_book_map',[]);
    if(!is_array($map)) return [];
    $out=[];
    foreach($map as $id=>$doc){
        $id=(int)$id;
        if($id<=0||!current_user_can('edit_post',$id)||get_post_status($id)==='trash') continue;
        $p=codex_kosync_lab_book_progress($id);
        if($p) $out[$id]=$p;
    }
    ksort($out);
    return $out;
}
/** Administrator-only mapping, with one book per document. */
function codex_kosync_lab_link_book(int $book_id,string $doc): bool {
    if (!current_user_can('manage_options')||!current_user_can('edit_post',$book_id)||get_post_type($book_id)!=='fb_book'||!preg_match('/^[a-f0-9]{32}$/D',$doc)) return false;
    $map=get_option('codex_kosync_lab_book_map',[]);
    if (!is_array($map)) return false;
    foreach($map as $id=>$existing) if ((int)$id!==$book_id && $existing===$doc) return false;
    if(isset($map[$book_id]) && $map[$book_id]!==$doc) return false;
    if(!is_array(get_option('codex_kosync_lab_p_'.$doc))) return false;
    $new=$map;$new[$book_id]=$doc;
    if(!codex_sync_save_map($map,$new)) return false;
    delete_option('codex_sync_unlinked_'.$doc);
    return true;
}

/** Lab-only totals, scoped to native history; no merging with imported history. */
function codex_kosync_lab_book_stats(int $book_id): ?array {
    if($book_id<=0||get_post_type($book_id)!=='fb_book') return null;
    $map=get_option('codex_kosync_lab_book_map',[]);
    $doc=is_array($map)?($map[$book_id]??null):null;
    if(!is_string($doc)||!preg_match('/^[a-f0-9]{32}$/D',$doc)) return null;
    global $wpdb;
    $prefix='codex_kosync_lab_s_';
    $cursor=0;$count=0;$seconds=0;$last=null;
    do {
        $rows=$wpdb->get_results($wpdb->prepare("SELECT option_id,option_value FROM {$wpdb->options} WHERE option_id>%d AND option_name LIKE %s ORDER BY option_id LIMIT 250",$cursor,$wpdb->esc_like($prefix).'%'));
        if(!is_array($rows)) return null;
        foreach($rows as $row){
            $cursor=(int)$row->option_id;
            $s=maybe_unserialize($row->option_value);
            if(!is_array($s)||($s['document']??null)!==$doc||!isset($s['seconds'],$s['end'])) continue;
            $count++;$seconds+=(int)$s['seconds'];$last=max($last??0,(int)$s['end']);
        }
    }while(count($rows)===250);
    return ['sessions'=>$count,'seconds'=>$seconds,'last_read_at'=>$last];
}

/** Exact normalized title suggestions only; never writes links. */
function codex_kosync_lab_title_candidates(string $document): array {
    if(!preg_match('/^[a-f0-9]{32}$/D',$document)) return [];
    $p=get_option('codex_kosync_lab_p_'.$document,[]);
    $title=$p['metadata']['title']??'';
    if(!is_string($title)||trim($title)==='') return [];
    $normalize=static function($s){
        $s=remove_accents(trim($s));
        return strtolower(preg_replace('/\s+/u',' ',$s)??$s);
    };
    $query=new WP_Query(['post_type'=>'fb_book','post_status'=>['publish','private','draft'],'title'=>$title,'posts_per_page'=>50,'no_found_rows'=>true]);
    $ids=[];
    $author=$p['metadata']['authors']??'';
    foreach($query->posts as $book){
        if(!current_user_can('edit_post',$book->ID)||$normalize($book->post_title)!==$normalize($title)) continue;
        $stored=(string)get_post_meta($book->ID,'_fb_book_author',true);
        if(is_string($author)&&trim($author)!==''&&trim($stored)!==''&&$normalize($author)!==$normalize($stored)) continue;
        $ids[]=(int)$book->ID;
    }
    return $ids;
}

/** ISBN matches take priority; never link automatically. */
function codex_kosync_lab_isbn_candidates(string $document): array {
    if(!preg_match('/^[a-f0-9]{32}$/D',$document)) return [];
    $p=get_option('codex_kosync_lab_p_'.$document,[]);
    $isbn=$p['metadata']['isbn']??'';
    if(!is_string($isbn)) return [];
    $isbn=strtoupper(preg_replace('/[^0-9Xx]/','',$isbn));
    $variants=codex_kosync_lab_isbn_variants($isbn);
    if(!$variants) return [];
    $ids=get_posts(['post_type'=>'fb_book','post_status'=>['publish','private','draft'],'fields'=>'ids','numberposts'=>50,'meta_query'=>[['key'=>'_fb_book_isbn','value'=>$variants,'compare'=>'IN']]]);
    return array_values(array_map('intval',array_filter($ids,static function($id){return current_user_can('edit_post',$id);})));
}

function codex_kosync_lab_isbn_variants(string $isbn): array {
    if(preg_match('/^[0-9]{9}[0-9X]$/D',$isbn)){
        $sum=0;for($i=0;$i<10;$i++) $sum+=(10-$i)*($isbn[$i]==='X'?10:(int)$isbn[$i]);
        if($sum%11!==0) return [];
        $base='978'.substr($isbn,0,9);
    }elseif(preg_match('/^[0-9]{13}$/D',$isbn)){
        $base=substr($isbn,0,12);
    }else return [];
    $sum=0;for($i=0;$i<12;$i++) $sum+=(int)$base[$i]*($i%2?3:1);
    $full=$base.((10-$sum%10)%10);
    if(strlen($isbn)===13 && $isbn!==$full) return [];
    $out=[$full];
    if(substr($full,0,3)==='978'){
        $short=substr($full,3,9);$sum=0;
        for($i=0;$i<9;$i++) $sum+=(10-$i)*(int)$short[$i];
        $digit=(11-$sum%11)%11;
        $out[]=$short.($digit===10?'X':(string)$digit);
    }
    return $out;
}

function codex_kosync_lab_unlink_book(int $book_id): bool {
    if(!current_user_can('manage_options')||!current_user_can('edit_post',$book_id)) return false;
    $map=get_option('codex_kosync_lab_book_map',[]);
    if(!is_array($map)||!isset($map[$book_id])) return false;
    update_option('codex_sync_unlinked_'.$map[$book_id],true,false);
    $new=$map;unset($new[$book_id]);
    return codex_sync_save_map($map,$new);
}

function codex_sync_duration(int $seconds): string {
 $seconds=max(0,$seconds); return sprintf('%dh %02dm %02ds',intdiv($seconds,3600),intdiv($seconds%3600,60),$seconds%60);
}
add_action('add_meta_boxes_fb_book',function(){
 add_meta_box('codex-sync-reading','Codex Sync · Xteink',function($post){
  if(!current_user_can('edit_post',$post->ID)) return;
  $p=codex_kosync_lab_book_progress((int)$post->ID); $stats=codex_kosync_lab_book_stats((int)$post->ID);
  if(!$p){echo '<p>Sin documento vinculado.</p>';return;}
  echo '<p><strong>'.esc_html(number_format_i18n($p['percentage'],2)).' %</strong></p><progress max="100" value="'.esc_attr($p['percentage']).'" style="width:100%"></progress>';
  if($stats) echo '<p>'.esc_html(codex_sync_duration($stats['seconds']).' · '.$stats['sessions'].' sesiones').'</p>';
 },'fb_book','side');
});

/** Match only unambiguous metadata, never create books or replace links. */
function codex_sync_auto_link(string $doc): bool {
    if(!get_option('codex_sync_auto_link_enabled',true)||!preg_match('/^[a-f0-9]{32}$/D',$doc)||get_option('codex_sync_unlinked_'.$doc,false)) return false;
    $map=get_option('codex_kosync_lab_book_map',[]);
    if(!is_array($map)||in_array($doc,$map,true)) return false;
    $p=get_option('codex_kosync_lab_p_'.$doc,[]);
    $m=$p['metadata']??[];
    $isbn=codex_kosync_lab_isbn_variants(strtoupper(preg_replace('/[^0-9Xx]/','',(string)($m['isbn']??''))));
    $title=codex_sync_title_key($m['title']??''); $authors=codex_sync_author_keys($m['authors']??'');
    if(!$isbn && (!$title||!$authors)) return false;
    $isbn_ids=[];$title_ids=[];
    $ids=get_posts(['post_type'=>'fb_book','post_status'=>['publish','private','draft'],'fields'=>'ids','numberposts'=>-1,'suppress_filters'=>true]);
    update_meta_cache('post',$ids);
    foreach($ids as $id){
        $stored=codex_kosync_lab_isbn_variants(strtoupper(preg_replace('/[^0-9Xx]/','',(string)get_post_meta($id,'_fb_book_isbn',true))));
        if($isbn && array_intersect($isbn,$stored)) $isbn_ids[]=(int)$id;
        // Title and author, whatever the ISBN: the EPUB usually carries the ebook's, the library the paper edition's
        // (Fernando, 13 dec 2026: Las mentiras de Locke Lamora). Two books with that title and author link neither.
        if($title && $authors && codex_sync_title_key(get_post_field('post_title',$id,'raw'))===$title && array_intersect($authors,codex_sync_author_keys(get_post_meta($id,'_fb_book_author',true)))) $title_ids[]=(int)$id;
    }
    $matches=$isbn_ids?:$title_ids;
    if(count($matches)!==1||isset($map[$matches[0]])) return false;
    $new=$map;$new[$matches[0]]=$doc;
    return codex_sync_save_map($map,$new);
}

/** A title as two are compared: no accents, capitals or extra spaces, nor the shop's «(Spanish Edition)». */
function codex_sync_title_key($title): string {
    $title=trim((string)$title);
    $title=preg_replace('/\s*[\(\[][^\)\]]*(edition|edición|edicion|ebook|e-book|epub)[^\)\]]*[\)\]]\s*$/iu','',$title)??$title;
    return strtolower(remove_accents(trim(preg_replace('/\s+/u',' ',$title)??$title)));
}

/** The ways an author may be written: «Scott Lynch» and «Lynch, Scott» are the same. */
function codex_sync_author_keys($author): array {
    $key=static fn($s)=>strtolower(remove_accents(trim(preg_replace('/\s+/u',' ',(string)$s)??'')));
    $author=trim((string)$author);
    if($author==='') return [];
    $keys=[$key($author)];
    if(substr_count($author,',')===1){
        [$last,$first]=array_map('trim',explode(',',$author));
        if($last!==''&&$first!=='') $keys[]=$key($first.' '.$last);
    }
    return array_values(array_unique($keys));
}

/** Shared compare-and-swap for all mapping writers. */
function codex_sync_save_map(array $map,array $new): bool {
    if($map===$new) return true;
    global $wpdb;
    $name='codex_kosync_lab_book_map';
    if(get_option($name,false)===false) return !$map && add_option($name,$new,'',false);
    $ok=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s",maybe_serialize($new),$name,maybe_serialize($map)));
    wp_cache_delete($name,'options');wp_cache_delete('alloptions','options');
    return $ok===1;
}
