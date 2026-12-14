# ShellyIRDevice
Mit dieser Instanz wird eine IR-Fernbedienung des **Shelly IR Controller Gen4** in Symcon eingebunden. Der Controller lernt die Tasten einer Original-Fernbedienung (Fernseher, Klimaanlage, Ventilator und so weiter) und sendet sie per Infrarot. In Symcon lernt man die Tasten im Formular der Instanz an und sendet sie über Variablen, Funktionen oder aus dem Formular.

Die IR-Schnittstelle des Controllers ist in der Shelly-Dokumentation als **Vorschau** gekennzeichnet und kann sich noch ändern. Das Modul ist deshalb vorerst eine Vorabversion (Beta).

Die Instanz legt man über den Konfigurator an: Er zeigt unter dem Controller jede Fernbedienung (`irdevice:<ID>`) als eigene Zeile. Neue Fernbedienungen legt man im Formular der Instanz ShellyDevice des Controllers an (Liste "IR-Fernbedienungen") oder in der Shelly-App.

## Inhaltsverzeichnis
- [ShellyIRDevice](#shellyirdevice)
  - [Inhaltsverzeichnis](#inhaltsverzeichnis)
  - [1. Konfiguration](#1-konfiguration)
  - [2. Tasten anlernen](#2-tasten-anlernen)
  - [3. Variablen](#3-variablen)
  - [4. Funktionen](#4-funktionen)
  - [5. Spenden](#5-spenden)
  - [6. Lizenz](#6-lizenz)

## 1. Konfiguration

Feld | Beschreibung
------------ | ----------------
MQTT Topic | Das Topic des Controllers.
Nummer der Fernbedienung | Die Nummer (200 bis 299) der Fernbedienung am Controller (`irdevice:<ID>`). Der Konfigurator trägt sie ein. Nach dem Löschen einer Fernbedienung am Controller kann die Nummer später für eine neue Fernbedienung wieder vergeben werden.
Variablen für die Tasten | "Eine Variable je Taste" (Standard): Jede Taste hat eine eigene Variable, die man anklickt. "Eine Auswahl-Variable für alle Tasten": Eine Variable `SendCode` zeigt alle Tasten als Schaltflächen. Beim Umstellen werden die Variablen der anderen Einstellung entfernt.

Im unteren Teil des Formulars stehen die Liste der Tasten (Name, Funktion, Anzahl der Symbole), "Ausgewählte Taste senden" zum Testen, "Ausgewählte Taste löschen" und "Tasten lesen".

## 2. Tasten anlernen
1. Im Abschnitt "Taste anlernen" einen **Namen** eingeben (zum Beispiel "Lauter") und optional eine **Funktion** wählen (zum Beispiel "Lauter"). Die Funktion ist eine Kennung für die Art der Taste, in der Tastenliste und in Skripten steht sie als technischer Wert (zum Beispiel `volume_up`). Ohne Namen gilt die Funktion als Name. Der Name muss bei einer Fernbedienung eindeutig sein.
2. Die **Zeit zum Drücken** einstellen (1 bis 30 Sekunden, Standard 15) und auf "Taste anlernen" klicken.
3. Die Original-Fernbedienung auf den Controller richten und die Taste drücken. Die Anzeige im Formular zählt die Zeit herunter und meldet danach "Die Taste wurde angelernt" oder "Es wurde kein Signal empfangen". "Abbrechen" beendet das Anlernen vorzeitig.

Die gelernte Taste erscheint in der Liste und als Variable. Tasten, die in der Shelly-App angelernt oder gelöscht werden, übernimmt die Instanz beim nächsten Auslesen ("Tasten lesen"). Ausgelesen wird außerdem beim Start, nach Änderungen an der Konfiguration und wenn sich der Controller wieder mit dem MQTT-Server verbindet.

Bei Klimaanlagen senden die Original-Fernbedienungen mit jedem Tastendruck den gesamten Zustand. Dafür empfiehlt Shelly Namen wie `cool_22` (Kühlen, 22 °C) und jeweils eine angelernte Taste je Zustand.

## 3. Variablen

Variable | Ident | Typ | Beschreibung
------------ | ------------ | ------------ | ----------------
Erreichbar | `Reachable` | Ja/Nein | Ist der Controller erreichbar (online/offline).
Taste wird angelernt | `Learning` | Ja/Nein | Ist gerade eine Taste im Anlernmodus.
Zuletzt gesendete Taste | `LastCode` | Text | Name der zuletzt gesendeten Taste (auch wenn sie in der Shelly-App oder aus Symcon gesendet wurde, soweit das Gerät es meldet).
Taste | `ircode_<UID>` | Zahl (Schaltfläche) | Eine Variable je Taste, benannt wie die Taste. Anklicken sendet die Taste. Der Ident enthält die UID der Taste (vom Controller vergeben, wird nie wiederverwendet), ohne UID (ältere Firmware) die Nummer `ircode_n<ID>`. So hängt eine Variable nicht an einer wiederverwendeten Nummer.
Taste senden | `SendCode` | Zahl (Auswahl) | Nur bei "Eine Auswahl-Variable für alle Tasten": alle Tasten als Schaltflächen.

Wird eine Taste am Controller umbenannt, wird die Variable mitumbenannt, solange man ihren Namen nicht selbst geändert hat. Wird sie dort gelöscht, entfernt die Instanz die Variable beim nächsten vollständigen Auslesen.

## 4. Funktionen

`bool SHY_IREmit(integer $InstanzID, integer $CodeID);`
Sendet die Taste mit dieser Nummer (`ircode:<ID>`, in der Liste der Tasten als ID). Gibt true zurück, wenn der Befehl gesendet wurde.

`bool SHY_IREmitByName(integer $InstanzID, string $Name);`
Sendet die Taste mit diesem Namen (Groß-/Kleinschreibung egal).

`bool SHY_IREmitFunction(integer $InstanzID, string $Function);`
Sendet die erste Taste mit dieser Funktion, zum Beispiel `volume_up`.

`SHY_IRLearnCode(integer $InstanzID, string $Name, string $Function, integer $Timeout);`
Startet das Anlernen einer Taste wie im Formular. Das Ergebnis erscheint im Formular, wenn es offen ist; sonst am Variablen `Learning` und in der Liste der Tasten.

Werte für `$Function` (oder leer): `power_toggle`, `power_on`, `power_off`, `volume_up`, `volume_down`, `mute`, `channel_up`, `channel_down`, `input`, `digit_0` bis `digit_9`, `up`, `down`, `left`, `right`, `ok`, `back`, `menu`, `home`, `play`, `pause`, `play_pause`, `stop`, `next`, `previous`, `mode`, `temp_up`, `temp_down`, `fan_speed`, `swing`, `speed_up`, `speed_down`, `oscillate`, `brightness_up`, `brightness_down`.

`SHY_IRStopLearning(integer $InstanzID);`
Bricht das Anlernen ab.

`string SHY_IRDeleteCode(integer $InstanzID, integer $CodeID);`
Löscht die Taste vom Controller. Gibt einen Hinweistext zurück.

`SHY_IRRead(integer $InstanzID);`
Liest die Fernbedienung und ihre Tasten vom Controller und aktualisiert die Variablen.

**Beispiel:**
```php
SHY_IREmitByName(12345, 'Lauter');
SHY_IREmitFunction(12345, 'power_toggle');
RequestAction(IPS_GetObjectIDByIdent('ircode_0123456789abcdef0123456789abcdef', 12345), 0); // Variable der Taste
```

## 5. Spenden
Dieses Modul ist für die nicht kommerzielle Nutzung kostenlos, Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal](https://img.shields.io/badge/PayPal-Spenden-00457C?logo=paypal&logoColor=white&style=for-the-badge)](https://www.paypal.com/donate?hosted_button_id=EK4JRP87XLSHW) [![Amazon Wunschzettel](https://img.shields.io/badge/Amazon-Wunschzettel-FF9900?logo=amazon&logoColor=white&style=for-the-badge)](https://www.amazon.de/hz/wishlist/ls/3JVWED9SZMDPK?ref_=wl_share)

## 6. Lizenz

[CC BY-NC-SA 4.0](https://creativecommons.org/licenses/by-nc-sa/4.0/)
