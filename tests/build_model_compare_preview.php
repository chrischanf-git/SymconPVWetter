<?php
declare(strict_types=1);
require __DIR__ . '/MockSymcon.php';
require __DIR__ . '/../DWDWeather/module.php';
date_default_timezone_set('Europe/Berlin');
$mod=new DWDWeather(9221);
$mod->SetTestProperty('DW_ORT','Niederdorf / Erzgebirge');
$mod->SetTestProperty('DW_PV_KWP',22.5);
$mod->SetTestProperty('DW_PV_TILT',25);
$mod->SetTestProperty('DW_PV_AZIMUTH',20);
$mod->SetTestProperty('DW_PV_PR',0.82);
$mod->SetTestProperty('DW_OM_ENABLE',true);
$joined=[];
$hour=(int)ceil(time()/3600)*3600;
for($i=0;$i<24;$i++){
    $t=$hour+$i*3600;
    $h=(int)date('G',$t);
    $sun=($h>=7&&$h<=17);
    $heat=$sun ? 1.7 : -1.0;
    $base=4.2 + 3.2*sin(($i-5)/4.3)+$heat;
    $rain=($i>4&&$i<13) ? (0.25+0.72*abs(sin(($i-4)/2.8))) : (($i>19)?0.1:0.0);
    $rads=$sun ? max(0,420*sin(($h-6)/12*3.14159265)) : 0;
    $make=static fn(float $temp,float $precip,float $mult,float $shine):array => [
        'temp'=>round($temp,2),'rain'=>round(max(0,$precip),2),
        'sun'=>$sun?round($shine):0,'ghi'=>round($rads*$mult,1),'gti'=>round($rads*$mult*0.78,1)
    ];
    $joined[]=['ts'=>$t,
        'mos'=>$make($base,$rain,1,2100),
        'icon'=>$make($base+0.23*sin($i/2),$rain*1.14,1.08,2340),
        'ecmwf'=>$make($base-0.42+0.2*cos($i/4),$rain*0.83,0.93,1920)];
}
$compare=(new ReflectionMethod($mod,'dwComparison'))->invoke($mod,$joined);
$now=time();
$mk=static function(string $state,int $ts,int $age,string $error='') use($now):array {
    return ['fresh'=>in_array($state,['downloaded','cached','cached_after_failure'],true),
       'state'=>$state,'label'=>match($state){
        'downloaded'=>'Jetzt erfolgreich abgerufen',
        'cached'=>'Gueltiger Cache (kein erneuter Abruf noetig)',
        'cached_after_failure'=>'Gueltiger Cache (letzter Abruf fehlgeschlagen)',
        'expired'=>'Veraltet - nicht fuer Automationen verwenden',
        'disabled'=>'Deaktiviert',default=>'Keine gueltigen Daten verfuegbar'},
       'cached_after_error'=>$state==='cached_after_failure','ts'=>$ts,'age_min'=>$age,
       'last_attempt_ts'=>$now-40, 'last_attempt_result'=>$error?'error':'ok','error'=>$error];
};
$scenarios=[
 'active'=>[
    'mos'=>$mk('downloaded',$now-210,3),
    'icon'=>$mk('downloaded',$now-280,4),
    'ecmwf'=>$mk('cached',$now-1100,18),
 ],
 'cache'=>[
    'mos'=>$mk('cached',$now-1000,16),
    'icon'=>$mk('cached_after_failure',$now-2000,33,'DNS-Aufloesung voruebergehend fehlgeschlagen'),
    'ecmwf'=>$mk('cached',$now-2400,40),
 ],
 'expired'=>[
    'mos'=>$mk('cached',$now-1000,16),
    'icon'=>$mk('expired',$now-35000,583,'Prognose zu alt'),
    'ecmwf'=>$mk('unavailable',0,0,'Kein erfolgreicher Abruf'),
 ]
];
$renderer=new ReflectionMethod($mod,'dwCompareHtml');
$html=[];
foreach($scenarios as $case=>$states){
    $html[$case]=$renderer->invoke($mod,$joined,[],[],true,$now-180,
        'DORFCHEMNITZ','O013',$now-280,$states,$compare,
        '/hook/dwdweather-demo',str_repeat('a',64),true,9221);
}
$head='<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>DWD Wettermodelle - Designvorschau 1.1.22</title><style>html,body{background:#0b0d0f;color:#e8ecf1;margin:0;font:14px/1.45 system-ui,-apple-system,Segoe UI,sans-serif}.demo-wrap{max-width:1180px;margin:0 auto;padding:16px 18px 30px}.demo-header{display:flex;justify-content:space-between;align-items:baseline;gap:8px;flex-wrap:wrap;margin-bottom:12px}.demo-header strong{font-size:13px;font-weight:780}.demo-header small{font-size:11px;color:#99a5b2}.demo-switch{display:flex;flex-wrap:wrap;gap:7px;margin-bottom:13px}.demo-switch button{cursor:pointer;border:1px solid #404750;background:#24282d;color:#ced5de;border-radius:6px;padding:8px 12px;font:inherit;font-size:12px;min-height:36px}.demo-switch button.active{background:#342c20;color:#f5d399;border-color:#967744}.demo-case[hidden]{display:none!important}.demo-notice{display:none;border:1px solid #85703d;background:#383020;color:#f2d5a1;border-radius:5px;padding:8px;font-size:11px;margin:0 0 10px}.demo-notice.show{display:block}@media(max-width:600px){.demo-wrap{padding:10px 7px 20px}}</style></head><body><main class="demo-wrap"><div class="demo-header"><strong>05 &nbsp;&middot;&nbsp; Wettermodelle im Vergleich</strong><small>Interaktive Designvorschau &middot; Beispieldaten, keine Live-Prognose</small></div><div class="demo-switch" role="group" aria-label="Datenstatus simulieren"><button type="button" class="active" data-demo="active" aria-pressed="true">Alle aktuell</button><button type="button" data-demo="cache" aria-pressed="false">Cache nach Fehler</button><button type="button" data-demo="expired" aria-pressed="false">Daten veraltet</button></div><div class="demo-notice" id="demo-notice" role="status">Dies ist nur eine Vorschau. Der echte Datenabruf erfolgt in IP-Symcon.</div>';
foreach($html as $case=>$page)$head.='<div class="demo-case" id="demo-'.$case.'"'.($case==='active'?'':' hidden').'>'.$page.'</div>';
$head.='</main><script>for(const button of document.querySelectorAll("[data-demo]")){button.addEventListener("click",()=>{for(const other of document.querySelectorAll("[data-demo]")){let on=other===button;other.classList.toggle("active",on);other.setAttribute("aria-pressed",String(on));document.querySelector("#demo-"+other.dataset.demo).hidden=!on;}});}for(const form of document.querySelectorAll(".dwx-action-form")){form.addEventListener("submit",e=>{e.preventDefault();const n=document.querySelector("#demo-notice");n.classList.add("show");});}</script></body></html>';
file_put_contents(__DIR__.'/../../DWD_Modelle_V1_1_22_Vorschau.html',$head);
foreach($html as $case=>$page) file_put_contents(__DIR__.'/../../DWD_Modelle_V1_1_22_'.$case.'.html',str_replace('<div class="demo-notice"','<div class="demo-notice"', '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>html,body{margin:0;background:#0b0d0f;color:#edf0f3;font-family:system-ui,sans-serif}.demo-wrap{max-width:1180px;margin:0 auto;padding:18px}</style></head><body><div class="demo-wrap">'.$page.'</div></body></html>'));
echo 'Created 3 model compare preview states and interactive HTML'.PHP_EOL;
