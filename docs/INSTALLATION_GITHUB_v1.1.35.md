# SymconPVWetter – Vollständiges GitHub-Modul V1.1.35

## Update einer vorhandenen Modulinstanz

1. `DWDWeather_IPSymcon_GitHub_v1.1.35_10_Tage_Kompakter_Rand_KOMPLETT.zip` herunterladen und **vollständig entpacken**.
2. Sämtliche Dateien **aus dem ZIP-Hauptverzeichnis** in das bestehende GitHub-Repository `SymconPVWetter` übernehmen. `library.json` gehört direkt in den Repository-Stamm. Die Ordner `DWDWeather/`, `libs/`, `tests/`, `docs/` bleiben wie bisher bestehen.
3. Bei sehr alten Repository-Ständen den unzulässigen Ordner `tools/` löschen (Symcon benötigt sonst eine `module.json` darin). Die aktuelle ZIP enthält diesen Ordner nicht.
4. Änderungen committen und nach GitHub übertragen.
5. In IP-Symcon unter **Kern-Instanzen → Modules** das Repository aktualisieren. Die **bestehende Wetterinstanz beibehalten**, dort ggf. einmal „Änderungen übernehmen“ auswählen.
6. Die Hauptkachel erneut öffnen. Die Tagesübersicht heißt nun **„10-Tage-Vorhersage“**. Die zusätzlichen Tage können auf Smartphones horizontal erreicht werden.

## Verhalten

- Obere Freizone in Haupt- und Einzelkacheln: **6 Pixel statt 36 Pixel**. Der normale Rahmenabstand bleibt erhalten. Der Details-Button der Tagesübersicht bleibt zur Überschrift ausgerichtet.
- DWD MOSMIX_L liefert die Daten für zehn Kalendertage ab heute. Es erfolgen **keine zusätzlichen Datenabfragen**; die vorhandene MOSMIX_L-Prognose wird genutzt. Ist die Datenabdeckung kürzer, werden die fehlenden Tage mit **–** gekennzeichnet.
- Eine schon gespeicherte Instanzeinstellung `DW_TAGE=7` wird für die Tagesübersicht automatisch wie 10 interpretiert; `DW_TAGE=0` bedeutet ebenfalls Standard 10. Das Ident der bestehenden Kachel bleibt aus Kompatibilitätsgründen `DWD_KACHEL_7T`.
- Die separate PV-Ertragsprognose (7 Tage), 24-Stunden-Wetteransicht, SEM-Stunden-JSON, Wetter-Archiv, Live-Daten, Dark-/Light-Mode und Diagrammzoom werden nicht verändert.

## Lokale Tests

- `php tests/test_ten_day_forecast.php`
- `php tests/test_module.php`
- `php tests/test_top_clearance.php`
- Weitere `php tests/test_*.php`, `node tests/test_dashboard_ui.js`, `python3 tests/test_repository_structure.py`
- Mit installiertem Playwright: `python3 tests/check_ten_day_browser_v135.py`

Die reale Darstellung in deiner IP-Symcon-App muss nach dem Update einmal geprüft werden.
