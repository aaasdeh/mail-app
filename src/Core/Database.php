<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

final class Database
{
    private PDO $pdo;

    public function __construct(Config $config)
    {
        $path = $config->databasePath();
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $this->pdo = new PDO('sqlite:' . $path);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
    }

    public function migrate(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL,
                last_login_at TEXT
            )'
        );
        $this->addColumnIfMissing('users', 'role', 'TEXT NOT NULL DEFAULT "user"');
        if ((int) $this->value("SELECT COUNT(*) FROM users WHERE role = 'admin'") === 0) {
            $this->pdo->exec("UPDATE users SET role = 'admin' WHERE id = (SELECT MIN(id) FROM users)");
        }

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS accounts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL UNIQUE,
                display_name TEXT,
                tenant TEXT NOT NULL DEFAULT "common",
                client_id TEXT NOT NULL,
                password_enc TEXT,
                client_secret_enc TEXT,
                refresh_token_enc TEXT NOT NULL,
                scopes TEXT,
                status TEXT NOT NULL DEFAULT "active",
                last_error TEXT,
                last_checked_at TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );

        $this->addColumnIfMissing('accounts', 'password_enc', 'TEXT');
        $this->addColumnIfMissing('accounts', 'oauth_redirect_uri', 'TEXT');

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS user_accounts (
                user_id INTEGER NOT NULL,
                account_id INTEGER NOT NULL,
                PRIMARY KEY (user_id, account_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS oauth_states (
                state TEXT PRIMARY KEY,
                account_id INTEGER NOT NULL,
                user_id INTEGER,
                redirect_uri TEXT NOT NULL,
                return_uri TEXT,
                auth_tenant TEXT,
                created_at INTEGER NOT NULL,
                FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
            )'
        );
        $this->addColumnIfMissing('oauth_states', 'return_uri', 'TEXT');
        $this->addColumnIfMissing('oauth_states', 'auth_tenant', 'TEXT');

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS audit_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_name TEXT,
                action TEXT NOT NULL,
                target TEXT,
                ip_address TEXT,
                created_at TEXT NOT NULL
            )'
        );
    }

    public function execute(string $sql, array $params = []): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public function fetch(string $sql, array $params = []): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch();
        return $result === false ? null : $result;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function value(string $sql, array $params = []): mixed
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    public function log(?string $userName, string $action, ?string $target = null): void
    {
        $this->execute(
            'INSERT INTO audit_logs (user_name, action, target, ip_address, created_at)
             VALUES (:user_name, :action, :target, :ip_address, :created_at)',
            [
                'user_name' => $userName,
                'action' => $action,
                'target' => $target,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'created_at' => gmdate('c'),
            ]
        );
    }

    private function addColumnIfMissing(string $table, string $column, string $definition): void
    {
        $columns = $this->pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll();
        foreach ($columns as $item) {
            if (($item['name'] ?? '') === $column) {
                return;
            }
        }

        $this->pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
    }
}
