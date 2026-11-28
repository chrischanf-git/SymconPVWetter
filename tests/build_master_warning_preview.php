<?php
declare(strict_types=1);
ob_start(); require __DIR__.'/test_module.php'; ob_end_clean();
$now=time();
$warnings=[
  ['level'=>4,'headline'=>'Amtliche UNWETTERWARNUNG vor SCHWEREN STURMBÖEN', 'event'=>'Schwere Sturmböen', 'regionName'=>'Erzgebirgskreis','start'=>$now-1800,'end'=>$now+7200,'description'=>'Es können schwere Sturmböen auftreten. Gefahr durch herabfallende Äste und lose Gegenstände.','instruction'=>'Fenster schließen, lose Gegenstände sichern und Bäume meiden.'],
  ['level'=>3,'headline'=>'Amtliche WARNUNG vor STARKREGEN','event'=>'Starkregen','regionName'=>'Erzgebirgskreis','start'=>$now+3400,'end'=>$now+10400,'description'=>'Örtlich kräftiger Regen möglich.','instruction'=>'Überflutete Straßen meiden.']
];
SetValue($mod->GetIDForIdent('DWD_CACHE_WARNINGS'),json_encode($warnings,JSON_UNESCAPED_UNICODE));
SetValue($mod->GetIDForIdent('DWD_WARNING_TIME'),$now);
SetValue($mod->GetIDForIdent('DWD_WARN_VALID'),true);
SetValue($mod->GetIDForIdent('DWD_WARN_COUNT'),2);
SetValue($mod->GetIDForIdent('DWD_WARN_MAXLEVEL'),4);
$mod->MeasureTick();
$html=$mod->GetVisualizationTile();
$html=str_replace('</body></html>','<script>choose("warnings")</script></body></html>',$html);
file_put_contents(__DIR__.'/../../DWD_Hauptkachel_V1_1_16_Vorschau.html',$html);
echo 'Built main tile warning preview';
