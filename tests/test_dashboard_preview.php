<?php
declare(strict_types=1);
ob_start();
require __DIR__ . '/test_module.php';
ob_end_clean();
// Vorschau: zwei aktuelle und ein veralteter Temperatursensor, ohne echte DWD-Daten.
foreach ([30101 => ['Garten-Thermometer', 5.4, time()-120],
          30102 => ['Garagenthermometer', 10.0, time()-1800],
          30103 => ['Nordseite (veraltet)', -14.0, time()-4800]] as $id=>$row) {
    $GLOBALS['mockObjects'][$id] = ['ObjectType'=>2, 'ObjectID'=>$id,'ParentID'=>10,
        'ObjectIdent'=>'temperature_'.$id, 'ObjectName'=>$row[0],
        'VariableType'=>2, 'VariableUpdated'=>$row[2]];
    $GLOBALS['mockValues'][$id] = $row[1];
}
$mod->SetTestProperty('DW_AUSSENTEMP_SENSOREN', json_encode([
    ['VariableID'=>30101], ['VariableID'=>30102], ['VariableID'=>30103]
]));
$mod->ApplyChanges();
$mod->MeasureTick();
file_put_contents(__DIR__ . '/../dashboard_preview_demo.html', $mod->GetVisualizationTile());
echo "Dashboard preview 1.1.27 with graph-only hourly zoom, prominent selected values and full axis mask created\n";
