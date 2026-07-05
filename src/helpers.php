<?php

declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(string $token): bool
{
    return isset($_SESSION['_csrf']) && hash_equals((string) $_SESSION['_csrf'], $token);
}

function icon(string $name, string $class = '', string $attributes = ''): string
{
    static $icons = [
        'arrow-left' => '<path d="M15.5 5.5 9 12l6.5 6.5"></path><path d="M9.5 12H21"></path>',
        'chevron-left' => '<path d="m15 6-6 6 6 6"></path>',
        'menu' => '<path d="M5 7h14"></path><path d="M5 12h14"></path><path d="M5 17h14"></path>',
        'refresh' => '<path d="M20 7.5V3h-4.5"></path><path d="M20 3.5 16.8 6.7A7.2 7.2 0 1 0 19 14"></path>',
        'logout' => '<path d="M9.5 20H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h3.5"></path><path d="M15 8l4 4-4 4"></path><path d="M19 12H9"></path>',
        'theme-auto' => '<circle cx="12" cy="12" r="3.8"></circle><path d="M12 2.8v2"></path><path d="M12 19.2v2"></path><path d="M4.9 4.9l1.4 1.4"></path><path d="M17.7 17.7l1.4 1.4"></path><path d="M2.8 12h2"></path><path d="M19.2 12h2"></path><path d="M6.3 17.7l-1.4 1.4"></path><path d="M19.1 4.9l-1.4 1.4"></path><path d="M12 8.2v7.6"></path>',
        'theme-white' => '<circle cx="12" cy="12" r="7.2"></circle><circle cx="12" cy="12" r="2.9" fill="currentColor" stroke="none"></circle>',
        'theme-light' => '<circle cx="12" cy="12" r="4"></circle><path d="M12 2.8v2"></path><path d="M12 19.2v2"></path><path d="M4.9 4.9l1.4 1.4"></path><path d="M17.7 17.7l1.4 1.4"></path><path d="M2.8 12h2"></path><path d="M19.2 12h2"></path><path d="M6.3 17.7l-1.4 1.4"></path><path d="M19.1 4.9l-1.4 1.4"></path>',
        'theme-dark' => '<path d="M20.2 13.4A7.5 7.5 0 0 1 10.6 3.8 8.4 8.4 0 1 0 20.2 13.4Z"></path><path d="m18.4 3.6.4 1.1 1.1.4-1.1.4-.4 1.1-.4-1.1-1.1-.4 1.1-.4.4-1.1Z" fill="currentColor" stroke="none"></path>',
        'mail' => '<rect x="3.8" y="5.7" width="16.4" height="12.6" rx="2.6"></rect><path d="m5.3 8 6.7 5 6.7-5"></path><path d="M7.4 16h9.2"></path>',
        'mail-stack' => '<path d="M5.5 8.5h13a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2v-6a2 2 0 0 1 2-2Z"></path><path d="m5.5 10.7 6.5 4.2 6.5-4.2"></path><path d="M7 5.5h10"></path>',
        'mail-plus' => '<rect x="3.8" y="6" width="14.8" height="12" rx="2.5"></rect><path d="m5.2 8.3 6 4.5 6-4.5"></path><path d="M19 4v5"></path><path d="M16.5 6.5h5"></path>',
        'accounts' => '<rect x="3.8" y="5.8" width="16.4" height="12.8" rx="2.5"></rect><path d="m5.4 8.2 6.6 4.8 6.6-4.8"></path><circle cx="8.5" cy="15.5" r="1.4" fill="currentColor" stroke="none"></circle><path d="M12 15.5h5"></path>',
        'users' => '<circle cx="9" cy="8" r="3.2"></circle><path d="M3.8 19a5.2 5.2 0 0 1 10.4 0"></path><path d="M16 11.2a2.8 2.8 0 1 0-.9-5.45"></path><path d="M17 14.5a4.4 4.4 0 0 1 3.2 4.2"></path>',
        'plus' => '<rect x="4" y="4" width="16" height="16" rx="4"></rect><path d="M12 8v8"></path><path d="M8 12h8"></path>',
        'import' => '<path d="M12 3.8v10.4"></path><path d="m7.8 10 4.2 4.2 4.2-4.2"></path><path d="M5 19.2h14"></path><path d="M6.5 16.8v2.4"></path><path d="M17.5 16.8v2.4"></path>',
        'export' => '<path d="M12 14.2V3.8"></path><path d="m7.8 8 4.2-4.2L16.2 8"></path><path d="M5 19.2h14"></path><path d="M6.5 16.8v2.4"></path><path d="M17.5 16.8v2.4"></path>',
        'search' => '<circle cx="10.8" cy="10.8" r="6.3"></circle><path d="m16 16 4.2 4.2"></path>',
        'filter' => '<path d="M4 5h16l-6.3 7.2v5.5l-3.4 1.8v-7.3L4 5Z"></path>',
        'check' => '<circle cx="12" cy="12" r="8.4"></circle><path d="m8.5 12.2 2.3 2.3 4.8-5"></path>',
        'warning' => '<path d="M12 4.2 21 19H3L12 4.2Z"></path><path d="M12 9v4.2"></path><path d="M12 16.7h.01"></path>',
        'clock' => '<circle cx="12" cy="12" r="8.4"></circle><path d="M12 7.8v4.7l3.4 2"></path>',
        'eye' => '<path d="M3 12s3.4-6.2 9-6.2S21 12 21 12s-3.4 6.2-9 6.2S3 12 3 12Z"></path><circle cx="12" cy="12" r="2.6"></circle>',
        'edit' => '<path d="M4.2 19.8 8.6 19 19 8.6a2.4 2.4 0 0 0-3.4-3.4L5.2 15.6l-1 4.2Z"></path><path d="m14.4 6.4 3.2 3.2"></path>',
        'external' => '<path d="M14 4h6v6"></path><path d="M10.5 13.5 20 4"></path><path d="M18.5 13.2v4.3a2.5 2.5 0 0 1-2.5 2.5H6.5A2.5 2.5 0 0 1 4 17.5v-9A2.5 2.5 0 0 1 6.5 6h4.3"></path>',
        'oauth' => '<path d="M12 3.8 19 7v5.2c0 4.1-2.8 6.9-7 8-4.2-1.1-7-3.9-7-8V7l7-3.2Z"></path><path d="m8.8 12.2 2.1 2.1 4.4-4.6"></path>',
        'sync' => '<path d="M20 7.5V3h-4.5"></path><path d="M20 3.6 16.8 6.8A7.3 7.3 0 0 0 4.8 10"></path><path d="M4 16.5V21h4.5"></path><path d="M4 20.4l3.2-3.2A7.3 7.3 0 0 0 19.2 14"></path>',
        'sliders' => '<path d="M4 7h8"></path><path d="M16 7h4"></path><circle cx="14" cy="7" r="2"></circle><path d="M4 17h4"></path><path d="M12 17h8"></path><circle cx="10" cy="17" r="2"></circle>',
        'trash' => '<path d="M5 7h14"></path><path d="M9 7V5h6v2"></path><path d="m18 7-.8 12H6.8L6 7"></path><path d="M10 11v4"></path><path d="M14 11v4"></path>',
        'link' => '<path d="M10.2 13.8a4.2 4.2 0 0 0 6 0l2.2-2.2a4.2 4.2 0 1 0-6-6l-1.2 1.2"></path><path d="M13.8 10.2a4.2 4.2 0 0 0-6 0l-2.2 2.2a4.2 4.2 0 1 0 6 6l1.2-1.2"></path>',
        'copy' => '<rect x="8.2" y="8.2" width="11.8" height="11.8" rx="2.4"></rect><rect x="4" y="4" width="11.8" height="11.8" rx="2.4"></rect>',
        'save' => '<path d="M5 5h11l3 3v11H5V5Z"></path><path d="M8 5v5h7V5"></path><path d="M8 19v-5h8v5"></path>',
        'key' => '<circle cx="8.5" cy="12" r="3.2"></circle><path d="M11.7 12H21"></path><path d="M16 12v3"></path><path d="M19 12v2"></path>',
        'dot' => '<circle cx="12" cy="12" r="4" fill="currentColor" stroke="none"></circle>',
    ];

    $class = trim('ui-icon ' . $class);
    $attributes = trim($attributes);
    $attributes = $attributes === '' ? '' : ' ' . $attributes;
    $paths = $icons[$name] ?? $icons['dot'];

    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"' . $attributes . '>' . $paths . '</svg>';
}

function format_date(?string $value): string
{
    if (!$value) {
        return '-';
    }

    try {
        $date = new DateTimeImmutable($value);
        return $date->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i');
    } catch (Throwable) {
        return $value;
    }
}

function format_size(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }

    if ($bytes < 1024 * 1024) {
        return round($bytes / 1024, 1) . ' KB';
    }

    return round($bytes / 1024 / 1024, 1) . ' MB';
}

function join_recipients(array $recipients): string
{
    $items = [];
    foreach ($recipients as $recipient) {
        $items[] = $recipient['emailAddress']['name'] ?? $recipient['emailAddress']['address'] ?? '';
    }

    return implode(', ', array_filter($items));
}

function clean_mail_html(string $html): string
{
    if ($html === '') {
        return '';
    }

    $html = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $html) ?? '';
    $html = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $html) ?? '';
    $html = preg_replace('/<(iframe|object|embed|link|meta|base)\b[^>]*>(.*?)<\/\1>/is', '', $html) ?? '';
    $html = preg_replace('/<(iframe|object|embed|link|meta|base)\b[^>]*\/?\s*>/is', '', $html) ?? '';
    $html = preg_replace('/\son[a-z]+\s*=\s*(["\']).*?\1/is', '', $html) ?? '';
    $html = preg_replace('/javascript:/i', '', $html) ?? '';

    return $html;
}
