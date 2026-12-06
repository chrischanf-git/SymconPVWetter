<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';
$mod=new DWDWeather(9871);
$mod->SetTestProperty('DW_UI_THEME','light');
$mod->SetTestProperty('DW_UI_ACCENT','#43A047');
$mod->SetTestProperty('DW_ORT','Lugau');
$mod->SetTestProperty('DW_WARNGEBIET_NAME','Erzgebirgskreis');
$now=time();
$warnings=[['level'=>4,'headline'=>'Amtliche Unwetterwarnung vor Sturmböen','event'=>'Sturmböen','regionName'=>'Erzgebirgskreis',
 'start'=>$now-1800,'end'=>$now+3600,'description'=>'Es besteht erhöhte Gefahr durch abbrechende Äste.',
 'instruction'=>'Aufenthalt im Freien vermeiden. Lose Gegenstände sichern.']];
$html=(new ReflectionMethod($mod,'dwWarningHtml'))->invoke($mod,$warnings,true,$now-120);
$out='<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0">'.$html.'</body></html>';
file_put_contents('/mnt/data/DWDWeather_V1.1.28_Light_Warnfarben_Vorschau.html',$out);
echo 'Warning preview generated'.PHP_EOL;
