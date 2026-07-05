<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class SetupController
{
    public function __construct(
        private Database $database,
        private Auth $auth,
        private View $view
    ) {
    }

    public function show(): Response
    {
        if ((int) $this->database->value('SELECT COUNT(*) FROM users') > 0) {
            return Response::redirect('/login');
        }

        return $this->view->render('setup.php', ['title' => '初始化']);
    }

    public function create(Request $request): Response
    {
        if ((int) $this->database->value('SELECT COUNT(*) FROM users') > 0) {
            return Response::redirect('/login');
        }

        $username = $request->input('username');
        $password = $request->input('password');

        if ($username === '' || strlen($password) < 10) {
            $this->view->flash('error', '用户名不能为空，密码至少 10 位。');
            return Response::redirect('/setup');
        }

        $this->auth->ensureAdminExists($username, $password);
        $this->database->log($username, 'setup_admin', $username);
        $this->view->flash('success', '管理员账号已创建，请登录。');

        return Response::redirect('/login');
    }
}
