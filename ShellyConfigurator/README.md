# ShellyConfigurator
Dieses Modul findet alle Shelly Gen2+ Geräte per MQTT und kann diese als komplettes Gerät oder einzelne Komponenten anlegen. Außerdem zeigt es den Firmware-Stand der Geräte, startet Updates und ändert Einstellungen der Geräte.

## Inhaltsverzeichnis
- [ShellyConfigurator](#shellyconfigurator)
  - [Inhaltsverzeichnis](#inhaltsverzeichnis)
  - [1. Konfiguration](#1-konfiguration)
  - [2. Hinweise](#2-hinweise)
  - [3. Spenden](#3-spenden)
  - [4. Lizenz](#4-lizenz)

## 1. Konfiguration

Das Formular hat oben die Geräteliste, darunter die aufklappbaren Bereiche "Firmware & Einstellungen" und "MQTT-Einstellungen setzen".

### Geräteliste

Feld | Beschreibung
------------ | ----------------
Shelly Konfigurator (Tabelle) | Die gefundenen Shellies mit MQTT Topic, Instanzname, Gerätetyp, IP-Adresse, App und Firmware. Hier werden die Instanzen angelegt, als komplettes Gerät oder als einzelne Komponenten. Die Spalte "Name" lässt sich einblenden.

### Firmware & Einstellungen

Feld | Beschreibung
------------ | ----------------
Nach Updates suchen | Fragt jedes gefundene Gerät nach verfügbaren Updates (das Gerät braucht dafür Zugang zum Internet).
Liste | Je Gerät: Gerätename (am Gerät vergeben), Instanzname (falls eine Instanz angelegt ist), IP-Adresse, Gerätetyp, installierte Version, verfügbare Stable- und Beta-Version und Status. IP-Adresse und verfügbare Versionen erscheinen nach der Suche, "–" heißt, dass es keine neuere Version gibt.
Aktion (Spalte) | "Update" öffnet ein Popup, in dem man Stable oder Beta wählt (nur vorhandene Versionen) und das Update installiert.
Auswahl (Spalte) | Markiert Geräte für die drei Buttons unter der Liste.
Einstellungen (Spalte) | "Öffnen" zeigt das Popup mit den Einstellungen des Geräts, siehe unten.
Ausgewählte aktualisieren | Dasselbe Popup für alle angehakten Geräte. Geräte ohne Version des gewählten Kanals werden übersprungen.
Instanznamen auf ausgewählte Geräte übertragen | Setzt bei allen angehakten Geräten den Namen der Geräte-Instanz als Gerätenamen.
Gerätenamen auf ausgewählte Instanzen übertragen | Benennt bei allen angehakten Geräten die Geräte-Instanz nach dem Gerätenamen (nach Rückfrage). Komponenten-Instanzen bleiben unverändert.
Fortschrittsbalken | Je laufendem Update ein Balken unter der Liste: Fortschritt, Neustart, fertig oder Fehler. Er erscheint nur für Updates, die hier gestartet wurden.

### Popup "Einstellungen"

Das Popup liest beim Öffnen den Stand vom Gerät. Was das Gerät nicht kennt, wird ausgeblendet. "Speichern" schreibt nur Geändertes.

Feld | Beschreibung
------------ | ----------------
Zustand (oben) | WLAN-Signal, Laufzeit, Gerätetemperatur und "Neustart nötig", nur zur Anzeige.
Gerätename | Name des Geräts. "Instanznamen übernehmen" trägt den Namen der Geräte-Instanz ein.
Eco-Modus, Im Netzwerk sichtbar (mDNS), Shelly Cloud | Allgemeine Einstellungen des Geräts.
Bluetooth (BLU), Matter, Zigbee, KNX, Modbus | Funktionen ein- oder ausschalten. Ohne Bluetooth empfängt das Gerät keine BLU-Geräte.
Kanalnamen (Liste) | Alle Kanäle mit Namen und zugehöriger Komponenten-Instanz. Der Stift öffnet je Kanal den Namen und, soweit vorhanden, Zustand nach Stromausfall, Verhalten des Eingangs, automatisches Ein- und Ausschalten, Leistungsgrenze, Überblendzeit, Mindesthelligkeit, Fahrzeiten und Typ des Eingangs. Bereits angelegte Instanzen und Variablen werden nicht umbenannt.
Automatisches Firmware-Update | Aus, Stable oder Beta. Das Modul legt dafür einen Zeitplan auf dem Gerät an (täglich um 3 Uhr), andere Zeitpläne bleiben unverändert.
LEDs des Plugs | Anzeige der LEDs bei den Plugs.
Zeitzone, Breitengrad, Längengrad | Standort des Geräts, wichtig für Zeitpläne nach Sonnenauf- und -untergang.
Weboberfläche öffnen, Neu starten | Öffnet die Weboberfläche des Geräts bzw. startet es neu.

WLAN, MQTT und Passwort stehen im Popup bewusst nicht: Ein Fehler dort macht das Gerät unerreichbar.

### MQTT-Einstellungen setzen (experimentell)

Feld | Beschreibung
------------ | ----------------
Erneut suchen | Sucht die Geräte neu per mDNS.
Liste | Die im Netzwerk per mDNS gefundenen Shellies. IP-Adresse, App, Firmware und Generation werden nach dem Öffnen nach und nach eingetragen (etwa 1 Sekunde je Gerät). Hier wird das Gerät ausgewählt, dessen MQTT-Einstellungen geändert werden sollen.
Broker | Adresse des MQTT Servers, die in das Gerät geschrieben wird.
Port | Port des MQTT Servers.
MQTT Benutzername | Benutzername für den MQTT Server.
MQTT Passwort | Passwort für den MQTT Server.
Speichern | Schreibt die MQTT-Einstellungen in das ausgewählte Gerät und aktiviert MQTT. Das Gerät startet dabei bei Bedarf neu.

## 2. Hinweise

Der Konfigurator findet alle Shellies im Netzwerk, die per MQTT auf das Topic `/announce` reagieren. Sie können als komplettes Gerät oder als einzelne Komponenten angelegt werden.

**Rot markierte Zeilen** sind vorhandene Instanzen am selben MQTT Server oder Client, deren Gerät gerade nicht gefunden wurde (oder die doppelt angelegt sind). Bei schlafenden Batteriegeräten ist das normal. Eine vorhandene Komponenten-Instanz eines BLU-Geräts steht weiterhin bei ihrem Gateway.

**Batteriebetriebene Geräte** schlafen die meiste Zeit und werden deshalb oft nicht gefunden. Sie müssen dann von Hand angelegt werden: eine Instanz "ShellyDevice" hinzufügen und das MQTT-Topic des Geräts sowie das Modell eintragen. Dieser Hinweis steht auch im Konfigurator unter der Tabelle.

**Shelly BLU-Geräte** stehen in einer eigenen Gruppe "BLU-Geräte", mit einer Zeile je MAC-Adresse. Die Zeile zeigt die MAC-Adresse (und die Gateways, an denen das Gerät angelernt ist), der Gerätetyp steht in der Spalte "Device Type". Beim Anlegen entsteht eine Instanz ShellyBLUDevice mit allen diesen Gateways; der Instanzname bekommt den Gerätetyp vor die MAC-Adresse (z. B. "Shelly BLU Button Tough 1 ZB - aa:bb:cc:dd:ee:ff"). BLU TRVs (Thermostate) hängen an genau einem Gateway und stehen deshalb bei diesem Gateway als einzelne Komponenten.

**IR-Fernbedienungen** des Shelly IR Controller Gen4 stehen unter ihrem Controller, mit einer Zeile je Fernbedienung (`irdevice:<ID>` mit Name). Beim Anlegen entsteht eine Instanz ShellyIRDevice. Die einzelnen Tasten bekommen keine eigene Zeile, sie gehören zur Instanz der Fernbedienung.

**Firmware und Einstellungen:** Beim Start eines Updates wählt man Stable oder Beta. Das Gerät startet beim Update neu. Schlafende Batteriegeräte antworten nicht, für BLU-Geräte gibt es diesen Weg nicht. Die Liste kennt nur Geräte, die sich in den letzten 24 Stunden gemeldet haben.

Für Skripte (`<ID>` ist die Instanz des Konfigurators):

Funktion | Beschreibung
------------ | ----------------
`SHY_checkFirmware(<ID>);` | Sucht nach Updates.
`SHY_updateFirmware(<ID>, '["shellyplus1pm-aabbccddeeff"]', 'stable');` | Startet das Update (`stable` oder `beta`) für die genannten MQTT-Topics, für die bei der letzten Suche eine solche Version gefunden wurde.

## 3. Spenden
Dieses Modul ist für die nicht kommerzielle Nutzung kostenlos, Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal](https://img.shields.io/badge/PayPal-Spenden-00457C?logo=paypal&logoColor=white&style=for-the-badge)](https://www.paypal.com/donate?hosted_button_id=EK4JRP87XLSHW) [![Amazon Wunschzettel](https://img.shields.io/badge/Amazon-Wunschzettel-FF9900?logo=amazon&logoColor=white&style=for-the-badge)](https://www.amazon.de/hz/wishlist/ls/3JVWED9SZMDPK?ref_=wl_share)

## 4. Lizenz

[CC BY-NC-SA 4.0](https://creativecommons.org/licenses/by-nc-sa/4.0/)