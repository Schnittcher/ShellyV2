# ShellyDevice
Diese Instanz legt alle passenden Variablen für das Shelly an.

## Inhaltsverzeichnis
- [ShellyDevice](#shellydevice)
  - [Inhaltsverzeichnis](#inhaltsverzeichnis)
  - [1. Konfiguration](#1-konfiguration)
  - [2. Variablen](#2-variablen)
  - [3. Funktionen](#3-funktionen)
  - [4. Spenden](#4-spenden)
  - [5. Lizenz](#5-lizenz)

## 1. Konfiguration

Feld | Beschreibung
------------ | ----------------
MQTT Topic | Hier wird das Topic des Geräts hinterlegt.
Debug: Fehlende Idents     | Mit diesem Schalter können im Debug mehr Daten angezeigt werden, dies kann nützlich sein, wenn Variablen fehlen und das Debug im Forum gepostet werden soll.
Kanalname immer vor die Variablennamen setzen | Hat ein Kanal am Gerät einen Namen, steht er vor dem Variablennamen (zum Beispiel "Wohnzimmer - Ausgang"). Bei mehreren Kanälen derselben Komponente (zum Beispiel zwei Switches) ist das immer so. Gibt es nur einen Kanal, entfällt der Name, außer dieser Schalter ist an. Ändert man den Schalter, werden die vorhandenen Variablen beim nächsten Auslesen umbenannt (nicht gelöscht, Archive und Verknüpfungen bleiben). Nur Variablen mit dem bisherigen Standardnamen werden umbenannt, selbst vergebene Namen bleiben. Hat das Gerät nur Komponenten mit mehreren Kanälen (zum Beispiel vier Switches), ist der Schalter ausgegraut, denn dort steht der Name immer davor. BLU-Geräte sind davon nicht betroffen.
Variablen | In dieser Liste kann ausgewählt werden, ob die Variablen angezeigt werden sollen, ebenfalls gibt es die Möglichkeit die Funktion "Zeroing" zu aktivieren. Durch das Aktivieren der Funktion wird die Variable zurückgesetzt, wenn das Gerät offline ist. Welche Variablen es je Komponente gibt (Name, Ident, Typ, Einheit, bedienbar), steht in [Komponenten.md](../Komponenten.md). Komponenten, die Fehler melden, haben zusätzlich die Variablen "Fehler" (die Fehlercodes als Text) und "Störung" (Ja/Nein, true sobald ein Fehler vorliegt).
Shelly Modell | Hier wird das Modell des Shellies eingetragen. Wird unteranderem dazu genutzt um ggf. Ausnahmen zu behandeln, zum Beispiel bei "Powered by Shelly" Geräten.
Stream-Objekte automatisch anlegen | Nur bei einer Shelly Camera: Legt die Stream-Objekte (RTSP, Hauptstream und zweiter Stream) automatisch an, sobald die IP-Adresse des Geräts bekannt ist.
Stream-Benutzer | Nur bei einer Shelly Camera, nur nötig, wenn am Gerät die Authentifizierung aktiv ist (der Benutzer ist laut Weboberfläche der Kamera "admin").
Stream-Passwort | Das zugehörige Passwort, wird in die Adresse der Stream-Objekte übernommen.
IR-Fernbedienungen | Nur beim Shelly IR Controller Gen4: Liste der Fernbedienungen, die am Controller angelegt sind (ID, Name, Typ, Modell, Anzahl der Tasten). Darunter legt man mit Name, Typ und Modell eine neue Fernbedienung an ("Fernbedienung anlegen") oder löscht die markierte samt allen ihren Tasten ("Ausgewählte Fernbedienung löschen"). Die Tasten lernt man in der Instanz ShellyIRDevice an, die der Konfigurator je Fernbedienung anbietet. Die IR-Schnittstelle ist bei Shelly als Vorschau gekennzeichnet.

## 2. Variablen

Welche Variablen eine Instanz anlegt, hängt von den Komponenten des Geräts ab (Switch, Cover, Eingänge, Messwerte und so weiter). Das Modul liest sie beim Auslesen vom Gerät. Eine Übersicht je Komponente mit Name, Ident, Typ, Einheit und Aktion steht in [Komponenten.md](../Komponenten.md).

* Rollläden mit Lamellen (Raffstore): Ist am Gerät die Lamellensteuerung eingeschaltet, gibt es zusätzlich die Variable "Lamellenposition" (`cover_0_slat_pos`, 0 % geschlossen bis 100 % offen) zum Anzeigen und Setzen. Der Rollladen muss dafür kalibriert sein. Schaltet man die Lamellensteuerung erst später ein, muss man die Komponenten in der Instanz einmal neu auslesen.
* Der Ident einer Variable ist `<Komponente>_<Kanal>_<Feld>`, zum Beispiel `switch_0_output` (Kanal 0 des Switch, Feld `output`).
* In der Liste "Variablen" der Instanz kann man einzelne Variablen abwählen.
* Die Variablen angelernter BLU-Geräte legt das komplette Gerät (z. B. ein BLU Gateway) nicht an, sie gibt es in der Instanz ShellyBLUDevice. Ein BLU TRV (Thermostat) bleibt als Komponente beim Gateway.
* Fast alle Komponenten, die Fehler melden, haben zusätzlich "Fehler" (die Fehlercodes als Text) und "Störung" (Ja/Nein).

Variable | Ident | Typ | Beschreibung
------------ | ------------ | ------------ | ----------------
Erreichbar | `Reachable` | Ja/Nein | Ist das Gerät erreichbar (online/offline).
Ereigniskomponente | `events_0_component` | Text | Komponente des zuletzt gemeldeten Ereignisses, zum Beispiel `input:0`.
Ereignis | `events_0_event` | Text | Zuletzt gemeldetes Ereignis, zum Beispiel `single_push`.

**Adressierbare LEDs (z. B. Shelly Nolu):** Die Auswahl der Effekte und Farbpaletten liest das Modul nach jedem vollständigen Auslesen vom Gerät. Antwortet das Gerät darauf nicht, sind "Effekt" und "Farbpalette" Textfelder. Eigene Effekte aus Skripten erscheinen nach erneutem Auslesen der Komponenten. Die LEDs werden gemeinsam gesteuert, einzelne Module lassen sich nicht getrennt schalten. Die Überblendzeit und die Mikrofonempfindlichkeit setzt man per Skript, zum Beispiel `SHY_callRPCFunction(12345, 'LedStrip.Set', ['id' => 0, 'on' => true, 'transition_duration' => 2]);`. Diese Unterstützung wurde nach der Shelly-Dokumentation gebaut und noch an keinem Gerät geprüft.

## 3. Funktionen

`RequestAction($VariablenID, $Value);`
Mit dieser Funktion können alle Aktionen einer Variable ausgelöst werden.

**Beispiel:**

Variable ID Status 1 = 12345

```php
RequestAction(12345, true);  //Status 1 Einschalten;
RequestAction(12345, false); //Status 1 Ausschalten;
```

`void SHY_callRPCFunction(integer $InstanzID, string $method, array $params);`
Mit dieser Funktion können als RPC Funktionen von den Shellies ausgeführt werden.
Die RPC Funktionen können in der API Beschreibung der Shellies gefunden werden: https://shelly-api-docs.shelly.cloud/gen2/

**Beispiel:**
```php
$params = ['id' => 0, 'on' => true]; //Parameter um den Kanal 0 des Gerätes einzuschalten
SHY_callRPCFunction(integer 12345, string 'Switch.Set', $params);
```

`void SHY_requestComponentsStatus(integer $InstanzID);`
Liest alle Komponenten und Dienste des Geräts mit Status und Konfiguration (`Shelly.GetComponents`, seitenweise), legt die Variablen an und aktualisiert die Werte. Die Funktion wird automatisch beim Anlegen der Instanz, nach Änderungen an der Konfiguration und nach einem Update des Moduls aufgerufen, im Formular gibt es dafür den Button "Komponenten auslesen". Beim Start von IP-Symcon fragt die Instanz nur den aktuellen Status ihrer eigenen Komponenten ab, damit Geräte mit vielen Instanzen nicht überlastet werden. Sie kann auch genutzt werden, um alle Werte manuell abzufragen, z. B. nach Änderungen am Gerät.

Beispiel:
`SHY_requestComponentsStatus(12345);`

`string SHY_CreateCameraStreams(integer $InstanzID);`
Nur bei einer Shelly Camera: Legt die Stream-Objekte an bzw. aktualisiert ihre Adresse (z. B. nach geänderten Zugangsdaten), im Formular der Button "Stream-Objekte aktualisieren". Gibt einen Hinweistext zurück.

### IR-Fernbedienungen (Shelly IR Controller Gen4)
`string SHY_IRAddRemote(integer $InstanzID, string $Name, string $Type, string $Model);`
Legt eine Fernbedienung am Controller an (`IR.AddDevice`). Typ (zum Beispiel `tv`, `ac`, `fan`) und Modell sind optional und dürfen leer sein. Gibt einen Hinweistext zurück, bei Erfolg mit der ID der neuen Fernbedienung. Die Funktion wartet bis zu 5 Sekunden auf die Antwort des Geräts.

`string SHY_IRDeleteRemote(integer $InstanzID, integer $RemoteID);`
Löscht die Fernbedienung mit allen ihren Tasten vom Controller (`IR.DeleteDevice`). Gibt einen Hinweistext zurück.

Die Einstellung "IR Rohdaten empfangen" des IR-Managers (`ir:0`) steht als Variable `ir_0_rawreceive` zur Verfügung: Ist sie an, meldet das Gerät jedes empfangene IR-Signal als Rohdaten.

### KVS (Key-Value-Store des Geräts)
Mit diesen Funktionen kann der persistente Speicher für Schlüssel/Wert-Paare auf dem Shelly gelesen und beschrieben werden (z. B. zum Austausch von Werten mit einem Shelly-Skript). Der Wert ist ein beliebiger JSON-Wert (Text, Zahl, Boolean, Array). Grenzen laut Shelly: Schlüssel höchstens 42 Zeichen, Wert höchstens 253 Zeichen, höchstens 50 Schlüssel. Die Funktionen warten bis zu 5 Sekunden auf die Antwort des Geräts.

`bool SHY_KVSSet(integer $InstanzID, string $Key, mixed $Value);`
Schlüssel anlegen oder ändern. Gibt true zurück, wenn das Gerät den Wert übernommen hat.

`bool SHY_KVSSetIfUnchanged(integer $InstanzID, string $Key, mixed $Value, string $Etag);`
Wie SHY_KVSSet, ändert aber nur, wenn der Eintrag seit dem Lesen nicht anderweitig geändert wurde (`etag` aus SHY_KVSGet).

`string SHY_KVSGet(integer $InstanzID, string $Key);`
Wert als JSON `{"etag": "...", "value": ...}`, leer wenn der Schlüssel nicht existiert oder das Gerät nicht antwortet.

`bool SHY_KVSDelete(integer $InstanzID, string $Key);`
Schlüssel löschen.

`string SHY_KVSList(integer $InstanzID, string $Match);`
Alle zum Muster passenden Schlüssel als JSON `{"keys": {"schluessel": {"etag": "..."}}, "rev": 12}`. `*` steht für beliebig viele Zeichen, `?` für ein Zeichen, ein Komma trennt Muster; `*` liefert alle Schlüssel.

`string SHY_KVSGetMany(integer $InstanzID, string $Match);`
Wie SHY_KVSList, aber mit den Werten: `{"items": {"schluessel": {"etag": "...", "value": ...}}, "rev": 12}`.

**Beispiel:**
```php
SHY_KVSSet(12345, 'sollwert', 21.5);
$antwort = json_decode(SHY_KVSGet(12345, 'sollwert'), true); // ['etag' => '...', 'value' => 21.5]
$alle = json_decode(SHY_KVSGetMany(12345, '*'), true);
SHY_KVSDelete(12345, 'sollwert');
```

## 4. Spenden
Dieses Modul ist für die nicht kommerzielle Nutzung kostenlos, Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal](https://img.shields.io/badge/PayPal-Spenden-00457C?logo=paypal&logoColor=white&style=for-the-badge)](https://www.paypal.com/donate?hosted_button_id=EK4JRP87XLSHW) [![Amazon Wunschzettel](https://img.shields.io/badge/Amazon-Wunschzettel-FF9900?logo=amazon&logoColor=white&style=for-the-badge)](https://www.amazon.de/hz/wishlist/ls/3JVWED9SZMDPK?ref_=wl_share)

## 5. Lizenz

[CC BY-NC-SA 4.0](https://creativecommons.org/licenses/by-nc-sa/4.0/)