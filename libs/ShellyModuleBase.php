<?php

declare(strict_types=1);

require_once __DIR__ . '/MQTTHelper.php';
require_once __DIR__ . '/DebugHelperStrict.php';
require_once __DIR__ . '/components.php';
require_once __DIR__ . '/ComponentDefinitionHelper.php';
require_once __DIR__ . '/CameraStream.php';
require_once __DIR__ . '/BTHomeObjects.php';
require_once __DIR__ . '/ShellyKVS.php';
require_once __DIR__ . '/ShellyRPCWait.php';
require_once __DIR__ . '/IRManager.php';
require_once __DIR__ . '/ShellyLedStrip.php';

class ShellyModuleBase extends IPSModuleStrict
{
    use MQTTHelper;
    use StrictDebugHelper;
    use Components;
    use ComponentDefinitionHelper;
    use CameraStream;
    use BTHomeObjects;
    use ShellyKVS;
    use ShellyRPCWait;
    use IRManager;
    use ShellyLedStrip;

    // IDEE / TODO - Presets-Zuordnungstabelle für ALLE
    // Komponenten (noch NICHT umgesetzt, kein akuter Bedarf,
    // nur damit die Idee nicht verloren geht):
    // getDynamicComponentMetadata() unten liefert pro
    // Instanz schon Name/Optionen/Min-Max/Access direkt vom
    // Gerät - aber nur für Felder, die der Shelly selbst
    // kennt UND nur für die dynamischen Typen. Für rein
    // Symcon-seitige Darstellung (z.B. ein Icon) oder Werte,
    // die der Shelly nicht/nicht konsistent mitliefert (z.B.
    // unterschiedliche Kelvin-Bereiche bei CCT-Lampen je nach
    // Modell), könnte man zusätzlich eine GLOBALE
    // Presets-Tabelle bauen, keyed auf ModelID + Komponenten-
    // Typ (Bevorzugte Variante, siehe Chat) - ähnlich wie
    // XMODServices.php es für LinkedGo/BLU-Geräte schon
    // macht, nur eben als Ergänzung zu components.php statt
    // Ersatz. components.php selbst eignet sich dafür NICHT
    // (global, kennt keine Geräte-/Instanz-Zugehörigkeit,
    // würde bei unterschiedlicher Nutzung z.B. von
    // boolean:200 auf verschiedenen Geräten kollidieren).
    // WICHTIG: Bewusst generisch für JEDEN Komponententyp
    // bauen (auch cover/light, nicht nur number/CCT) - auch
    // wenn z.B. cover.current_pos (0-100%) ein fester
    // Shelly-Protokollwert ist und aktuell KEIN konkreter
    // Bedarf für eine Override dort besteht, soll der
    // Mechanismus nicht künstlich auf bestimmte Typen
    // beschränkt sein, falls doch mal ein Sonderfall auftaucht.
    // Fallback für Fälle außerhalb der Presets-Tabelle:
    // manuelles Override-Feld in der VariableList-Property
    // (schon heute pro Instanz/pro Variable, siehe
    // Selected/Zeroing).

    // Dynamisch angelegte Komponenten
    // Liefert den vom Nutzer auf dem Gerät hinterlegten
    // Konfigurations-Eintrag (u.a. "name", bei Enum
    // "options") für z.B. component='boolean', channel=200
    // -> sucht "boolean:200" in 'componentConfigs' (volle
    // Config je Komponente aus Shelly.GetComponents, siehe
    // getComponentConfigs()). Liefert null, falls
    // (noch) keine Metadaten vorliegen oder der Eintrag
    // nicht existiert.
    // Nur diese Basis-Typen werden per Shelly.GetComponents auf Name/Optionen/Min-Max/Access
    // geprüft - Boolean/Number/Enum/Text (Shelly "User-defined components") und presencezone
    // (physischer Sensor, aber ebenfalls nur über Shelly.GetComponents mit "name" pro Zone
    // auffindbar, z.B. "Room"/"test"). WICHTIG: Ohne diese Einschränkung würde z.B. bei "pm1:0"
    // (mehrere Unterwerte wie freq, aenergy.total, ...) der vom Nutzer vergebene Kanalname
    // fälschlich auf ALLE Unterwerte dieses Kanals übertragen, da Shelly.GetComponents für jede
    // Komponente einen "name" liefert.
    private static $dynamicComponentTypes = ['boolean', 'number', 'enum', 'text', 'presencezone', 'camerazone'];

    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
        //Der übergeordnete MQTT-Server/-Client wird bei IPSModuleStrict automatisch über die Kompatibilität
        //(parentRequirements in der module.json) von der Verwaltungskonsole verbunden - ConnectParent() gibt
        //es dort nicht mehr.
        $this->RegisterPropertyString('MQTTTopic', '');
        $this->RegisterPropertyBoolean('DebugMissingIdents', false);
        //Kanalname vor den Variablennamen auch bei nur einem Kanal (siehe useChannelNamePrefix()). Beim Ändern benennt
        //registerComponentVariables() vorhandene Variablen um, das Formular weist mit einem Hinweis darauf hin.
        $this->RegisterPropertyBoolean('AddChannelName', false);
        //Stand der Einstellung ('0'/'1'), mit dem die Variablennamen zuletzt angelegt bzw. umbenannt wurden. Leer = noch unbekannt
        //(neue Instanz oder Update): dann wird nichts umbenannt. Ändert der Nutzer die Einstellung, benennt der nächste vollständige
        //Abruf die Variablen um (siehe registerComponentVariables()).
        $this->RegisterAttributeString('ChannelNameApplied', '');
        //Ergebnis des letzten Abrufs, ob die Einstellung "Kanalname" bei diesem Gerät etwas ändert ('1'/'0', leer = unbekannt): Damit
        //ist die Checkbox im Formular auch nach einem Neustart von Symcon richtig ausgegraut.
        $this->RegisterAttributeString('ChannelNameRelevant', '');
        //Zeilen der Liste "Variablen" vom letzten vollständigen Abruf, als Rückfall für das Formular nach einem Neustart (siehe variableListValues()).
        $this->RegisterAttributeString('VariableListCache', '[]');
        //Fernbedienungen am IR Controller (siehe libs/IRManager.php), als Rückfall für die Liste im Formular nach einem Neustart.
        $this->RegisterAttributeString('IRRemotes', '[]');
        //Effekte und Farbpaletten der adressierbaren LEDs (siehe libs/ShellyLedStrip.php).
        $this->RegisterAttributeString('LedStripLists', '{}');
        $this->RegisterPropertyString('VariableList', '{}');
        $this->registerCameraStreamProperties();
        //Stand des letzten vollständigen Abrufs (Version, Konfiguration, Komponentenschlüssel): Damit muss die Instanz beim Start von
        //Symcon nicht mehr alles vom Gerät lesen, siehe planStartRead(). Der Timer verteilt die Abrufe der Instanzen zeitlich.
        $this->RegisterAttributeString('ReadState', '{}');
        $this->RegisterTimer('StartRead', 0, 'SHY_StartRead($_IPS["TARGET"]);');

        $this->RegisterVariableBoolean('Reachable', $this->Translate('Reachable'), [
            'PRESENTATION'    => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'OPTIONS'         => json_encode(
                [
                    [
                        'Value'              => true,
                        'Caption'            => 'Online',
                        'IconActive'         => true,
                        'IconValue'          => 'Information',
                        'ColorActive'        => true,
                        'ColorValue'         => 65280,
                        'ContentColorActive' => false,
                        'ContentColorValue'  => -1
                    ],
                    [
                        'Value'              => false,
                        'Caption'            => 'Offline',
                        'IconActive'         => true,
                        'IconValue'          => 'Information',
                        'ColorActive'        => true,
                        'ColorValue'         => 16711680,
                        'ContentColorActive' => false,
                        'ContentColorValue'  => -1
                    ],
                ]
            )
        ], 99);
    }

    public function Destroy(): void
    {
        //Never delete this line!
        parent::Destroy();
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        //Never delete this line!
        $MQTTTopic = $this->ReadPropertyString('MQTTTopic');
        $this->SetReceiveDataFilter('.*' . $MQTTTopic . '.*');
        //Die Komponenten fragen die Instanz-Module (ShellyDevice/ShellyComponent) in ihrem
        //ApplyChanges() per requestComponentsStatus() ab - aber nur, wenn dann schon ein Parent
        //aktiv ist. Beim Anlegen einer Instanz (z.B. über den Configurator) ist das nicht der Fall:
        //der Parent wird erst NACH dem ersten ApplyChanges() verbunden. Deshalb zusätzlich auf das
        //Verbinden reagieren (siehe MessageSink()).
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        parent::MessageSink($TimeStamp, $SenderID, $Message, $Data);
        if ($Message == FM_CONNECT && $SenderID == $this->InstanceID) {
            $this->planStartRead();
        }
    }

    //Öffentlicher Einstiegspunkt des Timers "StartRead" (siehe scheduleStartRead()).
    public function StartRead(): void
    {
        $this->SetTimerInterval('StartRead', 0);
        if (!$this->HasActiveParent()) {
            return;
        }
        if ($this->GetBuffer('startReadKind') === 'light') {
            $this->requestKeysStatus(0);
        } else {
            $this->requestComponentsStatus();
        }
    }

    //Öffentlicher Einstiegspunkt für den Timer: nächste Seite des Status-Abrufs (entkoppelt von ReceiveData(), siehe
    //RunNextComponentsPageAsync()).
    public function RunNextKeysPageAsync(): void
    {
        $this->requestKeysStatus((int) $this->GetBuffer('keysNextOffset'));
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        //Um den originalen Ident zu behalten, zum Beispiel für actionWithExtraVariable
        $originalIdent = $Ident;
        $Ident = preg_replace('/_?ExtraAction/', '', $Ident);

        $IdentKeyPath = $this->convertIdentToKeyPath($Ident);
        $tmpComponents = $this->getValueByKeyPath($IdentKeyPath[0]);

        if (strpos($originalIdent, 'ExtraAction') !== false) {
            if (array_key_exists('actionWithExtraVariable', $tmpComponents)) {
                $tmpComponents = $tmpComponents['actionWithExtraVariable'];
            }
        }

        if (array_key_exists('list', $tmpComponents['action'])) {
            $tmpComponents['action']['method'] = $tmpComponents['action']['method'] . $Value;
        }

        // 1. Hole alle Keys als Array
        $keys = array_keys($tmpComponents['action']['params']);
        //Aktionen ohne Parameter (z.B. DALI.StartScan, 'params' => []) bekommen auch keine Kanalnummer.
        if (count($keys) > 0) {
            $tmpComponents['action']['params'][$keys[0]] = $IdentKeyPath[1];
        }

        //Werte aus der Geräte-Config (Definition mit 'configPath', z.B. Kamera rtsp.enable): per SetConfig mit
        //verschachtelter Config setzen und danach neu einlesen, damit die Variable den Gerätewert zeigt.
        if (isset($tmpComponents['configPath'])) {
            $config = [];
            $reference = &$config;
            foreach (explode('.', $tmpComponents['configPath']) as $part) {
                $reference[$part] = [];
                $reference = &$reference[$part];
            }
            $reference = $Value;
            unset($reference);
            //'noId': Methoden ohne Parameter "id" (z.B. IR.SetConfig des IR-Managers ir:0).
            $setParams = ['config' => $config];
            if (empty($tmpComponents['noId'])) {
                $setParams = ['id' => (int) $IdentKeyPath[1], 'config' => $config];
            }
            $this->callRPCFunction($tmpComponents['action']['method'], $setParams);
            $this->requestComponentsStatus();
            return;
        }

        //Bei 'list'-Aktionen steckt der Wert schon im Methodennamen (z.B. "Cury.Boost") - weitere feste
        //Parameter (z.B. "slot") dürfen dann nicht mit dem Wert überschrieben werden.
        if (count($keys) > 1 && !array_key_exists('list', $tmpComponents['action'])) {
            //Ausnahme für BLUTRV - viel mehr Parameter beim RPC Aufruf
            if ($IdentKeyPath[0] == 'blutrv.target_C') {
                $tmpComponents['action']['params']['params']['target_C'] = $Value;
            } elseif ($IdentKeyPath[0] == 'blutrv.pos') {
                $tmpComponents['action']['params']['params']['pos'] = $Value;
            } elseif ($IdentKeyPath[0] == 'blutrv.ext_C') {
                $tmpComponents['action']['params']['params']['t_C'] = $Value;
            } else {
                $tmpComponents['action']['params'][$keys[1]] = $Value;
                //Farbwerte (rgb/rgbw/rgbcct): Die Variable enthält laut Symcon-Doku {"r":..,"g":..,"b":..}
                //(Reihenfolge der Schlüssel nicht garantiert), Shelly erwartet [r,g,b].
                if (($tmpComponents['presentation']['PRESENTATION'] ?? null) == VARIABLE_PRESENTATION_COLOR) {
                    $rgb = json_decode((string) $Value, true);
                    if (is_array($rgb)) {
                        $tmpComponents['action']['params'][$keys[1]] = [$rgb['r'], $rgb['g'], $rgb['b']];
                    }
                }
            }
        }
        $this->callRPCFunction($tmpComponents['action']['method'], $tmpComponents['action']['params']);
        //Zieltemperatur und externe Temperatur des Thermostats kommen aus den BTHome-Sensoren (siehe feedTrvTemperatures()), die erst mit dem
        //nächsten Paket (bis zu 8 Sekunden) den neuen Wert zeigen: Den gesetzten Wert sofort anzeigen.
        if (in_array($IdentKeyPath[0], ['blutrv.target_C', 'blutrv.ext_C'], true) && isset($this->trvSensorFedIdents()[$Ident]) && is_numeric($Value)) {
            $this->SetValue($Ident, (float) $Value);
            $pending = json_decode($this->GetBuffer('trvPending'), true);
            $pending = is_array($pending) ? $pending : [];
            $pending[$Ident] = ['value' => (float) $Value, 'until' => time() + 30];
            $this->SetBuffer('trvPending', json_encode($pending));
        }
    }

    public function ReceiveData(string $JSONString): string
    {
        $Buffer = json_decode($JSONString, true);
        $this->SendDebug('JSON', $Buffer, 0);

        //Antwort auf eine KVS-Anfrage (siehe libs/ShellyKVS.php): für die wartende Funktion ablegen.
        if (isset($Buffer['Topic']) && $this->storeKVSResponse((string) $Buffer['Topic'], $this->decodeMQTTPayload($Buffer))) {
            return '';
        }
        //Antwort auf einen RPC-Aufruf, der wartet (siehe libs/ShellyRPCWait.php, z.B. IR-Fernbedienung anlegen).
        if (isset($Buffer['Topic']) && $this->storeRPCResponse((string) $Buffer['Topic'], $this->decodeMQTTPayload($Buffer))) {
            return '';
        }
        //IPSModuleStrict: "Payload" ist HEX-kodiert (siehe MQTTHelper::decodeMQTTPayload()).
        $Payload = json_decode($this->decodeMQTTPayload($Buffer), true);
        //Außer beim "online"-Topic (true/false) erwarten alle Zweige ein JSON-Objekt.
        if (!is_array($Payload) && ($Buffer['Topic'] ?? '') !== $this->ReadPropertyString('MQTTTopic') . '/online') {
            return '';
        }
        if (array_key_exists('Topic', $Buffer)) {
            //Genau das Topic dieser Instanz: Der Empfangsfilter ist nur ein Teilstring-Vergleich, "shelly_a" bekäme sonst auch die
            //Meldungen von "shelly_a_b".
            if ($Buffer['Topic'] === $this->ReadPropertyString('MQTTTopic') . '/online') {
                $this->SetValue('Reachable', $Payload);
                if (!$Payload) {
                    $this->zeroingValues();
                }
                //Verbindet sich das Gerät (wieder), den Status nachholen (nur beim Wechsel von offline/unbekannt auf online).
                $wasOnline = $this->GetBuffer('deviceOnline') === '1';
                $this->SetBuffer('deviceOnline', $Payload ? '1' : '0');
                if ($Payload && !$wasOnline) {
                    $this->planReadOnOnline();
                }
            }

            //Antwort auf requestComponentsStatus() (Shelly.GetComponents mit "include":["status","config"]).
            //Das Ergebnis enthält ALLE Komponenten (physische, BLU TRVs, dynamische Boolean/Number/Enum/
            //Text/presencezone, Add-on-Sensoren) mit Status UND Config - eine zweite Abfrage ist nicht
            //nötig. Alle Seiten werden gesammelt und erst danach in einem Rutsch verarbeitet. Folgeseiten
            //werden über RegisterOnceTimer() entkoppelt angefragt: SendDataToParent() direkt aus
            //ReceiveData() heraus hat live mehrfach den Produktiv-Broker/Symcon lahmgelegt (siehe
            //RunNextComponentsPageAsync()).
            if (fnmatch($this->ReadPropertyString('MQTTTopic') . '/getComponents/' . $this->InstanceID . '/rpc', $Buffer['Topic'])) {
                //Seiten ohne laufenden Abruf (verspätete Reste eines früheren Abrufs) verwerfen.
                if ((float) $this->GetBuffer('componentsRunStarted') <= 0) {
                    return '';
                }
                if (array_key_exists('result', $Payload) && array_key_exists('components', $Payload['result'])) {
                    $statusAccumulated = json_decode($this->GetBuffer('componentsPageAccumulator'), true) ?: [];
                    $statusAccumulated = array_merge($statusAccumulated, $Payload['result']['components']);
                    $this->SetBuffer('componentsPageAccumulator', json_encode($statusAccumulated));

                    $statusOffset = $Payload['result']['offset'] ?? 0;
                    $statusTotal = $Payload['result']['total'] ?? count($statusAccumulated);
                    $statusReceivedSoFar = $statusOffset + count($Payload['result']['components']);

                    $statusPageCount = (int) ($this->GetBuffer('componentsPageCount') ?: '0') + 1;
                    $this->SetBuffer('componentsPageCount', (string) $statusPageCount);
                    $statusMaxPages = 30;

                    if ($statusReceivedSoFar < $statusTotal && count($Payload['result']['components']) > 0 && $statusPageCount < $statusMaxPages) {
                        //WICHTIG: SendDataToParent() darf nicht direkt aus ReceiveData() heraus
                        //aufgerufen werden (siehe Kommentar bei requestComponentsPage()) - über
                        //RegisterOnceTimer() entkoppeln.
                        $this->SetBuffer('componentsNextPageOffset', (string) $statusReceivedSoFar);
                        $this->RegisterOnceTimer('GetComponentsNextPage', 'SHY_RunNextComponentsPageAsync($_IPS["TARGET"]);');
                    } else {
                        if ($statusPageCount >= $statusMaxPages) {
                            $this->SendDebug('getComponents', 'Abbruch: Sicherheitslimit von ' . $statusMaxPages . ' Seiten erreicht (offset/total vom Gerät evtl. inkonsistent).', 0);
                        }
                        $this->SetBuffer('componentsPageAccumulator', json_encode([]));
                        $this->SetBuffer('componentsPageCount', '0');
                        $this->SetBuffer('componentsRunStarted', '0');

                        $this->applyComponentsResult($statusAccumulated);
                    }
                }
            }
            //Antwort auf den Status-Abruf beim Start (siehe planStartRead()/requestKeysStatus()).
            if (fnmatch($this->ReadPropertyString('MQTTTopic') . '/getKeysStatus/' . $this->InstanceID . '/rpc', $Buffer['Topic'])) {
                $this->handleKeysStatusPage($Payload);
            }
            //Antwort auf LedStrip.ListAllEffects/ListAllPalettes (siehe libs/ShellyLedStrip.php).
            $this->handleLedStripList((string) $Buffer['Topic'], is_array($Payload) ? $Payload : []);
            //Antwort auf die Status-Abfrage eines BLU-Geräts nach einem Tastendruck (siehe scheduleBTHomeRefresh()).
            if (fnmatch($this->ReadPropertyString('MQTTTopic') . '/getBTHomeStatus/' . $this->InstanceID . '/rpc', $Buffer['Topic'])) {
                $statusParams = $this->bthomeStatusParams($Payload);
                if (count($statusParams) > 0) {
                    $this->parsePayloadIntoVariables($statusParams);
                }
            }
            //Antwort auf BTHome.GetObjectInfos (Name/Typ/Einheit der Sensor-Objekte, siehe RequestBTHomeObjectInfos()):
            //Variablen mit den echten Angaben neu anlegen bzw. aktualisieren.
            if (fnmatch($this->ReadPropertyString('MQTTTopic') . '/getObjectInfos/' . $this->InstanceID . '/rpc', $Buffer['Topic'])) {
                if ($this->storeBTHomeObjectInfos($Payload)) {
                    //Die Variablen sind meist schon mit Rückfall-Namen angelegt - umbenennen, sofern der Nutzer den
                    //Namen nicht selbst geändert hat (MaintainVariable() setzt den Namen nur beim Anlegen).
                    $this->syncBTHomeVariableNames();
                    $this->rebuildVariables();
                }
            }
        }

        if (fnmatch($this->ReadPropertyString('MQTTTopic') . '/events/rpc', $Buffer['Topic'])) {
            if (array_key_exists('params', $Payload)) {
                $this->parsePayloadIntoVariables($Payload['params']);
                //BLU-Taster: Tastendrücke kommen als Ereignis (NotifyEvent), nicht als Status - siehe BTHomeObjects.
                foreach (is_array($Payload['params']['events'] ?? null) ? $Payload['params']['events'] : [] as $event) {
                    if (is_array($event)) {
                        $this->setBTHomeButtonEvent($event);
                        $this->setInputButtonEvent($event);
                    }
                }
            }
        }
        return '';
    }

    //HINWEIS: Das seitenweise Auslesen (Abruf starten, Seiten sammeln, Folgeseiten per Timer, Ergebnis an applyComponentsResult())
    //gibt es bewusst zweimal: hier für ein Gateway (Buffer componentsRun*/componentsPage*) und in ShellyBLUDevice je Gateway
    //(Buffer bluRun_*/bluAcc_*/bluPages_*/bluNext_*, Methoden requestComponentsStatus()/handleComponentsPage()). Der Abruf hier ist der
    //zentrale Pfad aller Geräte und wurde deshalb nicht zu einem gemeinsamen Helfer zusammengelegt (Aufwand und Risiko stehen in keinem
    //Verhältnis zum Nutzen). Änderungen an der Seitenlogik (z.B. Seitenlimit, Sperre gegen überlappende Abrufe) in beiden Klassen machen.
    //
    //Fragt ALLE Komponenten mit Status und Config per Shelly.GetComponents ab; die Antwort
    //(ReceiveData()) legt die Variablen an bzw. aktualisiert sie. Gemeinsamer Einstieg für das
    //ApplyChanges() der Instanz-Module und den "Read Componentes"-Button. Die Antwort ist paginiert
    //(die Seitengröße bestimmt das Gerät), Folgeseiten werden in ReceiveData() per
    //RegisterOnceTimer() angefordert.
    //
    //Verifiziert (Feldnamen/Ident-Stabilität, live): pm1, alle dynamischen Typen (boolean/number/
    //enum/text/presencezone), Shelly Presence G4, Shelly 1 Gen3, Pro RGBWW PM, Smart WaterValve (XT1),
    //BLU TRV (blutrv:201), per API-Doku für cover/em/temperature/humidity. Bei einem bisher
    //unbekannten Komponententyp vor breiterem Einsatz einmal live gegenprüfen.
    public function requestComponentsStatus(): void
    {
        //Läuft bereits ein Abruf (z.B. aus ApplyChanges() und gleichzeitig aus dem Verbinden), wird kein zweiter gestartet:
        //zwei parallele Abrufe teilen sich Accumulator und Seitenzähler, ein verspäteter Rest des einen überschrieb sonst das
        //fertige Ergebnis des anderen (z.B. mit nur 1 statt 25 Komponenten). Nach 15 s gilt ein Abruf als gescheitert.
        $started = (float) $this->GetBuffer('componentsRunStarted');
        if ($started > 0 && (microtime(true) - $started) < 15) {
            return;
        }
        $this->SetBuffer('componentsRunStarted', (string) microtime(true));
        $this->SetBuffer('componentsPageAccumulator', json_encode([]));
        $this->SetBuffer('componentsPageCount', '0');
        $this->requestComponentsPage(0);
    }

    //Öffentlicher Einstiegspunkt für den per RegisterOnceTimer() registrierten Timer - läuft
    //außerhalb des ReceiveData()-Aufruf-Stacks, liest den zu ladenden Offset aus dem Buffer.
    public function RunNextComponentsPageAsync(): void
    {
        $offset = (int) $this->GetBuffer('componentsNextPageOffset');
        $this->requestComponentsPage($offset);
    }

    public function callRPCFunction(string $method, array $params): void
    {
        $Topic = $this->ReadPropertyString('MQTTTopic') . '/rpc';

        $Payload['id'] = 1;
        $Payload['src'] = 'user_1';
        $Payload['method'] = $method;
        //Shelly erwartet für "params" ein Objekt - ein leeres Array würde als [] statt {} gesendet.
        $Payload['params'] = $params === [] ? new stdClass() : $params;

        $this->sendMQTT($Topic, json_encode($Payload));
    }

    //Thermostat (BLU TRV): Zum Pfad "blutrv:N.current_C" kommt der virtuelle Pfad "blutrv:N.ext_C" (Variable "Externe Temperatur"),
    //denn das Gerät meldet die externe Temperatur nicht im Status des Thermostats.
    protected function adjustTrvLeafPaths(array $paths): array
    {
        $result = $paths;
        foreach ($paths as $path) {
            if (preg_match('/^(blutrv:\d+)\.current_C$/', (string) $path, $match) && !in_array($match[1] . '.ext_C', $result, true)) {
                $result[] = $match[1] . '.ext_C';
            }
        }
        return $result;
    }

    //Temperatur-Sensoren je Thermostat aus den Configs des letzten Abrufs: {"bthomesensor:310": "blutrv:300#target_C", ...}. Die drei
    //Sensoren (Objekt 69, idx 0 = Zieltemperatur, idx 1 = aktuelle Temperatur, idx 2 = externe Temperatur) haben dieselbe MAC-Adresse wie das
    //BLU-Gerät, auf das das "trv" des Thermostats zeigt. Das Gerät sendet sie alle 8 Sekunden, den Status des Thermostats (blutrv) dagegen
    //viel seltener, deshalb kommen die Werte der Variablen des Thermostats aus diesen Sensoren.
    protected function collectTrvTemperatureSensors(): array
    {
        $configs = json_decode($this->GetBuffer('componentConfigs'), true);
        $result = [];
        foreach (is_array($configs) ? $configs : [] as $trvKey => $config) {
            if (strpos((string) $trvKey, 'blutrv:') !== 0 || !isset($config['trv'])) {
                continue;
            }
            foreach ($configs as $sensorKey => $sensorConfig) {
                $field = [0 => 'target_C', 1 => 'current_C', 2 => 'ext_C'][(int) ($sensorConfig['idx'] ?? -1)] ?? '';
                if (strpos((string) $sensorKey, 'bthomesensor:') === 0 && (int) ($sensorConfig['obj_id'] ?? -1) == 69 && $field != ''
                    && $this->bthomeComponentBelongsToDevice((string) $sensorKey, (string) $config['trv'])) {
                    $result[(string) $sensorKey] = $trvKey . '#' . $field;
                }
            }
        }
        return $result;
    }

    //Gemerkte Zuordnung Sensor -> Thermostat und Variable (Buffer, nach einem Neustart aus dem gespeicherten Stand). Einträge ohne "#"
    //(früherer Stand, nur die externe Temperatur) gelten für ext_C.
    protected function trvTemperatureSensors(): array
    {
        $buffer = $this->GetBuffer('trvExt');
        if ($buffer === '') {
            $state = json_decode($this->ReadAttributeString('ReadState'), true);
            $buffer = json_encode(is_array($state) && is_array($state['trvExt'] ?? null) ? $state['trvExt'] : []);
            $this->SetBuffer('trvExt', $buffer);
        }
        $map = json_decode($buffer, true);
        return is_array($map) ? $map : [];
    }

    //Werte der Temperatur-Sensoren (Objekt 69) in die Variablen des Thermostats schreiben: Zieltemperatur, aktuelle und externe Temperatur.
    protected function feedTrvTemperatures(array $Payload): void
    {
        $timestamps = json_decode($this->GetBuffer('trvSensorTs'), true);
        $timestamps = is_array($timestamps) ? $timestamps : [];
        $changed = false;
        $pending = json_decode($this->GetBuffer('trvPending'), true);
        $pending = is_array($pending) ? $pending : [];
        $pendingChanged = false;
        foreach ($this->trvTemperatureSensors() as $sensorKey => $target) {
            if (isset($Payload[$sensorKey]['value']) && is_numeric($Payload[$sensorKey]['value'])) {
                //Ältere Meldung als die zuletzt übernommene (z.B. verspätete Antwort auf einen Abruf): nicht übernehmen.
                $ts = isset($Payload[$sensorKey]['last_updated_ts']) ? (int) $Payload[$sensorKey]['last_updated_ts'] : 0;
                if ($ts > 0 && $ts < ($timestamps[$sensorKey] ?? 0)) {
                    continue;
                }
                if ($ts > 0 && $ts != ($timestamps[$sensorKey] ?? 0)) {
                    $timestamps[$sensorKey] = $ts;
                    $changed = true;
                }
                [$trvKey, $field] = explode('#', (string) $target) + [1 => 'ext_C'];
                $ident = 'blutrv_' . substr($trvKey, strlen('blutrv:')) . '_' . $field;
                //Gerade per Aktion gesetzt: Pakete, die noch den alten Wert zeigen (das Gerät hat den neuen noch nicht gemeldet), ändern die
                //Anzeige nicht. Gilt höchstens 30 Sekunden oder bis das Gerät den gesetzten Wert meldet.
                if (isset($pending[$ident])) {
                    $stillOld = time() < $pending[$ident]['until'] && abs((float) $Payload[$sensorKey]['value'] - $pending[$ident]['value']) > 0.05;
                    if ($stillOld) {
                        continue;
                    }
                    unset($pending[$ident]);
                    $pendingChanged = true;
                }
                if (@$this->GetIDForIdent($ident)) {
                    $this->SetValue($ident, (float) $Payload[$sensorKey]['value']);
                }
            }
        }
        if ($pendingChanged) {
            $this->SetBuffer('trvPending', json_encode($pending));
        }
        if ($changed) {
            $this->SetBuffer('trvSensorTs', json_encode($timestamps));
        }
    }

    //Idents der Thermostat-Variablen, deren Wert aus den BTHome-Sensoren kommt. Der (seltene, oft ältere) Status des Thermostats darf sie
    //nicht überschreiben, sonst zeigen sie bis zum nächsten Paket (höchstens 8 Sekunden) einen veralteten Wert.
    protected function trvSensorFedIdents(): array
    {
        $idents = [];
        foreach ($this->trvTemperatureSensors() as $target) {
            [$trvKey, $field] = explode('#', (string) $target) + [1 => 'ext_C'];
            $idents['blutrv_' . substr($trvKey, strlen('blutrv:')) . '_' . $field] = true;
        }
        return $idents;
    }

    //Was die Instanz beim Anlegen, nach Änderungen und beim Start von Symcon vom Gerät liest (ApplyChanges() und Verbinden):
    //- Neue Instanz, geänderte Konfiguration oder neue Version des Moduls (Update): alle Komponenten mit Status und Config lesen, damit
    //  die Variablen angelegt bzw. angepasst werden.
    //- Sonst (z.B. Neustart von Symcon): Variablen, Werte und Aktionen funktionieren ohne weiteren Abruf, es wird nur der Status der
    //  eigenen Komponenten aktualisiert (eine kleine Anfrage mit "keys" statt aller Komponenten samt Config).
    //Bei vielen Instanzen an einem Gerät (z.B. BLU Geräte an einem Gateway) würden gleichzeitige vollständige Abrufe das Gerät
    //überlasten, deshalb starten Instanzen mit vorhandenen Variablen versetzt (siehe scheduleStartRead()).
    protected function planStartRead(): void
    {
        if (@$this->ReadPropertyString('MQTTTopic') == '' || !$this->HasActiveParent()) {
            return;
        }
        [$kind, $configChanged] = $this->startReadKind();
        //Hat der Nutzer die Konfiguration geändert, wird sofort gelesen (er wartet darauf), nicht versetzt.
        $this->scheduleStartRead($kind, $configChanged);
    }

    //Das Gerät hat sich (wieder) mit dem MQTT-Server verbunden (Meldung "online" = true): Während es getrennt war, hat die Instanz keine
    //Änderungen mitbekommen, denn die Shellies senden nur Änderungen und nichts nach. Deshalb den Status der eigenen Komponenten abrufen -
    //immer versetzt (Timer, aus ReceiveData() heraus darf nicht gesendet werden) und nach Instanz-ID verteilt, damit ein Gerät mit vielen
    //Instanzen direkt nach dem Verbinden nicht mit gleichzeitigen Anfragen belastet wird.
    protected function planReadOnOnline(): void
    {
        if (@$this->ReadPropertyString('MQTTTopic') == '') {
            return;
        }
        [$kind] = $this->startReadKind();
        $this->startReadLater($kind);
    }

    //Abruf per Timer, je Instanz zwischen 0,5 und 29 Sekunden später (nach Instanz-ID). Aus ReceiveData() heraus immer diesen Weg
    //nehmen, dort darf nicht gesendet werden.
    protected function startReadLater(string $kind): void
    {
        $this->SetBuffer('startReadKind', $kind);
        $this->SetTimerInterval('StartRead', 500 + ($this->InstanceID % 20) * 1500);
    }

    //Abruf sofort (neue Instanz ohne Variablen oder $immediate) oder versetzt: je Instanz zwischen 0,5 und 29 Sekunden später, je nach
    //Instanz-ID.
    protected function scheduleStartRead(string $kind, bool $immediate): void
    {
        if (!$immediate && $this->hasEstablishedVariables()) {
            $this->startReadLater($kind);
            return;
        }
        $this->SetBuffer('startReadKind', $kind);
        $this->StartRead();
    }

    //Hat die Instanz schon Variablen (außer "Erreichbar")? Dann ist sie nicht neu und kann mit dem Abruf warten.
    protected function hasEstablishedVariables(): bool
    {
        foreach (IPS_GetChildrenIDs($this->InstanceID) as $child) {
            if (IPS_VariableExists($child) && IPS_GetObject($child)['ObjectIdent'] != 'Reachable') {
                return true;
            }
        }
        return false;
    }

    //Version der Bibliothek (library.json): Ändert sie sich durch ein Update, wird einmal vollständig gelesen, damit neue Variablen entstehen.
    protected function libraryVersion(): string
    {
        $module = @IPS_GetModule(IPS_GetInstance($this->InstanceID)['ModuleInfo']['ModuleID']);
        $library = is_array($module) ? @IPS_GetLibrary($module['LibraryID']) : null;
        return is_array($library) ? (string) ($library['Version'] ?? '') : '';
    }

    //Fingerabdruck der Konfiguration der Instanz: Ändert der Nutzer etwas (z.B. die Auswahl der Variablen), wird vollständig gelesen.
    protected function configurationHash(): string
    {
        return md5((string) IPS_GetConfiguration($this->InstanceID));
    }

    //Status der eigenen Komponenten abfragen (Schlüssel aus dem letzten vollständigen Abruf), ohne Config; die Antwort kommt auf
    //<topic>/getKeysStatus/<InstanceID>/rpc. Läuft bereits ein Abruf, wird kein zweiter gestartet.
    protected function requestKeysStatus(int $offset): void
    {
        $state = json_decode($this->ReadAttributeString('ReadState'), true);
        $keys = is_array($state) ? ($state['keys'] ?? []) : [];
        if (count($keys) == 0) {
            $this->requestComponentsStatus();
            return;
        }
        $started = (float) $this->GetBuffer('keysRunStarted');
        if ($offset == 0 && $started > 0 && (microtime(true) - $started) < 15) {
            return;
        }
        if ($offset == 0) {
            $this->SetBuffer('keysRunStarted', (string) microtime(true));
            $this->SetBuffer('keysPageCount', '0');
        }
        $topic = $this->ReadPropertyString('MQTTTopic');
        $payload = [
            'id'     => 1,
            'src'    => $topic . '/getKeysStatus/' . $this->InstanceID,
            'method' => 'Shelly.GetComponents',
            'params' => ['keys' => array_values($keys), 'include' => ['status'], 'offset' => $offset],
        ];
        $this->sendMQTT($topic . '/rpc', json_encode($payload, JSON_UNESCAPED_SLASHES));
    }

    //Merkt sich nach einem vollständigen Abruf, welche Komponenten die Instanz braucht (Schlüssel wie "switch:0"), zusammen mit
    //Version und Konfiguration (siehe planStartRead()). $leafPaths = Blattpfade des Status ("switch:0.output"). ShellyBLUDevice
    //überschreibt das (eigener Stand in "BluState").
    protected function rememberReadState(array $leafPaths): void
    {
        $list = json_decode($this->GetBuffer('variableList'), true);
        $idents = [];
        foreach (is_array($list) ? $list : [] as $item) {
            if (!empty($item['Selected']) && !empty($item['Ident'])) {
                $idents[$item['Ident']] = true;
            }
        }
        $keys = [];
        foreach ($leafPaths as $path) {
            $ident = $this->cleanComponentPath((string) $path)['ident'] ?? '';
            if ($ident != '' && isset($idents[$ident])) {
                $keys[explode('.', (string) $path)[0]] = true;
            }
        }
        //Temperaturen der Thermostate: Sensoren (Objekt 69) -> Thermostat und Variable, die Sensoren gehören auch zu den abzufragenden Schlüsseln.
        $trvExt = $this->collectTrvTemperatureSensors();
        $this->SetBuffer('trvExt', json_encode($trvExt));
        foreach (array_keys($trvExt) as $sensorKey) {
            $keys[$sensorKey] = true;
        }
        $state = json_encode(['version' => $this->libraryVersion(), 'hash' => $this->configurationHash(), 'keys' => array_keys($keys), 'trvExt' => $trvExt]);
        if ($state !== $this->ReadAttributeString('ReadState')) {
            $this->WriteAttributeString('ReadState', $state);
        }
    }

    //Verarbeitet das vollständige Ergebnis von Shelly.GetComponents ($statusAccumulated = Liste der Komponenteneinträge mit
    //key/status/config): Buffer setzen, Variablenliste und Variablen anlegen, Werte übernehmen. Wird aufgerufen, wenn die
    //letzte Seite eingetroffen ist. Die Instanz für BLU-Geräte an mehreren Gateways (ShellyBLUDevice) ruft es mit dem
    //zusammengeführten Ergebnis aller Gateways auf.
    protected function applyComponentsResult(array $statusAccumulated): void
    {
        $statusDict = $this->getAllComponentsAsStatusDict(['components' => $statusAccumulated]);
        //Volle Config für ALLE Komponenten (auch physische wie switch/cover/em/pm1,
        //nicht nur dynamische) - siehe getComponentConfigs()/getPhysicalComponentName()/
        //Fallback in getDynamicComponentMetadata().
        $componentConfigs = $this->getComponentConfigs(['components' => $statusAccumulated]);
        //IP-Adresse des Geräts (WLAN, sonst Ethernet) - z.B. für die RTSP-Adresse der Kamera.
        $deviceIP = $statusDict['wifi']['sta_ip'] ?? ($statusDict['eth']['ip'] ?? '');
        $this->SetBuffer('deviceIP', is_string($deviceIP) ? $deviceIP : '');
        //Werte aus der Geräte-Config (z.B. Kamera rtsp.enable) in den Status spiegeln.
        $statusDict = $this->mergeConfigBackedValues($statusDict, $componentConfigs);
        $this->SetBuffer('componentsList', json_encode($this->getArrayLeafKeyPaths($statusDict)));
        $this->SetBuffer('componentConfigs', json_encode($componentConfigs));
        //IR Controller: Fernbedienungen für die Liste im Formular merken.
        $this->rememberIRRemotes($componentConfigs);
        //BTHome: Typ (Zahl/Boolean/Text) der Sensorwerte aus dem Status merken (siehe BTHomeObjects).
        $this->SetBuffer('bthomeValueTypes', json_encode($this->collectBTHomeValueTypes($statusDict)));
        $this->SetBuffer('bthomeDeviceModels', json_encode($this->collectBTHomeDeviceModels($statusAccumulated)));
        $valuesToParse = $statusDict;
        $allComponentsFromShelly = json_decode($this->GetBuffer('componentsList'), true) ?: [];

        $propertyChannel = $this->componentChannel();
        $propertyComponent = @$this->ReadPropertyString('Component');

        $this->createVariableListForForm($allComponentsFromShelly, $propertyComponent, $propertyChannel);
        $this->registerComponentVariables();
        $this->rememberReadState($allComponentsFromShelly);

        //Kamera: Stream-Objekte (RTSP) automatisch anlegen, sobald die IP-Adresse bekannt ist.
        $this->autoMaintainCameraStreams();

        //BTHome: Name/Typ/Einheit der Messwerte beim Gerät erfragen - entkoppelt per Timer, weil
        //SendDataToParent() direkt aus ReceiveData() heraus den Datenfluss blockieren kann.
        //Nicht beim kompletten Gerät: Dort gibt es keine BLU-Variablen (siehe createVariableListForForm()).
        if ((string) $propertyComponent !== '' && (count(json_decode($this->GetBuffer('bthomeValueTypes'), true) ?: []) > 0 || $this->bthomeHasSensorConfigs())) {
            $this->RegisterOnceTimer('BTHomeObjectInfos', 'SHY_RequestBTHomeObjectInfos($_IPS["TARGET"]);');
        }

        if ($valuesToParse != null) {
            $this->parsePayloadIntoVariables($valuesToParse);
        }
        $this->resetMissingErrorLists($allComponentsFromShelly);

        //Adressierbare LEDs: Effekte und Farbpaletten für die Auswahl-Variablen holen (entkoppelt per Timer).
        $this->scheduleLedStripLists();

        //Shelly muss online sein, da es sonst keine Antwort gegeben hatte, deswegen die Variable auf true setzen.
        $this->SetValue('Reachable', true);

        //Falls das Konfigurationsformular gerade offen ist: neu laden, damit die
        //aktualisierte Variablenliste sichtbar wird, ohne dass man das Formular manuell
        //schließen und wieder öffnen muss (die Antwort kommt asynchron per MQTT, ggf.
        //erst nachdem das Formular schon geöffnet wurde).
        $this->ReloadForm();
    }

    //Die Geräte melden "errors" nur, solange ein Fehler vorliegt. Fehlt das Feld im vollständigen Status, ist der Fehler behoben:
    //Fehlertext leeren und "Störung" auf false setzen. $leafPaths = Blattpfade des Status (z.B. "switch:0.output").
    protected function resetMissingErrorLists(array $leafPaths): void
    {
        foreach ($this->getResetWhenMissingLeafPaths($leafPaths) as $path) {
            if (!in_array($path, $leafPaths, true)) {
                $ident = $this->cleanComponentPath($path)['ident'];
                $this->SetValue($ident, '');
                $this->SetValue(substr($ident, 0, -6) . 'fault', false);
            }
        }
    }

    //Fehlercode des Geräts (z.B. "overtemp", "out_of_range:voltage") übersetzen. Codes mit Zusatz (nach dem Doppelpunkt) werden
    //in Teilen übersetzt, unbekannte Codes bleiben unverändert (Geräte können neue Codes liefern).
    protected function translateErrorCode(string $code): string
    {
        $translated = $this->Translate($code);
        if ($translated !== $code || strpos($code, ':') === false) {
            return $translated;
        }
        [$base, $rest] = explode(':', $code, 2);
        return $this->Translate($base) . ' (' . $this->Translate($rest) . ')';
    }

    //Darstellung der Variable "Störung" (siehe 'fault' in components.php).
    protected function faultPresentation(): array
    {
        $options = [];
        foreach ([[false, 'No fault', 65280], [true, 'Fault', 16711680]] as [$value, $caption, $color]) {
            $options[] = ['Value' => $value, 'Caption' => $this->Translate($caption), 'IconActive' => false, 'IconValue' => '', 'ColorActive' => true, 'ColorValue' => $color, 'ContentColorActive' => false, 'ContentColorValue' => -1];
        }
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'OPTIONS' => json_encode($options)];
    }

    //Benennt eine Fehler-/Störungs-Variable um, die noch den früheren Standardnamen trägt ("Errors"/"Fault" ohne Komponente, ggf. mit
    //Kanalnummer oder dem Namen des Kanals davor). Hat der Nutzer den Namen geändert, bleibt er. Wiederholbar: Nach der Umbenennung
    //passt der Name nicht mehr zum alten Standardnamen.
    protected function renameOldErrorVariable(string $ident, $channel, $physicalName, string $newName): void
    {
        if (substr($ident, -7) == '_errors') {
            $oldBase = $this->Translate('Errors');
        } elseif (substr($ident, -6) == '_fault') {
            $oldBase = $this->Translate('Fault');
        } elseif (preg_match('/^blutrv_\d+_current_C$/', $ident)) {
            //Thermostat: current_C hieß früher "Externe Temperatur" (die externe Temperatur ist jetzt ext_C).
            $oldBase = $this->Translate('External temperature');
        } else {
            return;
        }
        $variableID = @$this->GetIDForIdent($ident);
        if (!$variableID || IPS_GetName($variableID) === $newName) {
            return;
        }
        $oldNames = [$oldBase . ($channel > 0 ? ' ' . $channel : '')];
        if ($physicalName != null) {
            $oldNames[] = $physicalName . ' - ' . $oldBase;
        }
        if (in_array(IPS_GetName($variableID), $oldNames, true)) {
            IPS_SetName($variableID, $newName);
        }
    }

    //Kanal der Komponente, für die diese Instanz gilt (Property "Channel", bei ShellyDevice 0). ShellyBLUDevice überschreibt das:
    //dort ergibt sich der Kanal aus der MAC-Adresse des BLU-Geräts am Haupt-Gateway.
    protected function componentChannel()
    {
        return @$this->ReadPropertyInteger('Channel');
    }

    //Typ des Eingangs (Input.GetConfig, Feld "type": "switch", "button", "analog", "count") aus der beim Auslesen gemerkten Config;
    //'' = unbekannt.
    protected function inputType(string $key): string
    {
        $configs = json_decode($this->GetBuffer('componentConfigs'), true);
        return is_array($configs) ? (string) ($configs[$key]['type'] ?? '') : '';
    }

    //Passt die Blattpfade (z.B. "input:0.state") an den Typ der Eingänge an: Ein Taster ("button") meldet keinen Status (state ist
    //null), sein Druck kommt nur als Ereignis - dafür gibt es statt "state" den (virtuellen) Pfad "input:N.button". Bei allen anderen
    //Typen und bei unbekanntem Typ bleibt alles wie vom Gerät gemeldet.
    protected function adjustInputLeafPaths(array $paths): array
    {
        $result = [];
        $inputs = [];
        foreach ($paths as $path) {
            if (preg_match('/^(input:\d+)\./', $path, $match)) {
                $inputs[$match[1]] = true;
                if (substr($path, -6) == '.state' && $this->inputType($match[1]) === 'button') {
                    continue;
                }
            }
            $result[] = $path;
        }
        foreach (array_keys($inputs) as $key) {
            if ($this->inputType($key) === 'button' && !in_array($key . '.button', $result, true)) {
                $result[] = $key . '.button';
            }
        }
        return $result;
    }

    //Tastendruck an einem Eingang vom Typ "button": NotifyEvent mit component "input:N" und event single_push, double_push,
    //triple_push oder long_push in die Variable input_N_button schreiben. btn_down und btn_up kommen bei jedem Druck zusätzlich und
    //werden ignoriert, damit sich die Variable je Druck nur einmal aktualisiert. Gibt es die Variable nicht (kein Taster, abgewählt
    //oder anderer Kanal bei ShellyComponent), passiert nichts.
    protected function setInputButtonEvent(array $event): void
    {
        if (!preg_match('/^input:(\d+)$/', (string) ($event['component'] ?? ''), $match)) {
            return;
        }
        $eventName = (string) ($event['event'] ?? '');
        if (!in_array($eventName, ['single_push', 'double_push', 'triple_push', 'long_push'], true)) {
            return;
        }
        $ident = 'input_' . $match[1] . '_button';
        if (@$this->GetIDForIdent($ident)) {
            $this->SetValue($ident, $eventName);
        }
    }

    //Schaltet die Checkbox "AddChannelName" im Formular aus, wenn sie bei diesem Gerät nichts ändert (siehe channelNameOptionRelevant()).
    protected function setChannelNameFormState(array $form): array
    {
        $relevant = $this->channelNameOptionRelevant();
        foreach ($form['elements'] as &$element) {
            if (($element['name'] ?? '') === 'AddChannelName') {
                $element['enabled'] = $relevant;
            }
        }
        unset($element);
        return $form;
    }

    //Setzt die Zeilen in die Liste "VariableList" des Formulars. Die Liste wird über ihren Namen gesucht, nicht über die Position:
    //Ein fester Index verschiebt sich, sobald ein Element davor dazukommt, und die Werte landen am falschen Element.
    protected function setVariableListValues(array $form): array
    {
        foreach ($form['elements'] as &$element) {
            if (($element['name'] ?? '') === 'VariableList') {
                $element['values'] = $this->variableListValues();
            }
        }
        unset($element);
        return $form;
    }

    //Legt die Variablen aus den bereits gespeicherten Komponentendaten neu an (ohne neue Abfrage beim Gerät) -
    //z.B. wenn nachträglich Zusatzinformationen eingetroffen sind (BTHome.GetObjectInfos).
    //Zeilen der Liste "Variablen" für das Formular. Die Liste im Buffer gibt es erst nach einem vollständigen Abruf (nach einem Neustart
    //von Symcon ist er leer). Solange nehmen wir die gespeicherten Zeilen, damit die Auswahl (Selected/Zeroing) angezeigt und beim
    //Speichern nicht verloren geht. Das Formular lädt die gespeicherten Zeilen nicht selbst dazu (loadValuesFromConfiguration=false):
    //sonst würden sie nach Position mit den aktuellen Zeilen vermischt, die Haken säßen bei der falschen Variable.
    protected function variableListValues(): array
    {
        $list = json_decode($this->GetBuffer('variableList'), true);
        if (is_array($list) && count($list) > 0) {
            return $list;
        }
        $saved = json_decode($this->ReadPropertyString('VariableList'), true);
        $rows = [];
        foreach (is_array($saved) ? $saved : [] as $row) {
            if (!is_array($row) || empty($row['Ident']) || empty($row['CleanKeyPath'])) {
                continue;
            }
            $name = (string) ($row['Name'] ?? '');
            if ($name === '') {
                $definition = $this->getValueByKeyPath($row['CleanKeyPath']);
                if (!empty($row['actionWithExtraVariable']) && is_array($definition) && isset($definition['actionWithExtraVariable']['name'])) {
                    $definition = $definition['actionWithExtraVariable'];
                }
                $name = is_array($definition) && isset($definition['name']) ? $this->Translate((string) $definition['name']) : (string) $row['Ident'];
                if ((int) ($row['Channel'] ?? 0) > 0 && explode('.', (string) $row['CleanKeyPath'])[0] != 'object') {
                    $name .= ' ' . $row['Channel'];
                }
            }
            $rows[] = [
                'Name'                    => $name,
                'Ident'                   => $this->normalizeSavedIdent((string) $row['Ident']),
                'CleanKeyPath'            => (string) $row['CleanKeyPath'],
                'Channel'                 => $row['Channel'] ?? '',
                'actionWithExtraVariable' => !empty($row['actionWithExtraVariable']),
                'Selected'                => $row['Selected'] ?? true,
                'Zeroing'                 => $row['Zeroing'] ?? false
            ];
        }
        //Zeilen des letzten vollständigen Abrufs (Attribut): Sie sind aktuell (Namen, Komponenten), die Property dagegen nur so, wie das
        //Formular beim Speichern aussah. Die Auswahl (Select, Zeroing) kommt aus der Property, falls sie die Zeile kennt. Ist sie leer
        //(das Formular wurde nie gespeichert), gelten die Zeilen des Attributs, damit die Liste nach einem Neustart nicht leer ist.
        $cached = json_decode($this->ReadAttributeString('VariableListCache'), true);
        if (!is_array($cached) || count($cached) == 0) {
            return $rows;
        }
        $savedByIdent = [];
        foreach ($rows as $row) {
            $savedByIdent[$row['Ident']] = $row;
        }
        foreach ($cached as &$cachedRow) {
            $ident = $this->normalizeSavedIdent((string) ($cachedRow['Ident'] ?? ''));
            $cachedRow['Ident'] = $ident;
            if (isset($savedByIdent[$ident])) {
                $cachedRow['Selected'] = $savedByIdent[$ident]['Selected'];
                $cachedRow['Zeroing'] = $savedByIdent[$ident]['Zeroing'];
            }
        }
        unset($cachedRow);
        return $cached;
    }

    //Ident einer gespeicherten Zeile der Liste "Variablen" (Property, Attribut) in der heutigen Form. Die Property gehört dem Nutzer und wird
    //nicht umgeschrieben, deshalb tragen gespeicherte Zeilen nach einer Änderung der Idents noch den früheren Ident. ShellyBLUDevice
    //überschreibt das (die Nummer des Geräts am Haupt-Gateway ist aus dem Ident entfallen).
    protected function normalizeSavedIdent(string $ident): string
    {
        return $ident;
    }

    protected function rebuildVariables(): void
    {
        $allComponentsFromShelly = json_decode($this->GetBuffer('componentsList'), true) ?: [];
        $propertyChannel = $this->componentChannel();
        $propertyComponent = @$this->ReadPropertyString('Component');
        $this->createVariableListForForm($allComponentsFromShelly, $propertyComponent, $propertyChannel);
        $this->registerComponentVariables();
        $this->ReloadForm();
    }

    protected function SetValue(string $Ident, mixed $Value): bool
    {
        if (@$this->GetIDForIdent($Ident)) {
            $this->SendDebug('SetValue :: ' . $Ident, $Value, 0);

            if (is_array($Value)) {
                $Value = implode(',', $Value);
            }
            return parent::SetValue($Ident, $Value);
        }
        if ($this->ReadPropertyBoolean('DebugMissingIdents')) {
            if (is_array($Value)) {
                $Value = json_encode($Value);
            }
            $this->SendDebug('Missing Ident :: Value', $Ident . ' :: ' . $Value, 0);
        }
        return false;
    }

    //Alle Werte auf 0, false oder leer setzen, wenn die Funktion zeroing bei den Variablen aktiv geschaltet wurde
    protected function zeroingValues()
    {
        //$Variables = json_decode($this->GetBuffer('variableList'), true);
        $Variables = json_decode($this->ReadPropertyString('VariableList'), true);

        foreach ($Variables as $key => $variable) {
            //Um Herauszufinden um welchen Variablentyp es sich hier handelt
            $Component = $this->getValueByKeyPath($variable['CleanKeyPath']);
            if ($variable['Zeroing']) {
                //Gespeicherte Zeilen können noch einen früheren Ident tragen (siehe normalizeSavedIdent()).
                $ident = $this->normalizeSavedIdent((string) $variable['Ident']);
                switch ($Component['type']) {
                    case VARIABLETYPE_BOOLEAN:
                        $this->SetValue($ident, false);
                        break;
                    case VARIABLETYPE_STRING:
                        $this->SetValue($ident, '');
                        break;
                    case VARIABLETYPE_FLOAT:
                    case VARIABLETYPE_INTEGER:
                        $this->SetValue($ident, 0);
                        break;
                    default:
                        $this->LogMessage('Error by zeroing Values.', KL_ERROR);
                        break;
                }
            }
        }
    }

    protected function parsePayloadIntoVariables($Payload)
    {
        $this->feedTrvTemperatures(is_array($Payload) ? $Payload : []);
        $sensorFedIdents = $this->trvSensorFedIdents();
        //Components vom Shelly Params Payload holen.
        $components = $this->getArrayLeafKeyPaths($Payload);
        foreach ($components as $key => $component) {
            //Clean Path holen
            $componentsFromShellyResult = $this->cleanComponentPath($component);
            //Mit clean keypath Value vom self::components array holen
            $tmpComponent = $this->getValueByKeyPath($componentsFromShellyResult['clean']);

            //Value vom Params array holen mit dem originalen keypath
            $value = $this->getValueByKeyPathFromArray($Payload, $componentsFromShellyResult['original']);
            //Shelly meldet "kein Wert" als null (z.B. temperature.tC bei cb/switch, wenn der Sensor nichts
            //liefert). SetValue() würde daraus 0 bzw. "" machen und einen echten Messwert vortäuschen - die
            //Variable behält dann lieber ihren letzten Wert.
            if ($value === null) {
                continue;
            }
            //Thermostat: Zieltemperatur und aktuelle Temperatur kommen aus den BTHome-Sensoren (siehe feedTrvTemperatures()).
            if (isset($sensorFedIdents[$componentsFromShellyResult['ident']])) {
                continue;
            }
            //BLU-Taster ohne bisherigen Tastendruck melden als Zeitstempel einen Platzhalter weit in der Vergangenheit.
            if ($componentsFromShellyResult['clean'] == 'bthomesensor.last_updated_ts' && is_numeric($value) && $value < 1000000000) {
                continue;
            }
            //Fehlerlisten ('resetWhenMissing', z.B. switch.errors): Codes übersetzen und zusammenfassen; die Variable "Störung"
            //(Ident <...>_fault) ist true, sobald mindestens ein Fehler vorliegt.
            if (($tmpComponent['resetWhenMissing'] ?? false) && is_array($value)) {
                $this->SetValue($componentsFromShellyResult['ident'], implode(', ', array_map(function ($code)
                {
                    return $this->translateErrorCode((string) $code);
                }, $value)));
                $this->SetValue(substr($componentsFromShellyResult['ident'], 0, -6) . 'fault', count($value) > 0);
                continue;
            }
            //BTHome: Aufzählungs-Sensor (z.B. Helligkeitsstufe) als Anzeigetext der Stufe.
            if ($componentsFromShellyResult['clean'] == 'bthomesensor.value') {
                $caption = $this->bthomeSensorEnumCaption('bthomesensor:' . $componentsFromShellyResult['number'], $value);
                if ($caption !== null) {
                    $value = $caption;
                }
            }
            //ggf. umrechnung druchführen
            if ($tmpComponent != null) {
                if (array_key_exists('factor', $tmpComponent)) {
                    $this->SendDebug('Factor calculation', 'Factor: ' . $tmpComponent['factor'], 0);
                    $value = $value * $tmpComponent['factor'];
                }
            }

            //Ausnahme RGB
            if ($componentsFromShellyResult['clean'] == 'rgb.rgb.0') {
                $value = json_encode([
                    'r' => $Payload['rgb:' . $componentsFromShellyResult['number']]['rgb'][0],
                    'g' => $Payload['rgb:' . $componentsFromShellyResult['number']]['rgb'][1],
                    'b' => $Payload['rgb:' . $componentsFromShellyResult['number']]['rgb'][2]
                ]);
            }

            //Farbwerte (rgb/rgbw/rgbcct): Shelly liefert [r,g,b] als Array, eine String-Variable mit der
            //Farb-Darstellung (ENCODING RGB) erwartet laut Symcon-Doku {"r":..,"g":..,"b":..}. Ohne
            //Umwandlung würde SetValue() das Array zu "r,g,b" verketten und die Darstellung bliebe leer.
            if (($tmpComponent['presentation']['PRESENTATION'] ?? null) == VARIABLE_PRESENTATION_COLOR && is_array($value) && count($value) == 3) {
                $value = json_encode(['r' => $value[0], 'g' => $value[1], 'b' => $value[2]]);
            }

            $this->SetValue($componentsFromShellyResult['ident'], $value);

            // cover.current_pos spiegeln
            // Damit die Shutter-Kachel (Position State /
            // _ExtraAction) auch die Live-Position anzeigt, nicht
            // nur die reine "Current Position"-Anzeige-Variable.
            // Nur für cover.current_pos, da Basis- und Extra-
            // Variable hier gleicher Typ (INTEGER) und gleiche
            // Bedeutung (Position in %) haben - bei anderen
            // actionWithExtraVariable-Komponenten (z.B. Brightness
            // Action, Cover Action State) wäre das NICHT korrekt!
            // => Bei Problemen (z.B. Widget "zuckt" beim Ziehen
            // während der Rollladen fährt) diesen Block wieder
            // entfernen.
            if ($componentsFromShellyResult['clean'] == 'cover.current_pos') {
                $this->SetValue($componentsFromShellyResult['ident'] . '_ExtraAction', $value);
            }
        }
    }

    //Steht der Name des BLU-Geräts (bzw. seine MAC-Adresse) vor den Namen der Variablen? In der Instanz ShellyBLUDevice nur, wenn die
    //Einstellung "Gerätename" an ist, sonst (Komponenten-Instanzen) immer, damit die Messwerte mehrerer BLU-Geräte unterscheidbar sind.
    protected function bthomeNamePrefixEnabled(): bool
    {
        return !$this->deviceNamePrefixIsOptional() || $this->channelNameSetting();
    }

    //Ist der Name des Geräts bzw. Kanals vor den Variablennamen eine Einstellung der Instanz? Bei ShellyDevice und ShellyComponent gilt das
    //für Komponenten mit nur einem Kanal (siehe hasSingleChannel()), ShellyBLUDevice überschreibt es: Die Instanz hat nur dieses eine
    //Gerät, der Name der Instanz sagt, welches es ist.
    protected function deviceNamePrefixIsOptional(): bool
    {
        return false;
    }

    //Stand der Einstellung "Kanalname" (Property AddChannelName). ShellyBLUDevice überschreibt es mit "Gerätename" (AddDeviceName).
    protected function channelNameSetting(): bool
    {
        return (bool) @$this->ReadPropertyBoolean('AddChannelName');
    }

    //Ändert die Einstellung "Kanalname" bei diesem Gerät überhaupt etwas? Nur wenn es eine Komponente mit einem Namen und nur einem
    //Kanal gibt (z.B. ein einzelner Switch). Hat das Gerät nur Komponenten mit mehreren Kanälen (z.B. vier Switches), steht der Name
    //immer davor. Ist die Konfiguration des Geräts nicht im Buffer (z.B. nach einem Neustart von Symcon), gilt das Ergebnis des
    //letzten Abrufs aus dem Attribut "ChannelNameRelevant"; ist auch das unbekannt: ja.
    private function channelNameOptionRelevant(): bool
    {
        $configs = json_decode($this->GetBuffer('componentConfigs'), true);
        if (!is_array($configs) || count($configs) == 0) {
            return $this->ReadAttributeString('ChannelNameRelevant') !== '0';
        }
        return $this->channelNameOptionRelevantFor($configs);
    }

    //Die Auswertung für die Konfigurationen der Komponenten des Geräts (Schlüssel wie "switch:0" => Config).
    private function channelNameOptionRelevantFor(array $configs): bool
    {
        $counts = [];
        $supportsName = [];
        foreach ($configs as $key => $config) {
            if (!preg_match('/^([A-Za-z0-9_]+):\d+$/', (string) $key, $match)) {
                continue;
            }
            $base = $match[1];
            if (in_array($base, self::$dynamicComponentTypes, true) || in_array($base, ['object', 'bthomesensor', 'bthomedevice', 'blutrv'], true)) {
                continue;
            }
            $counts[$base] = ($counts[$base] ?? 0) + 1;
            if (is_array($config) && array_key_exists('name', $config)) {
                $supportsName[$base] = true;
            }
        }
        foreach ($counts as $base => $channels) {
            if ($channels == 1 && isset($supportsName[$base])) {
                return true;
            }
        }
        return false;
    }

    //Welcher Abruf nötig ist: 'light' (nur Status der eigenen Komponenten, Konfiguration und Version unverändert) oder 'full', dazu ob die
    //Konfiguration seit dem letzten vollständigen Abruf geändert wurde.
    private function startReadKind(): array
    {
        $state = json_decode($this->ReadAttributeString('ReadState'), true);
        $state = is_array($state) ? $state : [];
        $unchanged = ($state['hash'] ?? '') === $this->configurationHash() && ($state['version'] ?? '') === $this->libraryVersion() && count($state['keys'] ?? []) > 0;
        $configChanged = ($state['hash'] ?? '') !== '' && $state['hash'] !== $this->configurationHash();
        return [$unchanged ? 'light' : 'full', $configChanged];
    }

    //Antwort des Status-Abrufs: Werte übernehmen, nächste Seite anfordern, solange das Gerät mehr hat.
    private function handleKeysStatusPage(array $Payload): void
    {
        $components = is_array($Payload['result']['components'] ?? null) ? $Payload['result']['components'] : [];
        if (count($components) > 0) {
            $statusDict = $this->getAllComponentsAsStatusDict(['components' => $components]);
            $this->parsePayloadIntoVariables($statusDict);
            //Fehlerlisten, die das Gerät nicht mehr meldet, zurücksetzen (wie nach einem vollständigen Abruf).
            $this->resetMissingErrorLists($this->getArrayLeafKeyPaths($statusDict));
            $this->SetValue('Reachable', true);
        }
        $offset = (int) ($Payload['result']['offset'] ?? 0);
        $total = (int) ($Payload['result']['total'] ?? 0);
        $received = $offset + count($components);
        $pages = (int) $this->GetBuffer('keysPageCount') + 1;
        $this->SetBuffer('keysPageCount', (string) $pages);
        if ($received < $total && count($components) > 0 && $pages < 30) {
            $this->SetBuffer('keysNextOffset', (string) $received);
            $this->RegisterOnceTimer('KeysStatusNextPage', 'SHY_RunNextKeysPageAsync($_IPS["TARGET"]);');
        } else {
            $this->SetBuffer('keysRunStarted', '0');
        }
    }

    private function requestComponentsPage($offset)
    {
        $Topic = $this->ReadPropertyString('MQTTTopic') . '/rpc';
        $Payload['id'] = 1;
        //Die Instanz-ID in der Quelle macht das Antwort-Topic pro Instanz eindeutig: mehrere Instanzen desselben Geräts
        //(z.B. eine je Komponente) fragen sonst gleichzeitig dieselbe Quelle ab und vermischen die Seiten.
        $Payload['src'] = $this->ReadPropertyString('MQTTTopic') . '/getComponents/' . $this->InstanceID;
        $Payload['method'] = 'Shelly.GetComponents';
        //"config" zusätzlich zu "status": liefert u.a. den vom Nutzer auf dem Gerät vergebenen
        //Namen pro Kanal (z.B. "Waschmaschine" bei switch:0), bei dynamischen Komponenten Optionen/
        //Min/Max - siehe getComponentConfigs()/getPhysicalComponentName()/getDynamicComponentMetadata().
        $Payload['params'] = ['include' => ['status', 'config'], 'offset' => $offset];
        $this->sendMQTT($Topic, json_encode($Payload, JSON_UNESCAPED_SLASHES));
    }

    private function getDynamicComponentMetadata($component, $channel)
    {
        if (!in_array($component, self::$dynamicComponentTypes, true)) {
            return null;
        }
        $configs = json_decode($this->GetBuffer('componentConfigs'), true);
        $entry = is_array($configs) ? ($configs[$component . ':' . $channel] ?? null) : null;
        return is_array($entry) ? $entry : null;
    }

    // Gerätename als Präfix für physische Komponenten
    // Anders als getDynamicComponentMetadata() (Name ERSETZT den generischen Namen komplett, nur
    // für boolean/number/enum/text/presencezone) wird der Gerätename hier nur als PRÄFIX vor den
    // generischen Feldnamen gesetzt (z.B. "Waschmaschine - Active power" statt nur "Active power")
    // - für "normale" physische Komponenten wie switch/cover/em/pm1/light/rgb, die MEHRERE
    // Unterfelder pro Kanal haben. Ein kompletter Ersatz würde dort wie bei den dynamischen
    // Komponenten alle Unterfelder gleich benennen (der pm1-Namenskollisions-Bug von früher in der
    // Session) - das Präfix behält die Unterscheidung (Active power/Voltage/...) bei gleichzeitiger
    // Zuordnung zum richtigen Gerät/Kanal. 'object' und die dynamischen Typen sind ausgenommen (die
    // haben ihre eigene, passendere Namenslogik). Der Name stammt aus 'componentConfigs'.
    private function getPhysicalComponentName($component, $channel)
    {
        if (in_array($component, self::$dynamicComponentTypes, true) || $component == 'object' || $component == 'bthomesensor') {
            return null;
        }
        $configs = json_decode($this->GetBuffer('componentConfigs'), true);
        if (!is_array($configs)) {
            return null;
        }
        $key = $component . ':' . $channel;
        $name = $configs[$key]['name'] ?? null;
        //BLU-Geräte ohne Namen: MAC-Adresse als Präfix (wie bei deren Sensoren).
        if (($name === null || $name === '') && ($component == 'bthomedevice' || $component == 'blutrv')) {
            return $this->bthomeUnnamedDeviceName($key);
        }
        return ($name !== null && $name !== '') ? $name : null;
    }

    //Hat die Komponente am Gerät nur einen Kanal (switch:0, aber nicht zusätzlich switch:1)? Nur dann ist der Kanalname im
    //Variablennamen eine Einstellung. Das BLU-Gerät (bthomedevice) und der Thermostat (blutrv) haben das Präfix (Name oder MAC-Adresse)
    //immer, außer in der Instanz ShellyBLUDevice (siehe deviceNamePrefixIsOptional()): Dort ist das Gerät das einzige der Instanz.
    //Ohne bekannte Konfiguration des Geräts: false.
    private function hasSingleChannel($component): bool
    {
        if (in_array($component, ['bthomedevice', 'blutrv'], true)) {
            return $this->deviceNamePrefixIsOptional();
        }
        $configs = json_decode($this->GetBuffer('componentConfigs'), true);
        if (!is_array($configs)) {
            return false;
        }
        $channels = 0;
        foreach (array_keys($configs) as $key) {
            if (preg_match('/^' . preg_quote((string) $component, '/') . ':\d+$/', (string) $key)) {
                $channels++;
            }
        }
        return $channels <= 1;
    }

    //Ob der Kanalname den Variablennamen vorangestellt wird: Bei mehreren Kanälen derselben Komponente (switch:0, switch:1, ...)
    //immer, denn nur er unterscheidet die Variablen. Gibt es nur einen Kanal, entfällt er (der Name der Instanz sagt, welches
    //Gerät gemeint ist), außer die Einstellung "AddChannelName" ist an. Beim Anlegen gilt der Name sofort, bestehende Variablen
    //benennt registerComponentVariables() um, wenn der Nutzer die Einstellung ändert.
    private function useChannelNamePrefix($component): bool
    {
        return $this->channelNameSetting() || !$this->hasSingleChannel($component);
    }

    //Generischer Zugriff auf ein einzelnes Feld aus der Geräte-Config einer Komponente (z.B.
    //"ct_range" bei cct) - liefert null, falls (noch) keine Config vorliegt oder das Feld nicht
    //existiert. Nutzt dieselbe componentConfigs-Quelle wie getPhysicalComponentName().
    private function getComponentConfigField($component, $channel, $configKey)
    {
        $configs = json_decode($this->GetBuffer('componentConfigs'), true);
        $key = $component . ':' . $channel;
        return $configs[$key][$configKey] ?? null;
    }

    private function registerComponentVariables()
    {
        $allVariables = json_decode($this->GetBuffer('variableList'), true);

        //Bei "object" ist die Zahl (z.B. "200") die interne Shelly-Komponenten-ID, kein echter
        //Kanal wie bei switch:0/switch:1 - deshalb nur anhängen, wenn tatsächlich MEHRERE
        //object-Komponenten auf demselben Gerät existieren (sonst z.B. "Phase A voltage 200"
        //bei nur einer einzigen Instanz unnötig).
        $objectChannels = [];
        foreach ($allVariables as $variable) {
            if (explode('.', $variable['CleanKeyPath'])[0] == 'object') {
                $objectChannels[$variable['Channel']] = true;
            }
        }
        $multipleObjectChannels = count($objectChannels) > 1;

        //Hat der Nutzer die Einstellung "Kanalname" geändert, werden die vorhandenen Variablen umbenannt (nicht gelöscht und neu angelegt).
        $channelNameMode = $this->channelNameSetting() ? '1' : '0';
        $appliedMode = $this->ReadAttributeString('ChannelNameApplied');
        $renameChannelNames = $appliedMode !== '' && $appliedMode !== $channelNameMode;

        foreach ($allVariables as $variable) {
            $tmpComponent = $this->getValueByKeyPath($variable['CleanKeyPath']);
            if (!$variable['actionWithExtraVariable']) {
                $base = explode('.', $variable['CleanKeyPath'])[0];
                if ($tmpComponent != null) {
                    //Erst übersetzen, DANN die Kanalnummer anhängen - Translate() macht exakte
                    //String-Treffer, eine kombinierte Zeichenkette wie "Temperature 100" bräuchte
                    //sonst einen eigenen Locale-Eintrag pro Kanalnummer (siehe Kommentar bei
                    //createVariableListForForm() für ein Beispiel, wo das gefehlt hat).
                    $name = $this->Translate($tmpComponent['name']);
                    if ($variable['Channel'] > 0 && ($base != 'object' || $multipleObjectChannels)) {
                        $name = $this->Translate($tmpComponent['name']) . ' ' . $variable['Channel'];
                    }
                }
                $presentation = $tmpComponent['presentation'];
                $variableType = $tmpComponent['type'];
                //Der Name, den die Variable mit der anderen Einstellung "Kanalname" bzw. "Gerätename" hätte (null = die Einstellung ändert hier nichts).
                $otherName = null;
                if (substr($variable['CleanKeyPath'], -6) == '.fault') {
                    $presentation = $this->faultPresentation();
                }
                //BTHome-Sensorwert: Typ, Name und Darstellung je nach Objekt (siehe libs/BTHomeObjects.php).
                if ($variable['CleanKeyPath'] == 'bthomesensor.value') {
                    $sensorVariable = $this->getBTHomeSensorVariable('bthomesensor:' . $variable['Channel']);
                    $variableType = $sensorVariable['type'];
                    $presentation = $sensorVariable['presentation'];
                    $name = $sensorVariable['name'];
                    if ($this->deviceNamePrefixIsOptional()) {
                        $otherName = $this->getBTHomeSensorVariable('bthomesensor:' . $variable['Channel'], !$this->bthomeNamePrefixEnabled())['name'];
                    }
                } elseif (in_array($variable['CleanKeyPath'], ['bthomedevice.button', 'bthomedevice.button2', 'bthomedevice.button3', 'bthomedevice.button4'], true)) {
                    $presentation = $this->bthomeButtonPresentation();
                } elseif ($variable['CleanKeyPath'] == 'bthomedevice.dial') {
                    $presentation = $this->bthomeDialPresentation();
                } elseif (in_array($variable['CleanKeyPath'], ['ledstrip.effect', 'ledstrip.palette'], true)) {
                    //Auswahl mit den Effekten bzw. Paletten des Geräts, solange sie fehlen bleibt die Texteingabe.
                    $presentation = $this->ledStripPresentation($variable['CleanKeyPath'], $variable['Channel']) ?? $presentation;
                } elseif ($variable['CleanKeyPath'] == 'bthomesensor.last_updated_ts') {
                    //Zeitstempel eines Sensors: Sensorname voranstellen statt der Kanalnummer
                    $name = $this->getBTHomeSensorVariable('bthomesensor:' . $variable['Channel'])['name'] . ' - ' . $this->Translate($tmpComponent['name']);
                    if ($this->deviceNamePrefixIsOptional()) {
                        $otherName = $this->getBTHomeSensorVariable('bthomesensor:' . $variable['Channel'], !$this->bthomeNamePrefixEnabled())['name'] . ' - ' . $this->Translate($tmpComponent['name']);
                    }
                }
                $isWritable = true;
                $dynamicEnumOptions = null;

                // dynamisch angelegte Komponenten: Name/Optionen/Min-Max-Einheit/Schreibschutz vom Gerät übernehmen
                $componentMetadata = $this->getDynamicComponentMetadata($base, $variable['Channel']);
                if ($componentMetadata != null) {
                    if (array_key_exists('name', $componentMetadata) && $componentMetadata['name'] != '') {
                        //presencezone hat pro Zone mehrere Felder (value/num_objects), aber nur
                        //EINEN Zonennamen - Namen kombinieren statt ersetzen, sonst heißen
                        //"Zone Presence" und "Objects in Zone" beide nur noch z.B. "Room".
                        if (in_array($base, ['presencezone', 'camerazone'], true)) {
                            $name = $componentMetadata['name'] . ' (' . $this->Translate($tmpComponent['name']) . ')';
                        } else {
                            //Translate() ist ein No-Op für Strings ohne passenden Locale-Eintrag
                            //(z.B. ein vom Nutzer frei vergebener Name wie "Trockner" bleibt
                            //unverändert) - für Shelly-Werksnamen wie "Power supply"/"Position"
                            //greift die Übersetzung dann aber korrekt.
                            $name = $this->Translate($componentMetadata['name']);
                        }
                    }
                    if ($base == 'enum' && array_key_exists('options', $componentMetadata)) {
                        //config.meta.ui.titles liefert schönere Anzeigetexte pro Optionswert
                        //(z.B. "charger_free" -> "Free") - falls nicht vorhanden, Rohwert als
                        //Fallback nutzen.
                        $titles = $componentMetadata['meta']['ui']['titles'] ?? [];
                        //Die Optionen werden erst NACH der Entscheidung ENUMERATION/VALUE_PRESENTATION
                        //(siehe unten) aufgebaut, weil die beiden Darstellungen unterschiedliche
                        //Felder pro Option kennen.
                        $dynamicEnumOptions = [];
                        foreach ($componentMetadata['options'] as $optionValue) {
                            $dynamicEnumOptions[] = [
                                'Value'   => $optionValue,
                                'Caption' => $this->Translate($titles[$optionValue] ?? $optionValue),
                            ];
                        }
                    }

                    //Number: Min/Max/Einheit/Step vom Gerät übernehmen, falls vorhanden (z.B.
                    //"Current limit" 6-16 A). Step liefert nicht jedes Gerät (z.B. WaterValve
                    //schon, EV-Charger nicht) - Fallback auf 1, wenn nicht vorhanden, statt
                    //Symcons eigenen (unbekannten) Default zu nutzen.
                    if ($base == 'number') {
                        if (array_key_exists('min', $componentMetadata)) {
                            $presentation['MIN'] = $componentMetadata['min'];
                        }
                        if (array_key_exists('max', $componentMetadata)) {
                            $presentation['MAX'] = $componentMetadata['max'];
                        }
                        $unit = $componentMetadata['meta']['ui']['unit'] ?? '';
                        if ($unit != '') {
                            $presentation['SUFFIX'] = ' ' . $unit;
                        }
                        $presentation['STEP_SIZE'] = $componentMetadata['meta']['ui']['step'] ?? 1;
                    }

                    //Manche dynamisch angelegten Komponenten sind schreibgeschützt (z.B. "Session energy" oder
                    //"Charger state" bei einem Shelly EV-Charger, access "cr" statt "crw") - dort darf
                    //keine Aktion angeboten werden, auch wenn der generische Typ (number/enum/...)
                    //normalerweise eine action hat.
                    if (array_key_exists('access', $componentMetadata) && strpos($componentMetadata['access'], 'w') === false) {
                        $isWritable = false;
                    }
                }

                // Gerätename als Präfix für physische Komponenten
                $physicalName = $this->getPhysicalComponentName($base, $variable['Channel']);
                //Kanalname als Präfix nur bei mehreren Kanälen oder wenn eingestellt (siehe useChannelNamePrefix()).
                $namePrefix = ($physicalName != null && $this->useChannelNamePrefix($base)) ? $physicalName : null;
                if ($namePrefix != null) {
                    $name = $namePrefix . ' - ' . $this->Translate($tmpComponent['name']);
                } elseif ($physicalName != null) {
                    //Nur ein Kanal: Name der Komponente statt des Namens mit Kanalnummer.
                    $name = $this->Translate($tmpComponent['name']);
                }
                //Der Name, den die Variable mit der anderen Einstellung hätte (nur wenn die Einstellung hier etwas ändert).
                if ($physicalName != null && $this->hasSingleChannel($base)) {
                    $otherName = $namePrefix != null ? $this->Translate($tmpComponent['name']) : $physicalName . ' - ' . $this->Translate($tmpComponent['name']);
                }
                //Gerät mit mehreren Tasten: die erste heißt "Taste 1".
                if ($variable['CleanKeyPath'] == 'bthomedevice.button' && $this->bthomeDeviceButtonCount('bthomedevice:' . $variable['Channel']) > 1) {
                    $name = ($namePrefix != null ? $namePrefix . ' - ' : '') . $this->Translate('Button') . ' 1';
                    if ($physicalName != null && $this->hasSingleChannel($base)) {
                        $otherName = ($namePrefix != null ? '' : $physicalName . ' - ') . $this->Translate('Button') . ' 1';
                    }
                }

                // CCT-Farbtemperaturbereich vom Gerät übernehmen
                // Shelly meldet den unterstützten Kelvin-Bereich direkt in der Komponenten-Config
                // ("ct_range": [min, max]) - anders als bei Cover/Light/RGB-Brightness (immer fest
                // 0-100%, laut API-Doku geprüft) ist das bei CCT tatsächlich geräteabhängig. Nur
                // das "ct"-Feld braucht das, nicht "output"/"brightness" desselben cct-Kanals -
                // deshalb exakter CleanKeyPath-Match statt nur $base == 'cct'.
                if (in_array($variable['CleanKeyPath'], ['cct.ct', 'rgbcct.ct'], true)) {
                    $ctRange = $this->getComponentConfigField($base, $variable['Channel'], 'ct_range');
                    if (is_array($ctRange) && count($ctRange) == 2) {
                        $presentation['MIN'] = $ctRange[0];
                        $presentation['MAX'] = $ctRange[1];
                    }
                }

                // BLU TRV Zieltemperaturbereich vom Gerät übernehmen
                // Shelly meldet min/max Zieltemperatur direkt in der Komponenten-Config
                // ("min_target_C"/"max_target_C", Doku-Default 5-35°C) - der bisher hartkodierte
                // Bereich in components.php (5-30) war laut Doku ungenau (30 statt 35). Nur das
                // "target_C"-Feld braucht das, nicht "current_C"/"pos" desselben blutrv-Kanals.
                if ($variable['CleanKeyPath'] == 'blutrv.target_C') {
                    $minTargetC = $this->getComponentConfigField('blutrv', $variable['Channel'], 'min_target_C');
                    $maxTargetC = $this->getComponentConfigField('blutrv', $variable['Channel'], 'max_target_C');
                    if ($minTargetC !== null) {
                        $presentation['MIN'] = $minTargetC;
                    }
                    if ($maxTargetC !== null) {
                        $presentation['MAX'] = $maxTargetC;
                    }
                }

                //Schreibfähige Präsentationen (Slider/Switch/Enumeration/Value Input) verlangen
                //laut Symcon zwingend eine konfigurierte Variablenaktion - ohne EnableAction()
                //(z.B. bei schreibgeschützten Komponenten wie "Session energy") würde
                //MaintainVariable() sonst eine inkompatible Darstellung anlegen ("Diese Darstellung
                //ist nur für Variablen [mit/ohne] eine Variablenaktion verfügbar"). Fällt in diesem
                //Fall auf die nicht-schreibfähige VALUE_PRESENTATION zurück, die bereits gesetzten
                //OPTIONS/SUFFIX/MIN/MAX bleiben dabei erhalten (VALUE_PRESENTATION unterstützt
                //OPTIONS genauso, siehe z.B. die "Reachable"-Variable in Create()).
                $writeOnlyPresentations = [VARIABLE_PRESENTATION_SLIDER, VARIABLE_PRESENTATION_SWITCH, VARIABLE_PRESENTATION_ENUMERATION, VARIABLE_PRESENTATION_VALUE_INPUT];
                if (!$isWritable && in_array($presentation['PRESENTATION'], $writeOnlyPresentations, true)) {
                    $presentation['PRESENTATION'] = VARIABLE_PRESENTATION_VALUE_PRESENTATION;
                    //Nur der Slider kennt Schrittweite und Farbverlauf: In der Darstellung "Wert" meldet Symcon sie als nicht definiert
                    //("Parameter STEP_SIZE is not defined for this presentation") und legt die Variable nicht an.
                    unset($presentation['STEP_SIZE'], $presentation['GRADIENT_TYPE'], $presentation['CUSTOM_GRADIENT']);
                }

                //Optionen der dynamischen Enum-Komponente (siehe oben) je nach endgültiger Darstellung:
                //- ENUMERATION kennt pro Option laut Symcon-Doku nur Value/Caption/IconActive/IconValue/
                //  Color - alles andere meldet Symcon als "unknown sub-parameters".
                //- VALUE_PRESENTATION (schreibgeschützt) kennt ColorActive/ColorValue, und sein
                //  Formular verlangt zusätzlich bei JEDEM Eintrag auch ContentColorActive/
                //  ContentColorValue - fehlen die, gibt's "Undefined array key"-Warnungen und ein
                //  ungültiges Formular (live beobachtet bei der EV-Charger-Wallbox).
                if ($dynamicEnumOptions !== null) {
                    $options = [];
                    foreach ($dynamicEnumOptions as $option) {
                        if ($presentation['PRESENTATION'] == VARIABLE_PRESENTATION_ENUMERATION) {
                            $options[] = $option + [
                                'IconActive' => false,
                                'IconValue'  => '',
                                'Color'      => -1,
                            ];
                        } else {
                            $options[] = $option + [
                                'IconActive'         => false,
                                'IconValue'          => '',
                                'ColorActive'        => false,
                                'ColorValue'         => -1,
                                'ContentColorActive' => false,
                                'ContentColorValue'  => -1,
                            ];
                        }
                    }
                    $presentation['OPTIONS'] = json_encode($options);
                }

                //Legt alle Variablen an, wenn diese in der Liste aktiv geschaltet wurden.
                $this->MaintainVariable($variable['Ident'], $name, $variableType, $presentation, 0, $variable['Selected']);
                //Einstellung "Kanalname" geändert: Eine Variable, die noch den Namen der alten Einstellung trägt, bekommt den neuen. Hat der
                //Nutzer den Namen selbst geändert, bleibt er. Der Nutzer löst das selbst mit der Einstellung aus und wird im Formular darauf
                //hingewiesen: Label "Note: If you change this setting, existing variables ... are renamed" unter der Checkbox
                //"AddChannelName" in ShellyDevice/form.json und ShellyComponent/form.json (Namen werden sonst nur beim Anlegen gesetzt).
                if ($renameChannelNames && $otherName !== null && $variable['Selected']) {
                    $variableID = @$this->GetIDForIdent((string) $variable['Ident']);
                    if ($variableID && IPS_GetName($variableID) === $otherName) {
                        IPS_SetName($variableID, $name);
                    }
                }
                //Fehler/Störung: frühere Versionen nannten sie bei jeder Komponente gleich ("Fehler", "Störung"), jetzt steht die
                //Komponente im Namen. MaintainVariable() setzt den Namen nur beim Anlegen, deshalb den alten Standardnamen umbenennen.
                $this->renameOldErrorVariable((string) $variable['Ident'], $variable['Channel'], $physicalName, $name);
                //BTHome-Sensorvariablen: automatisch vergebenen Namen merken, damit er später (wenn die Objektinfos
                //eintreffen) nur umbenannt wird, solange der Nutzer ihn nicht geändert hat.
                if (strpos($variable['Ident'], 'bthomesensor_') === 0) {
                    $this->rememberBTHomeAutoName($variable['Ident'], $name);
                }
                //Wenn die Komponetene eine Aktion besitzt, wird EnableAction aufgerufen
                if (array_key_exists('action', $tmpComponent) && $isWritable) {
                    $this->EnableAction($variable['Ident']);
                } elseif ($variable['CleanKeyPath'] == 'blutrv.current_C') {
                    //Frühere Versionen setzten damit die externe Temperatur (jetzt die Variable ext_C), die Aktion entfällt.
                    $this->DisableAction($variable['Ident']);
                }
            } else {
                //Mit Extra Action Variable - sprich wenn die Komponente mehrere Variablen zum bedienen hat z.B. Helligkeit in % und Dim down, Dim up, Dim stop
                if (array_key_exists('actionWithExtraVariable', $tmpComponent)) {
                    $name = $this->Translate($tmpComponent['actionWithExtraVariable']['name']);
                    if ($variable['Channel'] > 0) {
                        $name = $this->Translate($tmpComponent['actionWithExtraVariable']['name']) . ' ' . $variable['Channel'];
                    }
                    $this->MaintainVariable($variable['Ident'], $name, $tmpComponent['actionWithExtraVariable']['type'], $tmpComponent['actionWithExtraVariable']['presentation'], 0, $variable['Selected']);
                    $this->EnableAction($variable['Ident']);
                }
            }
        }
        //Stand merken - aber erst, wenn die Konfiguration des Geräts bekannt war, sonst wäre die Umbenennung verpasst.
        $configs = json_decode($this->GetBuffer('componentConfigs'), true);
        if (is_array($configs) && count($configs) > 0) {
            if ($appliedMode !== $channelNameMode) {
                $this->WriteAttributeString('ChannelNameApplied', $channelNameMode);
            }
            //Ob die Checkbox "Kanalname" bei diesem Gerät etwas ändert: fürs Formular nach einem Neustart (siehe channelNameOptionRelevant()).
            $relevant = $this->channelNameOptionRelevantFor($configs) ? '1' : '0';
            if ($this->ReadAttributeString('ChannelNameRelevant') !== $relevant) {
                $this->WriteAttributeString('ChannelNameRelevant', $relevant);
            }
        }
    }

    ################### Test für Liste mit Variablen um diese aktivieren / deaktivieren zu können.

    private function createVariableListForForm($allComponentsFromShelly, $component = '', $channel = '')
    {
        $variableList = [];

        //Alte Liste laden, um die aktuellen Einstellungen (Selected / Zeroing) zu übernehmen
        $oldList = json_decode($this->ReadPropertyString('VariableList'), true);

        // Map zur schnellen Suche: Ident => Selected-Wert / Ident => Zeroiung
        $oldMap = [];
        foreach ($oldList as $item) {
            if (!empty($item['Ident'])) {
                $oldIdent = $this->normalizeSavedIdent((string) $item['Ident']);
                $oldMap[$oldIdent]['selected'] = $item['Selected'];
                $oldMap[$oldIdent]['zeroing'] = $item['Zeroing'];
            }
        }

        //Immer die Event Komponenten hinzufügen!
        array_push($allComponentsFromShelly, 'events:0.component', 'events:0.event');

        //BTHome: Tasten- und Rad-Variablen (Taste 1 bis 4, Rad) nur für BLU-Geräte, bei denen sie bekannt sind (siehe bthomeButtonLeafPaths()).
        foreach ($allComponentsFromShelly as $entry) {
            if (preg_match('/^(bthomedevice:\d+)\./', $entry, $deviceMatch)) {
                foreach ($this->bthomeButtonLeafPaths($deviceMatch[1]) as $buttonPath) {
                    if (!in_array($buttonPath, $allComponentsFromShelly, true)) {
                        $allComponentsFromShelly[] = $buttonPath;
                    }
                }
            }
        }

        //Eingänge vom Typ "button": keine Variable "Eingangsstatus", dafür die Tasten-Variable (siehe adjustInputLeafPaths()).
        $allComponentsFromShelly = $this->adjustInputLeafPaths($allComponentsFromShelly);
        //Thermostat: die Variable "Externe Temperatur" gibt es nicht im Status des Geräts (siehe adjustTrvLeafPaths()).
        $allComponentsFromShelly = $this->adjustTrvLeafPaths($allComponentsFromShelly);
        //BLU-Gerät mit Temperatur, Luftfeuchtigkeit und Wind: berechnete Variablen (siehe adjustBTHomeDerivedLeafPaths()).
        $allComponentsFromShelly = $this->adjustBTHomeDerivedLeafPaths($allComponentsFromShelly, (string) $component, (string) $channel);

        //Mit 'alwaysCreate' markierte Definitionen auch anlegen, wenn die Antwort das Feld nicht enthält
        //(z.B. Cury mit leerem Fach: "left": null) - siehe getAlwaysCreatedLeafPaths().
        foreach ($this->getAlwaysCreatedLeafPaths($allComponentsFromShelly) as $path) {
            if (!in_array($path, $allComponentsFromShelly, true)) {
                $allComponentsFromShelly[] = $path;
            }
        }

        //Bei "object" ist die Zahl (z.B. "200") die interne Shelly-Komponenten-ID, kein echter
        //Kanal wie bei switch:0/switch:1 - deshalb nur anhängen, wenn tatsächlich MEHRERE
        //object-Komponenten auf demselben Gerät existieren.
        $objectChannels = [];
        foreach ($allComponentsFromShelly as $entry) {
            $entryCleaned = $this->cleanComponentPath($entry);
            if ($entryCleaned['base'] == 'object') {
                $objectChannels[$entryCleaned['number']] = true;
            }
        }
        $multipleObjectChannels = count($objectChannels) > 1;

        foreach ($allComponentsFromShelly as $entry) {
            $componentsFromShellyResult = $this->cleanComponentPath($entry);

            //BLU-Geräte (bthomedevice) und ihre Sensoren (bthomesensor) gehören in die Instanz ShellyBLUDevice, nicht in das
            //komplette Gerät (Gateway, Component leer). Der Thermostat (blutrv) bleibt.
            if ($component == '' && in_array($componentsFromShellyResult['base'], ['bthomedevice', 'bthomesensor'], true)) {
                continue;
            }

            //Standardwerte für jeden Eintrag neu setzen: "Selected" an, "Zeroing" aus. Ein Eintrag, der in der gespeicherten Liste
            //fehlt (z.B. nach einem Update neu dazugekommen), darf nicht den Zustand des vorherigen übernehmen - sonst würden
            //nach einer abgewählten Variable alle folgenden Variablen abgewählt und von MaintainVariable() gelöscht.
            $selected = true;
            $zeroing = false;

            // Überprüfen, ob der Ident in der alten Liste vorhanden ist
            if (!empty($componentsFromShellyResult['ident']) && isset($oldMap[$componentsFromShellyResult['ident']])) {
                // Falls der Ident in der alten Liste existiert, den "Selected"-Wert übernehmen
                $selected = $oldMap[$componentsFromShellyResult['ident']]['selected'];
                $zeroing = $oldMap[$componentsFromShellyResult['ident']]['zeroing'];
            }

            $tmpComponent = $this->getValueByKeyPath($componentsFromShellyResult['clean']);
            //Nur echte Variablendefinitionen (mit 'type'): Zeigt der Pfad auf ein Zwischenelement der
            //Definition (z.B. cury.slots.left bei leerem Fach, Wert null), gibt es keine Variable dazu.
            if (is_array($tmpComponent) && array_key_exists('type', $tmpComponent)) {
                $name = $tmpComponent['name'];
                //Bei "object" ist die Zahl (z.B. "200") die interne Shelly-Komponenten-ID, kein
                //echter Kanal wie bei switch:0/switch:1 - deshalb hier ausgenommen (sonst z.B.
                //"Phase A voltage 200" statt "Phase A voltage"), außer es gibt tatsächlich
                //mehrere object-Komponenten auf diesem Gerät.
                if ($componentsFromShellyResult['number'] > 0 && ($componentsFromShellyResult['base'] != 'object' || $multipleObjectChannels)) {
                    //Erst übersetzen, DANN die Kanalnummer anhängen - Translate() macht exakte
                    //String-Treffer, eine kombinierte Zeichenkette wie "Temperature 100" bräuchte
                    //sonst einen eigenen Locale-Eintrag pro Kanalnummer (z.B. bei einer
                    //Smart WaterValve mit temperature:100 gefehlt - "Temperature 100" blieb
                    //unübersetzt, weil nur "Temperature" allein einen Locale-Eintrag hatte).
                    $name = $this->Translate($tmpComponent['name']) . ' ' . $componentsFromShellyResult['number'];
                }

                // dynamisch angelegte Komponenten: Name vom Gerät übernehmen
                $componentMetadata = $this->getDynamicComponentMetadata($componentsFromShellyResult['base'], $componentsFromShellyResult['number']);
                if ($componentMetadata != null && array_key_exists('name', $componentMetadata) && $componentMetadata['name'] != '') {
                    //presencezone hat pro Zone mehrere Felder (value/num_objects), aber nur
                    //EINEN Zonennamen - Namen kombinieren statt ersetzen, sonst heißen
                    //"Zone Presence" und "Objects in Zone" beide nur noch z.B. "Room".
                    if (in_array($componentsFromShellyResult['base'], ['presencezone', 'camerazone'], true)) {
                        $name = $componentMetadata['name'] . ' (' . $this->Translate($tmpComponent['name']) . ')';
                    } else {
                        $name = $componentMetadata['name'];
                    }
                }

                //BTHome-Sensorwert: Name wie bei der Variable (Gerät/MAC - Objektname)
                if ($componentsFromShellyResult['clean'] == 'bthomesensor.value') {
                    $name = $this->getBTHomeSensorVariable('bthomesensor:' . $componentsFromShellyResult['number'])['name'];
                } elseif ($componentsFromShellyResult['clean'] == 'bthomesensor.last_updated_ts') {
                    $name = $this->getBTHomeSensorVariable('bthomesensor:' . $componentsFromShellyResult['number'])['name'] . ' - ' . $this->Translate($tmpComponent['name']);
                }

                // Gerätename als Präfix für physische Komponenten
                $physicalName = $this->getPhysicalComponentName($componentsFromShellyResult['base'], $componentsFromShellyResult['number']);
                if ($physicalName != null) {
                    $name = $this->useChannelNamePrefix($componentsFromShellyResult['base']) ? $physicalName . ' - ' . $this->Translate($tmpComponent['name']) : $this->Translate($tmpComponent['name']);
                }

                //BTHome: Taster-Sensoren (ohne Status-Wert) bekommen keine Variablen - der Tastendruck steht in der Variable
                //des BLU-Geräts (bthomedevice.button).
                if ($componentsFromShellyResult['base'] == 'bthomesensor' && $this->isBTHomeButtonSensorKey('bthomesensor:' . $componentsFromShellyResult['number'])) {
                    continue;
                }

                //BTHome: Eine Instanz für ein BLU-Gerät (bthomedevice:N) enthält auch alle Sensoren (bthomesensor:M) mit
                //derselben MAC-Adresse und - bei einem Thermostat - die Variablen des blutrv (mit den Aktionen).
                $isSensorOfSelectedBTHomeDevice = $component == 'bthomedevice' && in_array($componentsFromShellyResult['base'], ['bthomesensor', 'blutrv'], true) && $this->bthomeComponentBelongsToDevice($componentsFromShellyResult['base'] . ':' . $componentsFromShellyResult['number'], 'bthomedevice:' . $channel);
                //RSSI und Batterie hat der Thermostat (blutrv) genauso wie das BLU-Gerät - nur einmal anlegen.
                if ($isSensorOfSelectedBTHomeDevice && in_array($componentsFromShellyResult['clean'], ['blutrv.rssi', 'blutrv.battery'], true)) {
                    continue;
                }
                //Sensoren, die eine Variable des Geräts bzw. des Thermostats doppeln (Batterie, Ziel-/externe Temperatur).
                if ($isSensorOfSelectedBTHomeDevice && $componentsFromShellyResult['base'] == 'bthomesensor' && $this->bthomeSensorDuplicatesDeviceVariable('bthomesensor:' . $componentsFromShellyResult['number'], 'bthomedevice:' . $channel)) {
                    continue;
                }

                if (($componentsFromShellyResult['base'] == $component && $componentsFromShellyResult['number'] == $channel) || $componentsFromShellyResult['base'] == $component && $componentsFromShellyResult['number'] == '' || $component == '' && $channel == '' || $isSensorOfSelectedBTHomeDevice) {
                    $variableList[] = [
                        'Name'                        => $this->Translate($name),
                        'Ident'                       => $componentsFromShellyResult['ident'],
                        'CleanKeyPath'                => $componentsFromShellyResult['clean'],
                        'Channel'                     => $componentsFromShellyResult['number'],
                        'actionWithExtraVariable'     => false,
                        'Selected'                    => $selected,
                        'Zeroing'                     => $zeroing
                    ];
                    //Mit Extra Action Variable - sprich wenn die Komponente mehrere Variablen zum bedienen hat z.B. Helligkeit in % und Dim down, Dim up, Dim stop
                    if (array_key_exists('actionWithExtraVariable', $tmpComponent)) {
                        $name = $tmpComponent['actionWithExtraVariable']['name'];
                        if ($componentsFromShellyResult['number'] > 0) {
                            //Erst übersetzen, DANN die Kanalnummer anhängen - siehe Kommentar oben.
                            $name = $this->Translate($tmpComponent['actionWithExtraVariable']['name']) . ' ' . $componentsFromShellyResult['number'];
                        }
                        $extraIdent = $componentsFromShellyResult['ident'] . '_ExtraAction';

                        $variableList[] = [
                            'Name'                        => $this->Translate($name),
                            'Ident'                       => $extraIdent,
                            'CleanKeyPath'                => $componentsFromShellyResult['clean'],
                            'Channel'                     => $componentsFromShellyResult['number'],
                            'actionWithExtraVariable'     => true,
                            'Selected'                    => $selected,
                            'Zeroing'                     => $zeroing
                        ];
                    }
                }
            }
        }
        $this->SendDebug('variableList', $variableList, 0);
        //Setze variableList in Buffer, für GetConfiguration Form & zum Anlegen der Variablen
        $this->SetBuffer('variableList', json_encode($variableList));
        //Zusätzlich als Attribut: Der Buffer ist nach einem Neustart leer, die Property gefüllt nur, wenn das Formular einmal gespeichert
        //wurde (das Modul schreibt sie nicht selbst). Siehe variableListValues().
        $encodedList = json_encode($variableList);
        if ($encodedList !== $this->ReadAttributeString('VariableListCache')) {
            $this->WriteAttributeString('VariableListCache', $encodedList);
        }
    }
}

