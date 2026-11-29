## Update auf 1.1.16 – Warnungsdesign

Das Update von V1.1.15 auf V1.1.16 ändert ausschließlich das Erscheinungsbild der DWD-Warnungskachel. Instanzkonfiguration, IDs der vorhandenen sieben Kacheln, PV-Lerndaten und WebHook-Adressen bleiben erhalten. Keine neue Instanz nötig. Nach dem GitHub-Update die Ansicht gegebenenfalls einmal neu laden.

# Migration vom Skript V3.5 zum Symcon-Modul

- Vorher ein Backup von Symcon erstellen.
- Altes Skript `49498` und seine drei zyklischen Ereignisse deaktivieren.
- Neue Modulinstanz anlegen und die Einstellungen (insbesondere 22,5 kWp / 25° / +20° sowie Messwert-IDs) prüfen.
- Im Konfigurationsformular `LegacyCategoryID` mit der bisherigen Wetterkategorie **37851** belegen und übernehmen.
- Einmalig `DWDW_ImportLegacy(<neue Instanz-ID>);` über die Modulaktion ausführen.
- Das Modul kopiert `DWD_PV_IST_STATE_JSON`, Prognose-Zeitstempel und Wetter-Caches. Es verschiebt **keine** alten Objekte oder Variablen-IDs.
- Anschließend `DWDW_RequestRefresh(<neue Instanz-ID>);` aufrufen.
- In der Kachelvisualisierung die neuen `DWD_KACHEL_*`-Variablen auswählen. KNX- oder Wallbox-Automationen auf neue Modulvariablen umstellen und Freigabe-/Qualitätswerte berücksichtigen.
- Alten WebHook `/hook/dwd-mosmix-49498` optional im WebHook Control entfernen; neuen `/hook/dwd-weather-<InstanzID>` verwenden.
- Das alte Skript und die Kategorie nicht löschen, bevor die Kacheln, Werte und PV-Historie geprüft wurden.

Bei geänderten Standort-/PV-Parametern wird der Cache bzw. Lernspeicher zurückgesetzt. Deshalb **zuerst die Modulkonfiguration abschließend festlegen und dann importieren**.

## Update von Modul V1.1.12 auf V1.1.13

Bestehende Instanz beibehalten. Bei Bedarf im neuen Formularbereich „Außentemperatur“ ein oder mehrere Integer-/Float-Sensoren auswählen (alle in °C). Die Liste ist bei vorhandenen Instanzen zunächst leer. Kein PV-Lernspeicher-Reset und keine Änderung an der Standortwahl. Die neue Sensoranzeige erscheint nach der nächsten berechneten Wetterkachel; die neuen Statusvariablen werden sofort bei `ApplyChanges()` erstellt.

Bei Automationen **beide** Variablen prüfen: `DWD_AUSSENTEMP_IST_VALID` muss `true` sein, bevor `DWD_AUSSENTEMP_IST_C` interpretiert wird. Beim Ausfall aller Sensoren bleibt die Freigabe `false`, und der Float wird als technischer Wert `0.0` ausgegeben.

## Update von Modul V1.1.13 auf V1.1.14

Dateien im vorhandenen GitHub-Repository aktualisieren, Modul in IP-Symcon updaten. Keine Neuinstallation und keine Konfigurationsänderung nötig. Einzig die Kopfzeilen-Angabe zur Zahl gültiger Sensoren und der bisherige 24h-Detailklappbereich werden entfernt. Der Sensor-Popup bleibt unverändert, Modellvergleich und PV-Automationsvariablen bleiben bestehen.

## Aktualisierung auf 1.1.17 (PV-Ertragsprognose)

Reines UI-Update der vierten Kachel. Vorhandene Modulinstanzen, Einstellungen, Daten-Caches,
PV-Lernhistorie und Objekt-IDs bleiben erhalten. Das GitHub-Repository wie gewohnt aktualisieren;
es ist weder eine neue Instanz noch eine erneute Sensorauswahl erforderlich.

Die PV-Tageswerte nach ICON-D2/ECMWF und das Globalstrahlungsdiagramm sind weiterhin
in der PV-Kachel vorhanden, jedoch in nativen aufklappbaren Bereichen.
