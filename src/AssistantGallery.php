<?php
declare(strict_types=1);

/** A media layer alone does not establish that a graphic is ready for publication. */
function assistant_gallery_design_ready(array $entry):bool {
    return empty($entry['pending'])&&(int)($entry['quality_errors']??1)===0&&(int)($entry['quality_score']??0)>=70;
}

/**
 * A content idea and its design alternatives are not separate editorial ideas.
 * Group only graphic proposals; independent production items and drafts are
 * preserved. Input must already be scoped to the requesting tenant.
 */
function assistant_gallery_ideas(array $entries,string $format='all',int $limit=12): array {
    $groups=[];
    foreach($entries as $entry){
        if($format!=='all' && $entry['kind']!==$format)continue;
        if($entry['source']==='design'){
            $headline=mb_strtolower(trim((string)$entry['title']),'UTF-8');
            $headline=preg_replace('/[^\p{L}\p{N}]+/u',' ',$headline)??$headline;
            $headline=trim($headline);
            $body=trim(mb_strtolower((string)($entry['editorial_body']??''),'UTF-8'));
            $body=trim(preg_replace('/\s+/u',' ',$body)??$body);
            $key='design:'.$entry['brand_id'].':'.$entry['kind'].':'.($headline!==''?$headline:'brief-'.$entry['brief_id']).':'.hash('sha256',$body);
        }else $key=$entry['source'].':'.$entry['id'];
        $groups[$key][]=$entry;
    }
    $out=[];
    foreach($groups as $group){
        usort($group,static function(array $a,array $b):int{
            // Prefer a complete, reviewed design over empty slots; then an
            // already selected draft, then measured visual quality.
            $ready=static fn(array $e):int => (empty($e['pending'])&&empty($e['quality_errors']))?1:0;
            return ($ready($b)<=>$ready($a))
                ?:((int)!empty($b['publication'])<=>(int)!empty($a['publication']))
                ?:((int)($b['quality_score']??0)<=>(int)($a['quality_score']??0))
                ?:strcmp($b['updated'],$a['updated'])
                ?:($b['id']<=>$a['id']);
        });
        $entry=$group[0];
        $entry['variant_count']=0;
        if($entry['source']==='design'){
            $entry['variant_count']=count(array_filter($group,static fn($e)=>$e['brief_id']===$entry['brief_id']));
        }
        // The most recent variant determines where the editorial idea appears,
        // not which visual alternative is shown.
        $entry['idea_updated']=max(array_column($group,'updated'));
        $out[]=$entry;
    }
    usort($out,static fn($a,$b)=>strcmp($b['idea_updated'],$a['idea_updated'])?:($b['id']<=>$a['id']));
    return array_slice($out,0,max(0,$limit));
}

/** Return a mixed editorial selection without allowing one format to crowd out all others. */
function assistant_gallery_mixed(array $ideas,int $limit=12): array {
    $buckets=array_fill_keys(['post','reel','story','carousel'],[]);
    foreach($ideas as $idea)if(isset($buckets[$idea['kind']]))$buckets[$idea['kind']][]=$idea;
    $result=[];$offset=0;
    while(count($result)<$limit){
        $added=false;
        foreach($buckets as $bucket){
            if(isset($bucket[$offset])){$result[]=$bucket[$offset];$added=true;}
            if(count($result)>=$limit)break;
        }
        if(!$added)break;
        $offset++;
    }
    return $result;
}

/** One visual idea per automatic gallery selection. Manual work is never hidden.
 * Format filters can still retrieve an alternative crop. No record is deleted. */
function assistant_gallery_distinct_media(array $entries):array {
 $chosen=[];$positions=[];$seen=[];
 foreach($entries as $entry){
  if(empty($entry['automatic'])||empty($entry['visual_identity'])||!empty($entry['publication'])){$chosen[]=$entry;continue;}
  $key=(int)$entry['brand_id'].':'.$entry['visual_identity'];
  $quality=(int)($entry['editorial_revision']??0)*10+(empty($entry['visual_hook'])?1:0);
  if(!isset($positions[$key])){$positions[$key]=count($chosen);$seen[$key]=$quality;$chosen[]=$entry;}
  elseif($quality>$seen[$key]){$chosen[$positions[$key]]=$entry;$seen[$key]=$quality;}
 }
 return $chosen;
}

/** Fill each page while preserving balanced discovery when formats exist.
 * Ordering is deterministic; a sparse format never creates empty slots. */
/** Entries of brands the current user may not use are never listed (per-brand permissions). */
function assistant_gallery_visible(array $entries):array {
 if(!function_exists('brand_access_allows')||($GLOBALS['__brand_access']??null)===null)return $entries;
 return array_values(array_filter($entries,static fn($e)=>(int)($e['brand_id']??0)===0||brand_access_allows((int)$e['brand_id'])));
}
function assistant_gallery_page(array $entries,string $format,int $page=1):array {
 $page=max(1,$page);$entries=assistant_gallery_visible($entries);
 if($format!=='all')return array_slice(array_values(array_filter($entries,fn($e)=>$e['kind']===$format)),($page-1)*16,16);
 $buckets=array_fill_keys(['story','reel','post','carousel'],[]);
 foreach($entries as $e)if(isset($buckets[$e['kind']]))$buckets[$e['kind']][]=$e;
 $out=[];$offset=($page-1)*16;$position=0;$max=max(array_map('count',$buckets));
 for($i=0;$i<$max;$i++)foreach($buckets as $bucket)if(isset($bucket[$i])){
  if($position++<$offset)continue;$out[]=$bucket[$i];if(count($out)===16)return $out;
 }
 return $out;
}
function assistant_gallery_page_count(array $entries,string $format):int {
 $entries=assistant_gallery_visible($entries);
 $kinds=$format==='all'?['story','reel','post','carousel']:[$format];
 return max(1,(int)ceil(count(array_filter($entries,fn($e)=>in_array($e['kind'],$kinds,true)))/16));
}
