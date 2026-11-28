<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';
$mod=new DWDWeather(9903);
$mod->SetTestProperty('DW_ORT','Ort aus Instanz');
$days=[];
for($i=0;$i<7;$i++){
 $days[]=['day'=>date('Y-m-d',time()+86400*$i), 'tmax'=>7+$i,'tmin'=>-2+$i,
   'rain'=>1.2,'rainN'=>24,'sun'=>7200,'sunN'=>24,'prob'=>30, 'wind'=>20, 'wind_dir'=>225.0,
   'ghi'=>0.83,'ghiN'=>24,'noon'=>['ww'=>61,'cloud'=>88]];
}
$ref=new ReflectionMethod($mod,'dwDailyHtml');
$html=$ref->invoke($mod,$days,[],true,time(),'DORFCHEMNITZ','O013',time());
function test(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
test(substr_count($html,'<article class="dwx-weekday"')===7,'7 distinct columns');
test(substr_count($html,'class="dwx-week-bar"')===7,'7 vertical temperature bars');
test(substr_count($html,'class="dwx-week-rainrisk"')===7,'rain risk kept');
test(substr_count($html,'class="dwx-week-rainamount"')===7,'rain amount kept');
test(substr_count($html,'class="dwx-week-description"')===7,'weather description kept');
test(substr_count($html,'class="dwx-week-ghi"')===7,'global irradiance kept');
test(substr_count($html,'class="dwx-week-value"')===14,'sunshine hours and wind speed kept');
test(str_contains($html,'Wind aus SW'),'wind direction from source');
test(str_contains($html,'Ort aus Instanz'),'location property is dynamic');
test(str_contains($html,'DORFCHEMNITZ (O013)'),'MOSMIX source is retained');
test(str_contains($html,'Keine Warnungen'),'only forecast shows warn pill');
test(str_contains($html,'höchstes stündliches Regenrisiko'),'probability correctly qualified');
test(str_contains($html,'seitlich wischen'),'mobile scroll hint');
// No values are fabricated if weather rows have missing temperature or direction.
$days[0]['tmin']=null; $days[0]['tmax']=null; $days[0]['wind_dir']=null;
$noData=$ref->invoke($mod,$days,[],true,time(),'DORFCHEMNITZ','O013',time());
test(substr_count($noData,'class="dwx-week-bar"')===6,'missing temperatures do not produce fictitious bars');
test(substr_count($noData,'Wind aus SW')===6,'missing direction is not invented for first day');
// DWD MOSMIX wind-direction parameter DD must be parsed (degrees from north).
$steps=[]; for($hour=0;$hour<24;$hour++)$steps[]='<dwd:TimeStep>'.gmdate('Y-m-d\TH:i:s\Z',1700000000+$hour*3600).'</dwd:TimeStep>';
$forecast=static fn(string $param,string $val):string=>'<dwd:Forecast dwd:elementName="'.$param.'"><dwd:value>'.implode(' ',array_fill(0,24,$val)).'</dwd:value></dwd:Forecast>';
$xml='<kml>'.implode('',$steps).$forecast('TTT','280.15').$forecast('DD','225').$forecast('FF','4').'</kml>';
$parse=new ReflectionMethod($mod,'dwReadMosmix');
$rows=$parse->invoke($mod,$xml);
test(count($rows)===24,'MOSMIX 24 timestamps parsed');
test(($rows[0]['wind_dir']??null)===225.0,'MOSMIX DD wind direction parsed');
echo "Seven-day layout: PASS\n";
