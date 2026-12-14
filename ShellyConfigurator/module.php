<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/MQTTHelper.php';
require_once __DIR__ . '/../libs/ShellyRPCHelper.php';
require_once __DIR__ . '/../libs/ShellyFirmware.php';
require_once __DIR__ . '/../libs/ShellyDeviceSettings.php';
require_once __DIR__ . '/../libs/ShellyModels.php';
require_once __DIR__ . '/../libs/DebugHelperStrict.php';
require_once __DIR__ . '/../libs/components.php';
require_once __DIR__ . '/../libs/ComponentDefinitionHelper.php';
require_once __DIR__ . '/../libs/BTHomeModels.php';
const GUID_SHELLY_DEVICE = '{86104D43-1A2F-EFA8-CB86-EBE8979F8D1A}';
const GUID_SHELLY_XT1DEVICE = '{88774A56-2453-2EEC-24F5-BBC37D63B506}';
const GUID_SHELLY_COMOPONENT_DEVICE = '{50980B9E-BB37-7C7A-FDBD-A823BC53C8EF}';
const GUID_SHELLY_BLU_DEVICE = '{CA77258B-0517-49FE-AC93-562122342AED}';
const GUID_SHELLY_IR_DEVICE = '{A919CFDB-B734-4EBB-960C-B78B55AFD8E4}';

class ShellyConfigurator extends IPSModuleStrict
{
    use Components;
    use ComponentDefinitionHelper;
    use MQTTHelper;
    use ShellyModels;
    use BTHomeModels;
    use StrictDebugHelper;
    use ShellyRPCHelper;
    use ShellyFirmware;
    use ShellyDeviceSettings;

    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
        //Der MQTT-Server/-Client wird bei IPSModuleStrict automatisch über die Kompatibilität (parentRequirements
        //in der module.json) von der Verwaltungskonsole verbunden - ConnectParent() gibt es dort nicht mehr.
        $this->RegisterAttributeString('Shellies', '{}');
        $this->RegisterAttributeString('FirmwareStatus', '{}');
        $this->RegisterAttributeString('FirmwareUpdates', '{}');
    }

    public function Destroy(): void
    {
        //Never delete this line!
        parent::Destroy();
    }

    public function ApplyChanges(): void
    {
        //Never delete this line!
        parent::ApplyChanges();

        $this->setReceiveFilter();
    }

    public function GetConfigurationForm(): string
    {
        $Form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        $this->getShellies();
        $this->cleanupFirmwareUpdates();
        $this->setReceiveFilter();
        if (floatval(IPS_GetKernelVersion()) < 5.3) {
            return json_encode($Form);
        }
        //Position der Formularelemente über ihren Namen (nicht über feste Zahlen, damit ein neues Element im Formular nichts verschiebt).
        $position = [];
        foreach ($Form['actions'] as $index => $element) {
            if (isset($element['name'])) {
                $position[$element['name']] = $index;
            }
        }
        //Diese Liste liegt in einem aufklappbaren Bereich.
        $this->setListValues($Form['actions'], 'mDNSConfigurator', $this->getFormForMdnsDevices());

        $Shellies = (json_decode((string) $this->ReadAttributeString('Shellies'), true) ?: []); //$this->findShellysOnNetwork();
        $Values = [];

        $Form['actions'][$position['DiscoverInfo']]['visible'] = count($Shellies) == 0;

        //Eindeutige ID je Gerätezeile - die Komponenten verweisen darüber per "parent" auf ihr Gerät.
        $idCount = 0;

        if (count($Shellies) > 0) {
            //Phase 1: Komponentenlisten aller Geräte mit gültigem Modell einsammeln. Shelly.GetComponents ist die
            //einzige Quelle (inkl. BLU TRVs, dynamischer Komponenten und Add-on-Sensoren wie bei The Pill, die in
            //Shelly.GetStatus fehlen). Die Antworten sind paginiert - siehe collectComponents().
            $deviceIDs = [];
            foreach ($Shellies as $Shelly) {
                if (!array_key_exists('App', $Shelly) || $Shelly['Model'] == '') {
                    continue;
                }
                $deviceIDs[] = $Shelly['ID'];
            }
            //IP-Adressen parallel zu den Komponenten abfragen, damit das Öffnen nicht länger dauert.
            $allIDs = array_column($Shellies, 'ID');
            $this->requestDeviceIPs($allIDs);
            //Zusätzlich (parallel) für die Namen der dynamischen Komponenten, z.B. "boolean:200 (Test)": dynamic_only inkl. Config.
            $collected = $this->collectComponents($deviceIDs);
            $componentLists = $collected['keys'];
            $dynamicComponentLists = $collected['dynamic'];
            $ipAddresses = $this->collectDeviceIPs($allIDs, 2);

            //BLU-Geräte (außer Thermostaten) können an mehreren Gateways angelernt sein und bekommen deshalb eine eigene Gruppe mit
            //einer Zeile je MAC-Adresse (Instanz ShellyBLUDevice, siehe unten) - unter den Gateways erscheinen sie nicht mehr.
            $bluDevices = [];
            $bluDeviceKeys = [];
            foreach ($deviceIDs as $shellyID) {
                $trvDeviceKeys = [];
                foreach ($dynamicComponentLists[$shellyID] ?? [] as $entry) {
                    if (isset($entry['key']) && strpos($entry['key'], 'blutrv:') === 0 && isset($entry['config']['trv'])) {
                        $trvDeviceKeys[] = $entry['config']['trv'];
                    }
                }
                foreach ($dynamicComponentLists[$shellyID] ?? [] as $entry) {
                    if (!isset($entry['key']) || strpos($entry['key'], 'bthomedevice:') !== 0 || in_array($entry['key'], $trvDeviceKeys, true) || $this->bthomeModelIsTrv((int) ($entry['attrs']['model_id'] ?? 0))) {
                        continue;
                    }
                    $mac = strtolower((string) ($entry['config']['addr'] ?? ''));
                    if ($mac == '') {
                        continue;
                    }
                    $bluDevices[$mac]['gateways'][] = $shellyID;
                    if (empty($bluDevices[$mac]['model'])) {
                        $bluDevices[$mac]['model'] = (int) ($entry['attrs']['model_id'] ?? 0);
                    }
                    if (trim((string) ($entry['config']['name'] ?? '')) != '' && empty($bluDevices[$mac]['name'])) {
                        $bluDevices[$mac]['name'] = trim((string) $entry['config']['name']);
                    }
                    $bluDeviceKeys[$shellyID][] = $entry['key'];
                }
            }

            //Phase 3: Formular wie gewohnt aufbauen, jetzt aus den bereits eingesammelten Antworten.
            foreach ($Shellies as $key => $Shelly) {
                $DeviceType = '';
                if (array_key_exists('App', $Shelly)) {
                    $instanceID = $this->getShellyInstances($Shelly['ID'], $Shelly['App']);
                } else {
                    $this->SendDebug('Shelly App Key not exists', $Shelly, 0);
                    continue;
                }

                if ($Shelly['Model'] == '') {
                    $this->LogMessage('Shelly with IP: ' . $Shelly['IP'] . ' has no model! Check firmware updates.', KL_ERROR);
                    continue;
                }

                if (array_key_exists($Shelly['Model'], self::$shellyModels)) {
                    $DeviceType = self::$shellyModels[$Shelly['Model']]['Name'];
                } else {
                    $DeviceType = $this->Translate('Unknown') . ' (' . $Shelly['Model'] . ')';
                }

                $idCount++;

                if ($Shelly['App'] == 'XT1') {
                    $Values[] = [
                        'id'                    => $idCount,
                        'name'                  => $Shelly['ID'],
                        'MQTTTopic'             => $Shelly['ID'],
                        'InstanceName'          => $this->getInstanceName($instanceID),
                        'DeviceType'            => $DeviceType,
                        'IPAddress'             => $ipAddresses[$Shelly['ID']] ?? '',
                        'App'                   => $Shelly['App'] ?? '',
                        'Firmware'              => $Shelly['Firmware'],
                        'instanceID'            => $instanceID,
                        'create'                => [
                            'ST802' => [
                                'moduleID'      => GUID_SHELLY_XT1DEVICE,
                                'info'          => $Shelly['ID'],
                                'configuration' => [
                                    'MQTTTopic'       => $Shelly['ID'],
                                    'XMODServiceType' => 'linkedgo-st-802-hvac'
                                ]
                            ],
                            'ST1820' => [
                                'moduleID'      => GUID_SHELLY_XT1DEVICE,
                                'info'          => $Shelly['ID'],
                                'configuration' => [
                                    'MQTTTopic'       => $Shelly['ID'],
                                    'XMODServiceType' => 'linkedgo-st1820-floor-thermostat'
                                ]
                            ],
                            'Smart Water Valve' => [
                                'moduleID'      => GUID_SHELLY_XT1DEVICE,
                                'info'          => $Shelly['ID'],
                                'configuration' => [
                                    'MQTTTopic'       => $Shelly['ID'],
                                    'XMODServiceType' => 'simple-water-valve-controller'
                                ]
                            ],
                            'Neo Smart Water Valve' => [
                                'moduleID'      => GUID_SHELLY_XT1DEVICE,
                                'info'          => $Shelly['ID'],
                                'configuration' => [
                                    'MQTTTopic'       => $Shelly['ID'],
                                    'XMODServiceType' => 'neo-water-valve-advanced'
                                ]
                            ],
                            'EV Charger' => [
                                'moduleID'      => GUID_SHELLY_XT1DEVICE,
                                'info'          => $Shelly['ID'],
                                'configuration' => [
                                    'MQTTTopic'       => $Shelly['ID'],
                                    'XMODServiceType' => 'shelly-ev-charger'
                                ]
                            ],
                            //XT1-Geräte zusätzlich auch als generisches
                            //ShellyDevice anbieten (nicht nur mit XMODServiceType) - seit der
                            //Migration auf Shelly.GetComponents (siehe TODO/ROADMAP in
                            //ShellyModuleBase.php) funktioniert der generische Pfad auch für XT1-Geräte
                            //wie z.B. die Smart WaterValve, ohne dass eine feste XMODServices-Definition
                            //nötig wäre.
                            'ShellyDevice (generisch)' => [
                                'moduleID'      => GUID_SHELLY_DEVICE,
                                'info'          => $Shelly['ID'],
                                'configuration' => [
                                    'MQTTTopic' => $Shelly['ID'],
                                    'ModelID'   => $Shelly['Model'],
                                ]
                            ]
                        ]
                    ];
                } else {
                    $Values[] = [
                        'id'                    => $idCount,
                        'name'                  => $Shelly['ID'],
                        'MQTTTopic'             => $Shelly['ID'],
                        'InstanceName'          => $this->getInstanceName($instanceID),
                        'DeviceType'            => $DeviceType,
                        'IPAddress'             => $ipAddresses[$Shelly['ID']] ?? '',
                        'App'                   => $Shelly['App'] ?? '',
                        'Firmware'              => $Shelly['Firmware'],
                        'instanceID'            => $instanceID,
                        'create'                => [
                            'moduleID'      => GUID_SHELLY_DEVICE,
                            'info'          => $Shelly['ID'],
                            'configuration' => [
                                'MQTTTopic' => $Shelly['ID'],
                                'ModelID'   => $Shelly['Model'],
                            ]
                        ]
                    ];

                    if (array_key_exists('App', $Shelly)) {
                        //Vom Nutzer auf dem Gerät vergebene Namen der dynamischen Komponenten (Boolean/Number/
                        //Enum/Text/...) mit anzeigen, z.B. "boolean:200 (Test)".
                        $dynamicComponentNames = $this->getDynamicallyAddedComponents(['components' => $dynamicComponentLists[$Shelly['ID']] ?? []])['config'];

                        $bthomeDeviceKeys = [];
                        foreach ($componentLists[$Shelly['ID']] ?? [] as $shellyComponent) {
                            if (isset($shellyComponent['key']) && strpos($shellyComponent['key'], 'bthomedevice:') === 0) {
                                $bthomeDeviceKeys[] = $shellyComponent['key'];
                            }
                        }
                        //Name und MAC-Adresse der BLU-Geräte und Thermostate (Config), für die Anzeige ohne eigenen Namen.
                        $bthomeDeviceConfigs = [];
                        $bthomeModelIDs = [];
                        foreach ($dynamicComponentLists[$Shelly['ID']] ?? [] as $shellyComponent) {
                            if (isset($shellyComponent['key'], $shellyComponent['config']) && preg_match('/^(bthomedevice|blutrv):/', $shellyComponent['key'])) {
                                $bthomeDeviceConfigs[$shellyComponent['key']] = $shellyComponent['config'];
                                $bthomeModelIDs[$shellyComponent['key']] = (int) ($shellyComponent['attrs']['model_id'] ?? 0);
                            }
                        }

                        foreach ($componentLists[$Shelly['ID']] ?? [] as $shellyComponent) {
                            if (!isset($shellyComponent['key'])) {
                                continue;
                            }
                            $key = $shellyComponent['key'];
                            $cleanedPath = $this->cleanComponentPath($key);
                            $component = $cleanedPath['clean'];
                            //IR Controller: Jede Fernbedienung (irdevice:N) bekommt eine Instanz ShellyIRDevice, die Tasten (ircode) gehören dazu.
                            if ($component == 'irdevice') {
                                $irDeviceID = intval($cleanedPath['number']);
                                $irName = trim((string) ($dynamicComponentNames[$key]['name'] ?? ''));
                                $irInstanceID = $this->getIRDeviceInstance($Shelly['ID'], $irDeviceID);
                                $Values[] = [
                                    'parent'                    => $idCount,
                                    'name'                      => $irName != '' ? $key . ' (' . $irName . ')' : $key,
                                    'MQTTTopic'                 => $irName != '' ? $key . ' (' . $irName . ')' : $key,
                                    'InstanceName'              => $this->getInstanceName($irInstanceID),
                                    'DeviceType'                => $this->Translate('IR remote control'),
                                    'IPAddress'                 => '',
                                    'App'                       => '',
                                    'Firmware'                  => '',
                                    'instanceID'                => $irInstanceID,
                                    'create'                    => [
                                        'moduleID'      => GUID_SHELLY_IR_DEVICE,
                                        'info'          => $Shelly['ID'],
                                        'configuration' => [
                                            'MQTTTopic'  => $Shelly['ID'],
                                            'IRDeviceID' => $irDeviceID,
                                        ]
                                    ]
                                ];
                                continue;
                            }
                            if (!$this->componentDefinitionExists($component)) {
                                continue;
                            }
                            $componentChannel = intval($cleanedPath['number']);
                            $componentInstanceID = $this->getShellyComponentInstances($Shelly['ID'], $component, $componentChannel);
                            //BTHome: Die Sensoren (bthomesensor) eines BLU-Geräts werden mit der Instanz des Geräts
                            //(bthomedevice) angelegt - sie bekommen keine eigene Zeile, solange das Gerät in der Liste steht.
                            //Der Thermostat (blutrv) behält seine eigene Zeile. Eine schon vorhandene Komponenten-Instanz bleibt
                            //dagegen bei ihrem Gateway stehen, sonst gälte sie als nicht gefunden.
                            if ($componentInstanceID == 0 && $component == 'bthomesensor' && $this->bthomeSensorHasDeviceRow($key, $bthomeDeviceKeys, $dynamicComponentNames)) {
                                continue;
                            }
                            //BLU-Geräte stehen in der Gruppe "BLU-Geräte", nicht unter dem Gateway.
                            if ($componentInstanceID == 0 && $component == 'bthomedevice' && in_array($key, $bluDeviceKeys[$Shelly['ID']] ?? [], true)) {
                                continue;
                            }

                            $displayName = $key;
                            $instanceDisplayName = $key;
                            $componentName = $dynamicComponentNames[$key]['name'] ?? '';
                            $instanceComponentName = '';
                            //BLU-Gerät oder Thermostat: Name aus der Config, ohne Namen die MAC-Adresse.
                            if ($component == 'bthomedevice' || $component == 'blutrv') {
                                $componentName = trim((string) ($bthomeDeviceConfigs[$key]['name'] ?? ''));
                                if ($componentName == '') {
                                    //Ohne Namen: In der Liste steht nur die MAC-Adresse, der Name der neuen Instanz bekommt den Gerätetyp vor die MAC
                                    //(bei unbekanntem Modell ebenfalls nur die MAC).
                                    $componentName = (string) ($bthomeDeviceConfigs[$key]['addr'] ?? '');
                                    $bthomeType = $this->bthomeModelName($bthomeModelIDs[$key] ?? 0);
                                    $instanceComponentName = ($bthomeType != '' ? $bthomeType . ' - ' : '') . $componentName;
                                }
                            }
                            if ($componentName != '') {
                                $displayName = $key . ' (' . $componentName . ')';
                            }
                            $instanceDisplayName = $instanceComponentName != '' ? $key . ' (' . $instanceComponentName . ')' : $displayName;

                            $Values[] = [
                                'parent'                    => $idCount,
                                'name'                      => $instanceDisplayName,
                                'MQTTTopic'                 => $displayName,
                                'InstanceName'              => $this->getInstanceName($componentInstanceID),
                                'DeviceType'                => in_array($component, ['bthomedevice', 'blutrv'], true) ? $this->bthomeModelLabel($bthomeModelIDs[$key] ?? 0) : '',
                                'IPAddress'                 => '',
                                'App'                       => '',
                                'Firmware'                  => '',
                                'instanceID'                => $componentInstanceID,
                                'create'                    => [
                                    'moduleID'      => GUID_SHELLY_COMOPONENT_DEVICE,
                                    'info'          => $Shelly['ID'],
                                    'configuration' => [
                                        'MQTTTopic' => $Shelly['ID'],
                                        'Component' => $component,
                                        'Channel'   => $componentChannel,
                                    ]
                                ]
                            ];
                        }
                    }
                }
            }
            //Gruppe "BLU-Geräte": eine Zeile je MAC-Adresse. Die Instanz bekommt alle Gateways, an denen das Gerät angelernt ist
            //(das erste ist das Haupt-Gateway mit der Nummerierung der Variablen).
            if (count($bluDevices) > 0) {
                $idCount++;
                $groupID = $idCount;
                $Values[] = [
                    'id'                    => $groupID,
                    'name'                  => $this->Translate('BLU devices'),
                    'MQTTTopic'             => $this->Translate('BLU devices'),
                    'InstanceName'          => '',
                    'DeviceType'            => '',
                    'IPAddress'             => '',
                    'App'                   => '',
                    'Firmware'              => '',
                    'instanceID'            => 0,
                ];
                foreach ($bluDevices as $mac => $bluDevice) {
                    $gateways = array_values(array_unique($bluDevice['gateways']));
                    //In der Liste steht nur die MAC-Adresse (der Typ steht in der Spalte Gerätetyp), der Name der neuen Instanz bekommt den
                    //Gerätetyp vor die MAC ("Shelly BLU Button Tough 1 ZB - f8:44:..."), bei unbekanntem Modell nur die MAC; hat das Gerät einen
                    //eigenen Namen, steht er davor.
                    $bluType = $this->bthomeModelName((int) ($bluDevice['model'] ?? 0));
                    $identity = ($bluType != '' ? $bluType . ' - ' : '') . $mac;
                    $label = ($bluDevice['name'] ?? '') != '' ? $bluDevice['name'] . ' (' . $identity . ')' : $identity;
                    $shownLabel = ($bluDevice['name'] ?? '') != '' ? $bluDevice['name'] . ' (' . $mac . ')' : $mac;
                    $additionalGateways = [];
                    foreach (array_slice($gateways, 1) as $gateway) {
                        $additionalGateways[] = ['MQTTTopic' => $gateway];
                    }
                    $bluInstanceID = $this->getBLUDeviceInstance($mac);
                    $Values[] = [
                        'parent'                => $groupID,
                        'name'                  => $label,
                        'MQTTTopic'             => $shownLabel . ' - ' . implode(', ', $gateways),
                        'InstanceName'          => $this->getInstanceName($bluInstanceID),
                        'DeviceType'            => $this->bthomeModelLabel((int) ($bluDevice['model'] ?? 0)),
                        'IPAddress'             => '',
                        'App'                   => '',
                        'Firmware'              => '',
                        'instanceID'            => $bluInstanceID,
                        'create'                => [
                            'moduleID'      => GUID_SHELLY_BLU_DEVICE,
                            'info'          => $mac,
                            'configuration' => [
                                'MQTTTopic'          => $gateways[0],
                                'BLUAddress'         => $mac,
                                //Listen-Properties sind String-Properties mit JSON - ein Array wird von der Konsole abgelehnt (Code -32603).
                                'AdditionalGateways' => json_encode($additionalGateways),
                            ]
                        ]
                    ];
                }
            }
        }
        $Values = array_merge($Values, $this->getUnlistedInstanceRows(array_column($Values, 'instanceID'), $idCount));
        $Form['actions'][$position['Configurator']]['values'] = $Values;
        //Erst jetzt, damit die eben gelesenen IP-Adressen dabei sind.
        $devices = $this->getFirmwareDevices();
        $this->setListValues($Form['actions'], 'FirmwareList', $this->getFirmwareRows($devices));
        //Unter der Liste je Gerät ein Fortschrittsbalken, sichtbar nur während eines Updates.
        foreach ($Form['actions'] as &$element) {
            if (($element['name'] ?? '') == 'FirmwarePanel') {
                foreach ($devices as $device) {
                    $element['items'][] = $this->getFirmwareProgressBar($device['ID'], $device['InstanceName'] ?: $device['ID']);
                }
                $element['expanded'] = count($this->activeFirmwareUpdates()) > 0;
            }
        }
        unset($element);
        return json_encode($Form);
    }

    public function getShellies(): void
    {
        $Shellies = (json_decode((string) $this->ReadAttributeString('Shellies'), true) ?: []);

        //Geräte, die sich seit einem Tag nicht gemeldet haben, fallen heraus.
        $Shellies = array_values(array_filter($Shellies, fn ($Shelly) => $Shelly['LastActivity'] + 86400 >= time()));
        $this->WriteAttributeString('Shellies', json_encode($Shellies));

        if ($this->HasActiveParent()) {
            $this->sendMQTT('shellies/command', 'announce');
        }
    }

    //Button "Erneut suchen" bei den MQTT-Einstellungen.
    public function refreshMdnsList(): void
    {
        //Adressen können sich geändert haben, deshalb neu auflösen.
        $this->SetBuffer('MdnsDetails', '');
        $this->UpdateFormField('mDNSConfigurator', 'values', json_encode($this->getFormForMdnsDevices()));
    }

    //Läuft per Timer nach dem Öffnen des Formulars: löst die noch unbekannten Geräte auf (etwa 1 Sekunde je Gerät) und
    //trägt sie nach und nach in die Liste ein, damit das Formular nicht darauf warten muss.
    public function loadMdnsDetails(): void
    {
        $details = json_decode($this->GetBuffer('MdnsDetails'), true) ?: [];
        $hostnames = array_column($this->mdnsSearch(), 'Hostname');
        $start = microtime(true);
        foreach ($hostnames as $hostname) {
            if (array_key_exists($hostname, $details)) {
                continue;
            }
            //Vor dem Zeitlimit für Skripte abbrechen und im nächsten Lauf weitermachen.
            if (microtime(true) - $start > 20) {
                $this->RegisterOnceTimer('MdnsDetails', 'SHY_loadMdnsDetails($_IPS[\'TARGET\']);');
                return;
            }
            $details[$hostname] = $this->resolveMdnsDetails($hostname);
            $this->SetBuffer('MdnsDetails', json_encode($details));
            $this->UpdateFormField('mDNSConfigurator', 'values', json_encode($this->getMdnsRows($hostnames, $details)));
        }
    }

    public function checkFirmware(): void
    {
        if (!$this->HasActiveParent()) {
            echo $this->Translate('The MQTT server is not active.');
            return;
        }
        //Erst neu melden lassen, damit die installierten Versionen aktuell sind.
        $this->getShellies();
        IPS_Sleep(1000);

        $this->queryFirmwareUpdates(array_column($this->getFirmwareDevices(), 'ID'));
        $this->updateFirmwareList();
    }

    //Klick auf "Update" bzw. "Ausgewählte aktualisieren": Popup zur Wahl zwischen Stable und Beta.
    public function openUpdatePopup(string $Topics): void
    {
        $devices = array_column($this->getFirmwareDevices(), null, 'ID');
        $topics = array_values(array_intersect((array) json_decode($Topics, true), array_keys($devices)));
        $status = $this->readFirmwareStatus();
        $running = $this->activeFirmwareUpdates();

        $options = [];
        foreach (['stable' => 'Stable', 'beta' => 'Beta'] as $stage => $key) {
            $available = array_values(array_filter($topics, fn ($id) => !in_array($id, $running)
                && ($status[$id][$key] ?? '') != '' && $status[$id][$key] != $devices[$id]['Version']));
            if (count($available) == 0) {
                continue;
            }
            $detail = count($topics) == 1 ? $status[$available[0]][$key] : sprintf($this->Translate('%d devices'), count($available));
            $options[] = ['caption' => $key . ' (' . $detail . ')', 'value' => $stage];
        }
        if (count($options) == 0) {
            echo $this->Translate('No device with an available update selected.');
            return;
        }

        $title = sprintf($this->Translate('%d devices'), count($topics));
        if (count($topics) == 1) {
            $device = $devices[$topics[0]];
            $title = ($device['InstanceName'] ?: $topics[0]) . ' · ' . $this->Translate('Installed') . ': ' . $device['Version'];
        }
        $this->UpdateFormField('UpdateTitle', 'caption', $title);
        $this->UpdateFormField('UpdateTopics', 'value', json_encode($topics));
        $this->UpdateFormField('UpdateStage', 'options', json_encode($options));
        $this->UpdateFormField('UpdateStage', 'value', $options[0]['value']);
        $this->UpdateFormField('UpdatePopup', 'visible', true);
    }

    //$Topics: MQTT-Topics der Geräte als JSON-Liste, z.B. '["shellyplus1pm-aabbccddeeff"]'. $Stage: "stable" oder "beta".
    public function updateFirmware(string $Topics, string $Stage): void
    {
        if (!$this->HasActiveParent()) {
            echo $this->Translate('The MQTT server is not active.');
            return;
        }
        $known = array_column($this->getFirmwareDevices(), 'ID');
        $topics = array_values(array_intersect((array) json_decode($Topics, true), $known));
        if ($this->startFirmwareUpdates($topics, $Stage) == 0) {
            echo $this->Translate('No device with an available update selected.');
            return;
        }
        foreach ($topics as $topic) {
            $this->showFirmwareProgress($topic);
        }
        $this->updateFirmwareList();
    }

    //Klick auf "Öffnen" in der Spalte "Einstellungen": Stand vom Gerät lesen und das Popup zeigen.
    public function openDeviceSettings(string $Topic): void
    {
        $device = $this->getFirmwareDevice($Topic);
        $values = $device === null || !$this->HasActiveParent() ? null : $this->readSettings($Topic);
        if ($values === null) {
            echo $this->Translate('The device did not answer.');
            return;
        }
        $ip = $this->readFirmwareStatus()[$Topic]['IP'] ?? '';
        $info = [$this->Translate('Instancename') . ': ' . ($device['InstanceName'] ?: '-')];
        if ($ip != '') {
            $info[] = 'IP ' . $ip;
        }

        $this->UpdateFormField('SettingsTitle', 'caption', trim($device['DeviceType'] . ' · ' . $Topic, ' ·'));
        $this->UpdateFormField('SettingsInfo', 'caption', implode(' · ', $info));
        $this->UpdateFormField('SettingsTopic', 'value', $Topic);
        $this->UpdateFormField('SettingsIP', 'value', $ip);
        $this->UpdateFormField('SettingsWeb', 'visible', $ip != '');
        //Was das Gerät nicht kennt, wird ausgeblendet.
        $fields = array_merge(array_keys(self::$DEVICE_SETTINGS), ['SettingsLed', 'SettingsAutoUpdate']);
        foreach ($fields as $field) {
            $this->UpdateFormField($field, 'visible', array_key_exists($field, $values));
            if (array_key_exists($field, $values)) {
                $this->UpdateFormField($field, 'value', $values[$field]);
            }
        }
        $this->UpdateFormField('SettingsStatus', 'caption', $this->readDeviceInfo($Topic));
        $channels = $this->getChannelRows($this->readChannels($Topic), $this->getChannelInstanceNames($Topic));
        $this->UpdateFormField('SettingsChannels', 'values', json_encode($channels));
        $this->UpdateFormField('SettingsChannels', 'visible', count($channels) > 0);
        $this->UpdateFormField('DeviceSettingsPopup', 'visible', true);
    }

    //Formular der Zeile in der Kanalliste (Stift), siehe "form" der Liste in der form.json.
    public function getChannelForm(string $Topic, string $Key): string
    {
        return json_encode($this->buildChannelForm($Topic, $Key));
    }

    //$Values und $Channels: die Werte aus dem Popup als JSON.
    public function saveDeviceSettings(string $Topic, string $Values, string $Channels): void
    {
        if ($this->getFirmwareDevice($Topic) === null) {
            return;
        }
        $values = (array) json_decode($Values, true);
        $result = $this->saveSettings($Topic, $values);
        if ($result['error'] == '') {
            $channelResult = $this->saveChannels($Topic, (array) json_decode($Channels, true));
            $result = ['error' => $channelResult['error'], 'restart' => $result['restart'] || $channelResult['restart']];
        }
        if ($result['error'] != '') {
            echo $result['error'];
            return;
        }
        $this->storeDeviceNames([$Topic => trim((string) ($values['SettingsName'] ?? ''))]);
        $this->updateFirmwareList();
        if ($result['restart']) {
            echo $this->Translate('Saved. The device has to restart to apply the change.');
        }
    }

    //Trägt im Popup den Namen der Geräte-Instanz in das Feld "Gerätename" ein.
    public function useInstanceName(string $Topic): void
    {
        $name = $this->getFirmwareInstanceNames(true)[strtolower($Topic)] ?? '';
        if ($name == '') {
            echo $this->Translate('There is no device instance.');
            return;
        }
        $this->UpdateFormField('SettingsName', 'value', $name);
    }

    //$Topics: MQTT-Topics als JSON-Liste. Setzt bei diesen Geräten den Namen der Geräte-Instanz als Gerätenamen.
    public function copyInstanceNames(string $Topics): void
    {
        $instanceNames = $this->getFirmwareInstanceNames(true);
        $selected = array_values(array_intersect((array) json_decode($Topics, true), array_column($this->getFirmwareDevices(), 'ID')));
        if (count($selected) == 0 || !$this->HasActiveParent()) {
            echo $this->Translate('No device selected.');
            return;
        }
        $names = [];
        foreach ($selected as $id) {
            if (($instanceNames[strtolower($id)] ?? '') != '') {
                $names[$id] = $instanceNames[strtolower($id)];
            }
        }
        $done = $this->writeDeviceNames($names);
        $this->storeDeviceNames(array_intersect_key($names, array_flip($done)));
        $this->updateFirmwareList();
        echo sprintf($this->Translate('Name set on %d of %d selected devices. Skipped are devices without a device instance or without an answer.'), count($done), count($selected));
    }

    //$Topics: MQTT-Topics als JSON-Liste. Benennt die Geräte-Instanzen dieser Geräte nach dem Gerätenamen.
    //Die Namen gehören dem Benutzer und liegen außerhalb dieser Instanz: nur auf seinen ausdrücklichen Befehl ändern
    //(Button mit Rückfrage oder eigener Skriptaufruf).
    public function copyDeviceNames(string $Topics): void
    {
        $instances = $this->getFirmwareInstances(true);
        $names = array_column($this->getFirmwareDevices(), 'Name', 'ID');
        $selected = array_values(array_intersect((array) json_decode($Topics, true), array_keys($names)));
        if (count($selected) == 0) {
            echo $this->Translate('No device selected.');
            return;
        }
        $done = 0;
        foreach ($selected as $id) {
            $instanceIDs = $instances[strtolower($id)] ?? [];
            if ($names[$id] == '' || count($instanceIDs) == 0) {
                continue;
            }
            foreach ($instanceIDs as $instanceID) {
                IPS_SetName($instanceID, $names[$id]);
            }
            $done++;
        }
        $this->updateFirmwareList();
        echo sprintf($this->Translate('Instances renamed for %d of %d selected devices. Skipped are devices without a device name or without a device instance.'), $done, count($selected));
    }

    public function rebootDevice(string $Topic): void
    {
        if ($this->getFirmwareDevice($Topic) === null) {
            return;
        }
        $response = $this->sendDeviceRequests([$Topic], 'Shelly.Reboot', [], 5)[$Topic] ?? null;
        echo $response === null || isset($response['error']) ? $this->Translate('The device did not answer.') : $this->Translate('The device restarts.');
    }

    public function ReceiveData(string $JSONString): string
    {
        $this->SendDebug('JSONString', $JSONString, 0);
        $Buffer = json_decode($JSONString, true);
        $this->SendDebug('JSON', $Buffer, 0);

        //IPSModuleStrict: "Payload" ist HEX-kodiert (siehe MQTTHelper::decodeMQTTPayload()).
        $Buffer['Payload'] = $this->decodeMQTTPayload($Buffer);
        $Shellies = (json_decode((string) $this->ReadAttributeString('Shellies'), true) ?: []);

        if (array_key_exists('Topic', $Buffer)) {
            if ($this->handleFirmwareResponse($Buffer['Topic'], $Buffer['Payload']) || $this->handleFirmwareUpdateMessage($Buffer['Topic'], $Buffer['Payload'])) {
                return '';
            }

            //Die Shelly-ID steckt als mittleres Topic-Segment drin (aus dem "src" der Anfrage),
            //damit Antworten mehrerer parallel angefragter Geräte unterscheidbar sind.
            if (preg_match('#^shellies/getComponentsConfigurator/(dyn/)?([^/]+)/rpc$#', $Buffer['Topic'], $matches)) {
                $this->SetBuffer('LastComponentResponse' . ($matches[1] != '' ? 'Dynamic' : '') . '_' . $matches[2], $Buffer['Payload']);
            }

            if (strpos($Buffer['Topic'], '/announce') !== false) {
                $Shelly = [];

                $parts = explode('/announce', $Buffer['Topic'], 2);
                $MQTTTopic = $parts[0];
                if ($MQTTTopic == 'shellies') {
                    return '';
                }

                $Payload = json_decode($Buffer['Payload'], true);

                if (array_key_exists('gen', $Payload)) {
                    if ($Payload['gen'] >= 2) {
                        $foundedKey = array_search($MQTTTopic, array_column($Shellies, 'ID'));
                        if ($foundedKey !== false) {
                            $Shellies[$foundedKey]['LastActivity'] = time();
                            $Shellies[$foundedKey]['Model'] = (array_key_exists('model', $Payload)) ? ($Payload['model']) : '';
                            $Shellies[$foundedKey]['MAC'] = $Payload['mac'];
                            if (array_key_exists('gen', $Payload)) {
                                $Shellies[$foundedKey]['Name'] = $Payload['name'];
                                $Shellies[$foundedKey]['Firmware'] = $Payload['fw_id'];
                                $Shellies[$foundedKey]['Version'] = $Payload['ver'] ?? '';
                                $Shellies[$foundedKey]['App'] = $Payload['app'];
                            } else {
                                $Shellies[$foundedKey]['Firmware'] = $Payload['fw_ver'];
                                $Shellies[$foundedKey]['IP'] = $Payload['ip'];
                                $Shellies[$foundedKey]['App'] = '';
                            }
                            $this->WriteAttributeString('Shellies', json_encode($Shellies));
                            $this->finishFirmwareUpdate($MQTTTopic, (string) ($Payload['ver'] ?? ''));
                            return '';
                        }
                        $Shelly = [];
                        $Shelly['Name'] = '-';
                        $Shelly['ID'] = $MQTTTopic; //$Payload['id'];
                        //$Shelly['Model'] = $Payload['model'];
                        $Shelly['Model'] = (array_key_exists('model', $Payload)) ? ($Payload['model']) : '';
                        $Shelly['MAC'] = $Payload['mac'];
                        $Shelly['IP'] = '-';
                        $Shelly['Gen'] = 'gen1';
                        $Shelly['LastActivity'] = time();

                        if (array_key_exists('gen', $Payload)) {
                            $Shelly['Name'] = $Payload['name'];
                            $Shelly['Firmware'] = $Payload['fw_id'];
                            $Shelly['Version'] = $Payload['ver'] ?? '';
                            $Shelly['Gen'] = $Payload['gen'];
                            //Ohne "App" erscheint das Gerät nicht in der Liste. Meldet es sich nur einmal (z.B. beim Verbinden mit dem MQTT-Server) und
                            //antwortet nicht auf den Befehl "announce", käme sonst nie eine zweite Meldung, die sie nachträgt.
                            $Shelly['App'] = $Payload['app'] ?? '';
                        } else {
                            $Shelly['Firmware'] = $Payload['fw_ver'];
                            $Shelly['IP'] = $Payload['ip'];
                        }
                        array_push($Shellies, $Shelly);
                    }
                }
            }
            $this->WriteAttributeString('Shellies', json_encode($Shellies));
        }
        return '';
    }

    public function setMQTTSettings(string $selectedValue, string $broker, int $port, string $username, string $password): void
    {
        $selectedValue = json_decode($selectedValue, true);
        //IPS_LogMessage('SelectedValue', print_r($selectedValue, true));

        //IP-Adresse wird erst hier bei Bedarf per mDNS aufgelöst, statt beim Formular-Öffnen für jedes
        //gefundene Gerät (siehe mdnsSearch()/getFormForMdnsDevices()).
        $IPAddress = $this->resolveMdnsIPAddress($selectedValue['name']);
        if ($IPAddress == null) {
            $this->LogMessage('Shelly device with hostname: ' . $selectedValue['name'] . ' could not be resolved via mDNS.', KL_ERROR);
            return;
        }

        $method = 'MQTT.SetConfig';
        $params = [
            'config' => [
                'enable'   => true,
                'server'   => $broker,
                'port'     => $port,
                'user'     => $username,
                'pass'     => $password,
            ]
        ];
        $result = $this->ShellyRPCviaHTTP($IPAddress, $method, $params, $timeout = 5);

        if ($result['result']['restart_required'] == true) {
            $this->LogMessage('Shelly device with IP: ' . $IPAddress . ' will restart to apply MQTT settings.', KL_NOTIFY);
            $result = $this->ShellyRPCviaHTTP($IPAddress, 'Shelly.Reboot', [], $timeout = 5);
            $this->UpdateFormField('ShellyMQTTSettingsInfo', 'visible', true);
        }
    }

    //Empfangsfilter von ReceiveData, ändert sich mit den laufenden Firmware-Updates.
    private function setReceiveFilter(): void
    {
        $BaseTopic = 'shellies';

        //Setze Filter für ReceiveData
        //Die Shelly-ID im "src" (und damit im Antwort-Topic) macht die Antworten pro Gerät
        //unterscheidbar, damit mehrere GetComponents-Anfragen parallel laufen können. Ein zusätzliches
        //"dyn/" im Topic trennt die Abfrage der dynamischen Komponenten von der der Schlüsselliste (der
        //Filter bleibt dafür unverändert, da er nur in ApplyChanges() gesetzt wird).
        $Filter1 = preg_quote('"Topic":"' . $BaseTopic . '/getComponentsConfigurator/') . '[^"]*' . preg_quote('/rpc"');
        $Filter2 = '"Topic":"[^"]*/announce"';
        $filters = [$Filter1, $Filter2];
        //Fortschritt und Neustart der Geräte, deren Update läuft.
        $updating = $this->activeFirmwareUpdates();
        if (count($updating) > 0) {
            $filters[] = '"Topic":"(' . implode('|', array_map(fn ($id) => preg_quote($id), $updating)) . ')/(events/rpc|online)"';
        }
        $filter = '.*(' . implode('|', $filters) . ').*';
        $this->SendDebug('Filter', $filter, 0);
        $this->SetReceiveDataFilter($filter);
    }

    //Setzt die Zeilen der Liste mit diesem Namen, auch wenn sie in einem Bereich (items) liegt.
    private function setListValues(array &$elements, string $name, array $values): void
    {
        foreach ($elements as &$element) {
            if (($element['name'] ?? '') == $name) {
                $element['values'] = $values;
            }
            if (isset($element['items'])) {
                $this->setListValues($element['items'], $name, $values);
            }
        }
    }

    //Gefundene Geräte für die Firmware-Liste.
    private function getFirmwareDevices(): array
    {
        $devices = [];
        $instanceNames = $this->getFirmwareInstanceNames();
        foreach (json_decode($this->ReadAttributeString('Shellies'), true) ?: [] as $Shelly) {
            $model = (string) ($Shelly['Model'] ?? '');
            $devices[] = [
                'ID'           => $Shelly['ID'],
                //"Name" ist der am Gerät vergebene Name aus der "announce"-Meldung ("-" = noch keine Meldung).
                'Name'         => ($Shelly['Name'] ?? '') == '-' ? '' : (string) ($Shelly['Name'] ?? ''),
                'InstanceName' => $instanceNames[strtolower($Shelly['ID'])] ?? '',
                'DeviceType'   => self::$shellyModels[$model]['Name'] ?? $model,
                'Version'      => ($Shelly['Version'] ?? '') ?: (string) ($Shelly['Firmware'] ?? '')
            ];
        }
        return $devices;
    }

    private function getFirmwareDevice(string $id): ?array
    {
        foreach ($this->getFirmwareDevices() as $device) {
            if ($device['ID'] === $id) {
                return $device;
            }
        }
        return null;
    }

    //Neue Namen sofort merken, ohne auf die nächste "announce"-Meldung zu warten.
    private function storeDeviceNames(array $names): void
    {
        $Shellies = json_decode($this->ReadAttributeString('Shellies'), true) ?: [];
        foreach ($Shellies as &$Shelly) {
            if (array_key_exists($Shelly['ID'], $names)) {
                $Shelly['Name'] = $names[$Shelly['ID']];
            }
        }
        unset($Shelly);
        $this->WriteAttributeString('Shellies', json_encode($Shellies));
    }

    //[MQTT-Topic (klein) => [InstanzIDs]] am selben MQTT-Server/-Client. Gibt es keine Instanz für das ganze Gerät, stehen
    //die Komponenten- und IR-Instanzen da (außer bei $deviceOnly).
    private function getFirmwareInstances(bool $deviceOnly = false): array
    {
        $connectionID = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        $instances = [];
        $groups = [[GUID_SHELLY_DEVICE, GUID_SHELLY_XT1DEVICE]];
        if (!$deviceOnly) {
            $groups[] = [GUID_SHELLY_COMOPONENT_DEVICE, GUID_SHELLY_IR_DEVICE];
        }
        foreach ($groups as $moduleIDs) {
            $found = [];
            foreach ($moduleIDs as $moduleID) {
                foreach (IPS_GetInstanceListByModuleID($moduleID) as $id) {
                    if (IPS_GetInstance($id)['ConnectionID'] === $connectionID) {
                        $found[strtolower(IPS_GetProperty($id, 'MQTTTopic'))][] = $id;
                    }
                }
            }
            //"+" behält die Einträge der Geräte-Instanzen.
            $instances += $found;
        }
        return $instances;
    }

    //[MQTT-Topic (klein) => Instanzname], siehe getFirmwareInstances().
    private function getFirmwareInstanceNames(bool $deviceOnly = false): array
    {
        return array_map(fn ($ids) => implode(', ', array_map(fn ($id) => IPS_GetName($id), $ids)), $this->getFirmwareInstances($deviceOnly));
    }

    //Instanzname des Geräts, ohne Instanz das MQTT-Topic.
    private function getFirmwareDeviceName(string $id): string
    {
        return ($this->getFirmwareInstanceNames()[strtolower($id)] ?? '') ?: $id;
    }

    //[Komponenten-Schlüssel => Instanzname] der Komponenten-Instanzen eines Geräts, z.B. ['switch:0' => 'Licht Flur'].
    private function getChannelInstanceNames(string $topic): array
    {
        $connectionID = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        $names = [];
        foreach (IPS_GetInstanceListByModuleID(GUID_SHELLY_COMOPONENT_DEVICE) as $id) {
            if (IPS_GetInstance($id)['ConnectionID'] === $connectionID && strcasecmp(IPS_GetProperty($id, 'MQTTTopic'), $topic) == 0) {
                $names[strtolower(IPS_GetProperty($id, 'Component')) . ':' . IPS_GetProperty($id, 'Channel')] = IPS_GetName($id);
            }
        }
        return $names;
    }

    private function updateFirmwareList(): void
    {
        $this->UpdateFormField('FirmwareList', 'values', json_encode($this->getFirmwareRows($this->getFirmwareDevices())));
    }

    //Vorhandene BLU-Geräte-Instanz (ShellyBLUDevice) für diese MAC-Adresse am selben MQTT-Server/-Client, sonst 0.
    private function getBLUDeviceInstance(string $mac)
    {
        foreach (IPS_GetInstanceListByModuleID(GUID_SHELLY_BLU_DEVICE) as $id) {
            if (strtolower(trim(IPS_GetProperty($id, 'BLUAddress'))) == $mac && IPS_GetInstance($id)['ConnectionID'] === IPS_GetInstance($this->InstanceID)['ConnectionID']) {
                return $id;
            }
        }
        return 0;
    }

    //Gibt es zu diesem Sensor (bthomesensor:N) ein BLU-Gerät (bthomedevice:M) mit derselben MAC-Adresse (Config addr) in
    //der Liste?
    private function bthomeSensorHasDeviceRow(string $key, array $deviceKeys, array $dynamicConfigs)
    {
        $addr = (string) ($dynamicConfigs[$key]['addr'] ?? '');
        if ($addr == '') {
            return false;
        }
        foreach ($deviceKeys as $deviceKey) {
            if (strcasecmp((string) ($dynamicConfigs[$deviceKey]['addr'] ?? ''), $addr) == 0) {
                return true;
            }
        }
        return false;
    }

    //Sammelt für alle übergebenen Geräte die Komponenten per Shelly.GetComponents - und zwar zwei Listen
    //gleichzeitig: 'keys' (Schlüssel ALLER Komponenten) und 'dynamic' (nur die dynamischen inkl. Config, für
    //deren Namen). Die Antworten sind paginiert (die Seitengröße bestimmt das Gerät), deshalb wird
    //rundenweise jeweils die nächste Seite für ALLE noch unvollständigen Abfragen gleichzeitig verschickt und
    //gemeinsam abgewartet, statt Gerät für Gerät oder Liste für Liste seriell.
    //Rückgabe: ['keys' => [Shelly-ID => [Komponenteneinträge, ...]], 'dynamic' => [...]]
    private function collectComponents(array $shellyIDs)
    {
        $components = ['' => [], 'Dynamic' => []];
        $nextOffset = [];
        $pending = [];
        foreach (['', 'Dynamic'] as $kind) {
            foreach ($shellyIDs as $id) {
                $pending[] = [$kind, $id];
                $nextOffset[$kind . '_' . $id] = 0;
            }
        }

        //Obergrenze der Runden als Schutz vor Endlosschleifen bei unerwarteten Geräteantworten.
        for ($round = 0; $round < 20 && count($pending) > 0; $round++) {
            $bufferKeys = [];
            foreach ($pending as [$kind, $id]) {
                $job = $kind . '_' . $id;
                $bufferKeys[$job] = 'LastComponentResponse' . $job;
                //Verspätete Antworten früherer Aufrufe verwerfen, bevor neu angefragt wird.
                $this->SetBuffer($bufferKeys[$job], '');
                $this->requestComponents($id, $nextOffset[$job], $kind == 'Dynamic');
            }
            $responses = $this->waitForComponentResponses(array_values($bufferKeys), 5);

            $stillPending = [];
            foreach ($pending as [$kind, $id]) {
                $job = $kind . '_' . $id;
                $raw = $responses[$bufferKeys[$job]] ?? null;
                if ($raw == null) {
                    //Zeitüberschreitung - mit dem bisher Vorhandenen weitermachen statt zu blockieren.
                    continue;
                }
                $decoded = json_decode($raw, true);
                $result = is_array($decoded) ? ($decoded['result'] ?? null) : null;
                $page = is_array($result) ? ($result['components'] ?? []) : [];
                if (count($page) === 0) {
                    //Fehler oder leere Seite - abbrechen statt endlos weiterzufragen.
                    continue;
                }
                $offset = $result['offset'] ?? $nextOffset[$job];
                if ($offset != $nextOffset[$job]) {
                    //Seite gehört nicht zur aktuellen Anfrage (doppelt/verspätet) - dieselbe Seite erneut anfragen.
                    $stillPending[] = [$kind, $id];
                    continue;
                }
                $components[$kind][$id] = array_merge($components[$kind][$id] ?? [], $page);
                $nextOffset[$job] = $offset + count($page);
                if ($nextOffset[$job] < ($result['total'] ?? 0)) {
                    $stillPending[] = [$kind, $id];
                }
            }
            $pending = $stillPending;
        }

        $this->SendDebug(__FUNCTION__, json_encode($components), 0);
        return ['keys' => $components[''], 'dynamic' => $components['Dynamic']];
    }

    //Verschickt nur eine Seite der Shelly.GetComponents-Anfrage, ohne auf die Antwort zu warten.
    //Die Shelly-ID im "src" macht das Antwort-Topic pro Gerät eindeutig.
    private function requestComponents($ShellyMQTTGTopic, $offset, bool $dynamicOnly)
    {
        $Topic = $ShellyMQTTGTopic . '/rpc';

        $this->SendDebug(__FUNCTION__, 'Topic: ' . $Topic . ' Offset: ' . $offset . ($dynamicOnly ? ' (dynamic_only)' : ''), 0);

        $Payload['id'] = 1;
        $Payload['src'] = 'shellies/getComponentsConfigurator/' . ($dynamicOnly ? 'dyn/' : '') . $ShellyMQTTGTopic;
        $Payload['method'] = 'Shelly.GetComponents';
        //Ohne "include" liefert das Gerät Status UND Config je Komponente mit (und damit nur wenige
        //Komponenten pro Seite, bei älteren Firmwares 4) - mit "include": [] kommen nur die Schlüssel,
        //typischerweise alle Komponenten auf einer Seite.
        $Payload['params'] = $dynamicOnly
            ? ['dynamic_only' => true, 'include' => ['config'], 'offset' => $offset]
            : ['include' => [], 'offset' => $offset];
        $this->sendMQTT($Topic, json_encode($Payload, JSON_UNESCAPED_SLASHES));
    }

    //Wartet gemeinsam auf mehrere zuvor per requestComponents() gestellte Anfragen (max. $maxWaitSeconds
    //insgesamt, nicht pro Gerät), statt seriell pro Gerät zu blockieren.
    private function waitForComponentResponses(array $bufferKeys, float $maxWaitSeconds)
    {
        $responses = [];
        if (empty($bufferKeys)) {
            return $responses;
        }

        $start = microtime(true);
        do {
            foreach ($bufferKeys as $bufferKey) {
                if (isset($responses[$bufferKey])) {
                    continue;
                }
                $value = $this->GetBuffer($bufferKey);
                if ($value != '') {
                    $responses[$bufferKey] = $value;
                    $this->SetBuffer($bufferKey, ''); // Reset
                }
            }
            if (count($responses) >= count($bufferKeys)) {
                break;
            }
            IPS_Sleep(100); // 100ms warten
        } while ((microtime(true) - $start) < $maxWaitSeconds);

        return $responses;
    }
    private function getShellyInstances($ShellyID, $App)
    {
        $InstanceIDs[] = IPS_GetInstanceListByModuleID(GUID_SHELLY_DEVICE);

        $InstanceIDsXT1[] = IPS_GetInstanceListByModuleID(GUID_SHELLY_XT1DEVICE);

        if ($App == 'XT1') {
            foreach ($InstanceIDsXT1 as $IDs) {
                foreach ($IDs as $id) {
                    if (strtolower(IPS_GetProperty($id, 'MQTTTopic')) == strtolower($ShellyID)) {
                        if (IPS_GetInstance($id)['ConnectionID'] === IPS_GetInstance($this->InstanceID)['ConnectionID']) {
                            return $id;
                        }
                    }
                }
            }
        }

        foreach ($InstanceIDs as $IDs) {
            foreach ($IDs as $id) {
                if (strtolower(IPS_GetProperty($id, 'MQTTTopic')) == strtolower($ShellyID)) {
                    if (IPS_GetInstance($id)['ConnectionID'] === IPS_GetInstance($this->InstanceID)['ConnectionID']) {
                        return $id;
                    }
                }
            }
        }
        return 0;
    }

    private function getShellyComponentInstances($ShellyID, $Comopnent, $Channel)
    {
        $InstanceIDs[] = IPS_GetInstanceListByModuleID(GUID_SHELLY_COMOPONENT_DEVICE);

        foreach ($InstanceIDs as $IDs) {
            foreach ($IDs as $id) {
                if (strtolower(IPS_GetProperty($id, 'MQTTTopic')) == strtolower($ShellyID) && (strtolower(IPS_GetProperty($id, 'Component')) == strtolower($Comopnent)) && (IPS_GetProperty($id, 'Channel')) == $Channel) {
                    if (IPS_GetInstance($id)['ConnectionID'] === IPS_GetInstance($this->InstanceID)['ConnectionID']) {
                        return $id;
                    }
                }
            }
        }
        return 0;
    }

    //Vorhandene Instanz ShellyIRDevice für diese Fernbedienung (irdevice:N) am selben MQTT-Server/-Client, sonst 0.
    private function getIRDeviceInstance($ShellyID, $IRDeviceID)
    {
        foreach (IPS_GetInstanceListByModuleID(GUID_SHELLY_IR_DEVICE) as $id) {
            if (strtolower(IPS_GetProperty($id, 'MQTTTopic')) == strtolower($ShellyID) && (int) IPS_GetProperty($id, 'IRDeviceID') === (int) $IRDeviceID
                && IPS_GetInstance($id)['ConnectionID'] === IPS_GetInstance($this->InstanceID)['ConnectionID']) {
                return $id;
            }
        }
        return 0;
    }

    //Zeilen für die Instanzen am selben MQTT-Server/-Client, die noch in keiner Zeile stehen (Gerät nicht gefunden oder doppelt
    //angelegt). Ohne "create" stellt die Konsole sie rot dar.
    private function getUnlistedInstanceRows(array $listedIDs, int $idCount): array
    {
        $connectionID = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        if ($connectionID == 0) {
            return [];
        }
        $rows = [];
        foreach ([GUID_SHELLY_DEVICE, GUID_SHELLY_XT1DEVICE, GUID_SHELLY_COMOPONENT_DEVICE, GUID_SHELLY_BLU_DEVICE, GUID_SHELLY_IR_DEVICE] as $moduleID) {
            foreach (IPS_GetInstanceListByModuleID($moduleID) as $id) {
                if (in_array($id, $listedIDs, true) || IPS_GetInstance($id)['ConnectionID'] !== $connectionID) {
                    continue;
                }
                $topic = (string) IPS_GetProperty($id, 'MQTTTopic');
                $deviceType = '';
                switch ($moduleID) {
                    case GUID_SHELLY_DEVICE:
                        $model = (string) IPS_GetProperty($id, 'ModelID');
                        $deviceType = self::$shellyModels[$model]['Name'] ?? $model;
                        break;
                    case GUID_SHELLY_COMOPONENT_DEVICE:
                        $topic = implode(' - ', array_filter([$topic, IPS_GetProperty($id, 'Component') . ':' . IPS_GetProperty($id, 'Channel')]));
                        break;
                    case GUID_SHELLY_BLU_DEVICE:
                        $topic = implode(' - ', array_filter([IPS_GetProperty($id, 'BLUAddress'), $topic]));
                        break;
                    case GUID_SHELLY_IR_DEVICE:
                        $topic = implode(' - ', array_filter([$topic, 'irdevice:' . IPS_GetProperty($id, 'IRDeviceID')]));
                        $deviceType = $this->Translate('IR remote control');
                        break;
                }
                $rows[] = [
                    'id'           => ++$idCount,
                    'name'         => $topic,
                    'MQTTTopic'    => $topic,
                    'InstanceName' => $this->getInstanceName($id),
                    'DeviceType'   => $deviceType,
                    'IPAddress'    => '',
                    'App'          => '',
                    'Firmware'     => '',
                    'instanceID'   => $id,
                ];
            }
        }
        return $rows;
    }

    private function getInstanceName($ID)
    {
        if ($ID != 0) {
            return IPS_GetObject($ID)['ObjectName'];
        }
        return '';
    }

    private function getFormForMdnsDevices()
    {
        $hostnames = array_column($this->mdnsSearch(), 'Hostname');
        $details = json_decode($this->GetBuffer('MdnsDetails'), true) ?: [];
        if (count(array_diff($hostnames, array_keys($details))) > 0) {
            $this->RegisterOnceTimer('MdnsDetails', 'SHY_loadMdnsDetails($_IPS[\'TARGET\']);');
        }
        return $this->getMdnsRows($hostnames, $details);
    }

    //Zeilen der Liste "MQTT-Einstellungen setzen". $details: [Hostname => ['IPAddress' => ..., ...]] der schon aufgelösten.
    private function getMdnsRows(array $hostnames, array $details): array
    {
        $rows = [];
        foreach ($hostnames as $hostname) {
            $rows[] = array_merge(
                ['name' => $hostname, 'IPAddress' => '…', 'App' => '', 'Firmware' => '', 'Generation' => ''],
                $details[$hostname] ?? []
            );
        }
        return $rows;
    }

    //IP-Adresse sowie Generation, App und Version aus den TXT-Einträgen des Geräts.
    private function resolveMdnsDetails(string $hostname): array
    {
        $mDNSInstanceIDs = IPS_GetInstanceListByModuleID('{780B2D48-916C-4D59-AD35-5A429B2355A5}');
        $deviceInfo = @ZC_QueryService($mDNSInstanceIDs[0], $hostname, '_shelly._tcp', 'local.');
        $text = [];
        foreach ($deviceInfo[0]['TXTRecords'] ?? [] as $record) {
            [$key, $value] = array_pad(explode('=', $record, 2), 2, '');
            $text[$key] = $value;
        }
        return [
            'IPAddress'  => $deviceInfo[0]['IPv4'][0] ?? '-',
            'App'        => $text['app'] ?? '',
            'Firmware'   => $text['ver'] ?? '',
            'Generation' => $text['gen'] ?? ''
        ];
    }

    //Nur der Namens-Browse (schnell, ein Aufruf für alle Geräte). Die eigentliche IP-Auflösung
    //(ZC_QueryService) passiert bewusst nicht mehr hier für jedes gefundene Gerät, da das bei vielen
    //Shellys das Öffnen des Konfigurators spürbar verlangsamt - siehe resolveMdnsIPAddress().
    private function mdnsSearch()
    {
        $mDNSInstanceIDs = IPS_GetInstanceListByModuleID('{780B2D48-916C-4D59-AD35-5A429B2355A5}');
        $resultServiceTypes = ZC_QueryServiceType($mDNSInstanceIDs[0], '_shelly._tcp', 'local');
        $shellies = [];
        foreach ($resultServiceTypes as $key => $device) {
            $shellies[] = ['Hostname' => $device['Name']];
        }
        return $shellies;
    }

    //Löst die IP-Adresse für genau einen Hostnamen per mDNS auf - wird erst bei Bedarf
    //(beim Speichern der MQTT-Einstellungen) aufgerufen, nicht mehr für jedes gefundene Gerät beim Formular-Öffnen.
    private function resolveMdnsIPAddress($hostname)
    {
        $mDNSInstanceIDs = IPS_GetInstanceListByModuleID('{780B2D48-916C-4D59-AD35-5A429B2355A5}');
        $deviceInfo = ZC_QueryService($mDNSInstanceIDs[0], $hostname, '_shelly._tcp', 'local.');
        if (!empty($deviceInfo)) {
            return $deviceInfo[0]['IPv4'][0] ?? null;
        }
        return null;
    }
}
