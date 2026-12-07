# Installation: SymconPVWetter 1.1.31 + EnergyManager-Schnittstelle

1. Das **vollständige** ZIP auspacken. Im ZIP-Stamm liegen `library.json`,
   `DWDWeather/`, `libs/`, `docs/`, `tests/` und `.github/`.
2. Die Dateien in das **bestehende GitHub-Repository** übernehmen.
   Insbesondere `libs/SEMWeatherBridge.php` neu hinzufügen, `DWDWeather/module.php`
   und `library.json` ersetzen. Commit / Push durchführen. Bestehende Ordner
   `tools/` aus älteren fehlerhaften Versionen müssen gelöscht bleiben.
3. In IP-Symcon die vorhandene **Modulbibliothek** auf den neuen Commit aktualisieren.
   **Keine neue Modulinstanz anlegen** und die alte Instanz nicht löschen.
4. Die Instanz **DWD Wetter und PV** öffnen und **Änderungen übernehmen**.
   Unter der Instanz erscheinen die neuen Variablen:
   `DWD_SEM_WEATHER_HOURLY_JSON` (String) und
   `DWD_SEM_WEATHER_HOURLY_VALID` (Boolean).
5. Falls Prognose-Caches vorhanden sind, werden sie direkt verwendet.
   Andernfalls nach dem nächsten regulären Wetterprognoseabruf die Ausgabe
   kontrollieren. Bei nicht ausreichend vielen Temperaturstunden steht
   `valid: false` und `tempC: null` bei fehlenden Stunden.
6. Den EnergyManager öffnen, im vorhandenen Feld
   **„Wetterprognose als Stunden-JSON“** die neue Stringvariable auswählen
   und die Änderungen übernehmen. Keine Änderung an `SEM_GetForecast()`.

## Prüfen

- `schemaVersion` ist `1`, `source` ist `SymconPVWetter`.
- `hours` hat **48** Einträge mit Zeitstempeln im Abstand von exakt 3600 s.
- Die ersten **24** Stunden müssen `valid: true` und numerisches `tempC`
  haben, damit `DWD_SEM_WEATHER_HOURLY_VALID` true ist.
- Bei 48 vollständig gültigen Stunden gilt auch `valid_48h: true`.
- `generated_at`, `forecast_age_seconds`, `sources` und `valid_until`
  dienen zur Erkennung veralteter Daten.

Es gibt **keine zusätzlichen Wetterabfragen** und keine neuen Timer.
Die bestehenden PV-Prognosen, 6 Wetter-/PV-Kacheln, Live-Aktualisierung,
PV-Lernwerte, Wetter-Archiv und Designkonfiguration bleiben unverändert.
