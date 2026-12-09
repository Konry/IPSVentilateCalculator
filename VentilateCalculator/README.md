# Ventilate Calculator
Der Lüftungsberechner hilft zu entscheiden, wann in einem Raum gelüftet werden soll, und kann einen Lüfter (z. B. im Keller) über eine Statusvariable steuern.

Verglichen wird die absolute Luftfeuchtigkeit (g/m³) innen und außen, berechnet aus Temperatur und relativer Luftfeuchtigkeit. Der Luftdruck wird dafür nicht benötigt.

### Inhaltsverzeichnis

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Software-Installation](#3-software-installation)
4. [Einrichten der Instanzen in IP-Symcon](#4-einrichten-der-instanzen-in-ip-symcon)
5. [Statusvariablen und Profile](#5-statusvariablen-und-profile)
6. [WebFront](#6-webfront)
7. [PHP-Befehlsreferenz](#7-php-befehlsreferenz)

### 1. Funktionsumfang

* Berechnung der absoluten Luftfeuchtigkeit innen und außen
* Berechnung, ob Lüften ja oder nein (außen absolut trockener als innen)
* Berechnung auf einer Skala von 0 - 100 zum Bedarf der Lüftung (relative Luftfeuchtigkeit und/oder CO2)
* Lüftersteuerung (optional): Ausgabevariable `Lüfter`, die an- und ausgeht

Veraltete oder fehlende Sensorwerte werden nicht verwendet; der Lüfter bleibt dann aus.

#### Lüftersteuerung

Der Lüfter geht an, wenn

* die relative Luftfeuchtigkeit innen **über** der oberen Grenze liegt (Standard 60 %) und
* die Außenluft absolut mindestens um den eingestellten Wert trockener ist (Standard 1 g/m³).

Er läuft weiter, bis

* die relative Luftfeuchtigkeit innen **unter** die untere Grenze fällt (Standard 45 %, darunter bleibt der Lüfter aus) oder
* der Vorteil der Außenluft unter die Hälfte des eingestellten Werts fällt.

Zwischen den beiden Grenzen behält der Lüfter seinen Zustand (Hysterese). Die Variable `Lüfterstatus` nennt den Grund.

Die Ausgabevariable schaltet kein Gerät selbst. Sie wird z. B. per Ereignis oder Skript mit dem Schalter des Lüfters verbunden.

### 2. Voraussetzungen

- IP-Symcon ab Version 6.0

### 3. Software-Installation

* Über den Module Store das 'Ventilate Calculator'-Modul installieren.
* Alternativ über das Module Control folgende URL hinzufügen
  * https://github.com/Konry/IPSVentilateCalculator

### 4. Einrichten der Instanzen in IP-Symcon

 Unter 'Instanz hinzufügen' kann das 'VentilateCalculator'-Modul mithilfe des Schnellfilters gefunden werden.  
	- Weitere Informationen zum Hinzufügen von Instanzen in der [Dokumentation der Instanzen](https://www.symcon.de/service/dokumentation/konzepte/instanzen/#Instanz_hinzufügen)

__Konfigurationsseite__:

Name     | Beschreibung
-------- | ------------------
Temperatur Innen         | Quellvariable für Temperatur Innen, notwendig
Luftfeuchtigkeit Innen   | Quellvariable für Luftfeuchtigkeit Innen, notwendig
Temperatur Außen         | Quellvariable für Temperatur Außen, notwendig
Luftfeuchtigkeit Außen   | Quellvariable für Luftfeuchtigkeit Außen, notwendig
Maximales Sensoralter    | Minuten, nach denen ein Sensorwert als veraltet gilt (Standard 180, 0 = nie)
Lüftersteuerung          | Schaltet die Lüftersteuerung ein
Lüfter an über relativer Luftfeuchtigkeit | Obere Grenze (Standard 60 %)
Lüfter aus unter relativer Luftfeuchtigkeit | Untere Grenze (Standard 45 %), muss unter der oberen liegen
Außenluft muss trockener sein um | Mindestvorteil in g/m³ (Standard 1)
Luftfeuchte Erweiterung  | Schwellen für die Skala 0 - 100 aus der relativen Luftfeuchtigkeit
CO2 Erweiterung          | Schwellen für die Skala 0 - 100 aus dem CO2-Wert
Prüf Intervall           | Zeitangabe in Sekunden zum Anstoßen der neuen Berechnung

### 5. Statusvariablen und Profile

Die Statusvariablen/Kategorien werden automatisch angelegt. Das Löschen einzelner kann zu Fehlfunktionen führen.

#### Statusvariablen

Name   | Typ     | Beschreibung
------ |---------| ------------
Aktiv  | boolean | Aktiviert oder deaktiviert die Berechnung
Lüften | boolean | Gibt an ob gelüftet werden darf, basiert nur auf der absoluten Luftfeuchtigkeit
Lüftungsskala | float | 0 - 100, Bedarf der Lüftung (nur wenn Lüften möglich ist)
Absolute Luftfeuchtigkeit innen / außen / Differenz | float | in g/m³
Lüfter | boolean | Nur mit Lüftersteuerung: Lüfter soll laufen
Lüfterstatus | integer | Nur mit Lüftersteuerung: Ruhe, Lüfter läuft, Außenluft nicht trocken genug, unter der unteren Grenze, keine gültigen Sensordaten

#### Profile

Name   | Typ
------ | -------
VC.Ventilate       | boolean
VC.AbsoluteHumidity | float
VC.FanStatus       | integer

### 6. WebFront

Über das WebFront oder in den mobilen Apps werden Werte angezeigt. Das gesammte Modul kann über das WebFront oder die mobilen App de-/aktiviert werden. Bei Deaktivierung wird der Lüfter ausgeschaltet.

### 7. PHP-Befehlsreferenz

`VC_TimerDone(integer $InstanzID);`
Startet die Berechnung sofort (sonst läuft sie im eingestellten Prüf Intervall).

Beispiel:
`VC_TimerDone(12345);`
