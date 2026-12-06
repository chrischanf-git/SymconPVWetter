<?php
declare(strict_types=1);
ob_start();
require __DIR__ . '/test_module.php';
ob_end_clean();
function checkModel(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException('Modellkachel: '.$label);
    echo 'OK: '.$label.PHP_EOL;
}
$id=$mod->GetIDForIdent('DWD_KACHEL_MODELLE');
$html=(string)GetValue($id);
checkModel(str_contains($html,'dwx-mcv2'),'Vergleichskachel im neuen Layout');
checkModel(substr_count($html,'class="dwx-mc-source ')===3,'Drei Quellen einzeln dargestellt');
checkModel(str_contains($html,'data-model="mos"')&&str_contains($html,'data-model="icon"')&&str_contains($html,'data-model="ecmwf"'),'Drei Modelle vorhanden');
checkModel(str_contains($html,'dwx-mc-differences'),'Drei Abweichungen sichtbar');
checkModel(substr_count($html,'class="dwx-mc-metrics"')===3,'Drei kompakte Messwertmatrizen statt separater hoher Bereiche');
checkModel(substr_count($html,'class="dwx-mc-primary"')===3,'Niederschlag bleibt gross und sichtbar');
checkModel(str_contains($html,'Temperaturdifferenz')&&str_contains($html,'Niederschlagsdifferenz')&&str_contains($html,'PV-Ertragsdifferenz'),'Temperatur, Niederschlag und PV');
checkModel(str_contains($html,'Datenstatus &amp; Hinweise'),'Abrufdiagnose aufklappbar');
checkModel(str_contains($html,'Wetterdaten jetzt abrufen')&&str_contains($html,'name="dwd_token"'),'Gesicherter manueller Abruf erhalten');
checkModel(str_contains($html,'dwx-mc-chart')&&substr_count($html,'<svg xmlns="http://www.w3.org/2000/svg"')===2,'Zwei Diagramme enthalten');
checkModel(str_contains($html,'Datenquellen &amp; Methodik'),'Methodische Begrenzung dokumentiert');
checkModel(str_contains($html,'circle data-dwd-point-key=') && str_contains($html,'rect data-dwd-point-key='), 'Stundenzeitpunkte für Kurven und Regenbalken hinterlegt');
checkModel(!str_contains($html,'Keine Warnungen'),'Keine fremde Entwarnung');
$payload=$mod->lastVisualizationPayload;
foreach($payload['items'] as $item){if($item['key']==='models'){
    checkModel($item['html']===$html,'Einzelkachel und Hauptkachel identisch');
}}
// Existing SDK string transport fix from 1.1.20 must not be reverted.
checkModel(is_string($mod->lastVisualizationWireValue),'HTML SDK-Datenuebertragung bleibt JSON String');
checkModel(is_string($mod->GetVisualizationTile()),'HTML-Hauptkachel erhalten');
echo 'Modelllayout: alle Tests bestanden.'.PHP_EOL;
