<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
require __DIR__ . '/MockSymcon.php';
require __DIR__ . '/../DWDWeather/module.php';
function chk(bool $ok, string $why): void {
    if (!$ok) throw new RuntimeException('Außentemperatur-Test: ' . $why);
    echo 'OK ' . $why . "\n";
}
function fakeSensor(int $id, int $type, string $name, mixed $value, int $timestamp): void {
    $GLOBALS['mockObjects'][$id] = ['ObjectType'=>2,'ObjectID'=>$id,'ParentID'=>4,
        'ObjectIdent'=>'sensor_'.$id,'ObjectName'=>$name,'VariableType'=>$type,
        'VariableUpdated'=>$timestamp];
    $GLOBALS['mockValues'][$id] = $value;
}
$now = time();
fakeSensor(30101,2,'Garten-Thermometer',8.4,$now-120);
fakeSensor(30102,1,'Garagenthermometer',10,$now-1800);
fakeSensor(30103,2,'Nordseite <Test>',-14.0,$now-4800);
fakeSensor(30104,3,'Falscher Datentyp','13.2',$now-20);
fakeSensor(30105,2,'Noch nie aktualisiert',2.3,0);
fakeSensor(30106,2,'Zukünftige Zeit',5.8,$now+600);
$mod=new DWDWeather(9413);
$initial=new ReflectionProperty(IPSModuleStrict::class,'properties');
chk($initial->getValue($mod)['DW_AUSSENTEMP_SENSOREN']==='[]','Sensorliste ist bei neuer Instanz leer');
$props=[
 'DW_ORT'=>'Demo-Standort', 'DW_LAT'=>50.7242,'DW_LON'=>12.7834,
 'DW_WARNCELL_ID'=>'114521000','DW_WARNGEBIET_NAME'=>'Erzgebirgskreis',
 'DW_PV_KWP'=>6.7,'DW_PV_TILT'=>45,'DW_PV_AZIMUTH'=>45,'DW_PV_PR'=>.82,
 'DW_PV_ID_TAGESERTRAG'=>50101,'DW_PV_ID_GESAMTERTRAG'=>50102,'DW_PV_ID_LEISTUNG'=>50103,
 'DW_PV_UNIT_TAGESERTRAG'=>'Wh','DW_PV_UNIT_GESAMTERTRAG'=>'Wh','DW_PV_UNIT_LEISTUNG'=>'W',
 'DW_AUSSENTEMP_SENSOREN'=>json_encode([['VariableID'=>30101],['VariableID'=>30102],['VariableID'=>30103],['VariableID'=>30104],['VariableID'=>30105],['VariableID'=>30106],['VariableID'=>30101],['VariableID'=>99999]])
];
foreach ($props as $key=>$value) $mod->SetTestProperty($key,$value);
$mod->ApplyChanges();
chk($mod->status===102,'Außentemperatur ist optional und verhindert keinen aktiven Modulstatus');
chk($mod->timers['OutdoorTempTimer']['interval']===60000,'Sensorwerte werden ohne Webabruf minütlich geprüft');
$readingMethod=new ReflectionMethod($mod,'dwOutdoorTemperatureData');
$reading=$readingMethod->invoke($mod,$now);
chk($reading['totalCount']===7,'Konfigurierte Sensoren werden nur einmal berücksichtigt');
chk($reading['validCount']===2,'Nur zwei aktuelle, numerische Temperaturen werden berücksichtigt');
chk(abs($reading['mean']-9.2)<0.000001,'Mittelwert 8.4 und 10.0 = 9.2 °C, auch bei Integer-Variable');
chk(str_contains($reading['rows'][2]['reason'],'Älter'),'60-Minuten-Ausschluss zeigt verständlichen Grund');
chk(!$reading['rows'][3]['valid'] && !$reading['rows'][4]['valid'] && !$reading['rows'][5]['valid'], 'Ungültiger Typ, fehlendes Update und Zukunftszeit ausgeschlossen');
$widgetMethod=new ReflectionMethod($mod,'dwOutdoorTemperatureHtml');
$widget=$widgetMethod->invoke($mod,$reading);
chk(str_contains($widget,'9,2') && !str_contains($widget,'2/7 gültig'),'Kopf zeigt nur Mittelwert, ohne Sensoranzahl');
chk(str_contains($widget,'<summary') && str_contains($widget,'<details'),'Temperatur per HTML-Details ohne JavaScript anklickbar');
chk(str_contains($widget,'im Mittelwert') && !str_contains($widget,'class="dwx-outdoor-count"'),'Sensor-Gültigkeit nur im aufklappbaren Bereich');
chk(str_contains($widget,'Nordseite &lt;Test&gt;') && !str_contains($widget,'Nordseite <Test>'),'Variablennamen werden HTML-escaped');
chk(str_contains($widget,'im Mittelwert') && str_contains($widget,'Älter als 60 Minuten'),'Popup unterscheidet eingeschlossene und ausgeschlossene Sensoren');
chk(GetValue($mod->GetIDForIdent('DWD_AUSSENTEMP_IST_VALID'))===true,'Gültigkeitsvariable TRUE');
chk(abs(GetValue($mod->GetIDForIdent('DWD_AUSSENTEMP_IST_C'))-9.2)<.001,'Automationsvariable enthält Mittelwert');
chk(GetValue($mod->GetIDForIdent('DWD_AUSSENTEMP_IST_ANZAHL'))===2,'Automationsvariable Anzahl 2');
$atBoundary=$now-3600;
fakeSensor(30101,2,'Garten-Thermometer',5.4,$atBoundary);
$edge=$readingMethod->invoke($mod,$now);
chk($edge['validCount']===2,'Genau 60 Minuten altes Update ist noch gültig');
$GLOBALS['mockObjects'][30101]['VariableUpdated']=$now-3601;
$edge=$readingMethod->invoke($mod,$now);
chk($edge['validCount']===1 && $edge['mean']===10.0,'Älter als 60 Minuten wird ausgeschlossen');
// Test HTML-24h mit Sensorinfo und Cache-Ersatz auf TIMER (keine HTTP-Verbindung).
$GLOBALS['mockObjects'][30101]['VariableUpdated']=$now-120;
$joined=[];
$start=(int)(floor($now/3600)*3600+3600);
for($i=0;$i<55;$i++){
    $ts=$start+$i*3600;
    $hour=(int)date('G',$ts);
    $temp=6+4*sin(($hour-7)*M_PI/12);
    $rain=($i%7===0)?0.6:(($i%11===0)?1.2:0.0);
    $sun=$hour>=8&&$hour<=16?1700.0:0.0;
    $ghi=$sun>0?230.0:0.0;
    $joined[]=['ts'=>$ts,'mos'=>['temp'=>$temp,'rain'=>$rain,'prob'=>$rain>0?72:8,
    'sun'=>$sun,'ghi'=>$ghi,'wind'=>6+$i%8,'wind_dir'=>230,'ww'=>$rain>0?80:2,'cloud'=>30],
    'icon'=>['temp'=>$temp+.7,'rain'=>$rain*.8,'ghi'=>$ghi,'wind'=>7,'ww'=>2,'sun'=>null],
    'ecmwf'=>['temp'=>$temp-.2,'rain'=>$rain*.8,'ghi'=>$ghi,'wind'=>6,'ww'=>2,'sun'=>null]];
}
$source=['icon'=>['fresh'=>true,'error'=>'','cached_after_error'=>false],
    'ecmwf'=>['fresh'=>true,'error'=>'','cached_after_error'=>false]];
$render=new ReflectionMethod($mod,'dwHourlyHtml');
$hour=$render->invoke($mod,$joined,[],true,$now,'DORFCHEMNITZ','O013',$now,'',$source);
chk(str_contains($hour,'DWDW_OUTDOOR_BEGIN') && str_contains($hour,'dwx-outdoor-live'), 'Sensortemperatur befindet sich oben in der realen 24h-Kachel');
$hourId=$mod->GetIDForIdent('DWD_KACHEL_24H');
SetValue($hourId,$hour);
$before=(string)GetValue($hourId);
// Sensorausfall nach Alter: dynamische Teilaktualisierung statt weiterer Wetterabfrage.
$GLOBALS['mockObjects'][30101]['VariableUpdated']=$now-3700;
$GLOBALS['mockObjects'][30102]['VariableUpdated']=$now-3700;
$mod->OutdoorTempTick();
$after=(string)GetValue($hourId);
chk($before!==$after && str_contains($after,'Keine gültigen Messwerte'), 'Timer ersetzt nur Sensorbereich und zeigt fehlende gültige Daten');
chk(GetValue($mod->GetIDForIdent('DWD_AUSSENTEMP_IST_VALID'))===false,'Keine alten Sensorwerte als gültig freigegeben');
chk(GetValue($mod->GetIDForIdent('DWD_AUSSENTEMP_IST_ANZAHL'))===0,'ValidCount wird 0, niemals eine falsche 0-Grad-Messung');
chk(GetValue($mod->GetIDForIdent('DWD_AUSSENTEMP_IST_C'))===0.0, 'Ohne gueltige Sensoren kein alter Mittelwert in der Automationsvariable');
chk(is_array($mod->lastVisualizationPayload) && ($mod->lastVisualizationPayload['type']??'')==='outdoor_temperature','Hauptkachel erhält gezielte Teilaktualisierung');
chk(is_string($mod->lastVisualizationWireValue), 'Sensortemperatur-SDK-Update wird als JSON-String uebertragen');
chk(str_contains($after,'dwx-hours-chart') && str_contains($after,'DWD MOSMIX_L'),'Forecast-Anzeige bleibt nach Sensorupdate unverändert');
// Vorschau mit gültigen (und einem veralteten) Werten.
$GLOBALS['mockObjects'][30101]['VariableUpdated']=time()-120;
$GLOBALS['mockObjects'][30102]['VariableUpdated']=time()-1800;
// In der oeffentlichen Vorschau nur zwei gueltige Sensoren und eine ausgeschlossene Quelle.
$mod->SetTestProperty('DW_AUSSENTEMP_SENSOREN', json_encode([['VariableID'=>30101],['VariableID'=>30102],['VariableID'=>30103]]));
$mod->ApplyChanges();
$preview=$render->invoke($mod,$joined,[],true,$now,'DORFCHEMNITZ','O013',$now,'',$source);
$doc='<!doctype html><html lang="de"><head><meta charset="utf-8">' .
'<meta name="viewport" content="width=device-width,initial-scale=1">' .
'<title>24h Wetter · Außentemperatur · V1.1.15</title></head><body style="margin:0;background:#090b0d;color:#f1f2f3;font-family:system-ui,sans-serif">' .
'<div style="max-width:1160px;margin:18px auto;padding:0 12px">' .
'<p style="color:#adbdc9;font-size:11px;letter-spacing:.08em">DESIGNVORSCHAU · BEISPIELWERTE · KEINE LIVE-WETTERDATEN</p>' .
$preview . '</div></body></html>';
$out=getenv('DWD_OUTDOOR_PREVIEW_OUT')?:'/mnt/data/DWD_24h_V1_1_14_Aussentemperatur_Vorschau.html';
file_put_contents($out,$doc);
echo "Außentemperatur: alle Tests bestanden. Vorschau: $out\n";
