<?php
declare(strict_types=1);
/** Editorial lifecycle, independent of social network and event category. */
function calendar_state(string $status): string {
 return match($status){
  'draft'=>'draft','scheduled'=>'scheduled','published'=>'published',
  'sending'=>'sending','failed','blocked','uncertain','cancelled'=>'incident',
  default=>'incident',
 };
}
function calendar_state_label(string $status): string {
 return match($status){
  'draft'=>'Borrador por validar','scheduled'=>'Programada','published'=>'Publicada',
  'sending'=>'Enviando','failed'=>'Error de envío','blocked'=>'Bloqueada',
  'uncertain'=>'Envío sin confirmar','cancelled'=>'Cancelada',default=>'Estado por revisar',
 };
}
function calendar_event_state(string $category): string {
 return match($category){'holiday','culture'=>'holiday','custom'=>'custom',default=>'observance'};
}
function calendar_month_weeks(DateTimeImmutable $start):int {
 return (int)ceil(((int)$start->format('N')-1+(int)$start->format('t'))/7);
}
function calendar_can_move(array $p,bool $canEdit):bool {
 return $canEdit&&($p['status']??'')==='draft' || ($canEdit&&($p['status']??'')==='scheduled'&&($p['platform']??'')!=='tiktok');
}
