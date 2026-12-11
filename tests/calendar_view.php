<?php
declare(strict_types=1);
require __DIR__.'/../src/CalendarView.php';
$check=static function(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);};
foreach(['draft'=>'draft','scheduled'=>'scheduled','published'=>'published','sending'=>'sending','failed'=>'incident','uncertain'=>'incident','blocked'=>'incident','cancelled'=>'incident'] as $status=>$expected)$check(calendar_state($status)===$expected,$status);
foreach(['holiday'=>'holiday','culture'=>'holiday','international'=>'observance','commercial'=>'observance','custom'=>'custom'] as $category=>$expected)$check(calendar_event_state($category)===$expected,$category);
foreach(['2027-02-01'=>4,'2026-12-01'=>5,'2026-08-01'=>6] as $month=>$weeks)$check(calendar_month_weeks(new DateTimeImmutable($month))===$weeks,$month);
$check(calendar_can_move(['status'=>'draft','platform'=>'instagram'],true),'draft can move without scheduling');
$check(calendar_can_move(['status'=>'scheduled','platform'=>'facebook'],true),'scheduled Meta can move');
$check(!calendar_can_move(['status'=>'scheduled','platform'=>'tiktok'],true),'TikTok dispatch must not move directly');
$check(!calendar_can_move(['status'=>'published','platform'=>'instagram'],true),'published immutable');
$check(!calendar_can_move(['status'=>'draft','platform'=>'instagram'],false),'viewer cannot move');
echo "Calendar editorial state, month geometry and permissions OK\n";
