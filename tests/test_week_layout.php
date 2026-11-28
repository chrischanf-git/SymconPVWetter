<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';
$mod=new DWDWeather(9903);
$mod->SetTestProperty('DW_ORT','Ort aus Instanz');
$days=[];
$codes=[61,63,80,81,71,85,86];
for($i=0;$i<7;$i++){
 $days[]=['day'=>date('Y-m-d',time()+86400*$i),'tmax'=>7+$i,'tmin'=>-2+$i,
   'rain'=>1.2+($i*0.5),'rainN'=>24,'sun'=>7200,'sunN'=>24,'prob'=>30+($i*8), 'wind'=>20, 'wind_dir'=>225.0,
   'ghi'=>0.83,'ghiN'=>24,'noon'=>['ww'=>$codes[$i],'cloud'=>88]];
}
$ref=new ReflectionMethod($mod,'dwDailyHtml');
$html=$ref->invoke($mod,$days,[],true,time(),'DORFCHEMNITZ','O013',time());
function test(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
test(substr_count($html,'<article class="dwx-weekday')===7,'seven daily columns');
test(str_contains($html,'grid-template-columns:repeat(7,92px)'), 'narrower columns have fixed 92px width');
test(substr_count($html,'class="dwx-week-bar"')===7,'seven temperature bars');
test(substr_count($html,'class="dwx-week-rainrisk"')===7,'rain probability retained');
test(substr_count($html,'class="dwx-week-rainamount"')===7,'rain amount retained');
test(!str_contains($html,'class="dwx-week-description"'),'no text below weather icons');
test(substr_count($html,'class="dwx-week-icon')===7,'all seven weather icons retained');
test(str_contains($html,'title="Leichter Regen"') && str_contains($html,'aria-label="Leichter Regen"'),'weather state available on hover and for screen readers');
test(substr_count($html,'class="dwx-week-ghi"')===7,'irradiation retained');
test(substr_count($html,'class="dwx-week-value"')===14,'sun and wind retained');
test(str_contains($html,'class="dwx-week-num"') && str_contains($html,'class="dwx-week-unit"'),'units independently sized');
test(str_contains($html,'Wind aus SW'),'wind direction retained');
test(str_contains($html,'Ort aus Instanz'),'dynamic location');
test(str_contains($html,'DORFCHEMNITZ (O013)'),'source retained');
test(str_contains($html,'Keine Warnungen'),'warnings retained');
test(str_contains($html,'höchstes stündliches Regenrisiko'),'risk nuance retained');
test(str_contains($html,'seitlich wischen'),'mobile scroll hint');
// Today's column is the only navigable one, even without a hook (in the master tile).
test(substr_count($html, 'data-dwm-nav="hour"')===1,'today marked for dashboard navigation');
test(substr_count($html, '<article class="dwx-weekday dwx-weekday-today"')===1,'today CSS and interactive column');
test(str_contains($html, 'role="button" tabindex="0"'),'keyboard accessible fallback without hook');
// With an active instance hook, Today's column is a real hyperlink in the standalone tile.
$token=str_repeat('c',64);
$withHook=$ref->invoke($mod,$days,[],true,time(),'DORFCHEMNITZ','O013',time(), '', '/hook/dwd-weather-9903', $token, true, 34567);
$hourKey=hash_hmac('sha256','dwd-hour-only-v1',$token);
test(str_contains($withHook, 'dwd_view=hour&amp;dwd_key='.$hourKey),'today has read-only hourly HMAC link');
test(substr_count($withHook, '<a class="dwx-weekday dwx-weekday-today"')===1,'exactly one clickable today column');
test(substr_count($withHook, '<article class="dwx-weekday"')===6,'six remaining days are not links');
test(str_contains($withHook, 'title="24-Stunden-Vorhersage öffnen"'),'click affordance describes target');
test(str_contains($withHook, 'target="_blank" rel="noopener noreferrer"'),'standalone link opens securely in new tab');
test(str_contains($html,'is-showers') && str_contains($html,'is-snow-showers'),'forecast uses new icon variants');
// Days with missing values must never fabricate temperatures or wind directions.
$days[0]['tmin']=null; $days[0]['tmax']=null; $days[0]['wind_dir']=null;
$noData=$ref->invoke($mod,$days,[],true,time(),'DORFCHEMNITZ','O013',time());
test(substr_count($noData,'class="dwx-week-bar"')===6,'missing temperatures handled');
test(substr_count($noData,'Wind aus SW')===6,'missing direction handled');
// DWD MOSMIX wind-direction DD parsed as degrees from north.
$steps=[];for($h=0;$h<24;$h++) $steps[]='<dwd:TimeStep>'.gmdate('Y-m-d\TH:i:s\Z',1700000000+$h*3600).'</dwd:TimeStep>';
$forecast=static fn(string $param,string $val):string=>'<dwd:Forecast dwd:elementName="'.$param.'"><dwd:value>'.implode(' ',array_fill(0,24,$val)).'</dwd:value></dwd:Forecast>';
$xml='<kml>'.implode('',$steps).$forecast('TTT','280.15').$forecast('DD','225').$forecast('FF','4').'</kml>';
$rows=(new ReflectionMethod($mod,'dwReadMosmix'))->invoke($mod,$xml);
test(count($rows)===24,'MOSMIX 24 hours parsed');
test(($rows[0]['wind_dir']??null)===225.0,'MOSMIX DD parsed');
file_put_contents(getenv('DWD_WEEK_PREVIEW_OUT') ?: sys_get_temp_dir().'/DWD_7Tage_V1_1_5_Vorschau.html',
  '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>7-Tage-Vorschau 1.1.5</title></head><body style="margin:0;padding:22px;background:#090c0f;">'.$html.'</body></html>');
echo "Seven-day layout: PASS\n";
