<?php
declare(strict_types=1);
require __DIR__ . '/MockSymcon.php';
require __DIR__ . '/../DWDWeather/module.php';
$mod=new DWDWeather(9016);
$mod->SetTestProperty('DW_ORT','Niederdorf / Erzgebirge');
$mod->SetTestProperty('DW_WARNGEBIET_NAME','Erzgebirgskreis');
$m = new ReflectionMethod($mod,'dwWarningHtml');
$now=time();
$warnings = [
  [
    'level'=>4,'headline'=>'Amtliche UNWETTERWARNUNG vor SCHWEREN STURMBÖEN',
    'event'=>'Schwere Sturmböen','regionName'=>'Erzgebirgskreis',
    'start'=>$now-3300,'end'=>$now+7200,
    'description'=>'Es treten schwere Sturmböen mit Geschwindigkeiten bis 100 km/h auf. In exponierten Lagen sind stärkere Böen möglich. Besonders auf Höhenlagen besteht erhöhte Gefahr durch herabfallende Äste.',
    'instruction'=>'Aufenthalt im Freien möglichst vermeiden. Lose Gegenstände sichern. Von Bäumen und Gerüsten fernhalten.',
  ],
  [
    'level'=>3,'headline'=>'Amtliche WARNUNG vor STARKREGEN',
    'event'=>'Starkregen','regionName'=>'Erzgebirgskreis',
    'start'=>$now+4500,'end'=>$now+14000,
    'description'=>'Zeitweise kräftiger Regen mit Niederschlagsmengen zwischen 15 und 25 l/m² in wenigen Stunden möglich.',
    'instruction'=>'Überflutete Straßen und Unterführungen meiden.',
  ],
];
$data = [
  'active' => $m->invoke($mod,$warnings,true,$now-300),
  'clear' => $m->invoke($mod,[],true,$now-300),
  'stale' => $m->invoke($mod,[],false,$now-7400),
];
$css = <<<'CSS'
<style>
html,body{margin:0;background:#0b0d0f;color:#e7e9ed;font-family:system-ui,sans-serif}
.demo-shell{max-width:1000px;margin:0 auto;padding:18px 20px 32px}
.demo-banner{display:flex;justify-content:space-between;gap:10px;align-items:center;margin:0 0 15px;flex-wrap:wrap}
.demo-banner b{font-size:13px;font-weight:700;color:#d5dae2}.demo-banner span{font-size:11px;color:#8f9aa8}
.demo-switch{display:flex;gap:5px;flex-wrap:wrap;margin-bottom:14px}
.demo-switch button{background:#22262a;border:1px solid #384048;color:#c7ced8;border-radius:6px;font:inherit;font-size:12px;cursor:pointer;padding:8px 12px;min-height:36px}
.demo-switch button.active{border-color:#c59d66;color:#f2d1a3;background:#30291e}
.demo-switch button:focus-visible{outline:2px solid #f1ca80;outline-offset:2px}
.demo-item[hidden]{display:none}
@media(max-width:560px){.demo-shell{padding:10px 8px 20px}}
</style>
CSS;
$out='<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>DWD – Warnungsansicht V1.1.16</title>'.$css.'</head><body>';
$out.='<div class="demo-shell"><div class="demo-banner"><b>03 · DWD-Wetterwarnungen</b><span>Designvorschau · simulierte Daten · keine aktuelle Wetterlage</span></div>';
$out.='<nav class="demo-switch" aria-label="Vorschauzustand"><button type="button" data-demo="active" class="active" aria-pressed="true">Mit Warnungen</button><button type="button" data-demo="clear" aria-pressed="false">Warnungsfrei</button><button type="button" data-demo="stale" aria-pressed="false">Abruf fehlgeschlagen</button></nav>';
foreach($data as $key=>$html) $out.='<div class="demo-item" id="demo-'.$key.'"'.($key!=='active'?' hidden':'').'>'.$html.'</div>';
$out.='</div><script>const buttons=document.querySelectorAll("[data-demo]");for(const button of buttons){button.addEventListener("click",()=>{for(const b of buttons){const active=b===button;b.classList.toggle("active",active);b.setAttribute("aria-pressed",String(active));document.getElementById("demo-"+b.dataset.demo).hidden=!active;}})}</script></body></html>';
file_put_contents(__DIR__.'/../../DWD_Warnungen_V1_1_16_Vorschau.html',$out);
// Three separate direct-rendered states for pixel QA and visual regression.
foreach($data as $key=>$html) {
  file_put_contents(__DIR__.'/../../DWD_Warnungen_V1_1_16_'.$key.'.html',
   '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$css.'</head><body><div class="demo-shell"><div class="demo-banner"><b>03 · DWD-Wetterwarnungen</b><span>Simulation – keine amtliche aktuelle Warnung</span></div>'.$html.'</div></body></html>');
}
echo "Warning previews generated\n";
