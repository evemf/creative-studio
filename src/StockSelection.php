<?php
declare(strict_types=1);
require_once __DIR__.'/StockMedia.php';
require_once __DIR__.'/VisionReview.php';
require_once __DIR__.'/MediaTools.php';

/**
 * Autonomous selection of external photographs and videos.
 *
 * Search → licence policy → technical fit → ONE visual ranking call over a
 * numbered contact sheet → download → verification → brand library with full
 * provenance (author, licence, licence URL, obligations, restrictions,
 * acquisition date, scores). Free and reusable resources are preferred to any
 * generation: the caller only falls back to an image engine when nothing
 * reaches the quality threshold.
 *
 * Sources whose licence and origin can be verified per file:
 *  - Wikimedia Commons (direct API: per-file licence, author and the
 *    "Restrictions" field: personality rights, trademarks, insignia).
 *  - Openverse, restricted to CC0 files hosted on Wikimedia.
 *  - Pexels and Pixabay when the operator has registered their API keys
 *    (their licences allow commercial use but forbid selling unaltered copies
 *    and implying endorsement: recorded as obligations).
 */

const STOCK_UA = 'EveliaxStudio/1.0 (licensed media search)';

/**
 * Licence policy for AUTOMATIC use in commercial social content.
 * auto=false means the file may still be chosen manually after review.
 */
function stock_license_policy(string $code, string $restrictions = ''): array {
    $code = strtolower(trim($code));
    $p = ['code' => $code, 'auto' => false, 'obligations' => [], 'label' => $code, 'url' => ''];
    if ($code === 'cc0' || $code === 'cc-zero' || $code === 'cc-zero-1.0') $p = ['auto' => true, 'label' => 'CC0 (dominio público)', 'url' => 'https://creativecommons.org/publicdomain/zero/1.0/'] + $p;
    elseif (in_array($code, ['pd','pdm','public domain'], true)) $p = ['auto' => true, 'label' => 'Dominio público', 'url' => 'https://creativecommons.org/publicdomain/mark/1.0/'] + $p;
    elseif (preg_match('/^cc-by-(\d\.\d)$/', $code, $m)) $p = ['auto' => false, 'label' => 'CC BY '.$m[1], 'url' => 'https://creativecommons.org/licenses/by/'.$m[1].'/', 'obligations' => ['Atribución obligatoria: autor, título, licencia y enlace', 'Indicar si se ha modificado']] + $p;
    elseif (preg_match('/^cc-by-sa-(\d\.\d)/', $code, $m)) $p = ['label' => 'CC BY-SA '.$m[1], 'url' => 'https://creativecommons.org/licenses/by-sa/'.$m[1].'/', 'obligations' => ['Atribución obligatoria', 'Compartir igual: las adaptaciones deben publicarse con la misma licencia']] + $p;
    elseif (in_array($code, ['pexels', 'pixabay'], true)) $p = ['auto' => false, 'label' => ucfirst($code).' License', 'url' => STOCK_LICENSES[$code], 'obligations' => ['No vender copias sin modificar', 'No sugerir respaldo de las personas o marcas que aparecen']] + $p;
    else $p['obligations'][] = 'Licencia no admitida para uso automático';
    $restrictions = trim(strip_tags($restrictions));
    if ($restrictions !== '') { $p['auto'] = false; $p['obligations'][] = 'Restricciones adicionales: '.mb_substr($restrictions, 0, 160); }
    return $p;
}

function stock_http_json(string $provider, string $url, array $headers = []): array {
    $raw = stock_http($provider, $url, $headers, 'api', 4 * 1024 * 1024);
    $j = json_decode($raw, true);
    if (!is_array($j)) throw new RuntimeException('Respuesta no válida de '.$provider);
    return $j;
}

/** Remove tracking query strings from Wikimedia URLs. */
function stock_clean_url(string $u): string { return strtok($u, '?') ?: $u; }

/** Wikimedia Commons search with per-file licence metadata. */
function stock_commons_candidates(string $query, string $kind, int $limit = 24, ?callable $http = null): array {
    $url = 'https://commons.wikimedia.org/w/api.php?'.http_build_query(['action' => 'query', 'format' => 'json', 'generator' => 'search', 'gsrnamespace' => 6, 'gsrlimit' => $limit,
        'gsrsearch' => $query.' filetype:'.($kind === 'video' ? 'video' : 'bitmap'), 'prop' => 'imageinfo', 'iiprop' => 'url|size|mime|extmetadata', 'iiurlwidth' => 480,
        'iiextmetadatafilter' => 'LicenseShortName|License|LicenseUrl|Artist|Restrictions|AttributionRequired|ObjectName']);
    $j = $http ? $http('commons', $url) : stock_http_json('commons', $url);
    $out = [];
    foreach ((array)($j['query']['pages'] ?? []) as $p) {
        $ii = $p['imageinfo'][0] ?? null; if (!is_array($ii)) continue;
        $meta = $ii['extmetadata'] ?? [];
        $mime = (string)($ii['mime'] ?? '');
        if ($kind === 'image' && !in_array($mime, ['image/jpeg', 'image/png'], true)) continue;
        if ($kind === 'video' && !in_array($mime, ['video/webm', 'application/ogg', 'video/ogg', 'video/mp4'], true)) continue;
        $media = stock_clean_url((string)($ii['url'] ?? '')); $thumb = stock_clean_url((string)($ii['thumburl'] ?? '')); $source = stock_clean_url((string)($ii['descriptionurl'] ?? ''));
        if (!stock_url('commons', $media, 'media') || !stock_url('commons', $source, 'source')) continue;
        if (!stock_url('commons', $thumb, 'thumb')) { if($kind==='image')continue; $thumb=''; }
        $policy = stock_license_policy((string)($meta['License']['value'] ?? ''), (string)($meta['Restrictions']['value'] ?? ''));
        if($policy['auto']&&in_array(strtolower(trim((string)($meta['AttributionRequired']['value']??''))),['true','1','yes'],true))$policy['auto']=false;
        if ($policy['auto'] && (rtrim((string)($meta['LicenseUrl']['value'] ?? ''), '/') !== rtrim($policy['url'], '/') && rtrim((string)($meta['LicenseUrl']['value'] ?? ''), '/') !== rtrim(str_replace('https:', 'http:', $policy['url']), '/'))) $policy['auto'] = false;
        $out[] = ['provider' => 'commons', 'id' => (string)$p['pageid'], 'kind' => $kind, 'title' => mb_substr(trim(html_entity_decode(strip_tags((string)($meta['ObjectName']['value'] ?? $p['title'])))) ?: (string)$p['title'], 0, 180),
            'author' => mb_substr(trim(html_entity_decode(strip_tags((string)($meta['Artist']['value'] ?? '')))), 0, 150), 'source' => $source, 'media' => $media, 'thumb' => $thumb,
            'width' => (int)($ii['width'] ?? 0), 'height' => (int)($ii['height'] ?? 0), 'duration' => (float)($ii['duration'] ?? 0), 'mime' => $mime, 'bytes' => (int)($ii['size'] ?? 0), 'license' => $policy];
    }
    return $out;
}

/** Openverse CC0 (Wikimedia-hosted) images. */
function stock_openverse_candidates(string $query, ?callable $http = null): array {
    $url = 'https://api.openverse.org/v1/images/?'.http_build_query(['q' => $query, 'license' => 'cc0', 'source' => 'wikimedia', 'page_size' => 20]);
    $j = $http ? $http('openverse', $url) : stock_http_json('openverse', $url, ['Accept: application/json']);
    $out = [];
    foreach (stock_results('openverse', 'image', $j, $query) as $r) {
        $raw = null; foreach ((array)($j['results'] ?? []) as $x) if (($x['id'] ?? '') === $r['id']) $raw = $x;
        $out[] = ['provider' => 'openverse', 'id' => $r['id'], 'kind' => 'image', 'title' => $r['title'], 'author' => $r['author'], 'source' => $r['source'], 'media' => $r['media'], 'thumb' => $r['media'],
            'width' => (int)($raw['width'] ?? 0), 'height' => (int)($raw['height'] ?? 0), 'duration' => 0, 'mime' => 'image/jpeg', 'bytes' => (int)($raw['filesize'] ?? 0), 'license' => stock_license_policy('cc0')];
    }
    return $out;
}

/** Pexels / Pixabay with the operator's keys (skipped silently when not configured). */
function stock_keyed_candidates(PDO $db, array $config, string $provider, string $query, string $kind): array {
    try { $key = service_key($db, $config, $provider); } catch (Throwable) { return []; }
    if ($key === '') return [];
    $r = stock_search($db, $config, $provider, $kind, $query);
    $out = [];
    foreach ($r['items'] as $x) $out[] = ['provider' => $provider, 'id' => $x['id'], 'kind' => $kind, 'title' => $x['title'], 'author' => $x['author'], 'source' => $x['source'], 'media' => $x['media'],
        'thumb' => $x['preview'] ?: $x['media'], 'width' => 0, 'height' => 0, 'duration' => 0, 'mime' => $kind === 'video' ? 'video/mp4' : 'image/jpeg', 'bytes' => 0, 'license' => stock_license_policy($provider), 'cache' => $r['cache']];
    return $out;
}

/** Fixed public subject vocabulary. Never send the raw client topic to a stock provider. */
function stock_specific_subject_queries():array {
 return [
  'apple fruit'=>['manzana','manzanas','poma','pomes','apple','apples','pomme','pommes'],
  'pear fruit'=>['pera','peras','peres','pear','pears','poire','poires'],
  'strawberry fruit'=>['fresa','fresas','maduixa','maduixes','strawberry','strawberries','fraise','fraises'],
  'orange fruit'=>['naranja','naranjas','taronja','taronges','orange fruit','oranges'],
  'fruit harvest'=>['fruta','frutas','fruita','fruites','fruit','fruit harvest','fruit orchard','fresh fruit'],
  'potted plants'=>['planta','plantas','plantes','plant','plants','jardineria','jardinería','gardening','horticultura'],
 ];
}
function stock_subject_tokens_match(string $text,array $aliases):bool {
 $text=mb_strtolower($text);
 foreach($aliases as $alias)if(preg_match('/(?<![\\p{L}\\p{N}])'.preg_quote($alias,'/').'(?![\\p{L}\\p{N}])/u',$text))return true;
 return false;
}
/** Up to two short, fixed English queries. Specific objects take precedence over broad categories. */
function stock_keywords(PDO $db, array $config, string $need): string {
    // Never send the raw client brief or an LLM-generated search string to a public repository.
    // Map to a fixed vocabulary of public subjects, with a conservative no-match result.
    $topics=['surprised expression'=>['sorpresa','sorprendido','sorprès','surprised expression','shocked expression'],
      'confused expression'=>['confusión','confusió','confused expression','perplexed','cara de duda'],
      'laughing person'=>['risa','riure','laughing','carcajada'],
      'frustrated person'=>['frustración','frustració','frustrated','facepalm'],
      'funny cat'=>['gato gracioso','gat divertit','funny cat','cat meme'],
      'funny dog'=>['perro gracioso','gos divertit','funny dog','dog meme'],
      'silent film comedy'=>['silent film comedy','comedia muda','comèdia muda'],
      'historical photograph'=>['historical photograph','cultural history','historia cultural','història cultural'],
      'scientific discovery'=>['scientific discovery','scientific discoveries','descubrimiento científico','descobriment científic'],
      'forest landscape'=>['bosque','bosc','forest','naturaleza','natura','nature'],
      'coffee beans'=>['cafe','café','cafè','coffee','cafeteria','espresso'],
      'chef cooking'=>['chef','cocinero','cocinera','cuiner','cuinera','plating','cooking'],
      'chopping onion'=>['cebolla','ceba','onion'],
      'restaurant dining'=>['restaurant','restaurante','dining','camarero','waiter','brindando','clinking','toasting','brindis'],
      'fresh vegetables'=>['verdura','vegetable','food','alimento','menjar','hortaliza'],
      'desk workspace'=>['oficina','office','workspace','escritorio','escriptori'],
      'mountain landscape'=>['montaña','muntanya','mountain','senderismo','excursion'],
      'running track'=>['atletismo','running','esport','deporte'],
      'books library'=>['libro','llibre','book','biblioteca','library','educacion','educació'],
      'woodworking tools'=>['madera','fusta','wood','carpinter','artesania','craft'],
      'computer keyboard'=>['teclado','keyboard','ordinador','computer','tecnologia','technology','tecnología','automatiza','automatización','chatbot','software','inteligencia artificial','artificial intelligence'],
      'green leaves'=>['bienestar','wellness','benestar','hojas','fulles','green leaves'],
      'abstract texture'=>['textura','texture','abstract'],
      'silent film'=>['silent film','cine mudo','cinema mut'],
      'archival footage'=>['archival footage','archivo audiovisual','arxiu audiovisual','historic footage','film archive'],
      'ocean waves'=>['oceano','océano','oceà','ocean','playa','platja','waves']];
    $specific=[];foreach(stock_specific_subject_queries() as $query=>$aliases){
      if($query==='apple fruit'&&stock_subject_tokens_match($need,['iphone','ipad','macbook','ios','macos','apple inc','apple watch'])&&!stock_subject_tokens_match($need,['manzana','manzanas','poma','pomes','apple fruit','pomme','pommes']))continue;
      $subject=$query==='potted plants'?preg_replace('/\bplant[- ]based\b/iu','',$need):$need;
      if(stock_subject_tokens_match($subject,$aliases))$specific[]=$query;
    }
    if($specific){
      $objects=array_values(array_diff($specific,['fruit harvest','potted plants']));
      return implode(' | ',array_slice($objects?:$specific,0,2));
    }
    $text=mb_strtolower($need); $selected=[];
    foreach($topics as $query=>$terms) foreach($terms as $term) if(str_contains($text,$term)){$selected[]=$query;break;}
    return implode(' | ',array_slice($selected,0,2));
}

/** Generic reaction query for original memes, never send a customer's caption,
 * person name or a requested copyrighted franchise to a public search API. */
function stock_meme_query(string $brief):string {
 $text=mb_strtolower($brief);
 $reactions=[
  'funny cat'=>['gato','gat','cat'],
  'funny dog'=>['perro','gos','dog'],
  'surprised expression'=>['sorpresa','sorprendid','sorprès','surpris','shock'],
  'frustrated person'=>['frustr','facepalm','desesper','error','bug','fallo'],
  'confused expression'=>['confus','perplex','duda','dubte'],
  'laughing person'=>['risa','riure','laugh','carcajada'],
 ];
 foreach($reactions as $query=>$terms)foreach($terms as $term)if(preg_match('/(?<![\p{L}])'.preg_quote($term,'/').'/u',$text))return $query;
 return 'confused expression';
}

/** Technical fit 0–10: resolution and orientation for the target format. */
function stock_technical_fit(array $c, string $orientation, int $minEdge): float {
    if ($c['width'] < 1 || $c['height'] < 1) return 6.0; // unknown before download (keyed providers): verified later
    $short = min($c['width'], $c['height']); $ratio = $c['width'] / $c['height'];
    $res = min(10, 10 * $short / max(1, $minEdge));
    $ori = match ($orientation) { 'vertical' => $ratio <= 0.9 ? 10 : ($ratio <= 1.2 ? 6 : 3), 'horizontal' => $ratio >= 1.2 ? 10 : ($ratio >= 0.9 ? 6 : 3), default => $ratio >= 0.7 && $ratio <= 1.4 ? 10 : 6 };
    return round(0.6 * $res + 0.4 * $ori, 1);
}

/**
 * Find the best licensed candidates for a need.
 * $opt: kind (image|video), orientation (vertical|square|horizontal), min_edge, keywords, limit, auto_only.
 * Returns ['keywords', 'candidates' (ranked, with scores), 'units', 'considered', 'rejected' (reasons)].
 */
function stock_auto_candidates(PDO $db, array $config, string $need, array $opt = [], ?callable $http = null): array {
    $kind = $opt['kind'] ?? 'image'; $orientation = $opt['orientation'] ?? 'square'; $minEdge = (int)($opt['min_edge'] ?? 1080);
    $keywords = !empty($opt['meme'])?stock_meme_query($need):stock_keywords($db, $config, (string)($opt['keywords'] ?? $need));
    $pool = []; $rejected = []; $errors = [];
    // Several short queries pooled together: repositories match every word, so long queries return nothing.
    $queries = array_values(array_unique(array_filter(array_map('trim', explode('|', $keywords)))));
    if(!empty($opt['meme'])&&$kind==='video')$queries[]='silent film comedy';
    $vocab = array_unique(array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower(implode(' ', $queries))) ?: [], fn($w) => mb_strlen($w) > 2));
    foreach ($queries as $query) {
    foreach (($opt['auto_only'] ?? true) ? ['commons','openverse'] : ['commons','openverse','pexels','pixabay'] as $src) {
        if ($src === 'openverse' && $kind !== 'image') continue;
        try {
            $found = match ($src) { 'commons' => stock_commons_candidates($query, $kind, 15, $http), 'openverse' => stock_openverse_candidates($query, $http), default => $http ? [] : stock_keyed_candidates($db, $config, $src, $query, $kind) };
        } catch (Throwable $e) { $errors[] = $src.': '.$e->getMessage(); continue; }
        foreach ($found as $c) {
            if (!$c['license']['auto'] && ($opt['auto_only'] ?? true)) { $rejected[] = [$c['title'], $c['license']['label'].' · '.implode('; ', $c['license']['obligations'])]; continue; }
            if ($c['width'] && min($c['width'], $c['height']) < $minEdge * 0.6) { $rejected[] = [$c['title'], 'resolución insuficiente']; continue; }
            if ($kind === 'video' && $c['duration'] > 0 && ($c['duration'] < 3 || $c['duration'] > 600)) { $rejected[] = [$c['title'], 'duración no adecuada']; continue; }
            // A candidate titled merely "fruit" is not evidence that it depicts an apple.
            $specific=stock_specific_subject_queries()[$query]??null;
            if($specific&&!stock_subject_tokens_match(str_replace(['_','-'],' ',$c['title']),$specific)){$rejected[]=[$c['title'],'sujeto concreto no identificado'];continue;}
            $c['tech'] = stock_technical_fit($c, $orientation, $minEdge);
            $title = mb_strtolower(str_replace(['_','-'],' ',$c['title'])); $c['overlap'] = 0;
            foreach ($vocab as $w) if (str_contains($title, mb_substr($w, 0, max(4, mb_strlen($w) - 2)))) $c['overlap']++;
            $pool[$c['provider'].':'.$c['id']] = $c;
        }
    }
    }
    // Licence preference: no obligations first, then by technical fit. Only the top 9 reach the vision model.
    uasort($pool, fn($a, $b) => ($b['overlap'] * 3 + $b['tech'] - count($b['license']['obligations'])) <=> ($a['overlap'] * 3 + $a['tech'] - count($a['license']['obligations'])));
    $top = array_slice(array_values($pool), 0, 9);
    if(!empty($opt['technical_only'])){
        $ok=[];foreach($top as $c){if(!$c['license']['auto']||$c['overlap']<1)continue;$c['visual']=null;$c['reason']='Coincidencia temática y técnica; revisión humana pendiente';$c['score']=round(min(10,$c['tech']*.8+min(2,$c['overlap'])),2);$ok[]=$c;}
        usort($ok,fn($a,$b)=>$b['score']<=>$a['score']);return ['keywords'=>$keywords,'candidates'=>$ok,'units'=>0,'considered'=>count($pool)+count($rejected),'rejected'=>array_slice($rejected,0,20),'errors'=>$errors,'visual_ranking'=>false];
    }
    $thumbs = []; $ok = [];
    foreach ($top as $i => $c) {
        if(empty($c['thumb']))continue;
        try { $bytes = stock_http($c['provider'] === 'openverse' ? 'openverse' : $c['provider'], $c['thumb'], [], $c['provider'] === 'commons' ? 'thumb' : 'media', 8 * 1024 * 1024); }
        catch (Throwable) { continue; }
        if ($c['provider'] === 'openverse') { $bytes = vision_thumb_bytes($bytes, 480); }
        $thumbs[] = $bytes; $ok[] = $c;
    }
    try { $rank = $thumbs ? vision_rank($db, ['_public_visual_review'=>true]+$config, $keywords.' ('.($kind === 'video' ? 'video frame' : 'photo').', '.$orientation.' social media format)', $thumbs, null) : []; }
    catch (Throwable $e) { $rank = []; $errors[] = 'Revisión visual no disponible'; }
    // Free fallback: only licence-approved, relevant, technically suitable material.
    // No invented visual scores: imported assets still require human rights and visual review.
    if (!$rank && !empty($opt['allow_technical_fallback'])) {
        $fallback=[]; foreach($top as $c) { if (!$c['license']['auto'] || $c['overlap'] < 1 || $c['tech'] < 8 || min($c['width'],$c['height']) < $minEdge) continue; $c['visual']=null; $c['reason']='Selección técnica sin revisión visual; requiere revisión humana'; $c['score']=round(min(10,$c['tech']*.8+min(2,$c['overlap'])),2); $fallback[]=$c; }
        usort($fallback,fn($a,$b)=>$b['score']<=>$a['score']); return ['keywords'=>$keywords,'candidates'=>$fallback,'units'=>0,'considered'=>count($pool)+count($rejected),'rejected'=>array_slice($rejected,0,20),'errors'=>$errors,'visual_ranking'=>false];
    }
    $units = 0;
    foreach ($ok as $i => &$c) {
        $c['visual'] = $rank[$i]['score'] ?? null; $c['reason'] = $rank[$i]['reason'] ?? ''; $units = max($units, (int)($rank[$i]['units'] ?? 0));
        $c['score'] = $c['visual'] === null ? null : round(0.75 * $c['visual'] + 0.25 * $c['tech'] - 0.4 * count($c['license']['obligations']), 2);
    }
    unset($c);
    usort($ok, fn($a, $b) => ($b['score'] ?? -1) <=> ($a['score'] ?? -1));
    return ['keywords' => $keywords, 'candidates' => $ok, 'units' => $units, 'considered' => count($pool) + count($rejected), 'rejected' => array_slice($rejected, 0, 20), 'errors' => $errors, 'visual_ranking' => (bool)$rank];
}

function vision_thumb_bytes(string $bytes, int $max): string {
    $tmp = tempnam(sys_get_temp_dir(), 'vt'); file_put_contents($tmp, $bytes);
    try { return vision_thumb($tmp, $max); } catch (Throwable) { return $bytes; } finally { @unlink($tmp); }
}

/** Download a candidate, transcode videos to H.264 MP4 and verify. Returns [path, mime]. */
function stock_fetch_candidate(array $c, int $maxVideoSeconds = 60): array {
    $tmp = tempnam(sys_get_temp_dir(), 'stk'); if($tmp===false)throw new RuntimeException('Temporal no disponible'); $f = fopen($tmp, 'wb');
    if(!$f){@unlink($tmp);throw new RuntimeException('Temporal no disponible');}
    try { stock_http($c['provider'], $c['media'], [], 'media', STOCK_MAX_BYTES, $f); } catch(Throwable $e){@unlink($tmp);throw $e;} finally { fclose($f); }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if ($c['kind'] === 'image') {
        if (!in_array($mime, ['image/jpeg', 'image/png'], true)) { @unlink($tmp); throw new RuntimeException('El archivo descargado no es una imagen válida'); }
        $dim = @getimagesize($tmp);
        if (!$dim || $dim[0]*$dim[1]>40000000 || min($dim[0],$dim[1])<480){@unlink($tmp);throw new RuntimeException('Dimensiones no admitidas');}
        if (max($dim[0], $dim[1]) > 2560) { // keep enough for print-quality social exports, not 20+ MP originals
            file_put_contents($tmp, vision_thumb($tmp, 2560, 90)); $mime = 'image/jpeg';
        }
        return [$tmp, $mime];
    }
    try{return [stock_normalize_video($tmp,$maxVideoSeconds),'video/mp4'];}finally{@unlink($tmp);}
}

/** One bounded converter for manual imports and automatic selections. */
function stock_normalize_video(string $input,int $maxVideoSeconds=60,int $startSeconds=0):string {
    if($maxVideoSeconds<1||$maxVideoSeconds>60||$startSeconds<0||$startSeconds>3600||!is_file($input))throw new InvalidArgumentException('Clip externo no válido');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($input);
    if(!in_array($mime,['video/mp4','video/webm','video/ogg','application/ogg'],true))throw new InvalidArgumentException('Formato de clip externo no admitido');
    $out=$input.'.'.bin2hex(random_bytes(6)).'.mp4';
    try {
        media_ffmpeg('/usr/bin/ffmpeg',['-protocol_whitelist','file,pipe','-ss',(string)$startSeconds,'-i',$input,'-t',(string)$maxVideoSeconds,'-map','0:v:0','-map','0:a:0?','-vf',"scale='min(1920,iw)':'min(1920,ih)':force_original_aspect_ratio=decrease:force_divisible_by=2,setsar=1",'-c:v','libx264','-preset','veryfast','-crf','21','-pix_fmt','yuv420p','-c:a','aac','-b:a','128k','-movflags','+faststart','-threads','2',$out],600);
        $q=media_streams('/usr/bin/ffprobe',$out);
        if(($q['video']['codec']??'')!=='h264'||($q['duration']??0)<1||filesize($out)>STOCK_MAX_BYTES)throw new RuntimeException('Conversión de vídeo no válida');
        return $out;
    }catch(Throwable $e){@unlink($out);throw $e;}
}

/** Attribution line in Spanish, ready for captions and credits. */
function stock_attribution(array $c): string {
    $author = $c['author'] !== '' ? $c['author'] : 'autor desconocido';
    return '«'.$c['title'].'», de '.$author.' ('.$c['license']['label'].($c['license']['url'] ? ', '.$c['license']['url'] : '').'). Fuente: '.$c['source'];
}

/** Store a verified candidate in a brand library with full provenance. Idempotent. */
function stock_store_candidate(PDO $db, int $tenant, int $brand, int $actor, array $c, string $need): int {
    $q = $db->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=?'); $q->execute([$brand, $tenant]);
    if (!$q->fetchColumn()) throw new InvalidArgumentException('Marca no disponible');
    $ref = $c['kind'].':'.$c['id'];
    $d = $db->prepare('SELECT id FROM brand_resources WHERE tenant_id=? AND brand_id=? AND source_provider=? AND source_ref=?'); $d->execute([$tenant, $brand, $c['provider'], $ref]);
    if ($id = $d->fetchColumn()) { $q=$db->prepare('SELECT filename FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=?');$q->execute([$tenant,$brand,$id]);$file=$q->fetchColumn();if(is_string($file)&&preg_match('/^[a-f0-9]{48}$/D',$file)&&is_file(asset_root().'/'.$file))return (int)$id;throw new RuntimeException('Recurso anterior no disponible'); }
    [$tmp, $mime] = stock_fetch_candidate($c);
    try {
        $metrics = $mime === 'video/mp4' ? null : vision_metrics($tmp);
        $bytes = (int)filesize($tmp);
        asset_require_space($bytes);
        $name = bin2hex(random_bytes(24));
        if(!is_dir(asset_root())&&!mkdir(asset_root(),0700,true))throw new RuntimeException('Almacenamiento no disponible');
        if (!rename($tmp, asset_root().'/'.$name)) throw new RuntimeException('No se pudo guardar el recurso');
        chmod(asset_root().'/'.$name, 0600);
        $prov = ['acquired' => gmdate('c'), 'need' => mb_substr($need, 0, 300), 'license' => $c['license'], 'attribution' => stock_attribution($c), 'author' => $c['author'],
            'scores' => ['visual' => $c['visual'] ?? null, 'technical' => $c['tech'] ?? null, 'total' => $c['score'] ?? null, 'reason' => $c['reason'] ?? ''], 'metrics' => $metrics,
            'selected_by' => 'Selección autónoma (Studio)', 'ai_generated' => false, 'rights_review_required'=>true];
        $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance,source_provider,source_ref,source_url,source_author,source_license,source_imported_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())')
            ->execute([$tenant, $brand, $name, mb_substr($c['title'], 0, 170).($mime === 'video/mp4' ? '.mp4' : ($mime === 'image/png' ? '.png' : '.jpg')), $mime, $bytes,
                json_encode($prov, JSON_UNESCAPED_UNICODE), $c['provider'], $ref, $c['source'], $c['author'], mb_substr($c['license']['label'].' '.$c['license']['url'], 0, 255)]);
        $id = (int)$db->lastInsertId();
        audit($db, $actor, $tenant, 'stock.auto_selected', 'resource:'.$id, ['provider' => $c['provider'], 'ref' => $ref, 'score' => $c['score'] ?? null]);
        return $id;
    } catch(Throwable $e){if(isset($name)&&!isset($id))@unlink(asset_root().'/'.$name);throw $e;} finally { if (is_file($tmp)) @unlink($tmp); }
}

/**
 * One-call autonomous selection for agents: best candidate above $threshold
 * is stored in the brand library. Returns ['resource' => id|null, 'report' => …].
 */
function stock_auto_select(PDO $db, array $config, int $tenant, int $brand, int $actor, string $need, array $opt = [], float $threshold = 7.0): array {
    $r = stock_auto_candidates($db, $config, $need, $opt);
    foreach ($r['candidates'] as $c) {
        if (($c['score'] ?? 0) < $threshold) break;
        try { $id=stock_store_candidate($db,$tenant,$brand,$actor,$c,$need);if(in_array($id,$opt['exclude_resources']??[],true))continue;return ['resource'=>$id,'chosen'=>$c,'report'=>$r]; }
        catch (Throwable $e) { $r['errors'][] = $c['title'].': '.$e->getMessage(); }
    }
    return ['resource' => null, 'chosen' => null, 'report' => $r];
}
