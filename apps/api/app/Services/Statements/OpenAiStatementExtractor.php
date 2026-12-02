<?php

namespace App\Services\Statements;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiStatementExtractor
{
    /**
     * @return array<int, array{symbol: ?string, name: string, quantity: float, value: float, account_type: string}>
     */
    public function extract(string $path, string $filename): array
    {
        $apiKey = trim((string) config('ai.openai.api_key'));

        if ($apiKey === '') {
            throw new RuntimeException('The OpenAI API key is not configured.');
        }

        $bytes = file_get_contents($path);
        if ($bytes === false) {
            throw new RuntimeException('The PDF could not be read.');
        }

        $response = Http::withToken($apiKey)
            ->baseUrl(rtrim((string) config('ai.openai.base_url', 'https://api.openai.com/v1'), '/'))
            ->acceptJson()
            ->timeout((int) config('ai.openai.timeout_seconds', 90))
            ->post('/responses', [
                'model' => (string) config('ai.openai.model', 'gpt-5'),
                'instructions' => 'Extract brokerage statement holdings. Return only positions that are printed in the statement. Do not invent symbols, quantities, or values. Use null for a missing ticker. account_type is one of individual, traditional_ira, roth_ira, 401k, annuity.',
                'input' => [[
                    'role' => 'user',
                    'content' => [
                        [
                            'type' => 'input_file',
                            'filename' => $filename,
                            'file_data' => 'data:application/pdf;base64,'.base64_encode($bytes),
                        ],
                        [
                            'type' => 'input_text',
                            'text' => 'List every holding: symbol, name, quantity, market value, and account type.',
                        ],
                    ],
                ]],
                'text' => [
                    'format' => [
                        'type' => 'json_schema',
                        'name' => 'statement_holdings',
                        'strict' => true,
                        'schema' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['holdings'],
                            'properties' => [
                                'holdings' => [
                                    'type' => 'array',
                                    'items' => [
                                        'type' => 'object',
                                        'additionalProperties' => false,
                                        'required' => ['symbol', 'name', 'quantity', 'value', 'account_type'],
                                        'properties' => [
                                            'symbol' => ['type' => ['string', 'null']],
                                            'name' => ['type' => 'string'],
                                            'quantity' => ['type' => 'number'],
                                            'value' => ['type' => 'number'],
                                            'account_type' => ['type' => 'string'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ])
            ->throw();

        $payload = $response->json();
        $text = $this->outputText(is_array($payload) ? $payload : []);
        $decoded = json_decode($text, true);

        if (! is_array($decoded) || ! is_array($decoded['holdings'] ?? null)) {
            throw new RuntimeException('The statement reading did not include holdings.');
        }

        return array_values(array_filter(array_map(
            fn (mixed $row): ?array => $this->row($row),
            $decoded['holdings'],
        )));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function outputText(array $payload): string
    {
        $chunks = [];
        foreach ($payload['output'] ?? [] as $item) {
            foreach ($item['content'] ?? [] as $content) {
                if (($content['type'] ?? null) === 'output_text' && is_string($content['text'] ?? null)) {
                    $chunks[] = $content['text'];
                }
            }
        }

        if ($chunks === []) {
            throw new RuntimeException('OpenAI returned no statement text.');
        }

        return implode("\n", $chunks);
    }

    /**
     * @return array{symbol: ?string, name: string, quantity: float, value: float, account_type: string}|null
     */
    private function row(mixed $row): ?array
    {
        if (! is_array($row) || ! is_string($row['name'] ?? null) || trim($row['name']) === '') {
            return null;
        }

        $allowed = ['individual', 'traditional_ira', 'roth_ira', '401k', 'annuity'];
        $accountType = strtolower((string) ($row['account_type'] ?? 'individual'));

        return [
            'symbol' => is_string($row['symbol'] ?? null) && trim($row['symbol']) !== ''
                ? strtoupper(trim($row['symbol']))
                : null,
            'name' => trim($row['name']),
            'quantity' => is_numeric($row['quantity'] ?? null) ? (float) $row['quantity'] : 0.0,
            'value' => is_numeric($row['value'] ?? null) ? (float) $row['value'] : 0.0,
            'account_type' => in_array($accountType, $allowed, true) ? $accountType : 'individual',
        ];
    }
}
