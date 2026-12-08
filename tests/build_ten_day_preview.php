<?php
declare(strict_types=1);
// End-user HTML preview with deliberately simulated ten-day MOSMIX cache.
ob_start(); require __DIR__.'/test_module.php'; ob_end_clean();
date_default_timezone_set('Europe/Berlin');
$now = time();
$tz = new DateTimeZone('Europe/Berlin');
$day0 = (new DateTimeImmutable('@'.$now))->setTimezone($tz)->setTime(0,0);
$patterns = [1.0, .8, .72, .6, .9, .88, .68, 1.02, .76, .9, .7];
$rows = [];
// Current hour plus ten full days; day indexes built from *local* date.
for ($h = 0; $h <= 24*11; $h++) {
    $ts = $now + 3600*$h;
    $dt = (new DateTimeImmutable('@'.$ts))->setTimezone($tz);
    $dd = $dt->setTime(0,0)->diff($day0);
    $index = min(count($patterns)-1, $dd->days);
    $hour = (int)$dt->format('G');
    $sun = $hour>=8 && $hour<=16;
    $cloud = $patterns[$index] < .73 ? 80.0 : 35.0;
    $rain = $cloud > 70 && $hour>=10 && $hour<=15 ? .35 : 0.0;
    $rows[] = ['ts'=>$ts, 'temp'=>round(3 + $index*.4 + 3.2*sin(($hour-6)/12*pi()),1),
        'rain'=>$rain,'sun'=>$sun?1900.0:0.0,'wind'=>8+($index%4)*4,
        'wind_dir'=>225.0,'cloud'=>$cloud,'ww'=>$rain>0?61.0:2.0,
        'ghi'=>$sun?round(420*$patterns[$index],1):0.0,'prob'=>$rain>0?60:14];
}
SetValue($mod->GetIDForIdent('DWD_CACHE_FORECAST'),json_encode($rows));
SetValue($mod->GetIDForIdent('DWD_FORECAST_TIME'),$now);
$mod->MeasureTick();
$payload=(new ReflectionMethod($mod,'dashboardPayload'))->invoke($mod);
$week=array_values(array_filter($payload['items'],static fn($it)=>$it['key']==='week'))[0]??null;
if(!$week || !str_contains($week['html'],'grid-template-columns:repeat(10,92px)')){
    throw new RuntimeException('Ten-day sample not rendered in dashboard');
}
$html=$mod->GetVisualizationTile();
file_put_contents(__DIR__.'/../dashboard_preview_demo.html',$html);
file_put_contents('/mnt/data/DWDWeather_v1.1.35_Interaktive_Vorschau.html',$html);
echo 'Generated ten-day HTML dashboard demo with 10 calendar days'.PHP_EOL;
