# SymconPVWetter – Update 1.1.32 (36 px freier Kachelkopf)

**Paket:** `DWDWeather_IPSymcon_GitHub_v1.1.32_Kachelkopf_Freiraum_KOMPLETT.zip`

Das ZIP ist die komplette GitHub-Bibliothek auf Basis 1.1.31, keine Patchanwendung.

1. Das ZIP entpacken; der Inhalt muss direkt in die Wurzel des bestehenden GitHub-Repositories. `library.json` liegt im Stammverzeichnis, die Moduldateien in `DWDWeather/`.
2. Alle Dateien in GitHub ersetzen/committen und die Modulbibliothek in IP-Symcon aktualisieren.
3. Die vorhandene Instanz beibehalten, nicht neu anlegen. Visualisierung gegebenenfalls neu laden.
4. Jede Einzelkachel (7 Tage, 24 h, Warnungen, PV, Modelle, PV-Ist) reserviert oben 36 px. Die Hauptkachel reserviert ebenfalls 36 px, aber ihre Unteransichten haben **keinen zweiten Abstand**.

**Unverändert:** Modul-ID, Instanz-IDs, sechs Kacheln, Symcon-Archivierung, Wetter-/PV-Berechnung, Live-Werte, Light/Dark-Mode, Zoom-Diagramme sowie die beiden EnergyManager-Variablen `DWD_SEM_WEATHER_HOURLY_JSON` und `DWD_SEM_WEATHER_HOURLY_VALID`. Die Zahl der Aufrufe zu DWD/Open-Meteo bleibt unverändert.

**Tests:** PHP-Syntax, komplette Modultests, GitHub-Strukturprüfung, JavaScript-Navigation und Browserdarstellung bei 390 und 1160 Pixeln geprüft. Ein Test auf einem realen IP-Symcon-Server steht noch aus.
