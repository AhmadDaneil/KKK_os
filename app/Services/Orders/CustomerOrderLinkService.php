<?php

namespace App\Services\Orders;

class CustomerOrderLinkService
{
    public function shortFormUrl(string $dashboardUrl, ?string $publicBaseUrl = null): ?string
    {
        $query = parse_url($dashboardUrl, PHP_URL_QUERY);
        if (! is_string($query)) {
            return null;
        }

        parse_str($query, $parameters);
        $token = $parameters['token'] ?? null;
        if (! is_string($token) || preg_match('/^[A-Za-z0-9]{40,64}$/D', $token) !== 1) {
            return null;
        }

        return $this->absoluteUrl('orders.short-form', ['token' => $token], $publicBaseUrl);
    }

    public function shortProgressUrl(string $customerReference, ?string $publicBaseUrl = null): string
    {
        return $this->absoluteUrl('orders.short-progress', [
            'reference' => strtoupper(trim($customerReference)),
        ], $publicBaseUrl);
    }

    /** @param array<string, string> $parameters */
    private function absoluteUrl(string $routeName, array $parameters, ?string $publicBaseUrl): string
    {
        $baseUrl = rtrim(trim((string) ($publicBaseUrl ?: config('app.url'))), '/');

        return $baseUrl.route($routeName, $parameters, false);
    }
}
