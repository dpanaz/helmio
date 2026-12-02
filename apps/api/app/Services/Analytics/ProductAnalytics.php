<?php

namespace App\Services\Analytics;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Throwable;

class ProductAnalytics
{
    /**
     * Browser snippet config, or null when analytics is off.
     *
     * @return array{provider: string, key: string, host: string}|null
     */
    public function clientConfig(): ?array
    {
        $provider = $this->provider();
        $key = $this->key();

        if ($provider === null || $key === null) {
            return null;
        }

        return [
            'provider' => $provider,
            'key' => $key,
            'host' => rtrim((string) config('analytics.host', 'https://us.i.posthog.com'), '/'),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    public function capture(string $event, array $properties = [], ?User $user = null): void
    {
        if ($this->clientConfig() === null) {
            return;
        }

        $distinctId = $user ? 'user:'.$user->id : 'anonymous';
        $properties = $this->scalars($properties);

        if ($user) {
            $properties['user_id'] = $user->id;
        }

        $payload = [
            'event' => $event,
            'distinct_id' => $distinctId,
            'properties' => $properties,
        ];

        if (app()->runningUnitTests()) {
            $this->send($payload);

            return;
        }

        dispatch(function () use ($payload): void {
            app(self::class)->send($payload);
        })->afterResponse();
    }

    /**
     * @param  array{event: string, distinct_id: string, properties: array<string, scalar>}  $payload
     */
    public function send(array $payload): void
    {
        $config = $this->clientConfig();

        if ($config === null) {
            return;
        }

        try {
            if ($config['provider'] === 'posthog') {
                Http::timeout(2)
                    ->connectTimeout(1)
                    ->acceptJson()
                    ->post($config['host'].'/capture/', [
                        'api_key' => $config['key'],
                        'event' => $payload['event'],
                        'distinct_id' => $payload['distinct_id'],
                        'properties' => array_merge($payload['properties'], [
                            'distinct_id' => $payload['distinct_id'],
                            '$process_person_profile' => false,
                            '$ip' => null,
                            '$lib' => 'helmio-server',
                        ]),
                    ]);

                return;
            }

            $secret = trim((string) config('analytics.secret'));

            if ($secret === '') {
                return;
            }

            Http::timeout(2)
                ->connectTimeout(1)
                ->acceptJson()
                ->post('https://www.google-analytics.com/mp/collect?'.http_build_query([
                    'measurement_id' => $config['key'],
                    'api_secret' => $secret,
                ]), [
                    'client_id' => str_replace(':', '.', $payload['distinct_id']),
                    'user_id' => $payload['properties']['user_id'] ?? null,
                    'events' => [[
                        'name' => $payload['event'],
                        'params' => $payload['properties'],
                    ]],
                ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function provider(): ?string
    {
        $provider = strtolower(trim((string) config('analytics.provider')));

        return in_array($provider, ['posthog', 'ga4'], true) ? $provider : null;
    }

    private function key(): ?string
    {
        $key = trim((string) config('analytics.key'));

        return $key === '' ? null : $key;
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, scalar>
     */
    private function scalars(array $properties): array
    {
        $clean = [];

        foreach ($properties as $name => $value) {
            if (is_int($value) || is_float($value) || is_bool($value)) {
                $clean[(string) $name] = $value;

                continue;
            }

            if (is_string($value) && $value !== '') {
                $clean[(string) $name] = mb_substr($value, 0, 120);
            }
        }

        return $clean;
    }
}
