<?php
declare(strict_types=1);
function publication_fields(array $input): array {
 $caption=trim((string)($input['caption']??''));$platform=(string)($input['platform']??'');$date=(string)($input['scheduled_at']??'');
 if($caption===''||strlen($caption)>10000||!in_array($platform,['instagram','facebook','tiktok','linkedin'],true))throw new InvalidArgumentException('Contenido o red no válidos');
 $when=null;if($date!==''){$d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$date,new DateTimeZone('UTC'));if(!$d||$d->format('Y-m-d\TH:i')!==$date)throw new InvalidArgumentException('Fecha no válida');$when=$d->format('Y-m-d H:i:s');}return [$caption,$platform,$when];
}
