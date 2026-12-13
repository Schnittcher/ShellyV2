# Projektkontext

Fachliche und technische Orientierung für das Repository `ShellyV2` (Bibliothek "Shelly Gen2+"). Ergänzt die zentralen Regeln, wiederholt sie aber nicht.

## Zweck und Benutzer

- Projektzweck: Alle Shellies ab Generation 2 (auch BLU-Geräte über BLU-Gateways) per MQTT und RPC in Symcon einbinden. Variablen, Aktionen und Geräte-Erkennung entstehen aus dem, was das Gerät selbst meldet (`Shelly.GetComponents`).
- Hauptnutzer: Privatanwender und Installateure, die Shellies über den Symcon MQTT Server oder Client betreiben.
- Nicht im Umfang: Shelly Gen1, der Cloud-Zugang der Geräte.

## Unterstützte Plattform

- Symcon: 8.1 oder neuer (`compatibility` in `library.json`), Basisklasse `IPSModuleStrict`.
- Zusätzliche Geräte: Shelly Gen2, Gen3 und Gen4, Shelly BLU über ein BLU-Gateway.

## Einstiegspunkte

| Bereich | Datei oder Verzeichnis | Bedeutung |
| --- | --- | --- |
| Bibliothek | `library.json` | Name, Version, GUID `{4485FA60-6BBA-7775-7824-9716B7308F49}` |
| Basisklasse | `libs/ShellyModuleBase.php` | Abrufe, Variablenliste, Aktionen, gemeinsame Logik aller Instanzen |
| Komponenten | `libs/components.php` | Definitionen der Variablen je Komponente (Typ, Name, Darstellung, Aktion) |
| BLU (BTHome) | `libs/BTHomeObjects.php`, `libs/BTHomeModels.php` | Sensoren, Tasten, Modelltabelle der BLU-Geräte |
| Adressierbare LEDs | `libs/ShellyLedStrip.php` | Effekte und Farbpaletten der Komponente `ledstrip` (z. B. Shelly Nolu) vom Gerät holen und als Auswahl anbieten |
| Modelle | `libs/ShellyModels.php` | Modellcode zu Gerätename (nur Anzeige im Konfigurator) |
| Instanzen | `ShellyDevice/`, `ShellyComponent/`, `ShellyBLUDevice/`, `ShellyIRDevice/`, `ShellyXT1Device/` | Gerät, Komponente, BLU-Gerät an mehreren Gateways, IR-Fernbedienung (Shelly IR Controller Gen4), XT1-Geräte |
| IR Controller | `ShellyIRDevice/`, `libs/IRManager.php`, `libs/ShellyRPCWait.php` | Fernbedienungen anlegen/löschen (Formular von ShellyDevice), Tasten anlernen und senden (eigenständige Instanz), RPC mit Warten auf die Antwort |
| Konfigurator | `ShellyConfigurator/` | Findet Geräte über `announce`, legt Instanzen an |
| Qualität | `.style/` | StylePHP und php-cs-fixer, lokal `symcon-check --strict` |

## Architektur und Datenfluss

Das Modul hängt am Symcon MQTT Server oder Client. Eine Instanz kennt ein Topic (`<Topic>/rpc` für Anfragen, `<Topic>/events/rpc` für Meldungen). Die Variablen entstehen aus `Shelly.GetComponents` und der Auswahl in der Liste "Variablen". Beim Start liest eine Instanz nur den Status ihrer Komponenten (`keys`, versetzt), ein vollständiger Abruf läuft bei neuer Instanz, geänderter Konfiguration oder neuer Version. BLU-Geräte werden über die MAC-Adresse aus mehreren Gateways zu einer Instanz zusammengeführt (Idents des Geräts ohne Nummer (`bthomedevice_<Feld>`, über den Hook `identFromPath()`)).

## Öffentliche und persistente Verträge

- Properties: `MQTTTopic`, `VariableList`, bei Komponenten `Component` und `Channel`, bei BLU `BLUAddress` und `AdditionalGateways`.
- Variablen und Idents: `<komponente>_<Kanal>_<feld>` (zum Beispiel `switch_0_output`), BLU-Gerät in der Instanz ShellyBLUDevice `bthomedevice_<Feld>` (seit 1.1.11 ohne Nummer, vorher `bthomedevice_<N>_<Feld>`, `ApplyChanges()` stellt bestehende Variablen per `IPS_SetIdent` um) und `bthomesensor_<Objekt*100+Index>_value`. Idents dürfen sich nicht ändern, sonst gehen Archive und Skripte verloren.
- IR Controller: Properties `MQTTTopic`, `IRDeviceID` (200 bis 299), `CodeVariables` (`buttons`/`selection`), Idents `ircode_<UID ohne Bindestriche>` (ohne UID `ircode_n<ID>`), `SendCode`, `Learning`, `LastCode`; die Nummern 200 bis 299 werden am Gerät wiederverwendet, deshalb die UID im Ident. `ir:0` hat die Variable `ir_0_rawreceive` (Config `raw_receive`).
- Öffentliche Methoden: `SHY_callRPCFunction`, `SHY_requestComponentsStatus`, `SHY_KVS…`, `SHY_IRAddRemote`, `SHY_IRDeleteRemote` (ShellyDevice), `SHY_IREmit…`, `SHY_IRLearnCode`, `SHY_IRDeleteCode`, `SHY_IRRead` (ShellyIRDevice), `SHY_checkFirmware`, `SHY_updateFirmware`, `SHY_openUpdatePopup`, `SHY_refreshMdnsList`, `SHY_loadMdnsDetails` (Timer), `SHY_openDeviceSettings`, `SHY_saveDeviceSettings`, `SHY_useInstanceName`, `SHY_copyInstanceNames`, `SHY_copyDeviceNames`, `SHY_rebootDevice`, `SHY_getChannelForm` (ShellyConfigurator).
- Datenformate und Caches: Attribut `LedStripLists` (Effekte und Paletten je `ledstrip`-Kanal), Attribute `ReadState` und `BluState` (gemerkter Stand für den schnellen Start), im Konfigurator `FirmwareStatus` (letzte Update-Suche, IP-Adressen) und `FirmwareUpdates` (laufende Updates), Buffer (flüchtig, nach einem Neustart leer).
- Migrationen: Eine neue Bibliotheksversion löst einmal einen vollständigen Abruf aus. ShellyBLUDevice stellt in `ApplyChanges()` die früheren Idents `bthomedevice_<N>_<Feld>` auf `bthomedevice_<Feld>` um (`migrateDeviceIdents()`, wiederholbar), gespeicherte Listenzeilen werden beim Lesen abgebildet (`normalizeSavedIdent()`).

## Prüfung und Veröffentlichung

- Lokale Prüfungen: `symcon-check --strict` im Modulordner. Die Meldungen zu `tools/` und `.claude/settings.local.json` betreffen lokale, nicht eingecheckte Dateien.
- Notwendige Praxistests: `symcon-dev` mit simulierten Geräten (kleine Node-Skripte als MQTT-Client) und mit echten Geräten am Dev-MQTT-Server.
- Branch-Besonderheiten: Keine, Entwicklung auf Feature-Branches, Merge lokal nach `main`.
- Forum-Thread: https://community.symcon.de/t/modul-shelly-gen2/140756
- Store-Bundle-ID: `schnittcher.info.ips.shellyv2`
- Webseite: veröffentlicht (Seite `shellyv2`, https://deinsmarthome.info/module/shellyv2/)

## Bekannte Risiken und offene Fragen

- Adressierbare LEDs (`ledstrip`, Shelly Nolu): nach der Dokumentation gebaut, mit Simulator geprüft. Am echten Gerät zu prüfen: Antwort von `LedStrip.ListAllEffects`/`ListAllPalettes` (Seiten, `total`), Fehlercodes, ob `NotifyStatus` `rgb`/`bg_rgb` als Liste meldet, Format von `temperature`.
- Shelly IR Controller Gen4: Die IR-API (`ir`, `irdevice`, `ircode`) ist bei Shelly als Vorschau gekennzeichnet und wurde nur nach der Dokumentation gebaut. Am echten Gerät zu prüfen: Ausgabe von `Shelly.GetComponents` (Config `device_id`, Status `uid`), ob die Ereignisse `code_learned`/`learning_timeout` und die Statusänderungen per MQTT ankommen (sonst reicht die Statusabfrage während des Anlernens), Fehlermeldungen bei doppeltem Namen, Wiederverwendung der Nummern.

## Pflege

Aktualisieren, wenn sich Einstiegspunkte, Datenfluss, öffentliche Verträge oder Abhängigkeiten wesentlich ändern.
