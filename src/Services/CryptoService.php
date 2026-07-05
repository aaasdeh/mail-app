<?php

declare(strict_types=1);

namespace App\Services;

final class CryptoService
{
    private string $key;

    public function __construct(string $appKey)
    {
        if ($appKey === '' || str_starts_with($appKey, 'change-me')) {
            $appKey = 'temporary-development-key-change-before-production';
        }

        $this->key = hash('sha256', $appKey, true);
    }

    public function encrypt(string $plainText): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipherText = openssl_encrypt($plainText, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag);

        if ($cipherText === false) {
            throw new \RuntimeException('加密失败。');
        }

        return base64_encode(json_encode([
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'value' => base64_encode($cipherText),
        ], JSON_THROW_ON_ERROR));
    }

    public function decrypt(string $payload): string
    {
        $decoded = json_decode(base64_decode($payload, true) ?: '', true, 512, JSON_THROW_ON_ERROR);
        $iv = base64_decode((string) $decoded['iv'], true);
        $tag = base64_decode((string) $decoded['tag'], true);
        $cipherText = base64_decode((string) $decoded['value'], true);

        if ($iv === false || $tag === false || $cipherText === false) {
            throw new \RuntimeException('加密内容格式不正确。');
        }

        $plainText = openssl_decrypt($cipherText, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($plainText === false) {
            throw new \RuntimeException('解密失败。');
        }

        return $plainText;
    }
}
