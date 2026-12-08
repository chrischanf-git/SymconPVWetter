<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';
date_default_timezone_set('Europe/Berlin');
$mod = new DWDWeather(9180);
$mod->SetTestProperty('DW_ORT', 'Beispielstandort');
$mod->SetTestProperty('DW_PV_KWP', 22.5);
$mod->SetTestProperty('DW_PV_TILT', 25);
$mod->SetTestProperty('DW_PV_AZIMUTH', 20);
$mod->SetTestProperty('DW_PV_PR', 0.82);
$now=time();
$base=(int)ceil($now/3600)*3600;
$pvRows=[];$joined=[];
$patterns=[.80,1.0,.7,.96,1.05,.62,.84,.92,.77];
for ($i=0;$i<200;$i++) {
    $ts=$base+$i*3600;
    $hr=(int)date('G',$ts);
    $d=max(0,min(count($patterns)-1,(int)floor(($ts-strtotime('today 00:00:00'))/86400)));
    $sun=max(0.0,sin(($hr-7)/10*pi()));
    $gti=480*$sun*$patterns[$d];
    $energy=22.5*$gti/1000*0.82;
    $pvRows[]=['ts'=>$ts,'pv_kwh'=>$energy,'pv_icon_kwh'=>$energy*1.05,
        'pv_ecmwf_kwh'=>$energy*.96,'gti_wm2'=>$gti, 'basis'=>'ICON-D2'];
    if($i<24)$joined[]=['ts'=>$ts,'mos'=>['ghi'=>$gti*.91],
        'icon'=>['ghi'=>$gti*.97], 'ecmwf'=>['ghi'=>$gti*.94]];
}
$factor=1.043;
$series=(new ReflectionMethod($mod,'dwPVPowerSeries'))->invoke($mod,$pvRows,$factor,$now);
$summary=(new ReflectionMethod($mod,'dwPVPowerSummary'))->invoke($mod,$series,$now);
$info=['icon'=>['fresh'=>true,'cached_after_error'=>false,'ts'=>$now-450],
       'ecmwf'=>['fresh'=>true,'cached_after_error'=>false,'ts'=>$now-600]];
$quality=['code'=>1,'details'=>'Normalbetrieb'];
$html=(new ReflectionMethod($mod,'dwPvHtml'))->invoke($mod,$pvRows,$joined,[],true,$now-380,
    'Beispiel-Punkt','O013',$now-420,$info,[
    'series'=>$series,'summary'=>$summary,'reading'=>['power'=>4.1],
    'quality'=>$quality,'info'=>$info,'factor'=>$factor]);
$css='<style>html,body{margin:0;background:#0b0d10;color:#e2e5e9;font-family:system-ui,-apple-system,Segoe UI,sans-serif}.preview{max-width:1100px;margin:0 auto;padding:18px}.preview-info{margin-bottom:11px;display:flex;gap:12px;justify-content:space-between;flex-wrap:wrap;color:#a5afbb;font-size:11px}@media(max-width:560px){.preview{padding:8px}}</style>';
$head='<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$css.'</head><body>';
$doc=$head.'<main class="preview"><div class="preview-info"><span>PV-Prognose – Ertrag & Leistung</span><span>Designvorschau · Simulierte Wetter- und PV-Daten</span></div>'.$html.'</main></body></html>';
file_put_contents(__DIR__.'/../../DWD_PV_Kombiniert_V1_1_18_Vorschau.html',$doc);
$master=file_get_contents(__DIR__.'/../DWDWeather/dashboard.html');
$items=[
 ['key'=>'week','title'=>'10-Tage-Wetter','shortTitle'=>'10 Tage','icon'=>'☀','metric'=>'3','unit'=>'°C','description'=>'Wetter nach Tagen','footer'=>'MOSMIX','html'=>'<div class="dwx">Beispieldaten zur 10-Tage-Vorhersage</div>'],
 ['key'=>'hour','title'=>'24-Stunden-Wetter','shortTitle'=>'24 Stunden','icon'=>'◷','metric'=>'3','unit'=>'°C','description'=>'Stundenprognose','footer'=>'DWD','html'=>'<div class="dwx">Stundenprognose</div>'],
 ['key'=>'warnings','title'=>'Wetterwarnungen','shortTitle'=>'Warnungen','icon'=>'!','metric'=>'Warnungsfrei','unit'=>'','description'=>'Aktueller Status','footer'=>'DWD','html'=>'<div class="dwx">Keine aktiven Warnungen in dieser Vorschau</div>'],
 ['key'=>'pv','title'=>'PV-Prognose · Ertrag & Leistung','shortTitle'=>'PV-Prognose','icon'=>'☼','metric'=>number_format((float)$summary['rolling_24h_kwh'],1,',','.'),'unit'=>'kWh nächste 24 h','description'=>'22,5 kWp · nächste volle Stunde '.number_format($summary['next_full_hour_mean_w'],0,',','.').' W','footer'=>'Ertrag & Leistung · 7 Tage / 24 h','spark'=>array_slice(array_column($series,'forecast_power_w'),1,24),'html'=>$html],
 ['key'=>'models','title'=>'Wettermodelle im Vergleich','shortTitle'=>'Modelle','icon'=>'≋','metric'=>'3 / 3','unit'=>'Modelle verfügbar','description'=>'MOSMIX · ICON-D2 · ECMWF','footer'=>'Modellqualität','html'=>'<div class="dwx">Modellvergleich</div>'],
 ['key'=>'reality','title'=>'PV-Prognose & Ist','shortTitle'=>'PV-Ist','icon'=>'↗','metric'=>'4,1','unit'=>'kWh heute erzeugt','description'=>'Erzeugung und Lernfaktor','footer'=>'Tagesdaten','html'=>'<div class="dwx">Istvergleich</div>'],
];
$payload=['configured'=>true,'location'=>'Beispielstandort','updated'=>date('d.m.Y H:i').' Uhr','quality'=>'Wetter und PV bereit','items'=>$items];
$master=str_replace('__DWD_DASHBOARD_DATA__',json_encode($payload,
    JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS),$master);
file_put_contents(__DIR__.'/../../DWD_Hauptkachel_V1_1_18_Vorschau.html',$master);
echo 'Two combined PV previews created'.PHP_EOL;
