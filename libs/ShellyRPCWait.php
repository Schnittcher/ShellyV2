<?php

declare(strict_types=1);

//RPC-Aufruf, der auf die Antwort des Geräts wartet (Muster wie beim Key-Value-Store, siehe ShellyKVS). Die Anfrage bekommt eine eigene
//Antwort-Adresse (<topic>/rpcwait/<InstanzID>/<Anfrage-ID>), ReceiveData() der Instanz legt die Antwort mit storeRPCResponse() in einen
//Buffer, und rpcCall() wartet darauf (höchstens $timeout Sekunden). Gedacht für Aufrufe aus Formularen und öffentlichen Funktionen,
//nicht für ReceiveData() selbst.
trait ShellyRPCWait
{
    //Die Antwort einer Anfrage aus rpcCall() ablegen. Gibt true zurück, wenn das Topic zu einer solchen Anfrage dieser Instanz gehört.
    protected function storeRPCResponse(string $Topic, string $Payload): bool
    {
        if (preg_match('#/rpcwait/' . $this->InstanceID . '/([0-9a-f]{8})/rpc$#', $Topic, $matches)) {
            $this->SetBuffer('rpcResponse_' . $matches[1], $Payload);
            return true;
        }
        return false;
    }

    //Sendet die Anfrage und wartet auf die Antwort. Rückgabe: ['ok' => bool, 'result' => Ergebnis des Geräts, 'error' => Text der Fehlermeldung
    //oder Hinweis bei Zeitüberschreitung].
    protected function rpcCall(string $method, array $params, float $timeout = 5.0): array
    {
        $topic = $this->ReadPropertyString('MQTTTopic');
        if ($topic == '') {
            return ['ok' => false, 'result' => null, 'error' => 'No MQTT topic'];
        }
        $requestID = substr(md5(uniqid('', true)), 0, 8);
        $this->SetBuffer('rpcResponse_' . $requestID, '');
        $payload = [
            'id'     => 1,
            'src'    => $topic . '/rpcwait/' . $this->InstanceID . '/' . $requestID,
            'method' => $method,
            'params' => count($params) > 0 ? $params : new stdClass(),
        ];
        $this->sendMQTT($topic . '/rpc', json_encode($payload, JSON_UNESCAPED_SLASHES));

        $raw = '';
        $end = microtime(true) + $timeout;
        while (microtime(true) < $end) {
            $raw = $this->GetBuffer('rpcResponse_' . $requestID);
            if ($raw != '') {
                break;
            }
            IPS_Sleep(50);
        }
        $this->SetBuffer('rpcResponse_' . $requestID, '');
        if ($raw == '') {
            $this->SendDebug($method, 'No answer from the device within ' . $timeout . ' seconds.', 0);
            return ['ok' => false, 'result' => null, 'error' => 'No answer from the device'];
        }
        $response = json_decode($raw, true);
        if (!is_array($response)) {
            return ['ok' => false, 'result' => null, 'error' => 'Invalid answer from the device'];
        }
        if (isset($response['error'])) {
            $this->SendDebug($method, 'Error: ' . $raw, 0);
            $message = is_array($response['error']) ? (string) ($response['error']['message'] ?? json_encode($response['error'])) : (string) $response['error'];
            return ['ok' => false, 'result' => null, 'error' => $message];
        }
        return ['ok' => true, 'result' => $response['result'] ?? null, 'error' => ''];
    }
}
