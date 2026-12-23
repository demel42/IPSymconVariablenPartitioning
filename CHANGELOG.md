# Versions-Historie

- 2.0.1 @ 23.12.2026 15:35
  - Änderung: Schaltflächen _Modul-Informationen_ und _Ressourcenverbrauch_ im neuen Panel „Protokollierung und Debug“ statt im Experten-Bereich
  - Änderung: Listen im Formular 5 bis 20 Zeilen hoch (scrollen)
  - interne Änderungen
    - Übersetzungsdateien: eindeutige Gliederungs-Marker (gültiges JSON), doppelte bzw. nicht mehr benutzte Einträge entfernt
  - update submodule CommonStubs
    - Panel „Protokollierung und Debug“ mit Modul-Informationen/Ressourcenverbrauch, verdeckte Felder mit _einblenden_, Zuordnung des WebHooks prüfbar, Datenfluss-Helfer, Listen im Formular (Referenzen, Ressourcenverbrauch) 5 bis 20 Zeilen hoch

- 2.0 @ 19.12.2026 14:17
  - Änderung: Umstellung auf die Basisklasse `IPSModuleStrict`
    - die Statusvariablen sind schreibgeschützt, `SetValue()` aus eigenen Skripten ist nicht mehr möglich
  - Änderung: Mindestversion Symcon 8.2
  - interne Änderungen
  - update submodule CommonStubs
    - Unterstützung von `IPSModuleStrict`

- 1.9 @ 18.12.2026 11:16
  - Änderung: Konfigurationsformular: Modul-Informationen und Ressourcenverbrauch im Experten-Bereich, Version in der Kopfzeile
  - Änderung: Mindestversion Symcon 8.0
  - update submodule CommonStubs
    - Formular: Panel „Protokollierung und Debug“, Modul-Informationen als Dialog und auch im Debug
    - Darstellungen: negative Werte in roter Schrift, Wertanzeige mit Abstufung der Einheit, Dauer, Datenrate
    - AdjustAction() stellt die Darstellung passend zur Aktion um
    - CheckVarProfile4Value(): Texte auch ohne angelegtes Variablenprofil (Darstellungen)
    - bestehende Instanzen behalten beim Update die Variablenprofile (über `Migrate()`)

- 1.8 @ 15.12.2026 15:49
  - Neu: Darstellungen statt Variablenprofilen (Einstellung „Darstellungen statt Variablenprofilen verwenden“, ab Symcon 9.0; Voreinstellung bei neu angelegten Instanzen: Darstellungen): die Variable „Ziel“ erhält eine Darstellung, das Profil der Instanz (Destinations) wird dann nicht angelegt
  - Neu: im Experten-Bereich „Variablenprofile erneut einrichten“ bzw. bei Darstellungen „Nicht mehr benutzte Variablenprofile löschen“ (mit Rückfrage)
  - Fix: das Variablenprofil der Instanz wird beim Löschen der Instanz mit gelöscht
  - update submodule CommonStubs
    - Darstellungen statt Variablenprofilen (`CommonMaintainVariable()`, Zuordnung der Standardprofile, Farben als Hintergrund u. a.)
    - Schaltfläche „Variablenprofile erneut einrichten“ bzw. „nicht mehr benutzte löschen“ (`DeleteVarProfiles()`)
    - `ApiCallCollect()`: wechselnde Zahlen im Fehlertext von curl vereinheitlicht

- 1.7.2 @ 04.12.2026 10:34
  - Fix: nach Wechsel der Quellvariable wurden Änderungen der bisherigen Quellvariable weiterhin übernommen, ebenso bei deaktivierter Instanz
  - Fix: Re-Aggregation der Zielvariablen beim Übernehmen der Archiv-Einstellungen (wurde nie ausgeführt bzw. wäre mit Fehler abgebrochen)
  - Fix: (Neu-)Aufteilung der Archivdaten
    - mehr als 10000 Werte je 30 Tage gingen verloren
    - Werte nach der angegebenen Endzeit wurden mit übernommen
    - die gespeicherten Daten (Offset, Zwischensumme) der anderen Ziele wurden verworfen
    - bei Zählern bekam das Ziel am Ende den Rohwert der Quelle (ohne Offset), was einen Sprung im Archiv erzeugte
    - bei angegebener Endzeit fehlte der letzte Wert im Archiv
    - der Startwert wurde auch bei Variablen abgezogen, die nicht als Zähler geloggt werden
  - Änderung: (Neu-)Aufteilung der Archivdaten
    - ohne Startzeit wird ab dem ersten Archivwert der Quelle aufgebaut (statt ab 1970)
    - ist das Ziel nicht ausgewählt, behält es den letzten Archivwert als aktuellen Wert
    - die Sicherheitsabfrage weist darauf hin, dass alle Archivwerte des Ziels gelöscht werden
  - Fix: Auswahl eines unbekannten oder inaktiven Ziels wird abgewiesen
  - Fix: fehlende Übersetzung einer Fehlermeldung der Konfigurationsprüfung
  - Änderung: Versions-Historie aus dem README in CHANGELOG.md ausgelagert
  - interne Änderungen
    - GitHub-Action (Style-Check) entfernt
    - Build-Nummer in library.json fortlaufend (Anzahl der Commits)
  - update submodule CommonStubs
    - GetArrayElem() korrigiert
    - neu: GetOAuthState(), CheckOAuthState(), ClearOAuthState()
    - neu: MaskSecrets() inkl. optional unmaskierter Ausgabe im Debug
    - neu: UnregisterOAuth(), Fix UnregisterHook()

- 1.7.1 @ 21.05.2026 17:14
  - Fix: Korrektur zu 1.7 (fehlerhafter Type-Cast)

- 1.7 @ 12.05.2026 18:07
  - Fix: Änderung von deprecated php code
  - update submodule CommonStubs

- 1.6 @ 02.01.2025 14:28
  - Fix: Link zur Dokumentation korrigiert
  - interne Änderung
  - update submodule CommonStubs

- 1.5 @ 06.02.2024 09:46
  - Verbesserung: Angleichung interner Bibliotheken anlässlich IPS 7
  - update submodule CommonStubs

- 1.4 @ 03.11.2023 11:06
  - Neu: Ermittlung von Speicherbedarf und Laufzeit (aktuell und für 31 Tage) und Anzeige im Panel "Information"
  - update submodule CommonStubs

- 1.3 @ 04.07.2023 14:44
  - Vorbereitung auf IPS 7 / PHP 8.2
  - update submodule CommonStubs
    - Absicherung bei Zugriff auf Objekte und Inhalte

- 1.2 @ 25.10.2022 11:57
  - Änderung: die Spalte "Ident" in den Zielen gibt es nicht mehr, sie wird durch einen automatisch erzeugten Zähler ersetzt
  - update submodule CommonStubs

- 1.1 @ 08.10.2022 14:48
  - Neu: Absicherung des Zugriffs via Semaphore

- 1.0.1 @ 07.10.2022 13:42
  - update submodule CommonStubs
    Fix: Update-Prüfung wieder funktionsfähig

- 1.0 @ 10.09.2022 10:16
  - Initiale Version
