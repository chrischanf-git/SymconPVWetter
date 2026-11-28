# Änderungen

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
