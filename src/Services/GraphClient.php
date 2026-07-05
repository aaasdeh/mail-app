<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;

final class GraphClient
{
    public function __construct(private Config $config)
    {
    }

    public function listMessages(array $credentials, string $query = ''): array
    {
        $token = $this->accessToken($credentials);
        $params = [
            '$top' => '25',
            '$orderby' => 'receivedDateTime desc',
            '$select' => 'id,subject,from,receivedDateTime,isRead,bodyPreview,hasAttachments,importance',
        ];

        if ($query !== '') {
            $params['$search'] = '"' . str_replace('"', '', $query) . '"';
            unset($params['$orderby']);
        }

        $result = $this->request('GET', 'https://graph.microsoft.com/v1.0/me/messages?' . http_build_query($params), $token);
        return $result['value'] ?? [];
    }

    public function getMessage(array $credentials, string $messageId): array
    {
        if ($messageId === '') {
            throw new \InvalidArgumentException('缺少邮件 ID。');
        }

        $token = $this->accessToken($credentials);
        $encodedId = rawurlencode($messageId);
        return $this->request(
            'GET',
            'https://graph.microsoft.com/v1.0/me/messages/' . $encodedId . '?$expand=attachments($select=id,name,contentType,size,isInline)&$select=id,subject,from,toRecipients,ccRecipients,receivedDateTime,isRead,body,bodyPreview,hasAttachments,importance',
            $token
        );
    }

    public function getAttachment(array $credentials, string $messageId, string $attachmentId): array
    {
        if ($messageId === '' || $attachmentId === '') {
            throw new \InvalidArgumentException('缺少附件参数。');
        }

        $token = $this->accessToken($credentials);
        return $this->request(
            'GET',
            'https://graph.microsoft.com/v1.0/me/messages/' . rawurlencode($messageId) . '/attachments/' . rawurlencode($attachmentId),
            $token
        );
    }

    public function exchangeRefreshToken(array $credentials): array
    {
        $tenant = $this->normalizeTenant((string) ($credentials['tenant'] ?: 'common'));
        $useLiveEndpoint = $this->usesLiveEndpoint($tenant);
        $url = $this->tokenEndpoint($tenant);

        $post = [
            'client_id' => $credentials['client_id'],
            'grant_type' => 'refresh_token',
            'refresh_token' => $credentials['refresh_token'],
        ];

        if (!$useLiveEndpoint) {
            $post['scope'] = $credentials['scopes'] ?: 'offline_access Mail.Read';
        }

        if (!empty($credentials['client_secret'])) {
            $post['client_secret'] = $credentials['client_secret'];
        }

        $result = $this->curl('POST', $url, null, http_build_query($post));
        if (empty($result['access_token'])) {
            throw new \RuntimeException('无法换取 access token。');
        }

        if (!empty($result['refresh_token']) && is_callable($credentials['refresh_token_updated'] ?? null)) {
            $credentials['refresh_token_updated']((string) $result['refresh_token']);
        }

        return $result;
    }

    public function createDeviceCode(array $credentials): array
    {
        $tenant = $this->normalizeTenant((string) ($credentials['tenant'] ?: 'common'));
        $post = [
            'client_id' => $credentials['client_id'],
            'scope' => $credentials['scopes'] ?: 'offline_access Mail.Read',
        ];

        return $this->curl('POST', $this->deviceCodeEndpoint($tenant), null, http_build_query($post));
    }

    public function exchangeDeviceCode(array $credentials): array
    {
        $tenant = $this->normalizeTenant((string) ($credentials['tenant'] ?: 'common'));
        $post = [
            'client_id' => $credentials['client_id'],
            'grant_type' => 'urn:ietf:params:oauth:grant-type:device_code',
            'device_code' => $credentials['device_code'],
        ];

        $result = $this->curl('POST', $this->tokenEndpoint($tenant), null, http_build_query($post), false);
        if (!empty($result['access_token'])) {
            return $result;
        }

        $error = (string) ($result['error'] ?? '');
        if (in_array($error, ['authorization_pending', 'slow_down'], true)) {
            return [
                'pending' => true,
                'error' => $error,
                'message' => (string) ($result['error_description'] ?? $error),
            ];
        }

        $message = $result['error_description'] ?? $result['error']['message'] ?? $error ?: 'Device authorization failed.';
        throw new \RuntimeException((string) $message);
    }

    public function authorizationUrl(array $credentials, string $redirectUri, string $state): string
    {
        $tenant = $this->normalizeTenant((string) ($credentials['tenant'] ?: 'common'));
        $params = [
            'client_id' => $credentials['client_id'],
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'scope' => $credentials['scopes'] ?: 'offline_access Mail.Read',
            'state' => $state,
        ];

        if (!empty($credentials['email'])) {
            $params['login_hint'] = $credentials['email'];
        }

        if (!$this->usesLiveEndpoint($tenant)) {
            $params['response_mode'] = 'query';
            $params['prompt'] = 'select_account';
        }

        return $this->authorizeEndpoint($tenant) . '?' . http_build_query($params);
    }

    public function exchangeAuthorizationCode(array $credentials, string $code, string $redirectUri): array
    {
        $tenant = $this->normalizeTenant((string) ($credentials['tenant'] ?: 'common'));
        $useLiveEndpoint = $this->usesLiveEndpoint($tenant);
        $post = [
            'client_id' => $credentials['client_id'],
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
        ];

        if (!$useLiveEndpoint) {
            $post['scope'] = $credentials['scopes'] ?: 'offline_access Mail.Read';
        }

        if (!empty($credentials['client_secret'])) {
            $post['client_secret'] = $credentials['client_secret'];
        }

        $result = $this->curl('POST', $this->tokenEndpoint($tenant), null, http_build_query($post));
        if (empty($result['access_token'])) {
            throw new \RuntimeException('授权成功，但无法换取 access token。');
        }

        return $result;
    }

    private function accessToken(array $credentials): string
    {
        $result = $this->exchangeRefreshToken($credentials);
        return (string) $result['access_token'];
    }

    private function normalizeTenant(string $tenant): string
    {
        $tenant = strtolower(trim($tenant) ?: 'common');
        if (in_array($tenant, ['live', 'live.com', 'outlook', 'hotmail'], true)) {
            return 'consumers';
        }

        return $tenant;
    }

    private function usesLiveEndpoint(string $tenant): bool
    {
        return in_array($tenant, ['live', 'live.com', 'outlook', 'hotmail'], true);
    }

    private function authorizeEndpoint(string $tenant): string
    {
        if ($this->usesLiveEndpoint($tenant)) {
            return 'https://login.live.com/oauth20_authorize.srf';
        }

        return 'https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/authorize';
    }

    private function tokenEndpoint(string $tenant): string
    {
        if ($this->usesLiveEndpoint($tenant)) {
            return 'https://login.live.com/oauth20_token.srf';
        }

        return 'https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/token';
    }

    private function deviceCodeEndpoint(string $tenant): string
    {
        return 'https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/devicecode';
    }

    private function request(string $method, string $url, string $token): array
    {
        return $this->curl($method, $url, $token);
    }

    private function curl(string $method, string $url, ?string $token = null, ?string $body = null, bool $throwOnHttpError = true): array
    {
        $ch = curl_init($url);
        $headers = ['Accept: application/json'];

        if ($token !== null) {
            $headers[] = 'Authorization: Bearer ' . $token;
            $headers[] = 'Prefer: outlook.body-content-type="html"';
        } else {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
        ]);

        $this->configureSsl($ch);

        $proxy = $this->config->get('HTTP_PROXY');
        if ($proxy) {
            curl_setopt($ch, CURLOPT_PROXY, $proxy);
        }

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new \RuntimeException('网络请求失败：' . $error);
        }

        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            throw new \RuntimeException('接口返回格式无法解析。');
        }

        if (($status < 200 || $status >= 300) && $throwOnHttpError) {
            $message = $data['error']['message'] ?? $data['error_description'] ?? ('HTTP ' . $status);
            throw new \RuntimeException((string) $message);
        }

        $data['_http_status'] = $status;
        return $data;
    }

    private function configureSsl(\CurlHandle $ch): void
    {
        $verify = strtolower((string) $this->config->get('CURL_SSL_VERIFY', 'true'));
        if (in_array($verify, ['0', 'false', 'no', 'off'], true)) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            return;
        }

        $caBundle = $this->caBundlePath();
        if ($caBundle !== null) {
            curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
        }
    }

    private function caBundlePath(): ?string
    {
        $configured = trim((string) $this->config->get('CURL_CA_BUNDLE', ''));
        $candidates = [];
        if ($configured !== '') {
            $candidates[] = $configured;
        }

        $candidates[] = $this->config->path('data/windows-ca-bundle.pem');
        $candidates[] = $this->config->path('data/cacert.pem');

        foreach ($candidates as $path) {
            if ($path !== '' && !preg_match('/^[A-Za-z]:[\\\\\/]/', $path) && !str_starts_with($path, '/')) {
                $path = $this->config->path($path);
            }

            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }
}
