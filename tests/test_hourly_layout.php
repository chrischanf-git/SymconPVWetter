<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';
$mod=new DWDWeather(9917);
$mod->SetTestProperty('DW_ORT','Niederdorf / Erzgebirge');
$mod->SetTestProperty('DW_LAT',50.7242);
$mod->SetTestProperty('DW_LON',12.7834);
function check(bool $ok,string $why):void {if (!$ok)throw new RuntimeException('Stunden-Test FEHLER: '.$why);}
function createHourlySeries(int $now):array {
    $begin=(int)(floor($now/3600)*3600+3600);
    $joined=[];
    for($i=0;$i<72;$i++){
        $ts=$begin+3600*$i;
        $hour=(int)date('G',$ts);
        $temp=2.8+2.8*sin(($hour-6)/24*2*M_PI)+.3*sin($i/2);
        $rain=($i>=3 && $i<=8)?[3=>0.2,4=>0.8,5=>1.4,6=>0.6,7=>0.3,8=>0.1][$i]:($i>=19&&$i<=21?.4:0);
        $sun=($hour>=9&&$hour<=15)?1800+900*sin(($hour-9)/7*M_PI):0;
        $ghi=($hour>=8&&$hour<=17)?max(0,250*sin(($hour-8)/10*M_PI)):0;
        $ww=$rain>=1 ? 63 : ($rain>0 ? 80 : ($hour>=9&&$hour<=13?2:3));
        $mos=['temp'=>$temp,'rain'=>$rain,'prob'=>$rain>0?min(95,35+round($rain*37)):7,
              'sun'=>$sun,'ghi'=>$ghi,'wind'=>5+abs(7*sin($i/5)),'wind_dir'=>210+$i%40,
              'ww'=>$ww,'cloud'=>$rain>0?93:($ghi>100?35:60)];
        $icon=['temp'=>$temp+.7,'rain'=>$rain*.7,'ghi'=>$ghi*1.1,'wind'=>13,'ww'=>$ww,'sun'=>null];
        $ecmwf=['temp'=>$temp-.5,'rain'=>$rain*1.5,'ghi'=>$ghi*.85,'wind'=>10,'ww'=>$ww,'sun'=>null];
        $joined[]=['ts'=>$ts,'mos'=>$mos,'icon'=>$icon,'ecmwf'=>$ecmwf];
    }
    return $joined;
}
$blocksMethod=new ReflectionMethod($mod,'dwHourlyCompactBlocks');
foreach (['2026-11-28 00:04:00','2026-11-28 08:15:00','2026-11-28 17:20:00','2026-11-28 23:50:00','2026-03-29 01:15:00','2026-10-25 01:15:00'] as $moment) {
    $now=strtotime($moment);
    $joined=createHourlySeries($now);
    $blocks=$blocksMethod->invoke($mod,$joined,$now);
    $tz=new DateTimeZone('Europe/Berlin');
    $end=(new DateTimeImmutable('@'.$now))->setTimezone($tz)->setTime(0,0)->modify('+2 days')->getTimestamp();
    check(count($blocks)>=13 && count($blocks)<=26,'dynamische Spaltenanzahl '.$moment.' = '.count($blocks));
    check($blocks[0]['active_from']===$now,'erster Restzeitpunkt '.$moment);
    check(end($blocks)['end']===$end,'morgiges Tagesende 00 Uhr '.$moment);
    check($blocks[0]['start'] <= $now,'erste Uhrzeit ist Startzeit '.$moment);
    check($blocks[0]['end'] > $now,'erster Zeitblock gueltig '.$moment);
    foreach ($blocks as $i=>$block) {
        check($block['end'] <= $end,'keine Zukunft ueber morgiges Tagesende hinaus');
        if ($i>0)check($block['start'] >= $blocks[$i-1]['start'],'Fenster zeitlich sortiert');
        check(is_numeric($block['rain']),'gueltiger Regen bleibt numerisch');
    }
}

$extMethod = new ReflectionMethod($mod,'dwHourlyDailyExtrema');
$fixedNow = strtotime('2026-11-28 17:20:00');
$fixedRows = [
    ['ts'=>strtotime('2026-11-28 12:00:00'),'mos'=>['temp'=>99]],  // earlier today: ignore
    ['ts'=>strtotime('2026-11-28 18:00:00'),'mos'=>['temp'=>-2.3]],
    ['ts'=>strtotime('2026-11-28 20:00:00'),'mos'=>['temp'=>4.6]],
    ['ts'=>strtotime('2026-11-28 23:00:00'),'mos'=>['temp'=>-4.7]],
    ['ts'=>strtotime('2026-11-29 00:00:00'),'mos'=>['temp'=>-8.2]],
    ['ts'=>strtotime('2026-11-29 10:00:00'),'mos'=>['temp'=>14.4]],
    ['ts'=>strtotime('2026-11-29 18:00:00'),'mos'=>['temp'=>null]],
    ['ts'=>strtotime('2026-11-30 00:00:00'),'mos'=>['temp'=>100]], // day after: ignore
];
$ext = $extMethod->invoke($mod,$fixedRows,$fixedNow);
check($ext['today']['max']===4.6 && $ext['today']['max_ts']===strtotime('2026-11-28 20:00:00'),'heutiges Maximum nur ab jetzt und Uhrzeit');
check($ext['today']['min']===-4.7 && $ext['today']['min_ts']===strtotime('2026-11-28 23:00:00'),'heutiges Minimum auch negativ');
check($ext['tomorrow']['max']===14.4 && $ext['tomorrow']['min']===-8.2,'morgen Maximum und Minimum getrennt');
check($ext['tomorrow']['min_ts']===strtotime('2026-11-29 00:00:00'),'Morgen beginnt mit 00:00');
check($ext['tomorrow']['max_ts']===strtotime('2026-11-29 10:00:00'),'Morgen Uhrzeit der Maximumprognose');
$none = $extMethod->invoke($mod,[],$fixedNow);
check($none['today']['max']===null && $none['tomorrow']['min']===null,'keine Prognose ist nicht 0 Grad');

$now=time();$joined=createHourlySeries($now);
$blocks=$blocksMethod->invoke($mod,$joined,$now);
$warnings=[];$sourceInfo=['ICON-D2'=>['fresh'=>true,'error'=>'','cached_after_error'=>false],
'ECMWF'=>['fresh'=>true,'error'=>'','cached_after_error'=>false]];
$render=new ReflectionMethod($mod,'dwHourlyHtml');
$html=$render->invoke($mod,$joined,$warnings,true,time(),'DORFCHEMNITZ','O013',time(),'', $sourceInfo);
check(str_contains($html,'24-Stunden-Vorhersage'),'stabile Navigation: Titel 24h');
check(str_contains($html,'Rest heute + morgen bis 00:00 Uhr'),'Horizontext');
check(str_contains($html,'Niederdorf / Erzgebirge'),'dynamischer Ort');
check(substr_count($html,'class="dwx-hours-slot')===count($blocks),'dynamische Zeitfensterzahl');
check(substr_count($html,'class="dwx-hours-metric blue"')===count($blocks),'Regenrisiko unten, Regenmenge nur im SVG');
check(!str_contains($html,'title="Niederschlagsmenge im 2-h-Fenster"'),'keine doppelte Regenmenge in unteren Spalten');
check(substr_count($html,'class="dwx-hour-extreme')===4,'vier Temperatur-Extrema in der Kopfleiste');
check(substr_count($html,'class="reading"')===4,'Zeit steht in derselben Zeile wie die Temperatur');
check(preg_match('/class="reading"><strong class="value">[^<]+<small>.*?<\/strong><span class="clock"><time[^>]+>\d\d:\d\d<\/time><\/span><\/span>/s', $html) === 1,'Zeit unmittelbar hinter dem Temperaturwert');
check(substr_count($html,'class="dwx-hours-daygroup"')===2,'zwei kompakte Tagesgruppen');
check(substr_count($html,'class="dwx-hours-dayvalues"')===2,'Max/Min je Tagesgruppe');
check(str_contains($html,'Heute · Rest') && str_contains($html,'Morgen'),'beide Tage in der Kopfleiste');
check(str_contains($html,'Höchsttemperatur') && str_contains($html,'Tiefsttemperatur'),'Extrema benannt');
check(substr_count($html,'class="dwx-hour-kpi"')===4,'vier bisherige 24h-Wetterkennzahlen vorhanden');
check(str_contains($html,'Nächste volle Stunde') && str_contains($html,'Regen nächste 24 h') &&
      str_contains($html,'Sonne nächste 24 h') && str_contains($html,'Globalstrahlung nächste 24 h'),'alle bisherigen Kennzahlen sichtbar');
$kpiPos = strpos($html,'class="dwx-hours-kpis"');
$detailPos = strpos($html,'<details class="dwx-hours-more"');
check($kpiPos !== false && $detailPos === false,'24h-Kennzahlen bleiben sichtbar; Detailbereich entfällt');
check(substr_count($html,'class="dwx-hours-metric gold"')===count($blocks),'Sonne pro Fenster');
check(str_contains($html,'class="dwx-rain-baseline"'),'Regen-Basislinie');
check(substr_count($html,'class="dwx-rain-value"')===count($blocks),'numerischer Regenwert im SVG pro Fenster');
check(str_contains($html,'class="dwx-rain-bar"'),'Niederschlagsbalken');
check(substr_count($html,'class="dwx-rain-value" data-dwd-point-key=')===count($blocks),'Jedes 2h-Zeitfenster inkl. 0 mm hat einen auswählbaren Regenwert');
check(str_contains($html,'<title>Regen '),'Regen-SVG hat richtige Zeit und Einheit im Tooltip');
check(str_contains($html,'<circle data-dwd-point-key='),'Temperaturpunkte nach Zeitfenster verknüpft');
check(str_contains($html,'dwx-hours-chart'),'Temperatur und Regen SVG');
check(str_contains($html,'Keine Warnungen'),'Warnstatus erhalten');
check(!str_contains($html,'Modelle, Diagramme') && !str_contains($html,'Wettervorschau im 2-Stunden-Raster'),'Detailabschnitt ganz entfernt');
check(!str_contains($html,'Temperaturvergleich') && !str_contains($html,'Niederschlagsvergleich'),'Zusatzdiagramme in 24h entfallen');
check(str_contains($html,'Sonnenscheindauer') && str_contains($html,'Globalstrahlung'),'sichtbare Wetterwerte bleiben');
check(!str_contains($html,'dwx-hours-morebody'),'keine leeren Detailcontainer');
check(str_contains($html,'DORFCHEMNITZ (O013)'),'Quellenangaben');
check(str_contains($html,'is-showers') && str_contains($html,'is-night'),'SVGs und Nachtvariante');
// In Zeitspalten darf nur die Startzeit stehen; Endzeiten sind im title / in Details.
preg_match('/<div class="dwx-hours-time"[^>]*>([^<]*)<small>/', $html, $m);
check(isset($m[1]) && preg_match('/^\d\d:\d\d$/',$m[1])===1,'ausschliesslich Startuhrzeit im sichtbaren Label');
// Fehlender Stundenwert darf nicht als Null dargestellt werden.
$joined[0]['mos']['rain']=null;
$bad=$render->invoke($mod,$joined,$warnings,true,time(),'DORFCHEMNITZ','O013',time(),'', $sourceInfo);
check(str_contains($bad,'class="dwx-rain-value"'),'SVG zeigt auch fehlende Regenwerte');
$document='<!doctype html><html lang="de"><head><meta charset="utf-8">' .
'<meta name="viewport" content="width=device-width,initial-scale=1"><title>DWD Stundenansicht · Designvorschau V1.1.12</title>' .
'</head><body style="margin:0;background:#090b0d;color:#f1f2f3;font-family:system-ui,sans-serif">' .
'<div style="max-width:1160px;margin:18px auto;padding:0 12px">' .
'<div style="color:#bfa573;font-size:11px;letter-spacing:.12em;font-weight:700;margin:0 0 10px">' .
'VISUELLE VORSCHAU · SIMULIERTE DATEN · KEINE LIVE-DWD-WERTE</div>' . $html .
'</div></body></html>';
$path=getenv('DWD_HOUR_PREVIEW_OUT') ?: '/mnt/data/DWD_24Stunden_V1_1_14_Layout_Vorschau.html';
file_put_contents($path,$document);
echo "Heute+Morgen-Stundenansicht inkl. Mitternacht / DST: PASS; $path\n";
