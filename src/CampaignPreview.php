<?php
declare(strict_types=1);
function campaign_preview_length(string $s):int{return preg_match_all("/./us",$s) ?: 0;}
function campaign_preview_slice(string $s,int $start,int $length):string{return implode("",array_slice(preg_split("//u",$s,-1,PREG_SPLIT_NO_EMPTY)?:[],$start,$length));}
function campaign_preview_color(mixed $v,string $fallback):string{return is_string($v)&&preg_match('/^#[0-9a-f]{6}$/iD',$v)?$v:$fallback;}
function campaign_preview_ink(string $hex):string{$rgb=array_map(fn($v)=>hexdec($v)/255,str_split(substr($hex,1),2));$l=0;foreach($rgb as $i=>$v)$l+=[.2126,.7152,.0722][$i]*($v<=.04045?$v/12.92:(($v+.055)/1.055)**2.4);return $l>.179?'#000000':'#ffffff';}
function campaign_preview_svg(array $piece,array $kit,int $index):string{
 $bg=campaign_preview_color($kit['colors'][0]??null,'#233c35');$accent=campaign_preview_color($kit['colors'][1]??null,'#c69b61');$ink=campaign_preview_ink($bg);$esc=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_XML1|ENT_SUBSTITUTE,'UTF-8');
 $title=trim(preg_replace('/\s+/u',' ',$piece['title'])??'');$words=preg_split('/\s+/u',$title,-1,PREG_SPLIT_NO_EMPTY);$lines=[];$line='';foreach($words as $word){if(campaign_preview_length($word)>20)$word=campaign_preview_slice($word,0,19).'…';if(campaign_preview_length($line.' '.$word)>22&&$line!==''){$lines[]=$line;$line='';}$line=trim($line.' '.$word);}if($line!=='')$lines[]=$line;if(count($lines)>4){$lines=array_slice($lines,0,4);$lines[3]=campaign_preview_slice($lines[3],0,20).'…';}
 $type=strtoupper($piece['type']);$shape=$index%3===0?'<circle cx="320" cy="75" r="105"/>':($index%3===1?'<path d="M240 0H360V150Z"/>':'<rect x="250" y="-35" width="130" height="160" rx="24" transform="rotate(18 300 40)"/>');
 $svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 360 240" role="img" aria-label="'.$esc('Boceto gráfico: '.$title).'"><rect width="360" height="240" fill="'.$bg.'"/><g fill="'.$accent.'" opacity=".55">'.$shape.'</g><rect x="24" y="23" width="34" height="4" rx="2" fill="'.$accent.'"/><g fill="'.$ink.'" font-family="system-ui,sans-serif"><text x="24" y="47" font-size="11" letter-spacing="1.5">'.$esc($type).'</text>';foreach($lines as $i=>$line)$svg.='<text x="24" y="'.(92+$i*28).'" font-size="22" font-weight="700">'.$esc($line).'</text>';$svg.='<text x="24" y="220" font-size="10">PROPUESTA VISUAL · '.str_pad((string)($index+1),2,'0',STR_PAD_LEFT).'</text></g></svg>';return $svg;
}

/** Curated stock references, never final assets. No credentials or paid requests. */
function campaign_stock_reference(array $piece):?array {
 $text=implode(' ',[$piece['title']??'', $piece['visuals']??'']);
 $groups=[
 ['~naturaleza|bosque|montaña|paisaje|nature|forest|mountain|senderismo~iu',15286,'Paisaje natural de referencia'],
 ['~perro|mascota|dog|animal|gato|cat\b~iu',1108099,'Animales de referencia'],
 ['~café|cafetería|coffee|restaurante~iu',302899,'Café de referencia'],
 ['~tecnolog|automatiz|\bIA\b|chatbot|programaci|digital|software|tech~iu',3184291,'Equipo trabajando en un entorno profesional'],
 ['~persona|equipo|negocio|empresa|cliente|comunidad|people|team|business~iu',3184339,'Personas colaborando en un entorno de trabajo']];
 foreach($groups as [$pattern,$id,$alt])if(preg_match($pattern,$text))return ['id'=>$id,'alt'=>$alt];
 return null;
}
