<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';
function checkWire(bool $ok, string $text): void {
    if (!$ok) throw new RuntimeException('JSON SDK test failed: '.$text);
    echo 'OK: '.$text."\n";
}
$mod=new DWDWeather(9991);
foreach ([
    'DW_ORT'=>'Testort', 'DW_LAT'=>50.7, 'DW_LON'=>12.8,
    'DW_WARNCELL_ID'=>'114521000', 'DW_WARNGEBIET_NAME'=>'Erzgebirgskreis',
    'DW_PV_KWP'=>6.7, 'DW_PV_TILT'=>45, 'DW_PV_AZIMUTH'=>45, 'DW_PV_PR'=>.82,
    'DW_PV_ID_TAGESERTRAG'=>10000, 'DW_PV_ID_GESAMTERTRAG'=>10001,
    'DW_PV_ID_LEISTUNG'=>10002, 'DW_PV_UNIT_TAGESERTRAG'=>'Wh',
    'DW_PV_UNIT_GESAMTERTRAG'=>'Wh', 'DW_PV_UNIT_LEISTUNG'=>'W',
] as $key=>$value) $mod->SetTestProperty($key,$value);
$mod->ApplyChanges();
checkWire(is_string($mod->lastVisualizationWireValue), 'ApplyChanges sends a JSON string (regression line 153)');
$initial=json_decode($mod->lastVisualizationWireValue,true,512,JSON_THROW_ON_ERROR);
checkWire(is_array($initial)&&($initial['configured']??null)===true, 'ApplyChanges payload remains structured after JSON decoding');
$mod->RequestAction('DashboardRefresh',true);
checkWire(is_string($mod->lastVisualizationWireValue),'RequestAction sends a JSON string');
$updated=json_decode($mod->lastVisualizationWireValue,true,512,JSON_THROW_ON_ERROR);
checkWire(isset($updated['notice']), 'RequestAction preserves its notice');
// Additional short outdoor_temperature and pv_live payloads are tested in the existing tests.
echo 'Visualization transport regression tests passed.' . "\n";
