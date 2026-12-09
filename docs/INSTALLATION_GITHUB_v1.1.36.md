# SymconPVWetter – Update auf 1.1.36

Dieses ZIP enthält das vollständige GitHub-Modul (kein Patchgenerator).

1. Das Modul-ZIP entpacken; die `library.json` muss im Stamm des GitHub-Repositories liegen.
2. Den Inhalt im bestehenden Repository `SymconPVWetter` ersetzen und committen.
3. In IP-Symcon unter **Kern-Instanzen → Modules** das Repository aktualisieren.
4. **Bestehende Instanz beibehalten**; dort ggf. einmal „Änderungen übernehmen“ anklicken.
5. In der Hauptkachel „PV-Prognose“ und „PV-Ist“ sowie eine einzelne PV-Kachel im Dark-/Light-Mode prüfen.
6. In der Instanzkonfiguration die Bereiche **„PV-Messvariablen und Lernen“**, **„PV-Live-Aktualisierung (optional)“** und **„Erweitert / Migration“** öffnen: Bei jedem Feld mit internem 0-Standard steht der wirksame Wert in der Beschriftung.

Die Werte `0` bleiben als Auswahl für den **internen Standard** gespeichert und werden nicht automatisch durch diesen ersetzt. Die Standort-, Anlagen-, Variablen- und Modul-IDs sowie Historie, Wetter-Archiv, EnergyManager-Schnittstelle, Prognosen und PV-Lernwerte bleiben erhalten.

Die beiden PV-Kacheln erhalten ein gemeinsames, neutrales Design mit denselben Symbolrahmen, Ecken, Rahmen und Innenabständen wie die restlichen Wetterkacheln. Es werden keine Inhalte oder Diagramme entfernt.

Nach diesem Versionsupdate sollte kein alter Ordner `tools/` im Repository-Hauptverzeichnis mehr vorhanden sein. Er gehört nicht zum vollständigen Paket.
