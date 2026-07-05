<?php

declare(strict_types=1);

namespace App\Core;

final class Auth
{
    public function __construct(private Database $database)
    {
    }

    public function attempt(string $username, string $password): bool
    {
        $user = $this->database->fetch('SELECT * FROM users WHERE username = :username LIMIT 1', [
            'username' => $username,
        ]);

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            return false;
        }

        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['username'] = (string) $user['username'];
        $_SESSION['user_role'] = (string) ($user['role'] ?? 'user');
        $this->database->execute('UPDATE users SET last_login_at = :now WHERE id = :id', [
            'now' => gmdate('c'),
            'id' => (int) $user['id'],
        ]);

        return true;
    }

    public function logout(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
        }

        session_destroy();
    }

    public function check(): bool
    {
        return isset($_SESSION['user_id']);
    }

    public function userName(): string
    {
        return (string) ($_SESSION['username'] ?? '');
    }

    public function userId(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    public function role(): string
    {
        if (!$this->check()) {
            return '';
        }

        if (empty($_SESSION['user_role'])) {
            $user = $this->database->fetch('SELECT role FROM users WHERE id = :id LIMIT 1', [
                'id' => $this->userId(),
            ]);
            $_SESSION['user_role'] = (string) ($user['role'] ?? 'user');
        }

        return (string) $_SESSION['user_role'];
    }

    public function isAdmin(): bool
    {
        return $this->role() === 'admin';
    }

    public function ensureAdminExists(string $username, string $password): void
    {
        $count = (int) $this->database->value('SELECT COUNT(*) FROM users');
        if ($count > 0) {
            return;
        }

        $this->database->execute(
            'INSERT INTO users (username, password_hash, role, created_at) VALUES (:username, :password_hash, :role, :created_at)',
            [
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => 'admin',
                'created_at' => gmdate('c'),
            ]
        );
    }
}
