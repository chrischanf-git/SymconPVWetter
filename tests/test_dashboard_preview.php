<?php
declare(strict_types=1);
ob_start();
require __DIR__ . '/test_module.php';
ob_end_clean();
file_put_contents(__DIR__ . '/../dashboard_preview_demo.html', $mod->GetVisualizationTile());
echo "Dashboard test preview created\n";
