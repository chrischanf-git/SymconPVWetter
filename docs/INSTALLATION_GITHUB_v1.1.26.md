# Installation des vollstaendigen GitHub-Moduls 1.1.26

Dieses ZIP ist **die gesamte Modulbibliothek**, kein Patchgenerator. `library.json`
liegt direkt im ZIP-Wurzelverzeichnis. Die Modul-GUIDs aus 1.1.23 bleiben gleich.

## Bestehendes System aktualisieren

1. In IP-Symcon vorab ein Konfigurations-Backup erstellen. Optional in GitHub
   den bisherigen Stand als Tag oder Branch sichern.
2. Dieses ZIP entpacken und alle darin enthaltenen Projektdateien im
   vorhandenen Repository `SymconPVWetter` ersetzen/ergaenzen. Nicht das
   Verzeichnis des Moduls um eine zusaetzliche Ebene verschachteln:
   `library.json` muss im Stamm liegen, `module.php` in `DWDWeather/`.
3. Aenderungen in das bestehende GitHub-Repository committen/pushen.
4. In IP-Symcon unter **Kern-Instanzen > Modules** die Modulbibliothek
   aktualisieren.
5. Die **bestehende** Instanz **DWD Wetter und PV** beibehalten, oeffnen
   und **Aenderungen uebernehmen**. Bei Bedarf die Visualisierung neu laden.

Keine neue Modulinstanz anlegen! Objekt- und Kachel-IDs, PV-Lerndaten,
Konfiguration und bisherige Archiveintraege sollen erhalten bleiben.

## Wetter-Archiv aktivieren (optional)

In der Instanzkonfiguration den Bereich "Wetter-Archiv (Symcon Archive Control)"
oeffnen. "Wetter-Archiv aktivieren" ankreuzen, die bestehende Archive-Control-
Instanz auswaehlen und die gewuenschten Wetterwerte ankreuzen. Erst danach
werden die dazugehoerigen Archivvariablen im Unterordner "Wetter-Archiv"
angelegt und geloggt. Standardmaessig ist alles deaktiviert.

Die **DWD-MOSMIX-Prognosen fuer die naechste Stunde** sind keine echten
Wetter-Messwerte. Einziger Ist-Wert der neuen Auswahlliste ist die berechnete
Aussentemperatur aus den vorhandenen Symcon-Temperatursensoren. Ohne gueltige
Sensorwerte wird kein falscher Ersatzwert als Messung gespeichert.

## Benutzeroberflaeche

- Desktop: wieder die groesseren Karten aus Version 1.1.23.
- Smartphone: kompakte Kopfzeile und volle Kartenbreite.
- Klick/Tipp auf geeignete Wetter- oder PV-Diagramme: grosse Ansicht.
- Dialog mit Schliessen-Button oder Esc beenden.
- Diagramme mit horizontalem Scrollbereich zeigen ihre Y-Skala links feststehend.
- Wetterwarnungen in der Hauptkachel intern oeffnen und zur Uebersicht zurueck.

## Tests und Einschraenkungen

Die PHP-Module wurden mit `php -l` geprueft, ihre Kernfunktionen in
synthetischen Symcon-Mocktests getestet. Die Dashboardansicht wurde mit
Chromium bei 320, 390, 760 und 1160 CSS-Pixeln geprueft. Diagrammzoom,
Warnungsnavigation und fixierte Achsen wurden im Browser getestet.

**Ein Test auf deiner echten Symcon-Installation wurde noch nicht ausgefuehrt.**
Nach der Modulaktualisierung bitte die lokale Visualisierung, die Live-PV-Werte
und eine selektiv aktivierte Wetter-Archivvariable kontrollieren.

### Neue Diagramm-Interaktion in 1.1.26

In einer Kachel das Diagramm antippen. Im geöffneten Diagramm mit dem Finger
horizontal verschieben: die linke Skala bleibt fixiert. Punkte oder Balken
antippen, um Zeit und Werte zu sehen. Bei mehreren Modellkurven werden deren
Werte für denselben Zeitpunkt gemeinsam angezeigt. **×** oder **Esc** schließt.
