<?php

namespace App\Services;

use App\Exceptions\WsseiUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class WsseiClient
{
    /**
     * @return list<array{sei_id: string, process_number: string, subject: string|null}>
     */
    public function search(string $query, int $limit = 20, int $start = 0): array
    {
        $baseUrl = rtrim((string) config('services.wssei.base_url'), '/');
        $token = (string) config('services.wssei.token');
        if ($baseUrl === '' || $token === '') {
            throw new WsseiUnavailable('A integração WSSEI ainda não foi configurada pelo administrador.');
        }

        try {
            $headers = ['token' => $token];
            $unitId = config('services.wssei.unit_id');
            if (is_string($unitId) && $unitId !== '') {
                $headers['unidade'] = $unitId;
            }

            $response = Http::acceptJson()
                ->withHeaders($headers)
                ->timeout((int) config('services.wssei.timeout', 15))
                ->get($baseUrl.'/processo/pesquisar', [
                    'buscaRapida' => $query,
                    'limit' => $limit,
                    'start' => $start,
                ]);
        } catch (ConnectionException $exception) {
            throw new WsseiUnavailable('Não foi possível conectar à API WSSEI.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new WsseiUnavailable('A API WSSEI respondeu com HTTP '.$response->status().'.');
        }

        $payload = $response->json();
        if (! is_array($payload) || ($payload['sucesso'] ?? false) !== true || ! is_array($payload['data'] ?? null)) {
            throw new WsseiUnavailable('A resposta da WSSEI não corresponde ao formato esperado.');
        }

        $results = [];
        foreach ($payload['data'] as $record) {
            if (! is_array($record)
                || ! is_string($record['idProcedimento'] ?? null)
                || ! is_string($record['protocoloFormatadoProcedimento'] ?? null)) {
                throw new WsseiUnavailable('A WSSEI retornou um processo sem identificador ou número formatado.');
            }

            $results[] = [
                'sei_id' => $record['idProcedimento'],
                'process_number' => $record['protocoloFormatadoProcedimento'],
                'subject' => is_string($record['nomeTipoProcedimento'] ?? null)
                    ? $record['nomeTipoProcedimento']
                    : null,
            ];
        }

        return $results;
    }
}

