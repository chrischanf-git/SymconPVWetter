<?php
declare(strict_types=1);

require_once __DIR__ . '/../libs/ForecastEngine.php';
require_once __DIR__ . '/../libs/Theme.php';
require_once __DIR__ . '/../libs/SEMWeatherBridge.php';
require_once __DIR__ . '/WeatherArchive.php';

/**
 * Instanzfähiges DWD MOSMIX / ICON-D2 / ECMWF Wetter- und PV-Modul.
 * Basiert auf dem bisherigen Standalone-Skript V3.5.
 * Minimum: IP-Symcon 8.1 wegen IPSModuleStrict + nativen WebHooks.
 */
class DWDWeather extends IPSModuleStrict
{
    use DWDWeatherEngine;
    use DWDWeatherTheme;
    use DWDWeatherArchive; // DWD-WEATHER-ARCHIVE-125
    use DWDSEMWeatherBridge;

    private const PREFIX = 'DWDW';

    private const PROPERTY_TYPES = ['DW_MAP_LOCATION'=>'String', 'DW_ORT'=>'String', 'DW_LAT'=>'Float', 'DW_LON'=>'Float', 'DW_HOEHE_M'=>'Integer', 'DW_WARNCELL_ID'=>'String', 'DW_WARNGEBIET_NAME'=>'String', 'DW_STATION_MANUELL'=>'String', 'DW_FALLBACK_STATION'=>'String', 'DW_FALLBACK_NAME'=>'String', 'DW_TAGE'=>'Integer', 'DW_STUNDEN'=>'Integer', 'DW_PV_KWP'=>'Float', 'DW_PV_TILT'=>'Integer', 'DW_PV_AZIMUTH'=>'Integer', 'DW_PV_PR'=>'Float', 'DW_PV_AC_LIMIT_W'=>'Integer', 'DW_VISU_ID'=>'Integer', 'DW_MANUELL_MIN_ABSTAND_S'=>'Integer', 'DW_HTTP_TIMEOUT_S'=>'Integer', 'DW_HTTP_RETRY_PAUSE_MS'=>'Integer', 'DW_OM_ENABLE'=>'Boolean', 'DW_OM_API_KEY'=>'String', 'DW_OM_PRIVATE_USE_ONLY'=>'Boolean', 'DW_PV_ID_TAGESERTRAG'=>'Integer', 'DW_PV_ID_GESAMTERTRAG'=>'Integer', 'DW_PV_ID_LEISTUNG'=>'Integer', 'DW_PV_UNIT_TAGESERTRAG'=>'String', 'DW_PV_UNIT_GESAMTERTRAG'=>'String', 'DW_PV_UNIT_LEISTUNG'=>'String', 'DW_PV_LERN_MIN_TAGE'=>'Integer', 'DW_PV_HISTORIE_TAGE'=>'Integer', 'DW_PV_MESSINTERVALL_MIN'=>'Integer', 'DW_AUSSENTEMP_SENSOREN'=>'String', 'DW_PV_LIVE_MIN_S'=>'Integer', 'DW_PV_LIVE_DELTA_W'=>'Integer', 'DW_PV_LIVE_FORCE_S'=>'Integer', 'DW_PV_LIVE_DAY_S'=>'Integer', 'DW_PV_LIVE_TOTAL_S'=>'Integer', 'DW_ARCHIVE_ENABLED'=>'Boolean', 'DW_ARCHIVE_ID'=>'Integer', 'DW_ARCHIVE_TEMP_IST'=>'Boolean', 'DW_ARCHIVE_TEMP_PROGNOSE'=>'Boolean', 'DW_ARCHIVE_REGEN'=>'Boolean', 'DW_ARCHIVE_REGEN_PROB'=>'Boolean', 'DW_ARCHIVE_SONNEN_MIN'=>'Boolean', 'DW_ARCHIVE_WIND'=>'Boolean', 'DW_ARCHIVE_WOLKEN'=>'Boolean', 'DW_ARCHIVE_GHI'=>'Boolean', 'DW_UI_THEME'=>'String', 'DW_UI_ACCENT'=>'String'];
    // 0 in den erweiterten Feldern bedeutet: keine individuelle Vorgabe.
    // Die Betriebswerte gelten intern, ohne die Instanzkonfiguration vorzubelegen.
    private const INTERNAL_DEFAULTS = [
        'DW_TAGE' => 10,
        'DW_STUNDEN' => 24,
        'DW_MANUELL_MIN_ABSTAND_S' => 90,
        'DW_HTTP_TIMEOUT_S' => 20,
        'DW_HTTP_RETRY_PAUSE_MS' => 1500,
        'DW_PV_LERN_MIN_TAGE' => 5,
        'DW_PV_HISTORIE_TAGE' => 120,
        'DW_PV_MESSINTERVALL_MIN' => 5,
        'DW_PV_LIVE_MIN_S' => 5,
        'DW_PV_LIVE_DELTA_W' => 50,
        'DW_PV_LIVE_FORCE_S' => 30,
        'DW_PV_LIVE_DAY_S' => 30,
        'DW_PV_LIVE_TOTAL_S' => 60,
    ];
    private const PV_LIVE_VM_UPDATE = 10603;
    private const OUTDOOR_BEGIN = '<!-- DWDW_OUTDOOR_BEGIN -->';
    private const OUTDOOR_END = '<!-- DWDW_OUTDOOR_END -->';
    private const OUTDOOR_MAX_AGE_SECONDS = 3600;
    private array $ids = [];

    public function Create(): void
    {
        parent::Create();
        // Native Symcon-Hauptkachel ueber HTML-SDK; sieben HTML-Variablen bleiben erhalten.
        // Wert 1 ist ab Symcon 7.1 als INSTANCE_VISUALIZATION_TYPE_HTML definiert.
        $this->SetVisualizationType(1);
        $this->RegisterPropertyString('DW_MAP_LOCATION', '{"latitude":0,"longitude":0}');
        $this->RegisterPropertyString('DW_ORT', '');
        $this->RegisterPropertyFloat('DW_LAT', 0.0);
        $this->RegisterPropertyFloat('DW_LON', 0.0);
        $this->RegisterPropertyInteger('DW_HOEHE_M', 0);
        $this->RegisterPropertyString('DW_WARNCELL_ID', '');
        $this->RegisterPropertyString('DW_WARNGEBIET_NAME', '');
        $this->RegisterPropertyString('DW_STATION_MANUELL', '');
        $this->RegisterPropertyString('DW_FALLBACK_STATION', '');
        $this->RegisterPropertyString('DW_FALLBACK_NAME', '');
        $this->RegisterPropertyInteger('DW_TAGE', 0);
        $this->RegisterPropertyInteger('DW_STUNDEN', 0);
        $this->RegisterPropertyFloat('DW_PV_KWP', 0.0);
        $this->RegisterPropertyInteger('DW_PV_TILT', 0);
        $this->RegisterPropertyInteger('DW_PV_AZIMUTH', 0);
        $this->RegisterPropertyFloat('DW_PV_PR', 0.0);
        $this->RegisterPropertyInteger('DW_PV_AC_LIMIT_W', 0);
        $this->RegisterPropertyInteger('DW_VISU_ID', 0);
        $this->RegisterPropertyInteger('DW_MANUELL_MIN_ABSTAND_S', 0);
        $this->RegisterPropertyInteger('DW_HTTP_TIMEOUT_S', 0);
        $this->RegisterPropertyInteger('DW_HTTP_RETRY_PAUSE_MS', 0);
        $this->RegisterPropertyBoolean('DW_OM_ENABLE', false);
        $this->RegisterPropertyString('DW_OM_API_KEY', '');
        $this->RegisterPropertyBoolean('DW_OM_PRIVATE_USE_ONLY', false);
        $this->RegisterPropertyInteger('DW_PV_ID_TAGESERTRAG', 0);
        $this->RegisterPropertyInteger('DW_PV_ID_GESAMTERTRAG', 0);
        $this->RegisterPropertyInteger('DW_PV_ID_LEISTUNG', 0);
        $this->RegisterPropertyString('DW_PV_UNIT_TAGESERTRAG', '');
        $this->RegisterPropertyString('DW_PV_UNIT_GESAMTERTRAG', '');
        $this->RegisterPropertyString('DW_PV_UNIT_LEISTUNG', '');
        $this->RegisterPropertyInteger('DW_PV_LERN_MIN_TAGE', 0);
        $this->RegisterPropertyInteger('DW_PV_HISTORIE_TAGE', 0);
        $this->RegisterPropertyInteger('DW_PV_MESSINTERVALL_MIN', 0);
        $this->RegisterPropertyString('DW_AUSSENTEMP_SENSOREN', '[]');
        // Bestehende Instanzen behalten beim Update ihre urspruengliche dunkle Optik.
        $this->RegisterPropertyString('DW_UI_THEME', 'dark');
        $this->RegisterPropertyString('DW_UI_ACCENT', '#E3BB75');
        // 0 = interner Default: stromsparende, ereignisgesteuerte Anzeige.
        $this->RegisterPropertyInteger('DW_PV_LIVE_MIN_S', 0);
        $this->RegisterPropertyInteger('DW_PV_LIVE_DELTA_W', 0);
        $this->RegisterPropertyInteger('DW_PV_LIVE_FORCE_S', 0);
        $this->RegisterPropertyInteger('DW_PV_LIVE_DAY_S', 0);
        $this->RegisterPropertyInteger('DW_PV_LIVE_TOTAL_S', 0);
        // Wetter-Archiv: opt-in, kein Logging ohne Benutzerauswahl.
        $this->RegisterPropertyBoolean('DW_ARCHIVE_ENABLED', false);
        $this->RegisterPropertyInteger('DW_ARCHIVE_ID', 0);
        $this->RegisterPropertyBoolean('DW_ARCHIVE_TEMP_IST', false);
        $this->RegisterPropertyBoolean('DW_ARCHIVE_TEMP_PROGNOSE', false);
        $this->RegisterPropertyBoolean('DW_ARCHIVE_REGEN', false);
        $this->RegisterPropertyBoolean('DW_ARCHIVE_REGEN_PROB', false);
        $this->RegisterPropertyBoolean('DW_ARCHIVE_SONNEN_MIN', false);
        $this->RegisterPropertyBoolean('DW_ARCHIVE_WIND', false);
        $this->RegisterPropertyBoolean('DW_ARCHIVE_WOLKEN', false);
        $this->RegisterPropertyBoolean('DW_ARCHIVE_GHI', false);
        $this->RegisterPropertyInteger('LegacyCategoryID', 0);
        $this->RegisterAttributeString('ControlToken', '');
        $this->RegisterAttributeInteger('LastManual', 0);
        $this->RegisterAttributeString('ConfigFingerprint', '');
        $this->RegisterAttributeBoolean('LegacyImported', false);
        $this->RegisterAttributeString('ResolvedMapLocation', '');
        $this->RegisterAttributeString('ResolvedLocationSummary', '');
        $this->RegisterAttributeString('PvLiveSubscriptions', '[]');
        $this->RegisterAttributeString('WeatherArchiveManaged', '{}');
        $this->RegisterAttributeInteger('WeatherArchiveSnapshotHour', 0);

        $this->RegisterTimer('ForecastTimer', 0, 'DWDW_ForecastTick($_IPS[\'TARGET\']);');
        $this->RegisterTimer('WarningTimer', 0, 'DWDW_WarningTick($_IPS[\'TARGET\']);');
        $this->RegisterTimer('MeasureTimer', 0, 'DWDW_MeasureTick($_IPS[\'TARGET\']);');
        $this->RegisterTimer('OutdoorTempTimer', 0, 'DWDW_OutdoorTempTick($_IPS[\'TARGET\']);');
        $this->RegisterTimer('PvLiveTimer', 0, 'DWDW_PvLiveTick($_IPS[\'TARGET\']);');
        $this->RegisterTimer('BootstrapTimer', 0, 'DWDW_BootTick($_IPS[\'TARGET\']);');
        $this->RegisterTimer('ManualTimer', 0, 'DWDW_ManualTick($_IPS[\'TARGET\']);');
        // Der eigene WebHook ist pro Instanz eindeutig und wird beim Loeschen freigegeben.
        $this->RegisterHook($this->hookName());
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->dwWeatherArchiveConfigure();
        if (!$this->configurationValid()) {
            foreach (['ForecastTimer', 'WarningTimer', 'MeasureTimer', 'OutdoorTempTimer', 'PvLiveTimer', 'BootstrapTimer', 'ManualTimer'] as $timer) {
                $this->SetTimerInterval($timer, 0);
            }
            $this->dwPvLiveSubscriptions(false);
            $this->SetBuffer('PvLiveState', '');
            $this->invalidateAutomationOutputs();
            $this->dwSEMWeatherPublish([], [], time());
            $this->SetStatus(201);
            return;
        }
        if (!preg_match('~^[a-f0-9]{64}$~', $this->ReadAttributeString('ControlToken'))) {
            $this->WriteAttributeString('ControlToken', bin2hex(random_bytes(32)));
        }
        $this->ids = $this->ensureVariables();
        $this->dwRethemeCachedTiles();
        $this->dwPvLiveSubscriptions(true);
        $this->SetTimerInterval('PvLiveTimer', 0);
        $this->SetBuffer('PvLiveState', '');
        $this->RegisterHook($this->hookName());
        $fingerprint = hash('sha256', json_encode([
            $this->setting('DW_LAT'), $this->setting('DW_LON'), $this->setting('DW_HOEHE_M'),
            $this->setting('DW_STATION_MANUELL'), $this->setting('DW_WARNCELL_ID'),
            $this->setting('DW_PV_KWP'), $this->setting('DW_PV_TILT'),
            $this->setting('DW_PV_AZIMUTH'), $this->setting('DW_PV_PR'),
            $this->setting('DW_PV_AC_LIMIT_W'), $this->setting('DW_PV_ID_TAGESERTRAG'),
            $this->setting('DW_PV_ID_GESAMTERTRAG'), $this->setting('DW_PV_ID_LEISTUNG'),
            $this->setting('DW_PV_UNIT_TAGESERTRAG'), $this->setting('DW_PV_UNIT_GESAMTERTRAG'),
            $this->setting('DW_PV_UNIT_LEISTUNG'),
        ], JSON_THROW_ON_ERROR));
        $previous = $this->ReadAttributeString('ConfigFingerprint');
        if ($previous !== '' && $previous !== $fingerprint) {
            $this->clearLocationAndPvState();
            $this->dwLog('Standort/PV-Konfiguration geaendert: Prognosecache und Lernstatistik zurueckgesetzt.');
        }
        $this->WriteAttributeString('ConfigFingerprint', $fingerprint);
        // Sofortige SEM-Schnittstelle aus bestehenden Quellen-Caches erstellen.
        // Weder Web-Requests noch zusaetzliche Timer erforderlich.
        $this->dwSEMWeatherPublishCached();
        $this->SetSummary($this->setting('DW_ORT') . ' | ' . $this->setting('DW_PV_KWP') . ' kWp');
        $this->SetTimerInterval('ForecastTimer', 3 * 3600 * 1000);
        $this->SetTimerInterval('WarningTimer', 15 * 60 * 1000);
        $this->SetTimerInterval('MeasureTimer', max(1, (int)$this->setting('DW_PV_MESSINTERVALL_MIN')) * 60 * 1000);
        $this->SetTimerInterval('BootstrapTimer', 5 * 1000);
        // 60-Sekunden-Timer pruft die Frische lokaler Sensoren, ohne DWD-Downloads auszulosen.
        $this->SetTimerInterval('OutdoorTempTimer', $this->outdoorSensorIds() ? 60 * 1000 : 0);
        $this->SetStatus(102);
        $this->OutdoorTempTick();
        $this->dwPushVisualizationPayload($this->dashboardPayload());
    }

    /**
     * Kartenauswahl in der Konsole. Die Position kommt direkt aus dem
     * SelectLocation-Feld (auch wenn das Formular noch nicht gespeichert wurde).
     * Nur auf ausdruecklichen Klick: keine Geo-Abfragen im Hintergrundbetrieb.
     *
     * Rueckgabe ist eine Kurzmeldung fuer das Konfigurationsformular.
     */
    public function ResolveLocation(string $locationJson): string
    {
        $coords = self::decodeMapLocation($locationJson);
        if ($coords === null) {
            return 'Bitte zuerst auf der Karte einen gueltigen Standort auswaehlen.';
        }
        [$lat, $lon] = $coords;
        $key = sprintf('%.5f,%.5f', $lat, $lon);
        if ($this->ReadAttributeString('ResolvedMapLocation') === $key) {
            return 'Standort bereits ermittelt: ' . $this->ReadAttributeString('ResolvedLocationSummary');
        }
        if (!IPS_SemaphoreEnter('DWDW_LOCATION_' . $this->InstanceID, 1000)) {
            return 'Standortsuche laeuft bereits. Bitte spaeter erneut versuchen.';
        }
        try {
            // Kein altes Warngebiet von einem anderen Standort uebernehmen.
            $place = '';
            $district = '';
            $warning = null;
            $height = null;
            $notes = [];
            try {
                $reverse = $this->dwReverseLocation($lat, $lon);
                $address = $reverse['address'] ?? [];
                if (!is_array($address)) $address = [];
                if (!in_array(strtolower((string)($address['country_code'] ?? '')), ['de'], true)) {
                    $notes[] = 'DWD-Warnungen nur fuer Deutschland verfuegbar';
                } else {
                    $district = trim((string)($address['county'] ?? $address['state_district'] ?? ''));
                    if ($district === '') {
                        $district = trim((string)($address['city'] ?? ''));
                        if ($district !== '') $district = 'Stadt ' . $district;
                    }
                    try {
                        $warning = $this->dwFindWarnCellForDistrict($district);
                    } catch (Throwable $e) {
                        $notes[] = 'Warngebiet konnte nicht online ermittelt werden';
                        $this->SendDebug('Standort/Warngebiet', $e->getMessage(), 0);
                    }
                }
                $place = trim((string)($address['city'] ?? $address['town'] ?? $address['village']
                    ?? $address['municipality'] ?? $address['hamlet'] ?? $address['suburb'] ?? ''));
                $postal = trim((string)($address['postcode'] ?? ''));
                if ($place !== '' && preg_match('/^\d{5}$/', $postal)) $place .= ' (' . $postal . ')';
                if ($place === '') $notes[] = 'Ortsname muss noch kontrolliert werden';
            } catch (Throwable $e) {
                $notes[] = 'Ortsnamenssuche nicht erreichbar: bitte Ort manuell ergaenzen';
                $this->SendDebug('Standort/Rueckwaertssuche', $e->getMessage(), 0);
            }
            // Die DWD-Stationshoehe ist eine NAeHERUNG; keine Punkt-Hoehenmessung.
            try {
                $height = $this->dwNearestStationHeight($lat, $lon);
            } catch (Throwable $e) {
                $notes[] = 'Standorthoehe nicht ermittelt (optional)';
                $this->SendDebug('Standort/Hoehe', $e->getMessage(), 0);
            }
            // Zuerst Karte/Koordinaten sichern, dann ermittelte Standortdaten.
            // Wenn Namens-/Warngebietserkennung scheitert, NICHT mit den
            // Angaben der vorherigen Position weiterarbeiten.
            IPS_SetProperty($this->InstanceID, 'DW_MAP_LOCATION', json_encode([
                'latitude' => $lat, 'longitude' => $lon
            ], JSON_THROW_ON_ERROR));
            IPS_SetProperty($this->InstanceID, 'DW_LAT', $lat);
            IPS_SetProperty($this->InstanceID, 'DW_LON', $lon);
            IPS_SetProperty($this->InstanceID, 'DW_ORT', $place);
            IPS_SetProperty($this->InstanceID, 'DW_WARNCELL_ID', $warning['id'] ?? '');
            IPS_SetProperty($this->InstanceID, 'DW_WARNGEBIET_NAME', $warning['name'] ?? '');
            IPS_SetProperty($this->InstanceID, 'DW_HOEHE_M', $height ?? 0);
            // Ueberreste manueller Stationen koennen den neuen Standort stoeren.
            IPS_SetProperty($this->InstanceID, 'DW_STATION_MANUELL', '');
            IPS_SetProperty($this->InstanceID, 'DW_FALLBACK_STATION', '');
            IPS_SetProperty($this->InstanceID, 'DW_FALLBACK_NAME', '');
            $this->WriteAttributeString('ResolvedMapLocation', $key);
            $summary = 'Karte: ' . $key . ' | Ort: ' . ($place ?: 'offen') .
                ' | Warngebiet: ' . ($warning['name'] ?? 'manuell pruefen') .
                ' | Hoehe: ' . ($height === null ? 'nicht ermittelt' : '~' . $height . ' m (Stationswert)');
            if ($notes) $summary .= ' | Hinweise: ' . implode('; ', $notes);
            $this->WriteAttributeString('ResolvedLocationSummary', $summary);
            IPS_ApplyChanges($this->InstanceID);
            return $summary . '. Formular bitte neu oeffnen und pruefen.';
        } finally {
            IPS_SemaphoreLeave('DWDW_LOCATION_' . $this->InstanceID);
        }
    }

    /** Strikt validierte Symcon-SelectLocation-Koordinaten. */
    public static function decodeMapLocation(string $json): ?array
    {
        $value = json_decode($json, true);
        if (!is_array($value) || !isset($value['latitude'], $value['longitude']) ||
            !is_numeric($value['latitude']) || !is_numeric($value['longitude'])) return null;
        $lat = (float)$value['latitude'];
        $lon = (float)$value['longitude'];
        if (!is_finite($lat) || !is_finite($lon) || $lat <= -90 || $lat >= 90 ||
            $lon <= -180 || $lon >= 180 || $lat == 0.0 || $lon == 0.0) return null;
        return [round($lat, 6), round($lon, 6)];
    }

    /**
     * Pro bewusstem Klick hoechstens EINE Reverse-Anfrage an Nominatim.
     * Anbieterregel: max. 1 Anfrage/s pro Installation, eigener User-Agent,
     * kein Autocomplete, keine periodischen Anfragen. OSM/ODbL-Attribution im Formular.
     */
    protected function dwReverseLocation(float $lat, float $lon): array
    {
        $url = 'https://nominatim.openstreetmap.org/reverse?' . http_build_query([
            'format' => 'jsonv2', 'lat' => $lat, 'lon' => $lon,
            'zoom' => 10, 'addressdetails' => 1, 'accept-language' => 'de'
        ], '', '&', PHP_QUERY_RFC3986);
        // Installationweit synchronisieren (auch ueber mehrere Modulinstanzen).
        $path = sys_get_temp_dir() . '/dwdweather_nominatim_geocode.lock';
        $handle = @fopen($path, 'c+');
        if ($handle === false) throw new RuntimeException('Nominatim-Sperrdatei nicht anlegbar');
        try {
            if (!flock($handle, LOCK_EX)) throw new RuntimeException('Nominatim-Sperre nicht moeglich');
            $content = stream_get_contents($handle);
            $last = is_string($content) ? (float)trim($content) : 0.0;
            $wait = 1.1 - (microtime(true) - $last);
            if ($wait > 0) usleep((int)($wait * 1000000));
            rewind($handle); ftruncate($handle, 0);
            fwrite($handle, sprintf('%.6f', microtime(true)));
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN); fclose($handle);
        }
        $raw = $this->dwLocationHttp($url, 300000, true);
        $json = json_decode($raw, true);
        if (!is_array($json) || !isset($json['address']) || !is_array($json['address'])) {
            throw new RuntimeException('Ortsdaten nicht lesbar');
        }
        return $json;
    }

    protected function dwLocationHttp(string $url, int $maxBytes, bool $nominatim = false): string
    {
        $agent = $nominatim
            ? 'DWDWeather-IPSymcon/1.0.3 (IP-Symcon Standortauswahl; https://www.symcon.de)'
            : 'DWDWeather-IPSymcon/1.0.3';
        $ctx = stream_context_create(['http' => [
            'method' => 'GET', 'timeout' => 8, 'ignore_errors' => false,
            'header' => "User-Agent: {$agent}\r\nAccept: application/json,text/plain,*/*\r\n"
        ], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $raw = @file_get_contents($url, false, $ctx, 0, $maxBytes + 1);
        if (!is_string($raw) || $raw === '' || strlen($raw) > $maxBytes) {
            throw new RuntimeException('Standort-Webdienst nicht erreichbar oder Antwort ungueltig');
        }
        return $raw;
    }

    /** Warncell-ID nur setzen, wenn sie mit dem DWD-Gebiet eindeutig uebereinstimmt. */
    protected function dwFindWarnCellForDistrict(string $district): ?array
    {
        if ($district === '') return null;
        // OFFLINE-Fallback fuer eindeutig benannte, amtliche sächsische Warnkreise.
        $known = [
            'erzgebirgskreis' => ['id' => '114521000', 'name' => 'Erzgebirgskreis'],
            'stadt chemnitz' => ['id' => '114511000', 'name' => 'Stadt Chemnitz'],
            'stadt dresden' => ['id' => '114612000', 'name' => 'Stadt Dresden'],
            'stadt leipzig' => ['id' => '114713000', 'name' => 'Stadt Leipzig'],
            'kreis leipzig' => ['id' => '114729000', 'name' => 'Kreis Leipzig'],
            'kreis meissen' => ['id' => '114627000', 'name' => 'Kreis Meißen'],
        ];
        $key = self::dwNormalizeCounty($district);
        if (isset($known[$key])) return $known[$key];
        // DWD-Verzeichnis enthielt alle WarncellIDs; CSV-Spalten variieren ueber Versionen.
        $url = 'https://www.dwd.de/DE/leistungen/opendata/help/warnungen/cap_warncellids_csv.csv';
        $csv = $this->dwLocationHttp($url, 4000000);
        return self::dwWarnCellFromCsv($csv, $district);
    }

    public static function dwNormalizeCounty(string $name): string
    {
        // Kein mbstring erforderlich; Umlaute vor ASCII-Kleinschreibung umsetzen.
        $name = trim(strtr($name, [
            'Ä'=>'Ae', 'Ö'=>'Oe', 'Ü'=>'Ue', 'ẞ'=>'Ss',
            'ä'=>'ae', 'ö'=>'oe', 'ü'=>'ue', 'ß'=>'ss'
        ]));
        $name = strtolower($name);
        $name = preg_replace('/\s*\([^)]*\)/u', '', $name);
        $name = preg_replace('/[^a-z0-9]+/', ' ', $name);
        return trim((string)$name);
    }

    /** Offizielle DWD-Liste: bei mehrdeutigen Kreisteilen KEINE automatische Entwarnung. */
    public static function dwWarnCellFromCsv(string $csv, string $district): ?array
    {
        $target = self::dwNormalizeCounty($district);
        if ($target === '') return null;
        $found = [];
        foreach (preg_split('/\R/', $csv) as $line) {
            if (strlen($line) > 1000) continue;
            $separator = substr_count($line, ';') >= 1 ? ';' :
                (substr_count($line, "\t") >= 1 ? "\t" : ',');
            $fields = str_getcsv($line, $separator);
            $id = '';
            foreach ($fields as $field) {
                if (preg_match('/^(?:1|9)\d{8}$/', trim($field))) {
                    $id = trim($field);
                    break;
                }
            }
            if ($id === '') continue;
            foreach ($fields as $field) {
                $name = trim($field);
                if ($name === '' || preg_match('/^\d+$/', $name)) continue;
                if (self::dwNormalizeCounty($name) === $target) {
                    $found[$id] = ['id' => $id, 'name' => $name];
                    break;
                }
            }
        }
        // Landkreis-Unterteilungen oder Namensgleichheiten: manuell pruefen.
        return count($found) === 1 ? reset($found) : null;
    }

    /** Naechste MOSMIX-Kataloghoehe (nur grobe Naeherung fuer die Kartenposition). */
    protected function dwNearestStationHeight(float $lat, float $lon): ?int
    {
        $catalog = $this->dwLocationHttp(
            'https://www.dwd.de/DE/leistungen/met_verfahren_mosmix/mosmix_stationskatalog.cfg?view=nasPublication&nn=16102',
            1200000
        );
        $nearestKm = INF;
        $height = null;
        foreach (preg_split('/\R/', $catalog) as $line) {
            $cols = preg_split('/\s+/', trim($line));
            if (count($cols) < 6 || !preg_match('/^[A-Za-z0-9]{4,7}$/', $cols[0])) continue;
            $n = count($cols);
            $y = $this->dwDegreesMinutes($cols[$n - 3]);
            $x = $this->dwDegreesMinutes($cols[$n - 2]);
            $h = is_numeric($cols[$n - 1]) ? (int)$cols[$n - 1] : null;
            if ($x === null || $y === null || $h === null) continue;
            $distance = $this->dwKm($lat, $lon, $y, $x);
            if ($distance < $nearestKm) {
                $nearestKm = $distance;
                $height = $h;
            }
        }
        return $nearestKm <= 50.0 ? $height : null;
    }

    private function configurationValid(): bool
    {
        $lat = (float)$this->setting('DW_LAT');
        $lon = (float)$this->setting('DW_LON');
        $kwp = (float)$this->setting('DW_PV_KWP');
        $pr = (float)$this->setting('DW_PV_PR');
        return trim((string)$this->setting('DW_ORT')) !== ''
            && is_finite($lat) && $lat >= -90 && $lat <= 90 && $lat != 0.0
            && is_finite($lon) && $lon >= -180 && $lon <= 180 && $lon != 0.0
            && trim((string)$this->setting('DW_WARNCELL_ID')) !== ''
            && trim((string)$this->setting('DW_WARNGEBIET_NAME')) !== ''
            && is_finite($kwp) && $kwp > 0
            && $this->setting('DW_PV_TILT') >= 0 && $this->setting('DW_PV_TILT') <= 90
            && $this->setting('DW_PV_AZIMUTH') >= -180 && $this->setting('DW_PV_AZIMUTH') <= 180
            && is_finite($pr) && $pr > 0 && $pr <= 1
            && (int)$this->setting('DW_PV_ID_TAGESERTRAG') > 0
            && (int)$this->setting('DW_PV_ID_GESAMTERTRAG') > 0
            && (int)$this->setting('DW_PV_ID_LEISTUNG') > 0
            && in_array($this->setting('DW_PV_UNIT_TAGESERTRAG'), ['Wh','kWh'], true)
            && in_array($this->setting('DW_PV_UNIT_GESAMTERTRAG'), ['Wh','kWh'], true)
            && in_array($this->setting('DW_PV_UNIT_LEISTUNG'), ['W','kW'], true);
    }

    private function invalidateAutomationOutputs(): void
    {
        // Bestehende Instanz: bei unvollstaendiger Konfiguration ALTE Freigaben sperren.
        // Keine Caches und insbesondere keine Lerndaten loeschen.
        $invalid = [
            'DWD_PV_LEISTUNG_24H_VALID' => false,
            'DWD_PV_VALID' => false,
            'DWD_PV_7D_VALID' => false,
            'DWD_PV_MORGEN_VALID' => false,
            'DWD_PV_HEUTE_ERWARTET_VALID' => false,
            'DWD_WARN_VALID' => false,
            'DWD_AUSSENTEMP_IST_VALID' => false,
            'DWD_AUSSENTEMP_IST_ANZAHL' => 0,
            'DWD_PV_24H_QUALITAET' => 0,
            'DWD_PV_24H_QUALITAET_TEXT' => 'Instanz noch nicht vollstaendig konfiguriert',
        ];
        foreach ($invalid as $ident => $value) {
            $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
            if ($id !== false) $this->dwSetIfDifferent((int)$id, $value);
        }
        $hourCat = @IPS_GetObjectIDByIdent('DWD_PV_24_STUNDENWERTE', $this->InstanceID);
        if ($hourCat !== false) {
            for ($i = 1; $i <= 24; $i++) {
                $hourID = @IPS_GetObjectIDByIdent(sprintf('DWD_PV_LEISTUNG_H%02d_W', $i), $hourCat);
                if ($hourID !== false) $this->dwSetIfDifferent((int)$hourID, 0);
            }
        }
    }

    /** Alle Wetterparameter sind Instanz-Eigenschaften, keine globalen PHP-Konstanten. */
    private function setting(string $name)
    {
        if (!isset(self::PROPERTY_TYPES[$name])) {
            throw new InvalidArgumentException('Unbekannte Moduleigenschaft: ' . $name);
        }
        $type = self::PROPERTY_TYPES[$name];
        $method = 'ReadProperty' . $type;
        $value = $this->{$method}($name);
        if (isset(self::INTERNAL_DEFAULTS[$name]) && $value === 0) {
            return self::INTERNAL_DEFAULTS[$name];
        }
        return $value;
    }

    private function dwVar(int $parent, string $ident, string $name, int $type,
        bool $html = false, bool $hidden = false): int
    {
        $id = @IPS_GetObjectIDByIdent($ident, $parent);
        if ($parent === $this->InstanceID) {
            $methods = [0 => 'RegisterVariableBoolean', 1 => 'RegisterVariableInteger',
                2 => 'RegisterVariableFloat', 3 => 'RegisterVariableString'];
            if (!isset($methods[$type])) {
                throw new InvalidArgumentException('Ungueltiger Variablentyp: ' . $type);
            }
            $presentation = $html
                ? ['PRESENTATION' => VARIABLE_PRESENTATION_WEB_CONTENT, 'HTML_TYPE' => 0]
                : [];
            $method = $methods[$type];
            $this->{$method}($ident, $name, $presentation);
            $id = $this->GetIDForIdent($ident);
        } elseif ($id === false) {
            $id = IPS_CreateVariable($type);
            IPS_SetParent($id, $parent);
            IPS_SetIdent($id, $ident);
            IPS_SetName($id, $name);
        }
        if ($hidden && $id !== false) {
            IPS_SetHidden($id, true);
        }
        return (int)$id;
    }

    /** Auch ReadOnly-Variablen der Strict-Klasse koennen ueber die Modul-API aktualisiert werden. */
    private function dwSetIfDifferent(int $id, $value): void
    {
        if ($id <= 0 || GetValue($id) === $value) {
            return;
        }
        if (IPS_GetParent($id) === $this->InstanceID) {
            $ident = IPS_GetObject($id)['ObjectIdent'];
            $this->SetValue($ident, $value);
        } else {
            SetValue($id, $value);
        }
    }

    private function ensureVariables(): array
    {
        $categoryID = $this->InstanceID;
        // Die Anzeigen werden als echte Instanz-Statusvariablen angelegt.
        $vDaily     = $this->dwVar($categoryID, 'DWD_KACHEL_7T', '01 · Wettervorhersage (10 Tage)', 3, true);
        $vHourly    = $this->dwVar($categoryID, 'DWD_KACHEL_24H', '02 · Wetterdiagramme (24 Stunden)', 3, true);
        $vWarning   = $this->dwVar($categoryID, 'DWD_KACHEL_WARN', '03 · Wetterwarnungen', 3, true);
        $vPvTile    = $this->dwVar($categoryID, 'DWD_KACHEL_PV', '04 · PV-Prognose (Ertrag & Leistung)', 3, true);
        $vCompare   = $this->dwVar($categoryID, 'DWD_KACHEL_MODELLE', '05 · Wettermodelle im Vergleich', 3, true);
        $vReality   = $this->dwVar($categoryID, 'DWD_KACHEL_PV_IST', '06 · PV-Prognose und Ist-Vergleich', 3, true);
        // Legacy tile is kept for existing links, but it is not a separate
        // selectable tile anymore. New installations create six tiles only.
        $oldPowerTile = @IPS_GetObjectIDByIdent('DWD_KACHEL_PV_LEISTUNG_24H', $categoryID);
        $vPvPowerTile = $oldPowerTile === false ? 0 : $this->dwVar(
            $categoryID, 'DWD_KACHEL_PV_LEISTUNG_24H',
            'Alt · PV-Leistung (in der PV-Prognose enthalten)', 3, true, true
        );

        $vNowTemp   = $this->dwVar($categoryID, 'DWD_TEMP_1H', 'Temperatur nächste Stunde (°C)', 2);
        $this->dwVar($categoryID, 'DWD_AUSSENTEMP_IST_C', 'Außentemperatur Mittelwert (°C)', 2);
        $this->dwVar($categoryID, 'DWD_AUSSENTEMP_IST_VALID', 'Außentemperatur Mittelwert gültig', 0);
        $this->dwVar($categoryID, 'DWD_AUSSENTEMP_IST_ANZAHL', 'Außentemperatur gültige Sensoren', 1);
        $vRain24    = $this->dwVar($categoryID, 'DWD_REGEN_24H', 'MOSMIX Niederschlag nächste 24 h (mm)', 2);
        $vSun24     = $this->dwVar($categoryID, 'DWD_SONNE_24H', 'MOSMIX Sonnenstunden nächste 24 h (h)', 2);
        $vProb24    = $this->dwVar($categoryID, 'DWD_PROB_MAX_24H', 'Maximaler Stunden-Regenwert 24 h (%)', 1);
        $vGHINext   = $this->dwVar($categoryID, 'DWD_GHI_NEXT_WM2', 'Globalstrahlung nächste Stunde (W/m²)', 2);
        $vGHI24     = $this->dwVar($categoryID, 'DWD_GHI_24_KWHM2', 'MOSMIX Globalstrahlung 24 h (kWh/m²)', 2);
        $vPVNext    = $this->dwVar($categoryID, 'DWD_PV_NEXT_KW', 'PV prognostizierte Leistung nächste Stunde (kW)', 2);
        $vPV24      = $this->dwVar($categoryID, 'DWD_PV_24_KWH', 'PV prognostizierter Ertrag 24 h (kWh)', 2);
        $vPVRest    = $this->dwVar($categoryID, 'DWD_PV_REST_HEUTE_KWH', 'PV Rest heute (kWh)', 2);
        $vPVMorgen  = $this->dwVar($categoryID, 'DWD_PV_MORGEN_KWH', 'PV morgen (kWh)', 2);
        $vPV7       = $this->dwVar($categoryID, 'DWD_PV_7D_KWH', 'PV nächste 168 Stunden (kWh)', 2);
        $vPVFresh   = $this->dwVar($categoryID, 'DWD_PV_VALID', 'PV 24-h-Prognose aktuell / nutzbar', 0);
        $vPV7Fresh  = $this->dwVar($categoryID, 'DWD_PV_7D_VALID', 'PV 7-Tage-Prognose vollstaendig', 0);
        $vPVMorrowValid = $this->dwVar($categoryID, 'DWD_PV_MORGEN_VALID', 'PV Morgen vollstaendig', 0);
        $vMosFresh  = $this->dwVar($categoryID, 'DWD_MOS_VALID', 'DWD MOSMIX aktuell / nutzbar', 0);
        $vIconFresh = $this->dwVar($categoryID, 'DWD_ICON_VALID', 'ICON-D2 aktuell / nutzbar', 0);
        $vECFresh   = $this->dwVar($categoryID, 'DWD_ECMWF_VALID', 'ECMWF aktuell / nutzbar', 0);
        $vAgree     = $this->dwVar($categoryID, 'DWD_MODELL_STREUUNG', 'Modellübereinstimmung 24 Stunden', 3);
        $vWarnCount = $this->dwVar($categoryID, 'DWD_WARN_COUNT', 'Anzahl DWD-Warnungen', 1);
        $vWarnLevel = $this->dwVar($categoryID, 'DWD_WARN_MAXLEVEL', 'Höchste DWD-Warnstufe', 1);
        $vWarnValid = $this->dwVar($categoryID, 'DWD_WARN_VALID', 'DWD-Warnstatus zuverlässig', 0);
        $vStatus    = $this->dwVar($categoryID, 'DWD_STATUS', 'Abrufstatus aller Wetterquellen', 3);
        $vFetchState=$this->dwVar($categoryID,'DWD_FETCH_STATE_JSON','Letzter Abrufversuch je Quelle (JSON)',3,false,true);
        $vModelStatus=$this->dwVar($categoryID,'DWD_QUELLENSTATUS_JSON','Wettermodelle / Cache Status (JSON)',3,false,true);

        $vStation   = $this->dwVar($categoryID, 'DWD_STATION_ID', 'MOSMIX-Punkt ID', 3, false, true);
        $vStationName = $this->dwVar($categoryID, 'DWD_STATION_NAME', 'MOSMIX-Punkt Name', 3, false, true);
        $vLastSearch = $this->dwVar($categoryID, 'DWD_LAST_STATION_SEARCH', 'Stationssuche (Unix)', 1, false, true);
        $vMosCache  = $this->dwVar($categoryID, 'DWD_CACHE_FORECAST', 'MOSMIX-Puffer JSON', 3, false, true);
        $vWarningCache = $this->dwVar($categoryID, 'DWD_CACHE_WARNINGS', 'Warnpuffer JSON', 3, false, true);
        $vMosStamp  = $this->dwVar($categoryID, 'DWD_FORECAST_TIME', 'MOSMIX erfolgreicher Abruf (Unix)', 1, false, true);
        $vWarnStamp = $this->dwVar($categoryID, 'DWD_WARNING_TIME', 'Warnungen erfolgreicher Abruf (Unix)', 1, false, true);
        $vIconCache = $this->dwVar($categoryID, 'DWD_CACHE_ICON', 'ICON-D2-Puffer JSON', 3, false, true);
        $vECCache   = $this->dwVar($categoryID, 'DWD_CACHE_ECMWF', 'ECMWF-Puffer JSON', 3, false, true);
        $vIconStamp = $this->dwVar($categoryID, 'DWD_ICON_TIME', 'ICON-D2 letzter Abruf (Unix)', 1, false, true);
        $vECStamp   = $this->dwVar($categoryID, 'DWD_ECMWF_TIME', 'ECMWF letzter Abruf (Unix)', 1, false, true);
        $vECName    = $this->dwVar($categoryID, 'DWD_ECMWF_MODELNAME', 'ECMWF-Modellkennung', 3, false, true);
        $vPVHourly  = $this->dwVar($categoryID, 'DWD_PV_JSON_HOURLY', 'PV Prognose stündlich JSON', 3, false, true);
        $vPVSummary = $this->dwVar($categoryID, 'DWD_PV_JSON_DAILY', 'PV Prognose täglich JSON', 3, false, true);
        $vModelsJson = $this->dwVar($categoryID, 'DWD_MODELL_JSON', 'Modellvergleich JSON', 3, false, true);
        // EnergyManager: Stundenwetter, als normales lesbares Stringobjekt.
        // Die Variable ist bewusst NICHT verborgen, damit der SEM sie im
        // SelectVariable-Konfigurationsfeld anbieten kann.
        $this->dwVar($categoryID, 'DWD_SEM_WEATHER_HOURLY_JSON',
            'EnergyManager · Wettervorhersage stündlich (JSON)', 3);
        $this->dwVar($categoryID, 'DWD_SEM_WEATHER_HOURLY_VALID',
            'EnergyManager · Wettervorhersage 24 h vollständig', 0);
        // Messwerte/Prognosekorrektur fuer weitere Automationen.
        $vRealityState = $this->dwVar($categoryID,'DWD_PV_IST_STATE_JSON','PV Vergleich Lernspeicher JSON',3,false,true);
        $vRealityJson = $this->dwVar($categoryID,'DWD_PV_IST_VERGLEICH_JSON','PV Auswertung JSON',3,false,true);
        $vRealityPower = $this->dwVar($categoryID,'DWD_PV_IST_LEISTUNG_KW','PV gemessen aktuelle Leistung (kW)',2);
        $vRealityDay = $this->dwVar($categoryID,'DWD_PV_IST_HEUTE_KWH','PV gemessen heute (kWh)',2);
        $vRealityTotal = $this->dwVar($categoryID,'DWD_PV_IST_GESAMT_KWH','PV gemessener Gesamtertrag (kWh)',2);
        $vRealityDiff = $this->dwVar($categoryID,'DWD_PV_ABWEICHUNG_BISHER_KWH','PV Abweichung bis jetzt (kWh)',2);
        $vRealityDayExpected = $this->dwVar($categoryID,'DWD_PV_HEUTE_ERWARTET_KWH','PV heute gesamt erwartet (Ist plus Rest) (kWh)',2);
        $vRealityRest = $this->dwVar($categoryID,'DWD_PV_REST_HEUTE_KORR_KWH','PV Rest heute selbstkorrigiert (kWh)',2);
        $vRealityTomorrow = $this->dwVar($categoryID,'DWD_PV_MORGEN_KORR_KWH','PV morgen selbstkorrigiert (kWh)',2);
        $vRealityFactor = $this->dwVar($categoryID,'DWD_PV_LERNFAKTOR','PV Lernfaktor gemessen/Prognose',2);
        $vRealityLearningDays = $this->dwVar($categoryID,'DWD_PV_LERNTAGE','Anzahl geeigneter abgeschlossener Tage',1);
        $vRealityMeasValid = $this->dwVar($categoryID,'DWD_PV_IST_GUELTIG','PV Ist-Tageswert aktuell/gueltig',0);
        $vRealityExpectedValid = $this->dwVar($categoryID,'DWD_PV_HEUTE_ERWARTET_VALID','PV heute Ist plus Rest gueltig',0);

        // PV-Leistung fuer Automationen (W, nicht kW). Alle Werte nur bei gueltigem
        // 24h-Datensatz verwenden; bei unvollstaendiger Prognose = 0 und Flag FALSE.
        $vPowerValid=$this->dwVar($categoryID,'DWD_PV_LEISTUNG_24H_VALID','PV 24 Stunden Leistungswerte gueltig',0);
        $vPowerQuality=$this->dwVar($categoryID,'DWD_PV_24H_QUALITAET','PV Prognosequalitaet (0 ungueltig, 1 normal, 2 eingeschraenkt)',1);
        $vPowerQualityText=$this->dwVar($categoryID,'DWD_PV_24H_QUALITAET_TEXT','PV Prognose Status Text',3);
        $vPowerCachedError=$this->dwVar($categoryID,'DWD_PV_24H_CACHE_NACH_FEHLER','PV gueltiger Cache nach Downloadfehler',0);
        $vPowerCurrent=$this->dwVar($categoryID,'DWD_PV_LEISTUNG_AKT_STUNDE_W','PV aktuelle Stunde Ø Prognose (W)',1);
        $vPowerNext=$this->dwVar($categoryID,'DWD_PV_LEISTUNG_NAECHSTE_STUNDE_W','PV naechste volle Stunde Ø Prognose (W)',1);
        $vPowerPeak=$this->dwVar($categoryID,'DWD_PV_LEISTUNG_MAX_24H_W','PV Maximum Stundenmittel naechste 24 h (W)',1);
        $vPowerRolling3=$this->dwVar($categoryID,'DWD_PV_ERTRAG_3H_KWH','PV Ertrag naechste 3 h ab jetzt (kWh)',2);
        $vPowerRolling6=$this->dwVar($categoryID,'DWD_PV_ERTRAG_6H_KWH','PV Ertrag naechste 6 h ab jetzt (kWh)',2);
        $vPowerRolling24=$this->dwVar($categoryID,'DWD_PV_ERTRAG_24H_KWH_EXAKT','PV Ertrag naechste 24 h ab jetzt (kWh)',2);
        $vPowerHourlyJson=$this->dwVar($categoryID,'DWD_PV_LEISTUNG_24H_JSON','PV Leistungsprognose 24 Stunden JSON',3,false,true);
        $vPowerForecastStamp=$this->dwVar($categoryID,'DWD_PV_LEISTUNG_DATENSTAND_UNIX','PV Wettermodelle Datenstand (Unix)',1);
        $vPowerHourCat=@IPS_GetObjectIDByIdent('DWD_PV_24_STUNDENWERTE',$categoryID);
        if($vPowerHourCat===false) {
            $vPowerHourCat=IPS_CreateCategory();
            IPS_SetParent($vPowerHourCat,$categoryID);
            IPS_SetIdent($vPowerHourCat,'DWD_PV_24_STUNDENWERTE');
            IPS_SetName($vPowerHourCat,'⚡ PV · 24 Stundenwerte für KNX (W)');
        }
        $vPowerHourVars=[];
        for($i=1;$i<=24;$i++) {
            $ident=sprintf('DWD_PV_LEISTUNG_H%02d_W',$i);
            $vPowerHourVars[]=$this->dwVar($vPowerHourCat,$ident,sprintf('%02d · Nächste volle Stunde +%02d (W)',$i,$i-1),1);
        }
        return compact('vDaily', 'vHourly', 'vWarning', 'vPvTile', 'vCompare', 'vReality', 'vPvPowerTile', 'vNowTemp', 'vRain24', 'vSun24', 'vProb24', 'vGHINext', 'vGHI24', 'vPVNext', 'vPV24', 'vPVRest', 'vPVMorgen', 'vPV7', 'vPVFresh', 'vPV7Fresh', 'vPVMorrowValid', 'vMosFresh', 'vIconFresh', 'vECFresh', 'vAgree', 'vWarnCount', 'vWarnLevel', 'vWarnValid', 'vStatus', 'vFetchState', 'vModelStatus', 'vStation', 'vStationName', 'vLastSearch', 'vMosCache', 'vWarningCache', 'vMosStamp', 'vWarnStamp', 'vIconCache', 'vECCache', 'vIconStamp', 'vECStamp', 'vECName', 'vPVHourly', 'vPVSummary', 'vModelsJson', 'vRealityState', 'vRealityJson', 'vRealityPower', 'vRealityDay', 'vRealityTotal', 'vRealityDiff', 'vRealityDayExpected', 'vRealityRest', 'vRealityTomorrow', 'vRealityFactor', 'vRealityLearningDays', 'vRealityMeasValid', 'vRealityExpectedValid', 'vPowerValid', 'vPowerQuality', 'vPowerQualityText', 'vPowerCachedError', 'vPowerCurrent', 'vPowerNext', 'vPowerPeak', 'vPowerRolling3', 'vPowerRolling6', 'vPowerRolling24', 'vPowerHourlyJson', 'vPowerForecastStamp', 'vPowerHourCat', 'vPowerHourVars');
    }

    /** Sensorliste aus der Konfiguration; doppelte IDs werden nur einmal gezahlt. */
    private function outdoorSensorIds(): array
    {
        $rows = json_decode((string)$this->setting('DW_AUSSENTEMP_SENSOREN'), true);
        if (!is_array($rows)) return [];
        $ids = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $id = (int)($row['VariableID'] ?? 0);
            if ($id > 0) $ids[$id] = $id;
            if (count($ids) >= 50) break;
        }
        return array_values($ids);
    }

    /** Ausschliesslich VariableUpdated entscheidet: auch ein unveranderter Messwert kann aktuell sein. */
    private function dwOutdoorTemperatureData(?int $now = null): array
    {
        $now = $now ?? time();
        $rows = [];
        $sum = 0.0;
        $valid = 0;
        $ids = $this->outdoorSensorIds();
        foreach ($ids as $id) {
            $row = ['id' => $id, 'name' => 'Variable #' . $id, 'value' => null,
                'updated' => 0, 'age' => null, 'valid' => false, 'reason' => 'Nicht gefunden'];
            if (IPS_VariableExists($id)) {
                $meta = IPS_GetVariable($id);
                $object = IPS_GetObject($id);
                $name = trim((string)($object['ObjectName'] ?? ''));
                if ($name !== '') $row['name'] = $name;
                $timestamp = (int)($meta['VariableUpdated'] ?? 0);
                $type = (int)($meta['VariableType'] ?? -1);
                $value = GetValue($id);
                $row['updated'] = $timestamp;
                $row['age'] = $timestamp > 0 ? max(0, $now - $timestamp) : null;
                if (!in_array($type, [1, 2], true) || !is_numeric($value) || !is_finite((float)$value)) {
                    $row['reason'] = 'Kein numerischer Messwert';
                } else {
                    $row['value'] = (float)$value;
                    if ($timestamp <= 0) {
                        $row['reason'] = 'Noch nie aktualisiert';
                    } elseif ($timestamp > $now + 60) {
                        $row['reason'] = 'Zeitstempel in der Zukunft';
                    } elseif ($now - $timestamp > self::OUTDOOR_MAX_AGE_SECONDS) {
                        $row['reason'] = 'Älter als 60 Minuten';
                    } else {
                        $row['valid'] = true;
                        $row['reason'] = 'Aktuell';
                        $sum += $row['value'];
                        $valid++;
                    }
                }
            }
            $rows[] = $row;
        }
        return ['mean' => $valid > 0 ? $sum / $valid : null,
            'validCount' => $valid, 'totalCount' => count($ids), 'rows' => $rows];
    }

    private function dwPublishOutdoorTempVariables(array $reading): void
    {
        $values = [
            // Bei 0 gueltigen Sensoren ist 0.0 ausschliesslich ein technischer Ersatzwert.
            // Fuer KNX-/Automationen immer DWD_AUSSENTEMP_IST_VALID pruefen.
            'DWD_AUSSENTEMP_IST_C' => $reading['validCount'] > 0 ? (float)$reading['mean'] : 0.0,
            'DWD_AUSSENTEMP_IST_VALID' => $reading['validCount'] > 0,
            'DWD_AUSSENTEMP_IST_ANZAHL' => (int)$reading['validCount'],
        ];
        foreach ($values as $ident => $value) {
            $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
            if ($id !== false) $this->dwSetIfDifferent((int)$id, $value);
        }
    }

    /** Natives HTML-details funktioniert auch in einzelnen Webinhalt-Kacheln ohne JavaScript. */
    private function dwOutdoorTemperatureHtml(?array $reading = null): string
    {
        $reading = $reading ?? $this->dwOutdoorTemperatureData();
        $count = (int)$reading['validCount'];
        $total = (int)$reading['totalCount'];
        $value = $count > 0 ? number_format((float)$reading['mean'], 1, ',', '.') : '–';
        $html = '<details class="dwx-outdoor-live" aria-label="Aktuelle Außentemperatur und Messwerte">' .
            '<summary title="Einzelwerte und letzte Aktualisierung anzeigen"><span class="dwx-outdoor-caption">Außen aktuell</span>' .
            '<strong class="dwx-outdoor-reading">' . $value . '<small>°C</small></strong>' .
            '<span class="dwx-outdoor-chevron" aria-hidden="true">⌄</span></summary>' .
            '<div class="dwx-outdoor-values"><div class="dwx-outdoor-values-head">' .
            '<b>Temperatursensoren</b><span>Max. 60 Min. seit letzter Aktualisierung</span></div>';
        if ($total === 0) {
            $html .= '<p class="dwx-outdoor-empty">Bitte in der Modulinstanz unter „Außentemperatur“ mindestens eine Symcon-Variable auswählen.</p>';
        } else {
            foreach ($reading['rows'] as $row) {
                $isValid = (bool)$row['valid'];
                $sensorValue = $row['value'] === null ? '–' : number_format((float)$row['value'], 1, ',', '.') . ' °C';
                $timestamp = (int)$row['updated'];
                $since = $timestamp > 0 ? ((int)($row['age'] / 60)) . ' Min. alt' : 'ohne Zeitstempel';
                $time = $timestamp > 0 ? (new DateTimeImmutable('@'.$timestamp))
                    ->setTimezone(new DateTimeZone('Europe/Berlin'))->format('d.m. H:i') : '–';
                $html .= '<div class="dwx-outdoor-sensor ' . ($isValid ? 'is-valid' : 'is-ignored') . '">' .
                    '<span class="dwx-outdoor-dot" aria-hidden="true"></span>' .
                    '<div class="dwx-outdoor-sensorname"><b>' . $this->dwEsc((string)$row['name']) . '</b>' .
                    '<small>#' . (int)$row['id'] . ' · ' . $this->dwEsc($time) . ' · ' . $this->dwEsc($since) . '</small></div>' .
                    '<strong>' . $this->dwEsc($sensorValue) . '</strong><span class="dwx-outdoor-state">' .
                    ($isValid ? 'im Mittelwert' : $this->dwEsc((string)$row['reason'])) . '</span></div>';
            }
            $html .= '<div class="dwx-outdoor-total">' .
                ($count > 0 ? 'Arithmetischer Mittelwert aus ' . $count . ' aktuellen Sensoren' :
                    'Keine gültigen Messwerte · Mittelwert nicht verfügbar') . '</div>';
        }
        return $html . '</div></details>';
    }

    private function hookName(): string
    {
        return 'dwd-weather-' . $this->InstanceID;
    }

    private function clearLocationAndPvState(): void
    {
        $reset = [
            'DWD_CACHE_FORECAST' => '', 'DWD_CACHE_WARNINGS' => '',
            'DWD_CACHE_ICON' => '', 'DWD_CACHE_ECMWF' => '',
            'DWD_FETCH_STATE_JSON' => '', 'DWD_QUELLENSTATUS_JSON' => '',
            'DWD_STATION_ID' => '', 'DWD_STATION_NAME' => '',
            'DWD_PV_IST_STATE_JSON' => '', 'DWD_PV_IST_VERGLEICH_JSON' => '',
            'DWD_LAST_STATION_SEARCH' => 0, 'DWD_FORECAST_TIME' => 0,
            'DWD_WARNING_TIME' => 0, 'DWD_ICON_TIME' => 0, 'DWD_ECMWF_TIME' => 0,
            'DWD_WARN_VALID' => false,
            'DWD_AUSSENTEMP_IST_VALID' => false,
            'DWD_AUSSENTEMP_IST_ANZAHL' => 0, 'DWD_PV_LEISTUNG_24H_VALID' => false,
            'DWD_PV_24H_QUALITAET' => 0, 'DWD_PV_VALID' => false,
            'DWD_PV_7D_VALID' => false, 'DWD_PV_MORGEN_VALID' => false,
            'DWD_PV_LEISTUNG_AKT_STUNDE_W' => 0,
            'DWD_PV_LEISTUNG_NAECHSTE_STUNDE_W' => 0,
            'DWD_PV_LEISTUNG_MAX_24H_W' => 0,
            'DWD_PV_ERTRAG_3H_KWH' => 0.0,
            'DWD_PV_ERTRAG_6H_KWH' => 0.0,
            'DWD_PV_ERTRAG_24H_KWH_EXAKT' => 0.0,
            'DWD_PV_24H_QUALITAET_TEXT' => 'Konfiguration geändert; neue Prognose ausstehend',
        ];
        foreach ($reset as $ident => $value) {
            $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
            if ($id !== false) {
                $this->dwSetIfDifferent($id, $value);
            }
        }
        $hoursCategory = @IPS_GetObjectIDByIdent('DWD_PV_24_STUNDENWERTE', $this->InstanceID);
        if ($hoursCategory !== false) {
            for ($i = 1; $i <= 24; $i++) {
                $hourId = @IPS_GetObjectIDByIdent(sprintf('DWD_PV_LEISTUNG_H%02d_W', $i), $hoursCategory);
                if ($hourId !== false) {
                    $this->dwSetIfDifferent($hourId, 0);
                }
            }
        }
    }

    /** Von der Konsole/aus PHP aufrufbar: DWDW_RequestRefresh($InstanzID). */
    public function RequestRefresh(): bool
    {
        if (!$this->configurationValid()) return false;
        if (!IPS_SemaphoreEnter('DWDW_MANUAL_' . $this->InstanceID, 1000)) {
            return false;
        }
        try {
            $last = $this->ReadAttributeInteger('LastManual');
            if ((time() - $last) < max(0, (int)$this->setting('DW_MANUELL_MIN_ABSTAND_S'))) {
                return false;
            }
            $this->WriteAttributeInteger('LastManual', time());
            $this->SetTimerInterval('ManualTimer', 1000);
            return true;
        } finally {
            IPS_SemaphoreLeave('DWDW_MANUAL_' . $this->InstanceID);
        }
    }

    /** Die naechsten Methoden dienen nur als Timer-Callbacks. */
    public function ForecastTick(): void { $this->runCycle('forecast'); }
    public function WarningTick(): void { $this->runCycle('warn'); }
    public function MeasureTick(): void { $this->runCycle('measure'); }
    public function PvLiveTick(): void { $this->dwPvLiveSync(true); }
    /**
     * Abonnement nur auf echte PV-Messvariablen, nie auf eigene Statusvariablen.
     * Entfernt alte Registrierungen beim Umstellen der IDs oder Deaktivieren.
     */
    private function dwPvLiveSubscriptions(bool $enable): void
    {
        $prior = json_decode($this->ReadAttributeString('PvLiveSubscriptions'), true);
        if (!is_array($prior)) $prior = [];
        $wanted = [];
        if ($enable) {
            foreach (['DW_PV_ID_LEISTUNG','DW_PV_ID_TAGESERTRAG','DW_PV_ID_GESAMTERTRAG'] as $name) {
                $id = (int)$this->setting($name);
                if ($id > 0 && IPS_VariableExists($id)) $wanted[$id] = $id;
            }
        }
        $prior = array_values(array_unique(array_map('intval', $prior)));
        foreach ($prior as $old) {
            if (!in_array($old, $wanted, true)) $this->UnregisterMessage($old, self::PV_LIVE_VM_UPDATE);
        }
        foreach ($wanted as $id) $this->RegisterMessage($id, self::PV_LIVE_VM_UPDATE);
        $this->WriteAttributeString('PvLiveSubscriptions', json_encode(array_values($wanted)));
    }

    /** Kein zusaetzliches Polling der Wechselrichter: nur VM_UPDATE. */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message !== self::PV_LIVE_VM_UPDATE || !$this->configurationValid()) return;
        if (!in_array($SenderID, [
            (int)$this->setting('DW_PV_ID_LEISTUNG'),
            (int)$this->setting('DW_PV_ID_TAGESERTRAG'),
            (int)$this->setting('DW_PV_ID_GESAMTERTRAG')
        ], true)) return;
        $this->dwPvLiveSync(false);
    }

    /** Gleiche Plausibilitaet und Einheiten wie die PV-Lernfunktion. */
    private function dwPvLiveValues(): array
    {
        $r = $this->dwPVGetReading(time());
        return [
            'power' => $r['power'] === null ? null : round((float)$r['power'], 4), // kW
            'day' => $r['day'] === null ? null : round((float)$r['day'], 4),       // kWh
            'total' => $r['total'] === null ? null : round((float)$r['total'], 4),
        ];
    }

    /** Kleinformat fuer das HTML-SDK und die initiale Hauptkachel. */
    private function dwPvLivePresentation(array $values): array
    {
        return [
            'power_kw' => $values['power'],
            'power_w' => $values['power'] === null ? null : round($values['power'] * 1000),
            'day_kwh' => $values['day'],
            'total_kwh' => $values['total'],
        ];
    }

    /** Aktualisiert ausschliesslich markierte Zahlen, ohne SVG/Prognosen neu zu rendern. */
    private function dwPvLivePatchHtml(string $html, array $values): string
    {
        $fields = $this->dwPvLivePresentation($values);
        return (string)preg_replace_callback(
            '~(<span data-dwd-live="(power_w|power_kw|day_kwh|total_kwh)" data-dwd-digits="([0-3])">)([^<]*)(</span>)~',
            static function (array $match) use ($fields): string {
                $value = $fields[$match[2]];
                $printed = $value === null ? "\u{2013}" : number_format((float)$value, (int)$match[3], ',', '.');
                return $match[1] . $printed . $match[5];
            }, $html
        );
    }

    /**
     * Speicherzustand nur im RAM, keine Persistenz-Schreibzugriffe bei jeder
     * PV-Meldung. Ein Einmal-Timer sendet zur naechsten faelligen Frist nach.
     * HTML-Variablen werden hoechstens alle 30/60 s geschrieben.
     */
    private function dwPvLiveSync(bool $fromTimer): void
    {
        if (!$this->configurationValid()) {
            $this->SetTimerInterval('PvLiveTimer', 0);
            return;
        }
        $lock = 'DWDW_PVLIVE_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 250)) {
            // Bei seltenen konkurrierenden Updates spaeter nachziehen.
            $this->SetTimerInterval('PvLiveTimer', 1000);
            return;
        }
        try {
            $now = microtime(true);
            $state = json_decode($this->GetBuffer('PvLiveState'), true);
            if (!is_array($state)) $state = [];
            if ($fromTimer) {
                $state['due'] = 0.0;
                $this->SetTimerInterval('PvLiveTimer', 0);
            }
            $values = $this->dwPvLiveValues();
            $sent = is_array($state['sent'] ?? null) ? $state['sent'] : [];
            $change = [];
            $nextDue = INF;
            $min = (int)$this->setting('DW_PV_LIVE_MIN_S');
            $force = max($min, (int)$this->setting('DW_PV_LIVE_FORCE_S'));
            $delta = (int)$this->setting('DW_PV_LIVE_DELTA_W');
            foreach (['power','day','total'] as $key) {
                $new = $values[$key];
                $prior = $sent[$key] ?? null;
                $old = $prior['value'] ?? null;
                $hasPrior = is_array($prior) && array_key_exists('value', $prior);
                $changed = !$hasPrior || ($old === null xor $new === null) ||
                    ($old !== null && $new !== null && abs((float)$new - (float)$old) > 0.00001);
                if (!$changed) continue;
                $seconds = $key === 'power' ? $min : ($key === 'day' ?
                    (int)$this->setting('DW_PV_LIVE_DAY_S') : (int)$this->setting('DW_PV_LIVE_TOTAL_S'));
                $lastAt = (float)($prior['at'] ?? 0.0);
                $elapsed = $now - $lastAt;
                $changedValidity = $hasPrior && ($old === null xor $new === null);
                $largePower = $new !== null && $old !== null && abs(($new-$old)*1000) >= $delta;
                if (!$hasPrior || $changedValidity ||
                    ($elapsed >= $seconds && ($key !== 'power' || $largePower || $elapsed >= $force))) {
                    $change[$key] = $new;
                    $sent[$key] = ['value'=>$new,'at'=>$now];
                } else {
                    $deadline = $lastAt + $seconds;
                    if ($key === 'power' && !$largePower) $deadline = $lastAt + $force;
                    $nextDue = min($nextDue, $deadline);
                }
            }
            if ($change !== []) {
                $updates = [];
                if (array_key_exists('power', $change)) {
                    $updates['power_kw'] = $change['power'];
                    $updates['power_w'] = $change['power'] === null ? null : round($change['power'] * 1000);
                    if ($change['power'] !== null) {
                        $id = @IPS_GetObjectIDByIdent('DWD_PV_IST_LEISTUNG_KW', $this->InstanceID);
                        if ($id !== false) $this->dwSetIfDifferent((int)$id, round($change['power'], 3));
                    }
                }
                foreach (['day'=>'day_kwh','total'=>'total_kwh'] as $key=>$name) {
                    if (!array_key_exists($key, $change)) continue;
                    $updates[$name] = $change[$key];
                    if ($change[$key] !== null) {
                        $id = @IPS_GetObjectIDByIdent(
                            $key === 'day' ? 'DWD_PV_IST_HEUTE_KWH' : 'DWD_PV_IST_GESAMT_KWH', $this->InstanceID);
                        if ($id !== false) $this->dwSetIfDifferent((int)$id, round($change[$key], 3));
                    }
                }
                // Keine kompletten Kacheln, kein Wetter-Download, keine Lernberechnung.
                $this->dwPushVisualizationPayload(['type'=>'pv_live','values'=>$updates]);
            }
            $state['sent'] = $sent;
            $tile = $state['tile'] ?? [];
            $tileValues = $tile['values'] ?? [];
            $tileChanged = false;
            foreach ($values as $key=>$value) {
                if (!array_key_exists($key, $tileValues) || $tileValues[$key] !== $value) {
                    $tileChanged = true;
                    break;
                }
            }
            if ($tileChanged) {
                $lastAt = (float)($tile['at'] ?? 0.0);
                $elapsed = $now - $lastAt;
                $powerDayChange = !array_key_exists('power',$tileValues) || !array_key_exists('day',$tileValues) ||
                    $values['power'] !== $tileValues['power'] || $values['day'] !== $tileValues['day'];
                $interval = $powerDayChange ? 30 : 60;
                if ($elapsed >= $interval) {
                    $this->dwPvLiveUpdateWebContents($values);
                    $state['tile'] = ['at'=>$now,'values'=>$values];
                } else {
                    $nextDue = min($nextDue, $lastAt + $interval);
                }
            }
            // Einen bereits laufenden Timer nicht durch jeden neuen VM_UPDATE
            // auf einen spaeteren Zeitpunkt verschieben (wichtig bei 1-Hz-Quellen).
            $scheduled = (float)($state['due'] ?? 0.0);
            if (is_finite($nextDue)) {
                if ($scheduled <= 0 || $nextDue < $scheduled - 0.1) {
                    $delay = (int)max(250, ceil(($nextDue-$now)*1000));
                    $this->SetTimerInterval('PvLiveTimer', $delay);
                    $state['due'] = $now + $delay/1000;
                }
            } elseif ($scheduled > 0) {
                $this->SetTimerInterval('PvLiveTimer', 0);
                $state['due'] = 0.0;
            }
            $this->SetBuffer('PvLiveState', json_encode($state, JSON_THROW_ON_ERROR));
        } catch (Throwable $e) {
            $this->SetTimerInterval('PvLiveTimer', 1000);
            $this->SendDebug('PV-Live', $e->getMessage(), 0);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function dwPvLiveUpdateWebContents(array $values): void
    {
        // Separate Webinhalt-Stringvariablen bekommen weiterhin eine gedrosselte
        // Komplettwert-Uebertragung. Es erfolgt aber kein Neu-Rendering der Diagramme.
        foreach (['DWD_KACHEL_PV', 'DWD_KACHEL_PV_IST', 'DWD_KACHEL_PV_LEISTUNG_24H'] as $ident) {
            $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
            if ($id === false) continue;
            $current = (string)GetValue((int)$id);
            if (!str_contains($current, 'data-dwd-live=')) continue;
            $updated = $this->dwPvLivePatchHtml($current, $values);
            if ($updated !== $current) $this->dwSetIfDifferent((int)$id, $updated);
        }
    }

    public function OutdoorTempTick(): void
    {
        if (!$this->configurationValid()) {
            return;
        }
        $lock = 'DWDW_OUTDOOR_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 300)) return;
        try {
            $reading = $this->dwOutdoorTemperatureData();
            $this->dwPublishOutdoorTempVariables($reading);
            $this->dwWeatherArchiveCaptureActual($reading);
            $newFragment = self::OUTDOOR_BEGIN . $this->dwOutdoorTemperatureHtml($reading) . self::OUTDOOR_END;
            $hourId = @IPS_GetObjectIDByIdent('DWD_KACHEL_24H', $this->InstanceID);
            if ($hourId === false) return;
            $html = (string)GetValue((int)$hourId);
            $start = strpos($html, self::OUTDOOR_BEGIN);
            $end = strpos($html, self::OUTDOOR_END);
            if ($start === false || $end === false || $end < $start) return;
            $updated = substr($html, 0, $start) . $newFragment .
                substr($html, $end + strlen(self::OUTDOOR_END));
            if ($updated === $html) return;
            $this->dwSetIfDifferent((int)$hourId, $updated);
            // Teilaktualisierung: die ausgewahlte Hauptkachel/aufgeklappte Details bleiben offen.
            $this->dwPushVisualizationPayload(['type' => 'outdoor_temperature', 'fragment' => $newFragment]);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }
    public function BootTick(): void
    {
        $this->SetTimerInterval('BootstrapTimer', 0);
        $this->runCycle('all');
    }
    public function ManualTick(): void
    {
        $this->SetTimerInterval('ManualTimer', 0);
        $this->runCycle('manual');
    }

    /** Manuelle Vollaktualisierung ohne Ratenbegrenzung, z.B. Konsole. */
    public function Refresh(): void
    {
        $this->runCycle('all');
    }

    /** Mehrere Instanzen duerfen parallel laufen, jedoch nicht dieselbe Instanz mehrfach. */
    private function runCycle(string $mode): void
    {
        if (!$this->configurationValid()) {
            $this->dwPvLiveSubscriptions(false);
            $this->SetBuffer('PvLiveState', '');
            $this->invalidateAutomationOutputs();
            $this->SetStatus(201);
            return;
        }
        if (!in_array($mode, ['all','forecast','warn','measure','manual'], true)) {
            return;
        }
        $lock = 'DWDW_UPDATE_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 10000)) {
            $this->dwLog('Wetterabruf laeuft bereits. Erneuter Aufruf uebersprungen.');
            return;
        }
        $previousTimezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        try {
            $categoryID = $this->InstanceID;
            if ($this->ids === []) {
                $this->ids = $this->ensureVariables();
            }
            $vDaily = $this->ids['vDaily'];
            $vHourly = $this->ids['vHourly'];
            $vWarning = $this->ids['vWarning'];
            $vPvTile = $this->ids['vPvTile'];
            $vCompare = $this->ids['vCompare'];
            $vReality = $this->ids['vReality'];
            $vPvPowerTile = $this->ids['vPvPowerTile'];
            $vNowTemp = $this->ids['vNowTemp'];
            $vRain24 = $this->ids['vRain24'];
            $vSun24 = $this->ids['vSun24'];
            $vProb24 = $this->ids['vProb24'];
            $vGHINext = $this->ids['vGHINext'];
            $vGHI24 = $this->ids['vGHI24'];
            $vPVNext = $this->ids['vPVNext'];
            $vPV24 = $this->ids['vPV24'];
            $vPVRest = $this->ids['vPVRest'];
            $vPVMorgen = $this->ids['vPVMorgen'];
            $vPV7 = $this->ids['vPV7'];
            $vPVFresh = $this->ids['vPVFresh'];
            $vPV7Fresh = $this->ids['vPV7Fresh'];
            $vPVMorrowValid = $this->ids['vPVMorrowValid'];
            $vMosFresh = $this->ids['vMosFresh'];
            $vIconFresh = $this->ids['vIconFresh'];
            $vECFresh = $this->ids['vECFresh'];
            $vAgree = $this->ids['vAgree'];
            $vWarnCount = $this->ids['vWarnCount'];
            $vWarnLevel = $this->ids['vWarnLevel'];
            $vWarnValid = $this->ids['vWarnValid'];
            $vStatus = $this->ids['vStatus'];
            $vFetchState = $this->ids['vFetchState'];
            $vModelStatus = $this->ids['vModelStatus'];
            $vStation = $this->ids['vStation'];
            $vStationName = $this->ids['vStationName'];
            $vLastSearch = $this->ids['vLastSearch'];
            $vMosCache = $this->ids['vMosCache'];
            $vWarningCache = $this->ids['vWarningCache'];
            $vMosStamp = $this->ids['vMosStamp'];
            $vWarnStamp = $this->ids['vWarnStamp'];
            $vIconCache = $this->ids['vIconCache'];
            $vECCache = $this->ids['vECCache'];
            $vIconStamp = $this->ids['vIconStamp'];
            $vECStamp = $this->ids['vECStamp'];
            $vECName = $this->ids['vECName'];
            $vPVHourly = $this->ids['vPVHourly'];
            $vPVSummary = $this->ids['vPVSummary'];
            $vModelsJson = $this->ids['vModelsJson'];
            $vRealityState = $this->ids['vRealityState'];
            $vRealityJson = $this->ids['vRealityJson'];
            $vRealityPower = $this->ids['vRealityPower'];
            $vRealityDay = $this->ids['vRealityDay'];
            $vRealityTotal = $this->ids['vRealityTotal'];
            $vRealityDiff = $this->ids['vRealityDiff'];
            $vRealityDayExpected = $this->ids['vRealityDayExpected'];
            $vRealityRest = $this->ids['vRealityRest'];
            $vRealityTomorrow = $this->ids['vRealityTomorrow'];
            $vRealityFactor = $this->ids['vRealityFactor'];
            $vRealityLearningDays = $this->ids['vRealityLearningDays'];
            $vRealityMeasValid = $this->ids['vRealityMeasValid'];
            $vRealityExpectedValid = $this->ids['vRealityExpectedValid'];
            $vPowerValid = $this->ids['vPowerValid'];
            $vPowerQuality = $this->ids['vPowerQuality'];
            $vPowerQualityText = $this->ids['vPowerQualityText'];
            $vPowerCachedError = $this->ids['vPowerCachedError'];
            $vPowerCurrent = $this->ids['vPowerCurrent'];
            $vPowerNext = $this->ids['vPowerNext'];
            $vPowerPeak = $this->ids['vPowerPeak'];
            $vPowerRolling3 = $this->ids['vPowerRolling3'];
            $vPowerRolling6 = $this->ids['vPowerRolling6'];
            $vPowerRolling24 = $this->ids['vPowerRolling24'];
            $vPowerHourlyJson = $this->ids['vPowerHourlyJson'];
            $vPowerForecastStamp = $this->ids['vPowerForecastStamp'];
            $vPowerHourCat = $this->ids['vPowerHourCat'];
            $vPowerHourVars = $this->ids['vPowerHourVars'];
            $scriptID = $this->InstanceID; // nur als Kachel-Frame-ID verwendet
            $hookPath = '/hook/' . $this->hookName();
            $controlToken = $this->ReadAttributeString('ControlToken');
            $hookReady = $controlToken !== '';
            $mos = json_decode((string)GetValue($vMosCache), true);
            $icon = json_decode((string)GetValue($vIconCache), true);
            $ecmwf = json_decode((string)GetValue($vECCache), true);
            $warnings = json_decode((string)GetValue($vWarningCache), true);
            if (!is_array($mos)) $mos=[];
            if (!is_array($icon)) $icon=[];
            if (!is_array($ecmwf)) $ecmwf=[];
            if (!is_array($warnings)) $warnings=[];
            $mosStamp = (int)GetValue($vMosStamp);
            $iconStamp = (int)GetValue($vIconStamp);
            $ecStamp = (int)GetValue($vECStamp);
            $warnStamp = (int)GetValue($vWarnStamp);
            $stationId = (string)GetValue($vStation);
            $stationName = (string)GetValue($vStationName);
            $ecLabel = (string)GetValue($vECName);
            $errors = ['mos'=>'','icon'=>'','ecmwf'=>'','warnings'=>''];
            $fetchHistory=json_decode((string)GetValue($vFetchState),true);
            if(!is_array($fetchHistory)) $fetchHistory=[];
            $justDownloaded=['mos'=>false,'icon'=>false,'ecmwf'=>false];

            if ($mode === 'all' || $mode === 'forecast' || $mode === 'manual') {
                if ($this->setting('DW_STATION_MANUELL') !== '' || $stationId === '' || time()-(int)GetValue($vLastSearch) > 7*86400) {
                    try {
                        $best=$this->dwFindLocalStation();
                        $stationId=$best['id'];
                        $stationName=$best['name'].($best['km']!==null?' · '.$this->dwFmt($best['km']).' km':'');
                        $this->dwSetIfDifferent($vStation,$stationId); $this->dwSetIfDifferent($vStationName,$stationName);
                    } catch (Throwable $e) {
                        $this->dwLog('Stationssuche: '.$e->getMessage());
                        if ($stationId==='') {
                            $stationId=$this->setting('DW_FALLBACK_STATION');
                            $stationName=$this->setting('DW_FALLBACK_NAME').' (Ersatzstation)';
                            $this->dwSetIfDifferent($vStation,$stationId); $this->dwSetIfDifferent($vStationName,$stationName);
                        }
                    }
                    $this->dwSetIfDifferent($vLastSearch,time());
                }
                if ($stationId==='') { $stationId=$this->setting('DW_FALLBACK_STATION'); $stationName=$this->setting('DW_FALLBACK_NAME').' (Ersatzstation)'; }
                try {
                    if (!preg_match('/^[A-Za-z0-9]{4,7}$/',$stationId)) throw new RuntimeException('Ungültige Stationskennung');
                    $download=function(string $id): array {
                        $url='https://opendata.dwd.de/weather/local_forecasts/mos/MOSMIX_L/single_stations/' .
                            rawurlencode($id).'/kml/MOSMIX_L_LATEST_'.rawurlencode($id).'.kmz';
                        return $this->dwReadMosmix($this->dwKmlFromKmz($this->dwHttp($url,300000)));
                    };
                    try { $fresh=$download($stationId); }
                    catch (Throwable $e) {
                        if ($stationId===$this->setting('DW_FALLBACK_STATION')) throw $e;
                        $this->dwLog('Station '.$stationId.' nicht abrufbar; Ersatzpunkt Chemnitz: '.$e->getMessage());
                        $stationId=$this->setting('DW_FALLBACK_STATION');
                        $stationName=$this->setting('DW_FALLBACK_NAME').' (Ersatzstation)';
                        $fresh=$download($stationId);
                        $this->dwSetIfDifferent($vStation,$stationId); $this->dwSetIfDifferent($vStationName,$stationName);
                    }
                    $mos=$fresh; $mosStamp=time();
                    $this->dwRecordFetch($fetchHistory,'mos',true); $justDownloaded['mos']=true;
                    $this->dwSetIfDifferent($vMosCache,json_encode($mos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                    $this->dwSetIfDifferent($vMosStamp,$mosStamp);
                } catch (Throwable $e) {
                    $errors['mos']=$this->dwSafeFetchError($e->getMessage()); $this->dwRecordFetch($fetchHistory,'mos',false,$errors['mos']); $this->dwLog('MOSMIX: '.$errors['mos']);
                }

                if ($this->setting('DW_OM_ENABLE')) {
                    try {
                        $icon=$this->dwFetchApi('icon_d2'); $iconStamp=time();
                        $this->dwRecordFetch($fetchHistory,'icon',true); $justDownloaded['icon']=true;
                        $this->dwSetIfDifferent($vIconCache,json_encode($icon, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                        $this->dwSetIfDifferent($vIconStamp,$iconStamp);
                    } catch (Throwable $e) {
                        $errors['icon']=$this->dwSafeFetchError($e->getMessage()); $this->dwRecordFetch($fetchHistory,'icon',false,$errors['icon']); $this->dwLog('ICON-D2: '.$errors['icon']);
                    }
                    // ECMWF-Modell 6-stuendlich aktualisieren, damit API-Anfragen sparsam bleiben.
                    if ($mode==='manual' || $ecStamp===0 || time()-$ecStamp >= 6*3600) {
                        try {
                            $ecLabel='ECMWF IFS HRES (9 km)';
                            try { $fresh=$this->dwFetchApi('ecmwf_ifs'); }
                            catch (Throwable $inner) {
                                $this->dwLog('ECMWF 9km nicht verfügbar; versuche 0.25°: '.$inner->getMessage());
                                $fresh=$this->dwFetchApi('ecmwf_ifs025');
                                $ecLabel='ECMWF IFS Open-Data (0.25°)';
                            }
                            $ecmwf=$fresh; $ecStamp=time();
                            $this->dwRecordFetch($fetchHistory,'ecmwf',true); $justDownloaded['ecmwf']=true;
                            $this->dwSetIfDifferent($vECCache,json_encode($ecmwf,JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                            $this->dwSetIfDifferent($vECStamp,$ecStamp);
                            $this->dwSetIfDifferent($vECName,$ecLabel);
                        } catch (Throwable $e) {
                            $errors['ecmwf']=$this->dwSafeFetchError($e->getMessage()); $this->dwRecordFetch($fetchHistory,'ecmwf',false,$errors['ecmwf']); $this->dwLog('ECMWF: '.$errors['ecmwf']);
                        }
                    }
                } else {
                    $errors['icon']='Externe Modell-API deaktiviert';
                    $errors['ecmwf']='Externe Modell-API deaktiviert';
                }
            }

            // Warnungen bei jedem Wetter-/Warn-Lauf, NICHT beim 5-Min-PV-Messtimer.
            if ($mode !== 'measure') try {
                $warnings=$this->dwWarningsFromFeed($this->dwHttp('https://www.dwd.de/DWD/warnungen/warnapp/json/warnings.json',6000000));
                $warnStamp=time();
                $this->dwSetIfDifferent($vWarningCache,json_encode($warnings,JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                $this->dwSetIfDifferent($vWarnStamp,$warnStamp);
                $this->dwSetIfDifferent($vWarnValid,true);
                $this->dwSetIfDifferent($vWarnCount,count($warnings));
                $this->dwSetIfDifferent($vWarnLevel,$warnings ? max(array_column($warnings,'level')) : 0);
            } catch (Throwable $e) {
                $errors['warnings']=$e->getMessage();
                $this->dwSetIfDifferent($vWarnValid,false);
                $this->dwLog('Warnungen: '.$errors['warnings']);
            }
            $warnOK = (bool)GetValue($vWarnValid) && $errors['warnings']==='' && $this->dwModelFresh($warnStamp,3600);
            // Persist the outcome of the last REQUEST; a 5-minute PV poll must not clear a network failure.
            $this->dwSetIfDifferent($vFetchState,json_encode($fetchHistory,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
            $info = [
                'mos' => $this->dwSourceState($mos,$mosStamp,14*3600,true,$fetchHistory['mos']??[],$justDownloaded['mos']),
                'icon' => $this->dwSourceState($icon,$iconStamp,9*3600,$this->setting('DW_OM_ENABLE'),$fetchHistory['icon']??[],$justDownloaded['icon']),
                'ecmwf' => $this->dwSourceState($ecmwf,$ecStamp,15*3600,$this->setting('DW_OM_ENABLE'),$fetchHistory['ecmwf']??[],$justDownloaded['ecmwf']),
            ];
            $solarSourcesFresh = $info['icon']['fresh'] || $info['ecmwf']['fresh'];
            // This JSON distinguishes newly fetched values from cached values and expired data.
            $this->dwSetIfDifferent($vModelStatus,json_encode([
                'checked_at'=>date(DATE_ATOM),
                'retry_after_ms'=>$this->setting('DW_HTTP_RETRY_PAUSE_MS'),
                'max_attempts_per_request'=>2,
                'sources'=>$info
            ],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_SLASHES));
            $this->dwSetIfDifferent($vMosFresh,$info['mos']['fresh']);
            $this->dwSetIfDifferent($vIconFresh,$info['icon']['fresh']);
            $this->dwSetIfDifferent($vECFresh,$info['ecmwf']['fresh']);
            // PV-Gueltigkeit erst nach Pruefung der Stundenabdeckung setzen (siehe unten).

            // Alte Prognosedaten bleiben im Cache, fließen aber bei Überalterung NICHT
            // in die neuen Diagramme und Steuerungswerte ein.
            $joined=$this->dwFutureJoin(
                $info['mos']['fresh'] ? $mos : [],
                $info['icon']['fresh'] ? $icon : [],
                $info['ecmwf']['fresh'] ? $ecmwf : [],168);
            // Aktualisierung nach Forecast-/manuellem Wetterabruf, auch bei
            // Cache-Fallback. KEINE extra Abfrage und keine Aenderung an joined.
            if (in_array($mode, ['all', 'forecast', 'manual'], true)) {
                $this->dwSEMWeatherPublish([
                    'mos' => $mos, 'icon' => $icon, 'ecmwf' => $ecmwf,
                ], $info, time());
            }
            $pvRows=$this->dwFuturePV($joined);
            $mosHours=$this->dw24hours($info['mos']['fresh'] ? $mos : []);
            $this->dwWeatherArchiveCaptureMOS($mosHours[0] ?? null, (bool)$info['mos']['fresh']);
            $rain24=0.0;$rainSeen=false;$sun24=0.0;$sunSeen=false;$probMax=null;$gh24=0.0;$ghiSeen=false;
            foreach ($mosHours as $h) {
                if ($h['rain']!==null) { $rain24+=$h['rain']; $rainSeen=true; }
                if ($h['sun']!==null) { $sun24+=$h['sun']; $sunSeen=true; }
                if (($h['ghi'] ?? null)!==null) { $gh24+=$h['ghi']/1000; $ghiSeen=true; }
                if ($h['prob']!==null) $probMax=$probMax===null?$h['prob']:max($probMax,$h['prob']);
            }
            if (($mosHours[0]['temp'] ?? null)!==null) $this->dwSetIfDifferent($vNowTemp,round($mosHours[0]['temp'],2));
            if ($rainSeen) $this->dwSetIfDifferent($vRain24,round($rain24,2));
            if ($sunSeen) $this->dwSetIfDifferent($vSun24,round($sun24/3600,2));
            if ($ghiSeen) $this->dwSetIfDifferent($vGHI24,round($gh24,3));
            if ($probMax!==null) $this->dwSetIfDifferent($vProb24,(int)round($probMax));
            if (($mosHours[0]['ghi'] ?? null)!==null) $this->dwSetIfDifferent($vGHINext,round($mosHours[0]['ghi'],2));

            $start = $pvRows[0]['ts'] ?? (int)(ceil(time()/3600)*3600);
            $tomorrow = strtotime('tomorrow 00:00:00');
            $dayAfter = strtotime('tomorrow 00:00:00 +1 day');
            $pv24 = $this->dwSumFuture($pvRows,'pv_kwh',$start,$start+86400);
            $pvRest = $this->dwSumFuture($pvRows,'pv_kwh',$start,$tomorrow);
            $pvTomorrow = $this->dwSumFuture($pvRows,'pv_kwh',$tomorrow,$dayAfter);
            $pv7 = $this->dwSumFuture($pvRows,'pv_kwh',$start,$start+168*3600);
            $readyPV = $solarSourcesFresh && $pv24 !== null;
            $this->dwSetIfDifferent($vPVFresh,$readyPV);
            $this->dwSetIfDifferent($vPV7Fresh,$solarSourcesFresh && $pv7 !== null);
            $this->dwSetIfDifferent($vPVMorrowValid,$solarSourcesFresh && $pvTomorrow !== null);
            // Automationswerte niemals mit einem frueheren (inzwischen ungueltigen) Ertrag belassen.
            $this->dwSetIfDifferent($vPV24,$readyPV ? $pv24 : 0.0);
            $this->dwSetIfDifferent($vPVRest,$readyPV && $pvRest!==null ? $pvRest : 0.0);
            $this->dwSetIfDifferent($vPVMorgen,$solarSourcesFresh && $pvTomorrow!==null ? $pvTomorrow : 0.0);
            $this->dwSetIfDifferent($vPV7,$solarSourcesFresh && $pv7!==null ? $pv7 : 0.0);
            $this->dwSetIfDifferent($vPVNext,$readyPV && ($pvRows[0]['pv_kwh'] ?? null)!==null
                ? round((float)$pvRows[0]['pv_kwh'],3) : 0.0);
            // Erzeuger-Messwerte aus dem PV-Zaehlersystem (ohne zusaetzliche Wetterdownloads).
            $obsNow=time();
            $obsReading=$this->dwPVGetReading($obsNow);
            $oldState=json_decode((string)GetValue($vRealityState),true);
            if(!is_array($oldState)) $oldState=[];
            // Niemals eine unbelegte Messung als gueltige Ist-Prognose darstellen.
            if($obsReading['configured']) {
                $history=$this->dwPVProcessHistory($oldState,$obsReading,$icon,$ecmwf,$info,$obsNow);
                $reality=$this->dwPVMakeReport($history,$obsReading,$pvRows,$obsNow);
                $this->dwSetIfDifferent($vRealityState,json_encode($history['state'],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
            } else {
                $history=['state'=>$oldState,'learning'=>$this->dwPVLearning($oldState['days']??[],date('Y-m-d',$obsNow))];
                $reality=['configured'=>false,'errors'=>$obsReading['errors'],'learning'=>$history['learning']];
            }
            $validIst=$obsReading['configured'] && $obsReading['day']!==null && empty($reality['today_counter_error']);
            $this->dwSetIfDifferent($vRealityMeasValid,$validIst);
            $this->dwSetIfDifferent($vRealityExpectedValid,$validIst && $reality['today_expected_kwh']!==null);
            if($obsReading['day']!==null && $validIst) $this->dwSetIfDifferent($vRealityDay,round($obsReading['day'],3));
            if($obsReading['total']!==null) $this->dwSetIfDifferent($vRealityTotal,round($obsReading['total'],3));
            if($obsReading['power']!==null) $this->dwSetIfDifferent($vRealityPower,round($obsReading['power'],3));
            if($obsReading['configured']) {
                if($reality['difference_sofar_kwh']!==null) $this->dwSetIfDifferent($vRealityDiff,$reality['difference_sofar_kwh']);
                if($validIst && $reality['today_expected_kwh']!==null) $this->dwSetIfDifferent($vRealityDayExpected,$reality['today_expected_kwh']);
                if($reality['rest_adjusted_kwh']!==null) $this->dwSetIfDifferent($vRealityRest,$reality['rest_adjusted_kwh']);
                if($pvTomorrow!==null) $this->dwSetIfDifferent($vRealityTomorrow,round($pvTomorrow*$reality['learning']['factor'],2));
                $this->dwSetIfDifferent($vRealityFactor,$reality['learning']['factor']);
                $this->dwSetIfDifferent($vRealityLearningDays,(int)$reality['learning']['days']);
            }
            $this->dwSetIfDifferent($vRealityJson,json_encode([
                'updated'=>date(DATE_ATOM),'configured'=>$obsReading['configured'],
                'sources'=>['day_id'=>$this->setting('DW_PV_ID_TAGESERTRAG'),'total_id'=>$this->setting('DW_PV_ID_GESAMTERTRAG'),'power_id'=>$this->setting('DW_PV_ID_LEISTUNG')],
                'units'=>['energy'=>'kWh','power'=>'kW'], 'status'=>$obsReading['errors'],
                'learning'=>$history['learning'], 'values'=>$obsReading['configured'] ? [
                    'actual_today_kwh'=>$reality['day_kwh'],
                    'actual_current_kw'=>$reality['power_kw'],
                    'actual_total_kwh'=>$reality['total_kwh'],
                    'forecast_today_frozen_kwh'=>$reality['forecast_fixed_adjusted_kwh'],
                    'forecast_sofar_kwh'=>$reality['forecast_sofar_adjusted_kwh'],
                    'difference_sofar_kwh'=>$reality['difference_sofar_kwh'],
                    'forecast_rest_adjusted_kwh'=>$reality['rest_adjusted_kwh'],
                    'forecast_today_expected_kwh'=>$validIst ? $reality['today_expected_kwh'] : null,
                    'forecast_tomorrow_adjusted_kwh'=>$pvTomorrow!==null?round($pvTomorrow*$history['learning']['factor'],2):null
                ] : null
            ],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_SLASHES));

            // PV-Watt-Prognose aus den bereits gecachten Wettermodellen. Wird durch den
            // bestehenden 5-Minuten-Messtimer laufend neu auf die 24 vollen Stunden ausgerichtet.
            $powerFactor=(float)($history['learning']['factor']??1.0);
            $powerSeries=$this->dwPVPowerSeries($pvRows,$powerFactor,$obsNow);
            $powerSummary=$this->dwPVPowerSummary($powerSeries,$obsNow);
            $fullPowerHours=array_slice($powerSeries,1,24);
            $powerOK=$solarSourcesFresh && $powerSummary['valid'];
            $pvQuality=$this->dwPvDataQuality($powerOK,$powerSeries,$info);
            $this->dwSetIfDifferent($vPowerQuality,$pvQuality['code']);
            $this->dwSetIfDifferent($vPowerQualityText,$pvQuality['label'].' - '.$pvQuality['details']);
            $this->dwSetIfDifferent($vPowerCachedError,$pvQuality['cache_fallback']);
            // Bei Datenverlust sofort sperren; bei neuen gueltigen Daten erst nach
            // dem Schreiben aller Stundenwerte freigeben (Schutz fuer Automationen).
            if(!$powerOK) $this->dwSetIfDifferent($vPowerValid,false);
            // Unvollstaendige Daten 'fail-closed': keine alten Wattwerte fuer Automationen.
            $this->dwSetIfDifferent($vPowerCurrent,$powerOK?(int)$powerSummary['current_hour_mean_w']:0);
            $this->dwSetIfDifferent($vPowerNext,$powerOK?(int)$powerSummary['next_full_hour_mean_w']:0);
            $this->dwSetIfDifferent($vPowerPeak,$powerOK?(int)$powerSummary['peak_full_hours_w']:0);
            $this->dwSetIfDifferent($vPowerRolling3,$powerOK?round((float)$powerSummary['rolling_3h_kwh'],3):0.0);
            $this->dwSetIfDifferent($vPowerRolling6,$powerOK?round((float)$powerSummary['rolling_6h_kwh'],3):0.0);
            $this->dwSetIfDifferent($vPowerRolling24,$powerOK?round((float)$powerSummary['rolling_24h_kwh'],3):0.0);
            for($i=0;$i<24;$i++) {
                $this->dwSetIfDifferent($vPowerHourVars[$i],$powerOK?(int)$fullPowerHours[$i]['forecast_power_w']:0);
            }
            $modelSolarStamp=max($info['icon']['fresh']?$iconStamp:0,$info['ecmwf']['fresh']?$ecStamp:0);
            $this->dwSetIfDifferent($vPowerForecastStamp,$powerOK?$modelSolarStamp:0);
            $jsonPowerOpts=JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_SLASHES;
            $this->dwSetIfDifferent($vPowerHourlyJson,json_encode([
                'location'=>$this->setting('DW_ORT'),'generated_at'=>date(DATE_ATOM,$obsNow),
                'valid_for_automation'=>$powerOK,'available_full_hours'=>$powerSummary['full_hours_available'],
                'forecast_quality'=>$pvQuality,
                'quality_normal_no_known_download_failure'=>($pvQuality['code']===1),
                'source_last_fetch_unix'=>$modelSolarStamp,
                'source_freshness'=>['icon_d2'=>$info['icon']['fresh'],'ecmwf'=>$info['ecmwf']['fresh']],
                'model'=>'prefer ICON-D2, fallback ECMWF IFS',
                'source_status'=>$info,
                'pv_config'=>['peak_kwp'=>$this->setting('DW_PV_KWP'),'tilt_deg'=>$this->setting('DW_PV_TILT'),
                              'azimuth_from_south_deg'=>$this->setting('DW_PV_AZIMUTH'),'performance_ratio'=>$this->setting('DW_PV_PR'),
                              'learning_factor'=>$powerFactor,'ac_power_limit_w'=>$this->setting('DW_PV_AC_LIMIT_W')],
                'unit'=>'W als voraussichtlicher Durchschnitt der jeweils vollen Stunde',
                'current_hour'=>$powerSeries[0],
                'summary'=>$powerSummary,
                'hours'=>$fullPowerHours,
            ],$jsonPowerOpts));
            if($powerOK) $this->dwSetIfDifferent($vPowerValid,true);

            $cmp=$this->dwComparison($joined);
            $this->dwSetIfDifferent($vAgree,$cmp['label']);
            $dailyPV=[];
            for ($i=0;$i<7;$i++) {
                $dayTs=$this->dwPvToday(time(),$i);
                $nextDay=$this->dwPvToday(time(),$i+1);
                $from=max($dayTs,$start);
                $dailyPV[]=[
                    'date'=>date('Y-m-d',$dayTs),
                    'energy_kwh'=>$this->dwSumFuture($pvRows,'pv_kwh',$from,$nextDay),
                    'icon_kwh'=>$this->dwSumFuture($pvRows,'pv_icon_kwh',$from,$nextDay),
                    'ecmwf_kwh'=>$this->dwSumFuture($pvRows,'pv_ecmwf_kwh',$from,$nextDay),
                    'today_remaining'=>$i===0
                ];
            }
            $jsonOptions=JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_SLASHES;
            $this->dwSetIfDifferent($vPVHourly,json_encode([
                'location'=>$this->setting('DW_ORT'),'generated'=>date(DATE_ATOM),'valid'=>$readyPV,
                'pv_config'=>['kwp'=>$this->setting('DW_PV_KWP'),'tilt_deg'=>$this->setting('DW_PV_TILT'),'azimuth_from_south_deg'=>$this->setting('DW_PV_AZIMUTH'),'performance_ratio'=>$this->setting('DW_PV_PR')],
                'units'=>['pv_kwh'=>'kWh in der vorangehenden Stunde','gti_wm2'=>'W/m2 Mittelwert der vorangehenden Stunde'],
                'hours'=>$pvRows
            ],$jsonOptions));
            $this->dwSetIfDifferent($vPVSummary,json_encode([
                'location'=>$this->setting('DW_ORT'),'valid'=>$readyPV,'today_rest_kwh'=>$pvRest,
                'next_24h_kwh'=>$pv24,'tomorrow_kwh'=>$pvTomorrow,'next_168h_kwh'=>$pv7,
                'valid_tomorrow'=>$solarSourcesFresh && $pvTomorrow!==null,
                'valid_next_168h'=>$solarSourcesFresh && $pv7!==null,'days'=>$dailyPV
            ],$jsonOptions));
            $this->dwSetIfDifferent($vModelsJson,json_encode([
                'location'=>$this->setting('DW_ORT'),'generated'=>date(DATE_ATOM),'sources'=>$info,
                'forecast_quality'=>$pvQuality,
                'ecmwf_model'=>$ecLabel,'comparison'=>$cmp,'summary_24h'=>[
                    'mos'=>$this->dwMiniSummary($joined,'mos'),
                    'icon'=>$this->dwMiniSummary($joined,'icon'),
                    'ecmwf'=>$this->dwMiniSummary($joined,'ecmwf')
                ]
            ],$jsonOptions));

            $days=$this->dwAggregateDay($mos);
            $this->dwSetIfDifferent($vDaily,$this->dwDailyHtml($days,$warnings,$warnOK,$warnStamp,$stationName,$stationId,$mosStamp,$errors['mos'], $hookPath,$controlToken,$hookReady,$vDaily));
            $this->dwSetIfDifferent($vHourly,$this->dwHourlyHtml($joined,$warnings,$warnOK,$warnStamp,$stationName,$stationId,$mosStamp,$errors['mos'],
                ['ICON-D2'=>$info['icon'],'ECMWF'=>$info['ecmwf']], $hookPath,$controlToken,$hookReady,$vHourly));
            $this->dwSetIfDifferent($vWarning,$this->dwWarningHtml($warnings,$warnOK,$warnStamp));
            $pvRendered=$this->dwPvHtml($pvRows,$joined,$warnings,$warnOK,$warnStamp,$stationName,$stationId,$mosStamp,$info,[
                'series'=>$powerSeries, 'summary'=>$powerSummary, 'reading'=>$obsReading,
                'factor'=>$powerFactor, 'quality'=>$pvQuality, 'info'=>$info,
            ]);
            if($pvQuality['code']===2) {
                $insert='<div class="dwx-notice"><strong>Wetterdaten eingeschraenkt:</strong> '.$this->dwEsc($pvQuality['details']).'. Die 24h-Leistungsprognose bleibt verfuegbar (Qualitaet 2).</div>';
                $needle='<div class="dwx-footer">'; $place=strrpos($pvRendered,$needle);
                if($place!==false) $pvRendered=substr_replace($pvRendered,$insert,$place,0);
            }
            // Messwerte unterhalb der kombinierten Ertrags- und Leistungskachel einblenden.
            // Der Block steht vor dem letzten schliessenden DIV der Kachel.
            $pos=strrpos($pvRendered,'<div class="dwx-footer">');
            if($pos!==false) $pvRendered=substr_replace($pvRendered,$this->dwPVMeasuredInline($reality),$pos,0);
            $this->dwSetIfDifferent($vPvTile,$pvRendered);
            $this->dwSetIfDifferent($vReality,$this->dwPVRealityHtml($reality,$warnings,$warnOK,$warnStamp));
            $this->dwSetIfDifferent($vCompare,$this->dwCompareHtml($joined,$pvRows,$warnings,$warnOK,$warnStamp,$stationName,$stationId,$mosStamp,$info,$cmp, $hookPath,$controlToken,$hookReady,$scriptID));
            // Existing links to the old power tile continue receiving data.
            // New installations do not register this redundant HTML variable.
            if ($vPvPowerTile > 0) {
                $this->dwSetIfDifferent($vPvPowerTile,$this->dwPVPowerHtml($powerSeries,$powerSummary,$obsReading,$powerFactor,$warnings,$warnOK,$warnStamp,$info,$pvQuality));
            }
            $sourceLabels=['mos'=>'MOSMIX','icon'=>'ICON-D2','ecmwf'=>'ECMWF'];
            $statusParts=[];
            foreach($sourceLabels as $source=>$title) {
                $entry=$info[$source];
                $description=$entry['label'];
                if($entry['age_min']!==null) $description.=' ('.(int)$entry['age_min'].' min)';
                if($entry['cached_after_error'] && $entry['error']!=='') {
                    $description.='; Ursache: '.$entry['error'];
                } elseif(!$entry['fresh'] && $entry['error']!=='') {
                    $description.='; '.$entry['error'];
                }
                $statusParts[]=$title.': '.$description;
            }
            $statusParts[]='DWD-Warnungen: '.($warnOK?'gueltig':'NICHT geprueft / nicht aktuell');
            if($errors['warnings']!=='') $statusParts[]='Warnungen: '.$errors['warnings'];
            $statusParts[]='PV-Automationen: '.$pvQuality['label'].' (Qualitaet '.$pvQuality['code'].')';
            $status=implode(' | ',$statusParts);
            $this->dwSetIfDifferent($vStatus,$status);
            $this->SendDebug('Wetterstatus', $status, 0);
            // Ein langer Wetterdownload darf inzwischen geaenderte Live-Messwerte
            // nicht mit dem vorher eingelesenen PV-Wert ueberschreiben.
            $this->dwPvLiveUpdateWebContents($this->dwPvLiveValues());
            $this->dwPushVisualizationPayload($this->dashboardPayload());
        } catch (Throwable $e) {
            $this->dwLog('Modul-Laufzeitfehler: ' . $this->dwSafeFetchError($e->getMessage()));
            $this->SendDebug('Fehler', $this->dwSafeFetchError($e->getMessage()), 0);
        } finally {
            date_default_timezone_set($previousTimezone);
            IPS_SemaphoreLeave($lock);
        }
    }

    /**
     * Sechs aktive Einzelkacheln, plus eine native, interaktive Hauptkachel.
     * Ein bestehender alter PV-Leistungs-Webinhalt bleibt als verborgenes
     * Legacy-Objekt erhalten, wird aber nicht erneut angelegt.
     * Die Hauptkachel verwendet die bereits gerenderten Einzelansichten.
     * Keine doppelte Wetter- oder PV-Berechnung und keine Kopie der Fachlogik.
     */
    public function GetVisualizationTile(): string
    {
        $html = file_get_contents(__DIR__ . '/dashboard.html');
        if ($html === false) {
            return '<div>DWD-Dashboard-Vorlage fehlt.</div>';
        }
        $json = json_encode($this->dashboardPayload(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT |
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) $json = '{}';
        return str_replace(
            ['__DWD_DASHBOARD_DATA__','__DWD_THEME_CSS__'],
            [$json,$this->dwThemeCSSRules()],$html);
    }

    /**
     * Symcon nimmt in UpdateVisualizationValue nur uebertragbare Grundtypen an.
     * Strukturierte Dashboard-Nachrichten daher JSON-kodiert als String senden.
     * dashboard.html/handleMessage() dekodiert den JSON-String bereits.
     * Das vermeidet "Cannot auto-convert value for parameter Value".
     */
    private function dwPushVisualizationPayload(array $payload): void
    {
        $json = json_encode($payload,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES |
            JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);
        $this->UpdateVisualizationValue($json);
    }

    /** HTML-SDK-Aktion ist an die Rechte der Symcon-Visualisierung gebunden. */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident !== 'DashboardRefresh') {
            throw new InvalidArgumentException('Unbekannte Dashboard-Aktion');
        }
        $accepted = $this->RequestRefresh();
        $payload = $this->dashboardPayload();
        $payload['notice'] = $accepted
            ? 'Datenabruf angefordert. Die Kacheln werden nach Abschluss aktualisiert.'
            : 'Aktualisierung derzeit nicht moeglich: Sperrfrist oder unvollstaendige Konfiguration.';
        $this->dwPushVisualizationPayload($payload);
    }

    private function dashboardValue(string $ident, mixed $fallback = null): mixed
    {
        $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
        return $id !== false ? GetValue((int)$id) : $fallback;
    }

    /** Daten fuer die kompakte Uebersicht; Details bleiben 1:1 aus Einzelkacheln. */
    private function dashboardPayload(): array
    {
        $configured = $this->configurationValid();
        $location = trim((string)$this->setting('DW_ORT'));
        if (!$configured) {
            return ['configured'=>false,'location'=>$location,'updated'=>'',
                'quality'=>'Einrichtung ausstehend','items'=>[],'live'=>[],
                'appearance_css'=>$this->dwThemeCSSRules()];
        }
        $stamp = (int)$this->dashboardValue('DWD_FORECAST_TIME', 0);
        $mosValid = (bool)$this->dashboardValue('DWD_MOS_VALID', false);
        $pvValid = (bool)$this->dashboardValue('DWD_PV_VALID', false);
        $pvPowerValid = (bool)$this->dashboardValue('DWD_PV_LEISTUNG_24H_VALID', false);
        $measured = (bool)$this->dashboardValue('DWD_PV_IST_GUELTIG', false);
        $warnValid = (bool)$this->dashboardValue('DWD_WARN_VALID', false);
        $warnCount = max(0, (int)$this->dashboardValue('DWD_WARN_COUNT', 0));
        $warnLevel = $warnValid && $warnCount ? min(5, max(1, (int)$this->dashboardValue('DWD_WARN_MAXLEVEL', 0))) : 0;
        $sourceCount = 0;
        foreach (($this->setting('DW_OM_ENABLE') ? ['DWD_MOS_VALID', 'DWD_ICON_VALID', 'DWD_ECMWF_VALID'] : ['DWD_MOS_VALID']) as $ident) {
            if ((bool)$this->dashboardValue($ident, false)) $sourceCount++;
        }
        $configuredSources = $this->setting('DW_OM_ENABLE') ? 3 : 1;
        $reading = static function(mixed $value, int $digits=1): string {
            return is_numeric($value) ? number_format((float)$value, $digits, ',', '.') : '–';
        };
        $forecastRows = json_decode((string)$this->dashboardValue('DWD_CACHE_FORECAST', ''), true);
        $tempSpark = [];
        if (is_array($forecastRows)) {
            $now = time();
            foreach ($forecastRows as $row) {
                if (!is_array($row) || !isset($row['ts'], $row['temp'])) continue;
                if ((int)$row['ts'] >= $now && is_numeric($row['temp'])) {
                    $tempSpark[] = round((float)$row['temp'], 1);
                    if (count($tempSpark) >= 24) break;
                }
            }
        }
        $pvRows = json_decode((string)$this->dashboardValue('DWD_PV_LEISTUNG_24H_JSON', ''), true);
        $powerSpark = [];
        foreach (($pvRows['hours'] ?? []) as $row) {
            if (is_array($row) && is_numeric($row['forecast_power_w'] ?? null)) {
                $powerSpark[] = round((float)$row['forecast_power_w']);
            }
            if (count($powerSpark) >= 24) break;
        }
        $liveValues = $this->dwPvLivePresentation($this->dwPvLiveValues());
        $items = [
            ['key'=>'week','title'=>'10-Tage-Wetter','shortTitle'=>'10 Tage','icon'=>'☀',
                'metric'=>$mosValid ? $reading($this->dashboardValue('DWD_TEMP_1H'),1) : '–',
                'unit'=>'°C nächste Stunde','description'=>'Wetterlage, Temperaturen und Tageswerte',
                'footer'=>'10 Tage · DWD MOSMIX','spark'=>$mosValid ? $tempSpark : [],
                'ident'=>'DWD_KACHEL_7T'],
            ['key'=>'hour','title'=>'24-Stunden-Wetter','shortTitle'=>'24 Stunden','icon'=>'◷',
                'metric'=>$mosValid ? $reading($this->dashboardValue('DWD_REGEN_24H'),1) : '–',
                'unit'=>'mm Regen / 24 h','description'=>$mosValid ? 'Sonne: '.$reading($this->dashboardValue('DWD_SONNE_24H'),1).' h · 2-Stunden-Raster' : 'Noch keine gültige Prognose',
                'footer'=>'Temperatur · Regen · Sonnenschein', 'spark'=>$mosValid ? $tempSpark : [],
                'ident'=>'DWD_KACHEL_24H'],
            ['key'=>'warnings','title'=>'Wetterwarnungen','shortTitle'=>'Warnungen','icon'=>'!',
                'metric'=>!$warnValid ? 'Ungeprüft' : ($warnCount===0 ? 'Warnungsfrei' : $warnCount.' aktiv'),
                'unit'=>$warnCount>0 && $warnValid ? 'Höchste Warnstufe: '.$warnLevel : '',
                'description'=>!$warnValid ? 'Warnstatus derzeit nicht verifiziert' : ($warnCount ? 'Amtliche Warnungen für das gewählte Gebiet' : 'Keine aktiven amtlichen Warnungen'),
                'footer'=>'DWD WarnWetter', 'warnLevel'=>$warnLevel,
                'ident'=>'DWD_KACHEL_WARN'],
            ['key'=>'pv','title'=>'PV-Prognose · Ertrag & Leistung','shortTitle'=>'PV-Prognose','icon'=>'☼',
                'metric'=>$pvValid ? $reading($this->dashboardValue('DWD_PV_24_KWH'),1) : '–',
                'unit'=>'kWh nächste 24 h','description'=>$reading($this->setting('DW_PV_KWP'),1).' kWp · '.
                    ($pvPowerValid ? 'nächste volle Stunde '.$reading($this->dashboardValue('DWD_PV_LEISTUNG_NAECHSTE_STUNDE_W'),0).' W' : 'PV-Leistungsdaten nicht freigegeben'),
                'footer'=>'Ertrag & Leistung · 7 Tage / 24 h',
                'spark'=>$pvPowerValid ? $powerSpark : [],'ident'=>'DWD_KACHEL_PV'],
            ['key'=>'reality','title'=>'PV-Prognose & Ist','shortTitle'=>'PV-Ist','icon'=>'↗',
                'metric'=>$measured ? $reading($this->dashboardValue('DWD_PV_IST_HEUTE_KWH'),1) : '–',
                'unit'=>'kWh heute erzeugt',
                'description'=>$measured ? 'Aktuell: '.$reading($this->dashboardValue('DWD_PV_IST_LEISTUNG_KW'),2).' kW' : 'PV-Messwerte fehlen oder sind veraltet',
                'footer'=>'Messwerte · Lernfaktor · Historie','ident'=>'DWD_KACHEL_PV_IST'],
            ['key'=>'models','title'=>'Wettermodelle im Vergleich','shortTitle'=>'Modelle','icon'=>'≋',
                'metric'=>$sourceCount.' / '.$configuredSources,
                'unit'=>'Modelle verfügbar','description'=>'MOSMIX'.($this->setting('DW_OM_ENABLE') ? ' · ICON-D2 · ECMWF' : ''),
                'footer'=>'Modellqualität · manueller Abruf','ident'=>'DWD_KACHEL_MODELLE'],
        ];
        foreach ($items as &$item) {
            $item['html'] = (string)$this->dashboardValue($item['ident'], '');
            unset($item['ident']);
        }
        unset($item);
        return [
            'configured'=>true,'location'=>$location,
            'updated'=>$stamp>0 ? (new DateTimeImmutable('@'.$stamp))->setTimezone(new DateTimeZone('Europe/Berlin'))->format('d.m.Y H:i').' Uhr' : '',
            'quality'=>$mosValid ? ($pvPowerValid ? 'Wetter und PV bereit' : 'Wetter bereit · PV eingeschränkt') : 'Wetterdaten fehlen / veraltet',
            'live'=>$liveValues,
            'appearance_css'=>$this->dwThemeCSSRules(),
            'items'=>$items
        ];
    }

    /** GET nur Leseseite, POST nur mit geheimem Instanz-Token. */
    protected function ProcessHookData(): void
    {
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        $token = $this->ReadAttributeString('ControlToken');
        $method = (string)($_SERVER['REQUEST_METHOD'] ?? '');
        if ($method === 'GET' && (string)($_GET['dwd_view'] ?? '') === 'warnings') {
            $expected = hash_hmac('sha256', 'dwd-warnings-only-v1', $token);
            if ($token === '' || !hash_equals($expected, (string)($_GET['dwd_key'] ?? ''))) {
                $this->hookResponse(403, 'Warnungsansicht nicht autorisiert.', false);
                return;
            }
            $warnings = json_decode((string)$this->GetValue('DWD_CACHE_WARNINGS'), true);
            $warnings = is_array($warnings) ? $warnings : [];
            $stamp = (int)$this->GetValue('DWD_WARNING_TIME');
            $valid = (bool)$this->GetValue('DWD_WARN_VALID') && $stamp > 0 && $stamp >= time() - 3600;
            header('Content-Type: text/html; charset=UTF-8');
            echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' .
                '<title>DWD Warnungen ' . $this->dwEsc($this->setting('DW_ORT')) . '</title>' .
                '<style>html,body{margin:0;background:#0b0d10}body{padding:12px;max-width:1080px;margin:auto}</style>' .
                '</head><body><nav style="margin:0 0 8px">' .
                '<button type="button" style="font:12px system-ui;color:var(--dwd-accent-ink,#e3c88a);background:var(--dwd-subtle,#20242a);border:1px solid var(--dwd-border,#444a50);padding:7px 10px;border-radius:6px;cursor:pointer" ' .
                'onclick="if(window.opener){window.close()}else{history.back()}" ' .
                'aria-label="Zurück zur vorherigen Ansicht">&larr; Zurück</button></nav>' .
                $this->dwWarningHtml($warnings, $valid, $stamp) . '</body></html>';
            return;
        }
        // Hourly forecast read-only endpoint: only the holder of the instance-
        // specific HMAC link can view this tile. No action is triggered by GET.
        if ($method === 'GET' && (string)($_GET['dwd_view'] ?? '') === 'hour') {
            $expected = hash_hmac('sha256', 'dwd-hour-only-v1', $token);
            if ($token === '' || !hash_equals($expected, (string)($_GET['dwd_key'] ?? ''))) {
                $this->hookResponse(403, '24-Stunden-Ansicht nicht autorisiert.', false);
                return;
            }
            $hourHtml = (string)$this->GetValue('DWD_KACHEL_24H');
            if ($hourHtml === '') {
                $this->hookResponse(503, 'Noch keine 24-Stunden-Vorhersage vorhanden.', false);
                return;
            }
            header('Content-Type: text/html; charset=UTF-8');
            header('X-Frame-Options: SAMEORIGIN');
            echo '<!doctype html><html lang="de"><head><meta charset="utf-8">' .
                '<meta name="viewport" content="width=device-width,initial-scale=1">' .
                '<title>24-Stunden-Wetter ' . $this->dwEsc($this->setting('DW_ORT')) . '</title>' .
                '<style>html,body{margin:0;background:#0b0d10}body{padding:12px;max-width:1100px;margin:auto}</style>' .
                '</head><body>' . $hourHtml . '</body></html>';
            return;
        }
        if ($method !== 'POST' || $token === '' ||
            !hash_equals($token, (string)($_POST['dwd_token'] ?? ''))) {
            $this->hookResponse(403, 'Aktion nicht autorisiert.', false);
            return;
        }
        if ((string)($_POST['dwd_action'] ?? '') !== 'refresh') {
            $this->hookResponse(400, 'Unbekannte Aktion.', false);
            return;
        }
        $success = $this->RequestRefresh();
        $this->hookResponse($success ? 202 : 429,
            $success ? 'Datenabruf angefordert. Kacheln aktualisieren sich danach.' : 'Bitte kurz warten: Abruf bereits angefordert oder Sperrfrist aktiv.',
            $success);
    }

    private function hookResponse(int $code, string $message, bool $success): void
    {
        http_response_code($code);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Frame-Options: SAMEORIGIN');
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><style>' .
            'html,body{background:#15171b;color:' . ($success ? '#b8e3bd' : '#ffc5ad') . ';font:12px system-ui,sans-serif;margin:0;padding:4px}' .
            '</style></head><body>' . $this->dwEsc($message) . '</body></html>';
    }

    /** Importiert ALTE Daten unter der bisherigen Kategorie, nie Variablen-IDs selbst verschieben. */
    public function ImportLegacy(): int
    {
        $oldCategory = (int)$this->ReadPropertyInteger('LegacyCategoryID');
        if ($oldCategory <= 0 || !IPS_ObjectExists($oldCategory) || $oldCategory === $this->InstanceID) {
            throw new RuntimeException('Bitte die alte DWD-Kategorie-ID als LegacyCategoryID einstellen.');
        }
        if ($this->ReadAttributeBoolean('LegacyImported')) {
            throw new RuntimeException('Altdaten wurden fuer diese Instanz bereits importiert.');
        }
        $idMap = $this->ensureVariables();
        $copy = [
            'DWD_CACHE_FORECAST', 'DWD_CACHE_WARNINGS', 'DWD_CACHE_ICON', 'DWD_CACHE_ECMWF',
            'DWD_FORECAST_TIME', 'DWD_WARNING_TIME', 'DWD_ICON_TIME', 'DWD_ECMWF_TIME',
            'DWD_STATION_ID', 'DWD_STATION_NAME', 'DWD_LAST_STATION_SEARCH',
            'DWD_ECMWF_MODELNAME', 'DWD_FETCH_STATE_JSON', 'DWD_PV_IST_STATE_JSON'
        ];
        $count = 0;
        foreach ($copy as $ident) {
            $src = @IPS_GetObjectIDByIdent($ident, $oldCategory);
            $dst = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
            if ($src === false || $dst === false) {
                continue;
            }
            $a = IPS_GetVariable($src)['VariableType'];
            $b = IPS_GetVariable($dst)['VariableType'];
            if ($a !== $b) {
                continue;
            }
            $this->dwSetIfDifferent($dst, GetValue($src));
            $count++;
        }
        if ($count === 0) {
            throw new RuntimeException('Keine kompatiblen Variablen in der bisherigen Kategorie gefunden.');
        }
        $this->WriteAttributeBoolean('LegacyImported', true);
        $this->dwLog('Alte Wetter-/PV-Lerndaten importiert: ' . $count . ' Werte.');
        return $count;
    }
}
