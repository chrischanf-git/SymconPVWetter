# SymconPVWetter – Update V1.1.33

Dieses ZIP enthaelt das vollstaendige IP-Symcon-GitHub-Modul, kein Patchgenerator.

## Installation

1. Die komplette ZIP-Datei entpacken. `library.json` liegt unmittelbar im Repository-Stamm.
2. In deinem bestehenden GitHub-Repository **SymconPVWetter** die bisherigen Moduldateien durch die neuen Dateien ersetzen; die alten Dateien nicht duplizieren.
3. Änderungen committen und nach GitHub übertragen.
4. In IP-Symcon unter **Kern-Instanzen → Modules** das Repository aktualisieren.
5. Die **bestehende** Instanz **DWD Wetter und PV** beibehalten, ggf. „Änderungen übernehmen“ klicken und die Kacheln neu laden.

**Wichtig:** Den alten `tools`-Ordner aus sehr frühen Versionen nicht wiederherstellen.
Die bestehende Instanz, ihre Variablen, das Wetter-Archiv, die EnergyManager-JSON-Schnittstelle, die PV-Lernhistorie und die sechs Kacheln bleiben erhalten.

## Diagramm-Zoom

- Die Größe orientiert sich an der **dreifachen Originalhöhe** des angeklickten Diagramms.
- Auf kleinen Bildschirmen wird die Größe automatisch so reduziert, dass Titel, Messwertbereich, Diagramm und Schließen-Schaltfläche zusammen sichtbar bleiben.
- Das Diagramm lässt sich horizontal, aber **nicht vertikal** scrollen.
- Die linke Achse bleibt beim horizontalen Scrollen stehen.
- Auf einen Messpunkt tippen, um seine Werte einzublenden. Schließen mit dem ×-Button oder Esc.
- Bei sehr vielen Messwerten kann nur der kompakte Messwertbereich oben separat scrollbar werden.

## Tests

Lokale PHP-Mocktests, JavaScript-Navigation und Browser-Layouttests bei 320x568, 390x667, 390x844 und 1160x900. Kein Test direkt auf deinem produktiven IP-Symcon-Server.
