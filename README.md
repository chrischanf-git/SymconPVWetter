## Neu in 1.1.36 – Einheitliches PV-Design und sichtbare interne Standardwerte

Die PV-Prognose und die PV-Ist-Kachel nutzen jetzt dieselben neutralen Hintergründe, Schriftgrößen, Kopfbereiche, Symbolrahmen und Kennzahlen-Raster wie die übrigen Wetterkacheln. Ihre Daten, Prognose-/Messdiagramme, Live-Werte, Modellvergleiche und Diagnosebereiche bleiben erhalten. Die Darstellung gilt für Dark und Light Mode sowie die frei konfigurierbare Akzentfarbe; amtliche Warnfarben und die Bedeutung der PV-Messfarben bleiben unabhängig davon.

Die Instanzkonfiguration zeigt bei **allen 13 erweiterten Zahlenfeldern mit internem 0-Standard** den konkreten Wert direkt in der Feldbeschriftung. Beispiele: Lernstart 5 Tage, Historie 120 Tage, PV-Abtastung 5 Minuten, manuelle Abrufe 90 Sekunden, HTTP-Timeout 20 Sekunden, Wiederholpause 1.500 ms, Vorhersage 10 Tage / 24 Stunden, Live-Leistung 5 s / 50 W / 30 s, Tagesertrag 30 s, Gesamtzähler 60 s. **Die gespeicherten Werte und deren 0-Logik ändern sich nicht.**

## Neu in Version 1.1.35 – kompakterer Kachelkopf und 10-Tage-MOSMIX-Vorschau

- Der vorherige 36-px-Freiraum am oberen Rand aller sechs Einzelkacheln und der Hauptkachel ist auf **6 px** reduziert. Die „Details“-Schaltfläche der Tagesübersicht wurde passend nach oben verschoben; der normale Rahmenabstand bleibt erhalten.
- Die **Wetter-Tagesvorschau** zeigt jetzt **zehn Kalendertage** einschließlich heute. Sie verwendet weiterhin den bereits geladenen DWD MOSMIX_L-Cache; **keine zusätzlichen Downloads** und keine Änderung der stündlichen EnergyManager-Schnittstelle.
- Die Instanzeinstellung `DW_TAGE` hat intern den Standardwert **10**. Bereits gespeicherte Werte **7** werden für die Tagesübersicht automatisch wie 10 behandelt; bestehende Variablen und Objekt-IDs bleiben erhalten.
- Wenn für einzelne späte Tage keine Prognose verfügbar ist, bleiben diese Tage sichtbar, ihre Werte stehen auf „–“ und es werden **keine Temperaturen oder Wetterzustände erfunden**.
- Die **separate PV-Ertragsprognose** (bisher sieben Tage) und die 24-Stunden-Wetteransicht bleiben unverändert. Auch Dark/Light-Mode, Diagrammzoom, Wetterarchiv, Live-Update und SEM-JSON bleiben erhalten.

## Neu in 1.1.34: kompakte Übersicht und sichtbarer Smartphone-Diagrammzoom

Im 7-Tage-Überblick sind Überschrift und „Details“-Schaltfläche horizontal auf einer Höhe. Auf den einzelnen Unterseiten der Hauptkachel steht neben dem Zurück-Pfeil kein zweiter Titel mehr. Die Reihenfolge lautet: **7 Tage · 24 Stunden · Warnungen · PV-Prognose · PV-Ist · Modelle**. Die beiden letzten Kacheln tauschen nur die Plätze, nicht ihre Variablen-IDs oder Inhalte.

Bei Diagrammklicks zentriert sich der Zoom nun in dem Teil des HTML-SDK-Frames, der tatsächlich auf dem Smartphone sichtbar ist, auch wenn die umgebende Symcon-Seite weit nach unten gescrollt wurde. Wenn die Einbettung den übergeordneten Frame nicht einsehen darf, verwendet die Darstellung Bildschirmhöhe und Antippunkt als Fallback. Die vergrößerten Diagramme passen sich weiterhin an die freie Höhe an, die linke Skala bleibt stehen und ausgewählte Messpunkte behalten ihre Werteanzeige. Ein Zoom kann nicht außerhalb der tatsächlichen Größe eines von Symcon eingebetteten Web-Frames erscheinen; falls die App selbst einen sehr kleinen Frame verwendet, kann dieser die Ansicht weiterhin physisch begrenzen.

## Version 1.1.33 – Diagramme im Zoom auf Smartphones kompakter

Die vergrößerten Diagramme sind nun **etwa dreimal so hoch wie in der zugehörigen Kachel** (z. B. 127 → 381 Pixel; bei kurzen Displays wird weiter verkleinert). Bei einem kleinen Smartphone wird die Höhe automatisch auf den verfügbaren Platz reduziert. Es ist **kein vertikales Scrollen im Zoom-Diagramm** nötig; horizontal kann weiterhin gescrollt werden, während die linke Skala stehen bleibt. Der Messpunktbereich passt seine Höhe an und kann bei sehr vielen Werten unabhängig gescrollt werden. Der Zoom-Dialog selbst wird nur so hoch wie nötig. Dies ist ausschließlich eine Layoutänderung; keine Wetter-/PV- oder SEM-Schnittstellenänderung.

## Neu ab 1.1.32: Freier Bereich am oberen Rand der Kacheln

Alle sechs Einzelkacheln reservieren **36 px Leerraum am oberen Kachelrand**,
ungefaehr die Hoehe der Symcon-Schaltflaeche „Aktualisieren“. So beginnt der
Wetter-/PV-Inhalt etwas weiter unten, unabhaengig davon, ob eine Kachel allein
oder in der Hauptansicht dargestellt wird. Die komplette Hauptkachel erhaelt
denselben Leerraum vor ihrer Kopfzeile. In einer geoeffneten Detailseite
innerhalb der Hauptkachel entsteht **kein doppelter Abstand**, da der
Abstand bereits oben an der Hauptkachel vorhanden ist.

Die Loesung verwendet ein CSS-Pseudoelement als unsichtbaren Platzhalter;
keine leeren Klickflaechen, keine zusaetzlichen Symcon-Variablen oder
Einstellungen. Desktop- und Smartphone-Spaltenbreiten, Diagramme, Warnfarben,
Dark/Light-Mode sowie die neue EnergyManager-Schnittstelle aus 1.1.31
bleiben unveraendert. Ein Wechsel der Theme-Farbe beeinflusst die Hoehe nicht.

## Neu in Version 1.1.31: Stundenwetter-Schnittstelle für Symcon EnergyManager

Die bisherige Wetter- und PV-Modulinstanz stellt **zwei neue direkt auswählbare
Symcon-Variablen** bereit:

- **`DWD_SEM_WEATHER_HOURLY_JSON`** (String): 48 aufeinanderfolgende vollständige
  stündliche Zeitintervalle, ab der nächsten vollen Stunde. Das JSON entspricht
  `schemaVersion: 1`, `source: "SymconPVWetter"`, `timezone: "Europe/Berlin"`
  und enthält `generated_at`, `valid_until`, `valid` sowie `hours`.
- **`DWD_SEM_WEATHER_HOURLY_VALID`** (Boolean): `true` genau dann, wenn die
  ersten 24 Stunden lückenlos mit frischer, gültiger Temperatur belegt sind.
  Für die vollen 48 h gilt ergänzend das JSON-Feld `valid_48h`.

Je Stunde werden `start_ts`, `end_ts`, `tempC`, `valid`, `source` und bei Verfügbarkeit
`windMps`, `cloudCoverPct`, `precipitationMm`, `globalRadiationWm2` bereitgestellt.
Ein nicht verfügbarer Temperaturwert wird **`null` / `valid: false`**;
fehlende Zusatzwerte werden ausgelassen, niemals zu Nullwerten erfunden.

Die Schnittstelle verwendet nur die **vorhandenen** MOSMIX-, ICON-D2- und ECMWF-Caches.
Die Priorität gilt **pro Stunde**: MOSMIX, dann ICON-D2, dann ECMWF.
Die Daten dürfen nicht veraltet sein (Grenzen des bisherigen Wettermoduls:
14 h/9 h/15 h). `sources`, `forecast_age_seconds`, `source_updated_at`
und `valid_until` zeigen die Herkunft und Aktualität an. Die Zeitachsen
sind vollständig in UTC-Unix-Sekunden ausgedrückt, auch bei Sommer- und Winterzeit.
Das JSON wird nach jedem Wetter-Prognoselauf neu geschrieben und beim Übernehmen
der Instanzkonfiguration zunächst aus vorhandenen Wetter-Caches aufgebaut.
**Keine zusätzlichen HTTP-Abfragen und keine zusätzlichen Timer.**

**EnergyManager-Anbindung:** In der vorhandenen EnergyManager-Instanz unter
**„Wetterprognose als Stunden-JSON“** die Symcon-Stringvariable
`DWD_SEM_WEATHER_HOURLY_JSON` aus der PVWetter-Instanz auswählen und Änderungen
übernehmen. Keine Änderung an `SEM_GetForecast()` notwendig.

Technisches Format, Einheiten, Herkunft und DST-Grenzfälle:
[docs/SEM_Weather_Hourly_v1.md](docs/SEM_Weather_Hourly_v1.md).
Die bisherigen sechs Kacheln, alle PV-Variablen, das Wetter-Archiv, Design und
Lernhistorie bleiben unverändert. **Vorhandene Instanz weiterverwenden.**

## Neu in Version 1.1.30: Kompaktere Diagramm-Zoom-Ansicht

- **Messpunktwerte:** Beim Antippen weiterhin Zeit, Modell, Zahl und Einheit, aber die Zahlengröße beträgt jetzt ca. **19 px statt 27 px**, die Werte stehen in flachen, responsiven Kärtchen (auf Smartphones bei genügend Platz bis zu drei nebeneinander). Bei zahlreichen Messwerten ist nur dieser Bereich scrollbar.
- **Mehr Diagrammhöhe:** Die Großansicht belegt auf Mobilgeräten bis zu **96 % der verfügbaren Bildschirmhöhe** und auf dem Desktop 94 %. Der Titel und der Messpunktbereich sind kompakt; das Diagramm wächst automatisch in den verbleibenden Bereich. Nur die Zoomgrafik wird gestreckt, die normalen Kacheln und Prognosedaten bleiben unverändert. SVG-Beschriftungen werden separat skaliert, damit sie gut lesbar bleiben.
- **Feststehende Y-Achse:** Die Hintergrundfarbe entspricht exakt der scrollbaren Diagrammfläche – auch im Light Mode. Die Maske beginnt am linken Rand des Scrollbereichs und endet an der **tatsächlichen Plot-Grenze** der jeweiligen SVG-Grafik; sie verdeckt keine zusätzlichen Diagrammdaten. Links der Skala scheinen keine vorbeiscrollenden Pixel mehr durch.
- **Gilt für:** Hauptkachel, einzeln eingebundene HTML-Wetter-/PV-Kacheln und alle bereits vergrößerbaren Diagramme (Temperatur, Niederschlag, PV-Leistung, PV-Ist, Globalstrahlung). Das 24-h-Diagramm wird weiterhin ohne die darunterliegenden Stundenwerte vergrößert; diese bleiben in der Originalkachel.
- Die vorherige **1.1.29-Korrektur für den ungültigen `tools`-Ordner** und alle sechs Kacheln, Archive, Live-PV-Werte, Dark/Light/Accent-Einstellungen bleiben enthalten. Das `tools/`-Verzeichnis darf **nicht** im GitHub-Repository-Stamm liegen.

## Fehlerkorrektur 1.1.29: „Ungültiges Module tools (module.json fehlt)“

Die Version 1.1.28 enthielt irrtümlich einen Repository-Hauptordner `tools/`, den IP-Symcon als eigenständiges Modul einliest. Für solche Ordner verlangt Symcon eine `module.json`; laut [offizieller SDK-Strukturdokumentation](https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/struktur/) sind nur `libs/`, `docs/`, `imgs/`, `tests/`, `actions/` und Punkt-Ordner wie `.github/` ohne Modul-Deskriptor erlaubt.

In 1.1.29 wurde das Entwickler-Hilfsprogramm nach `tests/generate_light_theme.py` verschoben. **Bei Updates bestehender GitHub-Repositories muss die bisherige Datei `tools/generate_light_theme.py` ausdrücklich auf GitHub entfernt werden** – das reine Hochladen neuer Dateien reicht nicht, da alte Dateien sonst bestehen bleiben. Im Repository-Hauptverzeichnis darf danach kein `tools/`-Ordner mehr existieren. Nicht die Symcon-Modulinstanz löschen. Alle bisher konfigurierten Variablen, Designs und PV-Lerndaten bleiben unverändert.

# DWD Wetter & PV - vollstaendiges GitHub-Modul 1.1.26

**Dieses Download-ZIP enthaelt den gesamten Quellcode der IP-Symcon-Modulbibliothek, keinen Patchgenerator.**
Es basiert auf dem bestehenden Modul 1.1.23 und integriert alle Aenderungen von 1.1.24, 1.1.25 und 1.1.26.
Die Datei `library.json` liegt direkt im ZIP-Stamm; die Installation erfolgt durch
Ersetzen der Dateien im bisherigen GitHub-Repository und ein Modulupdate in IP-Symcon.
Einzelheiten: [docs/INSTALLATION_GITHUB_v1.1.26.md](docs/INSTALLATION_GITHUB_v1.1.26.md).
Bestehende Instanzen nicht neu anlegen oder loeschen.

## Update 1.1.28: Umschaltbarer Dark / Light Mode und Akzentfarbe

In der **Instanzkonfiguration** befindet sich der neue Bereich **„Design: Dark / Light Mode und Akzentfarbe“**. Dort gibt es die Auswahl zwischen **Dark Mode** und **Light Mode** sowie den nativen Symcon-**Farbwähler (SelectColor)** für die Akzentfarbe. Die Einstellungen gelten **pro Modulinstanz** gleichzeitig für die Hauptkachel, alle sechs Einzelkacheln sowie die vergrößerten Diagramme.

- **Voreinstellung:** Dark Mode mit goldener Akzentfarbe (`#E3BB75`). Das bisherige dunkle Desktop-/Smartphone-Layout bleibt beim Update bestehen.
- **Light Mode:** Helle Flächen, dunkle kontrastreiche Texte und passende Diagrammachsen. Wichtige Wetterwarnfarben und Modellfarben bleiben voneinander unterscheidbar und werden **nicht** durch die Akzentfarbe ersetzt.
- **Akzentfarbe:** Frei wählbar, z. B. Grün (`#43A047`), Gold (`#D99F3B`) oder eine andere RGB-Farbe. Die Schriftfarbe von Aktionen und Hervorhebungen wird automatisch für den Kontrast angepasst. Keine externen Fonts oder CSS-Frameworks.
- **Umstellung:** Nach dem Übernehmen werden die bereits gespeicherten HTML-Einzelkacheln ohne DWD-Neuabruf neu eingefärbt. Die laufende HTML-SDK-Hauptkachel empfängt ebenfalls das neue Farbschema. Ein manuelles Neuladen der Visualisierung ist nur bei browserseitigem Cache erforderlich.
- **Daten bleiben unverändert:** Bestehende Wettervariablen, PV-Anlagenparameter, Messwerte, PV-Lernhistorie, Wetter-Archiv, Timer, Module-ID und die sechs Kacheln werden bei einer reinen Designänderung nicht zurückgesetzt. Fehlende/ungültige Farbeingaben werden sicher auf Gold zurückgeführt.

Zur Anpassung: **Instanz öffnen → Design → Farbschema und Akzentfarbe wählen → Übernehmen**. Weitere Installationsdetails siehe `docs/MIGRATION.md`.

## Update 1.1.27: Verbesserter Diagramm-Zoom

- **24-Stunden-Wetter:** Nur das Temperatur-/Niederschlags-SVG wird in der Großansicht angezeigt; die darunterliegenden Uhrzeiten, Symbole und Wetterwerte gehören ausschließlich zur normalen Kachel.
- Bei der Auswahl eines Messpunktes erscheinen Zeitangabe und die echten zugehörigen Zahlenwerte deutlich größer (mit getrennten Einheiten und Bezeichnungen). Mehrere Modelle werden zusammen angezeigt.
- Die Y-Achsenskala bleibt während des horizontalen Scrollens ohne den bisher sichtbaren schmalen bewegten Rand stehen; dies gilt auch in der großen Ansicht.
- Große Ansichten weiterhin mit **×**, Esc und Fingergeste schließen/verschieben. Kein Eingriff in Wetterdaten, PV, Archiv, bestehende Einstellungen oder Modulinstanzen.

## Update 1.1.26: Auch im großen Diagramm feste Y-Achse und anklickbare Werte

Die bisherige Vergroesserung per Klick/Tipp auf ein Diagramm bleibt erhalten. In
allen grossen **SVG-Diagrammen mit Y-Skala** (Temperatur, Niederschlag,
Globalstrahlung, PV-Leistung, PV-Stunden-/Tagesvergleich) bleibt die linke
Skalenbeschriftung beim **horizontalen Scrollen** sichtbar. Das passiert
rein in der Visualisierung; es werden keine weiteren DWD-/PV-Abfragen gestartet.

Beruehrst oder klickst du im vergroesserten Diagramm einen Datenpunkt/Balken,
erscheint **oberhalb der Grafik ein fester Wertebereich** mit Zeitpunkt und den
dazugehoerigen Prognose- bzw. Messwerten. Bei mehreren Modellreihen werden
alle vorhandenen Modellwerte zum selben Zeitpunkt gemeinsam angezeigt.
Das funktioniert auch schon beim ersten Klick auf einen Punkt im kleinen
Diagramm: Die Grossansicht oeffnet sich direkt mit den Werten. Beruehren
neben einem Punkt trifft den naechstliegenden Punkt nur in einem kleinen
Abstand, statt frei erfundene Werte zu interpolieren. Fehlen Daten, wird kein
zusaetzlicher Wert erzeugt. Die 24h-Kachel zeigt u. a. Temperatur und Regen
fuer denselben zweistuendigen Abschnitt, auch bei 0 mm Niederschlag.

Die sieben Tagesbalken der PV-Prognose bleiben ohne kuenstliche Y-Skala; per
Klick erscheinen Tagesertrag, ICON-D2 und ECMWF im Wertebereich. Fuer die
24-Stunden-Wettergrafik bleiben die zugehoerigen Zeitspalten in der
Grossansicht erhalten.

**Installation:** Das Gesamt-ZIP entpacken und den Inhalt in dein bereits
bestehendes GitHub-Repository uebernehmen; im IP-Symcon Module Control
die Bibliothek aktualisieren. Die bisherige Instanz beibehalten, nicht
neu erstellen. Es aendern sich weder die Modul-ID noch die bestehenden
sechs Kachel-IDs, Konfiguration, PV-Lernhistorien oder Wetter-Archivvariablen.
Der HTML-SDK-JSON-Transport-Fix (1.1.20), die mobile Ansicht und die
ressourcenschonenden Live-Werte bleiben unveraendert. Die Interaktion wurde
mit simulierten Daten im Browser geprueft. Ein Live-Test auf einem realen
Symcon-Server steht noch aus.

## Update 1.1.25 (optional): Wetter-Archiv, Diagramm-Zoom und Desktop-Karten

Die bisherige Desktop-Kartengröße ist wiederhergestellt; die mobile einspaltige Ansicht bleibt korrigiert. Bei Klick auf ein Wetter-/PV-Diagramm öffnet sich ein großes Dialogfenster mit Schließen-Schaltfläche und Esc-Unterstützung.

Im Instanzformular unter „Wetter-Archiv (Symcon Archive Control)“ kann das Logging ausdrücklich aktiviert werden. Wähle eine vorhandene Archive-Control-Instanz und die gewünschten Werte. Unter der DWDWeather-Instanz entsteht eine Kategorie „Wetter-Archiv“ mit einzelnen numerischen Variablen, deren Historie durch Symcon verwaltet wird. DWD-Prognosen sind keine gemessenen Ist-Werte; die Sensor-Außentemperatur ist der einzige echte Messwert in dieser Auswahl. Beim Ausschalten wird die Historie nicht gelöscht. Logging ist zunächst ausgeschaltet und zusätzliche Wetterabrufe werden nicht ausgelöst.

## Update 1.1.23: PV-Prognose & Ist-Vergleich kompakter und klarer

- Kachel 6 im einheitlichen dunkelgrau/goldenen Stil modernisiert: Tages-Ist,
  festgeschriebene Tagesprognose, prognostizierter Tagesgesamtwert und
  **Abweichung bis jetzt** klar nebeneinander; auf Smartphones zweispaltig.
- Darunter Leistung live, Prognose bis jetzt, erwarteter Restertrag und
  Gesamtertrag. Bestehende `data-dwd-live`-Marker beibehalten.
- Stunden- und Tagesvergleichsdiagramm bleiben erhalten und direkt sichtbar,
  Prognose in Gold, Messung in Gruen; mobil horizontal verschiebbar.
- Lernfaktor/MAE/WAPE/Vergleichstage und Methodik jetzt in zwei
  aufklappbaren Bereichen, ohne Datenverlust. Mess- und Plausibilitaetsfehler
  bleiben im sichtbaren Bereich, fehlende Prognosen explizit kenntlich.
- Keine Aenderung an PV-Lernfunktion, JSON-Ausgaben, Variablen-IDs, Timern,
  Quellenabrufen, HTML-SDK-Transport oder anderen fuenf Kacheln.

## Update 1.1.22: Platzsparendere Informationskarten (ohne kleinere Schrift)

Die drei Modellkarten zeigen Niederschlag, Temperatur, Sonnenschein und Globalstrahlung nun in einer zweispaltigen, kompakten Messwertübersicht. Unnötige Innenabstände, leere Reservehöhen und Zwischenräume wurden reduziert, ebenso der Platzbedarf der oberen Modell-Abweichungsübersicht. **Sämtliche Schriftgrößen der Vergleichskachel sind identisch mit 1.1.21.** Datenstatus, erfolgreiche Abrufzeit, ausklappbare Detailinformationen, Diagramme und manueller Abruf sind erhalten. Die Einzelkachel und der entsprechende Bereich der Hauptkachel verwenden dasselbe Layout. Wetter- und PV-Berechnungen sowie die JSON-String-Korrektur für `UpdateVisualizationValue()` aus 1.1.20 sind unverändert.

## Update 1.1.21: Wettermodelle im Vergleich

Die Modellvergleichskachel zeigt jetzt einen kompakten Vergleich mit Uebereinstimmung, mittlerer Temperaturdifferenz, Niederschlagsdifferenz und PV-Ertragsdifferenz. Der Datenstatus je Quelle ist auf einen Blick sichtbar. Die bisherigen Werte, Fehlerdetails, Temperatur-/Niederschlagsverlauf, Quellenangaben und die manuelle Aktualisierung bleiben erhalten. Die aufklappbaren Diagnosedetails enthalten exakte Zeitstempel und Fehlertexte. Die neue Ansicht erscheint in der Einzelkachel und in der Hauptkachel. Vorhandene Instanzen, Instanzeinstellungen und Automationsvariablen bleiben erhalten.

# DWD Weather PV – IP-Symcon Modul

**GitHub-installierbare Modulbibliothek für IP-Symcon ≥ 8.1**. Überführt das bisherige DWD-MOSMIX/PV-Skript V3.5 in eine Instanz mit konfigurierbaren Eigenschaften, eigenem WebHook, Timersteuerung und von anderen Instanzen getrennten Daten.

## Update 1.1.20: Symcon-Fehler beim Uebernehmen der Einstellungen korrigiert

**Problem:** `Cannot auto-convert value for parameter Value (Type is not supported)` bei `UpdateVisualizationValue` (zuvor Zeilen 153 und 1030). Der native Symcon-Aufruf kann die PHP-Arrays nicht direkt uebernehmen.

**Loesung:** Modul sendet Dashboard-, Sensortemperatur- und PV-Live-Pakete als JSON-String; `handleMessage` interpretiert die Daten unveraendert. Bestehende Instanzen **nicht loeschen**, nur den Repository-Stand aktualisieren und Instanz-Einstellungen erneut uebernehmen. Konfiguration, Kachelvariablen und PV-Lerndaten bleiben erhalten.

## Neu ab 1.1.19: Ressourcenarme PV-Livewerte (ohne Abfragen am Wechselrichter)

Die drei bereits konfigurierten PV-Messvariablen (Leistung, Tagesertrag, Gesamtertrag)
werden ueber Symcons `RegisterMessage(..., VM_UPDATE)` / `MessageSink` beobachtet.
Das Modul fragt den Wechselrichter **nicht** zusaetzlich ab. Aenderungen der IDs
werden beim Uebernehmen der Instanzkonfiguration automatisch umgemeldet.

- **Hauptkachel (HTML-SDK):** Kleine Nachrichten mit reinen Zahlen statt erneutem
  Rendern von Kacheln und Diagrammen. Die aktuell geoeffnete Ansicht, der
  Sensordetailbereich und die Diagramme bleiben erhalten. Die PV-/PV-Ist-Werte
  sind auch nach einem Wechsel der Hauptkachel sofort richtig.
- **Leistung:** maximal eine Uebertragung pro 5 Sekunden; mindestens 50 W
  Aenderung fuer die fruehe Uebertragung. Kleinere Aenderungen werden spaetestens
  nach 30 Sekunden uebertragen, sofern sich der Messwert geaendert hat.
- **Tagesertrag:** maximal eine Uebertragung alle 30 Sekunden bei Aenderung.
  **Gesamtertrag:** maximal alle 60 Sekunden bei Aenderung.
- **Einzelkacheln:** Da diese Webinhalt-Stringvariablen und keine HTML-SDK-Instanz
  sind, koennen Zahlen darin nicht einzeln uebertragen werden. Stattdessen
  werden nur markierte Messwertzahlen im bereits vorhandenen HTML ersetzt;
  das gesamte HTML wird hoechstens etwa alle 30 Sekunden (bzw. 60 Sekunden
  bei reinem Gesamtertrag) neu geschrieben. Kein neues SVG-Rendering und kein
  weiterer DWD-/Open-Meteo-Abruf.
- **Kein Dauerpolling:** Ein Timer wird nur voruebergehend aktiviert, wenn eine
  Aenderung wegen Mindestabstand oder Mindestdifferenz noch aussteht.
  Bei unveraenderten Messwerten sind keine periodischen Live-Timer aktiv.
- **Wertgueltigkeit:** Die vorhandene Plausibilitaets-/Frischepruefung bleibt
  erhalten (Leistung maximal 20 Min., Zaehler maximal 120 Min. seit letztem
  Update). Ungueltige Messwerte werden als `–` dargestellt, nicht als echter
  Nullwert. Die bisherigen PV-Lern- und Prognoseberechnungen laufen unveraendert
  in ihren bisherigen Intervallen.

Alle Grenzwerte sind im neuen aufklappbaren Instanzbereich
**PV-Live-Aktualisierung (optional)** anpassbar. Der Wert `0` bedeutet wie bei
anderen technischen Einstellungen: internen Standard verwenden; neue Instanzen
haben keine vorgegebenen Messvariablen-IDs. Bereits konfigurierte Instanzen
behalten alle Einstellungen, IDs, Historien und Automationsfreigaben.

**Hinweis:** `VM_UPDATE` setzt voraus, dass die Quellvariable von ihrem
jeweiligen Geraetemodul tatsaechlich aktualisiert wird. Daten, die nur einmal
pro Minute in IP-Symcon ankommen, koennen auch hier nicht sekundenaktuell
werden. Ein Live-Test in einer echten Symcon-Visualisierung steht aus.

## Neu ab 1.1.18: PV-Ertrag und PV-Leistung in EINER Kachel

- **Einzelkachel `DWD_KACHEL_PV` = PV-Prognose (Ertrag & Leistung).** Oben: kWh naechste 24 h, Rest heute, morgen, naechste 168 h, prognostizierte Stundenleistung und Einstrahlung. Darunter: **24-h-Leistungsdiagramm in Watt**, gemessene Live-PV-Leistung, aktuell/naechste Stunde und Maximum. Anschliessend die goldene 7-Tage-Ertragsgrafik.
- Alle bisherigen Informationen der Leistungsansicht bleiben in **"Stundenwerte, Kurzfrist-Ertrag & Automationsstatus"**: 3/6/24-h-Energie ab jetzt, Lernfaktor, Modellqualitaet, 24-stuendige Watt-Tabelle (ICON-D2 / ECMWF), Quellenangabe und Berechnungshinweise. Die ICON-/ECMWF-Tageswerte und Globalstrahlung der Ertragsansicht bleiben in ihren bestehenden Detailbereichen.
- Die Hauptkachel bietet jetzt **sechs** waehlbare Ansichten. Es gibt keinen gesonderten Menuepunkt "PV-Leistung" mehr. Die Hauptkachel nutzt denselben HTML-Inhalt wie `DWD_KACHEL_PV`.
- **Neue Instanzen erstellen nur sechs HTML-Einzelkacheln.** Bei vorhandenen Instanzen wird `DWD_KACHEL_PV_LEISTUNG_24H` **nicht geloescht**, sondern aus der normalen Objektauswahl ausgeblendet. Bestehende Verknuepfungen/IDs koennen weiter verwendet werden; fuer eine einzige sichtbare Kachel die alte Verknuepfung in der Visualisierung entfernen. Das alte HTML wird weiterhin aktualisiert.
- **Unveraendert**: 24 Watt-Automationsvariablen, `DWD_PV_LEISTUNG_24H_VALID`, `DWD_PV_24H_QUALITAET`, PV-Lernhistorie, Standort, Anlage, Timer, Wetterdatenabruf und alle fuenf anderen Kacheln.
- Die HTML-Vorschau verwendet simulierte Daten, kein Live-Wetter. Die Version wurde mit PHP-Modultests und Browser-Screenshots geprueft; ein Live-Test in IP-Symcon ist noch offen.

## Neu ab 1.1.17: PV-Ertragsprognose im reduzierten Design

- Die vierte Kachel „PV-Ertragsprognose“ verwendet jetzt eine kompakte Hauptkennzahl für den Ertrag der nächsten 24 Stunden, daneben Rest heute, morgen und die rollierenden nächsten 168 Stunden.
- PV-Leistung und geneigte Einstrahlung der kommenden Prognosestunde bleiben direkt sichtbar. Die Ertragsprognosen für die nächsten sieben **Kalendertage** sind als goldene Säulen mit Tageszahlen dargestellt und auf mobilen Geräten horizontal scrollbar.
- Die ICON-D2-/ECMWF-Tageswerte und die bisherige Globalstrahlungs-Grafik sowie sämtliche Anlagenparameter/Methodenhinweise bleiben über native aufklappbare Detailbereiche verfügbar. Keine Berechnung oder Datenquelle entfällt.
- Standort und alle Anlagenparameter stammen aus der jeweiligen Modulinstanz; es gibt keine fest eingetragenen Musterwerte. Ungültige bzw. unvollständige Modellstunden erscheinen als „–“, nie als künstlicher Nullertrag.
- Die Darstellung ist identisch in der Einzelkachel und in der interaktiven Hauptkachel. Die übrigen sechs Kacheln und die Wetter-/PV-Datenverarbeitung sind unverändert.
- HTML-Vorschau enthält **simulierte Daten**, keine Live-Ertragsprognose.

## Neu ab 1.1.16: DWD-Wetterwarnungen im reduzierten Design

- Die dritte Kachel „Wetterwarnungen“ übernimmt das dunkle Today-Weather-Layout. Warnstufen behalten ihre bisherigen Farbgruppen (Vorabinformation/Blau/Gelb-Rot/Violett).
- Die Warnungsübersicht unterscheidet **gültig warnungsfrei**, **aktive bzw. bevorstehende Warnmeldungen** und **ungeprüfte/veraltete Warnungsdaten**. Eine fehlerhafte Aktualisierung führt **nie zu einer automatischen Entwarnung**.
- Je Meldung sind Warnstufe, Titel, Ereignis, Warnregion, Beginn und Ende direkt sichtbar. Vollständige DWD-Beschreibung und Verhaltenshinweise werden per aufklappbaren Bereich angezeigt. Schwere Meldungen (Stufe 4/5) sind zunächst geöffnet.
- Dieselbe Ausgabe läuft in der eigenständigen Einzelkachel, in der Hauptkachel und in der bestehenden geschützten Nur-Lese-Warnungsansicht. Sonstige Kacheln, Abfrageintervalle, Wetter-/PV-Berechnungen und Konfiguration bleiben unverändert.
- Die beigefügten HTML-Vorschauen verwenden ausdrücklich simulierte Warnungen, **keine amtliche aktuelle Wetterlage**.

## Neu ab 1.1.15: Kompakte Wetterwerte auf dem Smartphone

Im oberen Bereich der **24-Stunden-Vorhersage** werden die Zahlen kleiner dargestellt. Auf schmalen Kacheln (bis 560 px) stehen die Tagesgruppen **Heute** und **Morgen** nebeneinander. Max-/Min-Werte und Uhrzeiten bleiben vorhanden. Die vier Wetterkennzahlen sind mit reduzierter Schrift und geringeren Abständen in zwei Spalten angeordnet. Ein Sensor-Klick zeigt weiterhin die Einzelwerte. Die Stundenprognose und die anderen sechs Kacheln bleiben unverändert.

## Neu ab 1.1.14: Aufgeräumte 24-Stunden-Kachel

- Neben **„Außen aktuell“** wird nur die berechnete Temperatur gezeigt. Die bisherige Kennzeichnung `2/3 gültig` entfällt aus der Kopfzeile. Ein Klick auf die Temperatur zeigt weiterhin die einzelnen Sensoren und ihren Status.
- Der aufklappbare Bereich **„Modelle, Diagramme & vollständige 2-h-Tabelle“** wurde aus der 24-Stunden-Kachel entfernt. Die sichtbare Temperatur- und Niederschlagsgrafik, das 2-Stunden-Raster, die Wetterkennzahlen und Warnungen bleiben unverändert.
- ICON-D2/ECMWF-Abrufe, PV-Prognosen und der separate Bereich **„Wettermodelle im Vergleich“** bleiben funktionsfähig. Keine Änderungen an Instanzkonfiguration, Sensormittelwert, Aktualisierungsintervallen oder PV-Lerndaten.

## Neu ab 1.1.13: Aktuelle Außentemperatur aus mehreren Sensoren

In der Instanzkonfiguration gibt es den neuen Bereich **„Außentemperatur (Messwerte aus IP-Symcon)“** mit einer Liste. Über **Hinzufügen** lassen sich beliebig viele vorhandene **Temperaturvariablen (Integer oder Float, in °C)** auswählen. Es sind **keine IDs vorausgefüllt**. Diese Auswahl ist optional und ändert keine vorhandenen Standort-, Wetter- oder PV-Konfigurationen.

Die **24-Stunden-Kachel** zeigt oben rechts unter **„Außen aktuell“** den *arithmetischen Mittelwert* der ausgewählten Sensoren (ohne zusätzliche Sensoranzahl im Kopf). Ein Klick auf die Temperatur öffnet direkt darunter die Einzelwerte mit Name, Objekt-ID, Messzeitpunkt, Alter und Gültigkeitsstatus. **Veraltete, fehlende oder nichtnumerische Werte** werden zwar zur Diagnose gezeigt, fließen aber **nicht** in den Durchschnitt ein.

Für die Aktualität zählt ausschließlich `IPS_GetVariable($id)['VariableUpdated']`, nicht `VariableChanged`: Wenn sich eine Temperatur nicht verändert, aber der Sensor sie erneut übermittelt, gilt sie trotzdem als frisch. Der Messwert darf **maximal 3600 Sekunden (60 Minuten)** alt sein. Doppelte IDs werden nur einmal verwendet. Fehlt jeder gültige Sensor, erscheint **„– °C“** statt einer erfundenen Temperatur.

**Aktualisierung:** Der neue `OutdoorTempTimer` prüft alle **60 Sekunden** und aktualisiert nur den Sensorbereich der 24-Stunden-Kachel; dafür werden **keine DWD-Daten neu heruntergeladen**. Die Hauptkachel erhält eine HTML-SDK-Teilaktualisierung, ohne die gerade geöffnete Ansicht zu schließen. Der gleiche Aufklappbereich funktioniert in der **Einzelkachel ohne JavaScript**.

Zusätzlich entstehen drei numerische Symcon-Variablen für weitere Anwendungen:

| Ident | Typ | Zweck |
|---|---|---|
| `DWD_AUSSENTEMP_IST_C` | Float | Arithmetisches Mittel in °C (bei ungültigen Daten technisch `0.0`) |
| `DWD_AUSSENTEMP_IST_VALID` | Boolean | **Nur bei `true` darf der Mittelwert für Automationen genutzt werden** |
| `DWD_AUSSENTEMP_IST_ANZAHL` | Integer | Zahl der berücksichtigten aktuellen Sensoren |

Ein vorhandener Cache oder PV-Lernspeicher wird durch das Hinzufügen oder Entfernen von Temperatursensoren **nicht** zurückgesetzt. Die sieben Wetter-/PV-Kacheln und ihre Berechnungen bleiben ansonsten unverändert.

## Neu ab 1.1.12: Uhrzeiten direkt hinter den Temperaturen

In der oberen Übersicht der 24-Stunden-Kachel stehen die Uhrzeiten jetzt **rechts neben den Max-/Min-Temperaturen** statt darunter. Die Tage Heute und Morgen bleiben getrennt, alle vier Uhrzeiten und die zusätzlichen vier Wetterkennzahlen bleiben sichtbar. Die Anordnung spart Höhe und wird auch in der Hauptkachel verwendet.

## Neu ab 1.1.11: Kompakte Temperatur- und Wetterübersicht

- Die obere 24-Stunden-Übersicht nutzt nun zwei gemeinsame, flache Gruppen **Heute (Rest)** und **Morgen** statt vier großer Temperaturkarten. Jeweils Maximum/Minimum mit Uhrzeit bleiben sichtbar.
- Die vier bisherigen Werte **Nächste volle Stunde**, **Regen / 24 h**, **Sonne / 24 h** und **Globalstrahlung / 24 h** stehen in einer platzsparenden gemeinsamen Kennzahlenleiste direkt darunter.
- Auf schmalen Displays werden die Tagesgruppen untereinander und die Wetterkennzahlen in zwei Spalten dargestellt. Grafiken, 2-Stunden-Raster, vollständige Detailtabellen, Warnungen, PV-Daten und die sechs anderen Kacheln sind unverändert.
- Die Einzelkachel und die Hauptkachel benutzen weiter dieselbe HTML-Ausgabe.

## Neu ab 1.1.10: Wetterkennzahlen wieder dauerhaft sichtbar

- Die vier Kennzahlen aus 1.1.8 – **Temperatur nächste volle Stunde**, **Regen**, **Sonne** und **Globalstrahlung nächste 24 h** – stehen wieder sichtbar in der 24-Stunden-Kachel, unmittelbar unter den vier Temperatur-Extremwerten für heute und morgen. Sie müssen **nicht** erst im Detailbereich geöffnet werden.
- Die unteren 2-Stunden-Spalten bleiben ohne die doppelte Regenmenge; mm-Mengen stehen weiterhin im Niederschlagsdiagramm und in der Detailtabelle.
- Keine Änderung an Tageszeitfenstern, Wetterdaten, PV-Funktionen oder den anderen sechs Einzelkacheln. Haupt- und Einzelkachel verwenden denselben Renderer.

## Neu ab 1.1.9: Extremtemperaturen mit Uhrzeit

- Vier Felder in der oberen 24h-Ansicht: Hoechst- und Tiefsttemperaturen fuer den Rest von heute und den kompletten morgigen Tag, mit Uhrzeit (MESZ/MEZ, Europe/Berlin).
- Unter den Wettersymbolen nur noch Regenwahrscheinlichkeit, Sonnenschein, Wind und Solarstrahlung; Regenmenge bleibt im Diagramm und in der Detailtabelle.
- Ab 1.1.10 sind die bisherigen vier 24h-Kennzahlen wieder direkt sichtbar, unterhalb der vier Extrema.

## Neu ab 1.1.8: 24-Stunden-Vorhersage im neuen Design

Die 24-Stunden-Ansicht verwendet jetzt dieselben schwarzen/dunkelgrauen Flächen,
kleinen Eckradien und SVG-Wettericons wie die fertige 7-Tage-Kachel. Sichtbar sind
vier Hauptkennzahlen und variabel viele Spalten mit 2-Stunden-Wetter, einer gemeinsamen
Temperaturkurve, Regenbalken, Regenrisiko, Niederschlagsmenge,
Sonnenscheindauer, Wind und Globalstrahlung. Die 24h-Ansicht ist horizontal scrollbar.
**Hinweis ab V1.1.14:** Die früher dort eingeblendete vollständige 2-Stunden-Tabelle und die zusätzlichen Modell-Diagramme sind aus dieser Kachel entfernt; der Modellvergleich bleibt separat erreichbar.
Warnungen bleiben unten sichtbar; fehlende Werte erscheinen als Strich statt 0.
Die Darstellung gilt automatisch für die Einzelkachel und die Hauptkachel.

## Neu ab 1.1.5: Wettericons ohne sichtbare Textbeschriftung

In der 7-Tage-Vorhersage wird die Wetterbezeichnung unter den Symbolen nicht mehr angezeigt. Der Status bleibt als Tooltip (Mauszeiger über dem Icon) und für Screenreader im Symbol erhalten. Layout und übrige Daten bleiben unverändert.

## Neu ab 1.1.4: schmalere Spalten, lesbare Kennzahlen, Niederschlags-Icons

Die sieben Tages-Spalten sind von etwa 105 auf **92 Pixel** Breite verkleinert. Groessere Zahlen und bewusst kleinere Einheiten (° / % / mm / h / km/h / kWh/m²) verbessern die Lesbarkeit. Die Tagesleiste bleibt waagerecht scrollbar, und alle Werte und DWD-Quellenhinweise bleiben erhalten.

Die Vorhersage unterscheidet anhand der DWD-MOSMIX-ww-Codes jetzt **Regen** (gleichmaessige Regenstriche), **Regenschauer** (dickere einzelne Tropfen), **Schneefall** (1 bis 3 Schneeflocken) und **Schneeschauer** (mehrere versetzte Schneeflocken), jeweils mit Abstufungen fuer leichten und starken Niederschlag. Auch Schneeregen hat ein eigenes gemischtes Symbol. Alle Schneeflocken verwenden weiterhin die Kontur aus `DWDWeather/assets/snowflake.svg`. Dieselben SVGs erscheinen in Einzelkachel und Hauptkachel.

Die vereinfachte Modellansicht und die PV-Berechnung wurden nicht veraendert. Die Angabe der Niederschlagsstaerke ist eine **Wettercode-Kategorie**, nicht eine direkte Klassifikation allein anhand der Tagesniederschlagssumme.

## Neu ab 1.1.3: 7-Tage-Kachel im vertikalen Spaltenlayout

Die 7-Tage-Vorhersage erscheint in der **Einzelkachel und in der Hauptkachel-Übersicht** wie gewünscht in sieben nebeneinanderliegenden Spalten. Senkrechte Temperaturbereiche mit Höchstwert oben und Tiefstwert unten orientieren sich am Today-Weather-Prinzip, bleiben aber in der dunklen DWD-Gestaltung. Darunter stehen je Tag: maximale stündliche Regenwahrscheinlichkeit, Niederschlagssumme (mm), Wetterzustand mit eigenem SVG-Symbol, Sonnenscheindauer, maximale Windgeschwindigkeit und – sofern DWD MOSMIX `DD` liefert – Windrichtung, Globalstrahlung (GHI), Wochentag und Datum. Warnstatus und die kompakte Stationskennung bleiben eingeblendet; ausführliche Quellen- und Interpretationshinweise sind über „Hinweise & Datenquellen“ aufklappbar. Auf Smartphones kann man durch alle sieben Spalten seitlich wischen. Es gehen **keine bisherigen Werte verloren**.

Die anderen sechs Kacheln und alle PV-Berechnungen sind unverändert. Die neue Windrichtung wird beim nächsten DWD-MOSMIX-Abruf eingelesen; ältere Cache-Daten zeigen bis dahin keine Richtung. Die GitHub-Aktualisierung muss die Dateien `libs/ForecastEngine.php` **und** `DWDWeather/dashboard.html` umfassen.

## Neu ab Version 1.1.0: Zwei unabhängige Anzeigeformen

**Hauptkachel:** Die **DWD-Wetter-und-PV-Modulinstanz selbst** ist jetzt eine interaktive Kachel in der IP-Symcon-Kachelvisualisierung (HTML-SDK). In der Übersicht stehen sechs kompakte Karten mit echten, aktuellen Werten. Ein Klick auf eine Karte öffnet innerhalb derselben Hauptkachel ihre vollständige Einzelansicht. Über die Register am oberen Rand kann zwischen den sechs Ansichten gewechselt werden; mit „Übersicht“ geht es zurück. Die gewählte Ansicht bleibt auch beim zyklischen Update geöffnet. Eine manuelle Aktualisierung läuft über die sichere HTML-SDK-Aktion, nicht über ein neues ungeschütztes WebHook.

**Einzelkacheln:** Sechs aktive `DWD_KACHEL_*`-HTML-Variablen werden angeboten; eine vorhandene alte PV-Leistungsvariable bleibt verborgen erhalten und können **auch allein** in die Symcon-Visualisierung gelegt werden. Dazu im Objektbaum die betreffende Statusvariable anzeigen oder eine Verknüpfung in einer Visualisierungskategorie anlegen. Es ist kein zweites Wettermodul nötig. Die Modulinstanz/Links und die sieben Variablen können auch gleichzeitig in unterschiedlichen Kategorien/Visualisierungen verwendet werden.

Die vollständigen Einzelansichten werden **nur einmal im Modul gerendert** und von der Hauptkachel übernommen. Deshalb sind in der Hauptkachel keine Tabellen, Werte, Quellenhinweise oder Warninformationen verloren, sondern lediglich auf einer eigenen Ebene erreichbar. Die Übersicht fasst die wichtigsten Werte zusammen und zeigt bei fehlenden oder ungültigen Prognosen einen Strich statt eines erfundenen Werts. Die Hauptkachel erhält dieselben Aktualisierungen wie die Einzelkacheln; keine separaten Wetterdatenabrufe.

**Bisherige Instanzen müssen nicht neu angelegt werden.** Standort, PV-Parameter, Messvariablen, Cache und Lernhistorie bleiben bestehen. Neue Instanzen starten wie bisher mit leeren Standort-/Anlagen-Einstellungen. Voraussetzung: IP-Symcon ≥ 8.1 mit HTML-SDK (seit Symcon 7.1 unterstützt). Ein **echter Gerätetest in der Symcon-Kachelvisualisierung** ist noch erforderlich; PHP-, Modul-Mock- und JavaScript-Navigationstests sind enthalten.

### Kachel für Kachel weiterentwickeln

| Ansicht | Einzelvariable | Renderer in `libs/ForecastEngine.php` |
| --- | --- | --- |
| 7 Tage | `DWD_KACHEL_7T` | `dwDailyHtml` |
| 24 Stunden | `DWD_KACHEL_24H` | `dwHourlyHtml` |
| Warnungen | `DWD_KACHEL_WARN` | `dwWarningHtml` |
| PV-Prognose: Ertrag & Leistung | `DWD_KACHEL_PV` | `dwPvHtml` + `dwPVIntegratedPowerHtml` |
| Modelle | `DWD_KACHEL_MODELLE` | `dwCompareHtml` |
| PV-Istvergleich | `DWD_KACHEL_PV_IST` | `dwPVRealityHtml` |
| Alte PV-Leistung (nur Bestandsinstanzen, verborgen) | `DWD_KACHEL_PV_LEISTUNG_24H` | `dwPVPowerHtml` |

Das Grundlayout und die Navigation der Hauptkachel befinden sich separat in `DWDWeather/dashboard.html`. Wir können so Schritt für Schritt **Design und Inhalte einer Einzelkachel anpassen** und die Hauptkachel übernimmt dieselbe Ansicht automatisch.

## Funktionen

| Kachel | Inhalt |
| --- | --- |
| 01 · Wettervorhersage (7 Tage) | MOSMIX, Tageswerte, anklickbarer DWD-Warnstatus |
| 02 · Wetterdiagramme (24 Stunden) | Temperatur, Regen, Sonnenschein, Strahlung, 2-Stunden-Tabelle, Warn-Link |
| 03 · Wetterwarnungen | Amtliche Warnungen für konfigurierbares Warngebiet, Warnfarben und Aktualitätsstatus |
| 04 · PV-Prognose (Ertrag & Leistung) | kWh heute/morgen/7 Tage, Leistung W fuer 24 h, Modellqualitaet, Stundenwerte |
| 05 · Wettermodelle im Vergleich | MOSMIX, ICON-D2, ECMWF; Button für manuellen Abruf |
| 06 · PV-Prognose und Ist-Vergleich | Tages-/Gesamtertrag, PV-Leistung, Historie und Lernfaktor |

Alle Kacheln verwenden Schwarz/Dunkelgrau und kleinere Eckradien; Wetterwarnungen behalten ihre Warnfarben. Der Ortsname kommt aus `DW_ORT` im Konfigurationsformular.

## GitHub-Installation (einmalig)

1. Ein **neues GitHub-Repository** erstellen, beispielsweise `symcon-dwd-weather-pv`. Dieses Repository sollte bei der erstmaligen Veröffentlichung **nicht mit einer README-Datei vorgefüllt** werden, um Merge-Konflikte zu vermeiden.
2. **Alle Dateien und Ordner aus dem entpackten Paket** ins **Wurzelverzeichnis** des Repositories hochladen, sodass sich `library.json` direkt im Repository-Hauptverzeichnis befindet, daneben `DWDWeather/module.php`, `DWDWeather/module.json`, `DWDWeather/form.json` und `libs/ForecastEngine.php`.
3. Änderungen auf dem Branch `main` committen. Eine ZIP-Datei **als einzelnes Repository-Asset** einzustellen genügt *nicht*; IP-Symcon braucht die Verzeichnisstruktur im Repository.
4. In IP-Symcon die **Konsole → Kern-Instanzen → Modules (Module Control)** öffnen. Mit **+** die URL des Repositories hinzufügen, etwa `https://github.com/DEIN-NAME/symcon-dwd-weather-pv`.
5. Über **Instanz hinzufügen** eine neue Geräteinstanz **`DWDWeather`** (Hersteller `DWD Wetter PV`) erstellen.
6. Neue Instanz öffnen. Sie enthält **keine Standort-, PV- oder Messvariablen-Vorgaben**. Unter **Standort und Warnungen** auf **Standort auf Karte auswählen** klicken, den Ort markieren, dann **Standort aus Karte übernehmen und Daten ermitteln** anklicken. Die Suche läuft **nur nach dem Button-Klick**, nicht zyklisch. Anschließend das Formular neu öffnen, Ort, Koordinaten, Warngebiet und ungefähre Höhe kontrollieren. Wenn die Warnregion nicht eindeutig bestimmt werden konnte, die DWD-WarnCell-ID **manuell** ergänzen. Dann PV-Leistung, Neigung, Ausrichtung, PR, Messvariablen und Einheiten ausfüllen und **Übernehmen**. Erst dann werden sechs Statusvariablen für die einzelnen Kacheln, Mess-/Prognosewerte und eine Unterkategorie mit 24 Stundenwerten angelegt. Die Instanz selbst bietet zusätzlich die Hauptkachel an.
7. **Hauptkachel:** die Modulinstanz als Kachel anzeigen. **Einzelkacheln:** die HTML-Variablen `DWD_KACHEL_*` einzeln einbinden oder verknüpfen. Im Formular, der Hauptkachel oder in Kachel 05 auf „Wetterdaten jetzt abrufen“ klicken. Der erste Abruf kann wegen der DWD-KMZ-Downloads etwas dauern.

### Ersteinrichtung ohne voreingetragene Werte (ab V1.0.3)

**Neue Instanzen** haben keine vorgegebenen Standortdaten, Koordinaten, DWD-Warngebiet-ID, PV-Anlagenparameter, Messvariablen-IDs, Einheiten oder Zustimmungen zur API-Nutzung. Eine neue Instanz befindet sich zunaechst im Status **Konfiguration unvollstaendig (201)**. Die Timer bleiben bis zur vollstaendigen Einrichtung ausgeschaltet, und es werden keine Prognosewerte freigegeben.

**Pflichtangaben:** Ortsbezeichnung; Breitengrad und Laengengrad; DWD-WarnCell-ID und Warngebietsname; PV-kWp und Performance Ratio; drei Messvariablen und deren Einheiten. Dachneigung und Azimut koennen legitim 0 sein (Flachdach/Suedausrichtung). Die Hoehe, MOSMIX-Ersatzstation und das AC-Limit sind optional. Eine MOSMIX-Station wird automatisch bestimmt, wenn das Stationsfeld leer bleibt.

**Technische Besonderheit von IP-Symcon:** `NumberSpinner`-Felder koennen keinen wirklich leeren numerischen Standardwert anzeigen. Dort steht deshalb **0 = noch keine individuelle Eingabe**. In den erweiterten Einstellungen gelten bei 0 *intern* die sicheren Betriebswerte (z.B. 7 Tage, 24 Stunden, 20 s HTTP-Timeout, 90 s manuelle Sperrfrist und 5 min Messintervall). Diese werden nicht als persoenliche Anlagenwerte in der Instanz hinterlegt. Checkboxen sind nicht markiert. Die Einheitenauswahl beginnt bei „Bitte Einheit waehlen“.

**Open-Meteo:** ICON-D2 und ECMWF sind bei einer neuen Instanz zunaechst deaktiviert. Erst nach eigener Wahl und Pruefung der erlaubten API-Nutzung aktivieren; fuer kommerzielle Nutzung ist ein passender API-Zugang noetig.

**Beim Update bereits bestehender Instanzen** werden gespeicherte Werte **nicht** automatisch entfernt. Das ist Absicht, damit Standort, PV-Parameter, Messvariablen und Prognosehistorie erhalten bleiben. Fuer eine vollstaendig leere Konfiguration bitte eine *neue* Instanz erstellen oder die bestehenden Felder bewusst zuruecksetzen; ein Modul-Update ist kein Werksreset.

**Standortwechsel per Karte (ab V1.0.3):** `SelectLocation` ist die in Symcon integrierte Karte (Internetverbindung für die Karte erforderlich). Nach Kartenwahl **„Standort aus Karte übernehmen und Daten ermitteln“** anklicken. Das Modul liest Koordinaten aus der Karte, fragt den Ortsnamen einmalig über OpenStreetMap/Nominatim ab, sucht eine eindeutige DWD-WarnCell-ID im DWD-Katalog (oder verwendet wenige fest verifizierte eindeutige Gebiete), und ermittelt eine **ungefähre** Höhe aus dem nächstgelegenen DWD-MOSMIX-Stationskatalog. MOSMIX wählt seinen Prognosepunkt beim ersten regulären Wetterabruf selbst. **Keine automatische Ermittlung von Dachneigung, Ausrichtung, kWp und Messvariablen** aus einer Karte: diese müssen weiterhin manuell angegeben werden. Bei nicht verfügbarem Online-Dienst oder mehrdeutiger Warnregion bleiben WarnCell-ID und ggf. Ortsname leer; es gibt dann ausdrücklich keine falsche Warnungsentwarnung. Bereits gespeicherte Konfigurationen bleiben beim Update erhalten; erst eine neue Kartenwahl + Button ändert sie. Manuelle Koordinatenkorrekturen sind weiterhin möglich.

**Nominatim-Hinweis:** Standortsuche ist ein **einmaliger nutzerinitiierter Aufruf** (keine Vorschlagslisten/Autocomplete, keine Hintergrundabfragen). Das Modul sendet einen identifizierenden User-Agent, drosselt Serveranfragen auf maximal einmal je Sekunde über eine Sperrdatei und vermeidet systematische Abfragen. Nutzungsbedingungen der öffentlichen Instanz beachten: https://operations.osmfoundation.org/policies/nominatim/ . © OpenStreetMap-Mitwirkende, ODbL. Bei Ausfällen Ortsdaten bitte manuell eintragen.

**PV-Ausrichtung:** +90° = West, 0° = Süd, −90° = Ost (Open-Meteo-Orientierung). Installierte Modulleistung in **kWp**, nicht die Wechselrichtergröße.

## Vorheriges Skript V3.5 migrieren

Beim Wechsel werden **neue Variablen unter der Modulinstanz** angelegt. Das ist beabsichtigt: Die bisherige Kategorie/Variablen-IDs werden nicht überschrieben. Um die bisherige selbstgelernte PV-Historie und die zwischengespeicherten Wetterdaten zu übernehmen:

1. Sicherung der Symcon-Konfiguration erstellen.
2. In der alten Skript-Kategorie die drei Ereignisse **`DWD_EVENT_FORECAST`**, **`DWD_EVENT_WARN`** und **`DWD_EVENT_PV_IST`** deaktivieren. Das frühere Skript `49498` nicht gleichzeitig mit dem Modul laufen lassen.
3. Neue Instanz öffnen, PV-/Standortparameter einstellen und speichern.
4. Im Formular **„Erweitert / Migration“** bei „Alte DWD-Kategorie“ die bisherige Kategorie auswählen. Laut vorheriger Skriptausgabe war das **37851**.
5. **„Alte Wetter- und PV-Lerndaten importieren“** einmal betätigen. Übertragen werden Cache-JSON und Zeitstempel, MOSMIX-Stationswahl und vor allem `DWD_PV_IST_STATE_JSON` (Lernhistorie). Der Import verändert keine alte Variable.
6. Datenabruf starten und die neuen Statuswerte prüfen; bestehende Kachelvisualisierungen, KNX-Verknüpfungen und Skripte auf die **neuen Variablen-IDs unter der Modulinstanz** umstellen.
7. Danach den alten WebHook `/hook/dwd-mosmix-49498` bei Bedarf aus **WebHook Control** entfernen. Den alten Skriptstand bis zur Prüfung als Backup aufheben.

**Wichtig:** Die Übernahme ist ein Kopieren des bestehenden Lernspeichers, keine Garantie auf identische alte Objekt-IDs. Eine Verknüpfung über den bisherigen Variablen-ID-Wert wird durch die Modulinstallation nicht automatisch umgestellt. Wenn du die PV-Anlagenparameter nach dem Import änderst, wird die Lernstatistik aus Sicherheitsgründen zurückgesetzt.

## Zeitsteuerung

Das Modul erstellt eigene Timer: MOSMIX/ICON ca. alle 3 Stunden, DWD-Warnungen alle 15 Minuten, PV-Istvergleich alle 5 Minuten (einstellbar). ECMWF wird zusätzlich etwa alle 6 Stunden abgefragt. Im Modul gibt es einen manuellen Abruf mit 90-Sekunden-Sperrfrist. Beim ersten Start erfolgt ein Abruf nach ca. fünf Sekunden.

Jede Instanz hat einen eigenen WebHook `/hook/dwd-weather-<InstanzID>`. Ein POST zum Aktualisieren benötigt den zufälligen Instanz-Token, der **nur intern als Symcon-Attribut** gespeichert wird. Warn-Links sind HMAC-geschützte schreibgeschützte GET-Ansichten. **Niemals ungefiltert die Symcon-WebHook-Control ins öffentliche Internet freigeben.**

## PV-Variablen für Automationen

- `DWD_PV_LEISTUNG_24H_VALID` → **true** nur bei vollständiger, noch gültiger 24-h-Prognose
- `DWD_PV_24H_QUALITAET` → **0** ungültig / **1** normal / **2** gültiger Cache nach Fehler oder Ersatzmodell
- `DWD_PV_LEISTUNG_H01_W` … `DWD_PV_LEISTUNG_H24_W` → Watt pro voller Stunde in der Unterkategorie
- `DWD_PV_LEISTUNG_NAECHSTE_STUNDE_W`, `DWD_PV_ERTRAG_3H_KWH`, `DWD_PV_ERTRAG_6H_KWH`, `DWD_PV_ERTRAG_24H_KWH_EXAKT` → weitere Automationswerte

Bei nicht nutzbaren Prognosen werden der Gültigkeitsstatus auf **false** und die Watt-Automationswerte auf **0** gesetzt. **Eine 0 ohne Gültigkeitsprüfung ist kein prognostizierter Nullertrag.** Niemals Verbraucher ausschließlich nach dieser Prognose schalten, sondern Liveleistung/Hausverbrauch und ggf. Ladezustand mit berücksichtigen.

## Navigation zwischen 7 Tagen und 24 Stunden

Die Spalte **„Heute“** in der 7-Tage-Vorhersage ist anklickbar:
- **In der Hauptkachel:** Die Ansicht wechselt sofort auf **24 Stunden** (auch bei Tastaturbedienung). Mit „← Übersicht“ gelangst du zurück.
- **In der einzelnen 7-Tage-Kachel:** Die 24-Stunden-Vorhersage öffnet sich in einem separaten Tab. Der read-only-Link auf den Instanz-WebHook ist per HMAC autorisiert. JavaScript und `VISU_OpenObject` sind dafür nicht erforderlich.

Die übrigen Tages-Spalten dienen weiterhin nur zur Anzeige. Der Link kann nur funktionieren, wenn die Instanz eingerichtet und ihr WebHook aktiv ist. Bei einem abgelaufenen oder neu erzeugten Link muss die Kachel erneut aktualisiert werden.

## Aktualisierungen per GitHub

Änderungen an `DWDWeather/module.php`, `DWDWeather/dashboard.html`, `libs/ForecastEngine.php` oder dem Formular im Repository committen/pushen. In IP-Symcon unter **Kern-Instanzen → Modules** **„Auf Aktualisierung prüfen“** und anschließend **Aktualisieren**. Einstellungen werden in der Modulinstanz gespeichert; bei reinen Code-Updates bleiben diese erhalten. Im GitHub-Repository kann ein `dev`-Branch für Tests und `main` für die stabile Symcon-Version verwendet werden. Für veröffentlichte Releases `version`/`build` in `library.json` erhöhen.

Die GitHub-Actions-Konfiguration prüft PHP-Syntax, JSON-Struktur und einen simulierten Symcon-Testlauf ohne externe HTTP-Requests.

## Datenquellen, Lizenzen und Einschränkungen

- **DWD MOSMIX_L** (KML/KMZ): `opendata.dwd.de` und der Stationskatalog vom DWD
- **DWD Warnungen**: WarnWetter JSON vom DWD; das Warngebiet gilt meist für den gesamten Landkreis
- **ICON-D2 und ECMWF**: derzeit über die API von **Open-Meteo**; die frei nutzbare API richtet sich an **nichtkommerzielle Nutzung**. Für gewerblichen Einsatz einen gebuchten API-Key in der Instanz hinterlegen und die private Nutzung deaktivieren.
- Ein Modellvergleich ist keine amtlich kalibrierte Vorhersagewahrscheinlichkeit. PV-Prognosen sind Näherungen aus Einstrahlung, Dachparametern, PR und Lernfaktor.
- Der GitHub-Paketcode wurde mit PHP 8.4 syntaxgeprüft und mit simulierten Symcon-Funktionen getestet. **Ein Live-Test auf deinem IP-Symcon-Server und echte DWD-/Open-Meteo-Abrufe sind noch nicht durchgeführt.**

Dieser Quellcode steht unter der MIT-Lizenz. Rechte und Lizenzbedingungen der externen Wetterdaten/Datenanbieter bleiben davon unberührt.

## Wettericons ab V1.1.4

„Leicht bewölkt“ und „Bewölkt“ besitzen getrennte SVG-Symbole. Sonnenlinien werden hinter der transparenten Wolke per Maske verborgen; der rechte obere Sonnenstrahl ist vollständig. Schnee und Schneeschauer verwenden sechsarmige Schneeflocken. Die Darstellung bleibt auch bei 29 px ohne externe Bibliotheken nutzbar.

### Schneeflocke (Version 1.1.3)
Die für Schnee und Schneeschauer verwendete Schneeflockenform entspricht der vom Nutzer vorgegebenen sechsarmigen Vorlage. Als editierbare SVG-Kontur liegt sie unter `DWDWeather/assets/snowflake.svg`; in den Kacheln wird sie direkt als Inline-SVG gerendert.

### Stunden-Vorschau ab 1.1.8

Die Kachel „24 Stunden“ zeigt in ihrer **grafischen Stundenleiste** alle verbleibenden Intervalle von heute und den morgigen Tag bis 00:00 Uhr danach. Die 2h-Fenster sind an den lokalen geraden Uhrzeiten ausgerichtet; das laufende erste Zeitfenster kann kürzer sein. Regen-/Sonnenmengen der noch laufenden Stunde werden zeitanteilig berechnet. Die Kennzahlen und Automationsvariablen „nächste 24 Stunden“ bleiben ausdrücklich rollierende 24-Stunden-Prognosen.
