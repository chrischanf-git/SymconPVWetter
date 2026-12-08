<?php
declare(strict_types=1);
ob_start();
require __DIR__ . '/test_module.php';
ob_end_clean();
$html = (string) GetValue($mod->GetIDForIdent('DWD_KACHEL_24H'));
$wrapper = '<!doctype html><html lang="de"><head><meta charset="utf-8">' .
    '<meta name="viewport" content="width=device-width, initial-scale=1">' .
    '<title>V1.1.32 – 24-Stunden-Wetterkachel</title>' .
    '<style>html,body{margin:0;background:#0b0d10;font-family:system-ui,sans-serif}</style>' .
    '</head><body>' . $html . '</body></html>';
file_put_contents('/mnt/data/DWDWeather_v1.1.32_24h_Einzelkachel_Vorschau.html', $wrapper);
file_put_contents('/mnt/data/DWDWeather_v1.1.32_Hauptkachel_Vorschau.html', $mod->GetVisualizationTile());
echo 'Both safe-top HTML previews built.' . PHP_EOL;
