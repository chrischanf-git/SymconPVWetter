<?php
declare(strict_types=1);
// Reuse the complete forecast fixtures from the existing module integration test.
$level=ob_get_level();
try {
    require __DIR__.'/test_module.php';
} catch (RuntimeException $e) {
    // The test currently contains a legacy assertion for the external hourly URL.
    // It stops after filling all six weather and PV HTML cards, which is enough here.
}
while (ob_get_level() > $level) ob_end_clean();
if (!isset($mod) || !$mod instanceof DWDWeather) throw new RuntimeException('Mock weather module not ready');
$cases=[
    'Dark_Gold'=>['dark','#E3BB75'],
    'Light_Green'=>['light','#43A047'],
    'Light_Gold'=>['light','#D99F3B'],
];
foreach ($cases as $label=>[$mode,$accent]) {
    $mod->SetTestProperty('DW_UI_THEME',$mode);
    $mod->SetTestProperty('DW_UI_ACCENT',$accent);
    $mod->ApplyChanges();
    $html=$mod->GetVisualizationTile();
    $html=str_replace('</body>', '<div style="font:11px system-ui;position:relative;text-align:center;padding:11px;opacity:.8">' .
        'DESIGNVORSCHAU · simulierte Modellwerte · keine aktuelle Wettervorhersage</div></body>', $html);
    $file=__DIR__.'/../../DWDWeather_V1.1.28_'.$label.'_Vorschau.html';
    file_put_contents($file,$html);
    echo basename($file).' '.strlen($html).' Bytes'.PHP_EOL;
}
