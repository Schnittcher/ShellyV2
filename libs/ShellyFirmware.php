<?php

declare(strict_types=1);

//Firmware der Shellies prüfen und das Stable-Update anstoßen (Shelly.CheckForUpdate / Shelly.Update per MQTT).
//Braucht MQTTHelper (sendMQTT). Die Antworten kommen auf "<FIRMWARE_RESPONSE_TOPIC><Shelly-ID>/rpc" und müssen über
//handleFirmwareResponse() in den Buffer gelegt werden. Die Ergebnisse stehen im Attribut "FirmwareStatus", laufende
//Updates im Attribut "FirmwareUpdates". Den Fortschritt meldet das Gerät auf "<Shelly-ID>/events/rpc", die Instanz muss
//diese Topics für die laufenden Updates empfangen (activeFirmwareUpdates()) und an handleFirmwareUpdateMessage() geben.
trait ShellyFirmware
{
    //Liegt unter dem Präfix, den der Konfigurator in seinem ReceiveData-Filter schon hat.
    private static string $FIRMWARE_RESPONSE_TOPIC = 'shellies/getComponentsConfigurator/fw/';

    //true, wenn das Topic eine Antwort auf eine Firmware-Anfrage war.
    private function handleFirmwareResponse(string $topic, string $payload): bool
    {
        if (!preg_match('#^' . preg_quote(self::$FIRMWARE_RESPONSE_TOPIC, '#') . '(.+)/rpc$#', $topic, $matches)) {
            return false;
        }
        $this->SetBuffer('FirmwareResponse_' . $matches[1], $payload);
        return true;
    }

    //Fragt alle Geräte gleichzeitig nach verfügbaren Updates und speichert die Ergebnisse.
    private function queryFirmwareUpdates(array $shellyIDs): void
    {
        //Balken abgeschlossener und fehlgeschlagener Updates ausblenden.
        $finished = array_diff(array_keys($this->readFirmwareUpdates()), $this->activeFirmwareUpdates());
        $this->modifyFirmwareUpdates(fn (array $updates) => array_diff_key($updates, array_flip($finished)));
        foreach ($finished as $id) {
            $this->showFirmwareProgress($id);
        }

        //Das Gerät fragt dafür beim Shelly-Server nach, das dauert einige Sekunden.
        $responses = $this->sendDeviceRequests($shellyIDs, 'Shelly.CheckForUpdate', [], 15);

        $status = $this->readFirmwareStatus();
        foreach ($shellyIDs as $id) {
            $response = $responses[$id] ?? null;
            //Die zuletzt bekannte IP-Adresse bleibt stehen.
            $ip = $status[$id]['IP'] ?? '';
            if ($response === null) {
                $status[$id] = ['State' => 'noAnswer', 'IP' => $ip];
            } elseif (isset($response['error'])) {
                $status[$id] = ['State' => 'error', 'IP' => $ip, 'Message' => (string) ($response['error']['message'] ?? '')];
            } else {
                $status[$id] = [
                    'State'  => 'checked',
                    'IP'     => $ip,
                    'Stable' => (string) ($response['result']['stable']['version'] ?? ''),
                    'Beta'   => (string) ($response['result']['beta']['version'] ?? '')
                ];
            }
        }

        $this->WriteAttributeString('FirmwareStatus', json_encode($status));

        //IP-Adressen der Geräte, die geantwortet haben, auffrischen.
        $this->requestDeviceIPs(array_keys($responses));
        $this->collectDeviceIPs(array_keys($responses), 5);
    }

    //Die IP-Adresse steht nicht in der "announce"-Meldung, sie kommt aus dem Status des Geräts. Senden und Abholen sind
    //getrennt, damit man dazwischen auf andere Antworten warten kann.
    private function requestDeviceIPs(array $shellyIDs): void
    {
        $this->publishDeviceRequests($shellyIDs, 'Shelly.GetStatus', []);
    }

    //Speichert die IP-Adressen und gibt alle bekannten zurück: [Shelly-ID => IP-Adresse]
    private function collectDeviceIPs(array $shellyIDs, float $maxWaitSeconds): array
    {
        $status = $this->readFirmwareStatus();
        foreach ($this->waitForDeviceResponses($shellyIDs, $maxWaitSeconds) as $id => $response) {
            $ip = (string) (($response['result']['eth']['ip'] ?? '') ?: ($response['result']['wifi']['sta_ip'] ?? ''));
            if ($ip != '') {
                $status[$id]['IP'] = $ip;
            }
        }
        $this->WriteAttributeString('FirmwareStatus', json_encode($status));
        return array_filter(array_map(fn ($info) => $info['IP'] ?? '', $status));
    }

    //Startet das Update auf die Stable- oder Beta-Version. Berücksichtigt nur Geräte, für die bei der letzten Suche eine
    //solche Version gefunden wurde.
    //Rückgabe: Anzahl der Geräte, an die der Befehl ging.
    private function startFirmwareUpdates(array $shellyIDs, string $stage): int
    {
        $status = $this->readFirmwareStatus();
        $running = $this->activeFirmwareUpdates();
        $key = $stage == 'beta' ? 'Beta' : 'Stable';
        $targets = array_values(array_filter($shellyIDs, fn ($id) => ($status[$id][$key] ?? '') != '' && !in_array($id, $running)));
        if (count($targets) == 0) {
            return 0;
        }

        //Vor dem Senden eintragen und den Empfangsfilter setzen, sonst gehen die ersten Meldungen verloren.
        $this->modifyFirmwareUpdates(function (array $updates) use ($targets, $status, $key)
        {
            foreach ($targets as $id) {
                $updates[$id] = ['Phase' => 'started', 'Percent' => 0, 'Target' => $status[$id][$key], 'Since' => time()];
            }
            return $updates;
        });
        $this->setReceiveFilter();

        $responses = $this->sendDeviceRequests($targets, 'Shelly.Update', ['stage' => $key == 'Beta' ? 'beta' : 'stable'], 5);
        foreach ($targets as $id) {
            $response = $responses[$id] ?? null;
            if ($response === null) {
                $status[$id]['State'] = 'noAnswer';
            } elseif (isset($response['error'])) {
                $status[$id]['State'] = 'error';
                $status[$id]['Message'] = (string) ($response['error']['message'] ?? '');
            } else {
                $status[$id]['State'] = 'started';
                $status[$id]['Target'] = $status[$id][$key];
            }
        }
        $this->WriteAttributeString('FirmwareStatus', json_encode($status));

        //Geräte, die den Befehl nicht angenommen haben, haben kein laufendes Update.
        $this->modifyFirmwareUpdates(function (array $updates) use ($targets, $status)
        {
            foreach ($targets as $id) {
                if ($status[$id]['State'] != 'started') {
                    unset($updates[$id]);
                }
            }
            return $updates;
        });
        $this->setReceiveFilter();
        return count($targets);
    }

    //Meldungen eines Geräts mit laufendem Update. true, wenn die Meldung dazu gehörte.
    private function handleFirmwareUpdateMessage(string $topic, string $payload): bool
    {
        if (!preg_match('#^(.+)/(events/rpc|online)$#', $topic, $matches)) {
            return false;
        }
        $id = $matches[1];
        $update = $this->readFirmwareUpdates()[$id] ?? null;
        if ($update === null) {
            return false;
        }

        if ($matches[2] == 'online') {
            //Nach dem Neustart nachfragen, damit das Gerät seine neue Version meldet.
            if ($payload == 'true' && $update['Phase'] == 'restarting') {
                $this->sendMQTT('shellies/command', 'announce');
            }
            return true;
        }

        foreach (json_decode($payload, true)['params']['events'] ?? [] as $event) {
            if (($event['component'] ?? '') != 'sys') {
                continue;
            }
            switch ($event['event'] ?? '') {
                case 'ota_begin':
                    $changes = ['Phase' => 'progress'];
                    break;
                case 'ota_progress':
                    $changes = ['Phase' => 'progress', 'Percent' => (int) ($event['progress_percent'] ?? 0)];
                    break;
                case 'ota_success':
                    $changes = ['Phase' => 'restarting', 'Percent' => 100];
                    break;
                case 'ota_error':
                    $changes = ['Phase' => 'failed', 'Message' => (string) ($event['msg'] ?? '')];
                    break;
                default:
                    continue 2;
            }
            $this->changeFirmwareUpdate($id, $changes);
            $this->showFirmwareProgress($id);

            if ($changes['Phase'] == 'failed') {
                $status = $this->readFirmwareStatus();
                $status[$id] = array_merge($status[$id] ?? [], ['State' => 'error', 'Message' => $changes['Message']]);
                $this->WriteAttributeString('FirmwareStatus', json_encode($status));
                $this->setReceiveFilter();
                $this->updateFirmwareList();
            }
        }
        return true;
    }

    //Das Gerät hat sich mit dieser Version gemeldet, ist es die Zielversion, ist das Update fertig.
    private function finishFirmwareUpdate(string $id, string $version): void
    {
        $update = $this->readFirmwareUpdates()[$id] ?? null;
        if ($update === null || $update['Phase'] == 'done' || $version != $update['Target']) {
            return;
        }
        $this->changeFirmwareUpdate($id, ['Phase' => 'done', 'Percent' => 100]);
        //Die gefundenen Versionen sind damit überholt (sonst stünde nach einer Beta die ältere Stable als Update da).
        $status = $this->readFirmwareStatus();
        $status[$id] = array_merge($status[$id] ?? [], ['Stable' => '', 'Beta' => '']);
        $this->WriteAttributeString('FirmwareStatus', json_encode($status));
        $this->showFirmwareProgress($id);
        $this->setReceiveFilter();
        $this->updateFirmwareList();
    }

    //Fertige Updates und solche, von denen lange nichts mehr kam, fallen weg.
    private function cleanupFirmwareUpdates(): void
    {
        $this->modifyFirmwareUpdates(fn (array $updates) => array_filter($updates, fn ($update) => $update['Phase'] != 'done' && $update['Since'] + 900 >= time()));
    }

    //Geräte, deren Update gerade läuft.
    private function activeFirmwareUpdates(): array
    {
        return array_keys(array_filter($this->readFirmwareUpdates(), fn ($update) => !in_array($update['Phase'], ['done', 'failed']) && $update['Since'] + 900 >= time()));
    }

    //Formularelement für den Fortschritt eines Geräts, sichtbar nur bei einem Update.
    private function getFirmwareProgressBar(string $id, string $name): array
    {
        $update = $this->readFirmwareUpdates()[$id] ?? null;
        return [
            'type'    => 'ProgressBar',
            'name'    => 'Progress_' . md5($id),
            'width'   => '600px',
            'visible' => $update !== null,
            'current' => $update['Percent'] ?? 0,
            'caption' => $update === null ? '' : $this->getFirmwareProgressCaption($name, $update)
        ];
    }

    private function showFirmwareProgress(string $id): void
    {
        $bar = $this->getFirmwareProgressBar($id, $this->getFirmwareDeviceName($id));
        foreach (['visible', 'current', 'caption'] as $field) {
            $this->UpdateFormField($bar['name'], $field, $bar[$field]);
        }
    }

    private function getFirmwareProgressCaption(string $name, array $update): string
    {
        $text = match ($update['Phase']) {
            'progress'   => $update['Percent'] . ' %',
            'restarting' => $this->Translate('Restarting'),
            'done'       => $this->Translate('Finished') . ' (' . $update['Target'] . ')',
            'failed'     => $this->Translate('Error') . ': ' . ($update['Message'] ?? ''),
            default      => $this->Translate('Waiting for the device')
        };
        return $name . ': ' . $text;
    }

    private function readFirmwareUpdates(): array
    {
        return json_decode($this->ReadAttributeString('FirmwareUpdates'), true) ?: [];
    }

    private function changeFirmwareUpdate(string $id, array $changes): void
    {
        $this->modifyFirmwareUpdates(function (array $updates) use ($id, $changes)
        {
            if (isset($updates[$id])) {
                $updates[$id] = array_merge($updates[$id], $changes);
            }
            return $updates;
        });
    }

    //Meldungen mehrerer Geräte können gleichzeitig eintreffen, deshalb mit Semaphore.
    private function modifyFirmwareUpdates(callable $change): void
    {
        $semaphore = 'SHY_Firmware_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($semaphore, 2000)) {
            return;
        }
        $this->WriteAttributeString('FirmwareUpdates', json_encode($change($this->readFirmwareUpdates())));
        IPS_SemaphoreLeave($semaphore);
    }

    //Zeilen der Firmware-Liste. $devices: [['ID' => ..., 'Name' => ..., 'InstanceName' => ..., 'DeviceType' => ..., 'Version' => ...], ...]
    private function getFirmwareRows(array $devices): array
    {
        $status = $this->readFirmwareStatus();
        $running = $this->activeFirmwareUpdates();
        $rows = [];
        foreach ($devices as $device) {
            $info = $status[$device['ID']] ?? [];
            //Nach einem Update meldet das Gerät die neue Version, dann ist das gefundene Update erledigt.
            $stable = ($info['Stable'] ?? '') == $device['Version'] ? '' : ($info['Stable'] ?? '');
            $beta = ($info['Beta'] ?? '') == $device['Version'] ? '' : ($info['Beta'] ?? '');

            //Nach der Suche zeigt ein Strich, dass es keine neuere Version gibt.
            $none = isset($info['Stable']) ? '–' : '';

            $text = '';
            switch ($info['State'] ?? '') {
                case 'checked':
                    $text = $stable != '' ? $this->Translate('Update available') : ($beta != '' ? $this->Translate('Beta available') : $this->Translate('Up to date'));
                    break;
                case 'started':
                    $text = ($info['Target'] ?? '') != $device['Version'] ? $this->Translate('Update started') : $this->Translate('Up to date');
                    break;
                case 'noAnswer':
                    $text = $this->Translate('No answer');
                    break;
                case 'error':
                    $text = $this->Translate('Error') . ': ' . ($info['Message'] ?? '');
                    break;
            }

            //Während eines Updates lässt sich kein zweites starten.
            $isRunning = in_array($device['ID'], $running);
            if ($isRunning) {
                $text = $this->Translate('Update running');
            }

            $rows[] = [
                'Selected'     => false,
                'MQTTTopic'    => $device['ID'],
                'Name'         => $device['Name'],
                'InstanceName' => $device['InstanceName'],
                'IPAddress'    => $info['IP'] ?? '',
                'DeviceType'   => $device['DeviceType'],
                'Version'      => $device['Version'],
                'Stable'       => $stable ?: $none,
                'Beta'         => $beta ?: $none,
                'State'        => $text,
                //Nur ein nicht leeres Feld löst das onClick der Spalte aus.
                'Action'       => ($stable != '' || $beta != '') && !$isRunning ? $this->Translate('Update') : '',
                'Settings'     => $this->Translate('Open')
            ];
        }
        usort($rows, fn ($a, $b) => strnatcasecmp($a['MQTTTopic'], $b['MQTTTopic']));
        return $rows;
    }

    private function readFirmwareStatus(): array
    {
        return json_decode($this->ReadAttributeString('FirmwareStatus'), true) ?: [];
    }

    //Sendet dieselbe Methode an alle Geräte und wartet gemeinsam auf die Antworten.
    //Rückgabe: [Shelly-ID => dekodierte Antwort], Geräte ohne Antwort fehlen.
    private function sendDeviceRequests(array $shellyIDs, string $method, array $params, float $maxWaitSeconds): array
    {
        $this->publishDeviceRequests($shellyIDs, $method, $params);
        return $this->waitForDeviceResponses($shellyIDs, $maxWaitSeconds);
    }

    private function publishDeviceRequests(array $shellyIDs, string $method, array $params): void
    {
        foreach ($shellyIDs as $id) {
            $this->SetBuffer('FirmwareResponse_' . $id, '');

            $payload = ['id' => 1, 'src' => self::$FIRMWARE_RESPONSE_TOPIC . $id, 'method' => $method];
            if ($params !== []) {
                $payload['params'] = $params;
            }
            $this->sendMQTT($id . '/rpc', json_encode($payload, JSON_UNESCAPED_SLASHES));
        }
    }

    private function waitForDeviceResponses(array $shellyIDs, float $maxWaitSeconds): array
    {
        $responses = [];
        $start = microtime(true);
        while (count($responses) < count($shellyIDs) && (microtime(true) - $start) < $maxWaitSeconds) {
            IPS_Sleep(100);
            foreach ($shellyIDs as $id) {
                $value = isset($responses[$id]) ? '' : $this->GetBuffer('FirmwareResponse_' . $id);
                if ($value != '') {
                    $responses[$id] = json_decode($value, true) ?: [];
                    $this->SetBuffer('FirmwareResponse_' . $id, '');
                }
            }
        }

        return $responses;
    }
}
