<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';
date_default_timezone_set('Europe/Berlin');
$mod=new DWDWeather(9190);
$mod->SetTestProperty('DW_ORT','Beispielstadt <>');
$mod->SetTestProperty('DW_PV_KWP',6.7);
$mod->SetTestProperty('DW_PV_TILT',45);
$mod->SetTestProperty('DW_PV_AZIMUTH',45);
$mod->SetTestProperty('DW_PV_PR',0.82);
$ref=new ReflectionMethod($mod,'dwPvHtml');
$base=(int)ceil(time()/3600)*3600;
$rows=[];
$joined=[];
for($i=0;$i<192;$i++){
  $ts=$base+$i*3600;
  $gti=max(0.0,sin((float)date('G',$ts)/24*M_PI)*400);
  $rows[]=['ts'=>$ts,'pv_kwh'=>$gti*0.005,'pv_icon_kwh'=>$gti*0.0054,'pv_ecmwf_kwh'=>$gti*0.0048,'gti_wm2'=>$gti];
  if($i<24)$joined[]=['ts'=>$ts,'mos'=>['ghi'=>$gti*.9],'icon'=>['ghi'=>$gti],'ecmwf'=>['ghi'=>$gti*.92]];
}
$info=['icon'=>['fresh'=>true,'cached_after_error'=>false], 'ecmwf'=>['fresh'=>true,'cached_after_error'=>false]];
$out=$ref->invoke($mod,$rows,$joined,[],true,time(),'O013','O013',time(),$info);
$check=static function(bool $b,string $msg):void{if(!$b)throw new RuntimeException('PV test failed: '.$msg);};
$check(str_contains($out,'class="dwx dwx-pvf"'),'Dedicated PV tile');
$check(str_contains($out,'Beispielstadt &lt;&gt;')&&!str_contains($out,'Beispielstadt <>'),'Dynamic escaped location');
$check(str_contains($out,'6,7 kWp')&&str_contains($out,'45° Dachneigung')&&str_contains($out,'Südwest'),'Dynamic PV parameters');
$check(str_contains($out,'PR 82 %'),'PR preserved in details');
$check(str_contains($out,'Ertrag · nächste 24 Stunden')&&str_contains($out,'Heute noch')&&str_contains($out,'Morgen')&&str_contains($out,'Nächste 168 h'),'Four main sums');
$check(str_contains($out,'Ø PV-Leistung')&&str_contains($out,'Einstrahlung Modulfläche'),'Two hourly metrics');
$check(substr_count($out,'class="dwx-pvf-day')>=7,'Seven day columns');
$check(substr_count($out,'class="dwx-pvf-bar"')===7,'Seven bar charts');
$check(substr_count($out,'<tr><th>')===8,'Full ICON/ECMWF daily table');
$check(str_contains($out,'Globalstrahlung – nächste 24 h')&&str_contains($out,'MOSMIX / ICON / ECMWF'),'Solar chart preserved');
$check(str_contains($out,'Nicht als garantierter Ertrag')&&str_contains($out,'AC-Limit')===false,'Method notes present');
$check(substr_count($out,'<details class="dwx-pvf-details"')===2,'Two native disclosure sections');
$check(str_contains($out,'O013'),'Source preserved');
$missing=$ref->invoke($mod,array_slice($rows,0,24),$joined,[],false,0,'O013','O013',0,['icon'=>['fresh'=>false],'ecmwf'=>['fresh'=>false]]);
$check(str_contains($missing,'Solarprognose nicht verfügbar')&&str_contains($missing,'Noch keine aktuellen'),'Missing forecast notice');
$check(str_contains($missing,'Für 7 Tage fehlen Modellstunden')&&str_contains($missing,'–'),'Seven days missing not zero');
$check(!str_contains($missing,'22,5 kWp'),'No hardcoded installed power');
$now=time();
$makeSeries=new ReflectionMethod($mod,'dwPVPowerSeries');
$powerSeries=$makeSeries->invoke($mod,$rows,1.0,$now);
$makeSummary=new ReflectionMethod($mod,'dwPVPowerSummary');
$powerSummary=$makeSummary->invoke($mod,$powerSeries,$now);
$combined=$ref->invoke($mod,$rows,$joined,[],true,$now,'O013','O013',$now,$info,[
    'series'=>$powerSeries,'summary'=>$powerSummary,
    'reading'=>['power'=>3.8], 'factor'=>1.0,
    'quality'=>['code'=>1,'details'=>'OK'],'info'=>$info
]);
$check(str_contains($combined,'PV-Prognose · Ertrag &amp; Leistung'),'Merged title');
$check(str_contains($combined,'dwx-pvf-bars')&&str_contains($combined,'dwx-pvcp-chart'),'Both charts in one tile');
$check(str_contains($combined,'data-dwd-point-key=') && str_contains($combined,'<circle data-dwd-point-key='), 'PV-Leistungsdiagramme tragen Auswahl-Zeitstempel');
$check(str_contains($combined,'3.800')&&str_contains($combined,'Leistung live'),'Live power kept');
$check(str_contains($combined,'Stundenwerte, Kurzfrist-Ertrag')&&substr_count($combined,'class="dwx-solar"')===24,'24 model rows preserved');
$check(str_contains($combined,'PV-Lernfaktor')&&str_contains($combined,'3 h ab jetzt'),'Rolling energy and factor preserved');
$check(str_contains($combined,'Globalstrahlung')&&str_contains($combined,'ICON-D2 / ECMWF · Tageswerte'),'Existing energy details preserved');
$invalid=$ref->invoke($mod,$rows,$joined,[],false,$now,'O013','O013',$now,$info,[
    'series'=>$powerSeries,'summary'=>$powerSummary,
    'reading'=>['power'=>3.8], 'factor'=>1.0,
    'quality'=>['code'=>0,'details'=>'invalid'],'info'=>$info
]);
$check(str_contains($invalid,'Keine Automationsfreigabe')&&str_contains($invalid,'Keine gültige Leistungsreihe'),'Safety: no stale power chart when invalid');
echo "PV layout tests: PASS\n";
