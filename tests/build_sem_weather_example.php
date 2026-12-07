<?php
declare(strict_types=1);
// CLI-only, synthetic JSON example. Never imported into a real Symcon installation.
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';
$mod=new DWDWeather(99999);
$now=time();
$start=intdiv($now+3599,3600)*3600;
$rows=[];
for($h=0;$h<48;$h++) {
    $hourStart=$start+$h*3600;
    $temp=round(2.2+4*sin(2*M_PI*$h/24),2);
    $rows[]=['ts'=>$hourStart+3600, 'temp'=>$temp, 'wind'=>14.4,
             'cloud'=>45.0, 'rain'=>0.0, 'ghi'=>($h%24>=7 && $h%24<=16)?265.0:0.0];
}
$info=['mos'=>['fresh'=>true,'ts'=>$now-300,'cached_after_error'=>false]];
$document=(new ReflectionMethod($mod,'dwSEMWeatherBuild'))->invoke(
    $mod,['mos'=>$rows],$info,$now
);
echo json_encode($document,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|
    JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT|JSON_PRESERVE_ZERO_FRACTION),"\n";
