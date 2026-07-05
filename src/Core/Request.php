<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $post
    ) {
    }

    public static function capture(): self
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        return new self($_SERVER['REQUEST_METHOD'] ?? 'GET', rtrim($uri, '/') ?: '/', $_GET, $_POST);
    }

    public function input(string $key, string $default = ''): string
    {
        $source = $this->method === 'GET' ? $this->query : $this->post;
        return trim((string) ($source[$key] ?? $default));
    }

    public function int(string $key, int $default = 0): int
    {
        return (int) $this->input($key, (string) $default);
    }
}
