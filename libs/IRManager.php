<?php

declare(strict_types=1);

//Verwaltung der IR-Fernbedienungen (irdevice) am Shelly IR Controller Gen4, in der Instanz ShellyDevice des Controllers (Komponente ir:0, siehe
//'ir' in components.php). Das Anlegen und Löschen geht über die RPC-Methoden IR.AddDevice und IR.DeleteDevice des IR-Managers. Die Tasten einer
//Fernbedienung (ircode) lernt man in der Instanz ShellyIRDevice an. Die API ist in der Shelly-Doku als Vorschau gekennzeichnet.
//
//Die Formularfelder (IRRemotes, IRNewName, IRNewType, IRNewModel, IRCreateRemote, IRDeleteRemote) stehen in der form.json von ShellyDevice und werden
//nur bei einem Gerät mit IR-Manager angezeigt. Die Liste der Fernbedienungen merkt sich die Instanz im Attribut "IRRemotes", damit sie nach einem
//Neustart von Symcon nicht leer ist.
trait IRManager
{
    //Legt eine Fernbedienung am Controller an. Typ und Modell sind optional (leer = nicht gesetzt). Gibt den Hinweistext zurück (das Formular
    //gibt ihn per echo als Meldung aus).
    public function IRAddRemote(string $Name, string $Type, string $Model): string
    {
        $Name = trim($Name);
        if ($Name == '') {
            return $this->Translate('Please enter a name for the remote control.');
        }
        $config = ['name' => $Name];
        if (trim($Type) != '') {
            $config['type'] = trim($Type);
        }
        if (trim($Model) != '') {
            $config['model'] = trim($Model);
        }
        $answer = $this->rpcCall('IR.AddDevice', ['config' => $config]);
        if (!$answer['ok']) {
            return sprintf($this->Translate('The remote control could not be created: %s'), $this->Translate($answer['error']));
        }
        $this->requestComponentsStatus();
        return sprintf($this->Translate('The remote control was created (ID %d). Create the instance "Shelly IR remote control" with the configurator, then learn the buttons there.'), (int) ($answer['result']['id'] ?? 0));
    }

    //Löscht eine Fernbedienung mit allen ihren Tasten vom Controller. Die Instanz ShellyIRDevice dazu bleibt bestehen (sie zeigt dann keine Tasten
    //mehr) und kann gelöscht werden.
    public function IRDeleteRemote(int $RemoteID): string
    {
        if ($RemoteID < 200) {
            return $this->Translate('Please select a remote control in the list.');
        }
        $answer = $this->rpcCall('IR.DeleteDevice', ['id' => $RemoteID]);
        if (!$answer['ok']) {
            return sprintf($this->Translate('The remote control could not be deleted: %s'), $this->Translate($answer['error']));
        }
        $this->requestComponentsStatus();
        return $this->Translate('The remote control and all its buttons were deleted from the device.');
    }

    //Blendet die Felder der IR-Verwaltung im Konfigurationsformular nur bei einem Gerät mit IR-Manager ein und füllt die Liste der Fernbedienungen.
    protected function applyIRManagerFormVisibility(array $Form): array
    {
        $visible = $this->hasIRManager();
        $names = ['IRRemotes', 'IRNewName', 'IRNewType', 'IRNewModel', 'IRCreateRemote', 'IRDeleteRemote', 'IRHint'];
        foreach (['elements', 'actions'] as $section) {
            foreach ($Form[$section] ?? [] as $index => $item) {
                if (!isset($item['name']) || !in_array($item['name'], $names, true)) {
                    continue;
                }
                $Form[$section][$index]['visible'] = $visible;
                if ($item['name'] == 'IRRemotes') {
                    $Form[$section][$index]['values'] = $this->irRemoteRows();
                }
            }
        }
        return $Form;
    }

    //Nach dem Einlesen der Komponenten: die Fernbedienungen (irdevice:N) für die Liste merken. Anzahl der Tasten aus den ircode-Einträgen
    //(Config device_id).
    protected function rememberIRRemotes(array $componentConfigs): void
    {
        $remotes = [];
        $codeCount = [];
        foreach ($componentConfigs as $key => $config) {
            if (preg_match('/^ircode:\d+$/', (string) $key) && isset($config['device_id'])) {
                $codeCount[(int) $config['device_id']] = ($codeCount[(int) $config['device_id']] ?? 0) + 1;
            }
        }
        foreach ($componentConfigs as $key => $config) {
            if (preg_match('/^irdevice:(\d+)$/', (string) $key, $matches)) {
                $remotes[] = [
                    'ID'    => (int) $matches[1],
                    'Name'  => (string) ($config['name'] ?? ''),
                    'Type'  => (string) ($config['type'] ?? ''),
                    'Model' => (string) ($config['model'] ?? ''),
                    'Codes' => $codeCount[(int) $matches[1]] ?? 0,
                ];
            }
        }
        $isIR = isset($componentConfigs['ir:0']);
        $json = json_encode($isIR ? $remotes : []);
        if ($json !== $this->ReadAttributeString('IRRemotes')) {
            $this->WriteAttributeString('IRRemotes', $json);
        }
    }

    //Hat das Gerät einen IR-Manager (ir:0)? Geprüft werden die Variablenliste (Buffer, Eigenschaft und gemerkter Stand).
    private function hasIRManager(): bool
    {
        $lists = [json_decode($this->GetBuffer('variableList'), true), json_decode($this->ReadPropertyString('VariableList'), true), json_decode($this->ReadAttributeString('VariableListCache'), true)];
        foreach ($lists as $list) {
            foreach (is_array($list) ? $list : [] as $item) {
                if (strpos((string) ($item['CleanKeyPath'] ?? ''), 'ir.') === 0) {
                    return true;
                }
            }
        }
        return false;
    }

    private function irRemoteRows(): array
    {
        $remotes = json_decode($this->ReadAttributeString('IRRemotes'), true);
        return is_array($remotes) ? $remotes : [];
    }
}
