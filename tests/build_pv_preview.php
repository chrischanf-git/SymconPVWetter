<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';
date_default_timezone_set('Europe/Berlin');
$mod = new DWDWeather(9170);
$mod->SetTestProperty('DW_ORT','Niederdorf / Erzgebirge');
$mod->SetTestProperty('DW_PV_KWP',22.5);
$mod->SetTestProperty('DW_PV_TILT',25);
$mod->SetTestProperty('DW_PV_AZIMUTH',20);
$mod->SetTestProperty('DW_PV_PR',0.82);
$base=(int)ceil(time()/3600)*3600;
$pvRows=[];$joined=[];
$factors=[.78,1.03,.64,.92,1.09,.55,.97,.82,1.01];
$today=(int)strtotime('today 00:00:00');
for($h=0;$h<192;$h++){
    $ts=$base+$h*3600;
    $timeInDay=(int)date('G',$ts);
    $dayOffset=(int)floor(($ts-$today)/86400);
    $f=$factors[max(0,min(count($factors)-1,$dayOffset))];
    $solar=max(0,sin(($timeInDay-7)/9*pi()));
    $gti=$solar*(430*$f);
    $energy=22.5*$gti/1000*0.82*0.92;
    $icon=$energy*1.035; $ecmwf=$energy*.95;
    $pvRows[]=['ts'=>$ts,'pv_kwh'=>$energy,'pv_icon_kwh'=>$icon,'pv_ecmwf_kwh'=>$ecmwf,'gti_wm2'=>$gti];
    if($h<24){
       $joined[]=['ts'=>$ts,'mos'=>['ghi'=>$gti*.8],
           'icon'=>['ghi'=>$gti*.97],'ecmwf'=>['ghi'=>$gti*.93]];
    }
}
$ref=new ReflectionMethod($mod,'dwPvHtml');
$info=['icon'=>['fresh'=>true,'cached_after_error'=>false], 'ecmwf'=>['fresh'=>true,'cached_after_error'=>false]];
$html=$ref->invoke($mod,$pvRows,$joined,[],true,time()-300,'DORFCHEMNITZ','O013',time()-360,$info);
$outerCSS='<style>html,body{margin:0;background:#0b0d0f;color:#e7e9ed;font-family:system-ui,sans-serif}.preview{max-width:1050px;margin:auto;padding:15px 20px 26px}.demo-title{display:flex;align-items:baseline;justify-content:space-between;gap:14px;flex-wrap:wrap;color:#89949f;font-size:11px;margin-bottom:12px}.demo-title strong{color:#c2cbd3;font-size:12px}@media(max-width:560px){.preview{padding:8px}}</style>';
$doc='<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>PV-Ertragsprognose V1.1.17 – Designvorschau</title>'.$outerCSS.'</head><body><main class="preview"><div class="demo-title"><strong>04 · PV-Ertragsprognose</strong><span>Designvorschau · simulierte Daten</span></div>'.$html.'</main></body></html>';
file_put_contents(__DIR__.'/../../DWD_PV_Ertragsprognose_V1_1_17_Vorschau.html',$doc);
$missingRows=array_slice($pvRows,0,26);
$stale=$ref->invoke($mod,$missingRows,$joined,[],false,time()-7200,'DORFCHEMNITZ','O013',time()-7300, ['icon'=>['fresh'=>false],'ecmwf'=>['fresh'=>false]]);
file_put_contents(__DIR__.'/../../DWD_PV_Ertragsprognose_V1_1_17_Fehlende_Daten.html', '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$outerCSS.'</head><body><main class="preview">'.$stale.'</main></body></html>');
// Panel HTML in the actual HTML-SDK dashboard uses the same renderer as the standalone tile.
$master=file_get_contents(__DIR__.'/../DWDWeather/dashboard.html');
$master=str_replace('__DWD_DASHBOARD_DATA__', json_encode(['configured'=>true,'location'=>'Niederdorf / Erzgebirge','updated'=>date('d.m.Y H:i').' Uhr','quality'=>'Wetter und PV bereit','items'=>[
  ['key'=>'pv','title'=>'PV-Ertragsprognose','shortTitle'=>'PV-Ertrag','icon'=>'☼','metric'=>'32,5','unit'=>'kWh nächste 24 h','description'=>'22,5 kWp · 25° · Azimut +20°','footer'=>'Ertrag heute · morgen · 7 Tage','html'=>$html],
]],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP),$master);
file_put_contents(__DIR__.'/../../DWD_PV_Ertragsprognose_V1_1_17_Hauptkachel.html',$master);
echo "PV previews generated\n";
