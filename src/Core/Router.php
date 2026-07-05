<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];

    public function get(string $path, callable $handler, bool $auth = false): void
    {
        $this->add('GET', $path, $handler, $auth);
    }

    public function post(string $path, callable $handler, bool $auth = false): void
    {
        $this->add('POST', $path, $handler, $auth);
    }

    public function dispatch(Request $request): Response
    {
        $route = $this->routes[$request->method][$request->path] ?? null;
        if (!$route) {
            return new Response('Not Found', 404);
        }

        if ($route['auth'] && empty($_SESSION['user_id'])) {
            return Response::redirect('/login');
        }

        return ($route['handler'])($request);
    }

    private function add(string $method, string $path, callable $handler, bool $auth): void
    {
        $this->routes[$method][rtrim($path, '/') ?: '/'] = [
            'handler' => $handler,
            'auth' => $auth,
        ];
    }
}
