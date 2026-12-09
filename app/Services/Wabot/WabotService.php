<?php

namespace App\Services\Wabot;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class WabotService
{
    /** @return array{success: bool, retryable: bool, http_status: int|null, response: string|null, error_code: string|null} */
    public function sendText(string $channel, string $phone, string $message): array
    {
        return $this->sendPayload($channel, $phone, ['type' => 'text', 'message' => $message]);
    }

    /**
     * @param  list<string>  $variables
     * @return array{success: bool, retryable: bool, http_status: int|null, response: string|null, error_code: string|null}
     */
    public function sendTemplate(string $channel, string $phone, string $template, array $variables): array
    {
        return $this->sendPayload($channel, $phone, [
            'type' => 'template',
            'template' => $template,
            'variables' => $variables,
        ]);
    }

    /**
     * @param  list<string>  $bodyVariables
     * @return array{success: bool, retryable: bool, http_status: int|null, response: string|null, error_code: string|null}
     */
    public function sendTemplateWithUrlButton(
        string $channel,
        string $phone,
        string $template,
        string $languageCode,
        array $bodyVariables,
        string $url,
        string $urlPrefix,
    ): array {
        $urlSuffix = $this->urlSuffix($url, $urlPrefix);
        $channelCredentials = config('services.wabot.channels.'.$channel, []);
        $baseUrl = rtrim(trim((string) config('services.wabot.base_url')), '/');
        $instanceId = trim((string) ($channelCredentials['instance_id'] ?? ''));
        $accessToken = trim((string) ($channelCredentials['access_token'] ?? ''));

        if ($urlSuffix === null || parse_url($baseUrl, PHP_URL_SCHEME) !== 'https'
            || ! is_string(parse_url($baseUrl, PHP_URL_HOST))
            || $instanceId === '' || $accessToken === ''
            || ! preg_match('/^60\d{8,11}$/', $phone)) {
            return $this->result(false, false, null, null, 'INVALID_URL_BUTTON_CONFIGURATION_OR_PHONE');
        }

        $components = [[
            'type' => 'body',
            'parameters' => array_map(fn (string $variable): array => [
                'type' => 'text',
                'text' => $variable,
            ], $bodyVariables),
        ], [
            'type' => 'button',
            'sub_type' => 'url',
            'index' => '0',
            'parameters' => [[
                'type' => 'text',
                'text' => $urlSuffix,
            ]],
        ]];

        try {
            $response = Http::withToken($accessToken)->asJson()->connectTimeout(5)->timeout(15)->post(
                $baseUrl.'/api/cloud/v23.0/'.rawurlencode($instanceId).'/messages',
                [
                    'messaging_product' => 'whatsapp',
                    'to' => $phone,
                    'type' => 'template',
                    'template' => [
                        'name' => $template,
                        'language' => ['code' => $languageCode],
                        'components' => $components,
                    ],
                ],
            );
        } catch (ConnectionException) {
            return $this->result(false, true, null, null, 'CONNECTION_FAILED');
        }

        $body = mb_substr(str_replace([$accessToken, $instanceId, $urlSuffix], '[redacted]', $response->body()), 0, 4096);
        $status = $response->status();

        if ($response->successful()) {
            $decoded = json_decode($body, true);
            $rejected = is_array($decoded)
                && (in_array($decoded['status'] ?? null, ['error', 'failed', false], true)
                    || ($decoded['success'] ?? null) === false);

            return $this->result(! $rejected, false, $status, $body, $rejected ? 'PROVIDER_REJECTED_TEMPLATE' : null);
        }

        return $this->result(false, $status === 429 || $status >= 500, $status, $body, 'HTTP_'.$status);
    }

    /**
     * @param  array{type: string, message?: string, template?: string, variables?: list<string>}  $payload
     * @return array{success: bool, retryable: bool, http_status: int|null, response: string|null, error_code: string|null}
     */
    private function sendPayload(string $channel, string $phone, array $payload): array
    {
        $channelCredentials = config('services.wabot.channels.'.$channel, []);
        $baseUrl = rtrim(trim((string) config('services.wabot.base_url')), '/');
        $instanceId = trim((string) ($channelCredentials['instance_id'] ?? ''));
        $accessToken = trim((string) ($channelCredentials['access_token'] ?? ''));

        if (parse_url($baseUrl, PHP_URL_SCHEME) !== 'https'
            || ! is_string(parse_url($baseUrl, PHP_URL_HOST))
            || $instanceId === '' || $accessToken === ''
            || ! preg_match('/^60\d{8,11}$/', $phone)) {
            return $this->result(false, false, null, null, 'INVALID_CONFIGURATION_OR_PHONE');
        }

        try {
            $response = Http::asJson()->connectTimeout(5)->timeout(15)->post($baseUrl.'/api/send', [
                'number' => $phone,
                ...$payload,
                'instance_id' => $instanceId,
                'access_token' => $accessToken,
            ]);
        } catch (ConnectionException) {
            return $this->result(false, true, null, null, 'CONNECTION_FAILED');
        }

        $body = mb_substr(str_replace([$accessToken, $instanceId], '[redacted]', $response->body()), 0, 4096);
        $status = $response->status();

        if ($response->successful()) {
            return $this->result(true, false, $status, $body, null);
        }

        return $this->result(false, $status === 429 || $status >= 500, $status, $body, 'HTTP_'.$status);
    }

    /** @return array{success: bool, retryable: bool, http_status: int|null, response: string|null, error_code: string|null} */
    private function result(bool $success, bool $retryable, ?int $httpStatus, ?string $response, ?string $errorCode): array
    {
        return [
            'success' => $success,
            'retryable' => $retryable,
            'http_status' => $httpStatus,
            'response' => $response,
            'error_code' => $errorCode,
        ];
    }

    private function urlSuffix(string $url, string $urlPrefix): ?string
    {
        $destination = parse_url($url);
        $prefix = parse_url($urlPrefix);

        if (! is_array($destination) || ! is_array($prefix)
            || strtolower((string) ($destination['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($prefix['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($destination['host'] ?? '')) !== strtolower((string) ($prefix['host'] ?? ''))
            || ($destination['port'] ?? 443) !== ($prefix['port'] ?? 443)) {
            return null;
        }

        $prefixPath = rtrim((string) ($prefix['path'] ?? ''), '/');
        $destinationPath = (string) ($destination['path'] ?? '');
        $pathPrefix = $prefixPath === '' ? '/' : $prefixPath.'/';

        if (! str_starts_with($destinationPath, $pathPrefix)) {
            return null;
        }

        $suffix = substr($destinationPath, strlen($pathPrefix));
        if (filled($destination['query'] ?? null)) {
            $suffix .= '?'.$destination['query'];
        }

        return $suffix !== '' ? $suffix : null;
    }
}
