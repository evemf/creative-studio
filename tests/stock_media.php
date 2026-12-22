<?php
declare(strict_types=1);
require __DIR__.'/../src/StockMedia.php';
foreach(['http://images.pexels.com/a.jpg','https://images.pexels.com.evil.test/a.jpg','https://images.pexels.com@localhost/a.jpg','https://images.pexels.com:444/a.jpg','https://127.0.0.1/a.jpg'] as $u)if(stock_url('pexels',$u,'media'))throw new RuntimeException('Unsafe URL accepted');
$r=stock_results('pexels','image',['photos'=>[['id'=>1,'url'=>'https://www.pexels.com/photo/test-1/','photographer'=>'Ana','alt'=>'Coffee shop','src'=>['medium'=>'https://images.pexels.com/a.jpg','large2x'=>'https://images.pexels.com/b.jpg']],['id'=>2,'url'=>'https://www.pexels.com/photo/test-2/','src'=>['large2x'=>'https://evil.test/image.jpg']]]],'coffee');
if(count($r)!==1||$r[0]['author']!=='Ana'||$r[0]['id']!=='1')throw new RuntimeException('Pexels normalization failed');
$r=stock_results('pixabay','video',['hits'=>[['id'=>3,'pageURL'=>'https://pixabay.com/videos/test-3/','user'=>'B','tags'=>'Coffee beans','videos'=>['medium'=>['url'=>'https://cdn.pixabay.com/video/a.mp4','thumbnail'=>'https://cdn.pixabay.com/video/a.jpg','width'=>1280,'height'=>720,'size'=>200000]]]]],'coffee');
if(count($r)!==1||$r[0]['kind']!=='video')throw new RuntimeException('Pixabay video normalization failed');
$missingMetadata=['hits'=>[['id'=>3,'pageURL'=>'https://pixabay.com/videos/test-3/','videos'=>['medium'=>['url'=>'https://cdn.pixabay.com/video/a.mp4']]]]];
if(stock_results('pixabay','video',$missingMetadata,'coffee')!==[])throw new RuntimeException('Pixabay video without bounded size and resolution admitted');
echo "Stock source URL and normalization regression OK\n";

$cc=['id'=>'12345678-1234-1234-1234-123456789abc','license'=>'cc0','source'=>'wikimedia','foreign_landing_url'=>'https://commons.wikimedia.org/wiki/File:Example.jpg','url'=>'https://upload.wikimedia.org/wikipedia/commons/a/aa/Example.jpg','title'=>'Example'];
$r=stock_results('openverse','image',['results'=>[$cc,array_replace($cc,['license'=>'by-nc']),array_replace($cc,['url'=>'https://127.0.0.1/Example.jpg']),array_replace($cc,['source'=>'flickr'])]],'example');
if(count($r)!==1||$r[0]['license']!=='cc0')throw new RuntimeException('CC0 media filter failed');
if(stock_url('openverse','https://upload.wikimedia.org.evil.test/wikipedia/commons/a.jpg','media')||stock_url('openverse','https://commons.wikimedia.org/wiki/Other','source'))throw new RuntimeException('Unsafe Openverse URL');
echo "Openverse CC0 filtering OK\n";

require_once __DIR__.'/../src/AutoStock.php';
$meta=['LicenseShortName'=>['value'=>'CC0'],'LicenseUrl'=>['value'=>'https://creativecommons.org/publicdomain/zero/1.0/'],'Artist'=>['value'=>'Example']];
$commons=['pageid'=>7,'title'=>'File:Forest landscape.jpg','imageinfo'=>[['mime'=>'image/jpeg','width'=>1080,'height'=>1920,'size'=>200000,'descriptionurl'=>'https://commons.wikimedia.org/wiki/File:Forest_landscape.jpg','url'=>'https://upload.wikimedia.org/wikipedia/commons/a/aa/Forest_landscape.jpg','extmetadata'=>$meta]]];
$bad=$commons;$bad['pageid']=8;$bad['imageinfo'][0]['extmetadata']['LicenseShortName']['value']='CC BY-NC';
$found=stock_results('commons','image',['query'=>['pages'=>[$commons,$bad]]],'forest landscape');
if(count($found)!==1||$found[0]['license']!=='cc0')throw new RuntimeException('Commons license gate failed');
$horizontal=array_replace($found[0],['id'=>'9','width'=>1920,'height'=>1080]);
$rank=auto_stock_rank([$horizontal,$found[0]],'forest landscape',1080,1920);
if(count($rank)!==2||$rank[0]['id']!=='7')throw new RuntimeException('Orientation rank failed');
$clip=$commons;$clip['imageinfo'][0]['mime']='video/mp4';$clip['imageinfo'][0]['url']='https://upload.wikimedia.org/wikipedia/commons/a/aa/Forest.mp4';
if(count(stock_results('commons','video',['query'=>['pages'=>[$clip]]],'forest landscape'))!==1)throw new RuntimeException('CC0 video route missing');
echo "Autonomous CC0 selection regression OK\n";


require_once __DIR__.'/../src/StockSelection.php';
if(stock_meme_query('EveliaX: error al desplegar el proyecto privado')!=='frustrated person'||stock_meme_query('Cliente secreto, meme de sorpresa')!=='surprised expression'||stock_meme_query('Marca privada sin contexto')!=='confused expression')throw new RuntimeException('Meme safe query mapping');
$restricted=$commons;$restricted['imageinfo'][0]['extmetadata']['Restrictions']=['value'=>'Personality rights'];
$attribution=$commons;$attribution['imageinfo'][0]['extmetadata']['AttributionRequired']=['value'=>'true'];
if(stock_results('commons','image',['query'=>['pages'=>[$restricted,$attribution]]],'forest'))throw new RuntimeException('Restricted external resource admitted');
echo "Safe meme reaction queries and external licence restrictions OK\n";


$pd=$clip;$pd['imageinfo'][0]['mime']='video/webm';$pd['imageinfo'][0]['url']='https://upload.wikimedia.org/wikipedia/commons/a/aa/Archive.webm';
$pd['imageinfo'][0]['extmetadata']['LicenseShortName']=['value'=>'Public domain'];
$pd['imageinfo'][0]['extmetadata']['LicenseUrl']=['value'=>'https://creativecommons.org/publicdomain/mark/1.0/'];
$items=stock_results('commons','video',['query'=>['pages'=>[$pd]]],'archive');
if(count($items)!==1||$items[0]['license']!=='pd')throw new RuntimeException('Public domain archive video excluded');
$pd['imageinfo'][0]['extmetadata']['LicenseUrl']=['value'=>'https://example.test/public-domain'];
if(stock_results('commons','video',['query'=>['pages'=>[$pd]]],'archive'))throw new RuntimeException('Unverified public domain licence accepted');
echo "Public-domain archive clip discovery and strict licence URL OK\n";

require_once __DIR__.'/../src/StockSelection.php';
$pdo=(new ReflectionClass(PDO::class))->newInstanceWithoutConstructor();
if(stock_keywords($pdo,[],'Cliente privado ACME: manzanas para desayunar, food')!=='apple fruit')throw new RuntimeException('Specific produce topic was replaced by a broad query or leaked a private name');
if(stock_keywords($pdo,[],'Pomes amb llum natural i fruita')!=='apple fruit')throw new RuntimeException('Catalan stock subject not recognized');
if(stock_keywords($pdo,[],'Apple iPhone software')==='apple fruit')throw new RuntimeException('A device brand became a fruit');
if(stock_subject_tokens_match('Fresh vegetables on a table',stock_specific_subject_queries()['apple fruit']))throw new RuntimeException('Generic unrelated stock metadata was accepted');
if(!stock_subject_tokens_match('Pomes de temporada',stock_specific_subject_queries()['apple fruit']))throw new RuntimeException('Specific multilingual title rejected');
echo "Specific allowlisted stock queries and metadata matching OK\n";
