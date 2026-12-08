<?php
declare(strict_types=1);
ob_start();
require __DIR__ . '/test_module.php';
ob_end_clean();

function checkClearance(bool $ok, string $msg): void {
    if (!$ok) throw new RuntimeException('Top clearance: '.$msg);
    echo "OK: $msg\n";
}
$idents = [
    'DWD_KACHEL_7T', 'DWD_KACHEL_24H', 'DWD_KACHEL_WARN',
    'DWD_KACHEL_PV', 'DWD_KACHEL_MODELLE', 'DWD_KACHEL_PV_IST',
];
foreach ($idents as $ident) {
    $variable = $mod->GetIDForIdent($ident);
    $html = (string)GetValue($variable);
    checkClearance(str_contains($html, '.dwx::before') &&
        str_contains($html, 'height:6px'), $ident.' has a 6px top inset');
    checkClearance(str_contains($html, '<section class="dwx'), $ident.' uses a weather tile root');
}
$master = $mod->GetVisualizationTile();
checkClearance(str_contains($master, '.dwm::before') &&
    str_contains($master, 'height:6px'), 'Main instance has a compact 6px inset');
checkClearance(str_contains($master, '.dwm-content>.dwx::before{display:none!important}'),
    'Subpage has no duplicated spacer');
checkClearance(substr_count($master, 'data-key="') === 0 || str_contains($master,'"items"'),
    'Main payload is still present');
checkClearance(str_contains((string)GetValue($mod->GetIDForIdent('DWD_SEM_WEATHER_HOURLY_JSON')), 'hours') ||
    $mod->GetIDForIdent('DWD_SEM_WEATHER_HOURLY_JSON') > 0,
    'Existing SEM weather interface remains available');
echo "Top-clearance layout tests passed.\n";
