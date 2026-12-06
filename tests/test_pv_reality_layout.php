<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';
$m=new DWDWeather(91923);
$m->SetTestProperty('DW_ORT','Demo <Gefahr>');
$m->SetTestProperty('DW_PV_KWP',10.5);
$m->SetTestProperty('DW_PV_TILT',25);
$m->SetTestProperty('DW_PV_AZIMUTH',20);
$m->SetTestProperty('DW_PV_PR',0.82);
$now=time();$rows=[];$hours=[];$coverage=[];
$start=strtotime('today 00:00:00');
for($i=1;$i<=24;$i++){
  $at=$start+$i*3600;
  $rows[(string)$at]=($i>=9&&$i<=16)?1.2:0;
  if($at<$now-60){$hours[(string)$at]=1.05;$coverage[(string)$at]=3600;}
}
$r=[
  'configured'=>true,'day_kwh'=>4.7,'power_kw'=>1.125,'total_kwh'=>13572.0,'errors'=>[],
  'today'=>['forecast_by_hour'=>$rows,'actual_hours'=>$hours,'covered_seconds'=>$coverage,'forecast_factor'=>1],
  'days'=>[date('Y-m-d',strtotime('yesterday'))=>['eligible'=>true,'forecast_adjusted_kwh'=>5.0,'final_kwh'=>5.6]],
  'learning'=>['factor'=>1.04,'days'=>7,'active'=>true],
  'forecast_fixed_adjusted_kwh'=>9.6,'forecast_sofar_adjusted_kwh'=>4.2,
  'difference_sofar_kwh'=>0.5,'difference_sofar_pct'=>11.9,'today_expected_kwh'=>10.1,'rest_adjusted_kwh'=>5.4,
  'baseline_at'=>$start+1200,'baseline_early'=>true,'today_counter_error'=>'','today_total_warning'=>'','today_integration_warning'=>''
];
$renderer=new ReflectionMethod($m,'dwPVRealityHtml');
$html=$renderer->invoke($m,$r,[],true,$now);
$check=static function(bool $b,string $label):void{if(!$b)throw new RuntimeException('PV-Ist-Layout: '.$label);};
$check(str_contains($html,'class="dwx dwx-pvrv2"'),'Neuer Style');
$check(str_contains($html,'Demo &lt;Gefahr&gt;')&&!str_contains($html,'Demo <Gefahr>'),'Ort escaped');
$check(str_contains($html,'10,5 kWp'),'Dynamische PV-Konfiguration');
$check(str_contains($html,'Heute erzeugt')&&str_contains($html,'Tagesprognose')&&str_contains($html,'Heute gesamt erwartet')&&str_contains($html,'Abweichung bis jetzt'),'Hauptwerte erhalten');
$check(str_contains($html,'Leistung live')&&str_contains($html,'Rest heute erwartet')&&str_contains($html,'Gesamtertrag'),'Zusatzwerte erhalten');
$check(substr_count($html,'class="dwx-pvr-primary')===4,'Vier Hauptwerte');
$check(substr_count($html,'class="dwx-pvr-quick"')===4,'Vier Zusatzwerte');
$check(substr_count($html,'class="dwx-pvr-chart"')===2,'Beide Diagramme sichtbar');
$check(str_contains($html,'Stundenweise Prognose und Stromerzeugung')&&str_contains($html,'PV-Vorhersage und gemessene Tagesertraege'),'Originalchart-Inhalte');
$check(str_contains($html,'#e9c16f'),'Nur Prognose in Gold');
$check(substr_count($html,'<rect data-dwd-point-key=')>0,'PV-Ist- und Prognosebalken sind zeitlich verknüpft');
$check(substr_count($html,'class="dwx-pvr-details"')===2,'Aufklappbare Diagnose und Methode');
$check(str_contains($html,'Gewichteter relativer Fehler')&&str_contains($html,'Tagesfehler')&&str_contains($html,'Vergleichstage'),'Alle Lernmetriken');
foreach(['day_kwh','power_kw','total_kwh'] as $name)$check(str_contains($html,'data-dwd-live="'.$name.'"'),'Live-Marker '.$name);
$check(str_contains($html,'+0,5'),'Vorzeichen Abweichung');
$bad=$r;$bad['day_kwh']=null;$bad['power_kw']=null;$bad['errors']=['Fake <b>HTML</b>'];$bad['difference_sofar_kwh']=null;$bad['difference_sofar_pct']=null;$bad['baseline_at']=0;$bad['today_counter_error']='Zaehler <bad>';
$htmlBad=$renderer->invoke($m,$bad,[],true,$now);
$check(str_contains($htmlBad,'Messwerte pr&uuml;fen')&&!str_contains($htmlBad,'Fake <b>HTML</b>')&&str_contains($htmlBad,'Fake &lt;b&gt;HTML&lt;/b&gt;'),'Invalidesensoren + XSS');
$check(str_contains($htmlBad,'Zaehler &lt;bad&gt;'),'Zaehler-Warnung escaped');
$check(str_contains($htmlBad,'Noch keine vollst&auml;ndige Tagesprognose'),'Fehlende Prognose markiert');
$check(str_contains($htmlBad,'<strong>– <small>kWh</small></strong>'),'Fehlende Werte bleiben Strich');
$empty=$r;$empty['configured']=false;
$htmlEmpty=$renderer->invoke($m,$empty,[],true,$now);
$check(str_contains($htmlEmpty,'Noch keine PV-Messwerte verbunden')&&!str_contains($htmlEmpty,'Heute erzeugt'),'Keine erfundenen Daten');
echo "PV-Ist Layout v1.1.23: PASS\n";
