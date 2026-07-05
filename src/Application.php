<?php

declare(strict_types=1);

namespace App;

use App\Controllers\AccountController;
use App\Controllers\AuthController;
use App\Controllers\MailController;
use App\Controllers\SetupController;
use App\Controllers\UserController;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\View;
use App\Services\CryptoService;
use App\Services\GraphClient;

final class Application
{
    private Config $config;
    private Database $database;
    private Auth $auth;
    private View $view;
    private Router $router;

    public function __construct()
    {
        $this->config = new Config(dirname(__DIR__));
        $this->database = new Database($this->config);
        $this->database->migrate();

        $this->auth = new Auth($this->database);
        $this->view = new View(dirname(__DIR__) . '/templates', $this->config, $this->auth);
        $this->router = new Router();

        $crypto = new CryptoService($this->config->get('APP_KEY', ''));
        $graph = new GraphClient($this->config);

        $this->registerRoutes(
            new AuthController($this->auth, $this->view),
            new SetupController($this->database, $this->auth, $this->view),
            new AccountController($this->auth, $this->database, $this->view, $crypto, $graph),
            new MailController($this->auth, $this->database, $this->view, $crypto, $graph),
            new UserController($this->database, $this->view, $this->auth)
        );
    }

    public function run(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $request = Request::capture();

        if ($request->method === 'POST' && !csrf_check($request->input('_csrf'))) {
            $this->view->render('error.php', [
                'title' => '请求已过期',
                'message' => '页面验证已过期，请返回刷新后重试。',
            ], 419)->send();
            return;
        }

        try {
            $response = $this->router->dispatch($request);
        } catch (\Throwable $exception) {
            $response = $this->view->render('error.php', [
                'title' => '出错了',
                'message' => $this->config->isDebug() ? $exception->getMessage() : '请求处理失败，请稍后重试。',
            ], 500);
        }

        $response->send();
    }

    private function registerRoutes(
        AuthController $authController,
        SetupController $setupController,
        AccountController $accountController,
        MailController $mailController,
        UserController $userController
    ): void {
        $this->router->get('/', [$mailController, 'index']);
        $this->router->get('/setup', [$setupController, 'show']);
        $this->router->post('/setup', [$setupController, 'create']);
        $this->router->get('/login', [$authController, 'showLogin']);
        $this->router->post('/login', [$authController, 'login']);
        $this->router->post('/logout', [$authController, 'logout']);

        $this->router->get('/accounts', [$accountController, 'index'], true);
        $this->router->get('/accounts/new', [$accountController, 'create'], true);
        $this->router->post('/accounts', [$accountController, 'store'], true);
        $this->router->post('/accounts/export', [$accountController, 'exportVault'], true);
        $this->router->get('/accounts/import', [$accountController, 'import'], true);
        $this->router->post('/accounts/import', [$accountController, 'storeImport'], true);
        $this->router->post('/accounts/import-vault', [$accountController, 'importVault'], true);
        $this->router->get('/accounts/edit', [$accountController, 'edit'], true);
        $this->router->post('/accounts/update', [$accountController, 'update'], true);
        $this->router->get('/accounts/renew', [$accountController, 'renew'], true);
        $this->router->post('/accounts/renew', [$accountController, 'updateToken'], true);
        $this->router->get('/accounts/oauth/device/start', [$accountController, 'oauthDeviceStart'], true);
        $this->router->post('/accounts/oauth/device/poll', [$accountController, 'oauthDevicePoll'], true);
        $this->router->post('/accounts/delete', [$accountController, 'delete'], true);
        $this->router->post('/accounts/test', [$accountController, 'testDecrypt'], true);

        $this->router->get('/users', [$userController, 'index'], true);
        $this->router->get('/users/new', [$userController, 'create'], true);
        $this->router->post('/users', [$userController, 'store'], true);
        $this->router->get('/users/edit', [$userController, 'edit'], true);
        $this->router->post('/users/update', [$userController, 'update'], true);
        $this->router->post('/users/delete', [$userController, 'delete'], true);

        $this->router->get('/mail', [$mailController, 'index'], true);
        $this->router->get('/mail/view', [$mailController, 'view'], true);
        $this->router->get('/mail/attachment', [$mailController, 'attachment'], true);
    }
}
