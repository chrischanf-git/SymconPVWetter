# Stündliche Wettervorhersage für Symcon EnergyManager (Schema v1)

**Publisher:** SymconPVWetter, seit 1.1.31, direkt in der PVWetter-Instanz.

## Variablen

| Ident | Typ | Bedeutung |
| --- | --- | --- |
| `DWD_SEM_WEATHER_HOURLY_JSON` | String | Ein vollständiges JSON-Dokument mit 48 Slots |
| `DWD_SEM_WEATHER_HOURLY_VALID` | Boolean | Mindestens 24 aufeinanderfolgende gültige Temperaturstunden und vor Ablauf des verwendeten Quellen-Caches |

Die Stringvariable wird **nicht versteckt** und kann daher im EnergyManager-Feld
**„Wetterprognose als Stunden-JSON“** ausgewählt werden. Im EnergyManager
ist keine Änderung an `SEM_GetForecast()` erforderlich.

## Datenschema und Beispiel

```json
{
  "schemaVersion": 1,
  "source": "SymconPVWetter",
  "timezone": "Europe/Berlin",
  "generated_at": 1796634000,
  "valid_until": 1796641200,
  "valid": true,
  "forecast_age_seconds": 300,
  "horizon_hours": 48,
  "valid_hours": 48,
  "valid_first_24h": 24,
  "valid_48h": true,
  "sources": {},
  "hours": [
    {
      "start_ts": 1796637600,
      "end_ts": 1796641200,
      "tempC": -1.8,
      "valid": true,
      "source": "DWD-MOSMIX",
      "source_updated_at": 1796633700,
      "windMps": 4.5,
      "cloudCoverPct": 70,
      "precipitationMm": 0,
      "globalRadiationWm2": 0
    }
  ]
}
```

Dieses Dokument ist nur ein **verkürztes Strukturbeispiel**. Die tatsächliche
Variablen-Ausgabe enthält immer **48** aufeinanderfolgende Ein-Stunden-Intervalle.
`hours[0].start_ts` ist der nächste volle UTC-Stundenbeginn (genau zur Stunde
ggf. die gerade beginnende volle Stunde). `end_ts = start_ts + 3600`.

### Pflichtfelder

- `schemaVersion = 1`, `source = "SymconPVWetter"`, `timezone = "Europe/Berlin"`
- `generated_at` = Unix-Zeitpunkt der JSON-Erstellung (nicht der Wetterdatenabruf)
- `valid_until` = frühester Ablauftermin der für die **ersten 24 Stunden**
  verwendeten Prognosequellen; wenn das 24-h-Fenster unvollständig ist,
  `valid_until = generated_at` und `valid = false`.
- `valid` = **true nur bei 24 vollständig belegten Temperaturstunden**;
  zusätzliche Stunden 25–48 dürfen einzeln ungültig sein.
- `hours` enthält 48 Objekte, jedes mit `start_ts`, `end_ts`, `tempC`, `valid`,
  `source`; `tempC` ist numerisch oder `null`, `source` ist beim Ausfall `null`.
- `valid_first_24h`, `valid_48h`, `valid_hours`, `forecast_age_seconds` und
  `sources` sind zusätzliche Qualitätsangaben, die der EnergyManager ignorieren darf.

### Optional pro Stunde

| Feld | Einheit | Ursprung |
| --- | --- | --- |
| `windMps` | m/s | Windgeschwindigkeit, aus internem km/h-Wert ÷ 3.6 |
| `cloudCoverPct` | % | Gesamtbewölkung |
| `precipitationMm` | mm | erwarteter Niederschlag für diese Stunde |
| `globalRadiationWm2` | W/m² | Globalstrahlung, Stundenmittel |
| `source_updated_at` | Unix s | Letzter erfolgreicher Abruf der tatsächlich gewählten Quelle |

**Unverfügbar** ist nicht identisch mit **0**: Nur echte Nullwerte werden
als 0 ausgegeben. Fehlt ein optionaler Messwert, wird sein Feld ausgelassen.
Bei nicht verfügbarer Temperatur gilt für den gesamten Slot `valid: false`
mit `tempC: null`. Es wird niemals ein Ausgleichswert geschätzt.

## Herkunft und Zeitbezug

Für **jede Stunde einzeln** wird die frischeste verfügbare, priorisierte
Temperaturquelle ausgewählt: DWD MOSMIX → DWD ICON-D2 → ECMWF IFS. Diese
Priorität ist absichtlich nicht von den Solar-PV-Modellen abhängig.

- Die MOSMIX-Zeitmarke bezeichnet die Vorhersagetemperatur am Intervallende;
  MOSMIX `RR1c` und `Rad1h` beziehen sich auf die **vorangehende** Stunde.
  Ein Slot `21:00–22:00` wird daher aus MOSMIX-Zeitpunkt `22:00` gebildet.
- Bei der Open-Meteo-API (`ICON-D2` / `ECMWF`) bezeichnet die stündliche
  Zeitmarke den **Beginn** des Zeitintervalls; derselbe Slot verwendet `21:00`.
- Pro Slot stammen alle Felder aus **demselben Modell**, kein Mix aus
  Temperatur einer und Niederschlag einer anderen Quelle.
- `start_ts`/`end_ts` sind absolute Unix-Sekunden, keine manuell
  inkrementierten Ortszeitangaben: Der Frühjahrs-Zeitsprung wird übersprungen
  und die doppelte Stunde im Herbst erhält zwei unterschiedliche Zeitstempel.
- Die vorhandenen Frischegrenzen gelten unverändert: MOSMIX 14 h,
  ICON-D2 9 h, ECMWF 15 h. Cache nach einem Abruffehler ist weiter nutzbar,
  solange die Frist nicht überschritten ist. `sources` zeigt Alter,
  Datenstand und Fehler-Cache-Nutzung.

## Aktualisierung und Ressourceneinsatz

Die Variable wird bei `ApplyChanges()` sofort aus dem bestehenden
Prognosecache befüllt und bei jedem Forecast-/manuellen Wetterlauf erneut
erzeugt. Beim 5-Minuten-PV-Messtimer und Warnungsabruf allein erfolgen **keine
zusätzlichen Wetter-API-Abfragen** oder Schnittstellen-Schreibvorgänge.
Die bestehenden PV-Leistungsprognosen, deren Schnittstellen und
Wetterkacheln werden nicht verändert.
