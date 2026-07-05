<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class UserController
{
    public function __construct(
        private Database $database,
        private View $view,
        private Auth $auth
    ) {
    }

    public function index(): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $users = $this->database->fetchAll(
            "SELECT u.id, u.username, u.role, u.created_at, u.last_login_at,
                    COUNT(ua.account_id) AS account_count
             FROM users u
             LEFT JOIN user_accounts ua ON ua.user_id = u.id
             GROUP BY u.id, u.username, u.role, u.created_at, u.last_login_at
             ORDER BY CASE u.role WHEN 'admin' THEN 0 ELSE 1 END, u.username ASC"
        );

        return $this->view->render('users/index.php', [
            'title' => '用户管理',
            'users' => $users,
            'accountCount' => (int) $this->database->value('SELECT COUNT(*) FROM accounts'),
        ]);
    }

    public function create(): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        return $this->view->render('users/form.php', [
            'title' => '添加普通用户',
            'user' => null,
            'accounts' => $this->accounts(),
            'selectedAccountIds' => [],
            'action' => '/users',
        ]);
    }

    public function store(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $username = $request->input('username');
        $password = $request->input('password');
        if ($username === '' || strlen($password) < 6) {
            $this->view->flash('error', '用户名不能为空，密码至少 6 位。');
            return Response::redirect('/users/new');
        }

        if ($this->database->fetch('SELECT id FROM users WHERE username = :username LIMIT 1', ['username' => $username])) {
            $this->view->flash('error', '这个用户名已经存在。');
            return Response::redirect('/users/new');
        }

        $this->database->execute(
            'INSERT INTO users (username, password_hash, role, created_at)
             VALUES (:username, :password_hash, :role, :created_at)',
            [
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => 'user',
                'created_at' => gmdate('c'),
            ]
        );

        $userId = (int) $this->database->value('SELECT id FROM users WHERE username = :username LIMIT 1', [
            'username' => $username,
        ]);
        $this->syncAssignments($userId, $this->accountIdsFromRequest($request));

        $this->database->log($this->auth->userName(), 'create_user', $username);
        $this->view->flash('success', '普通用户已创建。');
        return Response::redirect('/users');
    }

    public function edit(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $user = $this->findOrdinaryUser($request->int('id'));
        if (!$user) {
            $this->view->flash('error', '只能编辑普通用户。');
            return Response::redirect('/users');
        }

        return $this->view->render('users/form.php', [
            'title' => '编辑普通用户',
            'user' => $user,
            'accounts' => $this->accounts(),
            'selectedAccountIds' => $this->selectedAccountIds((int) $user['id']),
            'action' => '/users/update',
        ]);
    }

    public function update(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $user = $this->findOrdinaryUser($request->int('id'));
        if (!$user) {
            $this->view->flash('error', '只能编辑普通用户。');
            return Response::redirect('/users');
        }

        $username = $request->input('username');
        $password = $request->input('password');
        if ($username === '') {
            $this->view->flash('error', '用户名不能为空。');
            return Response::redirect('/users/edit?id=' . (int) $user['id']);
        }

        if ($password !== '' && strlen($password) < 6) {
            $this->view->flash('error', '新密码至少 6 位；不改密码可以留空。');
            return Response::redirect('/users/edit?id=' . (int) $user['id']);
        }

        $duplicate = $this->database->fetch(
            'SELECT id FROM users WHERE username = :username AND id != :id LIMIT 1',
            [
                'username' => $username,
                'id' => (int) $user['id'],
            ]
        );
        if ($duplicate) {
            $this->view->flash('error', '这个用户名已经存在。');
            return Response::redirect('/users/edit?id=' . (int) $user['id']);
        }

        $params = [
            'id' => (int) $user['id'],
            'username' => $username,
        ];
        $passwordSql = '';
        if ($password !== '') {
            $passwordSql = ', password_hash = :password_hash';
            $params['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }

        $this->database->execute(
            "UPDATE users SET username = :username" . $passwordSql . " WHERE id = :id AND role = 'user'",
            $params
        );
        $this->syncAssignments((int) $user['id'], $this->accountIdsFromRequest($request));

        $this->database->log($this->auth->userName(), 'update_user', $username);
        $this->view->flash('success', '普通用户已更新。');
        return Response::redirect('/users');
    }

    public function delete(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $user = $this->findOrdinaryUser($request->int('id'));
        if (!$user) {
            $this->view->flash('error', '只能删除普通用户。');
            return Response::redirect('/users');
        }

        $this->database->execute("DELETE FROM users WHERE id = :id AND role = 'user'", [
            'id' => (int) $user['id'],
        ]);

        $this->database->log($this->auth->userName(), 'delete_user', (string) $user['username']);
        $this->view->flash('success', '普通用户已删除。');
        return Response::redirect('/users');
    }

    private function requireAdmin(): ?Response
    {
        if ($this->auth->isAdmin()) {
            return null;
        }

        $this->view->flash('error', '普通用户没有用户管理权限。');
        return Response::redirect('/mail');
    }

    private function accounts(): array
    {
        return $this->database->fetchAll('SELECT id, email, display_name, status FROM accounts ORDER BY email ASC');
    }

    private function findOrdinaryUser(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return $this->database->fetch("SELECT * FROM users WHERE id = :id AND role = 'user' LIMIT 1", [
            'id' => $id,
        ]);
    }

    private function selectedAccountIds(int $userId): array
    {
        $rows = $this->database->fetchAll('SELECT account_id FROM user_accounts WHERE user_id = :user_id', [
            'user_id' => $userId,
        ]);

        return array_map('intval', array_column($rows, 'account_id'));
    }

    private function accountIdsFromRequest(Request $request): array
    {
        $raw = $request->post['account_ids'] ?? [];
        if (!is_array($raw)) {
            $raw = [$raw];
        }

        $ids = [];
        foreach ($raw as $value) {
            $id = (int) $value;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        if (!$ids) {
            return [];
        }

        $validIds = [];
        foreach ($this->accounts() as $account) {
            $validIds[(int) $account['id']] = true;
        }

        return array_values(array_filter($ids, static fn (int $id): bool => isset($validIds[$id])));
    }

    private function syncAssignments(int $userId, array $accountIds): void
    {
        $this->database->execute('DELETE FROM user_accounts WHERE user_id = :user_id', [
            'user_id' => $userId,
        ]);

        foreach ($accountIds as $accountId) {
            $this->database->execute(
                'INSERT OR IGNORE INTO user_accounts (user_id, account_id) VALUES (:user_id, :account_id)',
                [
                    'user_id' => $userId,
                    'account_id' => (int) $accountId,
                ]
            );
        }
    }
}
