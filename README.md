[![IPS-Version](https://img.shields.io/badge/Symcon_Version-8.2+-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
![Code](https://img.shields.io/badge/Code-PHP-blue.svg)
[![License](https://img.shields.io/badge/License-CC%20BY--NC--SA%204.0-green.svg)](https://creativecommons.org/licenses/by-nc-sa/4.0/)

## Dokumentation

**Inhaltsverzeichnis**

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Installation](#3-installation)
4. [Funktionsreferenz](#4-funktionsreferenz)
5. [Konfiguration](#5-konfiguration)
6. [Anhang](#6-anhang)
7. [Versions-Historie](#7-versions-historie)

## 1. Funktionsumfang

Mit Hilfe des Moduls können Änderungen einer Quellvariablen auf beliebig viele Zielvariablen aufgeteilt werden.
Dies macht besonders Sinn bei geloggten Variablen, ist aber nicht darauf eingeschränkt.

Hintergrund: wenn man man z.B. einen Zwischenstecker hat mit Verbrauchsmessung können die ermittelten Werte auf
unterschiedliche Geräte aufgeteilt werden; sei es, das man den gleichen Stecker für mehrere Verbrauch nutzt
(natürlich nicht zum gleichen Zeitpunkt) oder man nacheinander verschiedene Verbraucher damit überwacht und diese
Messungen trennen möchte oder indem man am Verbraucher etwas ändert.

Hierzu wird die Änderung der Quellvariable auf das jeweils aktuelle Ziel übernommen - für jedes konfigurierte Ziel wird vom Modul
eine eigene Statusvariable angelegt, die 1:1 so konfigurert ist, wie die Quellvariable.
Zwischen den Zielen kann mittels einer Variablen ausgewählt werden.

Weiterhin ist es optional möglich, Zwischensummen zu bilden, das d.h. es gibt zu dem Modul eine zweite Variablen, in der die
aufgelaufenen Änderungen aufsummiert werden.
Damit kann man z.B. zeitabhängig (z.B. stündlich oder täglich) die Änderungen speichern (durch ein zyklisches Ereignis) oder die Summe
eines "Durchlaufs", z.B. mit Hilfe des Moduls [Fertig-Melder](https://github.com/symcon/FertigMelder).

Zur Unterstützung der Aufarbeitung in der Vergangenheit protokollierter Werte kann man die Quellvariable auch nachträglich auf Ziele verteilen (Instanz-Dialog unter _Experten-Bereich_.

## 2. Voraussetzungen

- Symcon ab Version 8.2

Hinweis: Die Statusvariablen werden ausschließlich vom Modul beschrieben; ein `SetValue()` aus eigenen Skripten auf diese Variablen ist nicht möglich (ab Version 2.0).

## 3. Installation

### a. Installation des Moduls

Im [Module Store](https://www.symcon.de/service/dokumentation/komponenten/verwaltungskonsole/module-store/) ist das Modul unter dem Suchbegriff *Variablen-Aufteilung* zu finden.<br>
Alternativ kann das Modul über [Module Control](https://www.symcon.de/service/dokumentation/modulreferenz/module-control/) unter Angabe der
URL `https://github.com/demel42/IPSymconVariablePartitioning.git` installiert werden.

### b. Einrichtung in IPS

In IP-Symcon nun unterhalb des Wurzelverzeichnisses die Funktion _Instanz hinzufügen_ auswählen, als Gerät _VariablenPartitioning_ auswählen.
Die Angabe der Quellvariable und min. einem Ziel im Instanz-Dialog ist zwingend erforderlich.

## 4. Funktionsreferenz

alle Funktionen sind über _RequestAction_ der jeweiligen Variablen ansteuerbar sowie über Aktionen

`void VariablenPartitioning_SubtotalBuild(integer $InstanzID)`<br>
Summiert die Änderungen der Zielvariablen in eine eigene geloggte Variable.

`void VariablenPartitioning_SubtotalInitialize(integer $InstanzID)`<br>
Standardmässig wird bei jedem _SubtotalBuild_ auf den Wert des vorigen _SubtotalBuild_ Bezug genommen. Mit dieser Funktion kann aber der aktuelle Wert als neuer Bezugswert gesetzt werden.

## 5. Konfiguration

### VariablePartitioning

#### Properties

| Eigenschaft               | Typ      | Standardwert | Beschreibung |
| :------------------------ | :------  | :----------- | :----------- |
| Instanz deaktivieren      | boolean  | false        | Instanz temporär deaktivieren |
|                           |          |              | |
| Quellvariable             | integer  | 0            | (geloggte) Variable mit Messungen |
| Ziele                     | array    |              | Angabe möglicher Ziele _[1]_ |
|                           |          |              | |
| Darstellungen statt Variablenprofilen verwenden | boolean | (s. Text) | ab Symcon 9.0: die Variable _Ziel_ erhält statt des Variablenprofils der Instanz (*VariablenPartitioning_\<Instance-ID\>.Destinations*) eine Darstellung _Aufzählung_; das Profil wird dann nicht angelegt. Ein vorhandenes Profil bleibt erhalten und lässt sich im Experten-Bereich mit „Nicht mehr benutzte Variablenprofile löschen“ entfernen (nur wenn keine Variable es mehr verwendet; Verwendung z. B. in Skripten wird nicht geprüft). Die Zielvariablen übernehmen weiterhin die Einstellungen der Quellvariable. Voreinstellung: bei einer neu angelegten Instanz Darstellungen, bei bestehenden Instanzen weiterhin Variablenprofile |

- _[1]_: Ziele<br>
  Die Tabelle enthält folgende Eigenschaften:
  * **ID**<br>
    wird zur Bildung des Ident der Zielvariable(n) verwendet mit dem Vorsatz *VAR_* (Zähler) bzw. *SUB_* (Zwischensumme).<br>
  * **Name**<br>
    Bezeichnung der Variablen, wird beim Speichern der Konfiguration immer wieder neu gesetzt
  * **Zwischensumme**<br>
    Ermöglicht die Nutzung der Zwischensummen-Funktionalität für dieses Ziel
  * **inaktiv**<br>
    Inaktive Ziele werden in der Auswahl-Variable nicht mehr angeboten

Wichtig: die Einstellungen der Quellvariable (Variablentyp, Variablenprofile, Archiv-Einstellungen) werden von der Quellvariable in die Zielvariable(n) übernommen

#### Aktionen

| Bezeichnung                  | Beschreibung |
| :--------------------------- | :----------- |
| Zwischensumme bilden         | s.o. |
| Zwischensumme initialisieren | s.o. |
|                              | |
| Variablenprofile erneut einrichten | nur ohne Darstellungen: Variablenprofil der Instanz neu anlegen |
| Nicht mehr benutzte Variablenprofile löschen | nur mit Darstellungen, s. o. |
| Modul-Informationen, Ressourcenverbrauch | Panel _Protokollierung und Debug_: Angaben zum Modul bzw. zum Ressourcenverbrauch der Instanz (als Dialog) |
|                              | |
| (Neu-)Aufteilung...          | (Neu-)Aufteilung der Archivdaten aus der Quellvariable: alle Archivwerte des Ziels werden gelöscht und für den gewählten Zeitraum (ohne Startzeit ab dem ersten Archivwert der Quelle, ohne Endzeit bis jetzt) neu aufgebaut; bei Zählern beginnt das Ziel bei 0 |

### Variablenprofile

Es werden folgende Variablenprofile angelegt (nur ohne Darstellungen; beim Löschen der Instanz wird das Profil mit gelöscht):
* String<br>
VariablenPartitioning_\<Instance-ID\>.Destinations

## 6. Anhang

### GUIDs
- Modul: `{21D9AA11-FD7D-E695-E2CF-8338D250BBEA}`
- Instanzen:
  - VariablePartitioning: `{E689DE3B-64B1-98D9-C7C1-AE0E96B25138}`
- Nachrichten:

### Quellen

## 7. Versions-Historie

Siehe [CHANGELOG.md](CHANGELOG.md).
