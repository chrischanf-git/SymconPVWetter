<?php
declare(strict_types=1);

/** Logik des bisherigen DWD-Skripts V3.5, nun pro Instanz gekapselt. */
trait DWDWeatherEngine
{
private function dwEsc($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}


private function dwFmt($value, int $digits = 1): string
{
    return is_numeric($value) ? number_format((float)$value, $digits, ',', '.') : '–';
}


private function dwLog(string $msg): void
{
    IPS_LogMessage('DWD MOSMIX '.$this->setting('DW_ORT'), $msg);
}


private function dwHttp(string $url, int $maxBytes = 3000000): string
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET', 'timeout' => $this->setting('DW_HTTP_TIMEOUT_S'), 'ignore_errors' => true,
            'header' => "User-Agent: IPSymcon-DWD-MOSMIX/3.5\r\nAccept: */*\r\n",
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]
    ]);
    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $lastWarning = '';
        unset($http_response_header); // Never reuse response headers from the previous attempt.
        // Capture only this HTTP request's warning, not a previous PHP warning.
        set_error_handler(static function (int $level, string $message) use (&$lastWarning): bool {
            $lastWarning = $message;
            return true;
        });
        try {
            $result = file_get_contents($url, false, $context, 0, $maxBytes + 1);
            $headers = $http_response_header ?? [];
        } finally {
            restore_error_handler();
        }
        $code = 0;
        foreach ($headers as $header) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~i', $header, $m)) {
                $code = (int)$m[1];
            }
        }
        if ($result !== false && strlen($result) > $maxBytes) {
            throw new RuntimeException('Antwort groesser als zulaessige Downloadgroesse');
        }
        if ($result !== false && ($code === 0 || $code === 200) && $result !== '') {
            return $result;
        }
        $reason = $result === false
            ? 'Verbindungsfehler: '.($lastWarning !== '' ? $lastWarning : 'keine Antwort')
            : ($result === '' ? 'Leere Serverantwort' : 'HTTP '.$code);
        // If the server actively rejected a request (e.g. 400 or 401), do not retry.
        $transient = $result === false || $result === '' ||
            in_array($code, [408, 425, 429, 500, 502, 503, 504], true);
        if (preg_match('~(certificate verify failed|SSL certificate|certificate has expired|hostname mismatch)~i', $reason)) {
            $transient = false;
        }
        // Prevent the secret from appearing in logs or UI if it was embedded in the URL.
        $reason = $this->dwSafeFetchError($reason);
        if ($transient && $attempt === 1) {
            $this->dwLog('Download kurzzeitig fehlgeschlagen; zweiter Versuch nach ' .
                $this->setting('DW_HTTP_RETRY_PAUSE_MS') . ' ms. Ursache: ' . $reason);
            usleep(max(0, $this->setting('DW_HTTP_RETRY_PAUSE_MS')) * 1000);
            continue;
        }
        throw new RuntimeException('Download nach '.$attempt.' Versuch'.($attempt===1?'':'en').' fehlgeschlagen: '.$reason);
    }
    throw new RuntimeException('Download fehlgeschlagen');
}


private function dwSafeFetchError(string $message): string
{
    // Avoid leaking customer API keys in Symcon logs, status variables or JSON.
    if ($this->setting('DW_OM_API_KEY') !== '') {
        $message = str_replace([$this->setting('DW_OM_API_KEY'), rawurlencode($this->setting('DW_OM_API_KEY'))], '[geschuetzt]', $message);
    }
    $message = preg_replace('~([?&]apikey=)[^&\s)]+~i', '$1[geschuetzt]', $message) ?? $message;
    if (preg_match('~(php_network_getaddresses|getaddrinfo|name resolution|could not resolve host)~i', $message)) {
        return 'DNS-Namensaufloesung fehlgeschlagen';
    }
    if (preg_match('~(connection timed out|operation timed out|timed out)~i', $message)) {
        return 'Zeitueberschreitung beim Serverkontakt';
    }
    return $this->dwSubstrSafe(trim($message), 420);
}


private function dwSubstrSafe(string $value, int $limit): string
{
    // mbstring is optional in the Symcon runtime.
    if (function_exists('mb_substr')) return mb_substr($value, 0, $limit, 'UTF-8');
    return substr($value, 0, $limit);
}

/** Liest den ersten .kml-Eintrag aus einer KMZ (ZIP), direkt im RAM. */


private function dwKmlFromKmz(string $zip): string
{
    // ZIP End of Central Directory (ohne ZipArchive und ohne temporaere Dateien)
    $end = strrpos($zip, "PK\x05\x06");
    if ($end === false || strlen($zip) < $end + 22) {
        throw new RuntimeException('Ungueltige KMZ-Datei (ZIP-Ende fehlt)');
    }
    $count = unpack('v', substr($zip, $end + 10, 2))[1];
    $offset = unpack('V', substr($zip, $end + 16, 4))[1];
    for ($entry = 0; $entry < min($count, 30); $entry++) {
        if (substr($zip, $offset, 4) !== "PK\x01\x02") {
            throw new RuntimeException('ZIP-Zentralverzeichnis ungueltig');
        }
        $method = unpack('v', substr($zip, $offset + 10, 2))[1];
        $packed = unpack('V', substr($zip, $offset + 20, 4))[1];
        $unpacked = unpack('V', substr($zip, $offset + 24, 4))[1];
        $nameLen = unpack('v', substr($zip, $offset + 28, 2))[1];
        $extraLen = unpack('v', substr($zip, $offset + 30, 2))[1];
        $commentLen = unpack('v', substr($zip, $offset + 32, 2))[1];
        $local = unpack('V', substr($zip, $offset + 42, 4))[1];
        $name = substr($zip, $offset + 46, $nameLen);
        $offset += 46 + $nameLen + $extraLen + $commentLen;
        if (!preg_match('/\.kml$/i', $name)) {
            continue;
        }
        if ($unpacked > 7000000 || $packed > 3000000) {
            throw new RuntimeException('KMZ-Inhalt zu gross');
        }
        if (substr($zip, $local, 4) !== "PK\x03\x04") {
            throw new RuntimeException('ZIP-Dateikopf ungueltig');
        }
        $localNameLen = unpack('v', substr($zip, $local + 26, 2))[1];
        $localExtraLen = unpack('v', substr($zip, $local + 28, 2))[1];
        $payloadOffset = $local + 30 + $localNameLen + $localExtraLen;
        $compressed = substr($zip, $payloadOffset, $packed);
        if (strlen($compressed) !== $packed) {
            throw new RuntimeException('KMZ-Daten sind unvollstaendig');
        }
        $xml = $method === 0 ? $compressed : ($method === 8 ? @gzinflate($compressed) : false);
        if (!is_string($xml) || strlen($xml) < 100 || strlen($xml) > 7000000) {
            throw new RuntimeException('KMZ-Kompressionsformat ungueltig/nicht unterstuetzt');
        }
        return $xml;
    }
    throw new RuntimeException('Keine KML-Datei in KMZ gefunden');
}

/** Die bei DWD veroeffentlichten Stationskoordinaten sind Grad.Minuten, nicht Dezimalgrad. */


private function dwDegreesMinutes(string $text): ?float
{
    if (!preg_match('/^(-?)(\d{1,3})\.(\d{1,2})$/', $text, $m)) {
        return null;
    }
    if ((int)$m[3] > 59) {
        return null;
    }
    $value = (int)$m[2] + (int)$m[3] / 60;
    return $m[1] === '-' ? -$value : $value;
}


private function dwKm(float $latA, float $lonA, float $latB, float $lonB): float
{
    $p1 = deg2rad($latA);
    $p2 = deg2rad($latB);
    $dl = deg2rad($lonB - $lonA);
    $dp = deg2rad($latB - $latA);
    $a = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;
    return 12742.0 * asin(min(1.0, sqrt($a)));
}


private function dwFindLocalStation(): array
{
    if ($this->setting('DW_STATION_MANUELL') !== '') {
        return ['id' => $this->setting('DW_STATION_MANUELL'), 'name' => 'Manuell', 'km' => null];
    }
    $url = 'https://www.dwd.de/DE/leistungen/met_verfahren_mosmix/mosmix_stationskatalog.cfg?view=nasPublication&nn=16102';
    $catalog = $this->dwHttp($url, 800000);
    $candidates = [];
    $ortKurz = trim(explode('(', trim(explode('/', $this->setting('DW_ORT'), 2)[0]), 2)[0]);
    foreach (preg_split('/\R/', $catalog) as $line) {
        $cols = preg_split('/\s+/', trim($line));
        if (count($cols) < 6) {
            continue;
        }
        $n = count($cols);
        $id = $cols[0];
        if (!preg_match('/^[A-Z0-9]{4,7}$/i', $id)) {
            continue;
        }
        $latitude = $this->dwDegreesMinutes($cols[$n - 3]);
        $longitude = $this->dwDegreesMinutes($cols[$n - 2]);
        $height = is_numeric($cols[$n - 1]) ? (int)$cols[$n - 1] : null;
        if ($latitude === null || $longitude === null || $height === null) {
            continue;
        }
        $km = $this->dwKm($this->setting('DW_LAT'), $this->setting('DW_LON'), $latitude, $longitude);
        if ($km > 30) {
            continue;
        }
        $name = implode(' ', array_slice($cols, 2, -3));
        $score = $km + min(12, abs($height - $this->setting('DW_HOEHE_M')) / 75);
        if ($ortKurz !== '' && preg_match('~^'.preg_quote($ortKurz, '~').'(?:\W|$)~iu', $name)) {
            $score -= 50; // Ein lokaler Vorhersagepunkt ist besonders geeignet.
        }
        $candidates[] = ['id' => $id, 'name' => $name, 'km' => round($km, 1), 'score' => $score];
    }
    if (!$candidates) {
        throw new RuntimeException('DWD-Stationskatalog enthaelt keinen gueltigen Punkt um ' . $this->setting('DW_ORT'));
    }
    usort($candidates, static fn($a, $b) => $a['score'] <=> $b['score']);
    return ['id' => $candidates[0]['id'], 'name' => $candidates[0]['name'], 'km' => $candidates[0]['km']];
}



private function dwReadMosmix(string $xml): array
{
    // Durch Namensraum-Prefixe unabhaengiger, kompakter Parser des DWD-KML-Formats.
    preg_match_all('~<(?:[\w.-]+:)?TimeStep\b[^>]*>([^<]+)</(?:[\w.-]+:)?TimeStep>~i', $xml, $matches);
    $steps = [];
    foreach ($matches[1] as $datetime) {
        try {
            $steps[] = (new DateTimeImmutable(trim($datetime)))->getTimestamp();
        } catch (Throwable $e) {
            throw new RuntimeException('Ungueltige Zeitangabe in MOSMIX-KML');
        }
    }
    if (count($steps) < 24) {
        throw new RuntimeException('MOSMIX-KML: zu wenige Zeitschritte (' . count($steps) . ')');
    }
    preg_match_all('~<(?:[\w.-]+:)?Forecast\b[^>]*\b(?:[\w.-]+:)?elementName\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)</(?:[\w.-]+:)?Forecast>~is', $xml, $forecasts, PREG_SET_ORDER);
    $wanted = ['TTT' => true, 'RR1c' => true, 'R101' => true, 'SunD1' => true,
               'FF' => true, 'DD' => true, 'N' => true, 'ww' => true, 'Rad1h' => true];
    $columns = [];
    foreach ($forecasts as $forecast) {
        $param = $forecast[1];
        if (!isset($wanted[$param])) {
            continue;
        }
        $values = preg_split('/\s+/', trim(strip_tags($forecast[2])));
        if (count($values) !== count($steps)) {
            $this->dwLog('MOSMIX-Feld ' . $param . ' hat ' . count($values) . ' statt ' . count($steps) . ' Werte.');
            continue;
        }
        $columns[$param] = array_map(static function ($value) {
            return is_numeric($value) ? (float)$value : null;
        }, $values);
    }
    if (!isset($columns['TTT'])) {
        throw new RuntimeException('MOSMIX-KML enthaelt keine passende Temperaturreihe (TTT)');
    }
    $rows = [];
    foreach ($steps as $i => $timestamp) {
        $at = static function (string $key) use ($columns, $i): ?float {
            return $columns[$key][$i] ?? null;
        };
        $temp = $at('TTT');
        $rain = $at('RR1c');
        $sun = $at('SunD1');
        $wind = $at('FF');
        $rad = $at('Rad1h'); // kJ/m2 je vorheriger Stunde
        $rows[] = [
            'ts'   => $timestamp,
            'temp' => $temp === null ? null : round($temp - 273.15, 2),
            'rain' => $rain === null ? null : max(0.0, $rain),
            'prob' => $at('R101'),
            'sun'  => $sun === null ? null : min(3600.0, max(0.0, $sun)),
            'wind' => $wind === null ? null : max(0.0, $wind * 3.6),
            'wind_dir' => ($at('DD') !== null && $at('DD') >= 0 && $at('DD') <= 360) ? (float)$at('DD') : null,
            'cloud'=> $at('N'),
            'ghi'  => $rad === null ? null : max(0.0, round($rad / 3.6, 2)), // W/m2 (Stundenmittel)
            'ww'   => $at('ww'),
        ];
    }
    return $rows;
}



private function dwWarningsFromFeed(string $raw): array
{
    $raw = trim(preg_replace('/^\xEF\xBB\xBF/', '', $raw));
    if ($raw === '' || $raw[0] !== '{') {
        // DWD-Warnapp liefert teils JSONP: warnWetter.loadWarnings({...});
        if (!preg_match('/^\s*warnWetter\.loadWarnings\s*\(\s*(\{.*\})\s*\)\s*;?\s*$/s', $raw, $m)) {
            throw new RuntimeException('DWD-Warnungen: unerwartetes JSON/JSONP-Format');
        }
        $raw = $m[1];
    }
    $doc = json_decode($raw, true);
    if (!is_array($doc) || !isset($doc['warnings']) || !is_array($doc['warnings'])) {
        throw new RuntimeException('DWD-Warnungen: ungueltige Datenstruktur (' . json_last_error_msg() . ')');
    }
    $warn = [];
    foreach (['warnings', 'vorabInformation'] as $kind) {
        $groups = $doc[$kind] ?? [];
        if (!is_array($groups)) {
            continue;
        }
        foreach ($groups as $warnCellID => $entries) {
            if ((string)$warnCellID !== $this->setting('DW_WARNCELL_ID') || !is_array($entries)) {
                continue;
            }
            foreach ($entries as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $end = $this->dwTime($item['end'] ?? 0);
                if ($end > 0 && $end < time()) {
                    continue; // abgelaufene Warnungen nicht anzeigen
                }
                $warn[] = [
                    'type' => (int)($item['type'] ?? -1),
                    'level' => $kind === 'vorabInformation' ? 1 : (int)($item['level'] ?? 2),
                    'start' => $this->dwTime($item['start'] ?? 0),
                    'end' => $end,
                    'headline' => (string)($item['headline'] ?? ($item['event'] ?? 'Wetterwarnung')),
                    'event' => (string)($item['event'] ?? 'Wetterwarnung'),
                    'description' => (string)($item['description'] ?? ''),
                    'instruction' => (string)($item['instruction'] ?? ''),
                    'regionName' => (string)($item['regionName'] ?? 'Erzgebirgskreis'),
                ];
            }
        }
    }
    usort($warn, static function (array $a, array $b): int {
        return ($b['level'] <=> $a['level']) ?: ($a['start'] <=> $b['start']);
    });
    return $warn;
}


private function dwTime($time): int
{
    if (!is_numeric($time)) {
        return 0;
    }
    $t = (float)$time;
    return (int)floor($t > 100000000000 ? $t / 1000 : $t);
}


private function dwWeather(?float $code, ?float $cloud = null): array
{
    // MOSMIX ww: getrennte Arten und Staerken statt eines gemeinsamen
    // Symbols fuer Regen/Schauer bzw. Schnee/Schneeschauer.
    $w = $code === null ? -1 : (int)$code;
    if ($w >= 91 && $w <= 99) return ['⛈️', 'Gewitter'];
    if ($w >= 80 && $w <= 82) {
        return ['🌦️', [80 => 'Leichter Regenschauer', 81 => 'Regenschauer', 82 => 'Starker Regenschauer'][$w]];
    }
    if ($w >= 83 && $w <= 84) {
        return ['🌨️', $w === 83 ? 'Leichter Schneeregenschauer' : 'Starker Schneeregenschauer'];
    }
    if ($w >= 85 && $w <= 86) {
        return ['🌨️', $w === 85 ? 'Leichter Schneeschauer' : 'Starker Schneeschauer'];
    }
    if ($w === 68 || $w === 69) return ['🌨️', $w === 68 ? 'Leichter Schneeregen' : 'Starker Schneeregen'];
    if ($w >= 70 && $w <= 79) {
        if ($w === 71 || $w === 70 || $w === 77 || $w === 78) return ['❄️', 'Leichter Schneefall'];
        if ($w >= 74 && $w <= 75) return ['❄️', 'Starker Schneefall'];
        return ['❄️', 'Schnee'];
    }
    if ($w >= 50 && $w <= 57) {
        if ($w === 56 || $w === 57) return ['🌧️', 'Gefrierender Regen'];
        return ['🌦️', $w <= 51 ? 'Leichter Nieselregen' : ($w >= 55 ? 'Starker Nieselregen' : 'Nieselregen')];
    }
    if ($w >= 60 && $w <= 67) {
        if ($w >= 66) return ['🌧️', 'Gefrierender Regen'];
        return ['🌧️', $w <= 61 ? 'Leichter Regen' : ($w >= 65 ? 'Starker Regen' : 'Regen')];
    }
    if ($w >= 40 && $w <= 49) return ['🌫️', 'Nebel'];
    if ($cloud !== null) {
        if ($cloud < 18) return ['☀️', 'Heiter'];
        if ($cloud < 45) return ['🌤️', 'Leicht bewölkt'];
        if ($cloud < 78) return ['⛅', 'Bewölkt'];
        return ['☁️', 'Bedeckt'];
    }
    return ['🌤️', 'Wechselhaft'];
}


/**
 * Genau aufeinanderfolgende Kalendertage in Europe/Berlin (auch DST-sicher).
 * Ein Unix-Tag mit +86400 Sekunden waere am Zeitumstellungstag falsch.
 */
private function dwWeekCalendarDates(int $fromTs, int $count): array
{
    $date = (new \DateTimeImmutable('@' . $fromTs))
        ->setTimezone(new \DateTimeZone('Europe/Berlin'))
        ->setTime(0, 0);
    $dates = [];
    for ($i = 0; $i < $count; $i++) {
        $dates[] = $date->modify('+' . $i . ' days')->format('Y-m-d');
    }
    return $dates;
}

private function dwAggregateDay(array $rows, int $days = 0): array
{
    // Existing instances may explicitly contain the previous value 7. Upgrade
    // those automatically, without changing user configuration or object IDs.
    $days = $days > 0 ? $days : (int)$this->setting('DW_TAGE');
    if ($days === 7) $days = 10;
    $days = max(1, min(10, $days));
    if (!$rows) return []; // Existing empty-data warning remains visible.
    $now = time();
    $tz = new \DateTimeZone('Europe/Berlin');
    $localDays = [];
    foreach ($this->dwWeekCalendarDates($now, $days) as $key) {
        // Missing hours/days remain visibly missing. We never synthesize
        // temperatures, rain amounts or weather codes to fill day 8-10.
        $localDays[$key] = ['day' => $key, 'tmin' => null, 'tmax' => null,
            'rain' => 0.0, 'rainN' => 0, 'sun' => 0.0, 'sunN' => 0, 'ghi' => 0.0, 'ghiN' => 0,
            'prob' => null, 'wind' => null, 'wind_dir' => null, 'noon' => null, 'noonDiff' => PHP_INT_MAX];
    }
    foreach ($rows as $row) {
        if (!isset($row['ts']) || !is_numeric($row['ts']) || $row['ts'] < $now - 3600) continue;
        $key = (new \DateTimeImmutable('@' . (int)$row['ts']))->setTimezone($tz)->format('Y-m-d');
        if (!isset($localDays[$key])) continue;
        $d = &$localDays[$key];
        if (isset($row['temp']) && is_numeric($row['temp'])) {
            $d['tmin'] = $d['tmin'] === null ? $row['temp'] : min($d['tmin'], $row['temp']);
            $d['tmax'] = $d['tmax'] === null ? $row['temp'] : max($d['tmax'], $row['temp']);
        }
        if (isset($row['rain']) && is_numeric($row['rain'])) { $d['rain'] += $row['rain']; $d['rainN']++; }
        if (isset($row['sun']) && is_numeric($row['sun'])) { $d['sun'] += $row['sun']; $d['sunN']++; }
        if (isset($row['ghi']) && is_numeric($row['ghi'])) { $d['ghi'] += $row['ghi'] / 1000; $d['ghiN']++; }
        if (isset($row['prob']) && is_numeric($row['prob'])) $d['prob'] = $d['prob'] === null ? $row['prob'] : max($d['prob'], $row['prob']);
        if (isset($row['wind']) && is_numeric($row['wind']) && ($d['wind'] === null || $row['wind'] > $d['wind'])) {
            $d['wind'] = $row['wind'];
            $d['wind_dir'] = $row['wind_dir'] ?? null;
        }
        $noonDiff = abs((int)(new \DateTimeImmutable('@' . (int)$row['ts']))->setTimezone($tz)->format('H') - 13);
        if ($noonDiff < $d['noonDiff']) { $d['noonDiff'] = $noonDiff; $d['noon'] = $row; }
        unset($d);
    }
    return array_values($localDays);
}

private function dw24hours(array $rows): array
{
    $now = time();
    $cutoff = (int)(ceil($now / 3600) * 3600);
    $out = [];
    foreach ($rows as $row) {
        if ($row['ts'] >= $cutoff) $out[] = $row;
        if (count($out) >= $this->setting('DW_STUNDEN')) break;
    }
    return $out;
}
/** Drehung: 0=Sued, 45=Suedwest, -45=Suedost, +/-180=Nord. */


private function dwPvDirection(float $azimuth): string
{
    $bearing = fmod(180 + $azimuth + 3600, 360);
    $names = ['Nord', 'Nordost', 'Ost', 'Suedost', 'Sued', 'Suedwest', 'West', 'Nordwest'];
    $index = ((int)round($bearing / 45)) % 8;
    return str_replace(['Suedwest','Suedost','Sued'], ['Südwest','Südost','Süd'], $names[$index]);
}


private function dwPvSpecs(bool $compact = false): string
{
    $base = $this->dwFmt($this->setting('DW_PV_KWP'), 1) . ' kWp · ' . $this->dwFmt($this->setting('DW_PV_TILT'), 0) . '° Dachneigung · ' .
        $this->dwEsc($this->dwPvDirection((float)$this->setting('DW_PV_AZIMUTH')));
    if ($compact) return $base;
    return $base . ' (Azimut ' . $this->dwFmt($this->setting('DW_PV_AZIMUTH'), 0) . '° ab Süd)' .
        ' · PR ' . $this->dwFmt($this->setting('DW_PV_PR') * 100, 0) . ' %' .
        ($this->setting('DW_PV_AC_LIMIT_W') > 0 ? ' · AC-Limit ' . $this->dwFmt($this->setting('DW_PV_AC_LIMIT_W'), 0) . ' W' : '');
}

/** Einfacher POST-Button, der auch in einer HTMLBox ohne eingebettetes JavaScript nutzbar ist. */


private function dwHookForm(string $action, string $caption, string $hook, string $token,
    string $frameName, string $buttonClass, bool $showFeedback): string
{
    $result = '<form class="dwx-action-form" method="post" action="'.$this->dwEsc($hook).'" target="'.$this->dwEsc($frameName).'">' .
        '<input type="hidden" name="dwd_action" value="'.$this->dwEsc($action).'">' .
        '<input type="hidden" name="dwd_token" value="'.$this->dwEsc($token).'">' .
        '<button type="submit" class="'.$this->dwEsc($buttonClass).'">'.$this->dwEsc($caption).'</button></form>';
    return $result . '<iframe class="dwx-action-frame'.($showFeedback ? '' : ' dwx-hidden-frame').'" name="'.$this->dwEsc($frameName).'" title="Symcon-Aktion" loading="lazy"></iframe>';
}


private function dwWarnBadgeLabel(array $warnings, bool $valid, int $fetched): array
{
    if (!$valid || $fetched < time() - 3600) return ['⚠️ Warnstatus ungeprüft', 'dwx-pill dwx-error'];
    if ($warnings) return ['⚠️ ' . count($warnings) . ' Warnung' . (count($warnings)===1?'':'en'), 'dwx-pill dwx-alert'];
    return ['✓ Keine Warnungen', 'dwx-pill'];
}
/** Nur-Lese-Zugriff auf Warnungen. Ein HMAC fuer die Ansicht kann keinen Abruf starten. */


private function dwWarningViewUrl(string $hook, string $token): string
{
    if ($hook === '' || !preg_match('/^[0-9a-f]{64}$/', $token)) return '';
    return $hook . '?dwd_view=warnings&dwd_key=' .
        rawurlencode(hash_hmac('sha256', 'dwd-warnings-only-v1', $token));
}
/** Read-only view of the independent 24-hour tile (same HMAC isolation as warnings). */
private function dwHourlyViewUrl(string $hook, string $token): string
{
    if ($hook === '' || !preg_match('/^[0-9a-f]{64}$/', $token)) return '';
    return $hook . '?dwd_view=hour&dwd_key=' .
        rawurlencode(hash_hmac('sha256', 'dwd-hour-only-v1', $token));
}

/** Ein normaler Link funktioniert ohne Script, iFrame oder VISU_OpenObject. */


private function dwForecastWarningButton(array $warnings, bool $valid, int $fetched,
    string $hook, string $token, string $frameName, bool $hookReady): string
{
    [$caption, $class] = $this->dwWarnBadgeLabel($warnings, $valid, $fetched);
    $url = $hookReady ? $this->dwWarningViewUrl($hook, $token) : '';
    if ($url === '') {
        return '<span class="'.$class.'" title="Warnungsuebersicht derzeit nicht verlinkt">'.$this->dwEsc($caption).'</span>';
    }
    return '<a href="'.$this->dwEsc($url).'" target="_blank" rel="noopener noreferrer" ' .
        'class="'.$class.' dwx-clickable" title="Vollstaendige DWD-Warnungsuebersicht oeffnen">' .
        $this->dwEsc($caption).' &#8599;</a>';
}

/** Wird nur bei Ersteinrichtung/manuellem Konsolenstart geprüft, nicht alle 5 Minuten. */


private function dwCSS(): string
{
    $base = <<<'CSS'
<style>
.dwx{font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",Arial,sans-serif;color:#eceef2;background:linear-gradient(145deg,#08090b,#15171b 78%);border:1px solid #35383d;border-radius:14px;padding:18px;box-sizing:border-box;overflow:hidden;color-scheme:dark}
.dwx *{box-sizing:border-box}.dwx-head{display:flex;justify-content:space-between;align-items:flex-start;gap:9px;flex-wrap:wrap}.dwx h2{font-size:21px;font-weight:750;letter-spacing:-.4px;line-height:1.25;margin:0}.dwx-sub{margin-top:5px;font-size:12px;line-height:1.55;color:#a4a9b4}.dwx-muted{font-size:12px;color:#a7aab3}.dwx-small{font-size:11px;color:#aab0bc;line-height:1.6}.dwx-strong{color:#f3f4f6}.dwx-muted b{color:#e5e7eb}
.dwx-pill{display:inline-flex;align-items:center;gap:5px;background:#18241f;color:#a9e4c1;border:1px solid #386149;border-radius:8px;padding:6px 9px;font-size:12px;font-weight:650;max-width:100%}.dwx-pill.dwx-alert{background:#624125;color:#ffdd9b;border-color:#c58a4e}.dwx-pill.dwx-error{background:#572c29;color:#ffd0ca;border-color:#bc5c52}.dwx-pill.dwx-quiet{background:#22262b;color:#c9cbd1;border-color:#42464e}
.dwx-days{display:grid;grid-template-columns:repeat(auto-fit,minmax(121px,1fr));gap:8px;margin-top:15px}.dwx-day{background:#1b1d22;border:1px solid #363a42;border-radius:8px;padding:12px 9px;text-align:center;min-height:176px}.dwx-date{font-size:12px;font-weight:750}.dwx-icon{font-size:27px;margin:6px 0 2px}.dwx-desc{min-height:29px;font-size:11px;color:#aeb4c0}.dwx-temp{font-weight:750;font-size:22px;letter-spacing:-.7px;margin:8px 0}.dwx-temp small{font-size:13px;font-weight:450;color:#aeb6c0}.dwx-meta{font-size:11px;line-height:1.9;color:#ccd2df}
.dwx-notice{font-size:12px;line-height:1.55;background:#393223;color:#ffe5b6;border:1px solid #866638;border-radius:8px;padding:10px 11px;margin-top:13px}.dwx-errorbox{border-radius:8px;margin-top:13px;padding:12px;font-size:12px;line-height:1.55;background:#492522;color:#ffe1db;border:1px solid #8f4940}.dwx-ok{background:#123329;border:1px solid #327868;border-radius:8px;padding:14px;margin-top:14px;color:#b7f4d9}
.dwx-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(143px,1fr));gap:8px;margin-top:15px}.dwx-stat{background:#1b1d22;border:1px solid #353940;border-radius:8px;padding:12px;min-width:0}.dwx-stat label{display:block;font-size:11px;color:#a3a9b6;margin-bottom:6px;line-height:1.4}.dwx-stat strong{font-size:22px;font-weight:760;letter-spacing:-.5px;white-space:nowrap}.dwx-stat strong small{font-size:12px;font-weight:450;color:#b5bac6}.dwx-stat .dwx-detail{margin-top:4px;font-size:11px;color:#a9afbb}
.dwx-chart-block{margin-top:16px}.dwx-chart-head{display:flex;gap:5px 12px;justify-content:space-between;flex-wrap:wrap;align-items:center;margin-bottom:7px}.dwx-chart-head h3{font-size:14px;font-weight:750;margin:0}.dwx-chart-head span{font-size:11px;color:#aeb5c1}.dwx-chart-scroll{width:100%;overflow-x:auto;background:#121418;border:1px solid #30343c;border-radius:8px;padding:8px 6px 2px}.dwx-chart-scroll svg{display:block;width:100%;min-width:630px;height:auto}.dwx-tiny{font-size:11px;line-height:1.6;color:#939aa7;margin-top:9px}
.dwx-key{display:flex;gap:9px 15px;flex-wrap:wrap;margin-top:11px;font-size:11px;color:#c5c9d1}.dwx-dot{display:inline-block;width:8px;height:8px;vertical-align:middle;border-radius:2px;margin-right:5px}.dwx-models{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:8px;margin-top:14px}.dwx-model{background:#1b1d22;border:1px solid #353940;border-radius:8px;padding:12px}.dwx-model h3{font-size:13px;font-weight:750;margin:0 0 6px}.dwx-model p{margin:5px 0;font-size:12px;line-height:1.5;color:#c9cfdb}.dwx-model .dwx-num{font-size:23px;letter-spacing:-.7px;font-weight:750;margin:4px 0}.dwx-model small{font-size:11px;color:#a6afbc}
.dwx-pvrow{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:7px;margin-top:12px}.dwx-pvday{background:#1b1d22;border:1px solid #393d44;border-radius:8px;padding:8px 5px;text-align:center}.dwx-pvday .dwx-dlabel{font-size:10px;color:#b9c0cc}.dwx-pvday .dwx-kwh{font-size:15px;font-weight:760;margin:7px 0}.dwx-pvday .dwx-subline{font-size:10px;color:#a7afba}.dwx-footer{font-size:11px;color:#9199a4;line-height:1.7;margin-top:16px}.dwx-footer a{color:#b4c8e3;text-decoration:none}
.dwx-warning{margin-top:12px;padding:13px;border-radius:8px;border:1px solid #b48c4d;background:#4a3828}.dwx-warning.dwx-l4{background:#612d2c;border-color:#e2655f}.dwx-warning.dwx-l5{background:#5b263e;border-color:#ed6196}.dwx-warning.dwx-l3{background:#644425;border-color:#d99a4e}.dwx-warning.dwx-l2{background:#39465a;border-color:#6fa6da}.dwx-warning.dwx-l1{background:#3a4b5e;border-color:#7195b6}.dwx-hourtable{margin-top:12px;overflow-x:auto;background:#131519;border:1px solid #30343c;border-radius:7px}
.dwx-hourtable table{width:100%;border-collapse:collapse;min-width:560px;font-size:12px}
.dwx-hourtable th{background:#1b1e23;color:#c1c7d1;text-align:right;white-space:nowrap;font-weight:700;padding:10px 10px;border-bottom:1px solid #393e48}
.dwx-hourtable th:first-child,.dwx-hourtable td:first-child{text-align:left}
.dwx-hourtable td{padding:8px 10px;text-align:right;font-variant-numeric:tabular-nums;border-bottom:1px solid #292d34;color:#dce0e7;white-space:nowrap}
.dwx-hourtable tr:nth-child(2n) td{background:#191c20}.dwx-hourtable tr:last-child td{border-bottom:0}
.dwx-hourtable .dwx-source{font-size:10px;color:#aeb7c4}.dwx-solar{color:#efc46c;font-weight:700}.dwx-legend{display:flex;flex-wrap:wrap;gap:8px 13px;margin-top:9px;font-size:11px;color:#b9c1cc}
.dwx-legend i{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:5px;vertical-align:middle}
.dwx-action-form{margin:0;display:inline-flex;max-width:100%}.dwx-action-form button{cursor:pointer;font-family:inherit}.dwx-action-form button:hover{filter:brightness(1.15)}.dwx-action-form button:focus-visible{outline:2px solid #f0c75c;outline-offset:2px}.dwx-clickable{text-decoration:underline;text-decoration-style:dotted;text-underline-offset:3px}.dwx-tools{display:flex;flex-direction:column;align-items:flex-end;gap:4px}.dwx-refresh{border-radius:7px;border:1px solid #7a683c;background:#2d291e;color:#f2d891;padding:9px 13px;font-size:12px;font-weight:720}.dwx-action-frame{display:block;width:280px;max-width:100%;height:30px;border:0;background:transparent;color:#b7dac1;overflow:hidden}.dwx-hidden-frame{display:none;width:0;height:0;visibility:hidden}
.dwx-pill.dwx-clickable{cursor:pointer;text-decoration:none;transition:filter .12s}.dwx-pill.dwx-clickable:hover{filter:brightness(1.25)}
.dwx-twohour-grid table{min-width:880px}.dwx-twohour-grid th:nth-child(2),.dwx-twohour-grid td:nth-child(2){text-align:left}.dwx-twohour-grid td:nth-child(2){color:#d3d7df}.dwx-twohour-grid td:nth-child(3){font-weight:700}
.dwx-warn-state{margin-top:15px;border:1px solid #454a54;border-radius:8px;padding:16px;display:flex;flex-direction:column;gap:7px;background:#22262c}.dwx-warn-state strong{font-size:19px}.dwx-warn-state span{font-size:12px;line-height:1.6}.dwx-warn-state-clear{background:#142c22;border-color:#387353;color:#b4edc9}.dwx-warn-state-error{background:#552e2c;border-color:#bc5c52;color:#ffd2ce}.dwx-warn-state-active{background:#513b29;border-color:#b88a4b;color:#ffe4b9}.dwx-warn-state-active.dwx-l2{background:#39465a;border-color:#6fa6da}.dwx-warn-state-active.dwx-l3{background:#644425;border-color:#d99a4e}.dwx-warn-state-active.dwx-l4{background:#612d2c;border-color:#e2655f}.dwx-warn-state-active.dwx-l5{background:#5b263e;border-color:#ed6196}
.dwx-warning h3{font-size:15px;margin:0 0 8px;line-height:1.35}.dwx-warning p{font-size:12px;line-height:1.6;color:#f1f3f6;margin:8px 0 0}.dwx-warning .dwx-time{font-size:11px;color:#d3e0ed}
/* Warnungskachel: moderne, reduzierte Darstellung; Warnstufen bleiben farblich codiert. */
.dwx.dwx-warnings-v2{background:linear-gradient(150deg,#191c20,#14171a);border:1px solid #343a41;border-radius:10px;padding:18px 20px 14px;max-width:100%;color:#eceef2}
.dwx-warnings-header{display:flex;justify-content:space-between;align-items:start;gap:12px;margin-bottom:17px}
.dwx-warnings-brand{display:flex;gap:10px;align-items:center;min-width:0}
.dwx-warnings-emblem{width:34px;height:34px;flex:0 0 34px;display:grid;place-items:center;border:1px solid #47413a;background:#29261e;border-radius:7px;color:#edc16e}
.dwx-warnings-heading{min-width:0}.dwx-warnings-heading h2{font-size:16px;line-height:1.25;letter-spacing:-.03em;font-weight:720;margin:0}
.dwx-warnings-location{font-size:11px;color:#9ba5b1;margin-top:4px;line-height:1.45}
.dwx-warnings-checked{font-size:10px;line-height:1.6;text-align:right;color:#bdc4d0;flex:0 0 auto}.dwx-warnings-checked span{color:#8894a2}
.dwx-warnings-state{--dwx-warn-accent:#88a0b7;--dwx-warn-tint:#222832;background:#202429;border:1px solid #414851;border-left:3px solid var(--dwx-warn-accent);border-radius:7px;padding:14px 15px;display:flex;gap:13px;align-items:center;min-width:0}
.dwx-warnings-state-icon{width:37px;height:37px;flex:0 0 37px;display:grid;place-items:center;font-size:21px;font-weight:800;background:var(--dwx-warn-tint);border:1px solid color-mix(in srgb,var(--dwx-warn-accent),transparent 62%);border-radius:7px;color:var(--dwx-warn-accent)}
.dwx-warnings-state-body{flex:1;min-width:0}.dwx-warnings-eyebrow{font-size:10px;letter-spacing:.07em;text-transform:uppercase;color:#9da8b5;margin-bottom:3px}
.dwx-warnings-state-body strong{display:block;font-size:20px;font-weight:720;letter-spacing:-.035em;line-height:1.2}
.dwx-warnings-state-body p{font-size:11px;line-height:1.5;color:#aeb7c1;margin:6px 0 0}
.dwx-warnings-status-chip{font-size:10px;font-weight:730;color:var(--dwx-warn-accent);background:var(--dwx-warn-tint);border:1px solid color-mix(in srgb,var(--dwx-warn-accent),transparent 70%);border-radius:5px;padding:6px 9px;white-space:nowrap;flex:0 0 auto}
.dwx-warnings-state-clear{--dwx-warn-accent:#80cba5;--dwx-warn-tint:#173b2e}
.dwx-warnings-state-error{--dwx-warn-accent:#ef9f86;--dwx-warn-tint:#45291f}
.dwx-warn-level-1{--dwx-warn-accent:#8aaed0;--dwx-warn-tint:#293b4d}
.dwx-warn-level-2{--dwx-warn-accent:#6daee8;--dwx-warn-tint:#203c56}
.dwx-warn-level-3{--dwx-warn-accent:#eac071;--dwx-warn-tint:#463821}
.dwx-warn-level-4{--dwx-warn-accent:#f0837a;--dwx-warn-tint:#4b2928}
.dwx-warn-level-5{--dwx-warn-accent:#ed89b6;--dwx-warn-tint:#48283c}
.dwx-warnings-list-title{display:flex;justify-content:space-between;gap:8px;align-items:center;margin:21px 0 9px;font-size:12px;color:#e6eaf0;font-weight:700}
.dwx-warnings-list-count{font-size:10px;color:#99a4b0;font-weight:500}
.dwx-warnings-list{display:grid;gap:9px}
.dwx-warnings-entry{background:#1c2025;border:1px solid #363d44;border-left:3px solid var(--dwx-warn-accent);border-radius:7px;padding:12px 14px;min-width:0}
.dwx-warnings-entry-top{display:flex;justify-content:space-between;gap:8px;align-items:center;margin-bottom:8px;flex-wrap:wrap}
.dwx-warnings-level{font-size:10px;font-weight:750;color:var(--dwx-warn-accent);letter-spacing:.015em}
.dwx-warnings-phase{font-size:10px;color:#adb6c2}
.dwx-warnings-entry h3{font-size:15px;line-height:1.35;font-weight:700;margin:0 0 12px;color:#f1f3f5;letter-spacing:-.015em}
.dwx-warnings-dates{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;max-width:440px;margin-top:7px}
.dwx-warnings-dates div{display:flex;flex-direction:column;gap:4px}.dwx-warnings-dates small{font-size:10px;color:#8c98a5}.dwx-warnings-dates strong{font-size:12px;color:#e0e5e9;font-weight:650;font-variant-numeric:tabular-nums}
.dwx-warnings-entry-context{font-size:11px;color:#98a5b2;margin:11px 0 0;line-height:1.45}
.dwx-warnings-more{margin-top:12px;border-top:1px solid #343b42;padding-top:0}
.dwx-warnings-more summary{display:flex;justify-content:space-between;align-items:center;list-style:none;cursor:pointer;color:#d1d7df;font-size:11px;font-weight:650;padding:12px 0 2px;min-height:36px;outline-offset:3px}
.dwx-warnings-more summary::-webkit-details-marker{display:none}
.dwx-warnings-more summary span{transition:transform .15s;color:#a5adb8;font-size:14px}
.dwx-warnings-more[open] summary span{transform:rotate(180deg)}
.dwx-warnings-copy{margin-top:12px}.dwx-warnings-copylabel{font-size:10px;letter-spacing:.04em;font-weight:700;color:#aeb9c6;text-transform:uppercase}
.dwx-warnings-copy p{font-size:12px;line-height:1.65;color:#d9dfe6;margin:6px 0 0}
.dwx-warnings-advice{border:1px solid #434244;background:#28272a;border-radius:6px;padding:11px 12px;margin-top:12px}
.dwx-warnings-advice .dwx-warnings-copylabel{color:var(--dwx-warn-accent)}
.dwx-warnings-footer{display:flex;flex-direction:column;gap:6px;font-size:10px;color:#919ba7;line-height:1.5;margin-top:16px;padding-top:12px;border-top:1px solid #32373e}
.dwx-warnings-footer div:nth-child(2){display:flex;align-items:center;flex-wrap:wrap;gap:4px 16px;justify-content:space-between}
.dwx-warnings-footer a{color:#bfcbd8;text-decoration:underline;text-decoration-color:#687381;text-underline-offset:3px}
@media(max-width:560px){
 .dwx.dwx-warnings-v2{padding:13px 12px 12px}
 .dwx-warnings-header{margin-bottom:12px;gap:8px;flex-wrap:wrap}
 .dwx-warnings-heading h2{font-size:14px}
 .dwx-warnings-location{font-size:10px}
 .dwx-warnings-checked{text-align:left;margin-left:44px;font-size:9px}
 .dwx-warnings-state{padding:11px 10px;gap:9px;align-items:start;flex-wrap:wrap}
 .dwx-warnings-state-icon{width:30px;height:30px;flex-basis:30px;font-size:17px}
 .dwx-warnings-state-body strong{font-size:16px}
 .dwx-warnings-state-body p{font-size:10px}
 .dwx-warnings-status-chip{margin-left:39px;padding:4px 8px;font-size:9px}
 .dwx-warnings-entry{padding:11px 10px}
 .dwx-warnings-entry h3{font-size:14px}
 .dwx-warnings-dates strong{font-size:11px}
}
@media(prefers-reduced-motion:reduce){.dwx-warnings-more summary span{transition:none}}

/* 7-Tage-Kachel: horizontale Today-Weather-artige Spalten, ohne Datenverlust. */
.dwx.dwx-seven{background:linear-gradient(160deg,#191c20,#14171a);border:1px solid #363a42;border-radius:10px;padding:18px 20px 14px}
.dwx-seven .dwx-week-header{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
.dwx-seven .dwx-week-titlebox{display:flex;align-items:center;gap:10px;min-width:0}
.dwx-seven .dwx-week-emblem{display:flex;align-items:center;justify-content:center;width:32px;height:32px;flex:0 0 32px;border:1px solid #41454c;background:#262a2f;border-radius:6px;color:#efc56e}
.dwx-seven .dwx-week-emblem svg{width:21px;height:21px}
.dwx-seven h2{font-size:16px;font-weight:720;letter-spacing:-.035em;line-height:1.25;margin:0;color:#f2f3f4}
.dwx-seven .dwx-week-sub{font-size:11px;color:#9aa6b5;line-height:1.45;margin-top:4px}
.dwx-seven .dwx-week-topinfo{font-size:10px;color:#8593a3;text-align:right;line-height:1.5;white-space:nowrap;padding-top:3px}
.dwx-seven .dwx-week-topinfo b{display:block;font-weight:650;color:#c4cbd1}
.dwx-week-scroll{width:100%;overflow-x:auto;overscroll-behavior-x:contain;scrollbar-width:thin;scrollbar-color:#474d53 #1c2025;margin-top:16px;padding-bottom:10px}
/* Bewusst schmalere Tages-Spalten: 92 statt bisher rund 105 px. */
.dwx-weekgrid{display:grid;grid-template-columns:repeat(7,92px);width:max-content;min-width:0;margin-inline:auto}
.dwx-weekday{min-width:0;padding:0 6px 0;text-align:center;position:relative;border-right:1px solid #2c3138;display:flex;align-items:center;flex-direction:column;color:#dfe4e9}
.dwx-weekday:first-child{padding-left:2px}.dwx-weekday:last-child{padding-right:2px;border-right:0}
/* Today is the only interactive column; all other columns keep their appearance. */
.dwx-weekday-today{cursor:pointer;text-decoration:none;transition:background-color .15s ease}
.dwx-weekday-today:hover{background:rgba(218,183,116,.07)}
.dwx-weekday-today:focus-visible{outline:2px solid #f2c97e;outline-offset:-2px;border-radius:5px}
@media(prefers-reduced-motion:reduce){.dwx-weekday-today{transition:none}}
.dwx-week-temp-area{width:100%;height:136px;position:relative;flex:0 0 136px}
.dwx-week-track{position:absolute;height:86px;top:25px;left:calc(50% - 4px);width:8px;border-radius:10px;background:linear-gradient(180deg,rgba(86,93,101,.24),rgba(73,78,85,.08));}
.dwx-week-bar{position:absolute;top:var(--bar-top,30%);height:var(--bar-height,35%);min-height:6px;left:0;right:0;border-radius:6px;background:linear-gradient(180deg,#ff8c73 0%,#edb16f 54%,#d7c57e 100%);box-shadow:0 0 10px rgba(253,147,110,.12)}
.dwx-week-high,.dwx-week-low{position:absolute;left:50%;transform:translateX(-50%);color:#f5f5f6;font-size:16px;font-weight:730;font-variant-numeric:tabular-nums;white-space:nowrap;line-height:1.15}
.dwx-week-high{bottom:calc(100% + 4px)}.dwx-week-low{top:calc(100% + 4px);color:#b5bdc6;font-weight:570}
.dwx-week-missing{position:absolute;top:45%;left:50%;transform:translateX(-50%);color:#747f8a}
.dwx-week-rainrisk{line-height:1.15;color:#91c2e5;margin:3px 0 3px;font-variant-numeric:tabular-nums}
.dwx-week-num{font-size:14px;font-weight:730;font-variant-numeric:tabular-nums;letter-spacing:-.25px}
.dwx-week-unit{font-size:9px;font-weight:480;color:#9aa7b4;letter-spacing:0}
.dwx-week-rainrisk .dwx-week-num{font-size:17px;color:#9ccdec}
.dwx-week-rainrisk .dwx-week-unit{color:#91b7d2}
.dwx-week-high .dwx-week-unit,.dwx-week-low .dwx-week-unit{font-size:10px;color:inherit}
.dwx-week-rainamount{color:#a7b2be;white-space:nowrap;min-height:20px;line-height:1.3;display:flex;align-items:baseline;justify-content:center;gap:3px}
.dwx-week-rainamount .dwx-week-num{font-size:13px}
.dwx-week-icon{height:34px;margin:9px 0 2px;display:flex;align-items:center;justify-content:center}
.dwx-week-icon svg{width:29px;height:29px;stroke:#e4ba66;fill:none;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
.dwx-week-icon.is-rain svg,.dwx-week-icon.is-showers svg,.dwx-week-icon.is-snow svg,.dwx-week-icon.is-snow-showers svg,.dwx-week-icon.is-sleet svg{stroke:#b9c5d0}.dwx-week-icon.is-fog svg,.dwx-week-icon.is-cloud svg{stroke:#b9c5d0}
.dwx-week-value{font-size:11px;color:#b9c3ce;margin-top:4px;min-height:23px;white-space:nowrap;font-variant-numeric:tabular-nums;display:flex;align-items:baseline;justify-content:center;gap:2px}
.dwx-week-value .dwx-week-miniicon{color:#efbf70;display:inline-block;margin-right:2px;font-size:12px}
.dwx-week-windarrow{display:inline-block;font-size:14px;color:#b4c0cd;line-height:1;margin-right:3px;vertical-align:-1px;transform:rotate(var(--bearing,0deg))}
.dwx-week-direction{font-size:10px;color:#9ba6b0;margin-left:2px}
.dwx-week-ghi{color:#a0abb6;font-size:10px;margin-top:3px;white-space:nowrap;min-height:35px;display:flex;flex-direction:column;align-items:center;justify-content:flex-start;gap:1px}
.dwx-week-ghi .dwx-week-num{color:#d5c49a;font-weight:720;font-size:14px}.dwx-week-ghi .dwx-week-unit{font-size:9px}
.dwx-week-date{border-top:1px solid #34383e;width:100%;margin-top:13px;padding-top:10px;line-height:1.3;min-height:41px}
.dwx-week-date strong{display:block;color:#e9ecf0;font-size:11px;font-weight:730}
.dwx-week-date small{display:block;color:#8e9ba8;font-size:10px;margin-top:2px}
.dwx-week-footer{border-top:1px solid #30353b;display:flex;justify-content:space-between;gap:10px;align-items:center;margin-top:8px;padding-top:12px}
.dwx-week-footer .dwx-pill{font-size:11px;padding:5px 8px;border-radius:5px}
.dwx-week-footer .dwx-week-source{color:#8796a3;font-size:10px;text-align:right}
.dwx-seven .dwx-week-explain{margin-top:8px;font-size:10px;color:#8c9aa7;line-height:1.6}
.dwx-seven .dwx-week-extra{margin-top:9px;color:#8d9aa6;font-size:10px}
.dwx-seven .dwx-week-extra summary{cursor:pointer;display:inline-flex;align-items:center;gap:5px;list-style:none;color:#9cabb7;user-select:none}
.dwx-seven .dwx-week-extra summary::-webkit-details-marker{display:none}
.dwx-seven .dwx-week-extra summary::before{content:"ⓘ";color:#d3b87d;margin-right:4px}
.dwx-seven .dwx-week-extra summary::after{content:"⌄";margin-left:5px}
.dwx-seven .dwx-week-extra[open] summary::after{content:"⌃"}
.dwx-seven .dwx-week-extra summary:focus-visible{outline:2px solid #f0c75c;outline-offset:3px}
.dwx-seven .dwx-week-explain .dwx-mark{color:#9fc7e2}
.dwx-seven .dwx-footer{border-top:0;padding-top:0;margin-top:9px;font-size:10px}
.dwx-week-mobilecue{display:none;font-size:10px;color:#8d98a5;margin-top:5px}
@media(max-width:900px){.dwx-weekday{padding:0 6px}}
@media(max-width:680px){.dwx.dwx-seven{padding:14px 12px}.dwx-seven h2{font-size:15px}.dwx-seven .dwx-week-topinfo{display:none}.dwx-week-mobilecue{display:block}.dwx-week-footer{align-items:flex-start;flex-wrap:wrap}.dwx-week-source{text-align:left!important}}
/* 24-Stunden-Kachel V1.1.7: kompakte Today-Weather-Zeitleiste. */
.dwx.dwx-hourly{background:linear-gradient(160deg,#191c20,#14171a);border:1px solid #363a42;border-radius:10px;padding:18px 20px 14px}
.dwx-hourly .dwx-hours-header{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap}
.dwx-hourly .dwx-hours-titlebox{display:flex;align-items:center;gap:10px;min-width:0}
.dwx-hourly .dwx-hours-emblem{display:flex;align-items:center;justify-content:center;width:32px;height:32px;flex:0 0 32px;background:#262a2f;border:1px solid #41454c;border-radius:6px;color:#efc56e}
.dwx-hourly .dwx-hours-emblem svg{width:21px;height:21px}
.dwx-hourly h2{font-size:16px;font-weight:720;letter-spacing:-.035em;margin:0;line-height:1.25}
.dwx-hourly .dwx-hours-sub{font-size:11px;color:#9aa6b5;line-height:1.45;margin-top:4px}
.dwx-hourly .dwx-hours-range{color:#8999a7;font-size:10px;white-space:nowrap}
/* Gemessene Außentemperatur V1.1.13: klickbare, eingeklappte Sensorliste. */
.dwx-hours-headright{display:flex;gap:8px;align-items:flex-start;justify-content:flex-end;min-width:0;flex-wrap:wrap}
.dwx-outdoor-live{font-variant-numeric:tabular-nums;position:relative;min-width:0}
.dwx-outdoor-live>summary{display:flex;align-items:baseline;gap:8px;cursor:pointer;list-style:none;background:#22262b;border:1px solid #48515b;border-radius:6px;padding:8px 10px;color:#e9f0f4;white-space:nowrap;min-height:38px;box-sizing:border-box}
.dwx-outdoor-live>summary::-webkit-details-marker{display:none}
.dwx-outdoor-live>summary:hover{background:#2c3137;border-color:#6c7882}
.dwx-outdoor-live>summary:focus-visible{outline:2px solid #edc87c;outline-offset:2px}
.dwx-outdoor-live[open]>summary{border-color:#9d8660;background:#292a2a}
.dwx-outdoor-caption{color:#aab6c0;font-size:10px}
.dwx-outdoor-reading{color:#e4f1f8;font-size:23px;line-height:1;font-weight:760;letter-spacing:-.05em}
.dwx-outdoor-reading small{color:#a3b2c0;font-weight:500;font-size:11px;letter-spacing:0;margin-left:2px}
.dwx-outdoor-chevron{color:#ddc18a;font-size:15px;transition:transform .16s}
.dwx-outdoor-live[open] .dwx-outdoor-chevron{transform:rotate(180deg)}
.dwx-outdoor-values{position:relative;right:auto;top:auto;margin-top:7px;width:min(410px,90vw);max-width:calc(100vw - 36px);box-sizing:border-box;background:#20252a;border:1px solid #49515a;border-radius:7px;box-shadow:none;padding:10px 12px;max-height:330px;overflow-y:auto;white-space:normal}
.dwx-outdoor-values-head{display:flex;justify-content:space-between;align-items:baseline;gap:9px;border-bottom:1px solid #363d44;padding-bottom:8px;font-size:11px;color:#e3ebf2}
.dwx-outdoor-values-head span{font-size:10px;color:#9ba8b4}
.dwx-outdoor-sensor{display:grid;grid-template-columns:7px minmax(0,1fr)auto;column-gap:8px;row-gap:3px;align-items:center;padding:9px 0;border-bottom:1px solid #333a40;font-size:11px}
.dwx-outdoor-dot{width:7px;height:7px;background:#70bf99;border-radius:50%}
.dwx-outdoor-sensor.is-ignored .dwx-outdoor-dot{background:#d2a165}
.dwx-outdoor-sensorname{min-width:0;display:flex;flex-direction:column;gap:3px}
.dwx-outdoor-sensorname b{font-size:11px;font-weight:680;color:#e0e9ed;overflow-wrap:anywhere}
.dwx-outdoor-sensorname small{font-size:10px;color:#99a8b4}
.dwx-outdoor-sensor>strong{font-size:14px;color:#f2f4f6;white-space:nowrap}
.dwx-outdoor-state{grid-column:2 / 4;font-size:10px;color:#90c7a8}
.dwx-outdoor-sensor.is-ignored .dwx-outdoor-state{color:#e4b47b}
.dwx-outdoor-total{color:#a9b4be;font-size:10px;margin-top:9px}
.dwx-outdoor-empty{font-size:11px;color:#b7c2c8;line-height:1.5;margin:9px 0 0}
@media(max-width:560px){.dwx-hours-headright{width:100%;justify-content:flex-start}.dwx-outdoor-live{max-width:100%}.dwx-outdoor-values{position:relative;top:auto;right:auto;margin-top:6px;max-width:min(410px,calc(100vw - 60px))}.dwx-outdoor-live>summary{flex-wrap:wrap;white-space:normal}}
.dwx-hours-extremes{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0;margin-top:11px;background:#1c2024;border:1px solid #343941;border-radius:7px;overflow:hidden}
.dwx-hours-daygroup{min-width:0;display:grid;grid-template-columns:88px minmax(0,1fr);gap:7px;align-items:center;padding:7px 12px}
.dwx-hours-daygroup+.dwx-hours-daygroup{border-left:1px solid #343941}
.dwx-hours-dayhead{display:flex;flex-direction:column;gap:2px;min-width:0}
.dwx-hours-dayhead strong{font-size:12px;font-weight:730;color:#e8ecf1;line-height:1.35}
.dwx-hours-dayhead small{font-size:10px;color:#8e9caa;line-height:1.3}
.dwx-hours-dayvalues{min-width:0;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));align-items:center}
.dwx-hour-extreme{min-width:0;font-variant-numeric:tabular-nums;padding:0 11px}
.dwx-hour-extreme+.dwx-hour-extreme{border-left:1px solid #343941}
.dwx-hour-extreme .day{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.dwx-hour-extreme .kind{display:block;font-size:10px;color:#a8b4be;line-height:1.25}
.dwx-hour-extreme .reading{display:flex;align-items:baseline;gap:7px;min-width:0;margin-top:2px;white-space:nowrap}
.dwx-hour-extreme .value{display:inline-block;margin:0;font-size:clamp(18px,2.2vw,26px);line-height:1.08;letter-spacing:-.045em;font-weight:730;white-space:nowrap;color:#f0cf91}
.dwx-hour-extreme.is-min .value{color:#d7e5f0}
.dwx-hour-extreme .value small{font-size:11px;font-weight:460;color:#a9b3bd;letter-spacing:0}
.dwx-hour-extreme .clock{display:inline-block;margin:0;font-size:10px;line-height:1.2;color:#98a6b3;white-space:nowrap;vertical-align:baseline}
.dwx-hour-extreme .clock time{font-weight:640;color:#c5d0db}
.dwx-hours-summarylabel{margin:10px 0 6px;color:#aab6c1;font-size:10px;font-weight:700;letter-spacing:.055em;text-transform:uppercase}
.dwx-hours-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:0;margin-top:0;border:1px solid #31363d;background:#181b1f;border-radius:7px;overflow:hidden}
.dwx-hour-kpi{min-width:0;padding:8px 13px 7px;border:0;border-radius:0;background:transparent;font-variant-numeric:tabular-nums}
.dwx-hour-kpi+.dwx-hour-kpi{border-left:1px solid #31363d}
.dwx-hour-kpi label{display:block;font-size:10px;color:#a9b4be;line-height:1.3;white-space:normal}
.dwx-hour-kpi strong{display:block;margin-top:3px;font-size:clamp(19px,2.2vw,23px);line-height:1.12;color:#f0f2f5;font-weight:720;letter-spacing:-.04em;white-space:nowrap}
.dwx-hour-kpi strong small{font-size:10px;font-weight:460;color:#9eacb8;letter-spacing:0}
.dwx-hour-kpi .dwx-hour-accent-blue{color:#8dbbe3}.dwx-hour-kpi .dwx-hour-accent-gold{color:#f3ce83}

.dwx-hours-section{margin-top:16px;background:#14181c;border:1px solid #323740;border-radius:7px;padding:12px 12px 10px}
.dwx-hours-sectionhead{display:flex;justify-content:space-between;gap:10px;align-items:flex-start;margin-bottom:3px}
.dwx-hours-sectionhead h3{font-size:13px;font-weight:700;letter-spacing:-.015em;margin:0;color:#dce3e9}
.dwx-hours-sectionhead span{font-size:10px;color:#8b99a7;text-align:right;line-height:1.4}
.dwx-hours-scroll{width:100%;overflow-x:auto;overflow-y:hidden;overscroll-behavior-x:contain;scrollbar-width:thin;scrollbar-color:#475059 #171a1d;padding-bottom:8px}
.dwx-hours-canvas{width:max-content;max-width:none}
.dwx-hours-chart{display:block;height:166px;overflow:visible}
.dwx-hours-grid{display:grid;width:max-content}
.dwx-hours-slot{border-right:1px solid #2d333a;min-width:0;text-align:center;padding:8px 4px 3px;display:flex;flex-direction:column;align-items:center;gap:0}
.dwx-hours-slot:last-child{border-right:0}
.dwx-hours-slot.day-change{border-left:2px solid #78633e}
.dwx-hours-time{font-size:11px;font-weight:720;color:#e5e8ed;font-variant-numeric:tabular-nums;white-space:nowrap}
.dwx-hours-time small{display:block;font-size:10px;font-weight:500;color:#8c9cab;margin-top:3px}
.dwx-hours-icon{min-height:40px;display:flex;justify-content:center;align-items:center;margin:7px 0 1px}
.dwx-hours-icon .dwx-week-icon{margin:0;min-height:33px}
.dwx-hours-icon .dwx-week-icon svg{width:30px;height:32px}
.dwx-hours-metric{width:100%;font-variant-numeric:tabular-nums;white-space:nowrap;min-height:30px;display:flex;align-items:center;justify-content:center;gap:2px}
.dwx-hours-metric strong{font-size:14px;font-weight:710;letter-spacing:-.04em;color:#e6eaf0}
.dwx-hours-metric small{font-size:9px;color:#8997a7}
.dwx-hours-metric.blue strong{color:#8fb9de}.dwx-hours-metric.gold strong{color:#eccb8a}
.dwx-hours-metric .hint{font-size:10px;font-weight:500;color:#8e9ba8;margin-right:2px}
.dwx-hours-metric .dwx-hours-dir{font-size:9px;color:#8795a3;margin-left:1px}
.dwx-hours-slot .dwx-hours-solar{margin-top:5px;padding-top:7px;border-top:1px solid #31363d}
.dwx-hours-legend{display:flex;flex-wrap:wrap;gap:6px 14px;color:#97a4b1;font-size:10px;margin-top:8px;line-height:1.6}
.dwx-hours-legend b{font-weight:700;color:#d6dde6}
.dwx-hours-legend .dwx-hours-swatch{display:inline-block;width:7px;height:7px;vertical-align:middle;margin-right:4px;border-radius:2px;background:#94bddf}
.dwx-hours-legend .dwx-hours-swatch.temp{background:#eec778}
.dwx-hours-legend .dwx-hours-swatch.sun{background:#e6c17b}
.dwx-hours-mobilecue{display:none;margin-top:6px;font-size:10px;color:#8a96a3}
.dwx-hours-footer{margin-top:12px;padding-top:12px;border-top:1px solid #30353b;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
.dwx-hours-footer .dwx-pill{font-size:11px;border-radius:5px;padding:5px 8px}
.dwx-hours-source{font-size:10px;color:#8796a3;text-align:right}
.dwx-hourly .dwx-footer{font-size:10px}
@media(max-width:1050px){.dwx-hour-extreme .reading{gap:5px}.dwx-hour-extreme .value{font-size:clamp(18px,2.2vw,24px)}.dwx-hour-extreme .clock{font-size:9px}}
@media(max-width:900px){.dwx-hours-daygroup{grid-template-columns:75px minmax(0,1fr);padding:7px 8px}.dwx-hour-extreme{padding:0 7px}}
@media(max-width:700px){.dwx.dwx-hourly{padding:14px 12px}.dwx-hours-extremes{grid-template-columns:1fr}.dwx-hours-daygroup{grid-template-columns:80px minmax(0,1fr);padding:7px 11px}.dwx-hours-daygroup+.dwx-hours-daygroup{border-left:0;border-top:1px solid #343941}.dwx-hour-extreme{padding:0 10px}.dwx-hour-extreme .value{font-size:23px}.dwx-hour-extreme .clock{font-size:10px}.dwx-hours-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.dwx-hour-kpi:nth-child(3){border-left:0;border-top:1px solid #31363d}.dwx-hour-kpi:nth-child(4){border-top:1px solid #31363d}.dwx-hour-kpi strong{font-size:21px}.dwx-hours-section{padding:10px 7px 6px}.dwx-hours-mobilecue{display:block}.dwx-hourly .dwx-hours-range{display:none}.dwx-hours-footer{align-items:flex-start}.dwx-hours-source{text-align:left}}
@media(max-width:375px){.dwx-hours-daygroup{grid-template-columns:63px minmax(0,1fr);gap:3px;padding:7px 6px}.dwx-hour-extreme{padding:0 6px}.dwx-hour-extreme .value{font-size:20px}.dwx-hour-extreme .clock{font-size:9px}.dwx-hour-extreme .reading{gap:3px}.dwx-hour-kpi{padding:9px 9px}.dwx-hour-kpi strong{font-size:19px}}
@media(max-width:680px){.dwx{padding:12px}.dwx h2{font-size:18px}.dwx-days{grid-template-columns:repeat(2,minmax(0,1fr))}.dwx-pvrow{grid-template-columns:repeat(4,minmax(0,1fr))}.dwx-stat strong{font-size:20px}}
/* 1.1.15: mobile Uebersicht kompakter. Nur die 24h-Oberseite; keine Daten entfallen. */
@media(min-width:701px){
 .dwx-hourly .dwx-hour-extreme .value{font-size:clamp(18px,1.9vw,22px)}
 .dwx-hourly .dwx-hour-kpi strong{font-size:20px}
}
@media(min-width:561px) and (max-width:700px){
 .dwx-hourly .dwx-hour-extreme .value{font-size:19px}
 .dwx-hourly .dwx-hour-kpi strong{font-size:18px}
 .dwx-hourly .dwx-hour-kpi{padding:7px 10px}
}
@media(max-width:560px){
 .dwx-hourly .dwx-hours-extremes{grid-template-columns:repeat(2,minmax(0,1fr));margin-top:8px}
 .dwx-hourly .dwx-hours-daygroup{display:block;min-width:0;padding:7px 8px 6px}
 .dwx-hourly .dwx-hours-daygroup+.dwx-hours-daygroup{border-top:0;border-left:1px solid #343941}
 .dwx-hourly .dwx-hours-dayhead{display:flex;flex-direction:row;flex-wrap:nowrap;align-items:baseline;gap:5px;margin-bottom:3px}
 .dwx-hourly .dwx-hours-dayhead strong{font-size:11px}
 .dwx-hourly .dwx-hours-dayhead small{font-size:9px}
 .dwx-hourly .dwx-hours-dayvalues{display:grid;grid-template-columns:minmax(0,1fr)}
 .dwx-hourly .dwx-hour-extreme{display:grid;grid-template-columns:24px minmax(0,1fr);gap:2px;align-items:baseline;padding:3px 0 1px}
 .dwx-hourly .dwx-hour-extreme+.dwx-hour-extreme{border-left:0;border-top:1px solid #343941;padding-top:5px;margin-top:2px}
 .dwx-hourly .dwx-hour-extreme .kind{font-size:9px}
 .dwx-hourly .dwx-hour-extreme .reading{gap:3px;margin:0;min-width:0}
 .dwx-hourly .dwx-hour-extreme .value{font-size:17px;letter-spacing:-.04em}
 .dwx-hourly .dwx-hour-extreme .value small{font-size:9px}
 .dwx-hourly .dwx-hour-extreme .clock{font-size:9px}
 .dwx-hourly .dwx-hours-summarylabel{margin:7px 0 4px;font-size:9px}
 .dwx-hourly .dwx-hour-kpi{padding:6px 9px}
 .dwx-hourly .dwx-hour-kpi label{font-size:10px;line-height:1.25}
 .dwx-hourly .dwx-hour-kpi strong{font-size:18px;margin-top:2px}
 .dwx-hourly .dwx-hour-kpi strong small{font-size:9px}
 .dwx-hourly .dwx-outdoor-reading{font-size:21px}
}
@media(max-width:360px){
 .dwx-hourly .dwx-hours-daygroup{padding:7px 6px 6px}
 .dwx-hourly .dwx-hour-extreme{grid-template-columns:23px minmax(0,1fr)}
 .dwx-hourly .dwx-hour-extreme .value{font-size:16px}
 .dwx-hourly .dwx-hour-extreme .value small{font-size:9px}
 .dwx-hourly .dwx-hour-extreme .clock{font-size:9px}
 .dwx-hourly .dwx-hour-kpi strong{font-size:17px}
}
/* 1.1.17 – PV-Ertragsprognose: reduziertes Today-Weather-Layout; Daten und Berechnungen unveraendert. */
.dwx.dwx-pvf{background:linear-gradient(160deg,#191c20,#14171a);border:1px solid #363a42;border-radius:10px;padding:18px 20px 14px}
.dwx-pvf-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap}
.dwx-pvf-brand{display:flex;align-items:center;gap:10px;min-width:0}
.dwx-pvf-icon{width:33px;height:33px;flex:0 0 33px;display:flex;align-items:center;justify-content:center;background:#25292e;border:1px solid #41464b;border-radius:6px;color:#e7c277}
.dwx-pvf h2{font-size:16px;line-height:1.3;font-weight:730;letter-spacing:-.025em}
.dwx-pvf-sub{font-size:11px;line-height:1.5;color:#93a0ad;margin-top:3px}
.dwx-pvf-headside{display:flex;align-items:flex-end;flex-direction:column;gap:6px;min-width:0}
.dwx-pvf-params{font-size:11px;color:#d0b882;text-align:right}
.dwx-pvf-badge{font-size:10px;line-height:1.3;background:#183027;border:1px solid #3a6450;color:#a8e0b9;border-radius:5px;padding:4px 7px}
.dwx-pvf-badge.is-cache{background:#332b1d;border-color:#77663a;color:#e7c98b}
.dwx-pvf-badge.is-missing{background:#432b28;border-color:#80534c;color:#e9a99e}
.dwx-pvf-metrics{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,2fr);border:1px solid #353a40;background:#1e2227;border-radius:7px;margin-top:15px;overflow:hidden}
.dwx-pvf-hero{padding:16px 17px 15px;background:linear-gradient(130deg,#292820,#222427);min-width:0;border-right:1px solid #3b3d40}
.dwx-pvf-caption{display:block;color:#cbbd9d;font-size:11px;line-height:1.4}
.dwx-pvf-hero strong{display:block;font-size:37px;font-weight:740;color:#f4d18b;letter-spacing:-.05em;line-height:1.15;margin-top:7px;font-variant-numeric:tabular-nums;white-space:nowrap}
.dwx-pvf-hero strong small{font-size:12px;color:#cfb98f;font-weight:520;letter-spacing:0}
.dwx-pvf-hint{display:block;color:#9ca4ae;font-size:10px;margin-top:8px}
.dwx-pvf-trio{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));min-width:0}
.dwx-pvf-mini{display:flex;flex-direction:column;justify-content:center;gap:8px;padding:14px 12px;min-width:0}
.dwx-pvf-mini+.dwx-pvf-mini{border-left:1px solid #32383f}
.dwx-pvf-mini>span{font-size:10px;color:#9ca9b6;line-height:1.35}
.dwx-pvf-mini strong{font-size:23px;line-height:1.15;font-weight:690;letter-spacing:-.04em;white-space:nowrap;color:#eaecef;font-variant-numeric:tabular-nums}
.dwx-pvf-mini strong small{font-size:10px;color:#aeb5be;font-weight:480;letter-spacing:0}
.dwx-pvf-facts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-top:8px}
.dwx-pvf-facts>div{display:flex;align-items:baseline;justify-content:space-between;gap:12px;padding:9px 13px;background:#1c2024;border:1px solid #32373e;border-radius:6px;min-width:0}
.dwx-pvf-facts span{font-size:10px;color:#a9b1bc;line-height:1.45}
.dwx-pvf-facts strong{font-size:16px;color:#dfe4eb;white-space:nowrap;font-variant-numeric:tabular-nums;font-weight:690}
.dwx-pvf-facts strong small{font-size:10px;color:#aab4bf;font-weight:480}
.dwx-pvf-days{margin-top:17px}
.dwx-pvf-sectionhead{display:flex;align-items:baseline;justify-content:space-between;gap:10px;flex-wrap:wrap;border-bottom:1px solid #343941;padding-bottom:7px}
.dwx-pvf-sectionhead h3{margin:0;font-size:13px;font-weight:710;color:#e7ebf0}
.dwx-pvf-sectionhead span{font-size:10px;color:#99a5b0}
.dwx-pvf-scroll{overflow-x:auto;scrollbar-width:thin;scrollbar-color:#474e58 #1a1d22;padding:11px 0 7px}
.dwx-pvf-bars{display:grid;grid-template-columns:repeat(7,minmax(89px,1fr));gap:6px;min-width:660px}
.dwx-pvf-day{text-align:center;min-width:0;padding:0 5px;border-right:1px solid #2b3037}
.dwx-pvf-day:last-child{border-right:0}
.dwx-pvf-dayvalue{white-space:nowrap;font-size:16px;font-weight:740;letter-spacing:-.025em;color:#e9edf0;font-variant-numeric:tabular-nums}
.dwx-pvf-dayvalue small{font-size:9px;font-weight:480;color:#aab2bc;letter-spacing:0}
.dwx-pvf-plot{height:106px;display:flex;align-items:flex-end;justify-content:center;position:relative;padding-bottom:0;margin-top:8px}
.dwx-pvf-gridline{position:absolute;bottom:0;left:10px;right:10px;height:1px;background:#4a4e52}
.dwx-pvf-bar{height:var(--dwx-bar,0%);width:25px;max-height:100%;min-height:0;border-radius:4px 4px 1px 1px;background:linear-gradient(180deg,#f0cb7e,#a8793e);position:relative;opacity:.92}
.dwx-pvf-day.is-today .dwx-pvf-bar{background:linear-gradient(180deg,#e9dcb0,#b9a078)}
.dwx-pvf-day.is-missing .dwx-pvf-dayvalue{color:#8d99a5}
.dwx-pvf-dayname{color:#dce2e6;font-size:12px;font-weight:720;margin-top:8px}
.dwx-pvf-date{font-size:10px;color:#86929e;margin-top:2px}
.dwx-pvf-daynote{font-size:10px;color:#8896a3;margin:2px 0 0;line-height:1.5}
.dwx-pvf-details{margin-top:9px;border:1px solid #343a42;border-radius:6px;background:#1a1e22;overflow:hidden}
.dwx-pvf-details summary{list-style:none;cursor:pointer;padding:10px 12px;font-size:11px;color:#bbc5cf;font-weight:610;display:flex;justify-content:space-between;gap:8px;align-items:center;min-height:38px}
.dwx-pvf-details summary::-webkit-details-marker{display:none}
.dwx-pvf-details summary span{color:#c8aa76}
.dwx-pvf-details[open] summary{color:#e5e8ed;border-bottom:1px solid #343941}
.dwx-pvf-details summary:focus-visible{outline:2px solid #ecc77a;outline-offset:-3px}
.dwx-pvf-details[open] summary span{transform:rotate(180deg)}
.dwx-pvf-tablewrap{overflow-x:auto}
.dwx-pvf-table{width:100%;border-collapse:collapse;min-width:470px;font-size:11px}
.dwx-pvf-table th,.dwx-pvf-table td{padding:8px 12px;border-bottom:1px solid #2d333b;white-space:nowrap;text-align:right;font-variant-numeric:tabular-nums}
.dwx-pvf-table tr:last-child th,.dwx-pvf-table tr:last-child td{border-bottom:0}
.dwx-pvf-table th:first-child{text-align:left}.dwx-pvf-table thead th{font-size:10px;color:#a8b3bd;background:#22262b}
.dwx-pvf-table tbody th{font-weight:600;color:#dce0e7}
.dwx-pvf-table tbody td{color:#c9d0d8}
.dwx-pvf-detailinner{padding:12px}
.dwx-pvf-detailinner .dwx-chart-block{margin-top:0}
.dwx-pvf-method{font-size:11px;color:#a4adb8;line-height:1.6;margin:10px 0 0}
.dwx-pvf-method strong{color:#d8dfeb}
.dwx-pvf .dwx-footer{font-size:10px;padding-top:11px;border-top:1px solid #333941;margin-top:15px}

/* 1.1.18: combined PV yield and hourly power in one compact tile. */
.dwx-pvcp{margin-top:17px}
.dwx-pvcp-heading{margin-bottom:8px}
.dwx-pvcp-quality{border:1px solid #424951;background:#252a30;color:#d1d8df;font-size:10px;border-radius:5px;padding:4px 8px}
.dwx-pvcp-quality.is-ok{color:#aee1bb;background:#1c3026;border-color:#416d54}
.dwx-pvcp-quality.is-cache{color:#ecd29b;background:#352b1f;border-color:#806838}
.dwx-pvcp-quality.is-invalid{color:#efaaa0;background:#422a29;border-color:#80514b}
.dwx-pvcp-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px;margin:6px 0 9px}
.dwx-pvcp-metric{display:flex;flex-direction:column;gap:5px;min-width:0;background:#1d2226;border:1px solid #363d42;border-radius:6px;padding:10px 11px}
.dwx-pvcp-metric span{font-size:10px;color:#a8b2bb;line-height:1.35}
.dwx-pvcp-metric strong{font-size:21px;white-space:nowrap;font-variant-numeric:tabular-nums;font-weight:720;color:#ebedef;letter-spacing:-.035em}
.dwx-pvcp-metric strong small{font-size:10px;color:#abb8c2;font-weight:450;letter-spacing:0}
.dwx-pvcp-chart{margin:10px 0 13px}
.dwx-pvcp-chart .dwx-chart-scroll{padding:7px 4px 0}
.dwx-pvcp-chart .dwx-chart-scroll svg{min-width:650px}
.dwx-pvcp-secondary .dwx-pvcp-metric{padding:8px 10px}
.dwx-pvcp-secondary .dwx-pvcp-metric strong{font-size:17px}
@media(max-width:760px){.dwx-pvcp-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.dwx-pvcp-metric strong{font-size:19px}}
@media(max-width:370px){.dwx-pvcp-metric{padding:8px 8px}.dwx-pvcp-metric strong{font-size:18px}.dwx-pvcp-secondary .dwx-pvcp-metric strong{font-size:16px}}

@media(max-width:760px){
 .dwx.dwx-pvf{padding:14px 12px}
 .dwx-pvf-headside{align-items:flex-start;width:100%;flex-direction:row;flex-wrap:wrap;justify-content:space-between}
 .dwx-pvf-params{text-align:left}
 .dwx-pvf-hero{padding:12px}
 .dwx-pvf-hero strong{font-size:30px}
 .dwx-pvf-mini{padding:10px 9px;gap:6px}
 .dwx-pvf-mini strong{font-size:19px}
 .dwx-pvf-facts>div{padding:8px 10px}
 .dwx-pvf-facts{gap:6px}
}
@media(max-width:580px){
 .dwx-pvf h2{font-size:15px}
 .dwx-pvf-metrics{grid-template-columns:1fr}
 .dwx-pvf-hero{border-right:0;border-bottom:1px solid #383d41;padding:11px 13px;display:flex;align-items:baseline;justify-content:space-between;gap:8px;flex-wrap:wrap}
 .dwx-pvf-hero strong{font-size:28px;margin:0}
 .dwx-pvf-hint{display:none}
 .dwx-pvf-trio{grid-template-columns:repeat(3,minmax(0,1fr))}
 .dwx-pvf-mini{padding:9px 8px;gap:4px}
 .dwx-pvf-mini>span{font-size:9px}
 .dwx-pvf-mini strong{font-size:18px}
 .dwx-pvf-mini strong small{font-size:9px}
 .dwx-pvf-facts span{font-size:9px}
 .dwx-pvf-facts strong{font-size:15px}
 .dwx-pvf-facts>div{display:block}
 .dwx-pvf-facts strong{display:block;margin-top:3px}
 .dwx-pvf-bars{min-width:637px;grid-template-columns:repeat(7,89px)}
}
@media(max-width:360px){.dwx-pvf-mini strong{font-size:16px}.dwx-pvf-params{font-size:10px}.dwx-pvf-hero strong{font-size:26px}}

.dwx-stat strong span[data-dwd-live],.dwx-pvcp-metric strong span[data-dwd-live]{font:inherit;color:inherit;letter-spacing:inherit;line-height:inherit}

/* 1.1.22 - denser model information cards; preserve existing font sizes. */
.dwx.dwx-mcv2{background:linear-gradient(150deg,#191c20,#14171b);border:1px solid #343940;border-radius:10px;padding:17px 19px 13px;color:#ebedf1}
.dwx-mc-header{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:12px}
.dwx-mc-brand{display:flex;gap:10px;align-items:center;min-width:0}
.dwx-mc-emblem{height:36px;width:36px;flex:0 0 36px;display:grid;place-items:center;background:#29251d;color:#e5c27e;border:1px solid #554832;border-radius:7px}
.dwx-mc-emblem svg{height:22px;width:22px}
.dwx-mc-brandtext{min-width:0}.dwx-mcv2 h2{margin:0;font-size:17px;font-weight:720;letter-spacing:-.03em;line-height:1.3}
.dwx-mc-brandtext p{margin:4px 0 0;font-size:11px;color:#aab2bd;line-height:1.4}
.dwx-mc-controls{max-width:100%;display:flex;flex-direction:column;align-items:flex-end;gap:3px}
.dwx-mcv2 .dwx-refresh{border:1px solid #745f39;background:#31291e;color:#f0d093;border-radius:6px;padding:9px 13px;font-size:11px;font-weight:700;min-height:36px;white-space:nowrap}
.dwx-mcv2 .dwx-action-frame{width:242px;height:20px;max-width:100%;font-size:10px}
.dwx-mc-unavailable{font-size:11px;color:#f6cb86}
.dwx-mc-overview{display:grid;grid-template-columns:minmax(210px,1.05fr) minmax(0,1.5fr);gap:0;border:1px solid #373c43;border-radius:8px;background:#1f2227;min-width:0}
.dwx-mc-agreement{display:flex;flex-direction:column;justify-content:center;gap:3px;border-right:1px solid #383e45;padding:10px 12px;min-width:0}
.dwx-mc-eyebrow{font-size:10px;text-transform:uppercase;letter-spacing:.08em;font-weight:750;color:#a9b5bf}
.dwx-mc-agreement strong{font-size:19px;letter-spacing:-.03em;line-height:1.3;font-weight:720;color:#e9d096}
.dwx-mc-agreement.is-high strong{color:#abd9b9}
.dwx-mc-agreement.is-low strong{color:#f2b38b}
.dwx-mc-agreement.is-unknown strong{color:#b4bdc8}
.dwx-mc-hint{font-size:10px;color:#98a3ae;line-height:1.4}
.dwx-mc-differences{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));min-width:0;align-items:stretch}
.dwx-mc-difference{min-width:0;padding:8px 11px;display:flex;flex-direction:column;justify-content:center;gap:4px;border-right:1px solid #343940}
.dwx-mc-difference:last-child{border-right:none}
.dwx-mc-diff-short{display:none}
.dwx-mc-difference>span{display:block;color:#a9b3be;font-size:10px;line-height:1.3;min-height:0}
.dwx-mc-difference>strong{display:block;margin-top:0;font-size:22px;letter-spacing:-.04em;font-weight:720;white-space:nowrap;font-variant-numeric:tabular-nums}
.dwx-mc-difference small{font-size:10px;color:#aeb8c2;font-weight:450;letter-spacing:0}
.dwx-mc-sectionheading{display:flex;align-items:baseline;justify-content:space-between;gap:9px;flex-wrap:wrap;margin:13px 0 7px}
.dwx-mc-sectionheading h3{margin:0;font-size:13px;font-weight:720;color:#e8ebee}
.dwx-mc-sectionheading>span{font-size:10px;color:#8f9daa}
.dwx-mc-sources{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
.dwx-mc-source{min-width:0;display:flex;flex-direction:column;gap:0;background:#1c2024;border:1px solid #383d43;border-radius:7px;overflow:hidden}
.dwx-mc-state-cached_after_failure{border-color:#9c7948}.dwx-mc-state-expired,.dwx-mc-state-unavailable{border-color:#8f544e}
.dwx-mc-sourcehead{padding:9px 10px 0;display:flex;align-items:flex-start;justify-content:space-between;gap:8px;min-width:0}
.dwx-mc-tag{color:#98a2ad;font-size:9px;font-weight:780;letter-spacing:.08em;text-transform:uppercase}
.dwx-mc-sourcehead h4{margin:1px 0 0;font-size:14px;font-weight:750;line-height:1.3;letter-spacing:-.025em}
.dwx-mc-status{display:inline-flex;align-items:center;border:1px solid #547461;background:#22382b;color:#b1dac0;white-space:nowrap;font-size:9px;border-radius:4px;padding:4px 6px;font-weight:650;line-height:1.2;flex:0 0 auto}
.dwx-mc-state-cached_after_failure .dwx-mc-status{background:#403223;color:#f0c98e;border-color:#967344}
.dwx-mc-state-disabled .dwx-mc-status,.dwx-mc-state-expired .dwx-mc-status,.dwx-mc-state-unavailable .dwx-mc-status{background:#3b2929;color:#f0b0a7;border-color:#845451}
.dwx-mc-state-disabled .dwx-mc-status{background:#2e3135;color:#abb4bd;border-color:#555a63}
.dwx-mc-caption{padding:0 10px;min-height:0;color:#9daab5;font-size:10px;line-height:1.45;margin:3px 0 0}
/* Four metrics in a compact 2x2 grid. Display:contents keeps the semantic value grouping. */
.dwx-mc-metrics{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));margin-top:7px;min-width:0;border-top:1px solid #363b41;border-bottom:1px solid #363b41}
.dwx-mc-primary{padding:7px 10px 6px;border-right:1px solid #363b41;border-bottom:1px solid #363b41;display:flex;flex-direction:column;gap:2px;min-width:0}
.dwx-mc-primary>span{font-size:10px;color:#a2abb5}.dwx-mc-primary strong{font-size:25px;line-height:1.18;font-weight:735;letter-spacing:-.04em;white-space:nowrap;font-variant-numeric:tabular-nums}
.dwx-mc-primary small{font-size:10px;font-weight:460;color:#a7b3bd;letter-spacing:0}
.dwx-mc-sourcefacts{display:contents}
.dwx-mc-sourcefacts>div{min-width:0;padding:7px 10px 6px}
.dwx-mc-sourcefacts>div:first-child{border-bottom:1px solid #363b41}
.dwx-mc-sourcefacts>div:nth-child(2){border-right:1px solid #363b41}
.dwx-mc-sourcefacts span{display:block;color:#9ca8b3;font-size:9px;line-height:1.5;min-height:0}
.dwx-mc-sourcefacts strong{display:block;font-size:15px;letter-spacing:-.03em;font-variant-numeric:tabular-nums;white-space:nowrap;line-height:1.4}
.dwx-mc-sourcefacts small{font-weight:450;font-size:9px;color:#a4aeb9;letter-spacing:0}
.dwx-mc-sourcefoot{margin-top:auto;padding:5px 10px;color:#9faab5;font-size:10px;line-height:1.4}
.dwx-mc-sourcefoot span{color:#7e8993}
.dwx-mc-diagnostics{border-top:1px solid #343a40;background:#1b1e22}
.dwx-mc-diagnostics>summary,.dwx-mc-method>summary{list-style:none;padding:7px 10px;cursor:pointer;font-size:10px;color:#aab5bf;display:flex;justify-content:space-between;align-items:center;gap:10px;min-height:34px}
.dwx-mc-diagnostics summary::-webkit-details-marker,.dwx-mc-method summary::-webkit-details-marker{display:none}
.dwx-mc-diagnostics summary:focus-visible,.dwx-mc-method summary:focus-visible{outline:2px solid #efce84;outline-offset:-3px}
.dwx-mc-diagnostics[open] summary span,.dwx-mc-method[open] summary span{transform:rotate(180deg)}
.dwx-mc-diagnostics>div{padding:0 11px 10px;font-size:10px;line-height:1.55;color:#aeb8c3}
.dwx-mc-diagnostics>div strong{color:#d4d9dd;font-weight:610}
.dwx-mc-diagnostics>div p{margin:5px 0 0;font-size:10px;line-height:1.5;color:inherit}
.dwx-mc-diagnostics .dwx-mc-diagnostic-error{color:#e9b38e;overflow-wrap:anywhere}
.dwx-mc-stale-note{border:1px solid #986d4b;border-radius:6px;background:#31271f;color:#e8c19a;padding:9px 11px;font-size:11px;line-height:1.55;margin-top:10px}.dwx-mc-stale-note strong{color:#f4d0a6}
.dwx-mc-graphheading{margin-top:13px}
.dwx-mc-legend{display:flex;gap:7px 15px;flex-wrap:wrap;font-size:10px;color:#b2bbc4;margin-bottom:9px}
.dwx-mc-legend span{display:inline-flex;gap:6px;align-items:center}
.dwx-mc-legend i{width:10px;height:4px;border-radius:3px;display:inline-block}
.dwx-mc-charts{display:grid;grid-template-columns:minmax(0,1fr);gap:10px}
.dwx-mc-chart{min-width:0;border:1px solid #353b42;border-radius:7px;background:#171b1f;padding:11px 12px 8px}
.dwx-mc-chart header{display:flex;align-items:baseline;justify-content:space-between;gap:10px;margin-bottom:7px;flex-wrap:wrap}
.dwx-mc-chart h4{font-size:12px;font-weight:710;margin:0}.dwx-mc-chart header>span{font-size:10px;color:#929ca7}
.dwx-mc-scroll{overflow-x:auto;scrollbar-color:#4b505b #20242a;scrollbar-width:thin}
.dwx-mc-scroll svg{display:block;width:100%;min-width:620px;height:auto}
.dwx-mc-method{margin-top:11px;border:1px solid #343a41;border-radius:6px;background:#1c2024;overflow:hidden}
.dwx-mc-method>summary{font-size:11px;padding:10px 12px}
.dwx-mc-method>div{padding:0 12px 11px;color:#adb6c0;font-size:11px;line-height:1.6}
.dwx-mc-method p{margin:0 0 7px}.dwx-mc-method p:last-child{margin-bottom:0}.dwx-mc-method strong{color:#e2e5e9}
.dwx-mcv2>.dwx-footer{font-size:10px;color:#8e9ba8;border-top:1px solid #323840;padding-top:10px;margin-top:13px}
@media(min-width:1460px){.dwx-mc-charts{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:850px){.dwx-mc-sources{grid-template-columns:1fr}.dwx-mc-overview{grid-template-columns:1fr}.dwx-mc-agreement{border-right:0;border-bottom:1px solid #383e45}}
@media(max-width:540px){
 .dwx.dwx-mcv2{padding:12px 11px 10px}
 .dwx-mc-header{gap:9px;margin-bottom:9px}
 .dwx-mc-brand{gap:8px}.dwx-mc-emblem{width:31px;height:31px;flex-basis:31px}
 .dwx-mcv2 h2{font-size:15px}.dwx-mc-brandtext p{font-size:10px}
 .dwx-mc-controls{width:100%;align-items:flex-start}
 .dwx-mcv2 .dwx-refresh{padding:7px 11px;min-height:33px}
 .dwx-mc-agreement{padding:8px 10px}.dwx-mc-agreement strong{font-size:17px}
 .dwx-mc-difference{padding:7px 7px;gap:3px}.dwx-mc-difference>span{font-size:9px;min-height:0}
 .dwx-mc-difference>strong{font-size:18px;margin-top:0}.dwx-mc-difference small{font-size:9px}
 .dwx-mc-sourcehead{padding:9px 10px 0}
 .dwx-mc-chart{padding:10px 7px 7px}
}
@media(max-width:360px){
 .dwx-mc-diff-full{display:none}.dwx-mc-diff-short{display:inline}
}

/* PV Ist-Vergleich v1.1.23: Werte/Prognosen im reduzierten Weather-Tile-Stil. */
.dwx.dwx-pvrv2{background:linear-gradient(145deg,#191d21,#121519);border:1px solid #343a40;border-radius:10px;padding:17px 19px 15px;color:#e8ecf1}
.dwx-pvr-header{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.dwx-pvr-heading{display:flex;align-items:center;gap:10px;min-width:0}
.dwx-pvr-emblem{display:grid;place-items:center;flex:0 0 34px;width:34px;height:34px;background:#302a20;border:1px solid #665237;border-radius:7px;color:#e7bc6d}
.dwx-pvr-heading h2{font-size:17px;line-height:1.28;margin:0;font-weight:730;letter-spacing:-.03em}
.dwx-pvr-heading p{margin:4px 0 0;color:#a7b0bb;font-size:11px;line-height:1.45}
.dwx-pvr-status{display:inline-flex;align-items:center;gap:6px;border-radius:5px;border:1px solid #42684f;background:#1a3024;padding:6px 9px;color:#b1e3be;font-size:10px;font-weight:700;white-space:nowrap}
.dwx-pvr-status:before{content:'';display:block;width:6px;height:6px;border-radius:50%;background:#83d7a1}
.dwx-pvr-status.is-partial{background:#393024;border-color:#857041;color:#efce90}.dwx-pvr-status.is-partial:before{background:#efba63}
.dwx-pvr-sectionheading{display:flex;align-items:baseline;justify-content:space-between;gap:8px;flex-wrap:wrap;margin:13px 0 7px}
.dwx-pvr-sectionheading h3{margin:0;font-size:13px;font-weight:740}.dwx-pvr-sectionheading span{font-size:10px;color:#98a3b1}
.dwx-pvr-keymetrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:7px}
.dwx-pvr-primary{min-width:0;padding:12px 12px 10px;border:1px solid #3d4148;background:#202429;border-radius:7px;display:flex;flex-direction:column;gap:5px;min-height:84px}
.dwx-pvr-primary.is-main{border-color:#655337;background:linear-gradient(155deg,#29251e,#202429)}
.dwx-pvr-primary.is-expected{border-color:#385d4e}
.dwx-pvr-primary.is-ahead{border-color:#3c715d;background:#1b2b26}.dwx-pvr-primary.is-behind{border-color:#88603c;background:#32271f}
.dwx-pvr-primary>span{font-size:11px;line-height:1.35;color:#abb4bd}
.dwx-pvr-primary strong{font-size:23px;font-weight:760;letter-spacing:-.04em;line-height:1.17;color:#edf0f3;white-space:nowrap;font-variant-numeric:tabular-nums}
.dwx-pvr-primary.is-main strong{color:#f3d28e}.dwx-pvr-primary.is-ahead strong{color:#a1e4c4}.dwx-pvr-primary.is-behind strong{color:#efc198}
.dwx-pvr-primary strong small{font-size:11px;letter-spacing:0;font-weight:500;color:#b0b9c3}
.dwx-pvr-primary p{font-size:10px;line-height:1.4;color:#97a2ae;margin:0}
.dwx-pvr-quickmetrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1px;background:#394046;border:1px solid #394046;border-radius:7px;overflow:hidden;margin-top:8px}
.dwx-pvr-quick{padding:9px 11px;background:#1d2125;min-width:0}
.dwx-pvr-quick>span{display:block;color:#aab4bf;font-size:10px;line-height:1.3}
.dwx-pvr-quick strong{display:block;margin-top:4px;color:#e9ecf0;font-weight:720;font-size:17px;line-height:1.2;font-variant-numeric:tabular-nums;white-space:nowrap;letter-spacing:-.02em}
.dwx-pvr-quick small{font-size:10px;font-weight:500;color:#adb7c1}
.dwx-pvr-meterstate{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:8px;color:#9da9b5;font-size:10px;line-height:1.5}
.dwx-pvr-meterstate b{font-weight:700;color:#d4d9e0}
.dwx-pvr-chart{margin-top:15px}
.dwx-pvr-chart .dwx-chart-scroll{border:1px solid #353d44;background:#14181b;padding:8px 7px 3px;border-radius:7px}
.dwx-pvr-chart .dwx-chart-scroll svg{min-width:630px;width:100%}
.dwx-pvr-chart .dwx-chart-head{margin-bottom:8px}.dwx-pvr-chart .dwx-chart-head h3{font-size:13px}
.dwx-pvr-chart .dwx-chart-head span{font-size:10px}
.dwx-pvr-key{display:flex;align-items:center;gap:13px;flex-wrap:wrap;margin:6px 0 0;color:#b4bec7;font-size:10px}
.dwx-pvr-key i{display:inline-block;width:9px;height:9px;border-radius:2px;vertical-align:-1px;margin-right:5px}
.dwx-pvr-details{margin-top:12px;border:1px solid #3d444a;background:#202429;border-radius:7px;overflow:hidden}
.dwx-pvr-details summary{display:flex;align-items:center;justify-content:space-between;gap:8px;cursor:pointer;list-style:none;padding:12px 13px;color:#e5e9ef;font-size:12px;font-weight:710}
.dwx-pvr-details summary::-webkit-details-marker{display:none}.dwx-pvr-details summary::after{content:'⌄';font-size:18px;color:#e3c28c;transition:transform .15s}
.dwx-pvr-details[open] summary::after{transform:rotate(180deg)}
.dwx-pvr-details summary:hover{background:#292c30}.dwx-pvr-details summary:focus-visible{outline:2px solid #e8c176;outline-offset:-2px}
.dwx-pvr-detailbody{border-top:1px solid #394149;padding:12px 13px 14px}
.dwx-pvr-diagnostics{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:7px}
.dwx-pvr-diagnostic{min-width:0;border:1px solid #3a434c;background:#171d21;border-radius:5px;padding:9px}
.dwx-pvr-diagnostic span{display:block;font-size:10px;line-height:1.4;color:#acb6c1}
.dwx-pvr-diagnostic strong{display:block;font-size:17px;color:#e9edef;margin-top:5px;white-space:nowrap;font-weight:735}
.dwx-pvr-diagnostic small{font-size:10px;color:#aeb8c2;font-weight:480}
.dwx-pvr-detailnote{margin:11px 0 0;color:#b4bdc7;font-size:11px;line-height:1.65}
.dwx-pvr-explain{margin:0;color:#b6c0ca;font-size:11px;line-height:1.65}
.dwx-pvr-explain+p{margin-top:10px}
.dwx-pvr-banner{margin-top:10px;border:1px solid #806344;border-left:3px solid #d5a261;background:#342b21;color:#f0d7b4;border-radius:6px;padding:10px 12px;font-size:11px;line-height:1.5}
.dwx-pvr-banner.is-error{border-color:#a46155;border-left-color:#e1836c;background:#3d2826;color:#f0c4bd}
.dwx-pvr-setup{margin-top:12px;padding:18px;background:#252921;border:1px solid #70613f;border-radius:7px}
.dwx-pvr-setup strong{font-size:15px;color:#f3d398}.dwx-pvr-setup p{font-size:12px;line-height:1.6;color:#c5cbd1;margin:7px 0 0}
.dwx-pvr-setup code{font-size:11px;color:#eacb8f;overflow-wrap:anywhere}
.dwx-pvr-footer{margin:12px 0 0;color:#94a0ac;font-size:10px;line-height:1.65}
.dwx-pvrv2 [data-dwd-live]{font:inherit;color:inherit;letter-spacing:inherit}
@media(max-width:850px){.dwx-pvr-diagnostics{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:720px){
 .dwx.dwx-pvrv2{padding:12px 11px 13px}
 .dwx-pvr-header{margin-bottom:10px}.dwx-pvr-heading h2{font-size:16px}
 .dwx-pvr-keymetrics,.dwx-pvr-quickmetrics{grid-template-columns:repeat(2,minmax(0,1fr))}
 .dwx-pvr-primary{padding:10px 10px 9px;min-height:76px}.dwx-pvr-primary strong{font-size:21px}
 .dwx-pvr-quick{padding:8px 9px}
 .dwx-pvr-diagnostics{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media(max-width:365px){
 .dwx-pvr-primary strong{font-size:19px}.dwx-pvr-primary{padding:9px 8px}
 .dwx-pvr-quick{padding:8px 8px}.dwx-pvr-quick strong{font-size:16px}
 .dwx-pvr-heading p{font-size:10px}
}


/* PV-UI-HARMONY-V136: PV-Prognose und PV-Ist im gleichen Today-Weather-Raster
   wie 10 Tage, 24 h und Wettermodelle. Wetter-, Warnfarben und SVGs unveraendert. */
.dwx.dwx-pvf,.dwx.dwx-pvrv2{
 --dwx-pv-surface:#1c2024;--dwx-pv-secondary:#202428;
 --dwx-pv-border:#353b43;--dwx-pv-ink:#e9edf1;--dwx-pv-muted:#9aabb8;
 --dwx-pv-chart:#171b1f;
 background:linear-gradient(160deg,#191c20,#14171a);
 border:1px solid #363a42;border-radius:10px;
 padding:18px 20px 14px;color:var(--dwx-pv-ink);
}
/* identische Titel, Symbolkaesten und Oberzeilen */
.dwx.dwx-pvf .dwx-pvf-head,.dwx.dwx-pvrv2 .dwx-pvr-header{
 display:flex;align-items:flex-start;justify-content:space-between;gap:12px;
 flex-wrap:wrap;margin-bottom:0;
}
.dwx.dwx-pvf .dwx-pvf-brand,.dwx.dwx-pvrv2 .dwx-pvr-heading{gap:10px;align-items:center;min-width:0}
.dwx.dwx-pvf .dwx-pvf-icon,.dwx.dwx-pvrv2 .dwx-pvr-emblem{
 width:33px;height:33px;flex:0 0 33px;border-radius:7px;
 border:1px solid var(--dwd-accent-border,#554832);
 color:var(--dwd-accent-ink,#edc16e);background:var(--dwd-accent-tint,#29251d);
}
.dwx.dwx-pvf .dwx-pvf-head h2,.dwx.dwx-pvrv2 .dwx-pvr-heading h2{
 font-size:16px;line-height:1.25;font-weight:720;letter-spacing:-.035em;color:var(--dwx-pv-ink);
}
.dwx.dwx-pvf .dwx-pvf-sub,.dwx.dwx-pvrv2 .dwx-pvr-heading p{
 margin-top:4px;font-size:11px;line-height:1.45;color:var(--dwx-pv-muted);
}
.dwx.dwx-pvf .dwx-pvf-headside{gap:5px}
.dwx.dwx-pvf .dwx-pvf-badge,.dwx.dwx-pvrv2 .dwx-pvr-status{border-radius:5px;padding:5px 8px;font-size:10px}
/* statt einzelner unterschiedlicher Rahmen ein einheitliches kompaktes Raster */
.dwx.dwx-pvf .dwx-pvf-metrics{
 margin-top:12px;border:1px solid var(--dwx-pv-border);border-radius:7px;
 background:var(--dwx-pv-surface);overflow:hidden;
}
.dwx.dwx-pvf .dwx-pvf-hero{
 background:var(--dwx-pv-secondary);border-right:1px solid var(--dwx-pv-border);
 border-left:3px solid var(--dwd-accent-ink,#e8c176);
 padding:12px 14px 11px;
}
.dwx.dwx-pvf .dwx-pvf-caption{color:var(--dwx-pv-muted);font-size:11px}
.dwx.dwx-pvf .dwx-pvf-hero strong{font-size:29px;line-height:1.16;margin-top:5px;color:var(--dwd-accent-ink,#edc16e)}
.dwx.dwx-pvf .dwx-pvf-hero strong small{color:var(--dwx-pv-muted)}
.dwx.dwx-pvf .dwx-pvf-hint{margin-top:5px;color:var(--dwx-pv-muted)}
.dwx.dwx-pvf .dwx-pvf-mini{padding:10px 11px;gap:6px}
.dwx.dwx-pvf .dwx-pvf-mini+.dwx-pvf-mini{border-color:var(--dwx-pv-border)}
.dwx.dwx-pvf .dwx-pvf-mini>span{color:var(--dwx-pv-muted)}
.dwx.dwx-pvf .dwx-pvf-mini strong{font-size:21px;color:var(--dwx-pv-ink)}
.dwx.dwx-pvf .dwx-pvf-mini strong small{color:var(--dwx-pv-muted)}
.dwx.dwx-pvf .dwx-pvf-facts{gap:7px;margin-top:7px}
.dwx.dwx-pvf .dwx-pvf-facts>div{
 background:var(--dwx-pv-surface);border:1px solid var(--dwx-pv-border);
 border-radius:7px;padding:8px 11px;
}
.dwx.dwx-pvf .dwx-pvf-facts span{color:var(--dwx-pv-muted)}
.dwx.dwx-pvf .dwx-pvf-facts strong{color:var(--dwx-pv-ink)}
.dwx.dwx-pvf .dwx-pvf-facts strong small{color:var(--dwx-pv-muted)}
.dwx.dwx-pvf .dwx-pvf-days{margin-top:13px}
.dwx.dwx-pvf .dwx-pvf-sectionhead,
.dwx.dwx-pvrv2 .dwx-pvr-sectionheading{
 display:flex;align-items:baseline;justify-content:space-between;gap:9px;
 flex-wrap:wrap;margin:13px 0 8px;border-bottom:1px solid var(--dwx-pv-border);padding-bottom:7px;
}
.dwx.dwx-pvf .dwx-pvf-sectionhead h3,
.dwx.dwx-pvrv2 .dwx-pvr-sectionheading h3{font-size:13px;font-weight:720;color:var(--dwx-pv-ink)}
.dwx.dwx-pvf .dwx-pvf-sectionhead span,
.dwx.dwx-pvrv2 .dwx-pvr-sectionheading span{font-size:10px;color:var(--dwx-pv-muted)}
.dwx.dwx-pvf .dwx-pvf-dayvalue,
.dwx.dwx-pvf .dwx-pvf-dayname{color:var(--dwx-pv-ink)}
.dwx.dwx-pvf .dwx-pvf-dayvalue small,
.dwx.dwx-pvf .dwx-pvf-date,
.dwx.dwx-pvf .dwx-pvf-daynote{color:var(--dwx-pv-muted)}
.dwx.dwx-pvf .dwx-pvf-day{border-color:var(--dwx-pv-border)}
.dwx.dwx-pvf .dwx-pvcp-metrics{gap:7px}
.dwx.dwx-pvf .dwx-pvcp-metric{
 background:var(--dwx-pv-surface);border:1px solid var(--dwx-pv-border);
 border-radius:7px;padding:9px 10px;
}
.dwx.dwx-pvf .dwx-pvcp-metric span,
.dwx.dwx-pvf .dwx-pvcp-metric strong small{color:var(--dwx-pv-muted)}
.dwx.dwx-pvf .dwx-pvcp-metric strong{color:var(--dwx-pv-ink);font-size:19px}
.dwx.dwx-pvf .dwx-pvcp-chart{margin:8px 0 11px}
.dwx.dwx-pvf .dwx-pvcp-chart .dwx-chart-scroll,
.dwx.dwx-pvrv2 .dwx-pvr-chart .dwx-chart-scroll{
 background:var(--dwx-pv-chart);border:1px solid var(--dwx-pv-border);
 border-radius:7px;padding:8px 7px 4px;
}
/* PV-Ist: flache Karten statt grauer Blöcke mit abweichenden Farbverlaeufen */
.dwx.dwx-pvrv2 .dwx-pvr-keymetrics{gap:7px}
.dwx.dwx-pvrv2 .dwx-pvr-primary{
 min-width:0;min-height:0;padding:10px 11px 9px;
 background:var(--dwx-pv-surface);border:1px solid var(--dwx-pv-border);
 border-radius:7px;gap:4px;
}
.dwx.dwx-pvrv2 .dwx-pvr-primary.is-main{
 background:var(--dwx-pv-secondary);
 border-left:3px solid var(--dwd-accent-ink,#e8c176);
}
.dwx.dwx-pvrv2 .dwx-pvr-primary.is-expected{background:var(--dwx-pv-surface)}
.dwx.dwx-pvrv2 .dwx-pvr-primary.is-ahead{
 background:var(--dwx-pv-surface);border-left:3px solid #56b79b;
}
.dwx.dwx-pvrv2 .dwx-pvr-primary.is-behind{
 background:var(--dwx-pv-surface);border-left:3px solid #d5a261;
}
.dwx.dwx-pvrv2 .dwx-pvr-primary>span,
.dwx.dwx-pvrv2 .dwx-pvr-primary p{color:var(--dwx-pv-muted)}
.dwx.dwx-pvrv2 .dwx-pvr-primary strong{font-size:21px;color:var(--dwx-pv-ink)}
.dwx.dwx-pvrv2 .dwx-pvr-primary.is-main strong{color:var(--dwd-accent-ink,#e8c176)}
.dwx.dwx-pvrv2 .dwx-pvr-primary.is-ahead strong{color:#8fdbb7}
.dwx.dwx-pvrv2 .dwx-pvr-primary.is-behind strong{color:#efc198}
.dwx.dwx-pvrv2 .dwx-pvr-primary strong small{color:var(--dwx-pv-muted)}
.dwx.dwx-pvrv2 .dwx-pvr-quickmetrics{
 margin-top:7px;border:0;background:transparent;border-radius:0;
 overflow:visible;gap:7px;
}
.dwx.dwx-pvrv2 .dwx-pvr-quick{
 background:var(--dwx-pv-surface);border:1px solid var(--dwx-pv-border);
 border-radius:7px;padding:9px 10px;
}
.dwx.dwx-pvrv2 .dwx-pvr-quick>span,
.dwx.dwx-pvrv2 .dwx-pvr-quick small{color:var(--dwx-pv-muted)}
.dwx.dwx-pvrv2 .dwx-pvr-quick strong{color:var(--dwx-pv-ink);font-size:17px}
.dwx.dwx-pvrv2 .dwx-pvr-meterstate{color:var(--dwx-pv-muted)}
.dwx.dwx-pvrv2 .dwx-pvr-meterstate b{color:var(--dwx-pv-ink)}
.dwx.dwx-pvrv2 .dwx-pvr-chart{margin-top:13px}
.dwx.dwx-pvrv2 .dwx-pvr-chart .dwx-chart-head h3{color:var(--dwx-pv-ink)}
.dwx.dwx-pvrv2 .dwx-pvr-key{color:var(--dwx-pv-muted)}
.dwx.dwx-pvf .dwx-pvf-details,
.dwx.dwx-pvrv2 .dwx-pvr-details{
 margin-top:9px;border:1px solid var(--dwx-pv-border);
 background:var(--dwx-pv-surface);border-radius:7px;overflow:hidden;
}
.dwx.dwx-pvf .dwx-pvf-details summary,
.dwx.dwx-pvrv2 .dwx-pvr-details summary{
 padding:10px 12px;min-height:38px;color:var(--dwx-pv-ink);
 font-size:11px;font-weight:650;
}
.dwx.dwx-pvf .dwx-pvf-details[open] summary,
.dwx.dwx-pvrv2 .dwx-pvr-detailbody{border-color:var(--dwx-pv-border)}
.dwx.dwx-pvrv2 .dwx-pvr-diagnostic{
 background:var(--dwx-pv-surface);border:1px solid var(--dwx-pv-border);
}
.dwx.dwx-pvrv2 .dwx-pvr-diagnostic span,
.dwx.dwx-pvrv2 .dwx-pvr-diagnostic small,
.dwx.dwx-pvrv2 .dwx-pvr-detailnote,
.dwx.dwx-pvrv2 .dwx-pvr-explain{color:var(--dwx-pv-muted)}
.dwx.dwx-pvrv2 .dwx-pvr-diagnostic strong{color:var(--dwx-pv-ink)}
.dwx.dwx-pvf .dwx-footer,
.dwx.dwx-pvrv2 .dwx-pvr-footer{
 color:var(--dwx-pv-muted);font-size:10px;line-height:1.5;
 margin-top:13px;padding-top:10px;border-top:1px solid var(--dwx-pv-border);
}
@media(max-width:760px){
 .dwx.dwx-pvf,.dwx.dwx-pvrv2{padding:14px 12px 12px}
 .dwx.dwx-pvf .dwx-pvf-head h2,.dwx.dwx-pvrv2 .dwx-pvr-heading h2{font-size:15px}
 .dwx.dwx-pvf .dwx-pvf-hero strong{font-size:27px}
 .dwx.dwx-pvf .dwx-pvf-mini strong{font-size:18px}
 .dwx.dwx-pvrv2 .dwx-pvr-primary strong{font-size:19px}
 .dwx.dwx-pvf .dwx-pvcp-metric strong{font-size:18px}
}
@media(max-width:580px){
 .dwx.dwx-pvf .dwx-pvf-hero{
  border-right:0;border-bottom:1px solid var(--dwx-pv-border);
  border-left:3px solid var(--dwd-accent-ink,#e8c176);padding:10px 11px;
 }
 .dwx.dwx-pvf .dwx-pvf-hero strong{font-size:26px;margin:0}
 .dwx.dwx-pvf .dwx-pvf-mini{padding:9px 8px;gap:4px}
 .dwx.dwx-pvrv2 .dwx-pvr-primary{padding:9px 9px 8px}
 .dwx.dwx-pvrv2 .dwx-pvr-quick{padding:8px 9px}
}
@media(max-width:370px){
 .dwx.dwx-pvf .dwx-pvf-mini strong{font-size:16px}
 .dwx.dwx-pvrv2 .dwx-pvr-primary strong{font-size:18px}
 .dwx.dwx-pvrv2 .dwx-pvr-quick strong{font-size:16px}
}

/* V1.1.35: Nur noch 6px Freiraum statt 36px – Inhalt direkt am
   oberen Kachelrand, ohne Symcon-Bedienelemente zu ueberdecken. */
.dwx::before{
 content:"";
 display:block;
 height:6px;
 width:100%;
 flex:0 0 6px;
 pointer-events:none;
}
/* DWD-UI-FIX-V124 chart accessibility styles are injected by sticky_axes.js */
</style>
<script>
/* DWD sticky Y scales v1.1.30 - opaque background, exact plot gutter, zoom resizing.
   Applies to weather, PV watt and PV measured/history chart scroll regions.
   Only scroll areas with a true Y axis are touched; 24h slot diagram and
   7-day calendar bars (no Y axis) are intentionally left alone. */
(function () {
  'use strict';
  if (window.__dwdStickyAxesV124) return;
  window.__dwdStickyAxesV124 = true;
  const SELECTOR = '.dwx-chart-scroll, .dwx-mc-scroll, .dwd-zoom-scroller[data-dwd-axis="true"]';
  const STYLE_MARKER = 'dwd-v124-axis-style';
  const style = document.createElement('style');
  style.id = STYLE_MARKER;
  style.textContent = '.dwd-axis-fixed{position:absolute;z-index:9;pointer-events:none;overflow:hidden;border:0;box-sizing:border-box}.dwd-axis-fixed svg{display:block;position:absolute;left:0;top:0;max-width:none!important;min-width:0!important;transform:none!important}.dwd-axis-fixed text{pointer-events:none}';
  (document.head || document.documentElement).appendChild(style);
  let requested = false;
  let axisCounter = 0;
  function update() {
    requested = false;
    document.querySelectorAll(SELECTOR).forEach(function (scroll) {
      if (!scroll.isConnected || scroll.clientWidth < 60) return;
      const svg = scroll.querySelector('svg[viewBox]:not(.dwd-axis-clone)');
      const parent = scroll.parentElement;
      if (!svg || !parent) return;
      const existing = parent.querySelector(':scope > .dwd-axis-fixed[data-axis-for="'+(scroll.dataset.dwdAxisId || '')+'"]');
      if (scroll.scrollWidth <= scroll.clientWidth + 6) {
        if (existing) existing.remove();
        return;
      }
      const bbox = svg.getBoundingClientRect();
      if (bbox.width < 80 || bbox.height < 30) return;
      // The tick labels are to the left of the first horizontal grid line.
      // Its actual SVG x1 is used as the precise plot boundary, instead of an
      // arbitrary 58px-wide mask that could hide moving data or leak at the left.
      const vb = svg.viewBox && svg.viewBox.baseVal;
      const logicalScale = vb && vb.width > 0 ? bbox.width / vb.width : 1;
      const starts = [...svg.querySelectorAll('line[x1][x2]')].map(line => ({
        x1:Number(line.getAttribute('x1')),x2:Number(line.getAttribute('x2'))
      })).filter(line => Number.isFinite(line.x1) && line.x1 >= 32 && line.x1 <= 90 && line.x2 - line.x1 > 40);
      const plotLeft = starts.length ? Math.min(...starts.map(line=>line.x1)) : 51;
      const gutterPx = Math.max(35, plotLeft * logicalScale);
      const contentInsetX = (parseFloat(getComputedStyle(scroll).borderLeftWidth)||0) +
                            (parseFloat(getComputedStyle(scroll).paddingLeft)||0);
      const contentInsetY = (parseFloat(getComputedStyle(scroll).borderTopWidth)||0) +
                            (parseFloat(getComputedStyle(scroll).paddingTop)||0);
      if (!scroll.dataset.dwdAxisId) scroll.dataset.dwdAxisId = 'dwdaxis'+(++axisCounter);
      const axisId = scroll.dataset.dwdAxisId;
      let overlay = [...parent.children].find(el => el.classList && el.classList.contains('dwd-axis-fixed') && el.dataset.axisFor === axisId);
      if (!overlay) {
        overlay = document.createElement('div');
        overlay.className = 'dwd-axis-fixed';
        overlay.dataset.axisFor = axisId;
        overlay.setAttribute('aria-hidden', 'true');
        const clone = svg.cloneNode(true);
        clone.classList.add('dwd-axis-clone');
        clone.removeAttribute('role');
        clone.removeAttribute('aria-label');
        overlay.appendChild(clone);
        const ps = getComputedStyle(parent);
        if (ps.position === 'static') parent.style.position = 'relative';
        parent.appendChild(overlay);
      }
      const clone = overlay.firstElementChild;
      const scrollBox = scroll.getBoundingClientRect();
      const parentBox = parent.getBoundingClientRect();
      const parentCSS = getComputedStyle(parent);
      // Opaque overlay begins at the scroll viewport's edge, never at the
      // SVG's padded edge. It ends precisely where the *plot* begins.
      overlay.style.left = (scrollBox.left - parentBox.left - (parseFloat(parentCSS.borderLeftWidth)||0))+'px';
      overlay.style.top = (scrollBox.top - parentBox.top - (parseFloat(parentCSS.borderTopWidth)||0))+'px';
      overlay.style.width = (contentInsetX + gutterPx)+'px';
      overlay.style.height = scroll.clientHeight+'px';
      overlay.style.transform = 'none';
      // Use exactly the plot viewport background in dark AND light mode.
      // If the scroll element is transparent, find its nearest opaque parent.
      let canvas = scroll, color = '';
      while (canvas && canvas.nodeType===1) {
        const bg=getComputedStyle(canvas).backgroundColor;
        if(bg && bg!=='transparent' && !/^rgba?\([^)]*,\s*0(?:\.0+)?\)$/.test(bg)) {color=bg;break;}
        canvas=canvas.parentElement;
      }
      overlay.style.setProperty('background-color',color||'rgb(18,20,24)','important');
      // Preserve tick positions and font height after the SVG's Y enlargement.
      clone.style.left = contentInsetX+'px';
      clone.style.top = (contentInsetY-(scroll.classList.contains('dwd-zoom-scroller') ? scroll.scrollTop : 0))+'px';
      clone.style.width = bbox.width+'px';
      clone.style.height = bbox.height+'px';
      if(svg.classList.contains('dwd-zoom-svg-stretch')) {
        clone.classList.add('dwd-zoom-svg-stretch');
        clone.style.setProperty('--dwd-text-squash',svg.style.getPropertyValue('--dwd-text-squash')||'1');
        clone.setAttribute('preserveAspectRatio','none');
      }
    });
  }
  function schedule() {
    if (requested) return;
    requested = true;
    requestAnimationFrame(update);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', schedule, {once:true});
  else schedule();
  document.addEventListener('toggle', schedule, true); // opening model/PV chart details
  document.addEventListener('scroll', e=>{if(e.target?.classList?.contains('dwd-zoom-scroller'))schedule()},true);
  window.addEventListener('resize', schedule);
  if ('ResizeObserver' in window) {
    const resizeObserver = new ResizeObserver(schedule);
    const observeSections = () => document.querySelectorAll('.dwm-content, .dwm-overview, .dwx-chart-block, .dwx-mc-charts, .dwx-pvr-chart').forEach(el => {
      if (!el.dataset.dwdAxisObserve) {el.dataset.dwdAxisObserve='1';resizeObserver.observe(el)}
    });
    observeSections();
    const mutationObserver = new MutationObserver(mutations => {
      // Clone additions are already tagged; avoid repeated rendering loops.
      const interesting = mutations.some(m => [...m.addedNodes].some(n => n.nodeType===1 && !n.classList?.contains('dwd-axis-fixed')));
      if (interesting) {observeSections();schedule()}
    });
    mutationObserver.observe(document.body || document.documentElement,{subtree:true,childList:true});
  }
  window.DWDRefreshStickyAxes = schedule;
})();

/* DWDWeather 1.1.25 - chart enlargement, delegated for HTML SDK and HTMLBox.
   1.1.26: pinned Y scale in enlarged charts and touch/clickable data points.
   1.1.27: graph-only hourly zoom and point values.
   1.1.30: compact readings, full-height chart, matching fixed-axis background. */
(function(){
 'use strict';
 if(window.__dwdChartZoom125)return;
 window.__dwdChartZoom125=true;
 const sourceSelector='.dwx-chart-scroll,.dwx-mc-scroll,.dwx-hours-canvas,.dwx-pvf-bars';
 const activateSelector='.dwx-chart-scroll svg[viewBox],.dwx-mc-scroll svg[viewBox],.dwx-hours-canvas svg[viewBox],.dwx-pvf-bars';
 let down=null,dialog=null;
 const css=document.createElement('style');css.id='dwd-chart-zoom-style';
 css.textContent=`
 .dwx-chart-scroll,.dwx-mc-scroll,.dwx-hours-canvas,.dwx-pvf-bars{cursor:zoom-in}
 .dwx-chart-scroll:focus-visible,.dwx-mc-scroll:focus-visible,.dwx-hours-canvas:focus-visible,.dwx-pvf-bars:focus-visible{outline:2px solid #f0c77e;outline-offset:3px}
 .dwd-zoom{border:1px solid #555c65;border-radius:10px;background:#12161a;color:#eff1f5;padding:0;width:min(96vw,1600px);max-width:96vw;height:94dvh;max-height:94dvh;box-sizing:border-box;overflow:hidden;box-shadow:0 20px 70px #000b}
 .dwd-zoom[open]{display:flex;flex-direction:column}
 .dwd-zoom::backdrop{background:rgba(0,0,0,.84)}
 .dwd-zoom-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex:0 0 auto;position:relative;z-index:11;background:#191e23;border-bottom:1px solid #3c4650;padding:7px 12px;min-height:43px}
 .dwd-zoom-title{font:650 15px/1.3 system-ui,sans-serif;overflow-wrap:anywhere;min-width:0}
 .dwd-zoom-close{background:#30271b;color:#f0d093;border:1px solid #8e7547;border-radius:6px;min-width:34px;min-height:34px;font:700 19px/1 system-ui,sans-serif;cursor:pointer}
 .dwd-zoom-reading{display:flex;flex-direction:column;flex:0 0 auto;gap:4px;box-sizing:border-box;border-bottom:1px solid #343c46;padding:6px 11px;min-height:0;max-height:min(21dvh,160px);overflow-y:auto;background:#20262c;color:#c5d0dc;font:11px/1.35 system-ui,sans-serif}
 .dwd-zoom-reading b{font-weight:740;color:#f4cf90;font-size:12px}
 .dwd-zoom-reading-values{display:grid;grid-template-columns:repeat(auto-fit,minmax(112px,1fr));gap:4px 6px;font-variant-numeric:tabular-nums}
 .dwd-zoom-reading-value{display:flex;flex-direction:column;justify-content:center;min-width:0;padding:4px 7px;border:1px solid #45505a;border-radius:5px;background:#1a2026;color:#e5e9ef}
 .dwd-zoom-reading-label{font-size:10px;line-height:1.28;color:#aab8c7;overflow-wrap:anywhere}
 .dwd-zoom-reading-amount{display:flex;align-items:baseline;gap:4px;min-height:0;margin-top:1px;white-space:nowrap}
 .dwd-zoom-reading-number{font-size:19px;font-weight:770;line-height:1.12;letter-spacing:-.025em;color:#f5d192;font-variant-numeric:tabular-nums}
 .dwd-zoom-reading-unit{font-size:10px;font-weight:580;color:#b9c9d8}
 .dwd-zoom-reading-fallback{font-size:11px;line-height:1.35;color:#e4ebf3}
 .dwd-zoom-scrollarea{position:relative;flex:1 1 0;min-height:0;overflow:hidden}
 .dwd-zoom-scroller{width:100%;height:100%;max-width:100%;box-sizing:border-box;overflow:auto;padding:8px 9px 7px;overscroll-behavior:contain;background:var(--dwd-axis-bg,#121418)}
 .dwd-zoom-chart{width:max(1050px,100%);height:300px;min-height:0;display:block;position:relative}
 .dwd-zoom-chart>svg{display:block;width:100%!important;min-width:0!important;height:100%!important;max-width:none!important}
 .dwd-zoom-chart .dwx-hours-canvas{width:max-content;min-width:1050px}
 .dwd-zoom-chart .dwx-pvf-bars{min-width:1050px;gap:12px}
 .dwd-zoom-chart .dwx-pvf-plot{height:var(--dwd-zoom-bars-height,360px)}
 .dwd-zoom svg.dwd-zoom-svg-stretch text{transform-box:fill-box;transform-origin:center;transform:scaleY(var(--dwd-text-squash,1))}
 .dwd-zoom svg.dwd-zoom-svg-stretch circle{transform-box:fill-box;transform-origin:center;transform:scaleY(var(--dwd-text-squash,1))}
 .dwd-zoom-chart svg circle.dwd-zoom-selected,.dwd-zoom-chart svg rect.dwd-zoom-selected{stroke:#fff1b7!important;stroke-width:3px!important;filter:drop-shadow(0 0 3px #dcb771)}
 .dwd-zoom-chart .dwx-pvf-day.dwd-zoom-selected{outline:2px solid #efd29d;outline-offset:-1px;border-radius:4px}
 .dwd-zoom-help{color:#aab4bf;font:10px/1.3 system-ui,sans-serif;margin:4px 0 0;padding:0 2px}
 .dwd-zoom .dwd-axis-fixed{box-shadow:none;border:0!important;z-index:9}
 .dwd-zoom .dwd-axis-fixed svg{pointer-events:none}
 @media(max-width:600px){.dwd-zoom{max-width:100vw;width:100vw;height:96dvh;max-height:96dvh;border-radius:6px}.dwd-zoom-scroller{padding:7px 8px 6px}.dwd-zoom-reading{padding:6px 8px}.dwd-zoom-title{font-size:14px}.dwd-zoom-reading-values{grid-template-columns:repeat(auto-fit,minmax(106px,1fr))}} `;
 document.head.append(css);
 // Size SVG *only in zoom*: expand the plot vertically without changing
 // horizontal scale, so the pinned left gutter never grows too wide.
 let sizing=false;
 function scheduleZoomSize(){
   if(sizing)return;
   sizing=true;
   requestAnimationFrame(()=>{sizing=false;sizeZoom()});
 }
 function sizeZoom(){
   if(!dialog?.open)return;
   const scroll=dialog.querySelector('.dwd-zoom-scroller');
   const chart=dialog.querySelector('.dwd-zoom-chart');
   const help=dialog.querySelector('.dwd-zoom-help');
   if(!scroll||!chart||scroll.clientHeight<110)return;
   const cs=getComputedStyle(scroll);
   const inset=(parseFloat(cs.paddingTop)||0)+(parseFloat(cs.paddingBottom)||0);
   const free=Math.max(210,scroll.clientHeight-inset-help.getBoundingClientRect().height-9);
   chart.style.height=free+'px';
   const svg=chart.querySelector(':scope > svg[viewBox]');
   if(svg){
     const vb=svg.viewBox.baseVal;
     // Width stays about 1,050+ pixels, otherwise a magnified Y-axis would
     // consume half of the 390px mobile viewport.
     const width=Math.max(1050,scroll.clientWidth-16);
     chart.style.width=width+'px';
     svg.style.setProperty('height',free+'px','important');
     svg.style.setProperty('width',width+'px','important');
     svg.setAttribute('preserveAspectRatio','none');
     svg.classList.add('dwd-zoom-svg-stretch');
     const xScale=width/vb.width,yScale=free/vb.height;
     svg.style.setProperty('--dwd-text-squash',Math.max(.15,Math.min(1.0,xScale/yScale)).toFixed(4));
   }else{
     chart.style.width='max(1050px,100%)';
     chart.style.setProperty('--dwd-zoom-bars-height',Math.max(170,free-61)+'px');
   }
   if(typeof window.DWDRefreshStickyAxes==='function')window.DWDRefreshStickyAxes();
 }
 function getWrap(el){
   if(!(el instanceof Element))return null;
   const wrap=el.closest(sourceSelector);
   if(!wrap||wrap.closest('.dwd-zoom'))return null;
   if(wrap.classList.contains('dwx-pvf-bars'))return wrap;
   if(wrap.querySelector(activateSelector))return wrap;
   return null;
 }
 function getTitle(wrap){
   const parent=wrap.closest('.dwx-mc-chart,.dwx-chart-block,.dwx-pvr-chart,.dwx-pvcp-chart,.dwx-hours-section,.dwx-pvf-days')||wrap.parentElement;
   const title=parent?.querySelector('.dwx-chart-head h3,.dwx-chart-head h4,header h4,.dwx-pvf-sectionhead h3,h3,h4');
   return title?.textContent?.trim()||'Diagramm';
 }
 function ensureDialog(){
   if(dialog?.isConnected)return dialog;
   dialog=document.createElement('dialog');dialog.className='dwd-zoom';dialog.setAttribute('aria-label','Vergrößertes Wetterdiagramm');
   dialog.innerHTML='<div class="dwd-zoom-head"><div class="dwd-zoom-title" id="dwd-zoom-title"></div><button type="button" class="dwd-zoom-close" aria-label="Diagramm schließen" title="Schließen">×</button></div>'+
    '<div class="dwd-zoom-reading" role="status" aria-live="polite"><span>Messpunkt antippen, um Zeit und Werte anzuzeigen.</span></div>'+
    '<div class="dwd-zoom-scrollarea"><div class="dwd-zoom-scroller"><div class="dwd-zoom-chart"></div><p class="dwd-zoom-help">Diagramm seitlich verschieben; Achsenwerte bleiben links sichtbar. Punkt antippen für Messwerte. Schließen mit × oder Esc.</p></div></div>';
   dialog.querySelector('.dwd-zoom-close').addEventListener('click',()=>dialog.close());
   dialog.addEventListener('click',e=>{if(e.target===dialog)dialog.close()});
   // Selection happens inside the enlarged chart; dragging horizontally does not select.
   let zoomDown=null;
   dialog.addEventListener('pointerdown',e=>{zoomDown=e.isPrimary?{x:e.clientX,y:e.clientY}:null},true);
   dialog.addEventListener('click',e=>{
     if(!e.target.closest?.('.dwd-zoom-chart'))return;
     if(zoomDown&&Math.hypot(e.clientX-zoomDown.x,e.clientY-zoomDown.y)>12)return;
     const chart=dialog.querySelector('.dwd-zoom-chart');
     const item=nearestPoint(chart,e.clientX,e.clientY,e.target);
     if(item)showPoint(chart,item);
   });
   dialog.addEventListener('close',()=>{
     const axis=dialog.querySelector('.dwd-axis-fixed');if(axis)axis.remove();
   });
   if('ResizeObserver' in window) {
     const observer=new ResizeObserver(scheduleZoomSize);
     observer.observe(dialog.querySelector('.dwd-zoom-reading'));
     observer.observe(dialog);
   }
   document.body.append(dialog);return dialog;
 }
 function pointItems(chart){
   if(!chart)return [];
   const marks=chart.querySelectorAll('svg circle,svg rect,svg text.dwx-rain-value,.dwx-pvf-day[title]');
   return [...marks].filter(el=>{
     if(el.classList.contains('dwd-axis-clone')||el.closest('.dwd-axis-clone'))return false;
     return el.hasAttribute('data-dwd-point-key')||el.hasAttribute('title')||!!el.querySelector(':scope > title');
   });
 }
 function nearestPoint(chart,x,y,target){
   const items=pointItems(chart);
   const direct=target?.closest?.('circle,rect,text.dwx-rain-value,.dwx-pvf-day[title]');
   if(direct&&items.includes(direct))return direct;
   let nearest=null,best=Infinity;
   for(const node of items){
     const b=node.getBoundingClientRect();
     if(!b.width&&!b.height)continue;
     const dx=Math.max(b.left-x,0,x-b.right);
     const dy=Math.max(b.top-y,0,y-b.bottom);
     const dist=Math.hypot(dx,dy);
     if(dist<best){best=dist;nearest=node;}
   }
   // A deliberate tap near a point counts, but taps in empty chart space do not.
   return best<=40 ? nearest : null;
 }
 function pointTitle(node){
   return (node.querySelector(':scope > title')?.textContent||node.getAttribute('title')||'').trim();
 }
 function showPoint(chart,selected){
   const zoom=ensureDialog(),output=zoom.querySelector('.dwd-zoom-reading');
   const key=selected.getAttribute('data-dwd-point-key')||'';
   const set=key ? pointItems(chart).filter(el=>el.getAttribute('data-dwd-point-key')===key) : [selected];
   const entries=[...new Set(set.map(pointTitle).filter(Boolean))];
   if(entries.length===0)return;
   pointItems(chart).forEach(n=>n.classList.remove('dwd-zoom-selected'));
   set.forEach(n=>n.classList.add('dwd-zoom-selected'));
   output.replaceChildren();
   const label=document.createElement('b');
   if(key){
     const seconds=Number(key);
     label.textContent=/^\d{10}$/.test(key)&&Number.isFinite(seconds)
       ? new Date(seconds*1000).toLocaleString('de-DE',{timeZone:'Europe/Berlin',day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})+' Uhr'
       : key;
   }else label.textContent='Ausgewählter Datenpunkt';
   const values=document.createElement('div');values.className='dwd-zoom-reading-values';
   // Extract numbers from the existing SVG titles; never recalculate data.
   // Supports different models, 24h temp/rain and PV units in one popup.
   const numberWithUnit=/([+\-\u2212]?\d[\d.,]*|[–—])\s*(kWh\/m²|W\/m²|km\/h|°C|kWh|kW|mm|W|h|%)(?=$|[\s·,;])/giu;
   const metricName={'°C':'Temperatur','mm':'Niederschlag','kWh':'PV-Ertrag',
       'W':'Leistung','kW':'Leistung','W/m²':'Globalstrahlung',
       'kWh/m²':'Einstrahlung','km/h':'Wind','%':'Anteil','h':'Sonnenschein'};
   entries.forEach(str=>{
     const sections=str.split(/\s*·\s*/).filter(Boolean);
     let matched=false;
     const model=sections.find(part=>/^(?:DWD |MOSMIX|ICON|ECMWF)/i.test(part))||'';
     sections.forEach(section=>{
       numberWithUnit.lastIndex=0;
       for(const found of section.matchAll(numberWithUnit)){
         matched=true;
         const card=document.createElement('div');card.className='dwd-zoom-reading-value';
         card.title=str; // the original source text remains fully available
         const name=document.createElement('span');name.className='dwd-zoom-reading-label';
         const before=section.slice(0,found.index).replace(/[\s:·–-]+$/g,'').trim();
         name.textContent=before || (model || metricName[found[2]] || 'Wert');
         const amount=document.createElement('div');amount.className='dwd-zoom-reading-amount';
         const number=document.createElement('span');number.className='dwd-zoom-reading-number';
         number.textContent=found[1];
         const unit=document.createElement('span');unit.className='dwd-zoom-reading-unit';unit.textContent=found[2];
         amount.append(number,unit);card.append(name,amount);values.append(card);
       }
     });
     if(!matched){
       const card=document.createElement('div');card.className='dwd-zoom-reading-value';
       const fallback=document.createElement('span');fallback.className='dwd-zoom-reading-fallback';
       fallback.textContent=str;card.append(fallback);values.append(card);
     }
   });
   output.append(label,values);
   scheduleZoomSize();
 }
 function show(wrap,originalHit){
   const zoom=ensureDialog(),box=zoom.querySelector('.dwd-zoom-chart');
   zoom.querySelector('.dwd-zoom-title').textContent=getTitle(wrap);
   box.replaceChildren();
   // Clone only the graphical part; never clone the fixed-axis overlay.
   // In the 24-hour view the .dwx-hours-grid below the SVG remains OUTSIDE
   // the enlarged dialog (but its values remain in the original tile).
   const source=wrap.matches('.dwx-pvf-bars')?wrap:
     wrap.matches('.dwx-hours-canvas')?wrap.querySelector(':scope > svg[viewBox]'):
     wrap.querySelector('svg[viewBox]:not(.dwd-axis-clone)');
   if(!source)return;
   const clone=source.cloneNode(true);
   clone.removeAttribute('tabindex');clone.removeAttribute('role');clone.style.cursor='default';
   box.append(clone);
   const scroll=zoom.querySelector('.dwd-zoom-scroller');
   scroll.dataset.dwdAxis=wrap.matches('.dwx-chart-scroll,.dwx-mc-scroll')?'true':'false';
   zoom.querySelector('.dwd-zoom-reading').replaceChildren(document.createTextNode('Messpunkt antippen, um Zeit und Werte anzuzeigen.'));
   if(!zoom.open){if(typeof zoom.showModal==='function')zoom.showModal();else zoom.setAttribute('open','');}
   scroll.scrollLeft=0;scroll.scrollTop=0;
   scheduleZoomSize();
   if(originalHit){
     const key=originalHit.getAttribute('data-dwd-point-key')||'';
     const candidates=pointItems(box);
     const matching=key ? candidates.find(n=>n.getAttribute('data-dwd-point-key')===key) :
       candidates.find(n=>pointTitle(n)===pointTitle(originalHit));
     if(matching)showPoint(box,matching);
   }
   zoom.querySelector('.dwd-zoom-close').focus({preventScroll:true});
   scheduleZoomSize();
   if(typeof window.DWDRefreshStickyAxes==='function'){
     requestAnimationFrame(()=>window.DWDRefreshStickyAxes());
     setTimeout(()=>window.DWDRefreshStickyAxes(),110);
   }
 }
 window.addEventListener('resize',scheduleZoomSize);
 document.addEventListener('pointerdown',e=>{if(e.isPrimary){const w=getWrap(e.target);down=w?{x:e.clientX,y:e.clientY,wrap:w}:null}},true);
 document.addEventListener('click',e=>{
   if(e.target.closest?.('.dwd-zoom'))return;
   const wrap=getWrap(e.target);
   if(!wrap||e.target.closest?.('button,a,input,summary'))return;
   if(down&&down.wrap===wrap&&Math.hypot(e.clientX-down.x,e.clientY-down.y)>12)return;
   // On the first tap open the large chart and show the selected value immediately.
   const original=nearestPoint(wrap,e.clientX,e.clientY,e.target);
   show(wrap,original);
 },true);
 document.addEventListener('keydown',e=>{
   if(e.key!=='Enter'&&e.key!==' ')return;
   const wrap=getWrap(e.target);
   if(!wrap||e.target!==wrap)return;
   e.preventDefault();show(wrap,null);
 },true);
 function mark(){document.querySelectorAll(sourceSelector).forEach(w=>{
   if(w.dataset.dwdZoomReady)return;
   if(w.matches('.dwx-pvf-bars')||w.querySelector(activateSelector)){
     w.dataset.dwdZoomReady='1';w.tabIndex=0;w.setAttribute('role','button');
     w.setAttribute('aria-label',getTitle(w)+' vergrößern');
     w.title='Diagramm vergrößern';
   }
 })}
 const observer=new MutationObserver(()=>{if(!document.body)return;queueMicrotask(mark)});
 function init(){mark();observer.observe(document.body,{subtree:true,childList:true})}
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();

</script>
CSS;
    return $base . $this->dwThemeStyleTag();
}


private function dwOpenMeteoCredit(): string
{
    return 'ICON-D2 / ECMWF bereitgestellt durch <a href="https://open-meteo.com/" target="_blank" rel="noopener">Open-Meteo</a> (CC BY 4.0).';
}


private function dwWarnBadge(array $warnings, bool $valid, int $fetched): string
{
    // Ohne aktive Warnungen in PV-, Modell- und Warnkacheln keine Entwarnungs-Pille anzeigen.
    if (!$valid || $fetched < time() - 3600) return '<span class="dwx-pill dwx-error">⚠️ Warnstatus ungeprüft</span>';
    if ($warnings) return '<span class="dwx-pill dwx-alert">⚠️ ' . count($warnings) . ' Warnung' . (count($warnings) === 1 ? '' : 'en') . '</span>';
    return '';
}


private function dwFooter(string $stationName, string $stationId, int $forecastStamp, int $warnStamp, bool $warnOK, bool $modelsUsed = false): string
{
    $f = $forecastStamp ? date('d.m. H:i', $forecastStamp) : 'unbekannt';
    $w = $warnStamp ? date('d.m. H:i', $warnStamp) : 'noch nie';
    return '<div class="dwx-footer">DWD MOSMIX_L · Punkt: ' . $this->dwEsc($stationName) . ' (' . $this->dwEsc($stationId) . ') · Wetter: ' . $f .
        ' Uhr · Warnungen: ' . $w . ' Uhr' . ($warnOK ? '' : ' (Abruf derzeit nicht verifiziert)') .
        '<br>© <a href="https://www.dwd.de/" target="_blank" rel="noopener">Deutscher Wetterdienst</a>' .
        ($modelsUsed ? ' · ' . $this->dwOpenMeteoCredit() : '') . '</div>';
}


private function dwDatedNotice(string $error, int $stamp, string $source): string
{
    if ($error !== '') return '<div class="dwx-notice">⚠️ ' . $this->dwEsc($source) . ': letzter Abruf fehlgeschlagen (' . $this->dwEsc($error) . '). Anzeige kann veraltet sein.</div>';
    if ($stamp <= 0) return '<div class="dwx-errorbox">Noch keine Daten von ' . $this->dwEsc($source) . ' vorhanden.</div>';
    return '';
}


/**
 * Wetter-SVGs fuer die 7-Tage-Kachel und den Kacheltitel.
 * Bei teilweise verdeckter Sonne nimmt eine SVG-Maske die Kontur der Wolke
 * aus Sonnenkreis und Strahlen heraus. Dadurch bleiben die Icons auf jeder
 * Hintergrundfarbe sauber und es scheinen keine Linien durch die Wolke.
 */
private function dwWeatherSvg(string $description): array
{
    $cloud='<path d="M6 19h12a4 4 0 0 0 0-8 6 6 0 0 0-11.6 1.3A3.5 3.5 0 0 0 6 19Z"/>';
    $precipCloud='<path d="M6.1 17.2h12a3.55 3.55 0 0 0 0-7.1 ' .
        '5.3 5.3 0 0 0-10.2 1.15A3.1 3.1 0 0 0 6.1 17.2Z"/>';
    $sun='<circle cx="8.9" cy="9.2" r="3.75"/>' .
        '<path d="M8.9 1.2v2.2M3.3 3.65l1.5 1.5M1.1 9.2h2.2' .
        'M13 5l1.55-1.55M14.55 9.2h2.1M3.1 14.7l1.5-1.5' .
        'M8.9 15v2.2M13.5 13.7l1.5 1.5"/>';
    // Exakt die sechsarmige Form der vom Nutzer bereitgestellten Schneeflocke.
        $flake='<path data-snowflake="user-reference" d="M 76 0 L 72 2 L 69 7 L 69 28 L 68 29 L 59 22 L 52 26 L 52 33 L 69 50 L 68 72 L 49 61 L 43 38 L 39 35 L 35 35 L 30 39 L 30 50 L 12 40 L 7 40 L 1 44 L 1 55 L 21 68 L 11 72 L 10 80 L 13 83 L 19 84 L 40 78 L 58 90 L 40 101 L 19 95 L 13 96 L 10 99 L 11 107 L 21 111 L 1 124 L 0 133 L 6 139 L 13 139 L 30 129 L 30 140 L 35 144 L 39 144 L 43 141 L 49 118 L 68 107 L 69 129 L 52 146 L 52 153 L 59 157 L 68 150 L 69 172 L 73 178 L 82 179 L 88 173 L 88 151 L 89 150 L 95 156 L 99 157 L 102 156 L 106 150 L 105 146 L 88 129 L 89 107 L 108 118 L 113 138 L 119 144 L 126 142 L 128 138 L 126 131 L 127 129 L 145 139 L 151 139 L 156 135 L 156 124 L 137 112 L 138 110 L 144 109 L 147 106 L 148 101 L 146 97 L 143 95 L 138 95 L 118 101 L 100 91 L 99 89 L 118 78 L 138 84 L 143 84 L 146 82 L 148 78 L 147 73 L 144 70 L 138 69 L 137 67 L 156 55 L 157 46 L 153 41 L 145 40 L 127 50 L 126 48 L 128 41 L 126 37 L 119 35 L 113 41 L 108 61 L 89 72 L 88 50 L 105 33 L 106 29 L 105 26 L 99 22 L 95 23 L 89 29 L 88 6 L 84 1 Z"/>';
    $isLight=str_contains($description, 'Leichter') || str_contains($description, 'Leichte');
    $isStrong=str_contains($description, 'Starker') || str_contains($description, 'Starke');
    $shape=$cloud;
    $type='cloud';

    // Jede Schnee-Variante verwendet dieselbe vektorisierte Flockenform.
    // Mehr Flocken und asymmetrische Positionen = kraeftigerer Schauer.
    $snowflakes=static function(array $placements) use($flake): string {
        $out='<g fill="#cee3f2" stroke="none">';
        foreach ($placements as [$x,$y,$scale]) {
            $out.='<g transform="translate('.$x.' '.$y.') scale('.$scale.')">'.$flake.'</g>';
        }
        return $out.'</g>';
    };
    if (str_contains($description, 'Gewitter')) {
        $type='storm';
        $shape='<g stroke="#b9c5d0">'.$precipCloud.'</g>' .
            '<path d="m13 18-3 5 4-1-2 4" stroke="#f2c46e" stroke-width="1.8"/>';
    } elseif (str_contains($description, 'Schneeregen')) {
        $type='sleet';
        $shape='<g stroke="#b9c5d0">'.$precipCloud.'</g>' .
            $snowflakes([[4.8,19.0,0.039]]) .
            '<g stroke="#79c7eb" stroke-width="1.7"><path d="M15 20l-1.2 4M20 20l-1.2 4"/></g>';
    } elseif (str_contains($description, 'Schneeschauer')) {
        $type='snow-showers';
        // Leichter Schneeschauer: zwei Flocken; starker: drei Flocken.
        // Die Wolke hat ein zusaetzliches Schauersignal links.
        $placements=$isLight
            ? [[5.1,18.8,0.04],[15.8,19.5,0.039]]
            : [[2.6,18.5,0.036],[10.0,20.0,0.037],[17.4,18.7,0.036]];
        $shape='<g stroke="#b9c5d0">'.$precipCloud.'</g>' .
            '<path d="M2 18.5l2.4-.8" stroke="#8dbfdc" stroke-width="1.4"/>' .
            $snowflakes($placements);
    } elseif (str_contains($description, 'Schnee') || str_contains($description, 'Schneefall')) {
        $type='snow';
        $placements=$isLight ? [[9,19.2,0.044]] :
            ($isStrong ? [[2.8,18.2,0.036],[10,20,0.037],[17.4,18.6,0.036]] :
                         [[5.9,18.2,0.046],[15,18.8,0.042]]);
        $shape='<g stroke="#b9c5d0">'.$precipCloud.'</g>'.$snowflakes($placements);
    } elseif (str_contains($description, 'Regenschauer')) {
        $type='showers';
        // Einzelne dickere, unregelmaessige Tropfen statt gleichmaessiger
        // Strichregen: eigener Look fuer Schauer. Die Zahl steigt mit der Staerke.
        $xs=$isLight ? [11.0,17.5] : ($isStrong ? [5.5,10.2,15.2,20.0] : [7.4,13.3,19.0]);
        $drops='<g fill="#82c9f2" stroke="none">';
        foreach ($xs as $i=>$x) {
            $y=19.4+(($i%2)*1.3);
            $drops.='<path d="M'.$x.' '.$y.'l-1.4 3.2a1.55 1.55 0 1 0 2.8 0Z"/>';
        }
        $shape='<g stroke="#b9c5d0">'.$precipCloud.'</g>'.$drops.'</g>';
    } elseif (str_contains($description, 'Regen') || str_contains($description, 'Nieselregen')) {
        $type='rain';
        // Gleichmaessiger Regen aus zwei, drei oder vier schmalen Streifen.
        $xs=$isLight ? [9.0,17.0] : ($isStrong ? [5.8,10.4,15.0,19.6] : [7.1,13.0,18.9]);
        $drops='<g stroke="#86c4ea" stroke-width="1.65">';
        foreach ($xs as $x) {
            $drops.='<path d="M'.$x.' 20l-1.1 4.2"/>';
        }
        $shape='<g stroke="#b9c5d0">'.$precipCloud.'</g>'.$drops.'</g>';
    } elseif (str_contains($description, 'Nebel')) {
        $type='fog';
        $shape='<path d="M3 8h18M1 12h16M6 16h17M4 20h14"/>';
    } elseif (str_contains($description, 'Heiter')) {
        $type='sun';
        $shape='<circle cx="12" cy="12" r="4"/>' .
            '<path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2.2 2.2' .
            'M16.8 16.8 19 19M5 19l2.2-2.2M16.8 7.2 19 5"/>';
    } elseif (str_contains($description, 'Leicht') || str_contains($description, 'Wechselhaft') || str_contains($description, 'Bewölkt')) {
        $light=str_contains($description, 'Leicht') || str_contains($description, 'Wechselhaft');
        $type=$light ? 'partial' : 'cloudy';
        $front=$light
            ? '<g transform="translate(3.5 2) scale(.82)">'.$cloud.'</g>'
            : '<g transform="translate(-1 0) scale(1.02)">'.$cloud.'</g>';
        static $maskNumber=0;
        $maskNumber++;
        $maskId='dwx-weather-mask-'.$this->InstanceID.'-'.$maskNumber;
        $shape='<defs><mask id="'.$maskId.'" maskUnits="userSpaceOnUse">' .
            '<rect x="0" y="0" width="26" height="28" fill="#fff"/>' .
            '<g fill="#000" stroke="#000" stroke-width="1.8">'.$front.'</g>' .
            '</mask></defs>' .
            '<g stroke="#e4ba66" stroke-width="1.55" mask="url(#'.$maskId.')">'.$sun.'</g>' .
            '<g stroke="#becad4" stroke-width="1.55">'.$front.'</g>';
    }
    return ['type'=>$type,
        'svg'=>'<svg viewBox="0 0 26 28" fill="none" stroke="currentColor" ' .
            'stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" ' .
            'aria-hidden="true" focusable="false">'.$shape.'</svg>'];
}

/** Dieselben SVG-Formen werden in Einzelkachel und Hauptkachel benutzt. */
private function dwWeekIcon(string $description): string
{
    $icon=$this->dwWeatherSvg($description);
    return '<span class="dwx-week-icon is-'.$icon['type'].'" role="img" aria-label="'.$this->dwEsc($description).'" title="'.$this->dwEsc($description).'">' .
        $icon['svg'].'</span>';
}

private function dwWeekWindDirection(?float $bearing): string
{
    if ($bearing === null || $bearing < 0 || $bearing > 360) return '';
    $rose=['N','NO','O','SO','S','SW','W','NW'];
    return $rose[((int)round($bearing/45))%8];
}

private function dwDailyHtml(array $days, array $warnings, bool $warnOK, int $warnStamp,
    string $stationName, string $stationId, int $forecastStamp, string $forecastError = '',
    string $warnHook = '', string $warnToken = '', bool $hookReady = false, int $widgetId = 0): string
{
    $title = $this->dwEsc($this->setting('DW_ORT'));
    $label = (count($days) > 0 ? count($days) : 10) . '-Tage-Vorhersage';
    $headerIcon = $this->dwWeatherSvg('Leicht bewölkt')['svg'];
    $html=$this->dwCSS() . '<section class="dwx dwx-seven" aria-label="'.$label.' '.$title.'">' .
        '<header class="dwx-week-header"><div class="dwx-week-titlebox"><span class="dwx-week-emblem">'.$headerIcon.'</span><div>' .
        '<h2>'.$label.'</h2><div class="dwx-week-sub">'.$title.' · DWD MOSMIX_L · Tagesübersicht</div></div></div>' .
        '<div class="dwx-week-topinfo"><b>MAX / MIN °C</b>'.count($days).' Tage im Überblick</div></header>' .
        $this->dwDatedNotice($forecastError, $forecastStamp, 'MOSMIX');
    if (!$days) {
        $html.='<div class="dwx-errorbox">Noch keine Vorhersage verfügbar. MOSMIX-Verbindung prüfen.</div>';
    } else {
        $minima=array_values(array_filter(array_map(static fn($d)=>$d['tmin'] ?? null,$days), 'is_numeric'));
        $maxima=array_values(array_filter(array_map(static fn($d)=>$d['tmax'] ?? null,$days), 'is_numeric'));
        $low=$minima ? (float)min($minima) : 0.0;
        $high=$maxima ? (float)max($maxima) : 10.0;
        $span=max(3.0,$high-$low);
        $pad=max(1.3,$span*.10);
        $axisHigh=$high+$pad;$axisLow=$low-$pad;$axisRange=$axisHigh-$axisLow;
        $weekTz = new \DateTimeZone('Europe/Berlin');
        $nowLocal = (new \DateTimeImmutable('now', $weekTz));
        $today = $nowLocal->format('Y-m-d');
        $tomorrow = $nowLocal->modify('+1 day')->format('Y-m-d');
        $weekday=['So','Mo','Di','Mi','Do','Fr','Sa'];
        $columnCount=count($days);
        $hourlyUrl = $hookReady ? $this->dwHourlyViewUrl($warnHook, $warnToken) : '';
        $html.='<div class="dwx-week-scroll" role="region" aria-label="Wettertage mit senkrechten Temperaturbereichen, seitlich scrollbar" tabindex="0">' .
            '<div class="dwx-weekgrid" style="grid-template-columns:repeat('.$columnCount.',92px)">';
        foreach($days as $day){
            $ts=strtotime($day['day'].' 12:00:00');
            $label=$day['day']===$today?'Heute':($day['day']===$tomorrow?'Morgen':$weekday[(int)date('w',$ts)]);
            $hasAnyDayData = ($day['noon'] ?? null) !== null;
            [$icon,$description]=$hasAnyDayData
                ? $this->dwWeather($day['noon']['ww']??null,$day['noon']['cloud']??null)
                : ['', 'Keine Prognosedaten'];
            $weatherIcon = $hasAnyDayData
                ? $this->dwWeekIcon($description)
                : '<span class="dwx-week-icon is-missing" role="img" aria-label="Keine Prognosedaten">–</span>';
            $max=is_numeric($day['tmax']??null)?(float)$day['tmax']:null;
            $min=is_numeric($day['tmin']??null)?(float)$day['tmin']:null;
            $temps='<span class="dwx-week-missing">–</span>';
            if($max!==null && $min!==null){
                $top=max(0,min(96,100*($axisHigh-$max)/$axisRange));
                $height=max(6.0,100*max(0,$max-$min)/$axisRange);
                if($top+$height>100)$height=100-$top;
                $style='--bar-top:'.number_format($top,2,'.','').'%;--bar-height:'.number_format($height,2,'.','').'%';
                $temps='<div class="dwx-week-track"><div class="dwx-week-bar" style="'.$style.'">' .
                    '<span class="dwx-week-high">'.$this->dwFmt($max,0).'<small class="dwx-week-unit">°</small></span>' .
                    '<span class="dwx-week-low">'.$this->dwFmt($min,0).'<small class="dwx-week-unit">°</small></span></div></div>';
            }
            $dir=is_numeric($day['wind_dir']??null)?(float)$day['wind_dir']:null;
            $dirLabel=$this->dwWeekWindDirection($dir);
            $wind=$this->dwFmt($day['wind']??null,0);
            $windHtml=$dirLabel!=='' ? '<span class="dwx-week-windarrow" style="--bearing:'.number_format($dir,0,'.','').'deg" title="Wind aus '.$this->dwEsc($dirLabel).'">↑</span>' : '';
            $windHtml.='<strong class="dwx-week-num">'.$this->dwEsc($wind).'</strong><small class="dwx-week-unit">km/h</small>'.($dirLabel!==''?'<span class="dwx-week-direction">'.$this->dwEsc($dirLabel).'</span>':'');
            $rainProb=$this->dwFmt($day['prob']??null,0);
            $rainQty=($day['rainN']??0)>0 ? $this->dwFmt($day['rain'],1):'–';
            $sunHours=($day['sunN']??0)>0 ? $this->dwFmt($day['sun']/3600,1):'–';
            $ghi=(($day['ghiN']??0)>0) ? $this->dwFmt($day['ghi'],2) : '–';
            $isToday = ($day['day'] === $today);
            // The master HTML-SDK tile intercepts data-dwm-nav="hour" and switches
            // views in place. As an individual WebContent tile, the same anchor
            // opens a read-only 24-hour view (no VISU_OpenObject / JS required).
            $dayTag = $isToday && $hourlyUrl !== '' ? 'a' : 'article';
            $todayAttr = $isToday
                ? ' data-dwm-nav="hour" title="24-Stunden-Vorhersage öffnen"' .
                  ($hourlyUrl !== ''
                      ? ' href="'.$this->dwEsc($hourlyUrl).'" target="_blank" rel="noopener noreferrer"'
                      : ' role="button" tabindex="0"')
                : '';
            $labelDescription = $label.' '.date('d.m.',$ts).
                ($isToday ? ' – 24-Stunden-Vorhersage öffnen' : '');
            $html.='<'.$dayTag.' class="dwx-weekday'.($isToday ? ' dwx-weekday-today' : '').'"'.
                ' aria-label="'.$this->dwEsc($labelDescription).'"'.$todayAttr.'>' .
                '<div class="dwx-week-temp-area">'.$temps.'</div>' .
                '<div class="dwx-week-rainrisk" title="Maximale stündliche Regenwahrscheinlichkeit"><strong class="dwx-week-num">'.$rainProb.'</strong><small class="dwx-week-unit">%</small></div>' .
                '<div class="dwx-week-rainamount" title="Prognostizierte Niederschlagsmenge"><strong class="dwx-week-num">'.$rainQty.'</strong><small class="dwx-week-unit">mm</small></div>' .
                $weatherIcon .
                '<div class="dwx-week-value" title="Sonnenscheindauer"><span class="dwx-week-miniicon">☀</span><strong class="dwx-week-num">'.$sunHours.'</strong><small class="dwx-week-unit">h</small></div>' .
                '<div class="dwx-week-value" title="Maximale Windgeschwindigkeit und Richtung">'.$windHtml.'</div>' .
                '<div class="dwx-week-ghi" title="Globalstrahlung horizontal (GHI)"><span class="dwx-week-unit">GHI</span><b class="dwx-week-num">'.$ghi.'</b><small class="dwx-week-unit">kWh/m²</small></div>' .
                '<div class="dwx-week-date"><strong>'.$this->dwEsc($label).'</strong><small>'.date('d.m.',$ts).'</small></div></'.$dayTag.'>';
        }
        $html.='</div></div><div class="dwx-week-mobilecue">← Für weitere Tage seitlich wischen →</div>';
        if (count(array_filter($days, static fn($d) => ($d['noon'] ?? null) === null)) > 0) {
            $html.='<div class="dwx-week-explain">– = Für diesen Tag liegen derzeit keine vollständigen MOSMIX-Prognosedaten vor.</div>';
        }
    }
    $html.='<div class="dwx-week-footer">' .
        $this->dwForecastWarningButton($warnings,$warnOK,$warnStamp,$warnHook,$warnToken,'dwx_warn7_'.$widgetId,$hookReady) .
        '<span class="dwx-week-source">DWD · Punkt '.$this->dwEsc($stationId).' · '.($forecastStamp?date('H:i',$forecastStamp):'–').' Uhr</span></div>' .
        '<details class="dwx-week-extra"><summary>Hinweise &amp; Datenquellen</summary>' .
        '<div class="dwx-week-explain"><span class="dwx-mark">%</span> = höchstes stündliches Regenrisiko (keine Tageswahrscheinlichkeit) · ' .
        'Regen = Tagesmenge · Wind = Tagesmaximum · GHI = horizontale Globalstrahlung. ' .
        '„Heute“ umfasst nur verbleibende Prognosestunden.</div>' .
        $this->dwFooter($stationName,$stationId,$forecastStamp,$warnStamp,$warnOK) . '</details>';
    return $html.'</section>';
}

/** For each model, parse hourly JSON with UNIX timestamps to avoid DST errors. */


private function dwParseApi(array $result, string $model): array
{
    if (!empty($result['error'])) throw new RuntimeException(substr((string)($result['reason'] ?? 'API-Fehler'), 0, 160));
    $hourly = $result['hourly'] ?? [];
    if (!is_array($hourly) || !isset($hourly['time']) || !is_array($hourly['time'])) {
        throw new RuntimeException('API liefert keine Stunden-Zeitreihe');
    }
    $cols = [
        'temp' => 'temperature_2m', 'rain' => 'precipitation', 'sun' => 'sunshine_duration',
        'ghi' => 'shortwave_radiation', 'gti' => 'global_tilted_irradiance',
        'wind' => 'wind_speed_10m', 'cloud' => 'cloud_cover', 'ww' => 'weather_code'
    ];
    $rows = []; $solarFound = false;
    foreach ($hourly['time'] as $i => $timestamp) {
        if (!is_numeric($timestamp)) throw new RuntimeException('Zeiten nicht als UNIX-Sekunden geliefert');
        $row = ['ts' => (int)$timestamp];
        foreach ($cols as $key => $name) {
            $value = $hourly[$name][$i] ?? null;
            $row[$key] = is_numeric($value) && is_finite((float)$value) ? (float)$value : null;
            if (in_array($key, ['rain', 'sun', 'ghi', 'gti'], true) && $row[$key] !== null) $row[$key] = max(0.0, $row[$key]);
        }
        if ($row['gti'] !== null) $solarFound = true;
        $rows[] = $row;
    }
    if (count($rows) < 24 || !$solarFound) throw new RuntimeException($model . ': Daten unvollständig (Solarstrahlung fehlt)');
    return $rows;
}


private function dwFetchApi(string $model): array
{
    if (!$this->setting('DW_OM_ENABLE')) throw new RuntimeException('Externe Modelle in den Einstellungen ausgeschaltet');
    if ($this->setting('DW_OM_API_KEY') === '' && !$this->setting('DW_OM_PRIVATE_USE_ONLY')) {
        throw new RuntimeException('Open-Meteo: für gewerbliche Nutzung API-Key erforderlich');
    }
    $api = $this->setting('DW_OM_API_KEY') === '' ? 'https://api.open-meteo.com' : 'https://customer-api.open-meteo.com';
    $isIcon = $model === 'icon_d2';
    $params = [
        'latitude' => $this->setting('DW_LAT'), 'longitude' => $this->setting('DW_LON'),
        'models' => $model,
        'hourly' => 'temperature_2m,precipitation,sunshine_duration,shortwave_radiation,global_tilted_irradiance,wind_speed_10m,cloud_cover,weather_code',
        'tilt' => $this->setting('DW_PV_TILT'), 'azimuth' => $this->setting('DW_PV_AZIMUTH'),
        'timezone' => 'Europe/Berlin', 'timeformat' => 'unixtime',
        'forecast_days' => $isIcon ? 3 : 8,
        'elevation' => $this->setting('DW_HOEHE_M')
    ];
    if ($this->setting('DW_OM_API_KEY') !== '') $params['apikey'] = $this->setting('DW_OM_API_KEY');
    $url = $api . ($isIcon ? '/v1/dwd-icon' : '/v1/ecmwf') . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    $content = $this->dwHttp($url, 900000);
    $json = json_decode($content, true);
    if (!is_array($json)) throw new RuntimeException('Open-Meteo: Antwort ist kein gültiges JSON');
    return $this->dwParseApi($json, $model);
}


private function dwRowsMap(array $rows): array
{
    $map = [];
    foreach ($rows as $row) {
        if (!isset($row['ts']) || !is_numeric($row['ts'])) continue;
        $ts = (int)$row['ts'];
        if ($ts % 3600 === 0) $map[$ts] = $row;
    }
    return $map;
}


private function dwFutureJoin(array $mos, array $icon, array $ecmwf, int $hours = 168): array
{
    $maps = ['mos' => $this->dwRowsMap($mos), 'icon' => $this->dwRowsMap($icon), 'ecmwf' => $this->dwRowsMap($ecmwf)];
    $start = (int)(floor(time() / 3600) * 3600 + 3600);
    $rows = [];
    for ($i = 0; $i < $hours; $i++) {
        $ts = $start + 3600*$i;
        $rows[] = ['ts' => $ts, 'mos' => $maps['mos'][$ts] ?? null,
            'icon' => $maps['icon'][$ts] ?? null, 'ecmwf' => $maps['ecmwf'][$ts] ?? null];
    }
    return $rows;
}


private function dwIndexValue(?array $row, string $key): ?float
{
    $value = $row[$key] ?? null;
    return is_numeric($value) ? (float)$value : null;
}


private function dwPV(?float $gti): ?float
{
    if ($gti === null) return null;
    // GTI: mittlere Einstrahlung in W/m2 der vorigen Stunde; bei 1h Intervall
    // liefert (GTI/1000) * kWp * PR direkt kWh je Stunde.
    return round(max(0.0, $gti / 1000 * $this->setting('DW_PV_KWP') * $this->setting('DW_PV_PR')), 4);
}


private function dwFuturePV(array $joined): array
{
    $out = [];
    foreach ($joined as $row) {
        $ip = $this->dwPV($this->dwIndexValue($row['icon'], 'gti'));
        $ep = $this->dwPV($this->dwIndexValue($row['ecmwf'], 'gti'));
        $chosen = $ip !== null ? 'ICON-D2' : ($ep !== null ? 'ECMWF IFS' : null);
        $out[] = [
            'ts' => $row['ts'], 'pv_kwh' => $ip ?? $ep, 'basis' => $chosen,
            'pv_icon_kwh' => $ip, 'pv_ecmwf_kwh' => $ep,
            'gti_wm2' => $this->dwIndexValue($row[$ip !== null ? 'icon' : 'ecmwf'], 'gti'),
            'ghi_mos_wm2' => $this->dwIndexValue($row['mos'], 'ghi'),
            'ghi_icon_wm2' => $this->dwIndexValue($row['icon'], 'ghi'),
            'ghi_ecmwf_wm2' => $this->dwIndexValue($row['ecmwf'], 'ghi'),
            'temp_mos_c' => $this->dwIndexValue($row['mos'], 'temp'),
            'temp_icon_c' => $this->dwIndexValue($row['icon'], 'temp'),
            'temp_ecmwf_c' => $this->dwIndexValue($row['ecmwf'], 'temp'),
            'rain_mos_mm' => $this->dwIndexValue($row['mos'], 'rain'),
            'rain_icon_mm' => $this->dwIndexValue($row['icon'], 'rain'),
            'rain_ecmwf_mm' => $this->dwIndexValue($row['ecmwf'], 'rain')
        ];
    }
    return $out;
}
/** Nur vollstaendig abgedeckte Zeitfenster als Prognosesumme ausgeben.
 * Fehlende Modellstunden duerfen NICHT als Null-Ertrag behandelt werden.
 */


private function dwSumFuture(array $rows, string $key, int $from, int $before): ?float
{
    if ($from >= $before) return 0.0; // z. B. heute nach 24 Uhr
    $expected = (int)ceil(($before - $from) / 3600);
    $value = 0.0; $seen = 0;
    foreach ($rows as $row) {
        if ($row['ts'] < $from || $row['ts'] >= $before) continue;
        if (!isset($row[$key]) || !is_numeric($row[$key])) continue;
        $value += (float)$row[$key]; $seen++;
    }
    // Kleine Modell-Luecken tolerieren (maximal 10 % des Fensters).
    return ($seen >= max(1,(int)ceil($expected*0.9))) ? round($value,2) : null;
}


private function dwModelFresh(int $stamp, int $maxAge): bool
{
    return $stamp > 0 && (time() - $stamp) < $maxAge;
}
/** Store only timestamps and short error text; never discard valid model cache on a failed refresh. */


private function dwRecordFetch(array &$history, string $source, bool $success, string $error = ''): void
{
    $history[$source] = [
        'attempt_ts' => time(),
        'result' => $success ? 'ok' : 'error',
        'error' => $success ? '' : $this->dwSafeFetchError($error)
    ];
}
/** "fresh" means the forecast is young enough AND has data, not "newly downloaded". */


private function dwSourceState(array $rows, int $stamp, int $maxAge, bool $enabled,
    array $lastAttempt, bool $loadedThisRun = false): array
{
    $hasData = $stamp > 0 && count($rows) > 0;
    $fresh = $enabled && $hasData && $this->dwModelFresh($stamp, $maxAge);
    $lastFailed = ($lastAttempt['result'] ?? '') === 'error' &&
        (int)($lastAttempt['attempt_ts'] ?? 0) >= $stamp;
    $err = $lastFailed ? (string)($lastAttempt['error'] ?? '') : '';
    if (!$enabled) {
        $state='disabled'; $label='Deaktiviert';
    } elseif ($fresh && $lastFailed) {
        $state='cached_after_failure'; $label='Gueltiger Cache (letzter Abruf fehlgeschlagen)';
    } elseif ($fresh && $loadedThisRun) {
        $state='downloaded'; $label='Jetzt erfolgreich abgerufen';
    } elseif ($fresh) {
        $state='cached'; $label='Gueltiger Cache (kein erneuter Abruf noetig)';
    } elseif ($hasData) {
        $state='expired'; $label='Veraltet - nicht fuer Automationen verwenden';
    } else {
        $state='unavailable'; $label='Keine gueltigen Daten verfuegbar';
    }
    return [
        'fresh'=>$fresh, 'state'=>$state, 'label'=>$label,
        'cached_after_error'=>$fresh && $lastFailed,
        'downloaded'=>$fresh && $loadedThisRun,
        'ts'=>$stamp, 'age_min'=>$hasData ? max(0,(int)floor((time()-$stamp)/60)) : null,
        'last_attempt_ts'=>(int)($lastAttempt['attempt_ts']??0),
        'last_attempt_result'=>(string)($lastAttempt['result']??''),
        'error'=>$err ?: ($fresh || !$enabled ? '' : ($hasData ? 'Prognose zu alt' : 'Kein erfolgreicher Abruf'))
    ];
}
/** Three-state automation quality: 0=invalid, 1=valid, 2=valid but impaired. */


private function dwPvDataQuality(bool $valid, array $series, array $info): array
{
    if (!$valid) return ['code'=>0,'label'=>'Ungueltig: 24h-Datensatz unvollstaendig oder zu alt',
        'cache_fallback'=>false, 'models'=>[], 'details'=>'Automationen gesperrt'];
    $names=[]; $degraded=false; $cache=false; $notes=[];
    foreach (array_slice($series, 1, 24) as $row) {
        $model=$row['source'] ?? '';
        if ($model === 'ICON-D2') $names['icon']=true;
        if ($model === 'ECMWF IFS') $names['ecmwf']=true;
    }
    foreach (array_keys($names) as $name) {
        if (!empty($info[$name]['cached_after_error'])) {
            $cache=true; $degraded=true;
            $notes[] = ($name === 'icon' ? 'ICON-D2' : 'ECMWF') . ': letzter Abruf gescheitert, gueltiger Cache genutzt';
        }
    }
    if (!isset($names['icon'])) {
        $degraded=true;
        $notes[]='ICON-D2 derzeit nicht nutzbar, ECMWF als Ersatzmodell';
    }
    return [
        'code'=>$degraded ? 2 : 1,
        'label'=>$degraded ? 'Gueltig mit Einschraenkung' : 'Gueltig (Modelldaten aktuell)',
        'cache_fallback'=>$cache,
        'models'=>array_keys($names),
        'details'=>$notes ? implode('; ',$notes) : 'Aktueller Modellcache, keine bekannte Abrufstoerung'
    ];
}



private function dwMiniSummary(array $joined, string $model): array
{
    $temp = []; $rain = 0.0; $rainN = 0; $sun = 0.0; $sunN = 0; $solar = 0.0; $solarN = 0;
    foreach (array_slice($joined, 0, $this->setting('DW_STUNDEN')) as $j) {
        $r = $j[$model] ?? null;
        $v = $this->dwIndexValue($r, 'temp'); if ($v !== null) $temp[] = $v;
        $v = $this->dwIndexValue($r, 'rain'); if ($v !== null) { $rain += $v; $rainN++; }
        $v = $this->dwIndexValue($r, 'sun'); if ($v !== null) { $sun += $v; $sunN++; }
        $v = $this->dwIndexValue($r, 'ghi'); if ($v !== null) { $solar += $v / 1000; $solarN++; }
    }
    return [
        'tempAvg' => $temp ? array_sum($temp)/count($temp) : null,
        'rain' => $rainN ? $rain : null, 'sun' => $sunN ? $sun/3600 : null,
        'ghi_kwhm2' => $solarN ? $solar : null,
        'hours' => max(count($temp), $rainN, $solarN)
    ];
}


private function dwComparison(array $joined): array
{
    $diffTemp = []; $pvI = 0.0; $pvE = 0.0; $pvIn = 0; $pvEn = 0;
    foreach (array_slice($joined, 0, $this->setting('DW_STUNDEN')) as $j) {
        $it = $this->dwIndexValue($j['icon'], 'temp'); $et = $this->dwIndexValue($j['ecmwf'], 'temp');
        if ($it !== null && $et !== null) $diffTemp[] = abs($it - $et);
        $ip = $this->dwPV($this->dwIndexValue($j['icon'], 'gti')); if ($ip !== null) { $pvI += $ip; $pvIn++; }
        $ep = $this->dwPV($this->dwIndexValue($j['ecmwf'], 'gti')); if ($ep !== null) { $pvE += $ep; $pvEn++; }
    }
    $i = $this->dwMiniSummary($joined, 'icon');
    $e = $this->dwMiniSummary($joined, 'ecmwf');
    $t = count($diffTemp) >= 22 ? array_sum($diffTemp)/count($diffTemp) : null;
    $r = ($i['rain'] !== null && $e['rain'] !== null && $i['hours'] >= 22 && $e['hours'] >= 22) ? abs($i['rain']-$e['rain']) : null;
    $p = ($pvIn >= 22 && $pvEn >= 22) ? abs($pvI-$pvE) : null;
    $score = 0; $n = 0;
    if ($t !== null) { $score += ($t <= 1.5 ? 2 : ($t <= 3 ? 1 : 0)); $n++; }
    if ($r !== null) { $score += ($r <= 2 ? 2 : ($r <= 5 ? 1 : 0)); $n++; }
    if ($p !== null) {
        $ref = max(1.0, ($pvI+$pvE)/2);
        $part = $p/$ref;
        $score += ($part <= .20 ? 2 : ($part <= .40 ? 1 : 0)); $n++;
    }
    $label = $n < 2 ? 'Nicht bewertbar' : (($score/$n >= 1.6) ? 'Hohe Übereinstimmung' : (($score/$n >= .85) ? 'Mittlere Übereinstimmung' : 'Geringe Übereinstimmung'));
    return ['temp_mae_c'=>$t, 'rain_diff_mm'=>$r, 'pv_diff_kwh'=>$p,
        'icon_pv24_kwh'=>$pvIn ? round($pvI,2) : null,
        'ecmwf_pv24_kwh'=>$pvEn ? round($pvE,2) : null,
        'label'=>$label, 'measurements'=>$n];
}


private function dwChartCompareSvg(array $joined, string $metric): string
{
    $rows = array_slice($joined, 0, $this->setting('DW_STUNDEN'));
    if (!$rows) return '<div class="dwx-muted">Keine Stundenwerte vorhanden.</div>';
    $models = ['mos'=>['name'=>'DWD MOSMIX','color'=>'#e1e4e9'],
        'icon'=>['name'=>'ICON-D2','color'=>'#47d3b7'],
        'ecmwf'=>['name'=>'ECMWF','color'=>'#88aaff']];
    if ($metric === 'sun') $models = ['mos'=>$models['mos']];
    $vals = []; $valid = [];
    foreach ($models as $model => $_meta) {
        $vals[$model] = [];
        foreach ($rows as $i=>$j) {
            $v = $this->dwIndexValue($j[$model], $metric === 'sun' ? 'sun' : $metric);
            if ($metric === 'sun' && $v !== null) $v /= 60.0;
            $vals[$model][$i] = $v;
            if ($v !== null) $valid[] = $v;
        }
    }
    if (!$valid) return '<div class="dwx-muted">Für diese Grafik liegen momentan keine Prognosedaten vor.</div>';
    $min = $metric === 'temp' ? floor(min($valid)-1) : 0.0;
    $max = $metric === 'temp' ? ceil(max($valid)+1) : ($metric === 'sun' ? 60.0 : max($metric === 'rain' ? 0.5 : 100.0, ceil(max($valid)*1.1)));
    if ($max <= $min) $max=$min+1;
    $w=840; $h=172; $l=48; $r=11; $top=10; $bottom=31;
    $pw=$w-$l-$r; $ph=$h-$top-$bottom; $n=count($rows);
    $x=static fn(int $i): float=>$l+($i+.5)*$pw/$n;
    $y=static fn(float $v): float=>$top+$ph-($v-$min)/($max-$min)*$ph;
    $label = ['temp'=>'Temperatur in Grad Celsius', 'rain'=>'Regen in mm je Stunde',
        'sun'=>'Sonnenscheindauer in Minuten', 'ghi'=>'Globalstrahlung in Watt je Quadratmeter'][$metric] ?? $metric;
    $svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$w.' '.$h.'" aria-label="'.$this->dwEsc($label).'" role="img">';
    for ($k=0;$k<=4;$k++) {
        $v=$min+($max-$min)*$k/4; $yy=round($y($v),1);
        $svg.='<line x1="'.$l.'" y1="'.$yy.'" x2="'.($w-$r).'" y2="'.$yy.'" stroke="#3c414b" stroke-dasharray="3 6"/>';
        $svg.='<text x="'.($l-8).'" y="'.($yy+4).'" text-anchor="end" fill="#9da5b2" font-size="10">'.$this->dwEsc($this->dwFmt($v,$metric==='rain'?1:0)).'</text>';
    }
    foreach ($rows as $i=>$row) {
        if ($i % 4 !== 0 && $i !== $n-1) continue;
        $svg.='<text x="'.round($x($i),1).'" y="'.($h-7).'" text-anchor="middle" fill="#aab2bf" font-size="11">'.date('H:i',$row['ts']).'</text>';
    }
    if ($metric === 'rain' || $metric === 'sun') {
        $modelCount=count($models); $groupWidth=($pw/$n)*.74;
        foreach ($models as $model=>$meta) {
            $idx=array_search($model,array_keys($models),true);
            foreach ($vals[$model] as $i=>$v) {
                if ($v===null || $v<=0) continue;
                $bw=$groupWidth/$modelCount;
                $xx=$x($i)-$groupWidth/2+$idx*$bw;
                $yy=$y($v);
                $svg.='<rect data-dwd-point-key="'.$rows[$i]['ts'].'" x="'.round($xx,1).'" y="'.round($yy,1).'" width="'.round(max(1,$bw-1.2),1).'" height="'.round(max(1,$top+$ph-$yy),1).'" rx="1" fill="'.$meta['color'].'">' .
                    '<title>'.$this->dwEsc($meta['name'].' · '.date('d.m. H:i',$rows[$i]['ts']).' · '.$this->dwFmt($v,1).($metric==='rain'?' mm':' min')).'</title></rect>';
            }
        }
    } else {
        foreach ($models as $model=>$meta) {
            $segments=[]; $segment=[];
            foreach ($vals[$model] as $i=>$v) {
                if ($v===null) { if ($segment) $segments[]=$segment; $segment=[]; continue; }
                $segment[]=[round($x($i),1),round($y($v),1),$i];
            }
            if ($segment) $segments[]=$segment;
            foreach ($segments as $part) {
                $points=implode(' ',array_map(static fn($p)=>$p[0].','.$p[1],$part));
                $svg.='<polyline points="'.$points.'" fill="none" stroke="'.$meta['color'].'" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round"/>';
                foreach ($part as $p) {
                    $svg.='<circle data-dwd-point-key="'.$rows[$p[2]]['ts'].'" cx="'.$p[0].'" cy="'.$p[1].'" r="2.35" fill="'.$meta['color'].'"><title>' .
                        $this->dwEsc($meta['name'].' · '.date('d.m. H:i',$rows[$p[2]]['ts']).' · '.$this->dwFmt($vals[$model][$p[2]],1) .
                        ($metric==='temp'?' °C':' W/m²')).'</title></circle>';
                }
            }
        }
    }
    return $svg.'</svg>';
}


private function dwChartBlock(array $joined, string $metric, string $title, string $subtitle): string
{
    return '<section class="dwx-chart-block"><div class="dwx-chart-head"><h3>'.$this->dwEsc($title).'</h3><span>'.$this->dwEsc($subtitle).'</span></div>' .
        '<div class="dwx-chart-scroll">'.$this->dwChartCompareSvg($joined,$metric).'</div></section>';
}


private function dwLegend(): string
{
    return '<div class="dwx-key"><span><span class="dwx-dot" style="background:#e1e4e9"></span>DWD MOSMIX</span>' .
        '<span><span class="dwx-dot" style="background:#47d3b7"></span>ICON-D2</span>' .
        '<span><span class="dwx-dot" style="background:#88aaff"></span>ECMWF IFS</span></div>';
}
/** Vollstaendige 2h-Detailtabelle fuer denselben Rest-heute-und-morgen-Zeitraum. */
private function dwTwoHourlyPreview(array $joined): string
{
    $blocks = $this->dwHourlyCompactBlocks($joined);
    $n = count($blocks);
    $html = '<section class="dwx-chart-block"><div class="dwx-chart-head"><h3>🕑 Wettervorschau im 2-Stunden-Raster</h3>' .
        '<span>'.$n.' Zeitfenster · Rest heute + morgen bis 00:00 Uhr · DWD MOSMIX</span></div>' .
        '<div class="dwx-hourtable dwx-twohour-grid"><table><thead><tr>' .
        '<th>Zeitraum</th><th>Wetter</th><th>Temp. &Oslash;</th><th>Regen</th>' .
        '<th>Regenrisiko*</th><th>Sonne</th><th>Wind max.</th><th>Strahlung &Oslash;</th>' .
        '</tr></thead><tbody>';
    $hasData = false;
    foreach ($blocks as $block) {
        $start = (int)$block['active_from'];
        $end = (int)$block['end'];
        $range = date('d.m. H:i', $start) . '–' .
            (date('Y-m-d', $start) === date('Y-m-d', $end) ? date('H:i', $end) : date('d.m. H:i', $end));
        $temp = $block['temp'];
        $rain = $block['rain'];
        $prob = $block['prob'];
        $sun = $block['sun'];
        $wind = $block['wind'];
        $ghi = $block['ghi'];
        $caption = $block['description'] ?? 'Keine Daten';
        $icon = $caption === 'Keine Daten' ? '–' : $this->dwWeekIcon($caption);
        if ($temp !== null) $hasData = true;
        $html .= '<tr><td>'.$this->dwEsc($range).'</td><td title="'.$this->dwEsc($caption).'">'.$icon.' '.$this->dwEsc($caption).'</td>' .
            '<td>'.$this->dwFmt($temp,1).' &deg;C</td>' .
            '<td>'.$this->dwFmt($rain,1).' mm</td>' .
            '<td>'.$this->dwFmt($prob,0).' %</td>' .
            '<td>'.$this->dwFmt($sun===null ? null : $sun/3600,1).' h</td>' .
            '<td>'.$this->dwFmt($wind,0).' km/h</td>' .
            '<td>'.$this->dwFmt($ghi,0).' W/m&sup2;</td></tr>';
    }
    $html .= '</tbody></table></div>' .
        '<div class="dwx-tiny">Temperatur und Strahlung: zeitgewichtetes Mittel. Regen und Sonne: Summe der jeweiligen Zeitfenster. ' .
        'Die noch laufende erste Stunde wird anteilig ab dem aktuellen Zeitpunkt berechnet. ' .
        '* Regenrisiko: höchste Stundenwahrscheinlichkeit je Zeitfenster, keine Zeitfenster-Eintrittswahrscheinlichkeit. ' .
        'Alle Werte sind Vorhersagen, keine Messwerte.</div>';
    if (!$hasData) $html .= '<div class="dwx-notice">Derzeit keine ausreichend vollständigen MOSMIX-Stundendaten für die Zeitfensteransicht.</div>';
    return $html . '</section>';
}

/**
 * Heute ab jetzt plus der komplette morgige Kalendertag, lokal bis 00:00 Uhr.
 * MOSMIX-Stunden sind Intervalle [ts-3600, ts]. Nach lokaler 2h-Uhrzeit
 * gruppieren, damit der Wechsel um Mitternacht und Sommerzeit korrekt bleibt.
 * Die angebrochene erste Stunde wird fuer Mengen anteilig beruecksichtigt.
 * Ein fehlender Eingabewert bleibt unbekannt und wird niemals zu 0.
 * $now ist nur fuer deterministische Tests optional.
 */
private function dwHourlyCompactBlocks(array $joined, ?int $now = null): array
{
    $now ??= time();
    $tz = new \DateTimeZone('Europe/Berlin');
    $today = (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->setTime(0, 0);
    $end = $today->modify('+2 days')->getTimestamp(); // 00:00 nach morgen
    $groups = [];
    foreach ($joined as $point) {
        $ts = (int)($point['ts'] ?? 0);
        $hourStart = $ts - 3600;
        $from = max($now, $hourStart);
        $to = min($end, $ts);
        if ($from >= $to) continue;
        $clock = (new \DateTimeImmutable('@' . $hourStart))->setTimezone($tz);
        $key = $clock->format('Y-m-d') . ':' . intdiv((int)$clock->format('G'), 2);
        if (!isset($groups[$key])) {
            $groups[$key] = [
                'start'=>$hourStart, 'active_from'=>$from, 'end'=>$to,
                'temp'=>null, 'rain'=>null, 'prob'=>null, 'sun'=>null,
                'ghi'=>null, 'wind'=>null, 'wind_dir'=>null,
                'description'=>null,
                '_sum'=>['temp'=>0.0,'rain'=>0.0,'sun'=>0.0,'ghi'=>0.0],
                '_weight'=>0.0,
                '_missing'=>['temp'=>false,'rain'=>false,'sun'=>false,'ghi'=>false],
                '_seen'=>['temp'=>false,'rain'=>false,'sun'=>false,'ghi'=>false]
            ];
        }
        $b = &$groups[$key];
        $b['end'] = max($b['end'], $to);
        $weight = ($to - $from) / 3600.0;
        $b['_weight'] += $weight;
        foreach (['temp','rain','sun','ghi'] as $metric) {
            $value = $this->dwIndexValue($point['mos'] ?? null, $metric);
            if ($value === null) {
                $b['_missing'][$metric] = true;
            } else {
                $b['_seen'][$metric] = true;
                $b['_sum'][$metric] += $value * $weight;
            }
        }
        $prob = $this->dwIndexValue($point['mos'] ?? null, 'prob');
        if ($prob !== null) $b['prob'] = $b['prob'] === null ? $prob : max($b['prob'], $prob);
        $wind = $this->dwIndexValue($point['mos'] ?? null, 'wind');
        if ($wind !== null && ($b['wind'] === null || $wind > $b['wind'])) {
            $b['wind'] = $wind;
            $b['wind_dir'] = $this->dwIndexValue($point['mos'] ?? null, 'wind_dir');
        }
        $state = $point['mos'] ?? null;
        if ($state !== null && (is_numeric($state['ww'] ?? null) || is_numeric($state['cloud'] ?? null))) {
            [, $b['description']] = $this->dwWeather(
                $this->dwIndexValue($state, 'ww'), $this->dwIndexValue($state, 'cloud')
            );
        }
        unset($b);
    }
    $out = [];
    foreach ($groups as $b) {
        foreach (['temp','rain','sun','ghi'] as $metric) {
            if (!$b['_missing'][$metric] && $b['_seen'][$metric] && $b['_weight'] > 0) {
                $sum = $b['_sum'][$metric];
                $b[$metric] = in_array($metric,['temp','ghi'],true)
                    ? $sum / $b['_weight'] : $sum;
            }
        }
        unset($b['_sum'],$b['_weight'],$b['_missing'],$b['_seen']);
        $out[] = $b;
    }
    return $out;
}

/**
 * Predicted MOSMIX temperature extremes for the rest of today and tomorrow.
 * A MOSMIX temperature value belongs to its forecast timestamp (not to the
 * hourly precipitation interval), so 00:00 is attributed to the NEW day.
 * This does not claim to know temperatures observed earlier today.
 */
private function dwHourlyDailyExtrema(array $joined, ?int $now = null): array
{
    $now ??= time();
    $tz = new \DateTimeZone('Europe/Berlin');
    $day = (new \DateTimeImmutable('@'.$now))->setTimezone($tz)->setTime(0, 0);
    $tomorrow = $day->modify('+1 day')->getTimestamp();
    $afterTomorrow = $day->modify('+2 days')->getTimestamp();
    $empty = ['max'=>null,'max_ts'=>null,'min'=>null,'min_ts'=>null];
    $result = ['today'=>$empty,'tomorrow'=>$empty];
    foreach ($joined as $point) {
        $ts = (int)($point['ts'] ?? 0);
        if ($ts < $now || $ts >= $afterTomorrow) continue;
        $temp = $this->dwIndexValue($point['mos'] ?? null, 'temp');
        if ($temp === null || !is_finite($temp)) continue;
        $which = $ts < $tomorrow ? 'today' : 'tomorrow';
        if ($result[$which]['max'] === null || $temp > $result[$which]['max']) {
            $result[$which]['max'] = $temp;
            $result[$which]['max_ts'] = $ts;
        }
        if ($result[$which]['min'] === null || $temp < $result[$which]['min']) {
            $result[$which]['min'] = $temp;
            $result[$which]['min_ts'] = $ts;
        }
    }
    return $result;
}

/** HTML for one extreme in the forecast overview (local time). */
private function dwHourlyExtremeCard(string $day, string $kind, ?float $temp, ?int $stamp, bool $isMin = false): string
{
    $time = $stamp === null ? null : (new \DateTimeImmutable('@'.$stamp))
        ->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('H:i');
    return '<div class="dwx-hour-extreme'.($isMin?' is-min':'').'" title="'.$this->dwEsc($day.' · '.$kind).'">' .
        '<span class="day">'.$this->dwEsc($day).'</span>' .
        '<span class="kind">'.($isMin ? 'Min' : 'Max').'</span>' .
        '<span class="reading"><strong class="value">'.$this->dwFmt($temp,1).'<small> &deg;C</small></strong>' .
        '<span class="clock">'.($time === null ? 'Keine Prognose' :
            '<time datetime="'.$this->dwEsc((new \DateTimeImmutable('@'.$stamp))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('c')).'" title="'.$this->dwEsc($time).' Uhr">'.$this->dwEsc($time).'</time>').'</span></span>' .
        '</div>';
}

/** SVG: Temperatur oben; Regenbalken auf eigener gemeinsamer Linie und mm-Wert darunter. */
private function dwHourlyCompactSvg(array $blocks): string
{
    $n = count($blocks);
    if ($n === 0) return '<div class="dwx-muted">Noch keine Daten fuer das Stundenprofil vorhanden.</div>';
    $col=92; $w=$n*$col; $h=166;
    $chartTop=23.0; $chartBottom=86.0; $rainBaseline=121.0;
    $temperatures=array_values(array_filter(array_column($blocks,'temp'),'is_numeric'));
    $rainfall=array_values(array_filter(array_column($blocks,'rain'),'is_numeric'));
    $lo=$temperatures ? (float)floor(min($temperatures)-2) : -3.0;
    $hi=$temperatures ? (float)ceil(max($temperatures)+2) : 8.0;
    if ($hi-$lo<4.0) {$mid=($hi+$lo)/2;$lo=$mid-2;$hi=$mid+2;}
    $y=static fn(float $value):float=>$chartBottom-($value-$lo)/($hi-$lo)*($chartBottom-$chartTop);
    $rainMax=max(.5,$rainfall ? (float)max($rainfall) : 0.0);
    $svg='<svg class="dwx-hours-chart" style="width:'.$w.'px" viewBox="0 0 '.$w.' '.$h.'" xmlns="http://www.w3.org/2000/svg" role="img" ' .
        'aria-label="Temperaturkurve und Niederschlag je Zeitfenster; blaue Balken ab einer gemeinsamen Linie mit Zahlenwert in Millimetern darunter">' .
        '<defs><linearGradient id="dwx-hour-rain" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#91c4ee"/>' .
        '<stop offset="1" stop-color="#4d7b9e"/></linearGradient></defs>';
    foreach ($blocks as $i=>$b) {
        $x=$i*$col+$col/2;
        if ($i>0 && date('Y-m-d',$b['start'])!==date('Y-m-d',$blocks[$i-1]['start'])) {
            $svg.='<line x1="'.($i*$col).'" y1="8" x2="'.($i*$col).'" y2="158" stroke="#9e8551" opacity=".65" stroke-dasharray="3 5"/>';
        } else {
            $svg.='<line x1="'.$x.'" y1="17" x2="'.$x.'" y2="157" stroke="#30353a" stroke-width=".75" opacity=".35"/>';
        }
    }
    foreach ([0,1,2] as $level) {
        $value=$lo+($hi-$lo)*$level/2;
        $yy=round($y($value),1);
        $svg.='<line x1="0" y1="'.$yy.'" x2="'.$w.'" y2="'.$yy.'" stroke="#343942" opacity=".45" stroke-dasharray="2 6"/>';
    }
    $svg.='<text x="9" y="13" fill="#a5afb9" font-size="10">°C</text>' .
        '<line class="dwx-rain-baseline" x1="0" y1="'.$rainBaseline.'" x2="'.$w.'" y2="'.$rainBaseline.'" stroke="#6088a9" stroke-width="1.4" opacity=".8"/>';
    $path='';
    foreach ($blocks as $i=>$b) {
        $v=$b['temp'];
        if (!is_numeric($v)) {$path='';continue;}
        $x=$i*$col+$col/2; $yy=round($y((float)$v),1);
        $path=$path==='' ? 'M '.$x.' '.$yy : $path.' L '.$x.' '.$yy;
        $next=$blocks[$i+1]['temp']??null;
        if (!is_numeric($next) || $i===$n-1) {
            $svg.='<path d="'.$path.'" stroke="#f0c67a" stroke-width="3" stroke-linejoin="round" stroke-linecap="round" fill="none"/>';
            $path='';
        }
    }
    foreach ($blocks as $i=>$b) {
        $x=$i*$col+$col/2;
        if (is_numeric($b['temp'])) {
            $yy=round($y((float)$b['temp']),1);
            $svg.='<circle data-dwd-point-key="'.$b['start'].'" cx="'.$x.'" cy="'.$yy.'" r="3.4" fill="#f5cb7f" stroke="#202329" stroke-width="1.5">' .
                '<title>'.$this->dwEsc(date('H:i',$b['start']).'–'.date('H:i',$b['end']).' · '. $this->dwFmt($b['temp'],1).' °C').'</title></circle>' .
                '<text x="'.$x.'" y="'.($yy-10).'" fill="#eff0f1" text-anchor="middle" font-size="13" font-weight="750">'.
                $this->dwEsc($this->dwFmt($b['temp'],0)).'<tspan font-size="9" fill="#aeb5be">°</tspan></text>';
        }
        $rain=$b['rain'];
        if (is_numeric($rain) && $rain>0.0) {
            $barHeight=max(2,round((float)$rain/$rainMax*23,1));
            $svg.='<rect data-dwd-point-key="'.$b['start'].'" class="dwx-rain-bar" x="'.($x-10).'" y="'.($rainBaseline-$barHeight).'" width="20" height="'.$barHeight.'" rx="2" fill="url(#dwx-hour-rain)">' .
                '<title>'.$this->dwEsc('Regen '.date('H:i',$b['start']).'–'.date('H:i',$b['end']).': '.$this->dwFmt($rain,1).' mm').'</title></rect>';
        }
        $rainText=$rain===null ? '–' : $this->dwFmt($rain,1);
        $svg.='<text class="dwx-rain-value" data-dwd-point-key="'.$b['start'].'" x="'.$x.'" y="145" text-anchor="middle" fill="'.($rain!==null && $rain>0?'#9dcbed':'#7d91a3').'" font-size="13" font-weight="700">' .
            '<title>'.$this->dwEsc('Regen '.date('H:i',$b['start']).'–'.date('H:i',$b['end']).': '.$rainText.' mm').'</title>' .
            $this->dwEsc($rainText).($rain===null?'':'<tspan fill="#8596a6" font-size="9" font-weight="400"> mm</tspan>').'</text>';
    }
    return $svg.'</svg>';
}

/** Nachtvarianten nur fuer die 24h-Kachel; Tages-Icons bleiben identisch. */
private function dwHourlyWeatherIcon(?string $description, int $midpoint): string
{
    if ($description === null) return '<span class="dwx-week-missing" title="Wetterstatus nicht verfügbar">–</span>';
    $nightStates=['Heiter','Leicht bewölkt','Bewölkt','Wechselhaft'];
    if (!in_array($description,$nightStates,true)) return $this->dwWeekIcon($description);
    $latitude=(float)$this->setting('DW_LAT');
    $longitude=(float)$this->setting('DW_LON');
    // DWD-Standortkoordinaten, kein angenommener Sommer-/Winter-Uhrzeitbereich.
    if ($latitude===0.0 && $longitude===0.0) return $this->dwWeekIcon($description);
    $sunInfo=date_sun_info($midpoint,$latitude,$longitude);
    $rise=$sunInfo['sunrise'] ?? false;
    $set=$sunInfo['sunset'] ?? false;
    if (!is_int($rise) || !is_int($set) || ($midpoint >= $rise && $midpoint < $set)) {
        return $this->dwWeekIcon($description);
    }
    $moon='<path d="M17.8 2.8A8 8 0 1 0 22 17.7a7.7 7.7 0 0 1-4.2-14.9Z" ' .
        'fill="#e8c47b" stroke="none"/>' .
        '<path d="M3.5 3.8v2.7M2.1 5.15h2.8" stroke="#e8c47b" stroke-width="1.1"/>';
    if ($description==='Heiter') {
        $shape=$moon;
    } else {
        $cloud='<path d="M6 19h12a4 4 0 0 0 0-8 6 6 0 0 0-11.6 1.3A3.5 3.5 0 0 0 6 19Z"/>';
        $front=$description==='Bewölkt'
            ? '<g transform="translate(-1 0) scale(1.02)">'.$cloud.'</g>'
            : '<g transform="translate(3.5 2) scale(.82)">'.$cloud.'</g>';
        static $maskID=0;$maskID++;
        $id='dwx-night-mask-'.$this->InstanceID.'-'.$maskID;
        $shape='<defs><mask id="'.$id.'" maskUnits="userSpaceOnUse"><rect width="26" height="28" fill="#fff"/>' .
            '<g fill="#000" stroke="#000" stroke-width="2">'.$front.'</g></mask></defs>' .
            '<g mask="url(#'.$id.')">'.$moon.'</g><g fill="none" stroke="#b8c6d1" stroke-width="1.6">'.$front.'</g>';
    }
    $label=($description==='Heiter'?'Klare Nacht':'Nachts: '.$description);
    return '<span class="dwx-week-icon is-night" role="img" aria-label="'.$this->dwEsc($label).'" ' .
        'title="'.$this->dwEsc($label).'">' .
        '<svg viewBox="0 0 26 28" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" ' .
        'focusable="false">'.$shape.'</svg></span>';
}

private function dwHourlyCompactView(array $blocks): string
{
    if (!$blocks) return '<div class="dwx-errorbox">Keine Wetter-Zeitfenster vorhanden.</div>';
    $html='<div class="dwx-hours-section"><div class="dwx-hours-sectionhead"><h3>Temperatur &amp; Niederschlag</h3>' .
        '<span>'.count($blocks).' Zeitfenster · Rest heute + morgen bis 00:00 Uhr</span></div>' .
        '<div class="dwx-hours-scroll" role="region" tabindex="0" aria-label="Rest heute und morgen, zeitlich scrollbar">' .
        '<div class="dwx-hours-canvas">'.$this->dwHourlyCompactSvg($blocks).'<div class="dwx-hours-grid" style="grid-template-columns:repeat('.count($blocks).',92px)">';
    $days=['So','Mo','Di','Mi','Do','Fr','Sa'];
    foreach($blocks as $i=>$b) {
        $dayLabel=$days[(int)date('w',$b['start'])].' '.date('d.m.',$b['start']);
        $time=date('H:i',$b['start']); // Ausschliesslich Beginn des Zeitfensters
        $icon=$this->dwHourlyWeatherIcon($b['description'], (int)(($b['start']+$b['end'])/2));
        $dir=$this->dwWeekWindDirection(is_numeric($b['wind_dir'])?(float)$b['wind_dir']:null);
        $dayChange=$i>0 && date('Y-m-d',$b['start'])!==date('Y-m-d',$blocks[$i-1]['start']);
        $html.='<div class="dwx-hours-slot'.($dayChange?' day-change':'').'">' .
            '<div class="dwx-hours-time" title="'.$this->dwEsc(date('H:i',$b['active_from']).'–'.date('H:i',$b['end'])).'">'.$this->dwEsc($time).'<small>'.$this->dwEsc($dayLabel).'</small></div>' .
            '<div class="dwx-hours-icon">'.$icon.'</div>' .
            '<div class="dwx-hours-metric blue" title="Hoechste stündliche Regenwahrscheinlichkeit im 2-h-Fenster">' .
                '<strong>'.$this->dwFmt($b['prob'],0).'</strong><small>%</small></div>' .
            '<div class="dwx-hours-metric gold" title="Sonnenscheindauer im 2-h-Fenster">' .
                '<span class="hint">☀</span><strong>'.$this->dwFmt($b['sun']===null?null:$b['sun']/3600,1).'</strong><small>h</small></div>' .
            '<div class="dwx-hours-metric" title="Hoechste Windgeschwindigkeit im 2-h-Fenster">' .
                '<strong>'.$this->dwFmt($b['wind'],0).'</strong><small>km/h</small>' .
                ($dir!==''?'<span class="dwx-hours-dir">'.$this->dwEsc($dir).'</span>':'').'</div>' .
            '<div class="dwx-hours-metric dwx-hours-solar" title="Mittlere horizontale Globalstrahlung im 2-h-Fenster">' .
                '<span class="hint">GHI</span><strong>'.$this->dwFmt($b['ghi'],0).'</strong><small>W/m²</small></div>' .
            '</div>';
    }
    return $html.'</div></div></div>' .
        '<div class="dwx-hours-legend">' .
        '<span><i class="dwx-hours-swatch temp"></i><b>Gold</b> = Temperatur °C</span>' .
        '<span><i class="dwx-hours-swatch"></i><b>Blau</b> = Regen / Regenrisiko</span>' .
        '<span><i class="dwx-hours-swatch sun"></i>Sonne (h)</span>' .
        '<span>Wind (km/h + Richtung)</span><span>GHI (W/m²)</span></div>' .
        '<div class="dwx-hours-mobilecue">← Für weitere Stunden seitlich wischen →</div></div>';
}

private function dwHourlyHtml(array $joined, array $warnings, bool $warnOK, int $warnStamp,
    string $stationName, string $stationId, int $forecastStamp, string $forecastError,
    array $sourceInfo, string $warnHook = '', string $warnToken = '', bool $hookReady = false, int $widgetId = 0): string
{
    // Kompakte Stundenleiste aus MOSMIX. Modelldetails separat in der Vergleichskachel.
    $mos=$this->dwMiniSummary(array_slice($joined,1,24),'mos');
    $blocks=$this->dwHourlyCompactBlocks($joined);
    $nextTemp=$this->dwIndexValue($joined[1]['mos'] ?? null,'temp');
    $headerIcon=$this->dwWeatherSvg('Leicht bewölkt')['svg'];
    $html=$this->dwCSS().'<section class="dwx dwx-hourly" aria-label="24-Stunden-Wettervorhersage '.$this->dwEsc($this->setting('DW_ORT')).'">' .
        '<header class="dwx-hours-header"><div class="dwx-hours-titlebox">' .
        '<span class="dwx-hours-emblem">'.$headerIcon.'</span><div><h2>24-Stunden-Vorhersage</h2>' .
        '<div class="dwx-hours-sub">'.$this->dwEsc($this->setting('DW_ORT')).' · DWD MOSMIX_L · Stundenübersicht</div>' .
        '</div></div><div class="dwx-hours-headright"><div class="dwx-hours-range">Rest heute + morgen bis 00:00 Uhr</div>' .
        self::OUTDOOR_BEGIN . $this->dwOutdoorTemperatureHtml() . self::OUTDOOR_END . '</div></header>' .
        $this->dwDatedNotice($forecastError,$forecastStamp,'MOSMIX');
    $extrema = $this->dwHourlyDailyExtrema($joined);
    $html .= '<div class="dwx-hours-extremes" aria-label="Temperatur-Maxima und -Minima mit Uhrzeit heute und morgen">' .
        '<div class="dwx-hours-daygroup"><div class="dwx-hours-dayhead"><strong>Heute</strong><small>Rest des Tages</small></div><div class="dwx-hours-dayvalues">' .
        $this->dwHourlyExtremeCard('Heute · Rest', 'Höchsttemperatur', $extrema['today']['max'], $extrema['today']['max_ts']) .
        $this->dwHourlyExtremeCard('Heute · Rest', 'Tiefsttemperatur', $extrema['today']['min'], $extrema['today']['min_ts'], true) .
        '</div></div><div class="dwx-hours-daygroup"><div class="dwx-hours-dayhead"><strong>Morgen</strong><small>Ganzer Tag</small></div><div class="dwx-hours-dayvalues">' .
        $this->dwHourlyExtremeCard('Morgen', 'Höchsttemperatur', $extrema['tomorrow']['max'], $extrema['tomorrow']['max_ts']) .
        $this->dwHourlyExtremeCard('Morgen', 'Tiefsttemperatur', $extrema['tomorrow']['min'], $extrema['tomorrow']['min_ts'], true) .
        '</div></div></div>';
    // Die vier 24h-Kennzahlen aus V1.1.8 bleiben in der Hauptansicht sichtbar,
    // zusätzlich zu den Max-/Min-Werten aus V1.1.9. Details sind kein Ersatz.
    $html.='<div class="dwx-hours-summarylabel">Weitere Wetterwerte · nächste 24 Stunden</div>' .
        '<div class="dwx-hours-kpis" aria-label="Wetterkennzahlen der nächsten 24 Stunden">' .
        '<div class="dwx-hour-kpi"><label>🌡️ Nächste volle Stunde</label><strong>'.$this->dwFmt($nextTemp,1).' <small>°C</small></strong></div>' .
        '<div class="dwx-hour-kpi"><label>🌧️ Regen nächste 24 h</label><strong class="dwx-hour-accent-blue">'.$this->dwFmt($mos['rain'],1).' <small>mm</small></strong></div>' .
        '<div class="dwx-hour-kpi"><label>☀️ Sonne nächste 24 h</label><strong class="dwx-hour-accent-gold">'.$this->dwFmt($mos['sun'],1).' <small>h</small></strong></div>' .
        '<div class="dwx-hour-kpi"><label>⚡ Globalstrahlung nächste 24 h</label><strong>'.$this->dwFmt($mos['ghi_kwhm2'],2).' <small>kWh/m²</small></strong></div>' .
        '</div>';
    $html.=$this->dwHourlyCompactView($blocks);
    $html.='<div class="dwx-hours-footer">' .
        $this->dwForecastWarningButton($warnings,$warnOK,$warnStamp,$warnHook,$warnToken,'dwx_warn24_'.$widgetId,$hookReady) .
        '<span class="dwx-hours-source">DWD · Punkt '.$this->dwEsc($stationId).' · '.($forecastStamp?date('H:i',$forecastStamp):'–').' Uhr</span></div>';
    return $html . $this->dwFooter($stationName,$stationId,$forecastStamp,$warnStamp,$warnOK) . '</section>';
}

private function dwPvToday(int $time, int $offset=0): int
{
    return strtotime(date('Y-m-d 00:00:00',$time).' +'.$offset.' day');
}


private function dwPvHtml(array $pvRows, array $joined, array $warn, bool $warnOK, int $warnStamp,
    string $stationName, string $stationId, int $forecastStamp, array $info, ?array $powerData = null): string
{
    // Die bisherige Prognose-/Modellberechnung bleibt unveraendert. Nur die Anzeige wird neu gruppiert.
    $start = (int)($pvRows[0]['ts'] ?? (int)(ceil(time()/3600)*3600));
    $tomorrow = strtotime('tomorrow 00:00:00');
    $dayAfter = strtotime('tomorrow 00:00:00 +1 day');
    $energy24 = $this->dwSumFuture($pvRows, 'pv_kwh', $start, $start+86400);
    $todayRest = $this->dwSumFuture($pvRows, 'pv_kwh', $start, $tomorrow);
    $tomorrowEnergy = $this->dwSumFuture($pvRows, 'pv_kwh', $tomorrow, $dayAfter);
    $energy7 = $this->dwSumFuture($pvRows, 'pv_kwh', $start, $start+7*86400);
    $nextPV = $pvRows[0]['pv_kwh'] ?? null;
    $nextGTI = $pvRows[0]['gti_wm2'] ?? null;

    // Die Tagesgrafik zeigt wie zuvor sieben Kalendertage, heute nur die restlichen Stunden.
    // Die Kennzahl "168 Stunden" ist davon absichtlich getrennt.
    $days = [];
    $maxDaily = 0.0;
    $week = ['So','Mo','Di','Mi','Do','Fr','Sa'];
    for ($i=0; $i<7; $i++) {
        $t = $this->dwPvToday(time(), $i);
        $from = max($start, $t);
        $next = $this->dwPvToday(time(), $i+1);
        $total = $this->dwSumFuture($pvRows, 'pv_kwh', $from, $next);
        $icon = $this->dwSumFuture($pvRows, 'pv_icon_kwh', $from, $next);
        $ecmwf = $this->dwSumFuture($pvRows, 'pv_ecmwf_kwh', $from, $next);
        if ($total !== null) $maxDaily = max($maxDaily, $total);
        $days[] = [
            'label' => $i===0 ? 'Heute' : $week[(int)date('w', $t)],
            'date' => date('d.m.', $t),
            'total' => $total, 'icon' => $icon, 'ecmwf' => $ecmwf,
        ];
    }

    $iconFresh = (bool)($info['icon']['fresh'] ?? false);
    $ecmwfFresh = (bool)($info['ecmwf']['fresh'] ?? false);
    $cachedAfterError = (bool)($info['icon']['cached_after_error'] ?? false) ||
                        (bool)($info['ecmwf']['cached_after_error'] ?? false);
    $modelReady = $iconFresh || $ecmwfFresh;
    $ready = $modelReady && $energy24 !== null;
    $badgeText = !$modelReady ? 'Solarprognose nicht verfügbar' :
        (!$ready ? 'Solarprognose unvollständig' :
        ($cachedAfterError ? 'Solarprognose · Cache nach Abruffehler' : 'Solarprognose verfügbar'));
    $badgeClass = !$ready ? ' is-missing' : ($cachedAfterError ? ' is-cache' : ' is-ready');
    $sunIcon = '<svg viewBox="0 0 24 24" width="23" height="23" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">' .
        '<circle cx="12" cy="12" r="3.5"/><path d="M12 1.8v2.3M12 19.9v2.3M1.8 12h2.3M19.9 12h2.3M4.8 4.8l1.6 1.6M17.6 17.6l1.6 1.6M19.2 4.8l-1.6 1.6M6.4 17.6l-1.6 1.6"/></svg>';
    $html = $this->dwCSS() . '<section class="dwx dwx-pvf" aria-label="PV-Ertragsprognose">' .
        '<header class="dwx-pvf-head"><div class="dwx-pvf-brand"><span class="dwx-pvf-icon">'.$sunIcon.'</span>' .
        '<div><h2>PV-Prognose · Ertrag &amp; Leistung</h2><div class="dwx-pvf-sub">' . $this->dwEsc($this->setting('DW_ORT')) .
        ' · ICON-D2 / ECMWF · geneigte Modulfläche (GTI)</div></div></div>' .
        '<div class="dwx-pvf-headside"><span class="dwx-pvf-params">'.$this->dwPvSpecs(true).'</span>' .
        '<span class="dwx-pvf-badge'.$badgeClass.'">'.$this->dwEsc($badgeText).'</span></div></header>';

    if (!$modelReady) {
        $html .= '<div class="dwx-errorbox">Noch keine aktuellen ICON-/ECMWF-Solarwerte vorhanden. ' .
            'PV-Ertrag kann nicht seriös geschätzt werden. Prüfe den Modellabruf bzw. die Open-Meteo-Lizenz.</div>';
    } elseif (!$ready) {
        $html .= '<div class="dwx-errorbox">Die Vorhersage für die nächsten 24 Stunden ist unvollständig. ' .
            'Es wird ausdrücklich kein Ersatzwert für fehlende Stunden angezeigt.</div>';
    }

    // Alle sechs bisherigen Hauptkennzahlen bleiben sichtbar, aber in einem ruhigeren Layout.
    $html .= '<section class="dwx-pvf-metrics" aria-label="PV-Kennzahlen">' .
        '<div class="dwx-pvf-hero"><span class="dwx-pvf-caption">Ertrag · nächste 24 Stunden</span>' .
        '<strong>'.$this->dwFmt($energy24,1).' <small>kWh</small></strong>' .
        '<span class="dwx-pvf-hint">Erwartete PV-Erzeugung</span></div>' .
        '<div class="dwx-pvf-trio">' .
        '<div class="dwx-pvf-mini"><span>Heute noch</span><strong>'.$this->dwFmt($todayRest,1).' <small>kWh</small></strong></div>' .
        '<div class="dwx-pvf-mini"><span>Morgen</span><strong>'.$this->dwFmt($tomorrowEnergy,1).' <small>kWh</small></strong></div>' .
        '<div class="dwx-pvf-mini"><span>Nächste 168 h</span><strong>'.$this->dwFmt($energy7,1).' <small>kWh</small></strong></div>' .
        '</div></section>' .
        '<div class="dwx-pvf-facts" aria-label="Werte für die kommende Stunde">' .
        '<div><span>Ø PV-Leistung · nächste Stunde*</span><strong>'.$this->dwFmt($nextPV,2).' <small>kW</small></strong></div>' .
        '<div><span>Einstrahlung Modulfläche · nächste Stunde*</span><strong>'.$this->dwFmt($nextGTI,0).' <small>W/m²</small></strong></div>' .
        '</div>';
    // One PV tile for both energy and hourly power. The same hourly data are
    // still published separately as numeric automation variables and JSON.
    if ($powerData !== null) {
        $html .= $this->dwPVIntegratedPowerHtml($powerData);
    }
    if ($energy24 !== null && $energy7 === null) {
        $html .= '<div class="dwx-notice">Für 7 Tage fehlen Modellstunden (z. B. ECMWF nicht verfügbar). Die 7-Tage-Summe wird bewusst nicht als 0 angezeigt.</div>';
    }

    $html .= '<section class="dwx-pvf-days" aria-label="PV-Ertrag nach Kalendertagen">' .
        '<div class="dwx-pvf-sectionhead"><h3>Ertrag nach Tagen</h3><span>Heute ab jetzt · Werte in kWh</span></div>' .
        '<div class="dwx-pvf-scroll"><div class="dwx-pvf-bars">';
    foreach ($days as $day) {
        $total = $day['total'];
        $height = $total===null ? 0 : ($maxDaily>0 ? round(max(0, $total)/$maxDaily*100,1) : 0);
        $caption = $day['label'].' '.$day['date'].' · Prognose '.$this->dwFmt($total,1).' kWh' .
            ' · ICON-D2 '.$this->dwFmt($day['icon'],1).' kWh · ECMWF '.$this->dwFmt($day['ecmwf'],1).' kWh';
        $html .= '<div data-dwd-point-key="'.$this->dwEsc($day['label'].' '.$day['date']).'" class="dwx-pvf-day'.($total===null?' is-missing':'').($day['label']==='Heute'?' is-today':'').'" title="'.$this->dwEsc($caption).'">' .
            '<div class="dwx-pvf-dayvalue">'.$this->dwFmt($total,1).' <small>kWh</small></div>' .
            '<div class="dwx-pvf-plot"><div class="dwx-pvf-gridline"></div>' .
            '<div class="dwx-pvf-bar" style="height:'.$height.'%"></div></div>' .
            '<div class="dwx-pvf-dayname">'.$this->dwEsc($day['label']).'</div><div class="dwx-pvf-date">'.$this->dwEsc($day['date']).'</div></div>';
    }
    $html .= '</div></div><p class="dwx-pvf-daynote">Die Grafik zeigt sieben Kalendertage; heute nur die verbleibenden Prognosestunden. ' .
        'Unvollständige Modellabdeckung wird als „–“ angezeigt.</p></section>';

    // Alle Informationen der bisherigen Kachel bleiben per nativen Details erhalten.
    $html .= '<details class="dwx-pvf-details"><summary>ICON-D2 / ECMWF · Tageswerte im Detail <span aria-hidden="true">⌄</span></summary>' .
        '<div class="dwx-pvf-tablewrap"><table class="dwx-pvf-table"><thead><tr><th>Tag</th><th>PV-Prognose</th><th>ICON-D2</th><th>ECMWF</th></tr></thead><tbody>';
    foreach ($days as $day) {
        $html .= '<tr><th>'.$this->dwEsc($day['label'].' '.$day['date']).'</th>' .
            '<td>'.$this->dwFmt($day['total'],1).' kWh</td>' .
            '<td>'.$this->dwFmt($day['icon'],1).' kWh</td>' .
            '<td>'.$this->dwFmt($day['ecmwf'],1).' kWh</td></tr>';
    }
    $html .= '</tbody></table></div></details>' .
        '<details class="dwx-pvf-details"><summary>Globalstrahlung, Anlagenparameter & Berechnung <span aria-hidden="true">⌄</span></summary>' .
        '<div class="dwx-pvf-detailinner">' .
        $this->dwChartBlock($joined,'ghi','Globalstrahlung – nächste 24 h','W/m² horizontal · MOSMIX / ICON / ECMWF') .
        '<p class="dwx-pvf-method"><strong>PV-Anlagenparameter:</strong> '.$this->dwPvSpecs().'</p>' .
        '<p class="dwx-pvf-method">* Momentanleistung als Mittelwert der kommenden Prognosestunde aus einem ' .
        '1-Stunden-Energieintervall angenähert. Modell: kWp × geneigte Strahlung / 1000 × PR. ' .
        'Keine Berücksichtigung von Verschattung, Schnee, Batterieladung oder individueller Wechselrichter-Begrenzung. ' .
        'Nicht als garantierter Ertrag oder Netz-Einspeiseprognose verwenden.</p>' .
        '</div></details>';
    return $html . $this->dwFooter($stationName,$stationId,$forecastStamp,$warnStamp,$warnOK,true) . '</section>';
}


/**
 * Visible power preview inside the energy forecast. Extra KPIs and the full
 * 24-hour model table stay available through a native details section.
 * This is presentation only: no changes to data sources, PV learning or
 * automation validity checks.
 */
private function dwPVIntegratedPowerHtml(array $data): string
{
    $series = $data['series'] ?? [];
    $summary = $data['summary'] ?? [];
    $reading = $data['reading'] ?? [];
    $quality = $data['quality'] ?? [];
    $info = $data['info'] ?? [];
    $factor = (float)($data['factor'] ?? 1.0);
    $full = array_slice($series, 1, 24);
    $code = (int)($quality['code'] ?? 0);
    $powerOK = $code > 0 && (bool)($summary['valid'] ?? false);
    $status = $code === 1 ? 'Daten aktuell' : ($code === 2 ? 'Cache / Ersatzmodell' : 'Keine Automationsfreigabe');
    $statusClass = $code === 1 ? ' is-ok' : ($code === 2 ? ' is-cache' : ' is-invalid');
    $fmt = fn(mixed $v, int $digits): string => $this->dwFmt($powerOK ? $v : null, $digits);
    $actualW = isset($reading['power']) && is_numeric($reading['power'])
        ? round((float)$reading['power'] * 1000) : null;
    $html = '<section class="dwx-pvcp" aria-label="PV-Leistungsprognose 24 Stunden">' .
        '<div class="dwx-pvf-sectionhead dwx-pvcp-heading"><h3>PV-Leistung · nächste 24 Stunden</h3>' .
        '<span class="dwx-pvcp-quality'.$statusClass.'">'.$this->dwEsc($status).'</span></div>' .
        '<div class="dwx-pvcp-metrics">' .
        '<div class="dwx-pvcp-metric"><span>Leistung live (Messung)</span><strong>'.'<span data-dwd-live="power_w" data-dwd-digits="0">'.$this->dwFmt($actualW,0).'</span> <small>W</small></strong></div>' .
        '<div class="dwx-pvcp-metric"><span>Aktuelle Stunde (Ø Prognose)</span><strong>'.$fmt($summary['current_hour_mean_w'] ?? null,0).' <small>W</small></strong></div>' .
        '<div class="dwx-pvcp-metric"><span>Nächste volle Stunde (Ø)</span><strong>'.$fmt($summary['next_full_hour_mean_w'] ?? null,0).' <small>W</small></strong></div>' .
        '<div class="dwx-pvcp-metric"><span>Maximum nächste 24 h (Ø)</span><strong>'.$fmt($summary['peak_full_hours_w'] ?? null,0).' <small>W</small></strong></div>' .
        '</div>';
    if (!$powerOK) {
        $html .= '<div class="dwx-errorbox">Stündliche PV-Leistungsprognose nicht vollständig oder nicht aktuell. ' .
            'Automationen nicht freigegeben; die Messung oben ist davon unabhängig.</div>';
    } elseif ($code === 2) {
        $html .= '<div class="dwx-notice">Prognose nutzbar, aber eingeschränkte Datenqualität: ' .
            $this->dwEsc((string)($quality['details'] ?? 'Cache / Ersatzmodell')).'.</div>';
    }
    $html .= '<div class="dwx-pvcp-chart">' .
        '<div class="dwx-chart-head"><h3>Erwartete Leistung im Tagesverlauf</h3><span>24 volle Stunden · Watt im Stundenmittel</span></div>' .
        '<div class="dwx-chart-scroll">' .
        ($powerOK ? $this->dwPVPowerSvg($full) :
            '<div class="dwx-muted">Keine gültige Leistungsreihe vorhanden.</div>') .
        '</div><div class="dwx-legend"><span><i style="background:#eabb62"></i>Prognose</span>' .
        '<span><i style="background:#56d6b5"></i>ICON-D2</span>' .
        '<span><i style="background:#87abfa"></i>ECMWF IFS</span></div></div>';
    $html .= '<details class="dwx-pvf-details"><summary>Stundenwerte, Kurzfrist-Ertrag &amp; Automationsstatus ' .
        '<span aria-hidden="true">⌄</span></summary><div class="dwx-pvf-detailinner">' .
        '<div class="dwx-pvcp-metrics dwx-pvcp-secondary">' .
        '<div class="dwx-pvcp-metric"><span>Ertrag nächste 3 h ab jetzt</span><strong>'.$fmt($summary['rolling_3h_kwh'] ?? null,2).' <small>kWh</small></strong></div>' .
        '<div class="dwx-pvcp-metric"><span>Ertrag nächste 6 h ab jetzt</span><strong>'.$fmt($summary['rolling_6h_kwh'] ?? null,2).' <small>kWh</small></strong></div>' .
        '<div class="dwx-pvcp-metric"><span>Ertrag nächste 24 h ab jetzt</span><strong>'.$fmt($summary['rolling_24h_kwh'] ?? null,2).' <small>kWh</small></strong></div>' .
        '<div class="dwx-pvcp-metric"><span>PV-Lernfaktor</span><strong>'.$this->dwFmt($factor,3).' <small>×</small></strong></div></div>' .
        '<p class="dwx-pvf-method">Automationsqualität: '.(int)$code.' (0 = gesperrt, 1 = normal, 2 = eingeschränkt). ' .
        'Vollständige Stunden: '.(int)($summary['full_hours_available'] ?? 0).'/24. ' .
        'Bei fehlender Freigabe immer <code>DWD_PV_LEISTUNG_24H_VALID</code> prüfen; ' .
        'Nullwerte in Automationsvariablen können auch ungültige Daten bedeuten.</p>' .
        '<div class="dwx-hourtable"><table><thead><tr><th>Zeitraum</th><th>Prognose</th><th>ICON-D2</th><th>ECMWF</th><th>Quelle</th></tr></thead><tbody>';
    foreach ($full as $row) {
        $label = date('D d.m. H:i', (int)$row['start_ts']).'–'.date('H:i', (int)$row['end_ts']);
        $label = str_replace(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'],
            ['Mo','Di','Mi','Do','Fr','Sa','So'], $label);
        $forecast = $powerOK ? ($row['forecast_power_w'] ?? null) : null;
        $icon = $powerOK ? ($row['icon_power_w'] ?? null) : null;
        $ecmwf = $powerOK ? ($row['ecmwf_power_w'] ?? null) : null;
        $html .= '<tr><td>'.$this->dwEsc($label).'</td>' .
            '<td class="dwx-solar">'.$this->dwFmt($forecast,0).' W</td>' .
            '<td>'.$this->dwFmt($icon,0).' W</td>' .
            '<td>'.$this->dwFmt($ecmwf,0).' W</td>' .
            '<td class="dwx-source">'.$this->dwEsc((string)($row['source'] ?? 'keine Daten')).'</td></tr>';
    }
    $modelStamp = max((int)($info['icon']['ts'] ?? 0),(int)($info['ecmwf']['ts'] ?? 0));
    $html .= '</tbody></table></div>' .
        '<p class="dwx-pvf-method">Watt = prognostiziertes Stundenmittel; nicht gleich Ladeüberschuss. ' .
        'Die laufende Stunde ist oben separat. 3/6/24-h-Energie ab jetzt ist anteilig berechnet, ' .
        'und die Tages-/7-Tage-Ertragsprognose verwendet Kalendergrenzen. ' .
        'Berechnung: GTI × '.$this->dwFmt($this->setting('DW_PV_KWP'),1).' kWp × PR ' .
        $this->dwFmt($this->setting('DW_PV_PR')*100,0).' % × Lernfaktor '.$this->dwFmt($factor,3) .
        ($this->setting('DW_PV_AC_LIMIT_W')>0
            ? ' · AC-Limit '.$this->dwFmt($this->setting('DW_PV_AC_LIMIT_W'),0).' W' : '') .
        '. Keine berücksichtigte Verschattung, Schneelast, Hauslast oder Batterieladung. ' .
        'Stand Modellabruf: '.($modelStamp ? date('d.m. H:i',$modelStamp).' Uhr' : 'unbekannt').'.</p>' .
        '</div></details></section>';
    return $html;
}

private function dwCompareHtml(array $joined, array $pvRows, array $warnings, bool $warnOK, int $warnStamp,
    string $stationName, string $stationId, int $forecastStamp, array $info, array $cmp,
    string $hook, string $token, bool $hookReady, int $scriptId): string
{
    // Same forecast/source-quality logic as before. Only the HTML is redesigned.
    $refresh = $hookReady
        ? $this->dwHookForm('refresh', 'Wetterdaten jetzt abrufen', $hook, $token,
            'dwx_manual_' . $scriptId, 'dwx-refresh', true)
        : '<span class="dwx-mc-unavailable">Manueller Abruf nicht verf&uuml;gbar. WebHook Control pr&uuml;fen.</span>';
    $models = [
        'mos' => ['name'=>'DWD MOSMIX_L', 'tag'=>'DWD',
            'caption'=>'Statistisch optimierte Standortprognose'],
        'icon' => ['name'=>'ICON-D2', 'tag'=>'DWD',
            'caption'=>'Hochaufl&ouml;sendes Kurzfristmodell, ca. 2 km, bis 48 h'],
        'ecmwf' => ['name'=>'ECMWF IFS', 'tag'=>'ECMWF',
            'caption'=>'Gro&szlig;r&auml;umiges Modell, ca. 9 km, bis 15 Tage'],
    ];
    $isComparable = !empty($info['icon']['fresh']) && !empty($info['ecmwf']['fresh']) &&
        (int)($cmp['measurements'] ?? 0) >= 2;
    $agree = $isComparable ? (string)($cmp['label'] ?? 'Nicht bewertbar') : 'Nicht bewertbar';
    $stateLabel = [
        'downloaded'=>'Neu geladen', 'cached'=>'Cache g&uuml;ltig',
        'cached_after_failure'=>'Cache nach Fehler', 'expired'=>'Veraltet',
        'unavailable'=>'Keine Daten', 'disabled'=>'Deaktiviert'
    ];
    $place = $this->dwEsc(trim((string)$this->setting('DW_ORT')));
    $html = $this->dwCSS() . '<section class="dwx dwx-mcv2" aria-label="Wettermodelle im Vergleich">' .
        '<header class="dwx-mc-header"><div class="dwx-mc-brand">' .
        '<div class="dwx-mc-emblem" aria-hidden="true"><svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 23l7-7 6 4 6-10 7 3"/><path d="M3 12l7 3 6-8 6 4 7-5"/></svg></div>' .
        '<div class="dwx-mc-brandtext"><h2>Wettermodelle im Vergleich</h2>' .
        '<p>'.$place.' <span aria-hidden="true">&middot;</span> n&auml;chste 24 Stunden</p></div></div>' .
        '<div class="dwx-mc-controls">'.$refresh.'</div></header>';

    $agreementClass = !$isComparable ? 'is-unknown' :
        (str_contains($agree, 'Hohe') ? 'is-high' :
        (str_contains($agree, 'Mittlere') ? 'is-medium' : 'is-low'));
    $html .= '<section class="dwx-mc-overview" aria-label="Abweichungen der Wettermodelle">' .
        '<div class="dwx-mc-agreement '.$agreementClass.'">' .
        '<span class="dwx-mc-eyebrow">ICON-D2 <span aria-hidden="true">&harr;</span> ECMWF</span>' .
        '<strong>'.$this->dwEsc($agree).'</strong>' .
        '<span class="dwx-mc-hint">Modell&uuml;bereinstimmung, keine Vorhersagegenauigkeit</span></div>' .
        '<div class="dwx-mc-differences">';
    foreach ([
        ['label'=>'Temperaturdifferenz', 'short'=>'Temp.-Diff.', 'key'=>'temp_mae_c', 'digits'=>1, 'unit'=>'&deg;C'],
        ['label'=>'Niederschlagsdifferenz', 'short'=>'Regen-Diff.', 'key'=>'rain_diff_mm', 'digits'=>1, 'unit'=>'mm'],
        ['label'=>'PV-Ertragsdifferenz', 'short'=>'PV-Diff.', 'key'=>'pv_diff_kwh', 'digits'=>1, 'unit'=>'kWh']
    ] as $datum) {
        $value = $isComparable ? ($cmp[$datum['key']] ?? null) : null;
        $html .= '<div class="dwx-mc-difference"><span aria-label="'.$datum['label'].'">' .
            '<span class="dwx-mc-diff-full" aria-hidden="true">'.$datum['label'].'</span>' .
            '<span class="dwx-mc-diff-short" aria-hidden="true">'.$datum['short'].'</span></span><strong>' .
            $this->dwFmt($value, $datum['digits']).' <small>'.$datum['unit'].'</small></strong></div>';
    }
    $html .= '</div></section>' .
        '<div class="dwx-mc-sectionheading"><h3>Prognosewerte je Modell</h3>' .
        '<span>24-Stunden-Vergleich &middot; Datenstand pro Quelle</span></div>' .
        '<section class="dwx-mc-sources" aria-label="Modellwerte">';

    foreach ($models as $code=>$model) {
        $summary = $this->dwMiniSummary($joined, $code);
        $status = is_array($info[$code] ?? null) ? $info[$code] : [];
        $state = (string)($status['state'] ?? 'unavailable');
        if (!isset($stateLabel[$state])) $state = 'unavailable';
        $fresh = (bool)($status['fresh'] ?? false);
        $age = $status['age_min'] ?? null;
        $successfulAt = (int)($status['ts'] ?? 0);
        $lastAttempt = (int)($status['last_attempt_ts'] ?? 0);
        $sourceError = trim((string)($status['error'] ?? ''));
        $stampText = $successfulAt > 0 ? date('d.m. H:i', $successfulAt).' Uhr' : 'noch nie';
        $ageText = $age === null ? '' : ' &middot; '.$this->dwFmt($age,0).' min alt';
        $html .= '<article class="dwx-mc-source dwx-mc-state-'.$state.'" data-model="'.$code.'">' .
            '<div class="dwx-mc-sourcehead"><div><div class="dwx-mc-tag">'.$model['tag'].'</div>' .
            '<h4>'.$model['name'].'</h4></div><span class="dwx-mc-status">'.$stateLabel[$state].'</span></div>' .
            '<p class="dwx-mc-caption">'.$model['caption'].'</p>' .
            '<div class="dwx-mc-metrics"><div class="dwx-mc-primary"><span>Niederschlag</span><strong>' .
            $this->dwFmt($summary['rain'],1).' <small>mm / 24 h</small></strong></div>' .
            '<div class="dwx-mc-sourcefacts">';
        foreach ([
            ['name'=>'&Oslash; Temperatur', 'val'=>$summary['tempAvg'], 'unit'=>'&deg;C', 'digits'=>1],
            ['name'=>'Sonnenschein', 'val'=>$summary['sun'], 'unit'=>'h', 'digits'=>1],
            ['name'=>'Globalstrahlung', 'val'=>$summary['ghi_kwhm2'], 'unit'=>'kWh/m&sup2;', 'digits'=>2],
        ] as $fact) {
            $html .= '<div><span>'.$fact['name'].'</span><strong>'.$this->dwFmt($fact['val'],$fact['digits']) .
                ' <small>'.$fact['unit'].'</small></strong></div>';
        }
        $html .= '</div></div>' .
            '<div class="dwx-mc-sourcefoot"><span>Letzter Erfolg:</span> ' .
            $this->dwEsc($stampText).$ageText.'</div>';
        // Native details keep diagnostic information accessible without overwhelming the card.
        $html .= '<details class="dwx-mc-diagnostics"><summary>Datenstatus &amp; Hinweise <span aria-hidden="true">&#8964;</span></summary>' .
            '<div><strong>'.$this->dwEsc((string)($status['label'] ?? 'Status unbekannt')).'</strong>' .
            '<p>Letzter erfolgreicher Abruf: '.$this->dwEsc($stampText).'.</p>' .
            ($lastAttempt > 0 ? '<p>Letzter Abrufversuch: '.date('d.m. H:i',$lastAttempt).' Uhr &middot; ' .
                (($status['last_attempt_result'] ?? '') === 'ok' ? 'erfolgreich' : 'fehlgeschlagen').'.</p>' : '') .
            ($sourceError !== '' ? '<p class="dwx-mc-diagnostic-error">Fehler: '.$this->dwEsc($sourceError).'</p>' : '') .
            (!$fresh ? '<p>Dieser Datensatz ist derzeit nicht f&uuml;r Automationen freigegeben.</p>' : '') .
            '</div></details></article>';
    }
    $html .= '</section>';
    if (empty($info['mos']['fresh']) ||
        (!empty($info['icon']['state']) && $info['icon']['state'] !== 'disabled' && empty($info['icon']['fresh'])) ||
        (!empty($info['ecmwf']['state']) && $info['ecmwf']['state'] !== 'disabled' && empty($info['ecmwf']['fresh']))) {
        $html .= '<div class="dwx-mc-stale-note" role="status">' .
            '<strong>Einzelne Quellen sind nicht aktuell.</strong> Die Diagramme k&ouml;nnen gespeicherte ' .
            'Vorhersagen enthalten und sind kein Nachweis f&uuml;r aktuelle Automationsdaten. ' .
            'Der Status jeder Quelle steht direkt in ihrer Karte.</div>';
    }

    // Recolor only this tile; other charts and tile styles are not changed.
    $paletteFrom = ['#47d3b7','#88aaff'];
    $paletteTo = ['#e8c176','#98c5aa'];
    $temperatureChart = str_replace($paletteFrom,$paletteTo,$this->dwChartCompareSvg($joined, 'temp'));
    $rainChart = str_replace($paletteFrom,$paletteTo,$this->dwChartCompareSvg($joined, 'rain'));
    $html .= '<div class="dwx-mc-sectionheading dwx-mc-graphheading"><h3>Stundenverlauf</h3>' .
        '<span>Ausgew&auml;hlte Wettermodelle &middot; je Stunde</span></div>' .
        '<div class="dwx-mc-legend"><span><i style="background:#e1e4e9"></i>MOSMIX</span>' .
        '<span><i style="background:#e8c176"></i>ICON-D2</span>' .
        '<span><i style="background:#98c5aa"></i>ECMWF</span></div>' .
        '<div class="dwx-mc-charts">' .
        '<section class="dwx-mc-chart"><header><h4>Temperatur</h4><span>&deg;C &middot; Prognose</span></header>' .
        '<div class="dwx-mc-scroll">'.$temperatureChart.'</div></section>' .
        '<section class="dwx-mc-chart"><header><h4>Niederschlag</h4><span>mm je Stunde</span></header>' .
        '<div class="dwx-mc-scroll">'.$rainChart.'</div></section>' .
        '</div>' .
        '<details class="dwx-mc-method"><summary>Datenquellen &amp; Methodik <span aria-hidden="true">&#8964;</span></summary>' .
        '<div><p>Die &Uuml;bereinstimmung ist ein heuristischer Vergleich von ICON-D2 und ECMWF anhand von Temperatur, ' .
        'Niederschlagsmenge und gesch&auml;tztem PV-Ertrag. Sie sagt <strong>nicht</strong> aus, welches Modell zutrifft ' .
        'oder wie wahrscheinlich eine Vorhersage ist.</p><p>DWD MOSMIX_L ist statistisch optimiert und verarbeitet ' .
        'unter anderem ICON- und IFS-Ergebnisse; die drei Quellen sind daher nicht unabh&auml;ngig. ' .
        'Die angezeigten Modellwerte sind Vorhersagen, keine Messwerte. Fehlende Werte bleiben als Strich sichtbar.</p></div></details>';
    return $html.$this->dwFooter($stationName,$stationId,$forecastStamp,$warnStamp,$warnOK,true).'</section>';
}

private function dwWarningHtml(array $warnings, bool $warnOK, int $warnStamp): string
{
    // Eine einheitliche Ausgabe fuer die eigenstaendige Warnkachel, das
    // Hauptdashboard und die geschuetzte, nur lesende Warnungsansicht.
    // Ungepruefte oder abgelaufene Daten duerfen niemals Entwarnung ausloesen.
    $place = $this->dwEsc(trim((string)$this->setting('DW_ORT')));
    $region = $this->dwEsc(trim((string)$this->setting('DW_WARNGEBIET_NAME')));
    $fresh = $warnOK && $warnStamp > 0 && $warnStamp >= time() - 3600;
    $stamp = $warnStamp > 0 ? date('d.m.Y · H:i', $warnStamp) . ' Uhr' : 'noch kein erfolgreicher Abruf';
    $count = count($warnings);
    $levelNames = [1=>'Vorabinformation', 2=>'Wetterwarnung', 3=>'Markantes Wetter',
                   4=>'Unwetter', 5=>'Extremes Unwetter'];
    $highest = 0;
    foreach ($warnings as $warning) {
        $highest = max($highest, max(1, min(5, (int)($warning['level'] ?? 2))));
    }
    $icon = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4.7a2 2 0 0 1 2 0l8.3 14.1a1.8 1.8 0 0 1-1.55 2.7H4.25a1.8 1.8 0 0 1-1.55-2.7L11 4.7Z"/><path d="M12 9.2v5.8"/><path d="M12 18h.01"/></svg>';
    $html = $this->dwCSS() . '<section class="dwx dwx-warnings-v2" aria-label="DWD-Wetterwarnungen">' .
        '<header class="dwx-warnings-header"><div class="dwx-warnings-brand">' .
        '<span class="dwx-warnings-emblem">'.$icon.'</span><div class="dwx-warnings-heading">' .
        '<h2>DWD-Wetterwarnungen</h2><div class="dwx-warnings-location">'.$place.' <span aria-hidden="true">·</span> '.$region.'</div>' .
        '</div></div><div class="dwx-warnings-checked">DWD WarnWetter<br><span>Stand: '.$this->dwEsc($stamp).'</span></div></header>';

    if (!$fresh) {
        $html .= '<div class="dwx-warnings-state dwx-warnings-state-error" role="status">' .
            '<div class="dwx-warnings-state-icon" aria-hidden="true">!</div>' .
            '<div class="dwx-warnings-state-body"><div class="dwx-warnings-eyebrow">Datenstatus</div>' .
            '<strong>Warnstatus derzeit ungeprüft</strong><p>Der letzte erfolgreiche Abruf liegt außerhalb des gültigen Zeitfensters oder ist nicht vorhanden. ' .
            'Eine Entwarnung ist deshalb nicht möglich.</p></div><span class="dwx-warnings-status-chip">Nicht aktuell</span></div>';
    } elseif ($count === 0) {
        $html .= '<div class="dwx-warnings-state dwx-warnings-state-clear" role="status">' .
            '<div class="dwx-warnings-state-icon" aria-hidden="true">✓</div>' .
            '<div class="dwx-warnings-state-body"><div class="dwx-warnings-eyebrow">Aktuelle Warnlage</div>' .
            '<strong>Aktuell warnungsfrei</strong><p>Für '.$region.' liegen derzeit keine aktiven amtlichen DWD-Wetterwarnungen vor.</p></div>' .
            '<span class="dwx-warnings-status-chip">Geprüft</span></div>';
    } else {
        $label = $levelNames[$highest] ?? 'Wetterwarnung';
        $html .= '<div class="dwx-warnings-state dwx-warnings-state-active dwx-warn-level-'.$highest.'" role="status">' .
            '<div class="dwx-warnings-state-icon" aria-hidden="true">!</div>' .
            '<div class="dwx-warnings-state-body"><div class="dwx-warnings-eyebrow">Amtliche Warnlage</div>' .
            '<strong>'.$count.' Warnmeldung'.($count===1?'':'en').' für das Gebiet</strong>' .
            '<p>Höchste Warnstufe: '.$this->dwEsc($label).' · Alle Meldungen und Zeiträume unten</p></div>' .
            '<span class="dwx-warnings-status-chip">Stufe '.$highest.'</span></div>';
    }
    if ($count > 0) {
        $html .= '<div class="dwx-warnings-list-title"><span>'.($fresh ? 'Aktuelle Warnmeldungen' : 'Zuletzt gespeicherte Warnmeldungen (ungeprüft)').'</span>' .
            '<span class="dwx-warnings-list-count">'.$count.' Meldung'.($count===1?'':'en').'</span></div>' .
            '<div class="dwx-warnings-list">';
        foreach ($warnings as $i=>$warning) {
            $level = max(1, min(5, (int)($warning['level'] ?? 2)));
            $start = (int)($warning['start'] ?? 0);
            $end = (int)($warning['end'] ?? 0);
            $future = $start > time();
            $from = $start > 0 ? date('d.m. · H:i', $start).' Uhr' : 'offen';
            $until = $end > 0 ? date('d.m. · H:i', $end).' Uhr' : 'offen';
            $headline = trim((string)($warning['headline'] ?? ''));
            if ($headline === '') $headline = (string)($warning['event'] ?? 'Wetterwarnung');
            $event = trim((string)($warning['event'] ?? ''));
            $warningRegion = trim((string)($warning['regionName'] ?? ''));
            $description = trim((string)($warning['description'] ?? ''));
            $instruction = trim((string)($warning['instruction'] ?? ''));
            $hasDetails = $description !== '' || $instruction !== '';
            $html .= '<article class="dwx-warnings-entry dwx-warn-level-'.$level.'">' .
                '<div class="dwx-warnings-entry-top"><span class="dwx-warnings-level">' .
                $this->dwEsc($levelNames[$level]).' · Stufe '.$level.'</span>' .
                '<span class="dwx-warnings-phase">'.($future?'Beginnt später':($fresh?'Gültige Warnmeldung':'Nicht verifiziert')).'</span></div>' .
                '<h3>'.$this->dwEsc($headline).'</h3>' .
                '<div class="dwx-warnings-dates"><div><small>Beginn</small><strong>'.$this->dwEsc($from).'</strong></div>' .
                '<div><small>Ende</small><strong>'.$this->dwEsc($until).'</strong></div></div>';
            if ($event !== '' || $warningRegion !== '') {
                $html .= '<p class="dwx-warnings-entry-context">'.$this->dwEsc($event) .
                    ($event !== '' && $warningRegion !== '' ? ' · ' : '') . $this->dwEsc($warningRegion).'</p>';
            }
            if ($hasDetails) {
                // Bei hohen Warnstufen wichtige Verhaltenshinweise sofort zeigen.
                $open = $fresh && $level >= 4 && $i === 0 ? ' open' : '';
                $html .= '<details class="dwx-warnings-more"'.$open.'><summary>Beschreibung &amp; Verhalten <span aria-hidden="true">▾</span></summary>';
                if ($description !== '') $html .= '<div class="dwx-warnings-copy"><div class="dwx-warnings-copylabel">Beschreibung</div><p>'.nl2br($this->dwEsc($description)).'</p></div>';
                if ($instruction !== '') $html .= '<div class="dwx-warnings-copy dwx-warnings-advice"><div class="dwx-warnings-copylabel">Verhaltensempfehlungen</div><p>'.nl2br($this->dwEsc($instruction)).'</p></div>';
                $html .= '</details>';
            }
            $html .= '</article>';
        }
        $html .= '</div>';
    }
    $html .= '<footer class="dwx-warnings-footer"><div>Warnungen beziehen sich auf das Warngebiet '.$region.' und müssen nicht jeden Ortsteil von '.$place.' gleichermaßen betreffen.</div>' .
        '<div><span>Automatische Prüfung alle 15 Min. · Letzter erfolgreicher Abruf: '.$this->dwEsc($stamp).'</span>' .
        '<a href="https://www.dwd.de/DE/wetter/warnungen_gemeinden/warnWetter_node.html" target="_blank" rel="noopener noreferrer">Amtliche Warnkarte ↗</a></div>' .
        '<div>Quelle: <a href="https://www.dwd.de/" target="_blank" rel="noopener noreferrer">Deutscher Wetterdienst (DWD)</a></div></footer>';
    return $html.'</section>';
}

// =================== PV-ISTWERTE UND SELBSTLERNEN =====================
/** Tageszaehler und Gesamtzaehler kWh, Momentanleistung kW. Keine Werte erfinden. */


private function dwPVGetReading(int $now): array
{
    $configs = [
        'day' => [$this->setting('DW_PV_ID_TAGESERTRAG'), $this->setting('DW_PV_UNIT_TAGESERTRAG'), 'energy', 'Tagesertrag'],
        'total' => [$this->setting('DW_PV_ID_GESAMTERTRAG'), $this->setting('DW_PV_UNIT_GESAMTERTRAG'), 'energy', 'Gesamtertrag'],
        'power' => [$this->setting('DW_PV_ID_LEISTUNG'), $this->setting('DW_PV_UNIT_LEISTUNG'), 'power', 'Momentanleistung']
    ];
    $ret = ['day'=>null, 'total'=>null, 'power'=>null, 'errors'=>[], 'configured'=>true, 'now'=>$now];
    foreach ($configs as $key => [$id,$unit,$type,$title]) {
        if ($id <= 0) {
            $ret['errors'][] = $title . ': Variablen-ID noch nicht eingetragen';
            $ret['configured'] = false;
            continue;
        }
        if (!IPS_VariableExists($id)) {
            $ret['errors'][] = $title . ': ID ' . $id . ' ist keine gueltige Variable';
            continue;
        }
        $info = IPS_GetVariable($id);
        if (!in_array((int)$info['VariableType'], [1,2], true)) {
            $ret['errors'][] = $title . ': Variable muss Integer oder Float sein';
            continue;
        }
        $lastUpdate = (int)($info['VariableUpdated'] ?? 0);
        $maxAge = ($key === 'power') ? 20*60 : 120*60;
        if ($lastUpdate <= 0 || $now-$lastUpdate > $maxAge) {
            $ret['errors'][] = $title . ': Daten nicht aktuell (zuletzt '.($lastUpdate?date('d.m. H:i',$lastUpdate):'unbekannt').')';
            continue;
        }
        $raw = GetValue($id);
        if (!is_numeric($raw) || !is_finite((float)$raw)) {
            $ret['errors'][] = $title . ': kein numerischer Messwert';
            continue;
        }
        if (($type === 'energy' && !in_array($unit,['Wh','kWh'],true)) ||
            ($type === 'power' && !in_array($unit,['W','kW'],true))) {
            $ret['errors'][] = $title . ': unbekannte Einheit ' . $unit;
            continue;
        }
        $converted = (float)$raw / (($unit==='Wh' || $unit==='W') ? 1000 : 1);
        if ($converted < -0.05 || ($key==='power' && $converted > $this->setting('DW_PV_KWP')*2.2) ||
            ($key==='day' && $converted > $this->setting('DW_PV_KWP')*24*1.2)) {
            $ret['errors'][] = $title . ': unplausibler Wert ' . $this->dwFmt($converted,2);
            continue;
        }
        $ret[$key] = max(0.0,$converted);
    }
    return $ret;
}


private function dwPVDayBounds(string $date): array
{
    $begin=(new DateTimeImmutable($date.' 00:00:00',new DateTimeZone('Europe/Berlin')));
    return [$begin->getTimestamp(),$begin->modify('+1 day')->getTimestamp()];
}
/** Zeitstempel von Open-Meteo sind das ENDE der vorhergehenden Prognosestunde. */


private function dwPVSnapshot(string $date,array $icon,array $ecmwf,array $info,int $now,float $factor,int $factorDays): ?array
{
    [$from,$until]=$this->dwPVDayBounds($date);
    $iMap=$this->dwRowsMap(($info['icon']['fresh']??false)?$icon:[]);
    $eMap=$this->dwRowsMap(($info['ecmwf']['fresh']??false)?$ecmwf:[]);
    $byHour=[]; $sum=0.0; $used=[];
    $needed=(int)(($until-$from)/3600);
    for($end=$from+3600;$end<=$until;$end+=3600) {
        $ip=$this->dwPV($this->dwIndexValue($iMap[$end]??null,'gti'));
        $ep=$this->dwPV($this->dwIndexValue($eMap[$end]??null,'gti'));
        $v=$ip??$ep;
        if($v===null) continue;
        $byHour[(string)$end]=round($v,4);
        $sum+=$v;
        $used[$ip!==null?'ICON-D2':'ECMWF']=true;
    }
    // Nicht mit unvollstaendigen Tagesprognosen trainieren.
    if(count($byHour)<$needed*0.95) return null;
    $early=($now <= $from+3*3600); // vor 03:00 Lokalzeit, nicht nachtraeglich "schoengerechnet"
    return [
        'forecast_at'=>$now,'forecast_raw_kwh'=>round($sum,3),
        'forecast_adjusted_kwh'=>round($sum*$factor,3),'forecast_factor'=>$factor,
        'learn_days_at_forecast'=>$factorDays,
        'forecast_early'=>$early,'forecast_by_hour'=>$byHour,
        'forecast_sources'=>array_keys($used),'expected_hours'=>$needed
    ];
}
/** Median abgeschlossener Vergleiche, robust gegen einzelne Ausreisser. */


private function dwPVLearning(array $days,string $today): array
{
    $ratios=[];
    foreach($days as $date=>$d) {
        if($date >= $today || empty($d['eligible'])) continue;
        $base=$d['forecast_raw_kwh']??null;
        $actual=$d['final_kwh']??null;
        if(!is_numeric($base) || !is_numeric($actual) || $base < 3.0) continue;
        $ratio=(float)$actual / (float)$base;
        if($ratio<0.3 || $ratio>2.5) continue; // Messfehler oder stoerende Ausnahmetage
        $ratios[$date]=$ratio;
    }
    ksort($ratios);
    $values=array_slice(array_values($ratios),-30);
    sort($values,SORT_NUMERIC);
    $n=count($values); $factor=1.0;
    if($n>=$this->setting('DW_PV_LERN_MIN_TAGE')) {
        $median=$n%2 ? $values[intdiv($n,2)] :
            ($values[intdiv($n,2)-1]+$values[intdiv($n,2)])/2;
        $factor=min(1.35,max(0.65,$median));
    }
    return ['factor'=>round($factor,4),'days'=>$n,'active'=>$n>=$this->setting('DW_PV_LERN_MIN_TAGE')];
}
/** Intervallanteile auf volle UNIX-Stunden aufteilen (auch bei Sommerzeitwechsel). */


private function dwPVAccumulateHours(array &$record,int $begin,int $end,float $kwh): void
{
    $seconds=$end-$begin;
    if($seconds<=0) return;
    for($x=$begin;$x<$end;) {
        $hourEnd=(int)(floor($x/3600)*3600+3600);
        $until=min($end,$hourEnd);
        $key=(string)$hourEnd;
        $record['actual_hours'][$key]=round((float)($record['actual_hours'][$key]??0)+$kwh*($until-$x)/$seconds,5);
        $record['covered_seconds'][$key]=(int)($record['covered_seconds'][$key]??0)+($until-$x);
        $x=$until;
    }
}
/** Eine dauerhaft gespeicherte Tagesprognose wird niemals nachtraeglich ueberschrieben. */


private function dwPVProcessHistory(array $state,array $reading,array $icon,array $ecmwf,array $info,int $now): array
{
    $state['days']=is_array($state['days']??null)?$state['days']:[];
    $today=date('Y-m-d',$now);
    // Fruehere Tage erst abschliessen, danach den Lernfaktor fuer HEUTE bestimmen.
    foreach($state['days'] as $date=>&$d) {
        if($date>=$today || !empty($d['finalized'])) continue;
        [, $end]=$this->dwPVDayBounds($date);
        $endSample=(int)($d['last_sample_at']??0);
        $complete=($endSample >= $end-3600 && $endSample < $end &&
                   isset($d['actual_kwh']) && empty($d['counter_error']));
        $d['finalized']=true;
        $d['final_kwh']=$complete?(float)$d['actual_kwh']:null;
        $d['eligible']=$complete && !empty($d['forecast_early']) &&
            isset($d['forecast_raw_kwh']) && $d['forecast_raw_kwh']>=3;
    }
    unset($d);
    $learning=$this->dwPVLearning($state['days'],$today);
    if (!isset($state['days'][$today])) {
        $state['days'][$today]=['actual_hours'=>[],'covered_seconds'=>[],
            'actual_kwh'=>null,'last_sample_at'=>0,'finalized'=>false,
            'created_at'=>$now];
    }
    $d=&$state['days'][$today];
    if(!isset($d['forecast_at'])) {
        $snapshot=$this->dwPVSnapshot($today,$icon,$ecmwf,$info,$now,$learning['factor'],$learning['days']);
        if($snapshot!==null) $d=array_merge($d,$snapshot);
    }
    if($reading['day']!==null && !empty($reading['configured'])) {
        $day=(float)$reading['day'];
        $last=$state['last']??null;
        // Manche Wechselrichter setzen den Tageszaehler erst Minuten nach
        // Mitternacht zurueck. Den gestrigen Wert nicht fuer heute zaehlen.
        if(is_array($last) && ($last['date']??'')!==$today &&
            $now-$this->dwPVDayBounds($today)[0]<3*3600 &&
            ($last['day']??0)>0.5 && $day>=(float)$last['day']*0.8) {
            $d['reset_waiting']=true;
            $day=0.0;
            // Kein Vergleich/kein Messwert solange der Zaehler nicht plausibel neu gestartet ist.
            $reading['day']=null;
        }
        if($reading['day']!==null) {
        if(is_array($last) && ($last['date']??'')===$today &&
            isset($last['day']) && is_numeric($last['day'])) {
            $old=(float)$last['day'];
            $duration=$now-(int)$last['ts'];
            if($day < $old-0.1) {
                $d['counter_error']='Tageszaehler wurde tagsueber zurueckgesetzt';
            } elseif($duration>0 && $duration<=20*60 && empty($d['counter_error'])) {
                $delta=max(0.0,$day-$old);
                // Unplausible Messwertspruenge werden nicht als Stundenwerte integriert.
                if($delta <= $this->setting('DW_PV_KWP')*($duration/3600)*1.5+0.04) {
                    $this->dwPVAccumulateHours($d,(int)$last['ts'],$now,$delta);
                } else {
                    $d['integration_warning']='Unplausibler Ertragssprung; einzelne Stundenwerte ausgelassen';
                }
            }
        }
        // Nur wirklich erhaltene Werte speichern. Ein 0 am Tageswechsel wird nicht
        // versehentlich auf den Vortag geschrieben.
        if(empty($d['counter_error'])) $d['actual_kwh']=round($day,4);
        $d['last_sample_at']=$now;
        if($reading['total']!==null) {
            if(!isset($d['total_at_start'])) {
                $d['total_at_start']=round((float)$reading['total'],4);
                [$midnight, ]=$this->dwPVDayBounds($today);
                $d['total_start_valid']=($now-$midnight<45*60 && $day<=0.2);
            }
            $d['total_last_kwh']=round((float)$reading['total'],4);
            $deltaTotal=(float)$reading['total']-(float)$d['total_at_start'];
            if(!empty($d['total_start_valid']) && $deltaTotal >= 0 && $day >= 1.0 &&
                abs($deltaTotal-$day)>max(1.0,0.20*$day) &&
                ($now-$this->dwPVDayBounds($today)[0])>3*3600) {
                $d['total_warning']='Tages- und Gesamtzaehler weichen deutlich voneinander ab (Messpunkt/Einheit pruefen)';
            } else {unset($d['total_warning']);}
        }
        $state['last']=['date'=>$today,'day'=>$day,'ts'=>$now];
        unset($d['reset_waiting']);
        }
    }
    unset($d);
    ksort($state['days']);
    if(count($state['days'])>$this->setting('DW_PV_HISTORIE_TAGE')) {
        $state['days']=array_slice($state['days'],-$this->setting('DW_PV_HISTORIE_TAGE'),null,true);
    }
    $state['version']=3;
    return ['state'=>$state,'learning'=>$learning, 'today'=>$state['days'][$today]];
}


private function dwPVForecastUntil(array $byHour,int $dayStart,int $now): ?float
{
    if(!$byHour) return null;
    $sum=0.0;
    foreach($byHour as $hourEnd=>$energy) {
        $end=(int)$hourEnd; $begin=$end-3600;
        if($end<=$dayStart || $begin>=$now) continue;
        $fraction=max(0,min(3600,min($end,$now)-max($begin,$dayStart)))/3600;
        $sum+=(float)$energy*$fraction;
    }
    return round($sum,3);
}
/** Kein Mitzaehlen bereits vergangener Minuten der aktuell begonnenen Stunde. */


private function dwPVRemainingUntil(array $pvRows,int $now,int $until): ?float
{
    if($until<=$now) return 0.0;
    $required=$until-$now; $seen=0; $sum=0.0;
    foreach($pvRows as $hour) {
        $end=(int)$hour['ts']; $begin=$end-3600;
        $a=max($begin,$now); $b=min($end,$until);
        if($b<=$a) continue;
        if(!isset($hour['pv_kwh']) || !is_numeric($hour['pv_kwh'])) continue;
        $dt=$b-$a; $seen+=$dt;
        $sum+=(float)$hour['pv_kwh']*$dt/3600;
    }
    if($seen < $required*0.95) return null;
    return round($sum,3);
}
/** Kombinierte PV-Prognose: bereits gemessener Ertrag + angepasster Rest. */


private function dwPVMakeReport(array $history,array $reading,array $pvRows,int $now): array
{
    $dayDate=date('Y-m-d',$now);
    [$begin,$end]=$this->dwPVDayBounds($dayDate);
    $d=$history['today']; $learning=$history['learning'];
    $raw=(isset($d['forecast_raw_kwh'])?(float)$d['forecast_raw_kwh']:null);
    $capturedFactor=(float)($d['forecast_factor']??1.0);
    $forecastSoFar=$this->dwPVForecastUntil($d['forecast_by_hour']??[],$begin,$now);
    $actual=!empty($d['reset_waiting'])?null:$reading['day'];
    $rawRest=$this->dwPVRemainingUntil($pvRows,$now,$end);
    $factor=(float)$learning['factor'];
    $expected=$actual!==null && $rawRest!==null ? round($actual+$rawRest*$factor,2) : null;
    $drift=$actual!==null && $forecastSoFar!==null && $forecastSoFar>=0.5 ?
        round($actual-$forecastSoFar*$capturedFactor,2) : null;
    $percent=$drift!==null && $forecastSoFar*$capturedFactor>=1.0 ?
        round(100*$drift/($forecastSoFar*$capturedFactor),1) : null;
    return [
        'configured'=>$reading['configured'],'day_kwh'=>$actual,'total_kwh'=>$reading['total'],
        'power_kw'=>$reading['power'],'errors'=>$reading['errors'],
        'today'=>$d,'days'=>$history['state']['days'], 'learning'=>$learning,
        'forecast_fixed_kwh'=>$raw,'forecast_fixed_adjusted_kwh'=>$raw===null?null:round($raw*$capturedFactor,2),
        'forecast_sofar_adjusted_kwh'=>$forecastSoFar===null?null:round($forecastSoFar*$capturedFactor,2),
        'difference_sofar_kwh'=>$drift,'difference_sofar_pct'=>$percent,
        'rest_adjusted_kwh'=>$rawRest===null?null:round($rawRest*$factor,2),
        'today_expected_kwh'=>$expected,
        'baseline_early'=>(bool)($d['forecast_early']??false),
        'baseline_at'=>(int)($d['forecast_at']??0),
        'today_counter_error'=>($d['counter_error']??'').(!empty($d['reset_waiting']) ? ' Tageszaehler hat nach Mitternacht noch nicht zurueckgesetzt.' : ''),
        'today_total_warning'=>$d['total_warning']??'',
        'today_integration_warning'=>$d['integration_warning']??''
    ];
}
/** Fehlerkennzahlen ueber die letzten 14 tatsaechlich auswertbaren Tage. */


private function dwPVMetrics(array $days): array
{
    $recent=[];
    foreach($days as $d) {
        if(empty($d['eligible']) || !isset($d['forecast_adjusted_kwh'],$d['final_kwh'])) continue;
        $recent[]=$d;
    }
    $recent=array_slice($recent,-14);
    $absSum=0.0; $actualSum=0.0; $biasSum=0.0;
    foreach($recent as $d) {
        $err=(float)$d['final_kwh']-(float)$d['forecast_adjusted_kwh'];
        $absSum+=abs($err); $biasSum+=$err; $actualSum+=(float)$d['final_kwh'];
    }
    $n=count($recent);
    return ['days'=>$n,'mae_kwh'=>$n?round($absSum/$n,2):null,
        'wape_pct'=>$n && $actualSum>0?round(100*$absSum/$actualSum,1):null,
        'bias_kwh'=>$n?round($biasSum/$n,2):null];
}


private function dwPVHistoryChart(array $days): string
{
    $complete=[];
    foreach($days as $date=>$d) {
        if(empty($d['eligible']) || !isset($d['forecast_adjusted_kwh'],$d['final_kwh'])) continue;
        $complete[$date]=$d;
    }
    $complete=array_slice($complete,-12,12,true);
    if(!$complete) return '<div class="dwx-muted">Noch keine abgeschlossenen Vergleichstage. Messung und Prognose werden ab Einrichtung gespeichert.</div>';
    $n=count($complete); $w=840; $h=206; $l=46; $r=10; $top=18; $bottom=39;
    $pw=$w-$l-$r; $ph=$h-$top-$bottom;
    $hi=max(2,max(array_map(static fn($d)=>max((float)$d['forecast_adjusted_kwh'],(float)$d['final_kwh']),$complete))*1.16);
    $y=static fn(float $v):float=>$top+$ph-$v/$hi*$ph;
    $svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$w.' '.$h.'" role="img" aria-label="PV-Vorhersage und gemessene Tagesertraege">';
    for($i=0;$i<=4;$i++) {
        $v=$hi*$i/4; $yy=round($y($v),1);
        $svg.='<line x1="'.$l.'" y1="'.$yy.'" x2="'.($w-$r).'" y2="'.$yy.'" stroke="#394049" stroke-dasharray="3 5"/>';
        $svg.='<text x="'.($l-7).'" y="'.($yy+3).'" text-anchor="end" font-size="10" fill="#a1a9b6">'.$this->dwFmt($v,0).'</text>';
    }
    $i=0;
    foreach($complete as $date=>$d) {
        $x=$l+($i+0.5)*$pw/$n; $barWidth=min(17,$pw/$n*0.28);
        foreach([['v'=>$d['forecast_adjusted_kwh'],'color'=>'#8aa8ff','offset'=>-1],
                 ['v'=>$d['final_kwh'],'color'=>'#46d6b5','offset'=>1]] as $b) {
            $v=(float)$b['v']; $yy=$y($v); $left=$x+($b['offset']===-1?-1.07:0.07)*$barWidth;
            $svg.='<rect data-dwd-point-key="'.$this->dwEsc($date).'" x="'.round($left,1).'" y="'.round($yy,1).'" width="'.round($barWidth,1).'" height="'.round(max(0.7,$top+$ph-$yy),1).'" rx="2" fill="'.$b['color'].'"><title>'.$this->dwEsc($date.' · '.($b['offset']===-1?'Prognose: ':'Ist: ').$this->dwFmt($v,2).' kWh').'</title></rect>';
        }
        $svg.='<text x="'.round($x,1).'" y="'.($h-11).'" text-anchor="middle" font-size="11" fill="#aeb6c2">'.date('d.m.',strtotime($date.' 12:00')).'</text>';
        $i++;
    }
    return $svg.'</svg>';
}


private function dwPVTodayChart(array $today,int $now): string
{
    $b=$today['forecast_by_hour']??[];
    if(!$b) return '<div class="dwx-muted">Fuer heute konnte noch keine vollstaendige Prognose gespeichert werden.</div>';
    $a=$today['actual_hours']??[];
    $coverage=$today['covered_seconds']??[];
    $factor=(float)($today['forecast_factor']??1);
    $rows=[];
    foreach($b as $end=>$v) {
        $ts=(int)$end; $completed=($ts<=$now-60);
        $sec=(int)($coverage[(string)$ts]??0);
        $measured=($completed && $sec>=2400 && isset($a[(string)$ts])) ? (float)$a[(string)$ts] : null;
        $rows[]=['ts'=>$ts,'forecast'=>(float)$v*$factor,'actual'=>$measured];
    }
    $w=840; $h=192; $l=46; $r=12; $top=14; $bottom=32;
    $pw=$w-$l-$r; $ph=$h-$top-$bottom;
    $max=0.3;
    foreach($rows as $row) $max=max($max,$row['forecast'],(float)($row['actual']??0));
    $max*=1.20; $n=count($rows);
    $x=static fn(int $i):float=>$l+($i+.5)*$pw/$n;
    $y=static fn(float $v):float=>$top+$ph-($v/$max)*$ph;
    $svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$w.' '.$h.'" role="img" aria-label="Stundenweise Prognose und Stromerzeugung">';
    for($i=0;$i<=4;$i++) {
        $v=$max*$i/4; $yy=round($y($v),1);
        $svg.='<line x1="'.$l.'" y1="'.$yy.'" x2="'.($w-$r).'" y2="'.$yy.'" stroke="#343b45" stroke-dasharray="3 5"/>';
        $svg.='<text x="'.($l-5).'" y="'.($yy+4).'" text-anchor="end" font-size="10" fill="#a3abb8">'.$this->dwFmt($v,1).'</text>';
    }
    $half=min(11,$pw/$n*0.28);
    foreach($rows as $i=>$row) {
        $x0=$x($i); $ts=$row['ts'];
        foreach([['v'=>$row['forecast'],'off'=>-$half-0.5,'color'=>'#89aaff'],
                 ['v'=>$row['actual'],'off'=>0.5,'color'=>'#47d3b7']] as $b) {
            if($b['v']===null) continue;
            $yy=$y((float)$b['v']);
            $svg.='<rect data-dwd-point-key="'.$ts.'" x="'.round($x0+$b['off'],1).'" y="'.round($yy,1).'" width="'.round($half,1).'" height="'.round(max(.8,$top+$ph-$yy),1).'" rx="1" fill="'.$b['color'].'"><title>'.$this->dwEsc(date('H:i',$ts).' · '.($b['off']<0?'Prognose ':'Ist ').$this->dwFmt($b['v'],2).' kWh').'</title></rect>';
        }
        if($i%4===0 || $i===$n-1) {
            $svg.='<text x="'.round($x0,1).'" y="'.($h-8).'" text-anchor="middle" font-size="11" fill="#abb1bc">'.date('H:i',$ts).'</text>';
        }
    }
    return $svg.'</svg>';
}


private function dwPVMeasuredInline(array $r): string
{
    if(!$r['configured']) return '<div class="dwx-notice">PV-Istvergleich noch nicht eingerichtet: bitte die drei PV-Variablen-IDs oben im Skript eintragen. Es werden keine fiktiven Messwerte angezeigt.</div>';
    return '<section class="dwx-chart-block"><div class="dwx-chart-head"><h3>🔋 Deine PV-Anlage · Live</h3><span>Messwerte aus IP-Symcon</span></div>' .
        '<div class="dwx-stats" style="margin-top:0">' .
        '<div class="dwx-stat"><label>Heute erzeugt</label><strong>'.'<span data-dwd-live="day_kwh" data-dwd-digits="1">'.$this->dwFmt($r['day_kwh'],1).'</span> <small>kWh</small></strong></div>' .
        '<div class="dwx-stat"><label>Momentanleistung</label><strong>'.'<span data-dwd-live="power_kw" data-dwd-digits="2">'.$this->dwFmt($r['power_kw'],2).'</span> <small>kW</small></strong></div>' .
        '<div class="dwx-stat"><label>Heute gesamt erwartet (Ist + Rest)</label><strong>'.$this->dwFmt($r['today_expected_kwh'],1).' <small>kWh</small></strong></div>' .
        '<div class="dwx-stat"><label>Lernkorrektur</label><strong>'.$this->dwFmt($r['learning']['factor']*100,0).' <small>%</small></strong></div>' .
        '</div></section>';
}


private function dwPVRealityHtml(array $r,array $warnings,bool $warnOK,int $warnStamp): string
{
    // Ausschliesslich Praesentation: gespeicherte Mess-/Lerndaten und
    // Prognoseformeln werden hier nicht veraendert oder neu berechnet.
    $configured = (bool)($r['configured'] ?? false);
    $errors = is_array($r['errors'] ?? null) ? $r['errors'] : [];
    $good = $configured && $errors === [] && $r['day_kwh'] !== null &&
        $r['power_kw'] !== null && $r['total_kwh'] !== null &&
        empty($r['today_counter_error']) && empty($r['today_total_warning']) && empty($r['today_integration_warning']);
    $place = $this->dwEsc($this->setting('DW_ORT'));
    $html = $this->dwCSS().'<section class="dwx dwx-pvrv2" aria-label="PV-Prognose und Ist-Vergleich">' .
        '<header class="dwx-pvr-header"><div class="dwx-pvr-heading"><div class="dwx-pvr-emblem" aria-hidden="true">' .
        '<svg width="22" height="22" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" fill="none" stroke-linecap="round" stroke-linejoin="round">' .
        '<path d="M3 19h18M4 13l4-4 4 3 6-7 2 2"/><path d="M17 5h3v3"/><path d="M6 17v-2m6 2v-3m6 3v-6"/></svg></div>' .
        '<div><h2>PV · Prognose &amp; Ist</h2><p>'.$place.' &middot; '.$this->dwPvSpecs(true).'</p></div></div>' .
        '<span class="dwx-pvr-status'.($good?'':' is-partial').'">'.
        ($good?'Messwerte vorhanden':'Messwerte pr&uuml;fen').'</span></header>';

    if (!$configured) {
        return $html.'<div class="dwx-pvr-setup"><strong>Noch keine PV-Messwerte verbunden</strong>' .
            '<p>Bitte in der Modulinstanz die drei PV-Variablen ausw&auml;hlen:<br>' .
            '<code>DW_PV_ID_TAGESERTRAG</code>, <code>DW_PV_ID_GESAMTERTRAG</code> und ' .
            '<code>DW_PV_ID_LEISTUNG</code>. Die Einheiten (Wh/kWh und W/kW) ebenfalls pr&uuml;fen. ' .
            'Ohne echte Daten zeigt die Kachel keine erfundenen Ertr&auml;ge oder Auswertungen.</p></div></section>';
    }

    $delta = $r['difference_sofar_kwh'];
    $deltaStyle = $delta === null ? '' : ($delta > 0 ? ' is-ahead' : ($delta < 0 ? ' is-behind' : ''));
    $deltaText = ($delta !== null && $delta > 0 ? '+' : '').$this->dwFmt($delta,1);
    $html .= '<div class="dwx-pvr-sectionheading"><h3>Heutiger Ertrag</h3>' .
        '<span>Stand der Prognoseauswertung &middot; Messwerte separat live</span></div>' .
        '<div class="dwx-pvr-keymetrics">' .
        '<article class="dwx-pvr-primary is-main"><span>Heute erzeugt · Ist</span>' .
            '<strong><span data-dwd-live="day_kwh" data-dwd-digits="2">'.$this->dwFmt($r['day_kwh'],2).'</span> <small>kWh</small></strong>' .
            '<p>Gemessener Tagesertrag</p></article>' .
        '<article class="dwx-pvr-primary"><span>Tagesprognose · fest</span>' .
            '<strong>'.$this->dwFmt($r['forecast_fixed_adjusted_kwh'],1).' <small>kWh</small></strong>' .
            '<p>Zum Tagesbeginn gespeichert</p></article>' .
        '<article class="dwx-pvr-primary is-expected"><span>Heute gesamt erwartet</span>' .
            '<strong>'.$this->dwFmt($r['today_expected_kwh'],1).' <small>kWh</small></strong>' .
            '<p>Ist + erwarteter Rest</p></article>' .
        '<article class="dwx-pvr-primary'.$deltaStyle.'"><span>Abweichung bis jetzt</span>' .
            '<strong>'.$deltaText.' <small>kWh</small></strong>' .
            '<p>Ist minus Prognose bis jetzt'.($r['difference_sofar_pct'] !== null ? ' · '.
              ($r['difference_sofar_pct']>0?'+':'').$this->dwFmt($r['difference_sofar_pct'],1).' %' : '').'</p></article></div>';

    $html .= '<div class="dwx-pvr-quickmetrics" aria-label="Weitere PV-Kennzahlen">' .
        '<div class="dwx-pvr-quick"><span>PV-Leistung live</span><strong>' .
        '<span data-dwd-live="power_kw" data-dwd-digits="2">'.$this->dwFmt($r['power_kw'],2).'</span> <small>kW</small></strong></div>' .
        '<div class="dwx-pvr-quick"><span>Prognose bis jetzt</span><strong>'.$this->dwFmt($r['forecast_sofar_adjusted_kwh'],1).' <small>kWh</small></strong></div>' .
        '<div class="dwx-pvr-quick"><span>Rest heute erwartet</span><strong>'.$this->dwFmt($r['rest_adjusted_kwh'],1).' <small>kWh</small></strong></div>' .
        '<div class="dwx-pvr-quick"><span>Gesamtertrag</span><strong>' .
        '<span data-dwd-live="total_kwh" data-dwd-digits="0">'.$this->dwFmt($r['total_kwh'],0).'</span> <small>kWh</small></strong></div></div>';

    // Kritische Plausibilitaets- und Messwertfehler sind auch ohne Oeffnen
    // der Diagnose sofort sichtbar. Keine falsche "Alles OK"-Statusanzeige.
    if ($errors !== []) $html .= '<div class="dwx-pvr-banner is-error" role="status">Messwerte teilweise veraltet oder ung&uuml;ltig: '.$this->dwEsc(implode(' · ', $errors)).'</div>';
    if (!empty($r['today_counter_error'])) $html .= '<div class="dwx-pvr-banner is-error" role="status">'.$this->dwEsc($r['today_counter_error']).' · Tagesmessung wird nicht f&uuml;r das Lernen verwendet.</div>';
    if (!empty($r['today_total_warning'])) $html .= '<div class="dwx-pvr-banner" role="status">'.$this->dwEsc($r['today_total_warning']).'</div>';
    if (!empty($r['today_integration_warning'])) $html .= '<div class="dwx-pvr-banner" role="status">'.$this->dwEsc($r['today_integration_warning']).'</div>';
    if (!(int)($r['baseline_at'] ?? 0)) $html .= '<div class="dwx-pvr-banner">Noch keine vollst&auml;ndige Tagesprognose gespeichert. Ein belastbarer Vergleich ist noch nicht m&ouml;glich.</div>';

    // Beide Originaldiagramme bleiben sichtbar; nur die Prognosefarbe
    // wird hier lokal an die einheitliche goldene Kachelfarbe angepasst.
    $recolor = static fn(string $svg):string => str_replace(['#89aaff','#8aa8ff'], '#e9c16f', $svg);
    $html .= '<section class="dwx-pvr-chart"><div class="dwx-chart-head"><h3>Heute · Prognose und Messung</h3>' .
        '<span>Ertrag je abgeschlossener Stunde &middot; kWh</span></div>' .
        '<div class="dwx-pvr-key"><span><i style="background:#e9c16f"></i>Prognose</span>' .
        '<span><i style="background:#47d3b7"></i>Gemessen</span></div>' .
        '<div class="dwx-chart-scroll">'.$recolor($this->dwPVTodayChart($r['today'],time())).'</div></section>';
    $html .= '<section class="dwx-pvr-chart"><div class="dwx-chart-head"><h3>Vergangene Tage · Prognosegenauigkeit</h3>' .
        '<span>Fixierte Tagesprognose und Ist &middot; kWh/Tag</span></div>' .
        '<div class="dwx-chart-scroll">'.$recolor($this->dwPVHistoryChart($r['days'])).'</div></section>';

    $metrics = $this->dwPVMetrics($r['days']);
    $learning = is_array($r['learning'] ?? null) ? $r['learning'] : [];
    $factor = (float)($learning['factor'] ?? 1.0);
    $count = (int)($learning['days'] ?? 0);
    $min = (int)$this->setting('DW_PV_LERN_MIN_TAGE');
    $html .= '<details class="dwx-pvr-details"><summary>Lernfunktion &amp; Prognosequalit&auml;t</summary>' .
        '<div class="dwx-pvr-detailbody"><div class="dwx-pvr-diagnostics">' .
        '<div class="dwx-pvr-diagnostic"><span>Lernfaktor</span><strong>'.$this->dwFmt($factor,3).' <small>&times;</small></strong></div>' .
        '<div class="dwx-pvr-diagnostic"><span>Geeignete Lerntage</span><strong>'.$count.' <small>Tage</small></strong></div>' .
        '<div class="dwx-pvr-diagnostic"><span>&Oslash; absoluter Tagesfehler</span><strong>'.$this->dwFmt($metrics['mae_kwh'],1).' <small>kWh</small></strong></div>' .
        '<div class="dwx-pvr-diagnostic"><span>Gewichteter relativer Fehler</span><strong>'.$this->dwFmt($metrics['wape_pct'],1).' <small>%</small></strong></div>' .
        '<div class="dwx-pvr-diagnostic"><span>Vergleichstage</span><strong>'.(int)$metrics['days'].' <small>/ 14</small></strong></div></div>';
    if (empty($learning['active'])) {
        $html .= '<p class="dwx-pvr-detailnote">Die Kalibrierung lernt noch: '.$count.' von mindestens '.$min.' geeigneten abgeschlossenen Tagen. Bis dahin bleibt der Faktor bei 1,000.</p>';
    }
    if (!empty($r['baseline_at'])) {
        $html .= '<p class="dwx-pvr-detailnote">Tagesprognose gespeichert: '.date('d.m.Y H:i',(int)$r['baseline_at']).' Uhr &middot; ' .
            (!empty($r['baseline_early']) ? 'Vor Tagesanbruch gespeichert' : 'Erst sp&auml;ter gespeichert; f&uuml;r das Lernen nicht zul&auml;ssig') . '.</p>';
    }
    $html .= '</div></details>' .
        '<details class="dwx-pvr-details"><summary>Messwerte &amp; Berechnungsmethode</summary>' .
        '<div class="dwx-pvr-detailbody"><p class="dwx-pvr-explain">Die Ist-Erzeugung stammt aus den konfigurierten ' .
        'IP-Symcon-Z&auml;hlern. Neue Leistungs- und Ertragswerte werden ereignisgesteuert angezeigt; ' .
        'die Vergleichsberechnung erfolgt im Messintervall von '.$this->setting('DW_PV_MESSINTERVALL_MIN').' Minuten. ' .
        'Stundenwerte entstehen aus Z&auml;hlerdifferenzen, bei Datenl&uuml;cken werden sie nicht dargestellt.</p>' .
        '<p class="dwx-pvr-explain">Der Tages-Sollwert wird beim ersten geeigneten Tagesabruf fixiert und ' .
        'nachtr&auml;glich nicht ersetzt. Fehlerkennzahlen stammen aus bis zu 14 g&uuml;ltigen abgeschlossenen Tagen. ' .
        'Der Lernfaktor ist der begrenzte Median von bis zu 30 g&uuml;ltigen Ist-/Prognose-Verh&auml;ltnissen (0,65 bis 1,35). ' .
        'Das ist eine anlagenspezifische Anpassung, keine Garantie gegen Wetterfehler. Nettoeinspeisung ist nicht ' .
        'gleich PV-Erzeugung. Ungepr&uuml;fte Messwerte oder veraltete Modelle nicht f&uuml;r kritische Steuerungen verwenden.</p>' .
        '</div></details>' .
        '<div class="dwx-pvr-footer">Prognose und Messung sind unterschiedliche Gr&ouml;&szlig;en: Die Abweichung ' .
        'bezieht sich ausdr&uuml;cklich nur auf den Ertrag bis zum aktuellen Auswertungszeitpunkt.</div>' .
        '</section>';
    return $html;
}


// =================== PV-STUNDENLEISTUNG (VERSION 3.2) ===================
/**
 * Open-Meteo: GTI ist der MITTELWERT der Stunde VOR dem Zeitstempel.
 * 'end_ts' = Ende eines vollen Stundenintervalls, 'start_ts' = end_ts-3600.
 * Der erste Datensatz enthaelt die bereits laufende (teilweise vergangene) Stunde.
 * Index 1..24 enthaelt die 24 naechsten VOLLEN Kalenderstunden.
 * Die Laufzeit 0..24 deckt auch ein rollierendes 24h-Fenster ab jetzt ab.
 */


private function dwPVPowerSeries(array $pvRows, float $factor, int $now): array
{
    $factor = min(1.35, max(0.65, $factor));
    $byEnd = [];
    foreach ($pvRows as $r) {
        if (isset($r['ts']) && is_numeric($r['ts'])) $byEnd[(int)$r['ts']] = $r;
    }
    $firstEnd = (int)(floor($now / 3600)*3600 + 3600);
    $out = [];
    for ($i=0; $i<=24; $i++) {
        $end = $firstEnd+$i*3600;
        $r = $byEnd[$end] ?? [];
        $convert = function ($kwh) use ($factor): ?int {
            if (!is_numeric($kwh) || !is_finite((float)$kwh)) return null;
            $w = max(0, (float)$kwh * 1000 * $factor);
            if ($this->setting('DW_PV_AC_LIMIT_W') > 0) $w = min($w, $this->setting('DW_PV_AC_LIMIT_W'));
            return (int)round($w);
        };
        $w = $convert($r['pv_kwh'] ?? null);
        $iw = $convert($r['pv_icon_kwh'] ?? null);
        $ew = $convert($r['pv_ecmwf_kwh'] ?? null);
        $out[] = [
            'index' => $i,
            'start_ts' => $end-3600,
            'end_ts' => $end,
            'start_local' => date(DATE_ATOM, $end-3600),
            'end_local' => date(DATE_ATOM, $end),
            'forecast_power_w' => $w,
            'icon_power_w' => $iw,
            'ecmwf_power_w' => $ew,
            'forecast_energy_wh_full_hour' => $w,
            'source' => $w === null ? null : ($r['basis'] ?? null),
            'gti_wm2' => $w === null ? null : ($r['gti_wm2'] ?? null),
            'valid' => $w !== null
        ];
    }
    return $out;
}
/** Stundenmittel als Watt mal Zeitanteil; nur bei vollstaendiger Abdeckung. */


private function dwPVPowerEnergyWindow(array $series, int $from, int $until): ?float
{
    if ($until <= $from) return 0.0;
    $covered = 0; $energyWh = 0.0;
    foreach ($series as $r) {
        $a = max($from, (int)$r['start_ts']);
        $b = min($until, (int)$r['end_ts']);
        if ($b <= $a) continue;
        if ($r['forecast_power_w'] === null) continue;
        $sec = $b-$a;
        $covered += $sec;
        $energyWh += $r['forecast_power_w']*$sec/3600;
    }
    if ($covered < $until-$from-1) return null;
    return round($energyWh / 1000.0, 3);
}
/** Zahlen fuer Symcon-Automationen plus gesonderter Gueltigkeitsstatus. */


private function dwPVPowerSummary(array $series, int $now): array
{
    $full = array_slice($series, 1, 24);
    $validCount = count(array_filter($full, static fn($r) => $r['valid']));
    $complete = count($full)===24 && $validCount===24;
    $current = $series[0]['forecast_power_w'] ?? null;
    $next = $series[1]['forecast_power_w'] ?? null;
    $peak = $complete ? max(array_map(static fn($r)=>$r['forecast_power_w'], $full)) : null;
    $energy = [];
    foreach ([1,3,6,12,24] as $hours) {
        $energy[(string)$hours] = $this->dwPVPowerEnergyWindow($series, $now, $now+$hours*3600);
    }
    // Die 24-Stunden-Komplett-Gueltigkeit erfordert auch die noch laufende Stunde,
    // da Steuerungen u.U. die rollierenden Ertragsfenster verwenden.
    $validRolling = $complete && $current !== null && $energy['24'] !== null;
    return [
        'valid' => $validRolling,
        'full_hours_available' => $validCount,
        'current_hour_mean_w' => $current,
        'next_full_hour_mean_w' => $next,
        'peak_full_hours_w' => $peak,
        'rolling_1h_kwh' => $energy['1'],
        'rolling_3h_kwh' => $energy['3'],
        'rolling_6h_kwh' => $energy['6'],
        'rolling_12h_kwh' => $energy['12'],
        'rolling_24h_kwh' => $energy['24'],
        'full_hours_begin_ts' => $series[1]['start_ts'] ?? null,
        'full_hours_end_ts' => $series[24]['end_ts'] ?? null,
        'forecast_model_1h' => $series[1]['source'] ?? null
    ];
}
/** Darstellung mit prognostizierten Stundenmitteln und zwei Modellkurven. */


private function dwPVPowerSvg(array $full): string
{
    if (!array_filter($full,static fn($r)=>$r['forecast_power_w']!==null)) {
        return '<div class="dwx-muted">Keine verwertbaren PV-Leistungswerte von ICON-D2/ECMWF vorhanden.</div>';
    }
    $w=940; $h=248; $l=51; $r=14; $top=12; $bottom=39;
    $pw=$w-$l-$r; $ph=$h-$top-$bottom; $n=count($full);
    $maxPower=500;
    foreach($full as $s) {
        foreach(['forecast_power_w','icon_power_w','ecmwf_power_w'] as $key) {
            if ($s[$key]!==null) $maxPower=max($maxPower,$s[$key]);
        }
    }
    $maxPower=(int)ceil($maxPower*1.13/500)*500;
    $x=static fn(int $i):float=>$l+($i+.5)*$pw/$n;
    $y=static fn(float $v):float=>$top+$ph*(1-$v/$maxPower);
    $svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$w.' '.$h.'" role="img" aria-label="24-Stunden-PV-Leistungsprognose in Watt">';
    for($i=0;$i<=4;$i++) {
        $value=$maxPower*$i/4; $yy=round($y($value),1);
        $svg.='<line x1="'.$l.'" x2="'.($w-$r).'" y1="'.$yy.'" y2="'.$yy.'" stroke="#343942" stroke-dasharray="3 6"/>';
        $svg.='<text x="'.($l-6).'" y="'.($yy+4).'" text-anchor="end" fill="#b0b7c2" font-size="11">'.$this->dwFmt($value,0).'</text>';
    }
    foreach ($full as $i=>$row) {
        $pos=$x($i);
        $val=$row['forecast_power_w'];
        if ($val!==null && $val>0) {
            $yy=$y($val); $bw=min(24,$pw/$n*.64);
            $x0=$pos-$bw/2;
            $label=date('d.m. H:i',$row['start_ts']).'–'.date('H:i',$row['end_ts']);
            $svg.='<rect data-dwd-point-key="'.$row['start_ts'].'" x="'.round($x0,1).'" y="'.round($yy,1).'" width="'.round($bw,1).'" height="'.round(max(1,$top+$ph-$yy),1).'" rx="2" fill="#eabb62" opacity="0.88"><title>'.$this->dwEsc($label.' · Prognose '.$this->dwFmt($val,0).' W · '.($row['source']??'unbekannt')).'</title></rect>';
        }
        if($i%3===0 || $i===$n-1) {
            $lab=date('H', $row['start_ts']).'–'.date('H',$row['end_ts']);
            $svg.='<text x="'.round($pos,1).'" y="'.($h-16).'" text-anchor="middle" fill="#bbc2cb" font-size="10">'.$lab.'</text>';
        }
        if($i>0 && date('Y-m-d',$row['start_ts'])!==date('Y-m-d',$full[$i-1]['start_ts'])) {
            $mark=$pos-$pw/$n/2;
            $svg.='<line x1="'.round($mark,1).'" x2="'.round($mark,1).'" y1="'.$top.'" y2="'.($top+$ph).'" stroke="#666d79" stroke-dasharray="3 3" />';
            $svg.='<text x="'.round($mark+6,1).'" y="'.($h-2).'" fill="#aeb7c3" font-size="10">'.date('d.m.', $row['start_ts']).'</text>';
        }
    }
    foreach ([['key'=>'icon_power_w','color'=>'#56d6b5','title'=>'ICON-D2'],
             ['key'=>'ecmwf_power_w','color'=>'#87abfa','title'=>'ECMWF IFS']] as $config) {
        $parts=[]; $part=[];
        foreach($full as $i=>$row) {
            $v=$row[$config['key']];
            if($v===null) {if($part) $parts[]=$part; $part=[];continue;}
            $part[]=[round($x($i),1),round($y($v),1),$i];
        }
        if($part) $parts[]=$part;
        foreach($parts as $segment) {
            $points=implode(' ',array_map(static fn($p)=>$p[0].','.$p[1],$segment));
            $svg.='<polyline points="'.$points.'" stroke="'.$config['color'].'" stroke-width="2" fill="none" stroke-dasharray="5 3" stroke-linejoin="round" stroke-linecap="round"/>';
            foreach($segment as $p) {
                $v=$full[$p[2]][$config['key']];
                $svg.='<circle data-dwd-point-key="'.$full[$p[2]]['start_ts'].'" cx="'.$p[0].'" cy="'.$p[1].'" r="2" fill="'.$config['color'].'"><title>'.$this->dwEsc($config['title'].' · '.date('d.m. H:i',$full[$p[2]]['start_ts']).' · '.$this->dwFmt($v,0).' W').'</title></circle>';
            }
        }
    }
    $svg.='<text x="'.($l+5).'" y="'.($top+13).'" font-size="10" fill="#b5bdc9">W · prognostizierte Stundenmittelwerte</text>';
    return $svg.'</svg>';
}


private function dwPVPowerHtml(array $series, array $summary, array $reading, float $factor,
    array $warnings, bool $warnOK, int $warnStamp, array $info, array $pvQuality): string
{
    $full=array_slice($series,1,24);
    $modelStamp=max((int)($info['icon']['ts']??0),(int)($info['ecmwf']['ts']??0));
    $html=$this->dwCSS().'<div class="dwx"><div class="dwx-head"><div><h2>⚡ PV-Leistungsprognose · 24 h</h2>'.
        '<div class="dwx-sub">'.$this->dwEsc($this->setting('DW_ORT')).' · '.$this->dwPvSpecs(true).' · Watt je volle Stunde · ICON-D2 / ECMWF</div></div>'.
        ''.'</div>';
    if($pvQuality['code']===1) $html.='<div class="dwx-tiny">Wettermodell-Daten innerhalb der Gueltigkeitsfrist; PV-Automationsqualitaet: 1 (normal).</div>';
    if($pvQuality['code']===2) $html.='<div class="dwx-notice"><b>Prognose aus Cache / Ersatzmodell nutzbar:</b> '.$this->dwEsc($pvQuality['details']).'. Automationen koennen den Qualitaetswert 2 gezielt beruecksichtigen.</div>';
    if($pvQuality['code']===0) $html.='<div class="dwx-errorbox">PV-Automationsdaten ungueltig (Qualitaet 0). Leistungswerte werden vorsorglich auf 0 gesetzt.</div>';
    if(!$summary['valid']) {
        $html.='<div class="dwx-errorbox"><strong>Prognose nicht vollständig – nicht für Automationen verwenden.</strong><br>'.
            'Vollständige Stunden: '.(int)$summary['full_hours_available'].'/24. ' .
            'Prüfe den ICON-D2-/ECMWF-Abruf und die Lizenz. Fehlende Werte werden nicht als 0 W dargestellt.</div>';
    }
    $actual = $reading['power']!==null ? round($reading['power']*1000) : null;
    $html.='<div class="dwx-stats">'.
        '<div class="dwx-stat"><label>⚡ PV-Leistung live (Messung)</label><strong>'.'<span data-dwd-live="power_w" data-dwd-digits="0">'.$this->dwFmt($actual,0).'</span> <small>W</small></strong></div>'.
        '<div class="dwx-stat"><label>🌤️ Aktuelle Stunde (Ø Prognose)</label><strong>'.$this->dwFmt($summary['current_hour_mean_w'],0).' <small>W</small></strong></div>'.
        '<div class="dwx-stat"><label>⏭️ Nächste volle Stunde (Ø)</label><strong>'.$this->dwFmt($summary['next_full_hour_mean_w'],0).' <small>W</small></strong></div>'.
        '<div class="dwx-stat"><label>📈 Spitzen-Stundenmittel nächste 24 h</label><strong>'.$this->dwFmt($summary['peak_full_hours_w'],0).' <small>W</small></strong></div>'.
        '<div class="dwx-stat"><label>🔋 Ertrag nächste 3 h ab jetzt</label><strong>'.$this->dwFmt($summary['rolling_3h_kwh'],2).' <small>kWh</small></strong></div>'.
        '<div class="dwx-stat"><label>🔌 Ertrag nächste 6 h ab jetzt</label><strong>'.$this->dwFmt($summary['rolling_6h_kwh'],2).' <small>kWh</small></strong></div>'.
        '<div class="dwx-stat"><label>☀️ Ertrag nächste 24 h ab jetzt</label><strong>'.$this->dwFmt($summary['rolling_24h_kwh'],2).' <small>kWh</small></strong></div>'.
        '<div class="dwx-stat"><label>🧠 Kalibrierfaktor</label><strong>'.$this->dwFmt($factor,3).' <small>×</small></strong></div>'.
        '</div>';
    $html.='<section class="dwx-chart-block"><div class="dwx-chart-head"><h3>📊 Erwartete PV-Leistung</h3>'.
        '<span>nächste 24 vollständige Stunden · Mittelwert W</span></div>'.
        '<div class="dwx-chart-scroll">'.$this->dwPVPowerSvg($full).'</div></section>'.
        '<div class="dwx-legend"><span><i style="background:#eabb62"></i>PV-Prognose (gewähltes Modell)</span>'.
        '<span><i style="background:#56d6b5"></i>DWD ICON-D2</span>'.
        '<span><i style="background:#87abfa"></i>ECMWF IFS</span></div>';
    $html.='<section class="dwx-chart-block"><div class="dwx-chart-head"><h3>🕒 Stundenwerte für Planung und KNX</h3>'.
        '<span>Watt = Durchschnitt im angegebenen Zeitfenster</span></div>'.
        '<div class="dwx-hourtable"><table><thead><tr><th>Zeitraum</th><th>Prognose</th><th>ICON-D2</th><th>ECMWF</th><th>Quelle</th></tr></thead><tbody>';
    foreach($full as $row) {
        $label=date('D d.m. H:i',$row['start_ts']).'–'.date('H:i',$row['end_ts']);
        $label=str_replace(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'],['Mo','Di','Mi','Do','Fr','Sa','So'],$label);
        $html.='<tr><td>'.$this->dwEsc($label).'</td><td class="dwx-solar">'.$this->dwFmt($row['forecast_power_w'],0).' W</td>'.
            '<td>'.$this->dwFmt($row['icon_power_w'],0).' W</td><td>'.$this->dwFmt($row['ecmwf_power_w'],0).' W</td>'.
            '<td class="dwx-source">'.$this->dwEsc($row['source']??'keine Daten').'</td></tr>';
    }
    $html.='</tbody></table></div></section>';
    $html.='<div class="dwx-tiny">Leistung in Watt ist die <b>durchschnittlich erwartete PV-Erzeugung einer vollen Stunde</b>, '.
        'keine Echtzeitprognose oder garantierte Überschussleistung. Die Live-Messung wird getrennt angezeigt. '.
        '24 Tabellenstunden beginnen mit der nächsten vollen Stunde; die laufende Stunde steht oben separat. '.
        'Für rollierende kWh-Werte ab jetzt werden die angefangene und die letzte Teilstunde anteilig berücksichtigt.<br>'.
        'Berechnung: geneigte Einstrahlung (GTI) × '.$this->dwFmt($this->setting('DW_PV_KWP'),1).' kWp × PR ('.$this->dwFmt($this->setting('DW_PV_PR')*100,0).' %) × Lernfaktor ('.$this->dwFmt($factor,3).'×)'.
        ($this->setting('DW_PV_AC_LIMIT_W')>0?' · auf '.$this->dwFmt($this->setting('DW_PV_AC_LIMIT_W'),0).' W AC begrenzt':'').'. '.
        'Keine direkte Schaltung von Verbrauchern nur nach dieser Vorhersage; für Wallbox/KNX auch Echtzeit-PV-Leistung, '.
        'Hausverbrauch, Speicherstand und Prognosegültigkeit berücksichtigen. ' .
        'Letzter erfolgreicher Modellabruf: '.($modelStamp>0?date('d.m. H:i',$modelStamp).' Uhr':'keiner').'.</div>';
    $html.='<div class="dwx-footer">'.$this->dwOpenMeteoCredit().
        ' · © <a href="https://www.dwd.de/" target="_blank" rel="noopener">Deutscher Wetterdienst</a>'.
        ' · MOSMIX bleibt Wetter-Grundlage; GTI stammt aus den Zusatzmodellen.</div>';
    return $html.'</div>';
}


}
