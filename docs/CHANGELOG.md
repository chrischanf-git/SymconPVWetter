## 1.1.36 – PV-Design angeglichen und interne Standardwerte erläutert

- PV-Prognose und PV-Ist bekommen dieselben Oberflächen, kompakten Kennzahlen, Rahmen, Header und Abstände wie die übrigen Kacheln.
- Einheitliche Dark-/Light-Mode-Farben mit unverändert einstellbarer Akzentfarbe. Keine Eingriffe in Modellfarben, Warnfarben, Diagramme, Prognose- oder PV-Lernlogik.
- Bei allen 13 numerischen 0-Standard-Konfigurationsfeldern werden die tatsächlichen internen Werte in der Instanzkonfiguration benannt. Formulareingaben bleiben unverändert und werden nicht vorbelegt.
- Version 1.1.35 (10 Tage, kompakter Oberrand), SEM-Wetterbrücke, Wetterarchiv und PV-Live-Updates bleiben enthalten.

## 1.1.35 (08.12.2026) – Kachelinhalte weiter nach oben, Wetterübersicht auf 10 Tage

- Oberes Abstandsband der Hauptkachel und aller sechs Einzelkacheln von 36 px auf 6 px verkleinert; die „Details“-Schaltfläche entsprechend nach oben gesetzt.
- MOSMIX-Wetter-Tagesübersicht auf 10 aufeinanderfolgende Berliner Kalendertage erweitert, bestehende `DW_TAGE=7` automatisch interpretiert als 10.
- Echte MOSMIX-Prognosewerte über den vorhandenen Cache. Fehlende Tages-/Stundenwerte sichtbar als Strich (kein Wetterwert erfunden). Kalenderfolge DST-sicher erstellt.
- Unverändert: PV-Ertragsprognose, EnergyManager-Stunden-JSON, Wetterarchiv, sechs aktive Kacheln/Idents, Live-Messwerte und Zoom.

## 1.1.34 (08.12.2026) – Kachelnavigation und Zoom im sichtbaren Smartphone-Bereich

- 7-Tage-Kachel: „Details“ sitzt auf derselben Höhe wie der Titel „7-Tage-Vorhersage“. Der 36-px-Sicherheitsabstand am oberen Kachelrand bleibt erhalten.
- Im Detailbereich der Hauptkachel entfällt die doppelte sichtbare Titelzeile unmittelbar neben der Zurück-Schaltfläche. Die Zurück-Navigation und die Überschrift innerhalb der ausgewählten Kachel bleiben erhalten.
- Die Plätze von „PV-Ist“ und „Modelle“ werden in Navigation und Übersicht getauscht. Keine Änderung der zugrunde liegenden Symcon-Variablen oder Daten.
- Diagramm-Zoom: sichtbaren Ausschnitt bei eingebetteten, wesentlich höheren HTML-SDK-Kacheln ermitteln und Modal darin zentrieren (anstatt in der gesamten Höhe der eingebetteten Seite). Für gekapselte/cross-origin HTML-Frames dient der Antippunkt und die Bildschirmhöhe als Fallback.
- Zoom bleibt auf die sichtbare Höhe beschränkt; Diagrammskalen, Messpunktauswahl, Schließen per ×/Esc sowie die 3-fache Vergrößerung mit Smartphone-Begrenzung bleiben bestehen.
- Keine Änderungen an EnergieManager-JSON, PV- und Wettervorhersagen, Archiven, Live-Update, 6 Kachel-IDs oder Designkonfiguration.

## 1.1.33 – Diagramm-Zoom auf 3-fache Originalhöhe begrenzt (08.12.2026)

- Diagramme werden in der Vergrößerung nur noch **ungefähr dreimal so hoch wie ihre normale Darstellung** gerendert, nicht mehr auf nahezu vollständige Bildschirmhöhe gestreckt.
- Auf Smartphones wird die Höhe zusätzlich aus der tatsächlich verfügbaren Fensterhöhe abzüglich Zoom-Titel, Messpunkt-Werten, Hinweis und Abständen berechnet; das Diagramm selbst benötigt dadurch kein vertikales Scrollen.
- Die Zoom-Dialoghöhe ergibt sich aus dem Diagramminhalt statt einer festen `96dvh`-Höhe; bei kurzen Displays wird die Zeichnung proportional reduziert.
- Horizontales Scrollen, feststehende linke Skalen, Messpunktauswahl, Schließen per Schaltfläche/Esc sowie Dark/Light-Mode bleiben erhalten.
- Keine Änderungen an Wetterdaten, Prognosen, PV-Lerndaten, Archiv, EnergyManager-JSON oder den sechs Kacheln.

## 1.1.32 (07.12.2026) – Einheitlicher Freiraum oberhalb der Kacheln

- 36 px feste freie Zone am oberen Rand aller sechs Einzelkacheln, etwa die Hoehe der „Aktualisieren“-Schaltflaeche.
- Gleiche Freizone vor der Kopfzeile der Hauptkachel; kein zweites oberes Polster beim Wechsel in einzelne Detailansichten.
- Unveraenderte Desktop- und Smartphone-Breiten, bestehende Kachelinhalte, Diagrammzooms, Themes, Live-Werte, Wetter-Archiv und `DWD_SEM_WEATHER_HOURLY_JSON`.
- Reine CSS-Aenderung ohne Aenderung an Fachlogik, Archivdaten, Variablen oder Modul-/Bibliotheks-IDs.

## 1.1.31 (07.12.2026) – Symcon EnergyManager: stündliche Wetterprognose

- Neue sichtbare Stringvariable `DWD_SEM_WEATHER_HOURLY_JSON` und Booleanvariable `DWD_SEM_WEATHER_HOURLY_VALID` direkt in der bestehenden Modulinstanz.
- Einheitliches JSON-Schema Version 1 mit 48 aufeinanderfolgenden vollen UTC-Stunden ab nächstem Stundenbeginn; mindestens die ersten 24 Stunden müssen temperaturvollständig und gültig sein.
- Prioritätsbasierter stündlicher Fallback MOSMIX → ICON-D2 → ECMWF, ohne Werte aus mehreren Modellen innerhalb eines Slots zu vermischen; fehlende Werte bleiben fehlen bzw. `null`.
- Windgeschwindigkeit km/h → m/s; Regen mm; Wolkenbedeckung %; Globalstrahlung W/m². MOSMIX-Periodenwerte gelten für das vorangehende Stundenfenster (Endzeit), Open-Meteo-Zeiten markieren den Beginn.
- `generated_at`, `valid_until`, `forecast_age_seconds`, Stundengültigkeit und Quellenmetadaten zeigen die Datenqualität an. Zeitstempel auf Unixbasis sind DST-sicher.
- Bestehende Wetter-Caches werden nach `ApplyChanges()` ohne Internet genutzt; die Prognoseläufe aktualisieren die Schnittstelle nach Datenabruf automatisch. Keine zusätzlichen Timer oder Abfragen.
- Wetter-/PV-Visualisierung, Module-/Library-IDs, Prognoseberechnung, Archive, Live-PV und Lernstatistik unverändert. Eigene SEM-Brücken-Testreihe und GitHub-Actions-Syntaxcheck ergänzt.

## 1.1.30 (07.12.2026) – Diagramm-Zoom: kompakter und voller Bildschirm

- Messpunkt-Karten von 27 px auf 19 px Zahlen reduziert, Abstände und Polster verkleinert; Zeitpunkt und Einheiten bleiben sichtbar.
- Zoombox als flexibles Modal bis 94/96 d(v)h; Diagramm nutzt die restliche Höhe, nicht nur den bisherigen 215–310 px hohen Bereich.
- SVG wird nur im Zoom vertikal ausgedehnt und seine Beschriftungen/Grafikmarker werden zum Ausgleich skaliert. Kein Eingriff in Prognosen oder normale Einzelansichten.
- Fixierte Y-Achse hat exakt die scrollbare Hintergrundfarbe (Dark/Light), ist am linken Viewportrand verankert und verdeckt ausschließlich den SVG-Rand bis zur tatsächlichen Plot-Kante.
- Gemeinsame, identische Diagramm-Controller in der Hauptkachel und in HTML-Einzelkacheln; ältere unterschiedliche Achsen-Implementierungen vereinheitlicht.
- Browserregression für Smartphone/Desktop, Scrollen, Zoom, Messpunktkarten und Dark/Light; PHP-Modultests unverändert.

## 1.1.29 – GitHub-Modulstruktur korrigiert (06.12.2026)

- Den in V1.1.28 versehentlich neu angelegten Top-Level-Ordner `tools/` entfernt. IP-Symcon interpretierte ihn als eigenständiges, ungültiges Modul ohne `module.json`.
- Das optionale Entwickler-Hilfsskript `generate_light_theme.py` nach `tests/` verschoben. Keine Änderung der Dark-/Light-Mode-Funktion oder der Akzentfarbe.
- Strukturlinter für die offizielle Symcon-Modulstruktur ergänzt und in die GitHub-Actions-Prüfung aufgenommen.
- Bestehende Bibliotheks- und Modul-GUID, PV-Funktionen, Wetterarchiv, sechs Kacheln und Live-Aktualisierung unverändert.

**Wichtig bei der Migration:** `tools/generate_light_theme.py` aus dem GitHub-Repository **löschen** (z. B. `git rm -r tools`) und den Ordner `tools/` vollständig entfernen. Das Ersetzen der Dateien allein entfernt diesen alten Ordner nicht.

## 1.1.28 (06.12.2026) – Dark / Light Mode und Akzentfarbe

- Neue Instanzeigenschaften `DW_UI_THEME` (`dark`/`light`) und `DW_UI_ACCENT` (Symcon SelectColor, HTML-Hex-String), voreingestellt auf dunkel und Gold.
- Zentrales Farbschema in `libs/Theme.php` und neutrales Light-Stylesheet `libs/LightTheme.css`. Alle sechs HTML-Kacheln, die Hauptkachel, die Details und der Diagramm-Zoom übernehmen das gewählte Instanzdesign; Warnstufen behalten ihre eigenen Signalfarben.
- Nach Konfigurationsänderung werden zwischengespeicherte WebContent-HTML-Werte gezielt umgestylt. Keine zusätzliche Wetterabfrage und kein Zurücksetzen des PV-Lernspeichers.
- Akzentkontrast wird abhängig von Hintergrund und Akzentfarbe verbessert. Ungültige Farbstrings werden nicht als CSS ausgegeben.
- Veraltete Formularttexte zu „sieben Kacheln“ auf sechs aktive Ansichten berichtigt.
- Browser- und Symcon-Mocktests für Dark, Light, Akzentwechsel, bestehende Kachel-IDs und Warnungsfarben hinzugefügt.

## 1.1.27 – Diagramm-Zoom ohne Datentabelle, besser lesbare Punktwerte und saubere Y-Achsen (06.12.2026)

- In der 24-Stunden-Prognose wird beim Antippen nur die Temperatur-/Niederschlagsgrafik als SVG groß angezeigt. Die darunterliegenden Zeitfenster und weiteren Wetterwerte bleiben ausschließlich in der normalen 24-Stunden-Kachel.
- Ausgewählte Messpunktwerte werden im Zoom in hervorgehobenen Zahlen (ca. 25–27 px) mit kleineren Einheiten und getrennten Beschriftungen dargestellt. Bei mehreren Reihen stehen die Werte desselben Zeitpunkts nebeneinander oder untereinander, je nach Displaybreite.
- Die feststehende linke Diagrammskala beginnt exakt an der sichtbaren Scrollkante und überdeckt nun auch Scroll-Padding und Randpixel. Links der Skala blitzt beim Verschieben kein bewegtes Diagramm mehr durch.
- Keine Veränderungen an Diagrammquellen, Tages-/PV-Prognosen, Archiven, gespeicherten Werten, Live-Updates oder Modul-IDs; die bisherige 6-Kachel-Aufteilung bleibt unverändert.

## 1.1.26 – Große Diagramme: feste linke Skala und Werteanzeige (06.12.2026)

- Y-Achsen der vergrößerten SVG-Diagramme bleiben beim horizontalen Scrollen links sichtbar (Wetter- und PV-Diagramme mit Skalenwerten); der Scrollmechanismus der Einzel- und Hauptkachel bleibt unverändert.
- Auswahl von Punkten und Balken zeigt einen festen Wertebereich oberhalb der großen Grafik. Bei mehreren Datenreihen werden die vorhandenen Werte zum selben Zeitpunkt gemeinsam dargestellt, mit der korrekten lokalen Uhrzeit (`Europe/Berlin`).
- Zeitpunkte sind als `data-dwd-point-key` an den SVG-Punkten/Balken verknüpft; keine Berechnung oder künstliche Interpolation. 24-Stunden-Wettergrafik enthält jetzt auch für 0 mm einen auswählbaren Regenwert.
- Die 24-Stunden-Wettergrafik übernimmt bei Vergrößerung auch die Zeitspalten; 7-Tage-PV-Balken zeigen ihre vorhandenen Tages- und Modellwerte per Tipp.
- Fokus, Schließen-Schaltfläche und Esc bleiben erhalten. Keine Änderung an Station/Zeitzone der Prognosen, sechs Kacheln, Symcon-Variablen, Archiv, Wettermodellen, Livewerten oder PV-Lernfunktion.
- Lokale PHP-Syntax-, Modul-/Mock- und Browserchecks für große und kleine Ansichten durchgeführt.

## 1.1.25 – Original-Desktop-Layout, Diagramm-Zoom, Wetter-Archiv (06.12.2026)

- Desktop-Übersichtskarten ab 951 px wie in v1.1.23 (Abstände/Breite/Kartenhöhe); Mobilkorrekturen aus v1.1.24 bleiben erhalten.
- Klick/Tipp auf Diagramme öffnet eine große, scrollbar lesbare Ansicht mit ×-Schließen und Esc-Taste. Funktioniert in HTML-SDK-Hauptkachel und eigenständigen HTMLBoxen.
- In der Instanz neuer Bereich „Wetter-Archiv“ mit optionaler Auswahl einer Archive-Control-Instanz und einzelner Wetterwerte.
- Gewählte Werte werden als numerische Variablen in einer „Wetter-Archiv“-Kategorie unter der Wetterinstanz angelegt und optional über Archive Control geloggt. Forecast-Snapshots stündlich, Ist-Außentemperatur bei gültigen Sensorupdates; unplausible/alte Werte nicht erfassen.
- Vorhandene Variablen, Logging-Historien, PV-Lerndaten, sechs Kacheln, Live-Update, DWD-Abrufe und SDK-JSON-Transport unverändert.

## 1.1.24 – Dashboard smartphone and navigation fixes (06.12.2026)

- Removed redundant DWD Wetter und PV heading; status/refresh are compact accessible icons.
- Smaller page buttons and back icon, compact header.
- Fixed responsive CSS grid: the 7-day feature can no longer force 12 implicit columns on mobile.
- Click on warnings from any embedded forecast opens the internal warnings page; hook fallback includes back/close button.
- Scrolling SVG chart axes remain visible by a small pinned copy of the Y-axis gutter; no model data or SVG computation changed.
- IP-Symcon variables, PV-learning history, 6 tiles, HTML SDK JSON strings, live updates and existing IDs unchanged.

## 1.1.23 (06.12.2026) – PV-Prognose und Ist-Vergleich modernisiert

- Sechste Kachel optisch an die anderen Wetter-/PV-Kacheln angepasst; vier obere Hauptwerte und vier kompakte Zusatzwerte, mobil in zwei Spalten.
- Trennung Tagesbeginn-Prognose, bis jetzt erwartete Energie und Ist-Werte klar markiert. Fehlende Werte weiterhin als Strich statt als Null.
- Die zwei Vergleichsdiagramme bleiben direkt sichtbar; nur Kachelfarbe der Prognosebalken von Blau auf Gold gewechselt.
- Fehler, Tageszaehler-Anomalien und fehlende Prognosen sofort sichtbar. Methodik und Lernstatistik als aufklappbare Inhalte erhalten.
- Live-Attribute an den drei Ist-Werten unveraendert. Keine Aenderungen an Prognoseberechnung, gespeicherten Lerndaten, Symcon-Variablen, sechs Kacheln oder SDK-v1.1.20-Fix.

## 1.1.22 (06.12.2026) - Infokarten Modellvergleich verdichtet

- Vier Kennzahlen je Wettermodell in einer 2x2-Messwertmatrix (statt separatem großen Niederschlagsbereich und nachfolgender 3er-Reihe).
- Reduzierte Abstände und Reservehöhen in Modellkarten und oberer Abweichungsübersicht; auf 320-px-Ansichten bleiben die drei Abweichungen nebeneinander statt in drei Zusatzzeilen.
- Keine Verkleinerung der Schriften; Datenstatus, Zeitstempel, Detailtexte und alle Diagramme bleiben sichtbar bzw. aufklappbar.
- Wetter-/PV-Logik, manuelle Abrufe, GitHub-Instanzkonfiguration und Live-Updates bleiben unverändert.

## 1.1.21 (02.12.2026) - Modellvergleich modernisiert

- Kachel 5 in den einheitlichen dunklen, reduzierten Stil ueberfuehrt.
- Modelluebereinstimmung und Abweichungen fuer Temperatur, Niederschlag und PV-Ertrag oben zusammengefasst.
- Je Wettermodell kompakte 24h-Kennwerte mit Status: neuer Abruf, gueltiger Cache, Cache nach Fehler, veraltet, deaktiviert oder fehlend.
- Abrufstatus, Zeitstempel und Fehlermeldungen bleiben in aufklappbaren Diagnosedetails erhalten; eine stoerungsbedingte Cache-Nutzung wird nicht als neuer Abruf ausgewiesen.
- Temperatur- und Niederschlagsdiagramm vollstaendig erhalten, aber mit einheitlichen Symbolfarben Weiss/Gold/Salbeigruen in dieser Kachel.
- Geschuetzten manuellen WebHook-Abruf und sein Feedback unveraendert uebernommen; funktioniert in Einzelkachel und Hauptkachel.
- Nur Darstellung veraendert, keine Aenderungen an Modell-Daten, PV-Berechnung, sechs Kachel-IDs, gespeicherten Werten oder Symcon SDK-Transportfix v1.1.20.

## 1.1.20 (02.12.2026) – Fehlerbehebung SDK-Datenuebertragung

- Behebt `Warning: Cannot auto-convert value for parameter Value (Type is not supported)` beim Uebernehmen der Instanzeinstellungen (zuvor Zeilen 153 und 1030 in `DWDWeather/module.php`).
- Alle strukturierten HTML-SDK-Nachrichten (`ApplyChanges`, Sensortemperatur, PV-Live, Wetterdatenrefresh, manuelles Aktualisieren) werden vor `UpdateVisualizationValue` als JSON-String kodiert, statt PHP-Arrays an den nativen Symcon-Aufruf zu uebergeben.
- Das bestehende `handleMessage()` im Dashboard dekodiert JSON-Strings bereits; deshalb bleiben Navigation, gezielte Teilaktualisierung und Live-Werte erhalten.
- Symcon-Mock nun mit strenger Transportpruefung; Regressionstests fuer die SDK-Aufrufe ergaenzt.
- Keine Aenderung an Modul-GUID, Instanzkonfiguration, Wetter-/PV-Algorithmen, Daten, Timern oder sechs Kacheln.

## 1.1.19 (29.11.2026)

- PV-Leistung, Tages- und Gesamtzaehler ereignisgesteuert ueber `VM_UPDATE` beobachten; geaenderte Messvariablen-IDs automatisch neu abonnieren.
- Gezielt nur betroffene Zahlen per HTML-SDK (`type: pv_live`) an die Hauptkachel senden, keine Wetterabrufe oder Neuinitialisierung von Diagrammen.
- Voreinstellungen: Leistung min. 5 s / mindestens 50 W oder spaetestens nach 30 s, Tagesertrag 30 s, Gesamtzaehler 60 s, nur bei Aenderung.
- Webinhalt-Einzelkacheln gedrosselt (ca. 30/60 s) durch Austausch der markierten Zahlen im bestehenden HTML aktualisieren; keine komplette Berechnung.
- Einmal-Timer ausschliesslich fuer aufgestaute Messwert-Aenderungen, kein staendiges 5-Sekunden-Polling. Einstellbare Intervalle in eigenem Konfigurationsbereich.
- Kein Eingriff in Standort, PV-Parameter, Prognose, Lernhistorie, bestehende Instanz-/Variablen-IDs und sechs Kacheln. PHP- und JavaScript-Mocktests ergaenzt.

## 1.1.18 (29.11.2026)

- PV-Ertragsprognose und PV-Leistungsprognose zur einzigen aktiven **PV-Prognose-Kachel** verbunden. Leistungskurve, Live-PV, Stromertrag und 7-Tage-Balken direkt sichtbar; 24-Stunden-Tabelle, Modellvergleich und Automationsqualitaet aufklappbar.
- Hauptkachel von sieben auf sechs waehlbare Bereiche reduziert und Grid angepasst. Alter `power`-Navigationskey zeigt auf `pv`.
- Fuer neue Instanzen nur noch sechs HTML-Kachelvariablen. Bestehende PV-Leistungs-HTML-Variable bleibt mit identischer ID verborgen und wird fuer alte Links weiter aktualisiert; **keine Loeschung oder Aenderung von 24 Watt-Automationsvariablen oder PV-Lerndaten**.
- Kein Eingriff in Datenabruf, Modellqualitaet oder Prognoseformeln.

## 1.1.17 (29.11.2026)

- Kachel 4 (PV-Ertragsprognose) in den einheitlichen reduzierten Dark-Mode-Stil überführt.
- Unveränderte sechs Prognosekennzahlen als kompakte 24h-Hauptzahl, dreiteilige Übersicht und zwei Stundendatenfelder.
- Tagesertrag als Balken für die sieben folgenden Kalendertage, mit fehlenden Prognosestunden als „–“.
- ICON-D2-/ECMWF-Tageswerte, Globalstrahlungsverlauf, dynamische Anlagenparameter und Berechnungsnotizen in zwei nutzbaren Detailbereichen erhalten.
- Keine Änderungen an Symcon-Variablen-IDs, Modul-GUIDs, Konfiguration, Quellenabruf, Lernfunktion oder anderen Kacheln.

# Änderungen

## 1.1.16 – DWD-Warnungskachel modernisiert

- Dunkles, kompaktes Warnungsdesign mit klaren Statusgruppen und echten DWD-Warnfarben.
- Aktuelle, leere und veraltete Statuslagen eindeutig unterschieden; keine automatische Entwarnung bei fehlenden Daten.
- Region, Warnstufe, Beginn/Ende, Ereignis, volle Beschreibung und Verhaltensempfehlung je Warnmeldung erhalten.
- Details per native HTML-Details aufklappbar; hohe Warnstufen initial geöffnet.
- Einzelkachel, Hauptkachel und lesender Warnungslink erhalten identische Warnungsansicht.
- Kein Eingriff in Wetter- und PV-Datenverarbeitung.


## 1.1.15 – Kompaktere 24-Stunden-Uebersicht auf Smartphones

- Maximal- und Minimaltemperaturen samt Uhrzeiten haben mobil kleinere Schriftgrössen.
- Heute und Morgen stehen auf schmalen Displays nebeneinander, die beiden Max-/Min-Werte jeweils darunter.
- Die vier weiteren 24-h-Kennzahlen sind mit kleineren Zahlen und weniger Innenabstand kompakter.
- Aussentemperatur-Sensordetails, alle acht Wetterwerte, Stundenansicht, Warnungen und PV-Funktionen bleiben unverändert.


## 1.1.14 – Außentemperatur und 24h-Ansicht bereinigt

- Anzeige „2/3 gültig“ neben der aktuellen Außentemperatur entfernt; Sensordetails und Gültigkeitsprüfung bleiben anklickbar.
- Gesamten aufklappbaren Bereich „Modelle, Diagramme & vollständige 2-h-Tabelle“ ausschließlich aus der 24-Stunden-Kachel entfernt.
- Oberes Max-/Min-Panel, alle vier 24h-Kennzahlen, Zeitfenstergrafik, stündliche Prognosewerte, Warnungen und Quellenhinweise bleiben sichtbar.
- Die Modelle und Modellvergleichskachel, PV-Funktionen sowie vorhandene Instanz-/Lerndaten bleiben unverändert.
- Layout-, Navigations- und Sensor-Tests aktualisiert.

## 1.1.13 – Aktuelle Außentemperatur, mehrere Symcon-Sensoren

- Instanzkonfiguration: optionale Listeneingabe `DW_AUSSENTEMP_SENSOREN` mit `SelectVariable` und ohne Vorbelegung.
- Mittelwert nur aus numerischen Temperaturwerten (°C), deren `VariableUpdated` höchstens eine Stunde zurückliegt; doppelte IDs ignoriert.
- In der 24-Stunden-Kachel oben neue anklickbare Ist-Außentemperatur, Details pro Sensor mit Zeitstempel und Ausschlussgründen.
- 60-Sekunden-Sensortimer ohne Wetter-HTTP-Abruf und gezieltes HTML-SDK-Update für die Hauptkachel.
- Drei Statusvariablen für Automationen, insbesondere `DWD_AUSSENTEMP_IST_VALID` zur Freigabe.
- Bestehende Wettermodelle, 7 Kacheln, PV-Daten und Lernhistorie bleiben erhalten.


## 1.1.12 – Uhrzeiten direkt hinter Temperaturwerten

- Im oberen Bereich der 24-Stunden-Kachel wird die Uhrzeit jeweils rechts neben der Maximal-/Minimaltemperatur angezeigt, nicht mehr in einer separaten Zeile.
- Die Tagesgruppen benötigen dadurch weniger Höhe. Desktop- und Mobilabstände angepasst.
- Die acht Wetterkennzahlen, alle Stundenwerte, Warnungen, PV-Berechnungen und die Hauptkachel-Navigation bleiben erhalten.

## 1.1.11 – Verdichtete obere 24h-Wetterübersicht

- Max/Min heute (Rest) und morgen mit Uhrzeit jeweils als eine kompakte Tagesgruppe dargestellt.
- Vier zusätzliche 24h-Wetterkennzahlen in einer einzigen flachen Zeile zusammengefasst, mobil in zwei Spalten.
- Alle acht Werte bleiben sofort sichtbar; untere Prognose, Details, Warnungen und die anderen sechs Kacheln bleiben unverändert.

## 1.1.10 – 24h-Kennzahlen zusammen mit Temperatur-Extrema anzeigen

- Wiederhergestellt: Alle vier Kennzahlen der früheren oberen Übersicht (nächste volle Stunde, Regen/24 h, Sonne/24 h und Globalstrahlung/24 h) werden direkt angezeigt.
- Die vier Höchst-/Tiefsttemperatur-Felder mit Uhrzeiten bleiben erhalten; die Kennzahlen bilden eine separate zweite Reihe.
- Doppelte Kennzahlen im Detailbereich entfernt, der vollständige Modell- und Tabellenbereich bleibt erhalten.
- Wie gewünscht keine separate Regenmenge unter den Wettersymbolen in den 2-Stunden-Spalten.
- Einheitlicher Renderer für Hauptkachel und einzelne 24-Stunden-Kachel; keine Änderungen an der Ertragsprognose.

## 1.1.9 - Temperatur-Extremwerte heute/morgen und reduzierte Stundenzeile

- Oberhalb der Temperaturkurve stehen nun vier Prognosewerte: Heute (verbleibender Tag) Max/Min, Morgen Max/Min, jeweils mit lokaler Uhrzeit Europe/Berlin.
- Die Extrema werden aus MOSMIX-Stundenwerten berechnet, nicht aus 2-h-Mittelwerten; bereits vergangene Stunden des heutigen Tages werden nicht als Vorhersage ausgegeben.
- In den unteren 2-h-Spalten entfaellt ausschliesslich die doppelte Regenmenge. Die blauen Regenbalken und mm-Beschriftungen im Diagramm und die vollstaendige 2-h-Detailtabelle bleiben erhalten.
- Bisherige vier Kennzahlen fuer die naechsten 24 Stunden sind nun im aufklappbaren Detailbereich verfuegbar.
- Kein Eingriff in Wetterabruf, PV-Prognose, Lernfunktion, Warnungen oder Einzelkachel-Navigation.

## 1.1.8 – Stundenansicht: Rest heute + morgen bis Mitternacht

- Spalten zeigen nur die **Startuhrzeit**, nicht mehr den Start-Ende-Bereich. Der vollständige Zeitraum bleibt als Tooltip und in der Detailtabelle erhalten.
- Regenbalken sind im Diagramm nach oben auf eine gemeinsame blaue Referenzlinie verlegt; darunter steht pro Spalte der numerische Niederschlagswert mit kleiner Einheit mm (auch 0 mm und fehlende Werte werden gekennzeichnet).
- Die Stundenleiste zeigt jetzt **die Reststunden von heute und den vollständigen morgigen Kalendertag bis 00:00 Uhr** statt immer genau zwölf 2h-Fenster. Das erste laufende Intervall wird ab jetzt anteilig berechnet. Alle Tage nutzen lokale Uhrzeit Europe/Berlin; Anzahl und Diagrammbreite werden automatisch angepasst.
- Details zeigen dieselben Zeitfenster, die bisherigen 24-Stunden-Kennzahlen und alle Modellvergleichsdiagramme bleiben unverändert.
- Die PV-Leistungsprognose und die 24-Stunden-Automationsvariablen bleiben weiterhin rollierende 24h-Prognosen.
- Entwurfsvorschau mit simulierten Daten (kein Live-DWD-Abruf).


## 1.1.7 – 24-Stunden-Kachel im Today-Weather-Stil

- 24-Stunden-Vorhersage modernisiert, passend zur unveränderten 7-Tage-Kachel.
- 12 vertikale Zweistundenfenster, Temperatur-SVG und separate Regenbalken.
- Regenrisiko (stündliches Maximum), Regenmenge (2-h-Summe), Sonne (2-h-Summe),
  Wind (2-h-Maximum), mittlere Globalstrahlung und differenzierte SVG-Wettericons.
- Größere Zahlen und kleinere Einheiten, geringe Spaltenbreite mit Touch-Scroll.
- Alle bisherigen Modelle, vier Diagramme, die vollständige 2-h-Tabelle und
  die Datenquellen bleiben in aufklappbaren Details erhalten.
- Keine Änderungen an Wetterabruf, Warnfarben, PV-Prognose und Lernfunktion.

## 1.1.6 – Heute öffnet die 24-Stunden-Ansicht

- Die Spalte **Heute** in der 7-Tage-Vorhersage ist anklickbar und per Tastatur erreichbar; die anderen Tages-Spalten bleiben unverändert.
- Innerhalb der interaktiven Hauptkachel führt der Klick direkt zur bestehenden **24-Stunden-Wetteransicht**, ohne Seitenneuladen und ohne neues Fenster.
- Die allein eingebundene 7-Tage-HTML-Kachel öffnet die 24-Stunden-Prognose über einen **HMAC-geschützten, nur lesenden** WebHook-Link im neuen Tab. Keine Anbindung an `VISU_OpenObject` nötig.
- Wetter- und PV-Daten, Warnfarben, Icons und sonstiges Layout bleiben unverändert.
- Neue Navigations- und WebHook-Funktionstests ergänzt.


## 1.1.5 – 7-Tage-Kachel: Text unter Wettericons entfernt

- Beschriftung direkt unter den Wettericons in der 7-Tage-Ansicht entfernt.
- Die Wetterbezeichnung bleibt als Tooltip und barrierefreies `aria-label` am SVG erhalten.
- Alle übrigen Werte, Spaltenbreiten, Symbole, Farben und Funktionen unverändert.


## 1.1.4 – Tages-Spalten und Niederschlags-Icons

- Sieben Tages-Spalten auf 92 px reduziert; horizontales Scrollen bei schmalen Ansichten bleibt erhalten.
- Zahlen fuer Temperatur, Regenwahrscheinlichkeit, Regenmenge, Sonne, Wind und Globalstrahlung vergroessert, Einheiten verkleinert; alle Daten bleiben sichtbar.
- DWD-MOSMIX-ww-Codes unterscheiden jetzt Regen und Regenschauer, Schneefall und Schneeschauer sowie leichten, normalen und starken Niederschlag.
- Regen mit feinen Strichen, Schauer mit einzelnen dickeren Tropfen; Schnee mit der vom Nutzer vorgegebenen Flocke in unterschiedlicher Anzahl. Schneeregen als Mischsymbol.
- SVGs werden weiterhin fuer Hauptkachel und Einzelkachel gemeinsam aus ForecastEngine.php erzeugt.
- Keine Aenderung der Abruf-, Speicher-, Lern- und PV-Automationslogik.

## 1.1.3 – Schneeflocke nach Nutzer-Vorlage

- Schnee / Schneeschauer: die sechsarmige Schneeflocke basiert jetzt auf dem hochgeladenen Originalbild und ist als sauberer, transparenter SVG-Pfad eingebunden.
- Die Wetterkachel zeigt weiterhin zwei Schneeflocken unter der Wolke; der vorhandene dunkelgraue Stil und die helle Eisfarbe bleiben erhalten.
- SVG-Quelldatei `DWDWeather/assets/snowflake.svg` für spätere Bearbeitung ergänzt. Die gleiche Geometrie ist im Inline-SVG-Renderer hinterlegt.
- Keine Änderungen an Wetterabruf, PV-Berechnung, Symcon-Konfiguration oder den sechs anderen Kacheln.

## 1.1.2 – Wettersymbole überarbeitet

- Leicht bewölkt: Sonne mit komplettem oberen rechten Strahl, kleine transparente Vordergrundwolke.
- Bewölkt: eigenständiges Symbol mit größerer Wolke, die mehr von der Sonne abdeckt.
- Unterer Sonnenkreis und Strahlen sind per SVG-Maske unsichtbar hinter der Wolke, ohne blickdichte Füllfläche.
- Schnee / Schneeschauer: zwei sechsarmige Schneeflocken mit Verästelungen anstelle von Pluszeichen.
- Auch das kleine 7-Tage-Titelsymbol verwendet nun die korrigierte SVG-Form.
- Symbole als Inline-SVG ohne externe Bibliotheken; Wetterdaten, PV-Funktionen und Instanz-Konfiguration unverändert.


## 1.1.1 – 7-Tage-Ansicht als vertikale Tages-Spalten

- 7-Tage-Vorhersage zeigt sieben Spalten mit Temperatur-MIN/MAX als vertikale, auf gemeinsamer Skala angeordnete Balken.
- Reihenfolge entsprechend Referenzbild: Temperatur, Regenrisiko/Menge, Wettersymbol/Zustand, Sonnenstunden, Wind inklusive Richtung, Globalstrahlung, Tag/Datum.
- Auch auf der Hauptübersicht wird die volle 7-Tage-Spaltenansicht dargestellt; Details-Button öffnet denselben Inhalt.
- DWD-MOSMIX-Parameter `DD` für Windrichtung ergänzt (optional; alte Caches funktionieren weiter).
- Auf schmalen Kacheln horizontal scrollbar, alle bisherigen Tagesinformationen, Warnhinweise und Quellangaben bleiben sichtbar.
- Datenquellen und Erklärung des Regenrisikos werden in „Hinweise & Datenquellen“ aufklappbar angeboten.
- Keine Änderungen an PV-Lernen, Modellabruf, Timerlogik, Konfiguration oder anderen Einzelkacheln.

## 1.1.0 – Interaktive Hauptkachel und sieben einzeln verwendbare Kacheln

- Symcon-Modulinstanz bietet eine eigene HTML-SDK-Hauptkachel mit Übersicht aller sieben Bereiche.
- Kompakte Live-Karten in Schwarz/Dunkelgrau, inklusive Wetter-, Warn- und PV-Kennzahlen, Temperatur-/Leistungs-Miniverläufen.
- Anklicken einer Karte öffnet die vollständige Kachel; Register ermöglichen direktes Wechseln. Beim Aktualisieren bleibt die gewählte Ansicht offen.
- Die sieben vorhandenen Webinhalt-Variablen/IDs bleiben unabhängig verwendbar. Originalrenderer sind die einzige Quelle für alle Details.
- Aktualisierungsaktion über passwortgeschützten Symcon-HTML-SDK-Kanal; bisheriger eigener WebHook und Warn-Links bleiben bestehen.
- Keine neuen persönlichen Standardwerte; bestehende Konfiguration und PV-Lernhistorie bleiben erhalten.
- Ergänzt: PHP-Mocktests für Hauptkachel-Nachrichten und JavaScript-Navigationstest ohne Netzwerk.
- Erstversion des neuen Hauptlayouts als Grundlage für die nachfolgende Kachel-für-Kachel-Überarbeitung; keine inhaltliche Entfernung aus den Einzelkacheln.


## 1.0.3 – Kartenbasierte Standortwahl

- Symcon-Element `SelectLocation` in der Instanzkonfiguration eingebaut.
- Button für einmalige Ortsnamens- und DWD-Warngebietszuordnung (OpenStreetMap/Nominatim, DWD Warncell-Katalog).
- Koordinaten aus Kartenpunkt; Stationshöhe als ausdrücklich gekennzeichnete grobe Näherung.
- Keine veraltete Warnregion beim Standortwechsel übernehmen; unklare Warngebiete müssen bestätigt werden.
- MOSMIX-Stationsauswahl bleibt automatisch im bestehenden Wetterabruf.
- Keine Standort-, PV- oder Messvariablen-Vorgaben für neue Instanzen; Bestand bleibt erhalten.

# Version 1.0.2 (23.11.2026)

- Neue Instanzen enthalten keine individuellen Standardwerte fuer Ort, Koordinaten, Warngebiet, PV-Leistung, Dachparamater, Symcon-Variablen-IDs oder Messeinheiten.
- Auch erweiterte Zahlenfelder beginnen bei 0; interne, feste Betriebsparameter werden erst bei der Ausfuehrung als sichere Standardwerte verwendet.
- Die Einheit-Auswahl zeigt zunaechst "Bitte Einheit waehlen"; Modellnutzung und private API-Nutzungsbestätigung sind zunaechst deaktiviert.
- Solange Pflichtangaben fehlen, bleiben Instanzstatus 201, alle Timer deaktiviert und PV-Automationsfreigaben gesperrt.
- Loescht man Pflichtangaben einer bereits aktiven Instanz, werden alte Automationsfreigaben auf ungueltig gesetzt, ohne Cache und PV-Lernhistorie zu loeschen.
- Bereits gespeicherte Konfigurationen bestehender Instanzen werden beim Update nicht ueberschrieben.
- Symcon-NumberSpinner kann numerisch nicht wirklich leer sein; 0 kennzeichnet den nicht voreingestellten Zustand.

# Version 1.0.1 (23.11.2026)

- Der zusaetzliche Alias `DWD MOSMIX Wetter PV` wurde entfernt.
- Der Auswahlname `DWD Wetter und PV` bleibt erhalten.
- Interner Modulname, GUID, Klasse und Datenverarbeitung bleiben identisch.
- Ein bereits angelegtes Modul oder seine Konfiguration muss nicht neu erstellt werden.

Hinweis: `DWDWeather` bleibt der interne Name und kann von Symcon weiterhin in technischen Ansichten angezeigt werden.
