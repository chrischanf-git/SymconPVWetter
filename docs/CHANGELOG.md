# Änderungen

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
