# DWDWeather 1.1.27 – vollständiges GitHub-Modul

Dieses ZIP ist die komplette Modulbibliothek, kein Patchgenerator. `library.json` liegt direkt im ZIP-Wurzelverzeichnis; `DWDWeather/module.php` im Modulunterordner.

1. Im GitHub-Repository `SymconPVWetter` zur Sicherheit den bisherigen Stand als Branch/Tag speichern.
2. Gesamten ZIP-Inhalt in den Stamm des bestehenden Repositories übernehmen und committen/pushen.
3. Unter IP-Symcon → Kern-Instanzen → Modules die vorhandene Bibliothek aktualisieren. Die bisherige Wetter-Instanz **nicht** neu anlegen oder löschen.
4. Hauptkachel erneut laden. Im 24-Stunden-Diagramm muss sich nur die Grafik vergrößern. Testweise einen Temperatur- und Regenpunkt anklicken; der große Zahlenwert erscheint oben im Dialog.
5. Wettermodelle und PV-Diagramme horizontal verschieben: die linke Skala bleibt vollständig deckend stehen, ohne Pixel eines darunter scrollenden Diagramms.

Es gibt keine neuen Einstellungen, keine Änderungen an Wetterarchiv, PV-Prognosen, Automationen oder den sechs Kachel-IDs. Ein Live-Test in deiner IP-Symcon-Anlage bleibt erforderlich.
