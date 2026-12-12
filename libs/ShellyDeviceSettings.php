<?php

declare(strict_types=1);

//Einstellungen eines Shellys für das Popup im Konfigurator lesen und schreiben: Gerät (Shelly.GetConfig,
//<Komponente>.SetConfig), Kanäle (Shelly.GetComponents), automatische Updates (Zeitplan) und Info (Shelly.GetStatus).
//Braucht ShellyFirmware (sendDeviceRequests). Bewusst nicht dabei: WLAN, MQTT und Anmeldung - ein Fehler dort macht das
//Gerät unerreichbar.
trait ShellyDeviceSettings
{
    //Uhrzeit des Zeitplans für automatische Updates (Sekunde Minute Stunde Tag Monat Wochentag).
    private static string $AUTO_UPDATE_TIME = '0 0 3 * * *';

    //Formularfeld => [RPC-Komponente, Pfad in deren "config", Schlüssel in Shelly.GetConfig, Typ]
    private static array $DEVICE_SETTINGS = [
        'SettingsName'         => ['Sys', ['device', 'name'], 'sys', 'string'],
        'SettingsEco'          => ['Sys', ['device', 'eco_mode'], 'sys', 'bool'],
        'SettingsDiscoverable' => ['Sys', ['device', 'discoverable'], 'sys', 'bool'],
        'SettingsCloud'        => ['Cloud', ['enable'], 'cloud', 'bool'],
        'SettingsBluetooth'    => ['BLE', ['enable'], 'ble', 'bool'],
        'SettingsMatter'       => ['Matter', ['enable'], 'matter', 'bool'],
        'SettingsZigbee'       => ['Zigbee', ['enable'], 'zigbee', 'bool'],
        'SettingsKnx'          => ['KNX', ['enable'], 'knx', 'bool'],
        'SettingsModbus'       => ['Modbus', ['enable'], 'modbus', 'bool'],
        'SettingsTimezone'     => ['Sys', ['location', 'tz'], 'sys', 'string'],
        'SettingsLatitude'     => ['Sys', ['location', 'lat'], 'sys', 'number'],
        'SettingsLongitude'    => ['Sys', ['location', 'lon'], 'sys', 'number']
    ];

    //Komponenten, deren Name sich setzen lässt: Typ im Schlüssel => RPC-Komponente
    private static array $CHANNEL_COMPONENTS = [
        'switch'       => 'Switch', 'cover' => 'Cover', 'input' => 'Input', 'light' => 'Light', 'rgb' => 'RGB', 'rgbw' => 'RGBW',
        'cct'          => 'CCT', 'rgbcct' => 'RGBCCT', 'em' => 'EM', 'em1' => 'EM1', 'pm1' => 'PM1', 'cb' => 'CB',
        'temperature'  => 'Temperature', 'humidity' => 'Humidity', 'voltmeter' => 'Voltmeter', 'illuminance' => 'Illuminance',
        'smoke'        => 'Smoke', 'flood' => 'Flood', 'thermostat' => 'Thermostat', 'boolean' => 'Boolean', 'number' => 'Number',
        'enum'         => 'Enum', 'text' => 'Text', 'button' => 'Button', 'group' => 'Group', 'blutrv' => 'BluTrv',
        'bthomedevice' => 'BTHomeDevice', 'bthomesensor' => 'BTHomeSensor'
    ];

    //Einstellungen je Kanal: Feld in der "config" => [Typ, Beschriftung, Zusatz des Formularelements]
    private static array $CHANNEL_FIELDS = [
        'initial_state'            => ['select', 'State after power on', []],
        'in_mode'                  => ['select', 'Input mode', []],
        'auto_on'                  => ['bool', 'Switch on automatically', []],
        'auto_on_delay'            => ['number', 'Switch on after', ['suffix' => ' s', 'digits' => 1, 'minimum' => 0]],
        'auto_off'                 => ['bool', 'Switch off automatically', []],
        'auto_off_delay'           => ['number', 'Switch off after', ['suffix' => ' s', 'digits' => 1, 'minimum' => 0]],
        'power_limit'              => ['number', 'Power limit', ['suffix' => ' W', 'minimum' => 0]],
        'transition_duration'      => ['number', 'Transition time (0 to 100 %)', ['suffix' => ' s', 'digits' => 1, 'minimum' => 0]],
        'min_brightness_on_toggle' => ['number', 'Minimum brightness on toggle', ['suffix' => ' %', 'minimum' => 0, 'maximum' => 100]],
        'maxtime_open'             => ['number', 'Maximum opening time', ['suffix' => ' s', 'digits' => 1, 'minimum' => 0]],
        'maxtime_close'            => ['number', 'Maximum closing time', ['suffix' => ' s', 'digits' => 1, 'minimum' => 0]],
        'invert_directions'        => ['bool', 'Invert directions (needs a restart)', []],
        'swap_inputs'              => ['bool', 'Swap inputs', []],
        'type'                     => ['select', 'Input type', []],
        'invert'                   => ['bool', 'Invert input', []],
        'enable'                   => ['bool', 'Input enabled', []]
    ];

    //Auswahlwerte laut Shelly-API, je Kanaltyp. "light" gilt auch für rgb, rgbw, cct und rgbcct.
    private static array $CHANNEL_OPTIONS = [
        'switch' => [
            'initial_state' => ['off', 'on', 'restore_last', 'match_input'],
            'in_mode'       => ['momentary', 'follow', 'flip', 'detached', 'cycle', 'activate']
        ],
        'light' => [
            'initial_state' => ['off', 'on', 'restore_last', 'toggle'],
            'in_mode'       => ['follow', 'flip', 'activate', 'detached', 'dim', 'dual_dim']
        ],
        'cover' => [
            'initial_state' => ['open', 'closed', 'stopped'],
            'in_mode'       => ['single', 'dual', 'detached']
        ],
        'input' => [
            'type' => ['switch', 'button', 'analog', 'count']
        ]
    ];

    private static array $OPTION_CAPTIONS = [
        'off'          => 'Off', 'on' => 'On', 'restore_last' => 'Restore last state', 'match_input' => 'Like the input',
        'toggle'       => 'Toggle', 'open' => 'Open cover', 'closed' => 'Closed', 'stopped' => 'Stopped',
        'momentary'    => 'Momentary (button)', 'follow' => 'Follow the input', 'flip' => 'Flip on change', 'detached' => 'Detached',
        'cycle'        => 'Cycle', 'activate' => 'Activate', 'dim' => 'Dimming', 'dual_dim' => 'Dimming with two buttons',
        'single'       => 'One input', 'dual' => 'Two inputs', 'switch' => 'Switch', 'button' => 'Push button', 'analog' => 'Analog',
        'count'        => 'Counter'
    ];

    //Liest die Einstellungen des Geräts und gibt je Formularfeld den Wert zurück; Felder, die das Gerät nicht kennt, fehlen.
    //null, wenn das Gerät nicht antwortet. Der Stand wird für saveSettings() gemerkt.
    private function readSettings(string $id): ?array
    {
        $config = $this->sendDeviceRequests([$id], 'Shelly.GetConfig', [], 5)[$id]['result'] ?? null;
        if (!is_array($config)) {
            return null;
        }
        $values = [];
        $meta = [];
        foreach (self::$DEVICE_SETTINGS as $field => [$component, $path, $key, $type]) {
            $value = $config[$key] ?? null;
            foreach ($path as $part) {
                if (!is_array($value) || !array_key_exists($part, $value)) {
                    continue 2;
                }
                $value = $value[$part];
            }
            $values[$field] = $this->castSetting($value, $type);
        }
        //LEDs der Plugs: Der Schlüssel heißt je Modell anders (plugs_ui, plugpm_ui, ...).
        foreach ($config as $key => $component) {
            if (str_ends_with((string) $key, '_ui') && isset($component['leds']['mode'])) {
                $values['SettingsLed'] = (string) $component['leds']['mode'];
                $meta['led'] = strtoupper((string) $key);
            }
        }
        $jobs = $this->sendDeviceRequests([$id], 'Schedule.List', [], 5)[$id]['result']['jobs'] ?? null;
        if (is_array($jobs)) {
            $values['SettingsAutoUpdate'] = 'off';
            $meta['updateJobs'] = [];
            foreach ($jobs as $job) {
                $methods = array_map(fn ($call) => strtolower((string) ($call['method'] ?? '')), $job['calls'] ?? []);
                //Nur Zeitpläne, die nichts anderes tun als zu aktualisieren, werden angefasst.
                if (count($methods) == 0 || array_values(array_unique($methods)) !== ['shelly.update']) {
                    continue;
                }
                $meta['updateJobs'][] = (int) $job['id'];
                if ($job['enable'] ?? false) {
                    $values['SettingsAutoUpdate'] = (string) ($job['calls'][0]['params']['stage'] ?? 'stable');
                }
            }
        }
        $this->SendDebug('Settings ' . $id, json_encode([$values, $meta]), 0);
        $this->SetBuffer('Settings_' . $id, json_encode(['values' => $values, 'meta' => $meta]));
        return $values;
    }

    //Kurze Zeile zum Zustand des Geräts (nur Anzeige).
    private function readDeviceInfo(string $id): string
    {
        $status = $this->sendDeviceRequests([$id], 'Shelly.GetStatus', [], 5)[$id]['result'] ?? [];
        $info = [];
        if (($status['wifi']['rssi'] ?? 0) != 0) {
            $info[] = $this->Translate('WiFi signal') . ': ' . $status['wifi']['rssi'] . ' dBm';
        }
        if (isset($status['sys']['uptime'])) {
            $uptime = (int) $status['sys']['uptime'];
            $info[] = $this->Translate('Uptime') . ': ' . intdiv($uptime, 86400) . ' d ' . intdiv($uptime % 86400, 3600) . ' h';
        }
        foreach ($status as $component) {
            $temperature = $component['temperature']['tC'] ?? null;
            if ($temperature !== null) {
                $info[] = $this->Translate('Device temperature') . ': ' . round((float) $temperature) . ' °C';
                break;
            }
        }
        if ($status['sys']['restart_required'] ?? false) {
            $info[] = $this->Translate('Restart required');
        }
        return implode(' · ', $info);
    }

    //Schreibt nur, was sich gegenüber dem gelesenen Stand geändert hat.
    //Rückgabe: ['error' => Meldung oder '', 'restart' => bool]
    private function saveSettings(string $id, array $values): array
    {
        $buffer = json_decode($this->GetBuffer('Settings_' . $id), true) ?: ['values' => [], 'meta' => []];
        $configs = [];
        $autoUpdate = null;
        foreach ($buffer['values'] as $field => $old) {
            if (!array_key_exists($field, $values)) {
                continue;
            }
            $type = self::$DEVICE_SETTINGS[$field][3] ?? 'string';
            $new = $this->castSetting($values[$field], $type);
            if (!$this->settingChanged($old, $new, $type)) {
                continue;
            }
            if ($field == 'SettingsAutoUpdate') {
                $autoUpdate = $new;
                continue;
            }
            [$component, $path] = $field == 'SettingsLed' ? [$buffer['meta']['led'], ['leds', 'mode']] : self::$DEVICE_SETTINGS[$field];
            $value = $new === '' ? null : $new;
            foreach (array_reverse($path) as $part) {
                $value = [$part => $value];
            }
            $configs[$component] = array_replace_recursive($configs[$component] ?? [], $value);
            $buffer['values'][$field] = $new;
        }

        $result = ['error' => '', 'restart' => false];
        foreach ($configs as $component => $config) {
            if (!$this->sendSetting($id, $component . '.SetConfig', ['config' => $config], $result)) {
                return $result;
            }
        }
        if ($autoUpdate !== null) {
            foreach ($buffer['meta']['updateJobs'] ?? [] as $job) {
                if (!$this->sendSetting($id, 'Schedule.Delete', ['id' => $job], $result)) {
                    return $result;
                }
            }
            $buffer['meta']['updateJobs'] = [];
            if ($autoUpdate != 'off') {
                $job = ['enable' => true, 'timespec' => self::$AUTO_UPDATE_TIME, 'calls' => [['method' => 'Shelly.Update', 'params' => ['stage' => $autoUpdate]]]];
                if (!$this->sendSetting($id, 'Schedule.Create', $job, $result, $created)) {
                    return $result;
                }
                $buffer['meta']['updateJobs'] = [(int) ($created['id'] ?? 0)];
            }
            $buffer['values']['SettingsAutoUpdate'] = $autoUpdate;
        }
        $this->SetBuffer('Settings_' . $id, json_encode($buffer));
        return $result;
    }

    //Kanäle mit Namen und Einstellungen. Quelle ist Shelly.GetComponents (seitenweise), weil dort auch die dynamischen
    //Komponenten stehen. Rückgabe: ['switch:0' => ['ChannelName' => ..., 'Ch_in_mode' => ...]], nur mit vorhandenen Feldern.
    //Der Stand wird für saveChannels() gemerkt.
    private function readChannels(string $id): array
    {
        $channels = [];
        $offset = 0;
        for ($page = 0; $page < 40; $page++) {
            $result = $this->sendDeviceRequests([$id], 'Shelly.GetComponents', ['include' => ['config'], 'offset' => $offset], 5)[$id]['result'] ?? [];
            $components = $result['components'] ?? [];
            foreach ($components as $component) {
                $key = (string) ($component['key'] ?? '');
                $config = $component['config'] ?? [];
                $type = explode(':', $key)[0];
                if (!isset(self::$CHANNEL_COMPONENTS[$type]) || !array_key_exists('name', $config)) {
                    continue;
                }
                $channel = ['ChannelName' => (string) $config['name']];
                if ($this->channelOptionType($type) != '') {
                    foreach (self::$CHANNEL_FIELDS as $field => [$fieldType]) {
                        //Ohne Wert (null) kennt das Gerät die Einstellung nicht.
                        if (isset($config[$field])) {
                            $channel['Ch_' . $field] = $this->castSetting($config[$field], $fieldType);
                        }
                    }
                }
                $channels[$key] = $channel;
            }
            $offset += count($components);
            if (count($components) == 0 || $offset >= ($result['total'] ?? 0)) {
                break;
            }
        }
        $this->SendDebug('Channels ' . $id, json_encode($channels), 0);
        $this->SetBuffer('Channels_' . $id, json_encode($channels));
        return $channels;
    }

    //Zeilen der Kanalliste. Jede Zeile hat alle Felder, damit das Skript des Buttons "Speichern" sie lesen kann.
    private function getChannelRows(array $channels, array $instanceNames): array
    {
        $rows = [];
        foreach ($channels as $key => $channel) {
            $row = ['Key' => $key, 'InstanceName' => $instanceNames[$key] ?? ''];
            foreach (self::$CHANNEL_FIELDS as $field => [$type]) {
                $row['Ch_' . $field] = ['bool' => false, 'number' => 0, 'select' => ''][$type];
            }
            $rows[] = array_merge($row, $channel);
        }
        return $rows;
    }

    //Formular zum Bearbeiten eines Kanals: nur die Felder, die dieser Kanal kennt.
    private function buildChannelForm(string $id, string $key): array
    {
        $channel = (json_decode($this->GetBuffer('Channels_' . $id), true) ?: [])[$key] ?? [];
        $options = self::$CHANNEL_OPTIONS[$this->channelOptionType(explode(':', $key)[0])] ?? [];
        $form = [['type' => 'ValidationTextBox', 'name' => 'ChannelName', 'caption' => $this->Translate('Name'), 'width' => '400px']];
        foreach (self::$CHANNEL_FIELDS as $field => [$type, $caption, $extra]) {
            if (!array_key_exists('Ch_' . $field, $channel)) {
                continue;
            }
            $element = ['name' => 'Ch_' . $field, 'caption' => $this->Translate($caption)] + $extra;
            if ($type == 'bool') {
                $element['type'] = 'CheckBox';
            } elseif ($type == 'number') {
                $element['type'] = 'NumberSpinner';
            } else {
                $values = $options[$field] ?? [];
                //Ein unbekannter Wert des Geräts bleibt wählbar.
                if (!in_array($channel['Ch_' . $field], $values)) {
                    $values[] = $channel['Ch_' . $field];
                }
                $element['type'] = 'Select';
                $element['width'] = '400px';
                $element['options'] = array_map(fn ($value) => ['caption' => $this->Translate(self::$OPTION_CAPTIONS[$value] ?? $value), 'value' => $value], $values);
            }
            $form[] = $element;
        }
        return $form;
    }

    //Schreibt je Kanal nur die geänderten Werte. Rückgabe: ['error' => Meldung oder '', 'restart' => bool]
    private function saveChannels(string $id, array $channels): array
    {
        $loaded = json_decode($this->GetBuffer('Channels_' . $id), true) ?: [];
        $result = ['error' => '', 'restart' => false];
        foreach ($loaded as $key => $channel) {
            [$type, $number] = explode(':', $key);
            $config = [];
            foreach ($channel as $field => $old) {
                if (!array_key_exists($field, $channels[$key] ?? [])) {
                    continue;
                }
                $name = $field == 'ChannelName' ? 'name' : substr($field, 3);
                $valueType = self::$CHANNEL_FIELDS[$name][0] ?? 'string';
                $new = $this->castSetting($channels[$key][$field], $valueType);
                if (!$this->settingChanged($old, $new, $valueType)) {
                    continue;
                }
                $config[$name] = $new === '' ? null : $new;
                $loaded[$key][$field] = $new;
            }
            if (count($config) == 0) {
                continue;
            }
            if (!$this->sendSetting($id, self::$CHANNEL_COMPONENTS[$type] . '.SetConfig', ['id' => (int) $number, 'config' => $config], $result)) {
                $result['error'] = $key . ': ' . $result['error'];
                return $result;
            }
            $this->SetBuffer('Channels_' . $id, json_encode($loaded));
        }
        return $result;
    }

    //Setzt je Gerät den Namen. $names: [Shelly-ID => Name]. Rückgabe: IDs der Geräte, die ihn übernommen haben.
    private function writeDeviceNames(array $names): array
    {
        foreach ($names as $id => $name) {
            $this->publishDeviceRequests([$id], 'Sys.SetConfig', ['config' => ['device' => ['name' => $name]]]);
        }
        $responses = $this->waitForDeviceResponses(array_keys($names), 5);
        return array_keys(array_filter($responses, fn ($response) => !isset($response['error'])));
    }

    //Sendet eine Änderung und trägt Fehler bzw. "Neustart nötig" in $result ein. false bei einem Fehler.
    private function sendSetting(string $id, string $method, array $params, array &$result, mixed &$answer = null): bool
    {
        $response = $this->sendDeviceRequests([$id], $method, $params, 5)[$id] ?? null;
        if ($response === null) {
            $result['error'] = $this->Translate('The device did not answer.');
            return false;
        }
        if (isset($response['error'])) {
            $result['error'] = $this->Translate('Error') . ': ' . ($response['error']['message'] ?? '');
            return false;
        }
        $answer = $response['result'] ?? [];
        $result['restart'] = $result['restart'] || ($answer['restart_required'] ?? false);
        return true;
    }

    private function channelOptionType(string $type): string
    {
        if (in_array($type, ['light', 'rgb', 'rgbw', 'cct', 'rgbcct'])) {
            return 'light';
        }
        return isset(self::$CHANNEL_OPTIONS[$type]) ? $type : '';
    }

    //Vergleich nach dem Umwandeln, das Formular liefert Zahlen z.B. als int statt float.
    private function settingChanged(mixed $old, bool|float|string $new, string $type): bool
    {
        $old = $this->castSetting($old, $type);
        return $type == 'number' ? abs($new - $old) > 0.000001 : $new !== $old;
    }

    private function castSetting(mixed $value, string $type): bool|float|string
    {
        return match ($type) {
            'bool'   => (bool) $value,
            'number' => (float) $value,
            default  => trim((string) $value)
        };
    }
}
