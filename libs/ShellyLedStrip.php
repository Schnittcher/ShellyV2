<?php

declare(strict_types=1);

//Adressierbare LEDs (Komponente ledstrip, z.B. Shelly Nolu): Welche Effekte und Farbpaletten es gibt, hängt vom Gerät ab
//(Mikrofon, eigene Effekte aus Skripten, Firmware). Die Listen stehen nicht in Shelly.GetComponents, deshalb werden sie nach
//jedem vollständigen Abruf per LedStrip.ListAllEffects bzw. LedStrip.ListAllPalettes geholt und im Attribut "LedStripLists"
//gespeichert ({"ledstrip:0": {"effects": {Schlüssel: Name}, "palettes": {...}}}). Daraus entstehen die Auswahl-Darstellungen
//der Variablen "Effect" und "Color palette". Ohne Antwort bleibt die Texteingabe aus components.php.
trait ShellyLedStrip
{
    //Variable (CleanKeyPath) => Name der Liste (in der Antwort und im Speicher)
    private static array $LEDSTRIP_LISTS = [
        'ledstrip.effect'  => 'effects',
        'ledstrip.palette' => 'palettes'
    ];

    //Öffentlicher Einstiegspunkt des Timers: erste Seite jeder benötigten Liste anfordern (SendDataToParent() darf nicht
    //direkt aus ReceiveData() heraus aufgerufen werden).
    public function RequestLedStripLists(): void
    {
        $variables = json_decode($this->GetBuffer('variableList'), true);
        foreach (is_array($variables) ? $variables : [] as $variable) {
            $list = self::$LEDSTRIP_LISTS[$variable['CleanKeyPath']] ?? null;
            if ($list === null || $variable['actionWithExtraVariable'] || !$variable['Selected']) {
                continue;
            }
            $this->SetBuffer('ledStripPartial_' . $list . '_' . (int) $variable['Channel'], '');
            $this->requestLedStripPage($list, (int) $variable['Channel'], 0);
        }
    }

    //Öffentlicher Einstiegspunkt des Timers: vorgemerkte Folgeseiten anfordern.
    public function RunNextLedStripPageAsync(): void
    {
        $queue = json_decode($this->GetBuffer('ledStripQueue'), true);
        $this->SetBuffer('ledStripQueue', '');
        foreach (is_array($queue) ? $queue : [] as [$list, $channel, $offset]) {
            $this->requestLedStripPage($list, $channel, $offset);
        }
    }

    //Nach einem vollständigen Abruf: Listen holen, wenn die Instanz eine Variable "Effect" oder "Color palette" hat.
    protected function scheduleLedStripLists(): void
    {
        $variables = json_decode($this->GetBuffer('variableList'), true);
        foreach (is_array($variables) ? $variables : [] as $variable) {
            if (isset(self::$LEDSTRIP_LISTS[$variable['CleanKeyPath']]) && $variable['Selected']) {
                $this->RegisterOnceTimer('LedStripLists', 'SHY_RequestLedStripLists($_IPS["TARGET"]);');
                return;
            }
        }
    }

    //Auswahl-Darstellung aus der gespeicherten Liste, null solange es keine gibt.
    protected function ledStripPresentation(string $cleanKeyPath, int|string $channel): ?array
    {
        $lists = json_decode($this->ReadAttributeString('LedStripLists'), true);
        $entries = $lists['ledstrip:' . $channel][self::$LEDSTRIP_LISTS[$cleanKeyPath]] ?? [];
        if (!is_array($entries) || count($entries) == 0) {
            return null;
        }
        $options = [];
        foreach ($entries as $key => $name) {
            $options[] = [
                'Value'      => (string) $key,
                'Caption'    => $this->Translate((string) $name),
                'IconActive' => false,
                'IconValue'  => '',
                'Color'      => -1
            ];
        }
        return ['PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION, 'OPTIONS' => json_encode($options)];
    }

    //Antwort auf LedStrip.ListAll... (<topic>/getLedStripList/<InstanzID>/<Liste>/<Kanal>/rpc). Gibt true zurück, wenn die
    //Meldung dazu gehört. Die Listen kommen seitenweise; ob die Antwort "total" enthält, ist nicht dokumentiert, deshalb wird
    //auch ohne "total" weitergeblättert, bis eine Seite nichts Neues mehr bringt.
    protected function handleLedStripList(string $topic, array $Payload): bool
    {
        $prefix = $this->ReadPropertyString('MQTTTopic') . '/getLedStripList/' . $this->InstanceID . '/';
        if (!str_starts_with($topic, $prefix) || !preg_match('#^(effects|palettes)/(\d+)/rpc$#', substr($topic, strlen($prefix)), $match)) {
            return false;
        }
        [, $list, $channel] = $match;
        $bufferName = 'ledStripPartial_' . $list . '_' . $channel;
        $partial = json_decode($this->GetBuffer($bufferName), true);
        $partial = is_array($partial) ? $partial : ['entries' => [], 'received' => 0, 'pages' => 0];

        $page = is_array($Payload['result'][$list] ?? null) ? $Payload['result'][$list] : [];
        $before = count($partial['entries']);
        foreach ($page as $entry) {
            if (is_array($entry) && isset($entry['key'])) {
                $name = (string) ($entry['name'] ?? '');
                $partial['entries'][(string) $entry['key']] = $name !== '' ? $name : (string) $entry['key'];
            }
        }
        $partial['received'] += count($page);
        $partial['pages']++;

        $total = $Payload['result']['total'] ?? null;
        if (count($partial['entries']) > $before && ($total === null || $partial['received'] < (int) $total) && $partial['pages'] < 30) {
            $this->SetBuffer($bufferName, json_encode($partial));
            $queue = json_decode($this->GetBuffer('ledStripQueue'), true);
            $queue = is_array($queue) ? $queue : [];
            $queue[] = [$list, (int) $channel, $partial['received']];
            $this->SetBuffer('ledStripQueue', json_encode($queue));
            $this->RegisterOnceTimer('LedStripNextPage', 'SHY_RunNextLedStripPageAsync($_IPS["TARGET"]);');
            return true;
        }

        $this->SetBuffer($bufferName, '');
        if (count($partial['entries']) > 0) {
            $this->storeLedStripList($list, (int) $channel, $partial['entries']);
        }
        return true;
    }

    private function requestLedStripPage(string $list, int $channel, int $offset): void
    {
        $topic = $this->ReadPropertyString('MQTTTopic');
        $method = $list == 'effects' ? 'LedStrip.ListAllEffects' : 'LedStrip.ListAllPalettes';
        $payload = [
            'id'     => 1,
            'src'    => $topic . '/getLedStripList/' . $this->InstanceID . '/' . $list . '/' . $channel,
            'method' => $method,
            'params' => ['id' => $channel, 'offset' => $offset]
        ];
        $this->sendMQTT($topic . '/rpc', json_encode($payload, JSON_UNESCAPED_SLASHES));
    }

    //Vollständige Liste speichern und die Variablen mit der neuen Auswahl anlegen, wenn sie sich geändert hat.
    private function storeLedStripList(string $list, int $channel, array $entries): void
    {
        $lists = json_decode($this->ReadAttributeString('LedStripLists'), true);
        $lists = is_array($lists) ? $lists : [];
        if (($lists['ledstrip:' . $channel][$list] ?? null) === $entries) {
            return;
        }
        $lists['ledstrip:' . $channel][$list] = $entries;
        $this->WriteAttributeString('LedStripLists', json_encode($lists));
        $this->rebuildVariables();
    }
}
