<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class AuthController
{
    public function __construct(private Auth $auth, private View $view)
    {
    }

    public function showLogin(): Response
    {
        if ($this->auth->check()) {
            return Response::redirect('/mail');
        }

        return $this->view->render('login.php', ['title' => '登录']);
    }

    public function login(Request $request): Response
    {
        if ($this->auth->attempt($request->input('username'), $request->input('password'))) {
            return Response::redirect('/mail');
        }

        $this->view->flash('error', '用户名或密码不正确。');
        return Response::redirect('/login');
    }

    public function logout(): Response
    {
        $this->auth->logout();
        return Response::redirect('/login');
    }
}
