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
    unset($map[$book_id]);
    return update_option('codex_kosync_lab_book_map',$map,false);
}
