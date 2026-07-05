<?php

declare(strict_types=1);

namespace App\Core;

final class Config
{
    private array $values = [];

    public function __construct(private string $basePath)
    {
        $this->loadEnv($basePath . '/.env');
        $this->loadEnv($basePath . '/.env.example', false);
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $value = getenv($key);
        if ($value !== false && $value !== '') {
            return $value;
        }

        return $this->values[$key] ?? $default;
    }

    public function path(string $relative): string
    {
        return $this->basePath . '/' . ltrim($relative, '/');
    }

    public function databasePath(): string
    {
        $path = $this->get('DB_PATH', 'data/mail_app.sqlite') ?? 'data/mail_app.sqlite';
        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:\\\\/', $path) === 1) {
            return $path;
        }

        return $this->path($path);
    }

    public function isDebug(): bool
    {
        return in_array(strtolower((string) $this->get('APP_DEBUG', 'false')), ['1', 'true', 'yes'], true);
    }

    private function loadEnv(string $path, bool $override = true): void
    {
        if (!is_file($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!$lines) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim(trim($value), "\"'");

            if (!$override && isset($this->values[$key])) {
                continue;
            }

            $this->values[$key] = $value;
        }
    }
}
