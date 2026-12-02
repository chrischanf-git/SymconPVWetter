<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';

function mustLive(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException('LIVE TEST FAILURE: '.$message);
    echo "OK: $message\n";
}
$ids = ['day'=>81101,'total'=>81102,'power'=>81103];
foreach ($ids as $key=>$id) {
    $type=$key==='power' ? 1 : 2;
    $value=['day'=>18000.0,'total'=>78000.0,'power'=>3400][$key];
    $GLOBALS['mockObjects'][$id] = ['ObjectType'=>2,'ObjectID'=>$id,'ParentID'=>10,
        'ObjectIdent'=>'source_'.$key,'VariableType'=>$type,'VariableUpdated'=>time()];
    $GLOBALS['mockValues'][$id]=$value;
}
$m = new DWDWeather(9901);
foreach ([
    'DW_ORT'=>'Testort', 'DW_LAT'=>50.72, 'DW_LON'=>12.78,
    'DW_WARNCELL_ID'=>'114521000', 'DW_WARNGEBIET_NAME'=>'Erzgebirgskreis',
    'DW_PV_KWP'=>10.0,'DW_PV_TILT'=>25,'DW_PV_AZIMUTH'=>20,'DW_PV_PR'=>0.82,
    'DW_PV_ID_TAGESERTRAG'=>$ids['day'], 'DW_PV_ID_GESAMTERTRAG'=>$ids['total'],
    'DW_PV_ID_LEISTUNG'=>$ids['power'],
    'DW_PV_UNIT_TAGESERTRAG'=>'Wh','DW_PV_UNIT_GESAMTERTRAG'=>'Wh','DW_PV_UNIT_LEISTUNG'=>'W',
] as $k=>$v) $m->SetTestProperty($k,$v);
$m->ApplyChanges();
foreach ($ids as $id) mustLive(isset($m->messages[$id][10603]),'Subscribed original variable '.$id);
$m->MeasureTick();
$basePV=(string)GetValue($m->GetIDForIdent('DWD_KACHEL_PV'));
$baseReality=(string)GetValue($m->GetIDForIdent('DWD_KACHEL_PV_IST'));
mustLive(str_contains($basePV,'data-dwd-live="power_w"'),'Combined PV contains live power marker');
mustLive(str_contains($baseReality,'data-dwd-live="total_kwh"'),'PV-Ist contains live total marker');
$initialMessages=count($m->visualizationMessages);
$m->MessageSink(time(),$ids['power'],10603,[]);
mustLive(count($m->visualizationMessages)===$initialMessages+1,'First message sends one small SDK payload');
mustLive(is_string($m->lastVisualizationWireValue), 'PV-Live-SDK-Update wird als JSON-String uebertragen');
$first=$m->lastVisualizationPayload;
mustLive(($first['type']??null)==='pv_live' && ($first['values']['power_w']??0)===3400.0,'Only value data, no heavy html');
mustLive(!isset($first['items']),'No full dashboard payload in live message');
$tileAfterFirst=(string)GetValue($m->GetIDForIdent('DWD_KACHEL_PV'));
SetValue($ids['power'],3420);
$messagesBefore=count($m->visualizationMessages);
$m->MessageSink(time(),$ids['power'],10603,[]);
mustLive(count($m->visualizationMessages)===$messagesBefore,'20 W change is suppressed until 30s');
mustLive($m->timers['PvLiveTimer']['interval']>0,'One-shot timer scheduled only for pending changes');
$due1=json_decode($m->GetBuffer('PvLiveState'),true)['due'];
SetValue($ids['power'],3560);
$m->MessageSink(time(),$ids['power'],10603,[]);
$due2=json_decode($m->GetBuffer('PvLiveState'),true)['due'];
mustLive($due2 < $due1-10,'Change greater than 50 W moves deadline to 5 seconds');
$state=json_decode($m->GetBuffer('PvLiveState'),true);
$state['sent']['power']['at']-=6;
$m->SetBuffer('PvLiveState',json_encode($state));
$m->PvLiveTick();
mustLive(($m->lastVisualizationPayload['values']['power_w']??null)===3560.0,'Large change sent after 5 seconds');
mustLive((string)GetValue($m->GetIDForIdent('DWD_KACHEL_PV'))===$tileAfterFirst,'HTML tile not rewritten on each 5-second update');
$state=json_decode($m->GetBuffer('PvLiveState'),true);
$state['sent']['power']['at']-=31;
$m->SetBuffer('PvLiveState',json_encode($state));
SetValue($ids['power'],3590);
$m->PvLiveTick();
mustLive(($m->lastVisualizationPayload['values']['power_w']??null)===3590.0,'Small change sent by 30-second maximum');
SetValue($ids['day'],18250.0);
SetValue($ids['total'],79300.0);
$state=json_decode($m->GetBuffer('PvLiveState'),true);
$state['sent']['day']['at']-=31;
$state['sent']['total']['at']-=61;
$state['tile']['at']-=65;
$m->SetBuffer('PvLiveState',json_encode($state));
$m->PvLiveTick();
$live=$m->lastVisualizationPayload;
mustLive(($live['values']['day_kwh']??null)===18.25 && ($live['values']['total_kwh']??null)===79.3,'Day and total follow independent throttling');
$newPV=(string)GetValue($m->GetIDForIdent('DWD_KACHEL_PV'));
$newReality=(string)GetValue($m->GetIDForIdent('DWD_KACHEL_PV_IST'));
mustLive($newPV!==$basePV && $newReality!==$baseReality,'Individual HTML tiles updated at throttled interval');
mustLive(str_contains($newPV,'data-dwd-live="power_w" data-dwd-digits="0">3.590</span>'),'PV power text updated without forecast redraw');
mustLive(str_contains($newReality,'data-dwd-live="total_kwh" data-dwd-digits="0">79</span>'),'Total counter updated in legacy PV-Ist');
$forecastStamp=(int)GetValue($m->GetIDForIdent('DWD_FORECAST_TIME'));
$m->MessageSink(time(),$ids['power'],10603,[]);
mustLive(GetValue($m->GetIDForIdent('DWD_FORECAST_TIME'))===$forecastStamp,'Live message never triggers new DWD download');
$GLOBALS['mockObjects'][$ids['power']]['VariableUpdated']=time()-1400;
$m->MessageSink(time(),$ids['power'],10603,[]);
mustLive(array_key_exists('power_kw',$m->lastVisualizationPayload['values']??[]) && $m->lastVisualizationPayload['values']['power_kw']===null,'Stale power becomes invalid instead of retaining old display');
// New PV source ID - old subscription is removed.
$newPower=81104;
$GLOBALS['mockObjects'][$newPower]=['ObjectType'=>2,'ObjectID'=>$newPower,'ParentID'=>10,
    'ObjectIdent'=>'new_source','VariableType'=>1,'VariableUpdated'=>time()];
$GLOBALS['mockValues'][$newPower]=1000;
$m->SetTestProperty('DW_PV_ID_LEISTUNG',$newPower);
$m->ApplyChanges();
mustLive(!isset($m->messages[$ids['power']]) && isset($m->messages[$newPower][10603]),'Resubscribe after changed configuration');
$m->SetTestProperty('DW_ORT','');
$m->ApplyChanges();
mustLive(empty($m->messages) && $m->timers['PvLiveTimer']['interval']===0,'Live subscriptions and timer removed when configuration incomplete');
$payload=$m->GetVisualizationTile();
mustLive(str_contains($payload,'pv_live'),'Main dashboard contains live message handler');
echo "PV Live update tests passed.\n";
