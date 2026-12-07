<?php
declare(strict_types=1);

/**
 * Read-only hourly weather export for Symcon EnergyManager.
 *
 * Uses ONLY the forecasts already cached in DWDWeather. No HTTP requests,
 * no separate timer, no changes to the existing weather or PV pipeline.
 */
trait DWDSEMWeatherBridge
{
    private const SEM_WEATHER_HORIZON_HOURS = 48;
    private const SEM_WEATHER_MIN_HOURS = 24;
    private const SEM_SOURCE_TTL = [
        'mos' => 14 * 3600,
        'icon' => 9 * 3600,
        'ecmwf' => 15 * 3600,
    ];

    /** Missing and non-finite weather measurements are not replaced with zeros. */
    private function dwSEMWeatherNumber(mixed $value, ?float $min = null, ?float $max = null): ?float
    {
        if ((!is_int($value) && !is_float($value) && !is_string($value)) || !is_numeric($value)) {
            return null;
        }
        $number = (float)$value;
        if (!is_finite($number) || ($min !== null && $number < $min) ||
            ($max !== null && $number > $max)) {
            return null;
        }
        return $number;
    }

    /**
     * Pure serializer, accepting an explicit clock for deterministic DST tests.
     *
     * MOSMIX TTT/FF/N are forecasts at an endpoint. MOSMIX RR1c/Rad1h
     * describe the preceding full hour and therefore share that endpoint.
     * Open-Meteo's hourly time is the *start* of the hour. The two indexing
     * conventions are intentionally handled independently here; they do not
     * affect the existing dwFutureJoin()/PV logic.
     *
     * @param array $models Source arrays as stored in the weather cache.
     * @param array $info   Existing dwSourceState() data per model.
     */
    private function dwSEMWeatherBuild(array $models, array $info, int $now): array
    {
        // Unix time is independent of local clock changes. At an exact hour,
        // that hour is the next complete interval; otherwise use the next one.
        $firstStart = intdiv($now + 3599, 3600) * 3600;
        $maps = [];
        $sources = [
            'mos' => 'DWD-MOSMIX',
            'icon' => 'ICON-D2',
            'ecmwf' => 'ECMWF',
        ];
        $sourceStates = [];
        foreach ($sources as $name => $label) {
            $state = is_array($info[$name] ?? null) ? $info[$name] : [];
            $stamp = (int)($state['ts'] ?? 0);
            $expiry = $stamp > 0 ? $stamp + self::SEM_SOURCE_TTL[$name] : 0;
            $fresh = ($state['fresh'] ?? false) === true && $stamp > 0 &&
                $stamp <= $now + 60 && $now < $expiry;
            $maps[$name] = $fresh ? $this->dwRowsMap(is_array($models[$name] ?? null) ? $models[$name] : []) : [];
            $sourceStates[$name] = [
                'source' => $label,
                'valid' => $fresh && $maps[$name] !== [],
                'updated_at' => $stamp,
                'age_seconds' => $stamp > 0 ? max(0, $now - $stamp) : null,
                'valid_until' => $expiry,
                'cached_after_error' => (bool)($state['cached_after_error'] ?? false),
            ];
        }

        $hours = [];
        $first24Valid = 0;
        $allValid = 0;
        $first24Expiries = [];
        $usedAges = [];
        for ($i = 0; $i < self::SEM_WEATHER_HORIZON_HOURS; $i++) {
            $start = $firstStart + ($i * 3600);
            $end = $start + 3600;
            $slot = [
                'start_ts' => $start,
                'end_ts' => $end,
                'tempC' => null,
                'valid' => false,
                'source' => null,
            ];
            foreach ($sources as $name => $label) {
                // DWD MOSMIX timestamps indicate the *end* of the hour, while
                // Open-Meteo/ICON/ECMWF timestamps indicate its beginning.
                $sourceTs = $name === 'mos' ? $end : $start;
                $row = $maps[$name][$sourceTs] ?? null;
                if (!is_array($row)) continue;
                $temp = $this->dwSEMWeatherNumber($row['temp'] ?? null, -100.0, 80.0);
                if ($temp === null) continue;

                $slot['tempC'] = round($temp, 2);
                $slot['valid'] = true;
                $slot['source'] = $label;
                $slot['source_updated_at'] = $sourceStates[$name]['updated_at'];

                // All existing weather parsers store wind in km/h, including
                // Open-Meteo (its default wind speed unit is km/h).
                $wind = $this->dwSEMWeatherNumber($row['wind'] ?? null, 0.0);
                if ($wind !== null) $slot['windMps'] = round($wind / 3.6, 3);
                $cloud = $this->dwSEMWeatherNumber($row['cloud'] ?? null, 0.0, 100.0);
                if ($cloud !== null) $slot['cloudCoverPct'] = round($cloud, 2);
                $rain = $this->dwSEMWeatherNumber($row['rain'] ?? null, 0.0);
                if ($rain !== null) $slot['precipitationMm'] = round($rain, 3);
                $radiation = $this->dwSEMWeatherNumber($row['ghi'] ?? null, 0.0);
                if ($radiation !== null) $slot['globalRadiationWm2'] = round($radiation, 2);

                $allValid++;
                $usedAges[] = $sourceStates[$name]['age_seconds'];
                if ($i < self::SEM_WEATHER_MIN_HOURS) {
                    $first24Valid++;
                    $first24Expiries[] = $sourceStates[$name]['valid_until'];
                }
                break; // No field mixing across models within the same hour.
            }
            $hours[] = $slot;
        }

        // True only when the immediate 24 FULL hours are consecutive AND
        // temperature-complete; 48 h are always published, possibly partial.
        $valid = $first24Valid === self::SEM_WEATHER_MIN_HOURS && $first24Expiries !== [];
        $validUntil = $valid ? min($first24Expiries) : $now;
        $valid = $valid && $validUntil > $now;
        return [
            'schemaVersion' => 1,
            'source' => 'SymconPVWetter',
            'timezone' => 'Europe/Berlin',
            'generated_at' => $now,
            'valid_until' => $validUntil,
            'valid' => $valid,
            'forecast_age_seconds' => $usedAges !== [] ? max($usedAges) : null,
            'horizon_hours' => self::SEM_WEATHER_HORIZON_HOURS,
            'valid_hours' => $allValid,
            'valid_first_24h' => $first24Valid,
            'valid_48h' => $allValid === self::SEM_WEATHER_HORIZON_HOURS,
            'sources' => $sourceStates,
            'hours' => $hours,
        ];
    }

    /** Write the EnergyManager bridge without touching PV/visualization values. */
    private function dwSEMWeatherPublish(array $models, array $info, int $now): void
    {
        $jsonID = @IPS_GetObjectIDByIdent('DWD_SEM_WEATHER_HOURLY_JSON', $this->InstanceID);
        $flagID = @IPS_GetObjectIDByIdent('DWD_SEM_WEATHER_HOURLY_VALID', $this->InstanceID);
        if ($jsonID === false || $flagID === false) return;

        $document = $this->dwSEMWeatherBuild($models, $info, $now);
        $json = json_encode($document,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        // Publish the contents first, then expose readiness. Consumers which
        // react to the boolean will always see the matching document.
        $this->dwSetIfDifferent((int)$jsonID, $json);
        $this->dwSetIfDifferent((int)$flagID, (bool)$document['valid']);
    }

    /** On upgrade, populate the new variable from existing caches immediately. */
    private function dwSEMWeatherPublishCached(): void
    {
        $names = [
            'mos' => ['DWD_CACHE_FORECAST', 'DWD_FORECAST_TIME', 14 * 3600, true],
            'icon' => ['DWD_CACHE_ICON', 'DWD_ICON_TIME', 9 * 3600, $this->setting('DW_OM_ENABLE')],
            'ecmwf' => ['DWD_CACHE_ECMWF', 'DWD_ECMWF_TIME', 15 * 3600, $this->setting('DW_OM_ENABLE')],
        ];
        $models = [];
        $info = [];
        $now = time();
        $fetchID = @IPS_GetObjectIDByIdent('DWD_FETCH_STATE_JSON', $this->InstanceID);
        $fetch = $fetchID !== false ? json_decode((string)GetValue((int)$fetchID), true) : null;
        if (!is_array($fetch)) $fetch = [];
        foreach ($names as $key => [$cacheIdent, $stampIdent, $maxAge, $enabled]) {
            $id = @IPS_GetObjectIDByIdent($cacheIdent, $this->InstanceID);
            $stampID = @IPS_GetObjectIDByIdent($stampIdent, $this->InstanceID);
            $cache = $id !== false ? json_decode((string)GetValue((int)$id), true) : null;
            $models[$key] = is_array($cache) ? $cache : [];
            $stamp = $stampID !== false ? (int)GetValue((int)$stampID) : 0;
            $info[$key] = [
                'fresh' => (bool)$enabled && $stamp > 0 && $now - $stamp < $maxAge,
                'ts' => $stamp,
                'cached_after_error' => ($fetch[$key]['result'] ?? '') === 'error' &&
                    (int)($fetch[$key]['attempt_ts'] ?? 0) >= $stamp && $stamp > 0,
            ];
        }
        $this->dwSEMWeatherPublish($models, $info, $now);
    }
}
