## Update von 1.1.35 auf 1.1.36

Nur CSS/HTML-Layout der PV-Prognose- und PV-Ist-Kachel sowie rein informative Beschriftungen im Symcon-Konfigurationsformular. Die Standardwerte aus `DWDWeather::INTERNAL_DEFAULTS` bleiben vollständig unverändert, ebenso die hinterlegten 0-Werte, IDs und Daten. Beim Update das vorhandene Repository aktualisieren und die bestehende Instanz beibehalten; gespeicherte Historien, Wetter-Archive, SEM-Stunden-JSON und PV-Lernwerte bleiben erhalten.

## Update 1.1.34 → 1.1.35

Das Repository aktualisieren und die bestehende SymconPVWetter-Instanz beibehalten. Die Tagesübersicht heißt nun **10-Tage-Vorhersage** und zeigt zehn Kalendertage ab heute. Intern gilt für `DW_TAGE=0` und eine vor Version 1.1.35 gespeicherte `7` automatisch der neue Umfang von zehn Tagen. Die Ident `DWD_KACHEL_7T` bleibt aus Kompatibilitätsgründen **unverändert**, ebenso EnergyManager- und PV-Schnittstellen. Keine neuen Variablen und kein Zurücksetzen gespeicherter Archivdaten. Die obere Freifläche wird auf sechs Pixel reduziert.

## Update von 1.1.33 auf 1.1.34

Reines Layout-/Zoom-Update der vorhandenen sechs Kacheln. Eine bestehende Modulinstanz beibehalten, GitHub-Dateien aktualisieren und die Modulbibliothek neu laden. Keine neuen Einstellungen, keine neuen IDs, keine Änderungen an Live-PV, Wetter-Archiv, EnergyManager-Schnittstelle oder den gespeicherten Prognosewerten. Titel „PV-Ist“ und „Modelle“ tauschen ihre Navigation-/Übersichtspositionen.

## Update von 1.1.32 auf 1.1.33

Nur CSS/JavaScript für die Zoom-Darstellung geändert. Dateien des vollständigen Modulpakets in das bestehende GitHub-Repository übernehmen, Bibliothek in IP-Symcon aktualisieren und die **bestehende Instanz** beibehalten. Keine neue Instanz, keine Änderung von Variablen oder PV-Lerndaten. Der Zoom benötigt auf Smartphones kein vertikales Scrollen mehr und orientiert sich am Dreifachen der normalen Diagrammhöhe.

## Update von 1.1.31 auf 1.1.32 – Freiraum am Kachelkopf

Nur CSS: Einzelkacheln und Hauptkachel halten oben 36 px frei, damit der Wetter-/PV-Inhalt nicht mit Symcon-Bedienelementen kollidiert. GitHub-Repository aktualisieren und die bestehende Instanz beibehalten. Es entstehen keine neuen Variablen, und die Schnittstelle `DWD_SEM_WEATHER_HOURLY_JSON` wird nicht veraendert. Bei bereits geoeffneter Visualisierung gegebenenfalls Seite einmal neu laden.

## Upgrade von Version 1.1.30 auf 1.1.31: EnergyManager-Wetterstunden

Vollständiges GitHub-ZIP entpacken und den **Inhalt im Repository-Stamm** aktualisieren.
Bibliothek in IP-Symcon aktualisieren und die **bestehende** PVWetter-Instanz
öffnen / Änderungen übernehmen. Weder Instanz noch bisherige Kachel- oder PV-
Variablen löschen. Die zwei SEM-Variablen erscheinen neu direkt unter der Instanz.
Die Stringvariable aus `DWD_SEM_WEATHER_HOURLY_JSON` im EnergyManager unter
„Wetterprognose als Stunden-JSON“ auswählen. Die Integrität lässt sich über
`DWD_SEM_WEATHER_HOURLY_VALID` und `valid_until` im JSON kontrollieren.
Bei unvollständiger Ersteinrichtung lautet `valid: false`; nach verfügbarem
Wetterabruf mit mindestens 24 vollständig belegten Stunden wird `valid: true`.

Die neue Schnittstelle ist ausschließlich lesend; keine neue Konfiguration,
kein zweiter Prognoseabruf und keine Änderung an `SEM_GetForecast()`.
Alte Repository-Reste wie `tools/` müssen weiterhin entfernt sein,
da IP-Symcon sie sonst als ungültige Module interpretiert.

## Update 1.1.29 auf 1.1.30 – Diagramm-Zoom

Vorhandene GitHub-Bibliothek aktualisieren und dieselbe Wetterinstanz weiterverwenden. Nur CSS/JavaScript für die Zoom-Darstellung und die fixierte Skala geändert: 19-px-Messwertzahlen, größeres Diagramm, farbgleiche Achse (auch Light Mode) und nur Plot-Randabdeckung. Keine Änderungen an Instanz-IDs, Wetter-Archiv, PV-Prognose, Lernfunktion oder Messwertvariablen.

**Achtung:** Im GitHub-Hauptverzeichnis darf weiterhin kein `tools/`-Ordner liegen. Falls er aus V1.1.28 übrig ist, vor dem Update ausdrücklich entfernen.

## Update von 1.1.28 auf 1.1.29: Modulstruktur repariert

Fehler: „Modul SymconPVWetter beinhaltet ungültiges Module tools (module.json fehlt)“.

1. Den Inhalt des vollständigen ZIP-Pakets V1.1.29 im vorhandenen GitHub-Repository einspielen.
2. **Die alte Datei `tools/generate_light_theme.py` auf GitHub löschen**. Bei Nutzung von Git lokal: `git rm -r tools`. Bei GitHub-Weboberfläche die Datei im Ordner `tools` über das Dateimenü löschen und den Commit speichern. Damit verschwindet auch der Ordner.
3. Verifizieren, dass im Repo-Stamm `DWDWeather/`, `libs/`, `docs/`, `tests/`, `library.json` und **kein `tools/`** stehen. Das Hilfsskript liegt nun unter `tests/generate_light_theme.py`.
4. Commit/Push und in IP-Symcon die vorhandene Bibliothek über Modules aktualisieren. Die bisherige Wetter-Instanz beibehalten, nicht entfernen.

Es ist keine Änderung der Modul-/Library-GUID oder der gespeicherten Wetter- und PV-Konfiguration erforderlich.

## Update 1.1.27 → 1.1.28: Farbeinstellungen

Nur die Modulbibliothek im bestehenden GitHub-Repository aktualisieren. In **derselben** Instanz erscheint oben die Gruppe „Design: Dark / Light Mode und Akzentfarbe“. Der bisherige Dark Mode mit Gold bleibt als Default bestehen. Für Light Mode im Auswahlfeld „Farbschema“ auf Light stellen; Wunschfarbe mit „Akzentfarbe“ auswählen, danach „Änderungen übernehmen“.

Die Modulinstanz selbst, sechs HTML-Einzelkacheln, numerische Messvariablen und Objekt-IDs werden nicht ausgetauscht. Auch PV-Lernhistorie, Wetter-Archiv und Modell-Caches bleiben erhalten. Zum Umfärben der gespeicherten HTML-Strings ist kein erneuter DWD-Abruf nötig. Das HTML-SDK erhält das neue CSS als Nutzdaten im bestehenden JSON-String-Kanal; die Korrektur aus 1.1.20 bleibt somit bestehen.

**Hinweis:** Die Akzentfarbe betrifft Bedienelemente und optische Hervorhebungen, nicht die amtlichen DWD-Warnfarben oder die farbliche Unterscheidung der Wettermodelle.

## Update von 1.1.26 auf 1.1.27

Reines Frontend-Update der Diagramminteraktion und fixierten Achsen. Bestehende GitHub-Modulinstanz beibehalten, Repository-Inhalt ersetzen, Modulbibliothek aktualisieren und ggf. die Visualisierung neu laden. Keine neuen Variablen oder Archiveinstellungen. Bestehende Daten und Verlauf bleiben erhalten.

## Update 1.1.25 → 1.1.26 (Diagramm-Werte und feste Achsen)

**Nur UI-Update:** Bestehende Modulinstanz nicht löschen oder neu anlegen. Im
vorhandenen GitHub-Repository die Paketdateien ersetzen und die
Modulbibliothek in IP-Symcon aktualisieren. Wetter- und PV-Kachelvariablen,
Archiv-Konfiguration und Historie, Dashboard-Navigation, `UpdateVisualizationValue`
(JSON-String-Fix 1.1.20), Live-Daten und PV-Lernwerte bleiben erhalten.

Klicke in einer der sechs Kacheln auf ein Diagramm. In der Großansicht kannst
du horizontal scrollen, ohne die linke Skalierung zu verlieren. Ein Klick
auf einen Punkt/Balken zeigt Zeitpunkt und den zugehörigen Zahlenwert oben
im Dialog an. Mit **× Schließen** oder **Esc** zurückkehren.

## 1.1.23 – Letzte Kachel (PV-Prognose & Ist)

Nur Darstellung. Bestehende Instanzen, alle Kacheln und Symcon-Variablen bleiben erhalten. Die Ist-Daten und Lerndaten sind unveraendert; in der Ist-Kachel sind Diagnosen jetzt aufklappbar, Fehlerhinweise aber weiterhin direkt sichtbar. Update der Repository-Dateien und anschliessendes Aktualisieren des Moduls reichen aus. Die JSON-Transportkorrektur aus v1.1.20 bleibt enthalten.

## Update von 1.1.21 auf 1.1.22

Nur CSS/HTML-Layout der Kachel „Wettermodelle im Vergleich“. GitHub-Repositorydateien ersetzen und Modulbibliothek in IP-Symcon aktualisieren; vorhandene Instanz behalten. Keine neuen Einstellungen, keine ID-Änderungen und keine Auswirkungen auf gespeicherte Mess- oder PV-Lerndaten. Live-Aktualisierung und JSON-String-Transport (Fix 1.1.20) bleiben erhalten.

## Update von 1.1.20 auf 1.1.21

Die bisherige Modulinstanz beibehalten, den Repository-Inhalt mit diesem Paket aktualisieren und die Modulaktualisierung in Symcon anstossen. Die Kachel "Wettermodelle im Vergleich" erhaelt ein neues Layout. Ihre bisherige Variablen-ID, die Datenquellen, der gesicherte manuelle WebHook-Button, die Modellvergleichsberechnungen und saemtliche Automationsvariablen bleiben erhalten. Die Reparatur von UpdateVisualizationValue aus 1.1.20 darf nicht rueckgaengig gemacht werden. Keine Migration von Einstellungen oder Historie notwendig. Vorherigen Repository-Stand ggf. als Git-Tag sichern.

## Update 1.1.18 -> 1.1.19: PV-Live-Messwerte

Das bestehende GitHub-Repository aktualisieren und im Module Control die
aktualisierte Bibliothek uebernehmen. Die vorhandene Instanz bleibt bestehen;
Messvariablen und Einheiten bleiben unveraendert. Die neue Live-Funktion ist
nach dem Update standardmaessig aktiv, ohne weitere Eingaben. Unter
**PV-Live-Aktualisierung (optional)** koennen die technischen Schwellen
angepasst werden; 0 bedeutet jeweils interner Standard.

Die Hauptkachel empfaengt Wert-Aenderungen ueber das HTML-SDK. Einzelne
HTML-Webinhalt-Variablen werden nur in groesserem Abstand aktualisiert, denn
es gibt dort keinen HTML-SDK-Teilupdate-Kanal. Die zugrundeliegenden
PV-Lern-, Tages- und Wetterprognosen werden deswegen nicht neu berechnet.

Zum Testen in IP-Symcon eine der Quellvariablen manuell mit einem Testwert
aktualisieren (nur wenn dies fuer deine Anlage ungefaehrlich ist), oder auf
eine regulare Aenderung warten. Fuer Leistungswerte gilt eine Untergrenze
von 50 W innerhalb von mindestens 5 Sekunden; kleinere Aenderungen werden
spaetestens nach 30 Sekunden sichtbar. Die Quellvariable muss selbst
aktualisiert werden, sonst gibt es kein Ereignis. Im Objektbaum bleiben
alle bereits verwendeten Ident-Bezeichnungen und Freigabevariablen erhalten.

## Update 1.1.17 -> 1.1.18: Eine statt zwei PV-Prognosekacheln

Die vorhandene `DWD_KACHEL_PV` bleibt **ID-stabil** und erhaelt zusaetzlich die 24-h-Leistungskurve, Live-/Stunden-/Maximalleistung, 24-Stunden-Watt-Tabelle, 3/6/24-h-Ertraege und Lernfaktor. Die Hauptkachel zeigt nur **sechs** Bereiche; "PV-Leistung" gibt es nicht mehr als eigenen Punkt.

Die bisherige `DWD_KACHEL_PV_LEISTUNG_24H` wird bei vorhandenen Instanzen **verborgen, NICHT geloescht** und weiter aktualisiert (Kompatibilitaet fuer alte Verknuepfungen). Falls sie in der alten Visualisierung noch verlinkt ist, **entferne dort nur die alte Verknuepfung**; die Variable im Objektbaum nicht loeschen, wenn du IDs bewahren willst. Bei neuen Instanzen wird die alte Variable nicht mehr angelegt.

Alle numerischen Watt-Variablen einschliesslich `DWD_PV_LEISTUNG_24H_VALID`, `DWD_PV_24H_QUALITAET`, `DWD_PV_LEISTUNG_H01_W` bis `H24_W` bleiben unveraendert. PV-Lernhistorie, Konfiguration und Cache werden nicht zurueckgesetzt.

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
