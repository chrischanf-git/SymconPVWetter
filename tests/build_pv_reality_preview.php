<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';
date_default_timezone_set('Europe/Berlin');
$previewDir = getenv('DWD_PREVIEW_OUTPUT_DIR') ?: dirname(__DIR__);
if (!is_dir($previewDir)) mkdir($previewDir,0775,true);
$mod=new DWDWeather(9923);
$mod->SetTestProperty('DW_ORT','Niederdorf / Erzgebirge');
$mod->SetTestProperty('DW_PV_KWP',22.5);
$mod->SetTestProperty('DW_PV_TILT',25);
$mod->SetTestProperty('DW_PV_AZIMUTH',20);
$mod->SetTestProperty('DW_PV_PR',0.82);
$mod->SetTestProperty('DW_PV_LERN_MIN_TAGE',5);
$now=time();
$start=(new DateTimeImmutable('today',new DateTimeZone('Europe/Berlin')))->getTimestamp();
$end=(new DateTimeImmutable('tomorrow',new DateTimeZone('Europe/Berlin')))->getTimestamp();
$forecast=[]; $actualHours=[]; $seconds=[];
$hour=0; $produced=0.0; $forecastUntil=0.0; $forecastFixed=0.0;
for($ts=$start+3600;$ts<=$end;$ts+=3600){
    $hod=(int)date('G',$ts);
    // Demo Wintertag, keine realen Ist-Werte.
    $v=($hod>=8 && $hod<=17) ? max(0.0,2.0*sin(($hod-8)/9*pi())) : 0.0;
    $v=round($v,4);
    $forecast[(string)$ts]=$v;
    $forecastFixed+=$v;
    if($ts<=$now-60) {
        $measured=max(0.0,$v*(1.055 + 0.055*sin($hod/1.5)));
        $actualHours[(string)$ts]=round($measured,3);
        $seconds[(string)$ts]=3600;
        $produced+=$measured;
        $forecastUntil+=$v*1.04;
    }
}
$days=[];
for($i=12;$i>=1;$i--){
    $date=date('Y-m-d',strtotime('-'.$i.' day'));
    $p=round(11.0+2.8*sin($i*0.88)+($i%4)*0.46,2);
    $m=round($p*(0.88+0.2*sin($i*1.53)),2);
    $days[$date]=['eligible'=>true,'forecast_adjusted_kwh'=>$p,'final_kwh'=>$m];
}
$factor=1.04;
$report=[
  'configured'=>true, 'day_kwh'=>round($produced+0.2,2),'power_kw'=>3.21,'total_kwh'=>19234.6,'errors'=>[],
  'today'=>['forecast_by_hour'=>$forecast,'forecast_factor'=>$factor,'actual_hours'=>$actualHours,'covered_seconds'=>$seconds],
  'days'=>$days,'learning'=>['factor'=>$factor,'days'=>12,'active'=>true],
  'forecast_fixed_adjusted_kwh'=>round($forecastFixed*$factor,2),
  'forecast_sofar_adjusted_kwh'=>round($forecastUntil,2),
  'difference_sofar_kwh'=>round($produced+0.2-$forecastUntil,2),
  'difference_sofar_pct'=>$forecastUntil>=1?round(100*($produced+0.2-$forecastUntil)/$forecastUntil,1):null,
  'rest_adjusted_kwh'=>round(max(0,$forecastFixed*$factor-$forecastUntil),2),
  'today_expected_kwh'=>round($produced+0.2+max(0,$forecastFixed*$factor-$forecastUntil),2),
  'baseline_early'=>true,'baseline_at'=>$start+1200,
  'today_counter_error'=>'','today_total_warning'=>'','today_integration_warning'=>''
];
$needsCheck=$report;
$needsCheck['errors']=['Leistungssensor laenger als 15 Minuten nicht aktualisiert'];
$needsCheck['power_kw']=null;
$needsCheck['day_kwh']=null;
$needsCheck['difference_sofar_kwh']=null;
$needsCheck['difference_sofar_pct']=null;
$needsCheck['today_expected_kwh']=null;
$needsCheck['baseline_at']=0;
$needsCheck['learning']=['factor'=>1,'days'=>2,'active'=>false];
$needsCheck['today_counter_error']='Tageszaehler hat nach Mitternacht noch nicht zurueckgesetzt';
$without=$report;
$without['configured']=false;
$render=new ReflectionMethod($mod,'dwPVRealityHtml');
$html=[];
foreach(['ok'=>$report,'warning'=>$needsCheck,'setup'=>$without] as $key=>$data) {
    $html[$key]=$render->invoke($mod,$data,[],true,$now);
    file_put_contents($previewDir.'/DWD_PV_Ist_V1_1_23_'.$key.'.html',
       '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>html,body{background:#0b0d10;margin:0;color:#e5e9ef}.preview{max-width:1160px;margin:12px auto;padding:10px}</style></head><body><main class="preview">'.$html[$key].'</main></body></html>');
}
$doc='<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PV-Prognose &amp; Ist – Vorschau v1.1.23</title><style>html,body{background:#0a0c0e;margin:0;color:#e5e9ef;font-family:system-ui,-apple-system,Segoe UI,sans-serif}.demo{max-width:1200px;margin:0 auto;padding:16px 16px 30px}.demo-header{display:flex;justify-content:space-between;align-items:baseline;gap:8px;flex-wrap:wrap;font-size:12px;margin-bottom:12px}.demo-header strong{font-size:13px}.demo-header span{color:#a1adba;font-size:11px}.demo-buttons{display:flex;gap:7px;flex-wrap:wrap;margin-bottom:12px}.demo-buttons button{border:1px solid #494d51;background:#22262a;border-radius:6px;color:#d4d9df;cursor:pointer;padding:9px 12px;font:inherit;font-size:12px}.demo-buttons button.active{border-color:#9c7c40;background:#392f20;color:#efce90}.demo-panel[hidden]{display:none!important}@media(max-width:600px){.demo{padding:9px 6px}}</style></head><body><main class="demo"><div class="demo-header"><strong>06 &nbsp;&middot;&nbsp; PV-Prognose &amp; Ist</strong><span>Interaktive Designvorschau · ausschließlich simulierte Daten</span></div><div class="demo-buttons" role="group" aria-label="Beispielsituationen"><button type="button" class="active" data-case="ok">Messwerte vorhanden</button><button type="button" data-case="warning">Messwertfehler</button><button type="button" data-case="setup">Nicht eingerichtet</button></div>';
foreach($html as $key=>$page)$doc.='<div class="demo-panel" id="case-'.$key.'"'.($key==='ok'?'':' hidden').'>'.$page.'</div>';
$doc.='</main><script>document.querySelectorAll("[data-case]").forEach(button=>button.addEventListener("click",()=>{document.querySelectorAll("[data-case]").forEach(b=>{const on=button===b;b.classList.toggle("active",on);document.querySelector("#case-"+b.dataset.case).hidden=!on;});}));</script></body></html>';
file_put_contents($previewDir.'/DWD_PV_Ist_V1_1_23_Vorschau.html',$doc);
// Hauptkachel-Vorschau uebernimmt alle fuenf unveraenderten v1.1.22-Fachkacheln.
$existing=file_get_contents(dirname(__DIR__).'/dashboard_preview_demo.html');
if(!preg_match('~(<script type="application/json" id="dwm-initial">)(.*?)(</script>)~s',$existing,$m))
    throw new RuntimeException('Hauptkachel-Payload fehlt');
$payload=json_decode($m[2],true,512,JSON_THROW_ON_ERROR);
// Demo-Live-Werte muessen zur simulierten Soll-Ist-Prognose passen.
$payload['live']=['day_kwh'=>$report['day_kwh'],'total_kwh'=>$report['total_kwh'],
    'power_kw'=>$report['power_kw'],'power_w'=>$report['power_kw']*1000];
foreach($payload['items'] as &$item){
    if(($item['key']??'')==='reality'){
        $item['html']=$html['ok'];
        $item['metric']=number_format($report['day_kwh'],1,',','.');
        $item['unit']='kWh heute erzeugt';
        $item['description']='Bis jetzt + '.number_format(max(0,$report['difference_sofar_kwh']),1,',','.').' kWh über Prognose';
        $item['footer']='Istwerte · Lernfaktor · Vergleichstage';
    }
}unset($item);
$encoded=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_THROW_ON_ERROR);
$master=str_replace($m[0],$m[1].$encoded.$m[3],$existing);
file_put_contents($previewDir.'/DWD_Hauptkachel_V1_1_23_Vorschau.html',$master);
file_put_contents(dirname(__DIR__).'/dashboard_preview_demo.html',$master);
echo "PV-Ist v1.1.23: 3 Szenarien und Hauptkachel-Vorschau generiert\n";
