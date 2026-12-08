<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';

function checkTenDay(bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException('Ten-day forecast: '.$test);
    echo 'PASS: '.$test."\n";
}
$mod=new DWDWeather(9997);
$mod->SetTestProperty('DW_ORT','Lugau (09385)');
$localTz=new DateTimeZone('Europe/Berlin');
$now=time();
$calendar=(new ReflectionMethod($mod, 'dwWeekCalendarDates'));
$keys=$calendar->invoke($mod,$now,10);
checkTenDay(count($keys)===10&&count(array_unique($keys))===10,'Ten unique local days from today');
checkTenDay($keys[0]===(new DateTimeImmutable('@'.$now))->setTimezone($localTz)->format('Y-m-d'),'First column is today in Europe/Berlin');
$aggregator=new ReflectionMethod($mod, 'dwAggregateDay');
$rows=[];
foreach ($keys as $i=>$localDay) {
    $date=new DateTimeImmutable($localDay.' 12:00:00',$localTz);
    $ts=$i===0?$now:$date->getTimestamp();
    $rows[]=['ts'=>$ts,'temp'=>floatval(5+$i),'rain'=>0.3,'sun'=>1200.0,
        'ghi'=>100.0,'prob'=>22.0,'wind'=>15.0,'wind_dir'=>270.0,'ww'=>2.0,'cloud'=>25.0];
}
$days=$aggregator->invoke($mod,$rows);
checkTenDay(count($days)===10,'MOSMIX supports ten days from today');
checkTenDay($days[0]['day']===$keys[0]&&$days[9]['day']===$keys[9],'First and tenth day calendar dates intact');
checkTenDay($days[9]['tmin']===14.0 && $days[9]['tmax']===14.0,'Tenth-day temperature preserved');
$render=new ReflectionMethod($mod,'dwDailyHtml');
$full=$render->invoke($mod,$days,[],true,$now,'DORFCHEMNITZ','O013',$now);
checkTenDay(str_contains($full,'<h2>10-Tage-Vorhersage</h2>'),'Ten-day heading');
checkTenDay(str_contains($full,'grid-template-columns:repeat(10,92px)'),'Ten scrollable day columns');
checkTenDay(substr_count($full, 'class="dwx-week-icon')===10,'All ten forecast icons preserved');
checkTenDay(substr_count($full, 'class="dwx-week-rainrisk"')===10,'All rain risks retained');
checkTenDay(substr_count($full, 'class="dwx-week-rainamount"')===10,'All precipitation amounts retained');
checkTenDay(substr_count($full, 'class="dwx-week-ghi"')===10,'All irradiance columns retained');
checkTenDay(substr_count($full, 'data-dwm-nav="hour"')===1,'Only today is clickable');
// Older instances set to 7 must show the new 10-day weather preview without manual edits.
$mod->SetTestProperty('DW_TAGE',7);
checkTenDay(count($aggregator->invoke($mod,$rows))===10,'Previous explicit DW_TAGE=7 upgraded to ten');
$mod->SetTestProperty('DW_TAGE',0);
checkTenDay(count($aggregator->invoke($mod,$rows))===10,'Default DW_TAGE=0 upgraded to ten');
// Sparse data: keep the calendar columns but never invent future weather values.
$sparse=array_slice($rows,0,7);
$days=$aggregator->invoke($mod,$sparse);
checkTenDay(count($days)===10,'Missing forecast still displays ten dates');
checkTenDay($days[9]['tmin']===null && $days[9]['tmax']===null && $days[9]['rainN']===0 && $days[9]['noon']===null,'Missing hours are not synthesized');
$missingHtml=$render->invoke($mod,$days,[],false,$now,'DORFCHEMNITZ','O013',$now);
checkTenDay(substr_count($missingHtml, 'is-missing" role="img"')===3,'No synthetic weather icon for missing days');
checkTenDay(str_contains($missingHtml,'keine vollständigen MOSMIX-Prognosedaten'),'Notice for missing days');
checkTenDay($aggregator->invoke($mod,[])===[],'Entirely absent MOSMIX data stays absent');
// Date list is calendar-based rather than +86400, also through DST transitions.
foreach (['2027-03-27 12:00:00','2027-10-30 12:00:00'] as $day) {
    $from=(new DateTimeImmutable($day,$localTz))->getTimestamp();
    $dateList=$calendar->invoke($mod,$from,4);
    $fromLocal=(new DateTimeImmutable($day,$localTz))->setTime(0,0);
    for($i=0;$i<4;$i++){
        checkTenDay($dateList[$i]===$fromLocal->modify('+'.$i.' days')->format('Y-m-d'),'DST calendar day '.($i+1).' from '.$day);
    }
}
echo 'Ten-day MOSMIX forecast tests: PASS'.PHP_EOL;
