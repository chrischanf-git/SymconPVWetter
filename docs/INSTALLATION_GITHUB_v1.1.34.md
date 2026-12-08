# SymconPVWetter – Vollständiges GitHub-Modul V1.1.34

## Installation ohne Neuaufbau

1. `DWDWeather_IPSymcon_GitHub_v1.1.34_Zoom_Viewport_Navigation_KOMPLETT.zip` entpacken.
2. Den Inhalt **aus dem ZIP-Hauptverzeichnis** in das bestehende GitHub-Repository `SymconPVWetter` übernehmen. `library.json` gehört direkt in das Repository-Hauptverzeichnis. Auch `DWDWeather/dashboard.html` und `DWDWeather/module.php` aktualisieren.
3. Änderungen committen und nach GitHub übertragen. Den aus älteren Versionen bekannten Ordner `tools/` ggf. endgültig entfernen, damit Symcon ihn nicht als Modul ohne `module.json` erkennt.
4. In IP-Symcon unter **Kern-Instanzen → Modules** das Repository aktualisieren. Anschließend die **vorhandene** Wetterinstanz öffnen und „Übernehmen“ wählen.
5. Hauptkachel neu öffnen, ggf. den Browser-/App-Cache neu laden. Die sechs Ansichten einschließlich der EnergyManager-Variable `DWD_SEM_WEATHER_HOURLY_JSON` weiterverwenden.

## Neuerungen in 1.1.34

- 7-Tage-Übersicht: Überschrift und „Details“-Schaltfläche liegen nebeneinander auf gleicher Höhe. Die zuvor gewünschte freie obere Zone von 36 px bleibt bestehen.
- Im Detailbereich der Hauptkachel steht **nur noch der Zurück-Pfeil** über den Seitenschaltflächen; die jeweilige Kachel enthält darunter weiterhin ihren eigenen Titel.
- Die Reihenfolge der beiden letzten Ansichten ist jetzt **PV-Ist, danach Modelle**. Die Symcon-IDs `DWD_KACHEL_PV_IST` und `DWD_KACHEL_MODELLE` werden nicht verändert.
- Im Smartphone-Zoom richtet sich der Dialog am tatsächlich **sichtbaren Bereich des HTML-Frames** aus; selbst bei einer langen, von Symcon gescrollten Kachel soll er nicht unterhalb oder oberhalb des Bildschirms öffnen. Im Cross-Origin-/Sandbox-Fall erfolgt eine bestmögliche Ausrichtung anhand des Antippunkts und der Gerätegröße.
- Die Diagrammvergrößerung aus 1.1.33 bleibt etwa dreifach, jedoch automatisch auf die freie Bildschirmhöhe begrenzt. Messwertauswahl, feststehende linke Achse und Schließen bleiben erhalten.

## Wichtiger Hinweis

Eine Zoomansicht kann technisch **nicht außerhalb eines vom Host physisch beschnittenen Frames** angezeigt werden. Die Positionskorrektur wurde in normalen und eingebetteten Browser-Frames geprüft; die Darstellung in der tatsächlichen Symcon-App muss nach dem Update noch bestätigt werden.

## Lokale Tests

- PHP: `php tests/test_module.php` sowie die weiteren Tests `tests/test_*.php`
- JavaScript: `node tests/test_dashboard_ui.js`
- Optional mit Playwright: `python tests/test_zoom_visible_v134.py` und `python tests/test_zoom_layout_v134.py`
- Repositorystruktur: `python tests/test_repository_structure.py`

**Keine Neuinstallation und keine neuen Modul-/Variablen-IDs erforderlich.**
