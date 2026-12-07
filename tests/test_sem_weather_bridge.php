<?php
declare(strict_types=1);

require __DIR__ . '/MockSymcon.php';
require __DIR__ . '/../DWDWeather/module.php';

function semAssert(bool $ok, string $reason): void
{
    if (!$ok) throw new RuntimeException('SEM bridge: ' . $reason);
    echo 'OK: ' . $reason . "\n";
}

$clock = (int)(ceil(time() / 3600) * 3600) + 35;
$first = intdiv($clock + 3599, 3600) * 3600;
$mos = [];
$icon = [];
$ecmwf = [];
for ($i = 0; $i < 52; $i++) {
    $start = $first + $i * 3600;
    $mos[] = [
        'ts'=>$start + 3600, 'temp'=>-3.5 + $i * 0.12, 'rain'=>$i % 7 === 0 ? 1.25 : 0.0,
        'wind'=>36.0, 'wind_dir'=>180.0, 'cloud'=>45.0, 'sun'=>0.0,
        'ww'=>2.0, 'prob'=>20.0, 'ghi'=>$i % 3 ? 0.0 : 330.0,
    ];
    $icon[] = [
        'ts'=>$start, 'temp'=>6.5 + $i * 0.1, 'rain'=>0.0,
        'wind'=>18.0, 'cloud'=>12.0, 'ghi'=>220.0, 'gti'=>240.0,
    ];
    $ecmwf[] = [
        'ts'=>$start, 'temp'=>9.8 + $i * 0.1, 'rain'=>0.0,
        'wind'=>10.8, 'cloud'=>70.0, 'ghi'=>210.0, 'gti'=>230.0,
    ];
}

$m = new DWDWeather(93101);
foreach ([
    'DW_ORT'=>'Testort', 'DW_LAT'=>50.7, 'DW_LON'=>12.8,
    'DW_WARNCELL_ID'=>'114521000', 'DW_WARNGEBIET_NAME'=>'Erzgebirgskreis',
    'DW_PV_KWP'=>6.7, 'DW_PV_TILT'=>45, 'DW_PV_AZIMUTH'=>45, 'DW_PV_PR'=>.82,
    'DW_PV_ID_TAGESERTRAG'=>16425, 'DW_PV_ID_GESAMTERTRAG'=>49528,
    'DW_PV_ID_LEISTUNG'=>23727, 'DW_PV_UNIT_TAGESERTRAG'=>'Wh',
    'DW_PV_UNIT_GESAMTERTRAG'=>'Wh', 'DW_PV_UNIT_LEISTUNG'=>'W',
] as $property=>$value) $m->SetTestProperty($property, $value);
$m->ApplyChanges();
$jsonId=$m->GetIDForIdent('DWD_SEM_WEATHER_HOURLY_JSON');
$validId=$m->GetIDForIdent('DWD_SEM_WEATHER_HOURLY_VALID');
semAssert($jsonId>0 && $validId>0 && IPS_GetParent($jsonId)===$m->InstanceID,
    'Regular SEM string and boolean are created directly on the same instance');
semAssert($GLOBALS['mockObjects'][$jsonId]['VariableType'] === 3 &&
    $GLOBALS['mockObjects'][$validId]['VariableType'] === 0 &&
    !($GLOBALS['mockObjects'][$jsonId]['Hidden'] ?? false),
    'SEM output is selectable, with the expected Symcon types');
$startup=json_decode((string)GetValue($jsonId),true,512,JSON_THROW_ON_ERROR);
semAssert(count($startup['hours'])===48 && !$startup['valid'] &&
    $startup['hours'][0]['tempC']===null && !GetValue($validId),
    'On new install, all 48 hours are explicitly invalid (no invented forecasts)');

$build=new ReflectionMethod($m, 'dwSEMWeatherBuild');
$models=['mos'=>$mos,'icon'=>$icon,'ecmwf'=>$ecmwf];
$info=[
    'mos'=>['fresh'=>true,'ts'=>$clock-240,'cached_after_error'=>false],
    'icon'=>['fresh'=>true,'ts'=>$clock-300,'cached_after_error'=>false],
    'ecmwf'=>['fresh'=>true,'ts'=>$clock-600,'cached_after_error'=>false],
];
$out=$build->invoke($m,$models,$info,$clock);
semAssert($out['schemaVersion']===1 && $out['source']==='SymconPVWetter' &&
    $out['timezone']==='Europe/Berlin' && $out['generated_at']===$clock,
    'EnergyManager format and generated timestamp');
semAssert(count($out['hours'])===48 && $out['valid'] && $out['valid_48h'] &&
    $out['valid_first_24h']===24 && $out['valid_hours']===48,
    'Forty-eight full hours available; first 24 contiguous and valid');
semAssert($out['valid_until']===$info['mos']['ts']+14*3600 &&
    $out['forecast_age_seconds'] === 240,
    'Validity expiry and age are based on the actual source fetch timestamp');
semAssert($out['hours'][0]['source']==='DWD-MOSMIX' &&
    $out['hours'][0]['start_ts']===$first && $out['hours'][0]['end_ts']===$first+3600,
    'MOSMIX model selected first, using its end-of-interval timestamp');
semAssert($out['hours'][0]['tempC']===-3.5 && $out['hours'][0]['windMps']===10.0 &&
    $out['hours'][0]['cloudCoverPct']===45.0 && $out['hours'][0]['precipitationMm']===1.25 &&
    $out['hours'][0]['globalRadiationWm2']===330.0,
    'Negative temperatures and all optional values, including km/h -> m/s conversion');
for($i=0;$i<48;$i++){
    if ($out['hours'][$i]['start_ts']!==$first+$i*3600 ||
        $out['hours'][$i]['end_ts']!==$first+($i+1)*3600) {
        throw new RuntimeException('Nonconsecutive hour #'.$i);
    }
}

// A non-existent DWD temperature may fall back to ICON, then to ECMWF;
// optional fields must only come from the selected source.
$models['mos'][3]['temp']=null;
$models['icon'][3]['rain']=2.5;
$models['mos'][3]['rain']=11.0;
$models['icon'][5]['wind']=null;
$models['mos'][4]['temp']=-1234; // invalid numeric sentinel, not a meteorological reading
$models['icon'][4]['temp']=null;
$out=$build->invoke($m,$models,$info,$clock);
semAssert($out['hours'][3]['source']==='ICON-D2' && $out['hours'][3]['tempC']===6.8 &&
    $out['hours'][3]['precipitationMm']===2.5,
    'Hourly MOSMIX gap falls back to ICON-D2 without mixing fields');
semAssert($out['hours'][4]['source']==='ECMWF' && $out['hours'][4]['tempC']===10.2,
    'Invalid MOSMIX sentinel and missing ICON temperature fall back to ECMWF');
semAssert($out['valid_until']===$info['icon']['ts']+9*3600 &&
    $out['forecast_age_seconds']===600,
    'Mixed-source validity ends when the earliest used first-24h model expires');
semAssert($out['hours'][5]['source']==='DWD-MOSMIX' && $out['hours'][5]['windMps']===10.0,
    'Availability is checked independently for every forecast hour');

// Missing optional values are ABSENT, while actual zeros must remain zeros.
$models['mos'][7]['wind']=null;
$models['mos'][7]['cloud']=null;
$models['mos'][7]['ghi']=null;
$models['mos'][7]['rain']=null;
$out=$build->invoke($m,$models,$info,$clock);
semAssert($out['hours'][7]['valid'] &&
    !array_key_exists('windMps',$out['hours'][7]) &&
    !array_key_exists('cloudCoverPct',$out['hours'][7]) &&
    !array_key_exists('precipitationMm',$out['hours'][7]) &&
    !array_key_exists('globalRadiationWm2',$out['hours'][7]),
    'Missing optional measurements are omitted, not converted into zeros');
semAssert($out['hours'][1]['precipitationMm']===0.0,
    'An observed zero forecast remains a real zero');

// No remaining temperature in a single hour makes the entire first 24h
// invalid, but does not erase the other forecast hours.
$models['mos'][8]['temp']=null;
$models['icon'][8]['temp']=null;
$models['ecmwf'][8]['temp']=null;
$out=$build->invoke($m,$models,$info,$clock);
semAssert(!$out['valid'] && $out['valid_first_24h']===23 &&
    $out['hours'][8]['tempC']===null && !$out['hours'][8]['valid'],
    'A gap in the first 24 hours disables the full interface, without inventing a value');
semAssert($out['hours'][9]['valid'] && $out['hours'][10]['valid'],
    'One missing hour does not corrupt neighboring valid hours');
$models=['mos'=>$mos, 'icon'=>$icon, 'ecmwf'=>$ecmwf];

// MOSMIX source ages after its TTL must never be treated as usable caches;
// the older but still fresh ECMWF may be selected if allowed.
$expiredInfo=$info;
$expiredInfo['mos']=['fresh'=>false,'ts'=>$clock - 20*3600];
$expiredInfo['icon']=['fresh'=>false,'ts'=>$clock - 10*3600];
$out=$build->invoke($m,$models,$expiredInfo,$clock);
semAssert($out['valid'] && $out['hours'][0]['source']==='ECMWF',
    'Expired MOSMIX and ICON are excluded; valid ECMWF is reused');
foreach($expiredInfo as &$state) $state['fresh']=false;
unset($state);
$out=$build->invoke($m,$models,$expiredInfo,$clock);
semAssert(!$out['valid'] && $out['valid_hours']===0 &&
    $out['hours'][0]['tempC']===null && $out['valid_until']===$clock,
    'Expired models are not silently published as valid forecasts');

// The 48-hour horizon may be incomplete but 24-hour validity stays true.
$out=$build->invoke($m,['mos'=>array_slice($mos,0,26),'icon'=>[], 'ecmwf'=>[]],
    ['mos'=>$info['mos'],'icon'=>['fresh'=>false], 'ecmwf'=>['fresh'=>false]],$clock);
semAssert($out['valid'] && !$out['valid_48h'] && count($out['hours'])===48 &&
    $out['valid_hours']===26 && $out['hours'][30]['tempC']===null,
    '24-hour forecast remains available when hours 27-48 are missing');

// UTC hours stay one hour apart across both Berlin daylight-saving changes.
$zone=new DateTimeZone('Europe/Berlin');
foreach ([
    ['2026-03-29 01:30:00', '2026-03-29 03:00 +02:00','2026-03-29 04:00 +02:00'],
    ['2026-10-25 01:30:00', '2026-10-25 02:00 +02:00','2026-10-25 02:00 +01:00'],
] as [$when,$expectedFirst,$expectedSecond]) {
    $at=(new DateTimeImmutable($when,$zone))->getTimestamp();
    $dst=$build->invoke($m,[],[],$at);
    $render=static fn(int $ts): string => (new DateTimeImmutable('@'.$ts))
        ->setTimezone($zone)->format('Y-m-d H:i P');
    semAssert($render($dst['hours'][0]['start_ts'])===$expectedFirst &&
        $render($dst['hours'][1]['start_ts'])===$expectedSecond,
        'Berlin DST transition does not collapse or invent hours at '.$when);
    for($i=1;$i<48;$i++){
        if ($dst['hours'][$i]['start_ts']-$dst['hours'][$i-1]['start_ts']!==3600) {
            throw new RuntimeException('DST gap at '.$when.' #'.$i);
        }
    }
}

// Real module integration: existing cached weather fills the SEM variable
// at ApplyChanges() without a network request or changes to the PV series.
// Include the immediately next real hour in addition to the deterministic
// forecast fixture, which deliberately starts one hour further out.
$firstAtRuntime = intdiv(time()+3599,3600)*3600;
array_unshift($mos,[
    'ts'=>$firstAtRuntime+3600,'temp'=>-3.5,'rain'=>0.0,
    'wind'=>36.0,'wind_dir'=>180.0,'cloud'=>45.0, 'sun'=>0.0,
    'ww'=>2.0,'prob'=>20.0,'ghi'=>0.0,
]);
foreach (['DWD_CACHE_FORECAST'=>$mos, 'DWD_CACHE_ICON'=>$icon, 'DWD_CACHE_ECMWF'=>$ecmwf] as $key=>$rows){
    SetValue($m->GetIDForIdent($key),json_encode($rows));
}
foreach(['DWD_FORECAST_TIME','DWD_ICON_TIME','DWD_ECMWF_TIME'] as $name){
    SetValue($m->GetIDForIdent($name),time());
}
$beforePV=(string)GetValue($m->GetIDForIdent('DWD_PV_JSON_HOURLY'));
$m->ApplyChanges();
$published=json_decode((string)GetValue($jsonId),true,512,JSON_THROW_ON_ERROR);
semAssert($published['valid'] && count($published['hours'])===48 &&
    (bool)GetValue($validId) && $published['hours'][0]['source']==='DWD-MOSMIX',
    'Upgrade publishes from already cached forecasts immediately');
semAssert((string)GetValue($m->GetIDForIdent('DWD_PV_JSON_HOURLY'))===$beforePV,
    'SEM update does not modify existing PV JSON');
$publish = new ReflectionMethod($m, 'dwSEMWeatherPublish');
$publish->invoke($m, ['mos'=>$mos, 'icon'=>$icon, 'ecmwf'=>$ecmwf],
    ['mos'=>['fresh'=>false,'ts'=>time()-86400],
     'icon'=>['fresh'=>false,'ts'=>time()-86400],
     'ecmwf'=>['fresh'=>false,'ts'=>time()-86400]],time());
semAssert(!GetValue($validId) &&
    json_decode((string)GetValue($jsonId),true,512,JSON_THROW_ON_ERROR)['valid']===false,
    'Publishing expired data immediately revokes the EnergyManager valid flag');
semAssert((string)GetValue($m->GetIDForIdent('DWD_PV_JSON_HOURLY'))===$beforePV,
    'Invalidating SEM weather still leaves PV output unchanged');
$m->ApplyChanges(); // Cache refresh from existing sources, no HTTP.

$oldJson=(string)GetValue($jsonId);
$m->MeasureTick();
semAssert((string)GetValue($jsonId)===$oldJson,
    'PV measurement tick does not regenerate SEM weather or trigger new downloads');
$m->SetTestProperty('DW_ORT', '');
$m->ApplyChanges();
semAssert(!GetValue($validId) &&
    json_decode((string)GetValue($jsonId),true,512,JSON_THROW_ON_ERROR)['valid']===false,
    'Incomplete configuration invalidates an existing SEM weather forecast');

echo 'All SEM weather bridge tests passed.'.PHP_EOL;
