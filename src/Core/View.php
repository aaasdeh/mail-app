<?php

declare(strict_types=1);

namespace App\Core;

final class View
{
    public function __construct(
        private string $templatePath,
        private Config $config,
        private Auth $auth
    ) {
    }

    public function render(string $template, array $data = [], int $status = 200): Response
    {
        $content = $this->capture($template, $data);
        return new Response($content, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public function flash(?string $type = null, ?string $message = null): ?array
    {
        if ($type !== null && $message !== null) {
            $_SESSION['flash'] = ['type' => $type, 'message' => $message];
            return null;
        }

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $flash;
    }

    private function capture(string $template, array $data): string
    {
        $config = $this->config;
        $auth = $this->auth;
        $view = $this;
        extract($data, EXTR_SKIP);

        ob_start();
        require $this->templatePath . '/' . $template;
        return (string) ob_get_clean();
    }
}
