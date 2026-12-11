<?php

namespace App\Services\Membership;

use App\Support\MinorCurrency;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SumUpClient
{
    public function enabled(): bool
    {
        return (bool) config('sumup.enabled')
            && filled(config('sumup.api_key'))
            && filled(config('sumup.merchant_code'));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createCheckout(array $payload): array
    {
        $this->guard();

        $response = Http::withToken((string) config('sumup.api_key'))
            ->acceptJson()
            ->baseUrl((string) config('sumup.api_base'))
            ->post('/v0.1/checkouts', $payload);

        return $this->json($response, 'SumUp could not create a checkout.');
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveCheckout(string $checkoutId): array
    {
        $this->guard();

        $response = Http::withToken((string) config('sumup.api_key'))
            ->acceptJson()
            ->baseUrl((string) config('sumup.api_base'))
            ->get('/v0.1/checkouts/'.$checkoutId);

        return $this->json($response, 'SumUp could not retrieve the checkout.');
    }

    public function majorAmount(int $minor): float
    {
        return (float) MinorCurrency::toMajorString($minor);
    }

    private function guard(): void
    {
        if (! $this->enabled()) {
            throw new RuntimeException('SumUp is not configured.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function json(Response $response, string $message): array
    {
        if ($response->failed()) {
            throw new RuntimeException($message);
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }
}
