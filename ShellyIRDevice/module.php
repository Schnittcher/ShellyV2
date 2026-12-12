<?php

declare(strict_types=1);
require_once __DIR__ . '/../libs/MQTTHelper.php';
require_once __DIR__ . '/../libs/DebugHelperStrict.php';
require_once __DIR__ . '/../libs/ShellyRPCWait.php';

//Eine IR-Fernbedienung (irdevice:N) des Shelly IR Controller Gen4 mit ihren Tasten (ircode:N). Die Tasten lernt man im Formular an (Taste
//anlernen, Original-Fernbedienung auf den Controller richten und drücken), gesendet wird per Variable, Funktion oder aus dem Formular. Die
//IR-API des Geräts ist in der Shelly-Doku als Vorschau gekennzeichnet und kann sich noch ändern.
//
//Die Instanz arbeitet eigenständig (ohne ShellyModuleBase): Sie liest per Shelly.GetComponents die Fernbedienung und ihre Tasten (ircode mit der
//Config device_id = ID der Fernbedienung) und legt je Taste eine Variable mit Aktion an (oder eine Auswahl-Variable für alle Tasten).
class ShellyIRDevice extends IPSModuleStrict
{
    use MQTTHelper;
    use StrictDebugHelper;
    use ShellyRPCWait;

    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
        $this->RegisterPropertyString('MQTTTopic', '');
        //Nummer der Fernbedienung am Controller (irdevice:<ID>, 200 bis 299)
        $this->RegisterPropertyInteger('IRDeviceID', 200);
        //'buttons': eine Variable je Taste, 'selection': eine Auswahl-Variable mit allen Tasten
        $this->RegisterPropertyString('CodeVariables', 'buttons');
        //Tasten und Angaben der Fernbedienung vom letzten Auslesen: Rückfall für das Formular nach einem Neustart und Vergleich beim nächsten Auslesen.
        $this->RegisterAttributeString('Codes', '[]');
        $this->RegisterAttributeString('RemoteInfo', '{}');
        $this->RegisterTimer('LearnPoll', 0, 'SHY_IRLearnPoll($_IPS["TARGET"]);');

        $this->RegisterVariableBoolean('Reachable', $this->Translate('Reachable'), $this->stateOptions('Online', 'Offline', 65280, 16711680), 99);
        $this->RegisterVariableBoolean('Learning', $this->Translate('Learning a button'), $this->stateOptions('Learning', 'Idle', 16753920, -1), 98);
        $this->RegisterVariableString('LastCode', $this->Translate('Last sent button'), ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION], 97);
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
        $topic = $this->ReadPropertyString('MQTTTopic');
        $this->SetReceiveDataFilter('.*' . $topic . '.*');
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);

        //Variablen nach der Einstellung "CodeVariables" neu aufbauen (aus dem gemerkten Stand der Tasten).
        $this->maintainCodeVariables($this->codes(), $this->codes(), false);

        if ($topic != '' && $this->HasActiveParent()) {
            $this->RegisterOnceTimer('IRRead', 'SHY_IRRead($_IPS["TARGET"]);');
        }
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        parent::MessageSink($TimeStamp, $SenderID, $Message, $Data);
        if ($Message == FM_CONNECT && $SenderID == $this->InstanceID) {
            $this->RegisterOnceTimer('IRRead', 'SHY_IRRead($_IPS["TARGET"]);');
        }
    }

    public function GetConfigurationForm(): string
    {
        $Form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        foreach ($Form['actions'] as $index => $item) {
            if (($item['name'] ?? '') == 'IRCodes') {
                $Form['actions'][$index]['values'] = $this->formRows($this->codes());
            }
            if (($item['name'] ?? '') == 'RemoteInfo') {
                $Form['actions'][$index]['caption'] = $this->remoteInfoText();
            }
        }
        return json_encode($Form);
    }

    //Fernbedienung und Tasten vom Controller lesen (Shelly.GetComponents, seitenweise). Die Antwort legt die Variablen an bzw. aktualisiert sie.
    public function IRRead(): void
    {
        if ($this->ReadPropertyString('MQTTTopic') == '' || !$this->HasActiveParent()) {
            return;
        }
        $started = (float) $this->GetBuffer('readStarted');
        if ($started > 0 && (microtime(true) - $started) < 15) {
            return;
        }
        $this->SetBuffer('readStarted', (string) microtime(true));
        $this->SetBuffer('readAccumulator', json_encode([]));
        $this->SetBuffer('readPages', '0');
        $this->requestPage(0);
    }

    //Einstiegspunkt des Timers für die nächste Seite (SendDataToParent() darf nicht direkt aus ReceiveData() heraus laufen).
    public function IRRunNextPage(): void
    {
        $this->requestPage((int) $this->GetBuffer('readNext'));
    }

    //Sendet die Taste (Nummer des ircode am Controller). Rückgabe: true, wenn der Befehl gesendet wurde.
    public function IREmit(int $CodeID): bool
    {
        $code = $this->codeByID($CodeID);
        if ($code === null) {
            $this->LogMessage($this->Translate('Unknown button') . ': ' . $CodeID, KL_WARNING);
            return false;
        }
        $this->callRPC('IRCode.Emit', ['id' => $CodeID], 'iremit');
        $this->SetValue('LastCode', $code['Name']);
        return true;
    }

    //Sendet die Taste mit diesem Namen (Groß-/Kleinschreibung egal).
    public function IREmitByName(string $Name): bool
    {
        foreach ($this->codes() as $code) {
            if (strcasecmp($code['Name'], trim($Name)) == 0) {
                return $this->IREmit($code['ID']);
            }
        }
        $this->LogMessage($this->Translate('Unknown button') . ': ' . $Name, KL_WARNING);
        return false;
    }

    //Sendet die erste Taste mit dieser Funktion (zum Beispiel "volume_up").
    public function IREmitFunction(string $Function): bool
    {
        foreach ($this->codes() as $code) {
            if (strcasecmp($code['Function'], trim($Function)) == 0) {
                return $this->IREmit($code['ID']);
            }
        }
        $this->LogMessage($this->Translate('Unknown function') . ': ' . $Function, KL_WARNING);
        return false;
    }

    //Startet das Anlernen einer Taste: Danach die Taste der Original-Fernbedienung auf den Controller richten und drücken. Der Fortschritt steht im
    //Formular (Feld "LearnStatus"). Ohne Namen gilt die Funktion als Name. Timeout 1 bis 30 Sekunden.
    public function IRLearnCode(string $Name, string $Function, int $Timeout): void
    {
        $Name = trim($Name);
        $Function = trim($Function);
        if ($Name == '') {
            $Name = $Function;
        }
        if ($Name == '') {
            $this->learnStatus($this->Translate('Please enter a name or select a function.'));
            return;
        }
        foreach ($this->codes() as $code) {
            if (strcasecmp($code['Name'], $Name) == 0) {
                $this->learnStatus($this->Translate('A button with this name already exists. Please choose another name or delete the old one first.'));
                return;
            }
        }
        $Timeout = max(1, min(30, $Timeout));
        $params = ['id' => $this->ReadPropertyInteger('IRDeviceID'), 'name' => $Name, 'timeout' => $Timeout];
        if ($Function != '') {
            $params['function'] = $Function;
        }
        $this->SetBuffer('learnActive', '1');
        $this->SetBuffer('learnName', $Name);
        $this->SetBuffer('learnUntil', (string) (time() + $Timeout));
        $this->SetBuffer('learnStarted', (string) time());
        $this->callRPC('IRDevice.LearnCode', $params, 'irlearn');
        $this->SetValue('Learning', true);
        $this->learnStatus(sprintf($this->Translate('Point the original remote control at the controller and press the button now (%d s).'), $Timeout));
        $this->SetTimerInterval('LearnPoll', 1000);
    }

    //Bricht das Anlernen ab.
    public function IRStopLearning(): void
    {
        if ($this->GetBuffer('learnActive') != '1') {
            $this->learnStatus($this->Translate('No button is being learned.'));
            return;
        }
        $this->callRPC('IRDevice.StopLearnCode', ['id' => $this->ReadPropertyInteger('IRDeviceID')], 'irstop');
        $this->finishLearning($this->Translate('Learning was cancelled.'), false);
    }

    //Timer während des Anlernens: fragt den Status der Fernbedienung ab (die Meldung "code_learned" kommt nicht in jedem Fall per MQTT an).
    public function IRLearnPoll(): void
    {
        if ($this->GetBuffer('learnActive') != '1') {
            $this->SetTimerInterval('LearnPoll', 0);
            return;
        }
        //Der Timeout ist abgelaufen (mit etwas Spielraum): Ergebnis prüfen, auch wenn das Gerät nicht antwortet.
        if (time() > (int) $this->GetBuffer('learnUntil') + 3) {
            $this->finishLearning('', true);
            return;
        }
        $this->callRPC('IRDevice.GetStatus', ['id' => $this->ReadPropertyInteger('IRDeviceID')], 'irstatus');
    }

    //Löscht eine Taste vom Controller. Gibt den Hinweistext zurück (das Formular gibt ihn per echo aus).
    public function IRDeleteCode(int $CodeID): string
    {
        $code = $this->codeByID($CodeID);
        if ($code === null) {
            return $this->Translate('Please select a button in the list.');
        }
        $answer = $this->rpcCall('IRDevice.DeleteCode', ['id' => $this->ReadPropertyInteger('IRDeviceID'), 'name' => $code['Name']]);
        if (!$answer['ok']) {
            return sprintf($this->Translate('The button could not be deleted: %s'), $answer['error']);
        }
        $this->IRRead();
        return sprintf($this->Translate('The button "%s" was deleted.'), $code['Name']);
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident == 'SendCode') {
            $this->IREmit((int) $Value);
            return;
        }
        foreach ($this->codes() as $code) {
            if ($code['Ident'] == $Ident) {
                $this->IREmit($code['ID']);
                return;
            }
        }
        $this->SendDebug('RequestAction', 'Unknown ident: ' . $Ident, 0);
    }

    public function ReceiveData(string $JSONString): string
    {
        $Buffer = json_decode($JSONString, true);
        $this->SendDebug('JSON', $Buffer, 0);
        $topic = $this->ReadPropertyString('MQTTTopic');
        $bufferTopic = (string) ($Buffer['Topic'] ?? '');

        //Antwort auf einen wartenden RPC-Aufruf (siehe libs/ShellyRPCWait.php)
        if ($this->storeRPCResponse($bufferTopic, $this->decodeMQTTPayload($Buffer))) {
            return '';
        }
        $Payload = json_decode($this->decodeMQTTPayload($Buffer), true);
        //Genau das Topic dieser Instanz: Der Empfangsfilter ist nur ein Teilstring-Vergleich.
        if ($bufferTopic === $topic . '/online') {
            $this->SetValue('Reachable', (bool) $Payload);
            //(Wieder) verbunden: Während der Trennung angelernte oder gelöschte Tasten nachholen (nur beim Wechsel auf online).
            $wasOnline = $this->GetBuffer('deviceOnline') === '1';
            $this->SetBuffer('deviceOnline', $Payload ? '1' : '0');
            if ($Payload && !$wasOnline) {
                //Ein unbeantworteter Abruf von vorher darf den neuen nicht blockieren.
                $this->SetBuffer('readStarted', '0');
                $this->RegisterOnceTimer('IRRead', 'SHY_IRRead($_IPS["TARGET"]);');
            }
            return '';
        }
        if (!is_array($Payload)) {
            return '';
        }
        if ($bufferTopic === $topic . '/getIR/' . $this->InstanceID . '/rpc') {
            $this->handleComponentsPage($Payload);
        } elseif ($bufferTopic === $topic . '/irstatus/' . $this->InstanceID . '/rpc') {
            $this->handleLearnStatus($Payload);
        } elseif ($bufferTopic === $topic . '/irlearn/' . $this->InstanceID . '/rpc') {
            $this->handleLearnAnswer($Payload);
        } elseif ($bufferTopic === $topic . '/iremit/' . $this->InstanceID . '/rpc') {
            if (isset($Payload['error'])) {
                $this->LogMessage($this->Translate('The button could not be sent') . ': ' . json_encode($Payload['error']), KL_WARNING);
            }
        } elseif ($bufferTopic === $topic . '/events/rpc' && isset($Payload['params']) && is_array($Payload['params'])) {
            $this->handleEvents($Payload['params']);
        }
        return '';
    }

    //Antwort auf Shelly.GetComponents: Seiten sammeln, nach der letzten die Tasten übernehmen.
    private function handleComponentsPage(array $Payload): void
    {
        if ((float) $this->GetBuffer('readStarted') <= 0 || !isset($Payload['result']['components']) || !is_array($Payload['result']['components'])) {
            if (isset($Payload['error'])) {
                $this->SetBuffer('readStarted', '0');
                $this->SendDebug('Shelly.GetComponents', 'Error: ' . json_encode($Payload['error']), 0);
            }
            return;
        }
        $accumulated = array_merge(json_decode($this->GetBuffer('readAccumulator'), true) ?: [], $Payload['result']['components']);
        $this->SetBuffer('readAccumulator', json_encode($accumulated));
        $offset = (int) ($Payload['result']['offset'] ?? 0);
        $total = (int) ($Payload['result']['total'] ?? count($accumulated));
        $received = $offset + count($Payload['result']['components']);
        $pages = (int) $this->GetBuffer('readPages') + 1;
        $this->SetBuffer('readPages', (string) $pages);
        if ($received < $total && count($Payload['result']['components']) > 0 && $pages < 30) {
            $this->SetBuffer('readNext', (string) $received);
            $this->RegisterOnceTimer('IRNextPage', 'SHY_IRRunNextPage($_IPS["TARGET"]);');
            return;
        }
        $this->SetBuffer('readStarted', '0');
        $this->SetBuffer('readAccumulator', json_encode([]));
        $this->applyComponents($accumulated, $received >= $total);
    }

    //Fernbedienung und Tasten aus dem Ergebnis von Shelly.GetComponents. $complete = alle Seiten gelesen (nur dann werden Variablen von
    //Tasten, die es nicht mehr gibt, entfernt).
    private function applyComponents(array $components, bool $complete): void
    {
        $deviceID = $this->ReadPropertyInteger('IRDeviceID');
        $remote = null;
        $codes = [];
        foreach ($components as $component) {
            $key = (string) ($component['key'] ?? '');
            if ($key == 'irdevice:' . $deviceID) {
                $remote = $component;
            } elseif (preg_match('/^ircode:(\d+)$/', $key, $matches) && (int) ($component['config']['device_id'] ?? -1) === $deviceID) {
                $uid = (string) ($component['status']['uid'] ?? '');
                $codes[] = [
                    'ID'       => (int) $matches[1],
                    'Name'     => (string) ($component['config']['name'] ?? ''),
                    'Function' => (string) ($component['config']['function'] ?? ''),
                    'Symbols'  => (int) ($component['status']['symbols'] ?? 0),
                    'UID'      => $uid,
                    'Ident'    => $uid != '' ? 'ircode_' . str_replace('-', '', $uid) : 'ircode_n' . $matches[1],
                ];
            }
        }
        usort($codes, fn ($a, $b) => $a['ID'] <=> $b['ID']);

        if ($remote === null) {
            //Die Fernbedienung gibt es am Controller nicht (mehr).
            $this->SendDebug('applyComponents', 'irdevice:' . $deviceID . ' not found', 0);
            $this->WriteAttributeString('RemoteInfo', json_encode(['missing' => true]));
        } else {
            $info = [
                'name'  => (string) ($remote['config']['name'] ?? ''),
                'type'  => (string) ($remote['config']['type'] ?? ''),
                'model' => (string) ($remote['config']['model'] ?? ''),
                'uid'   => (string) ($remote['status']['uid'] ?? ''),
            ];
            $this->WriteAttributeString('RemoteInfo', json_encode($info));
            $this->SetValue('Learning', is_array($remote['status']['learning'] ?? null));
            $this->setLastCode($remote['status']['last_emitted'] ?? [], $codes);
        }

        $previous = $this->codes();
        $this->WriteAttributeString('Codes', json_encode($codes));
        $this->maintainCodeVariables($codes, $previous, $complete);
        $this->SetValue('Reachable', true);

        $this->UpdateFormField('IRCodes', 'values', json_encode($this->formRows($codes)));
        $this->UpdateFormField('RemoteInfo', 'caption', $this->remoteInfoText());

        //Nach dem Anlernen: Ergebnis melden
        if ($this->GetBuffer('learnVerify') == '1') {
            $this->SetBuffer('learnVerify', '0');
            $name = $this->GetBuffer('learnName');
            $found = false;
            foreach ($codes as $code) {
                if (strcasecmp($code['Name'], $name) == 0) {
                    $found = true;
                }
            }
            $this->learnStatus($found
                ? sprintf($this->Translate('The button "%s" was learned.'), $name)
                : $this->Translate('No signal was received. Please try again and hold the original remote control closer to the controller.'));
        }
    }

    //Variablen der Tasten anlegen und aktualisieren. $previous = Stand davor (Umbenennung nur, wenn der Nutzer den Namen nicht geändert hat).
    //$removeObsolete: Variablen von Tasten, die es nicht mehr gibt, löschen.
    private function maintainCodeVariables(array $codes, array $previous, bool $removeObsolete): void
    {
        $mode = $this->ReadPropertyString('CodeVariables');
        $wanted = [];
        if ($mode == 'selection') {
            $options = [];
            foreach ($codes as $code) {
                $options[] = ['Value' => $code['ID'], 'Caption' => $code['Name'] != '' ? $code['Name'] : $code['Function'], 'IconActive' => false, 'IconValue' => ''];
            }
            $this->MaintainVariable('SendCode', $this->Translate('Send button'), VARIABLETYPE_INTEGER, $this->buttonPresentation($options), 10, count($codes) > 0);
            if (count($codes) > 0) {
                $this->EnableAction('SendCode');
                $wanted[] = 'SendCode';
            }
        } else {
            $position = 10;
            foreach ($codes as $code) {
                $name = $code['Name'] != '' ? $code['Name'] : $code['Function'];
                $options = [['Value' => $code['ID'], 'Caption' => $name, 'IconActive' => false, 'IconValue' => '']];
                $this->MaintainVariable($code['Ident'], $name, VARIABLETYPE_INTEGER, $this->buttonPresentation($options), $position++, true);
                $this->EnableAction($code['Ident']);
                $this->SetValue($code['Ident'], $code['ID']);
                $wanted[] = $code['Ident'];
                //Umbenennung am Controller übernehmen, wenn der Nutzer den Namen der Variable nicht geändert hat.
                foreach ($previous as $old) {
                    if ($old['Ident'] == $code['Ident'] && $old['Name'] != $code['Name']) {
                        $variableID = @$this->GetIDForIdent($code['Ident']);
                        if ($variableID && IPS_GetName($variableID) === ($old['Name'] != '' ? $old['Name'] : $old['Function'])) {
                            IPS_SetName($variableID, $name);
                        }
                    }
                }
            }
        }
        //Eigene Variablen, die nicht mehr gebraucht werden (andere Einstellung oder Taste gelöscht)
        foreach (IPS_GetChildrenIDs($this->InstanceID) as $child) {
            if (!IPS_VariableExists($child)) {
                continue;
            }
            $ident = IPS_GetObject($child)['ObjectIdent'];
            $isCodeVariable = $ident == 'SendCode' || strpos($ident, 'ircode_') === 0;
            if (!$isCodeVariable || in_array($ident, $wanted, true)) {
                continue;
            }
            //Bei einem unvollständigen Auslesen nur die der anderen Einstellung entfernen, nicht die einer scheinbar gelöschten Taste.
            $ownsOtherMode = ($mode == 'selection') ? strpos($ident, 'ircode_') === 0 : $ident == 'SendCode';
            if ($removeObsolete || $ownsOtherMode) {
                $this->UnregisterVariable($ident);
            }
        }
    }

    //Zuletzt gesendete Taste aus dem Status der Fernbedienung (last_emitted, neueste zuerst).
    private function setLastCode($lastEmitted, array $codes): void
    {
        if (!is_array($lastEmitted) || count($lastEmitted) == 0 || !is_array($lastEmitted[0])) {
            return;
        }
        $id = (int) ($lastEmitted[0]['id'] ?? -1);
        foreach ($codes as $code) {
            if ($code['ID'] === $id) {
                $this->SetValue('LastCode', $code['Name']);
                return;
            }
        }
    }

    //Antwort auf IRDevice.GetStatus während des Anlernens
    private function handleLearnStatus(array $Payload): void
    {
        if ($this->GetBuffer('learnActive') != '1' || !isset($Payload['result'])) {
            return;
        }
        $learning = $Payload['result']['learning'] ?? null;
        if (is_array($learning)) {
            $remaining = max(0, (int) $this->GetBuffer('learnUntil') - time());
            $this->learnStatus(sprintf($this->Translate('Point the original remote control at the controller and press the button now (%d s).'), $remaining));
            return;
        }
        //Gerade gestartet: Das Gerät zeigt das Anlernen eventuell erst mit der nächsten Abfrage.
        if (time() - (int) $this->GetBuffer('learnStarted') < 2) {
            return;
        }
        $this->finishLearning('', true);
    }

    //Antwort auf IRDevice.LearnCode: nur ein Fehler ist von Interesse.
    private function handleLearnAnswer(array $Payload): void
    {
        if (isset($Payload['error'])) {
            $message = is_array($Payload['error']) ? (string) ($Payload['error']['message'] ?? json_encode($Payload['error'])) : (string) $Payload['error'];
            $this->finishLearning(sprintf($this->Translate('Learning failed: %s'), $message), false);
        }
    }

    //Meldungen des Geräts (NotifyEvent/NotifyStatus): Anlernen beendet, neue Taste, zuletzt gesendet.
    private function handleEvents(array $params): void
    {
        $deviceID = $this->ReadPropertyInteger('IRDeviceID');
        foreach (is_array($params['events'] ?? null) ? $params['events'] : [] as $event) {
            if (!is_array($event) || (string) ($event['component'] ?? '') !== 'irdevice:' . $deviceID) {
                continue;
            }
            if (($event['event'] ?? '') == 'code_learned' || ($event['event'] ?? '') == 'learning_timeout') {
                if ($this->GetBuffer('learnActive') == '1') {
                    $this->finishLearning('', true);
                }
            }
        }
        foreach ($params as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            if ($key === 'irdevice:' . $deviceID && is_array($value)) {
                if (array_key_exists('learning', $value)) {
                    $this->SetValue('Learning', is_array($value['learning']));
                }
                $this->setLastCode($value['last_emitted'] ?? [], $this->codes());
            }
            //Eine Taste, die noch nicht bekannt ist (zum Beispiel in der Shelly-App angelernt): neu auslesen.
            if (preg_match('/^ircode:(\d+)$/', $key, $matches) && $this->codeByID((int) $matches[1]) === null) {
                $this->RegisterOnceTimer('IRRead', 'SHY_IRRead($_IPS["TARGET"]);');
            }
        }
    }

    //Anlernen beenden (Zeitüberschreitung, Abbruch, Fehler oder Taste gelernt). $verify: danach die Tasten lesen und das Ergebnis melden.
    private function finishLearning(string $message, bool $verify): void
    {
        $this->SetBuffer('learnActive', '0');
        $this->SetTimerInterval('LearnPoll', 0);
        $this->SetValue('Learning', false);
        if ($message != '') {
            $this->learnStatus($message);
        }
        if ($verify) {
            $this->SetBuffer('learnVerify', '1');
            $this->learnStatus($this->Translate('Reading the buttons from the controller ...'));
            $this->RegisterOnceTimer('IRRead', 'SHY_IRRead($_IPS["TARGET"]);');
        }
    }

    private function learnStatus(string $text): void
    {
        $this->UpdateFormField('LearnStatus', 'caption', $text);
    }

    private function requestPage(int $offset): void
    {
        $topic = $this->ReadPropertyString('MQTTTopic');
        $payload = [
            'id'     => 1,
            //Die Instanz-ID in der Quelle macht das Antwort-Topic pro Instanz eindeutig.
            'src'    => $topic . '/getIR/' . $this->InstanceID,
            'method' => 'Shelly.GetComponents',
            'params' => ['include' => ['status', 'config'], 'offset' => $offset],
        ];
        $this->sendMQTT($topic . '/rpc', json_encode($payload, JSON_UNESCAPED_SLASHES));
    }

    //RPC-Aufruf ohne Warten auf die Antwort; die Antwort kommt auf <topic>/<$kind>/<InstanzID>/rpc (siehe ReceiveData()).
    private function callRPC(string $method, array $params, string $kind): void
    {
        $topic = $this->ReadPropertyString('MQTTTopic');
        $payload = [
            'id'     => 1,
            'src'    => $topic . '/' . $kind . '/' . $this->InstanceID,
            'method' => $method,
            'params' => count($params) > 0 ? $params : new stdClass(),
        ];
        $this->sendMQTT($topic . '/rpc', json_encode($payload, JSON_UNESCAPED_SLASHES));
    }

    //Tasten vom letzten Auslesen (Attribut).
    private function codes(): array
    {
        $codes = json_decode($this->ReadAttributeString('Codes'), true);
        return is_array($codes) ? $codes : [];
    }

    private function codeByID(int $id): ?array
    {
        foreach ($this->codes() as $code) {
            if ($code['ID'] === $id) {
                return $code;
            }
        }
        return null;
    }

    //Zeilen der Tastenliste im Formular
    private function formRows(array $codes): array
    {
        $rows = [];
        foreach ($codes as $code) {
            $rows[] = ['ID' => $code['ID'], 'Name' => $code['Name'], 'Function' => $code['Function'], 'Symbols' => $code['Symbols']];
        }
        return $rows;
    }

    private function remoteInfoText(): string
    {
        $info = json_decode($this->ReadAttributeString('RemoteInfo'), true);
        if (!is_array($info) || count($info) == 0) {
            return $this->Translate('The remote control has not been read yet.');
        }
        if (!empty($info['missing'])) {
            return $this->Translate('This remote control does not exist on the controller (any more). Check the ID in the configuration.');
        }
        $parts = array_filter([(string) ($info['name'] ?? ''), (string) ($info['type'] ?? ''), (string) ($info['model'] ?? '')], fn ($part) => $part != '');
        return $this->Translate('Remote control') . ': ' . implode(' - ', $parts);
    }

    //Darstellung einer Taste: Aufzählung, deren Einträge als Schaltflächen erscheinen (wie "Dim stop" bei den Lampen).
    private function buttonPresentation(array $options): array
    {
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
            'LAYOUT'       => 1,
            'OPTIONS'      => json_encode($options),
        ];
    }

    //Darstellung einer Boolean-Variable mit Text und Farbe je Zustand
    private function stateOptions(string $on, string $off, int $onColor, int $offColor): array
    {
        $options = [];
        foreach ([[true, $on, $onColor], [false, $off, $offColor]] as [$value, $caption, $color]) {
            $options[] = ['Value' => $value, 'Caption' => $this->Translate($caption), 'IconActive' => false, 'IconValue' => '', 'ColorActive' => $color != -1, 'ColorValue' => $color, 'ContentColorActive' => false, 'ContentColorValue' => -1];
        }
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'OPTIONS' => json_encode($options)];
    }
}
