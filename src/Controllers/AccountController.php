<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\CryptoService;
use App\Services\GraphClient;

final class AccountController
{
    private const VAULT_MAGIC = "MAIL_APP_VAULT_V1\n";
    private const VAULT_KDF_ITERATIONS = 210000;

    public function __construct(
        private Auth $auth,
        private Database $database,
        private View $view,
        private CryptoService $crypto,
        private GraphClient $graph
    ) {
    }

    public function index(): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $accounts = $this->database->fetchAll('SELECT * FROM accounts ORDER BY created_at DESC');
        foreach ([] as $account) {
            if (empty($account['password_enc'])) {
                continue;
            }

            try {
                $passwordByAccount[(int) $account['id']] = [
                    'value' => $this->crypto->decrypt((string) $account['password_enc']),
                    'error' => null,
                ];
            } catch (\Throwable) {
                $passwordByAccount[(int) $account['id']] = [
                    'value' => '',
                    'error' => '密码解密失败',
                ];
            }
        }
        return $this->view->render('accounts/index.php', [
            'title' => '邮箱账号',
            'accounts' => $accounts,
            'oauthRedirectUri' => $this->oauthRedirectUri(),
        ]);
    }

    public function create(): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        return $this->view->render('accounts/form.php', [
            'title' => '添加邮箱',
            'account' => null,
            'action' => '/accounts',
            'oauthRedirectUri' => $this->oauthRedirectUri(),
        ]);
    }

    public function import(): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        return $this->view->render('accounts/import.php', [
            'title' => '批量导入',
        ]);
    }

    public function exportVault(): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $vaultPassword = $this->requestValue('vault_password');
        if ($vaultPassword === '') {
            $this->view->flash('error', '请填写加密包密码。');
            return Response::redirect('/accounts');
        }

        try {
            $accounts = [];
            foreach ($this->database->fetchAll('SELECT * FROM accounts ORDER BY email ASC') as $account) {
                $accounts[] = [
                    'email' => (string) $account['email'],
                    'display_name' => (string) ($account['display_name'] ?? ''),
                    'tenant' => (string) ($account['tenant'] ?? 'consumers'),
                    'client_id' => (string) ($account['client_id'] ?? ''),
                    'password' => $this->decryptOptional((string) ($account['password_enc'] ?? '')),
                    'client_secret' => $this->decryptOptional((string) ($account['client_secret_enc'] ?? '')),
                    'refresh_token' => $this->decryptOptional((string) ($account['refresh_token_enc'] ?? '')),
                    'scopes' => (string) (($account['scopes'] ?? '') ?: 'offline_access Mail.Read'),
                    'oauth_redirect_uri' => (string) ($account['oauth_redirect_uri'] ?? ''),
                    'status' => (string) ($account['status'] ?? 'active'),
                ];
            }

            $payload = [
                'format' => 'mail_app_vault',
                'version' => 1,
                'exported_at' => gmdate('c'),
                'accounts' => $accounts,
            ];
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $content = self::VAULT_MAGIC . $this->encryptVaultContent($json, $vaultPassword);
        } catch (\Throwable $exception) {
            $this->view->flash('error', '导出失败：' . $exception->getMessage());
            return Response::redirect('/accounts');
        }

        $filename = 'mail_app_' . gmdate('Ymd_His') . '.mailvault';
        $this->database->log($_SESSION['username'] ?? null, 'export_accounts_vault', (string) count($accounts));

        return new Response($content, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function importVault(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $file = $_FILES['vault_file'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->view->flash('error', '请选择要导入的 .mailvault 文件。');
            return Response::redirect('/accounts/import');
        }

        $content = file_get_contents((string) $file['tmp_name']);
        if ($content === false || $content === '') {
            $this->view->flash('error', '导入文件为空或无法读取。');
            return Response::redirect('/accounts/import');
        }

        $vaultPassword = $request->input('vault_password');
        if ($vaultPassword === '') {
            $this->view->flash('error', '请填写加密包密码。');
            return Response::redirect('/accounts/import');
        }

        try {
            $payload = $this->decodeVault($content, $vaultPassword);
            $stats = $this->importVaultAccounts($payload['accounts']);
        } catch (\Throwable $exception) {
            $this->view->flash('error', '导入加密包失败：' . $exception->getMessage());
            return Response::redirect('/accounts/import');
        }

        $message = '加密包导入完成：新增 ' . $stats['created'] . ' 个，更新 ' . $stats['updated'] . ' 个';
        if ($stats['skipped'] > 0) {
            $message .= '，跳过 ' . $stats['skipped'] . ' 个';
        }

        $this->database->log($_SESSION['username'] ?? null, 'import_accounts_vault', $message);
        $this->view->flash($stats['skipped'] > 0 ? 'error' : 'success', $message);
        return Response::redirect('/accounts');
    }

    public function store(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $email = strtolower($request->input('email'));
        $clientId = $request->input('client_id');
        $refreshToken = $request->input('refresh_token');
        $password = $request->input('account_password');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $clientId === '' || $refreshToken === '') {
            $this->view->flash('error', '邮箱、client_id 和 refresh_token 是必填项。');
            return Response::redirect('/accounts/new');
        }

        $now = gmdate('c');
        $this->database->execute(
            'INSERT INTO accounts
             (email, display_name, tenant, client_id, password_enc, client_secret_enc, refresh_token_enc, scopes, oauth_redirect_uri, status, created_at, updated_at)
             VALUES
             (:email, :display_name, :tenant, :client_id, :password_enc, :client_secret_enc, :refresh_token_enc, :scopes, :oauth_redirect_uri, :status, :created_at, :updated_at)',
            [
                'email' => $email,
                'display_name' => $request->input('display_name'),
                'tenant' => $request->input('tenant', 'common') ?: 'common',
                'client_id' => $clientId,
                'password_enc' => $this->encryptOptional($password),
                'client_secret_enc' => $this->encryptOptional($request->input('client_secret')),
                'refresh_token_enc' => $this->crypto->encrypt($refreshToken),
                'scopes' => $request->input('scopes', 'offline_access Mail.Read'),
                'oauth_redirect_uri' => $this->normalizeRedirectUri($request->input('oauth_redirect_uri')),
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $this->database->log($_SESSION['username'] ?? null, 'create_account', $email);
        $this->view->flash('success', '邮箱账号已添加。');

        return Response::redirect('/accounts');
    }

    public function storeImport(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $text = $request->input('accounts_text');
        if ($text === '') {
            $this->view->flash('error', '请粘贴要导入的账号内容。');
            return Response::redirect('/accounts/import');
        }

        $tenant = $request->input('tenant', 'consumers') ?: 'consumers';
        $defaultClientId = $request->input('default_client_id');
        $scopes = $request->input('scopes', 'offline_access Mail.Read') ?: 'offline_access Mail.Read';
        $verify = $request->input('verify') === '1';
        $now = gmdate('c');
        $created = 0;
        $updated = 0;
        $failed = 0;
        $pending = 0;
        $skipped = [];

        foreach (preg_split('/\R+/', $text) ?: [] as $lineNumber => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '===') || str_starts_with($line, '*')) {
                continue;
            }

            $parsed = $this->parseImportLine($line, $defaultClientId);
            if ($parsed === null) {
                $skipped[] = '第 ' . ($lineNumber + 1) . ' 行格式不对';
                continue;
            }

            [$email, $password, $clientId, $refreshToken] = $parsed;
            $status = $refreshToken === '' ? 'pending_token' : 'active';
            $lastError = null;
            $tokenToSave = $refreshToken;

            if ($refreshToken === '') {
                $lastError = '已导入账号密码，等待填入 refresh token。';
            } elseif ($verify) {
                try {
                    $tokenResult = $this->graph->exchangeRefreshToken([
                        'tenant' => $tenant,
                        'client_id' => $clientId,
                        'refresh_token' => $refreshToken,
                        'scopes' => $scopes,
                    ]);
                    $tokenToSave = (string) ($tokenResult['refresh_token'] ?? $refreshToken);
                } catch (\Throwable $exception) {
                    $status = 'error';
                    $lastError = substr($exception->getMessage(), 0, 900);
                    $failed++;
                }
            }

            $existing = $this->database->fetch('SELECT id, password_enc, refresh_token_enc, status, last_error FROM accounts WHERE email = :email', ['email' => $email]);
            if ($existing) {
                $existingToken = (string) ($existing['refresh_token_enc'] ?? '');
                $refreshTokenEnc = $refreshToken !== '' ? $this->crypto->encrypt($tokenToSave) : $existingToken;
                $existingHasToken = $existingToken !== '';
                $nextStatus = $refreshToken !== '' ? $status : ($existingHasToken ? (string) $existing['status'] : 'pending_token');
                $nextError = $refreshToken !== '' ? $lastError : ($existingHasToken ? $existing['last_error'] : $lastError);
                if ($nextStatus === 'pending_token') {
                    $pending++;
                }

                $this->database->execute(
                    'UPDATE accounts
                     SET tenant = :tenant, client_id = :client_id, password_enc = :password_enc,
                         refresh_token_enc = :refresh_token_enc, scopes = :scopes, status = :status,
                         last_error = :last_error, updated_at = :updated_at
                     WHERE id = :id',
                    [
                        'id' => (int) $existing['id'],
                        'tenant' => $tenant,
                        'client_id' => $clientId,
                        'password_enc' => $password !== '' ? $this->crypto->encrypt($password) : $existing['password_enc'],
                        'refresh_token_enc' => $refreshTokenEnc,
                        'scopes' => $scopes,
                        'status' => $nextStatus,
                        'last_error' => $nextError,
                        'updated_at' => $now,
                    ]
                );
                $updated++;
                continue;
            }

            $this->database->execute(
                'INSERT INTO accounts
                 (email, display_name, tenant, client_id, password_enc, client_secret_enc, refresh_token_enc, scopes, status, last_error, created_at, updated_at)
                 VALUES
                 (:email, :display_name, :tenant, :client_id, :password_enc, NULL, :refresh_token_enc, :scopes, :status, :last_error, :created_at, :updated_at)',
                [
                    'email' => $email,
                    'display_name' => '',
                    'tenant' => $tenant,
                    'client_id' => $clientId,
                    'password_enc' => $this->encryptOptional($password),
                    'refresh_token_enc' => $this->crypto->encrypt($tokenToSave),
                    'scopes' => $scopes,
                    'status' => $status,
                    'last_error' => $lastError,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
            $created++;
            if ($status === 'pending_token') {
                $pending++;
            }
        }

        $message = '导入完成：新增 ' . $created . ' 个，更新 ' . $updated . ' 个';
        if ($failed > 0) {
            $message .= '，验证失败 ' . $failed . ' 个';
        }
        if ($pending > 0) {
            $message .= '，待更新 Token ' . $pending . ' 个';
        }
        if ($skipped) {
            $message .= '，跳过 ' . count($skipped) . ' 行（' . implode('；', array_slice($skipped, 0, 3)) . '）';
        }

        $this->database->log($_SESSION['username'] ?? null, 'import_accounts', $message);
        $this->view->flash($failed > 0 || $skipped ? 'error' : 'success', $message);
        return Response::redirect('/accounts');
    }

    public function edit(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $account = $this->findAccount($request->int('id'));
        if (!$account) {
            return Response::redirect('/accounts');
        }

        return $this->view->render('accounts/form.php', [
            'title' => '编辑邮箱',
            'account' => $account,
            'action' => '/accounts/update',
            'oauthRedirectUri' => $this->accountRedirectUri($account),
        ]);
    }

    public function update(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $account = $this->findAccount($request->int('id'));
        if (!$account) {
            return Response::redirect('/accounts');
        }

        $email = strtolower($request->input('email'));
        $clientId = $request->input('client_id');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $clientId === '') {
            $this->view->flash('error', '邮箱和 client_id 是必填项。');
            return Response::redirect('/accounts/edit?id=' . (int) $account['id']);
        }

        $params = [
            'id' => (int) $account['id'],
            'email' => $email,
            'display_name' => $request->input('display_name'),
            'tenant' => $request->input('tenant', 'common') ?: 'common',
            'client_id' => $clientId,
            'scopes' => $request->input('scopes', 'offline_access Mail.Read'),
            'oauth_redirect_uri' => $this->normalizeRedirectUri($request->input('oauth_redirect_uri')),
            'updated_at' => gmdate('c'),
        ];

        $clientSecret = $request->input('client_secret');
        $refreshToken = $request->input('refresh_token');
        $password = $request->input('account_password');
        $secretSql = '';

        if ($password !== '') {
            $secretSql .= ', password_enc = :password_enc';
            $params['password_enc'] = $this->crypto->encrypt($password);
        }

        if ($clientSecret !== '') {
            $secretSql .= ', client_secret_enc = :client_secret_enc';
            $params['client_secret_enc'] = $this->crypto->encrypt($clientSecret);
        }

        if ($refreshToken !== '') {
            $secretSql .= ', refresh_token_enc = :refresh_token_enc';
            $params['refresh_token_enc'] = $this->crypto->encrypt($refreshToken);
        }

        $this->database->execute(
            'UPDATE accounts
             SET email = :email, display_name = :display_name, tenant = :tenant, client_id = :client_id,
                 scopes = :scopes, oauth_redirect_uri = :oauth_redirect_uri, updated_at = :updated_at' . $secretSql . '
             WHERE id = :id',
            $params
        );

        $this->database->log($_SESSION['username'] ?? null, 'update_account', $params['email']);
        $this->view->flash('success', '邮箱账号已更新。');

        return Response::redirect('/accounts');
    }

    public function renew(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $account = $this->findAccount($request->int('id'));
        if (!$account) {
            return Response::redirect('/accounts');
        }

        return $this->view->render('accounts/renew.php', [
            'title' => '更新令牌',
            'account' => $account,
        ]);
    }

    public function updateToken(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $account = $this->findAccount($request->int('id'));
        if (!$account) {
            return Response::redirect('/accounts');
        }

        $clientId = $request->input('client_id');
        $refreshToken = $request->input('refresh_token');
        $tenant = $request->input('tenant', (string) $account['tenant']) ?: 'common';
        $scopes = $request->input('scopes', (string) ($account['scopes'] ?: 'offline_access Mail.Read')) ?: 'offline_access Mail.Read';

        if ($clientId === '' || $refreshToken === '') {
            $this->view->flash('error', '新的 Client ID 和 Refresh Token 是必填项。');
            return Response::redirect('/accounts/renew?id=' . (int) $account['id']);
        }

        $clientSecret = $request->input('client_secret');
        $existingSecret = null;
        if ($clientSecret === '' && !empty($account['client_secret_enc'])) {
            $existingSecret = $this->crypto->decrypt((string) $account['client_secret_enc']);
        }

        try {
            $tokenResult = $this->graph->exchangeRefreshToken([
                'tenant' => $tenant,
                'client_id' => $clientId,
                'client_secret' => $clientSecret !== '' ? $clientSecret : $existingSecret,
                'refresh_token' => $refreshToken,
                'scopes' => $scopes,
            ]);
        } catch (\Throwable $exception) {
            $this->database->execute(
                'UPDATE accounts SET status = :status, last_error = :error, last_checked_at = :checked, updated_at = :updated WHERE id = :id',
                [
                    'status' => 'error',
                    'error' => substr($exception->getMessage(), 0, 900),
                    'checked' => gmdate('c'),
                    'updated' => gmdate('c'),
                    'id' => (int) $account['id'],
                ]
            );
            $this->view->flash('error', '新 token 验证失败：' . $exception->getMessage());
            return Response::redirect('/accounts/renew?id=' . (int) $account['id']);
        }

        $tokenToSave = (string) ($tokenResult['refresh_token'] ?? $refreshToken);
        $params = [
            'id' => (int) $account['id'],
            'tenant' => $tenant,
            'client_id' => $clientId,
            'refresh_token_enc' => $this->crypto->encrypt($tokenToSave),
            'scopes' => $scopes,
            'status' => 'active',
            'checked' => gmdate('c'),
            'updated' => gmdate('c'),
        ];
        $extraSql = '';

        $password = $request->input('account_password');
        if ($password !== '') {
            $extraSql .= ', password_enc = :password_enc';
            $params['password_enc'] = $this->crypto->encrypt($password);
        }

        if ($clientSecret !== '') {
            $extraSql .= ', client_secret_enc = :client_secret_enc';
            $params['client_secret_enc'] = $this->crypto->encrypt($clientSecret);
        }

        $this->database->execute(
            'UPDATE accounts
             SET tenant = :tenant, client_id = :client_id, refresh_token_enc = :refresh_token_enc,
                 scopes = :scopes, status = :status, last_error = NULL, last_checked_at = :checked,
                 updated_at = :updated' . $extraSql . '
             WHERE id = :id',
            $params
        );

        $this->database->log($_SESSION['username'] ?? null, 'renew_account_token', (string) $account['email']);
        $this->view->flash('success', '新 Client ID / Refresh Token 已验证并更新。');
        return Response::redirect('/accounts');
    }

    public function oauthStart(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $account = $this->findAccount($request->int('id'));
        if (!$account) {
            return Response::redirect('/accounts');
        }

        if ((string) $account['client_id'] === '') {
            $this->view->flash('error', '这个账号还没有 Client ID，请先编辑账号或重新导入时填写注册应用 Client ID。');
            return Response::redirect('/accounts');
        }

        $state = bin2hex(random_bytes(24));
        $oauthDetails = $this->oauthAuthorizationDetails($account, $state);
        $redirectUri = $oauthDetails['redirect_uri'];
        $authTenant = $oauthDetails['tenant'];
        $returnUri = $this->appReturnUri('/accounts');
        $_SESSION['oauth_states'][$state] = [
            'account_id' => (int) $account['id'],
            'redirect_uri' => $redirectUri,
            'return_uri' => $returnUri,
            'auth_tenant' => $authTenant,
            'created_at' => time(),
        ];
        $this->database->execute('DELETE FROM oauth_states WHERE created_at < :cutoff', [
            'cutoff' => time() - 1800,
        ]);
        $this->database->execute(
            'INSERT INTO oauth_states (state, account_id, user_id, redirect_uri, return_uri, auth_tenant, created_at)
             VALUES (:state, :account_id, :user_id, :redirect_uri, :return_uri, :auth_tenant, :created_at)',
            [
                'state' => $state,
                'account_id' => (int) $account['id'],
                'user_id' => $this->auth->userId() ?: null,
                'redirect_uri' => $redirectUri,
                'return_uri' => $returnUri,
                'auth_tenant' => $authTenant,
                'created_at' => time(),
            ]
        );

        return Response::redirect($oauthDetails['url']);
    }

    public function oauthCheck(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $account = $this->findAccount($request->int('id'));
        if (!$account) {
            return Response::redirect('/accounts');
        }

        $oauthDetails = $this->oauthAuthorizationDetails($account, 'check-' . bin2hex(random_bytes(6)));
        $lines = [
            'OAuth check',
            'Account: ' . (string) $account['email'],
            'Saved tenant: ' . (string) ($account['tenant'] ?? ''),
            'Authorization tenant: ' . $oauthDetails['tenant'],
            'Authorization endpoint: ' . $oauthDetails['endpoint'],
            'Redirect URI sent: ' . $oauthDetails['redirect_uri'],
            '',
            'Full authorization URL:',
            $oauthDetails['url'],
        ];

        return new Response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function oauthDeviceStart(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $account = $this->findAccount($request->int('id'));
        if (!$account) {
            return Response::redirect('/accounts');
        }

        if ((string) $account['client_id'] === '') {
            $this->view->flash('error', '这个账号还没有 Client ID，请先编辑账号。');
            return Response::redirect('/accounts');
        }

        $tenant = $this->oauthTenantForAuthorization($account);
        $scopes = (string) (($account['scopes'] ?? '') ?: 'offline_access Mail.Read');

        try {
            $device = $this->graph->createDeviceCode([
                'tenant' => $tenant,
                'client_id' => (string) $account['client_id'],
                'scopes' => $scopes,
            ]);
        } catch (\Throwable $exception) {
            $this->view->flash('error', '创建设备码失败：' . $exception->getMessage());
            return Response::redirect('/accounts');
        }

        $deviceSession = bin2hex(random_bytes(18));
        $expiresIn = max(60, (int) ($device['expires_in'] ?? 900));
        $_SESSION['oauth_device_codes'][$deviceSession] = [
            'account_id' => (int) $account['id'],
            'user_id' => $this->auth->userId() ?: null,
            'tenant' => $tenant,
            'client_id' => (string) $account['client_id'],
            'scopes' => $scopes,
            'device_code' => (string) ($device['device_code'] ?? ''),
            'interval' => max(3, (int) ($device['interval'] ?? 5)),
            'expires_at' => time() + $expiresIn,
            'created_at' => time(),
        ];

        $passwordInfo = null;
        if (!empty($account['password_enc'])) {
            try {
                $passwordInfo = [
                    'value' => $this->crypto->decrypt((string) $account['password_enc']),
                    'error' => null,
                ];
            } catch (\Throwable) {
                $passwordInfo = [
                    'value' => '',
                    'error' => '密码解密失败',
                ];
            }
        }

        return $this->view->render('accounts/device.php', [
            'title' => '登录应用',
            'account' => $account,
            'passwordInfo' => $passwordInfo,
            'device' => $device,
            'deviceSession' => $deviceSession,
            'interval' => max(3, (int) ($device['interval'] ?? 5)),
            'expiresAt' => time() + $expiresIn,
        ]);
    }

    public function oauthDevicePoll(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $this->json(['status' => 'error', 'message' => '登录状态已失效，请重新登录后台。'], 401);
        }

        $deviceSession = $request->input('device_session');
        $state = $_SESSION['oauth_device_codes'][$deviceSession] ?? null;
        if (!is_array($state)) {
            return $this->json(['status' => 'error', 'message' => '设备码会话已失效，请重新点击登录应用。'], 410);
        }

        if ((int) ($state['expires_at'] ?? 0) < time()) {
            unset($_SESSION['oauth_device_codes'][$deviceSession]);
            return $this->json(['status' => 'error', 'message' => '设备码已过期，请重新点击登录应用。'], 410);
        }

        $account = $this->findAccount((int) ($state['account_id'] ?? 0));
        if (!$account) {
            unset($_SESSION['oauth_device_codes'][$deviceSession]);
            return $this->json(['status' => 'error', 'message' => '账号不存在，请返回账号列表。'], 404);
        }

        try {
            $tokenResult = $this->graph->exchangeDeviceCode([
                'tenant' => (string) $state['tenant'],
                'client_id' => (string) $state['client_id'],
                'device_code' => (string) $state['device_code'],
            ]);
        } catch (\Throwable $exception) {
            $this->database->execute(
                'UPDATE accounts SET status = :status, last_error = :error, last_checked_at = :checked, updated_at = :updated WHERE id = :id',
                [
                    'status' => 'error',
                    'error' => substr($exception->getMessage(), 0, 900),
                    'checked' => gmdate('c'),
                    'updated' => gmdate('c'),
                    'id' => (int) $account['id'],
                ]
            );
            unset($_SESSION['oauth_device_codes'][$deviceSession]);
            return $this->json(['status' => 'error', 'message' => $exception->getMessage()], 400);
        }

        if (!empty($tokenResult['pending'])) {
            $interval = (int) ($state['interval'] ?? 5);
            if (($tokenResult['error'] ?? '') === 'slow_down') {
                $interval += 5;
                $_SESSION['oauth_device_codes'][$deviceSession]['interval'] = $interval;
            }

            return $this->json([
                'status' => 'pending',
                'message' => '等待微软登录完成...',
                'interval' => $interval,
            ]);
        }

        if (empty($tokenResult['refresh_token'])) {
            return $this->json(['status' => 'error', 'message' => '授权成功但没有返回 refresh_token，请确认权限包含 offline_access。'], 400);
        }

        $this->database->execute(
            'UPDATE accounts
             SET tenant = :tenant, refresh_token_enc = :refresh_token_enc, status = :status, last_error = NULL,
                 last_checked_at = :checked, updated_at = :updated
             WHERE id = :id',
            [
                'tenant' => (string) $state['tenant'],
                'refresh_token_enc' => $this->crypto->encrypt((string) $tokenResult['refresh_token']),
                'status' => 'active',
                'checked' => gmdate('c'),
                'updated' => gmdate('c'),
                'id' => (int) $account['id'],
            ]
        );

        unset($_SESSION['oauth_device_codes'][$deviceSession]);
        $this->database->log($_SESSION['username'] ?? null, 'device_oauth_account_token', (string) $account['email']);

        return $this->json([
            'status' => 'success',
            'message' => '登录成功，refresh_token 已保存。',
            'redirect' => '/accounts',
        ]);
    }

    public function oauthCallback(Request $request): Response
    {
        $state = $request->input('state');
        $sessionState = $_SESSION['oauth_states'][$state] ?? null;
        $stateData = $this->findOAuthState($state);
        if (!$stateData && is_array($sessionState)) {
            $stateData = $sessionState;
        }
        $returnUri = $this->oauthReturnUri($stateData);
        $error = $request->input('error');
        if ($error !== '') {
            $description = $request->input('error_description', $error);
            $this->view->flash('error', '应用授权失败：' . $description);
            return Response::redirect($returnUri);
        }

        unset($_SESSION['oauth_states'][$state]);
        if (is_array($stateData)) {
            $this->database->execute('DELETE FROM oauth_states WHERE state = :state', ['state' => $state]);
        }
        if (!is_array($stateData) || empty($stateData['account_id'])) {
            $this->view->flash('error', '授权状态已过期，请重新点击“登录应用”。');
            return Response::redirect($this->auth->check() ? '/accounts' : '/login');
        }

        if ((int) ($stateData['created_at'] ?? 0) < time() - 900) {
            $this->view->flash('error', '授权等待时间过长，请重新点击“登录应用”。');
            return Response::redirect($returnUri);
        }

        $account = $this->findAccount((int) $stateData['account_id']);
        if (!$account) {
            return Response::redirect($returnUri);
        }

        $code = $request->input('code');
        if ($code === '') {
            $this->view->flash('error', '授权回调没有返回 code，请重新登录应用。');
            return Response::redirect($returnUri);
        }

        $clientSecret = null;
        if (!empty($account['client_secret_enc'])) {
            $clientSecret = $this->crypto->decrypt((string) $account['client_secret_enc']);
        }

        try {
            $authTenant = (string) ($stateData['auth_tenant'] ?? $this->oauthTenantForAuthorization($account));
            $tokenResult = $this->graph->exchangeAuthorizationCode([
                'tenant' => $authTenant,
                'client_id' => (string) $account['client_id'],
                'client_secret' => $clientSecret,
                'scopes' => (string) ($account['scopes'] ?: 'offline_access Mail.Read'),
            ], $code, (string) $stateData['redirect_uri']);
        } catch (\Throwable $exception) {
            $this->database->execute(
                'UPDATE accounts SET status = :status, last_error = :error, last_checked_at = :checked, updated_at = :updated WHERE id = :id',
                [
                    'status' => 'error',
                    'error' => substr($exception->getMessage(), 0, 900),
                    'checked' => gmdate('c'),
                    'updated' => gmdate('c'),
                    'id' => (int) $account['id'],
                ]
            );
            $this->view->flash('error', '授权回调换取 token 失败：' . $exception->getMessage());
            return Response::redirect($returnUri);
        }

        if (empty($tokenResult['refresh_token'])) {
            $this->database->execute(
                'UPDATE accounts SET status = :status, last_error = :error, last_checked_at = :checked, updated_at = :updated WHERE id = :id',
                [
                    'status' => 'error',
                    'error' => '授权成功但没有返回 refresh token，请确认 scopes 包含 offline_access。',
                    'checked' => gmdate('c'),
                    'updated' => gmdate('c'),
                    'id' => (int) $account['id'],
                ]
            );
            $this->view->flash('error', '授权成功但没有返回 refresh token，请确认应用权限包含 offline_access。');
            return Response::redirect($returnUri);
        }

        $this->database->execute(
            'UPDATE accounts
             SET tenant = :tenant, refresh_token_enc = :refresh_token_enc, status = :status, last_error = NULL,
                 last_checked_at = :checked, updated_at = :updated
             WHERE id = :id',
            [
                'tenant' => (string) ($stateData['auth_tenant'] ?? $this->oauthTenantForAuthorization($account)),
                'refresh_token_enc' => $this->crypto->encrypt((string) $tokenResult['refresh_token']),
                'status' => 'active',
                'checked' => gmdate('c'),
                'updated' => gmdate('c'),
                'id' => (int) $account['id'],
            ]
        );

        $this->database->log($this->oauthUserName($stateData), 'oauth_account_token', (string) $account['email']);
        $this->view->flash('success', $account['email'] . ' 已登录应用并保存 refresh token。');
        return Response::redirect($returnUri);
    }

    public function delete(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $account = $this->findAccount($request->int('id'));
        if ($account) {
            $this->database->execute('DELETE FROM accounts WHERE id = :id', ['id' => (int) $account['id']]);
            $this->database->log($_SESSION['username'] ?? null, 'delete_account', (string) $account['email']);
            $this->view->flash('success', '邮箱账号已删除。');
        }

        return Response::redirect('/accounts');
    }

    public function testDecrypt(Request $request): Response
    {
        if ($redirect = $this->requireAdmin()) {
            return $redirect;
        }

        $account = $this->findAccount($request->int('id'));
        if (!$account) {
            return Response::redirect('/accounts');
        }

        try {
            $this->crypto->decrypt((string) $account['refresh_token_enc']);
            $this->view->flash('success', 'refresh token 可正常解密。');
        } catch (\Throwable) {
            $this->view->flash('error', '解密失败，请确认 APP_KEY 没有变化。');
        }

        return Response::redirect('/accounts');
    }

    private function json(array $payload, int $status = 200): Response
    {
        return new Response(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status, [
            'Content-Type' => 'application/json; charset=utf-8',
        ]);
    }

    private function requireAdmin(): ?Response
    {
        if ($this->auth->isAdmin()) {
            return null;
        }

        $this->view->flash('error', '普通用户只能查看管理员分配的邮件。');
        return Response::redirect('/mail');
    }

    private function findAccount(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return $this->database->fetch('SELECT * FROM accounts WHERE id = :id', ['id' => $id]);
    }

    private function encryptOptional(string $value): ?string
    {
        return $value === '' ? null : $this->crypto->encrypt($value);
    }

    private function decryptOptional(string $value): string
    {
        return $value === '' ? '' : $this->crypto->decrypt($value);
    }

    private function requestValue(string $key): string
    {
        return trim((string) ($_POST[$key] ?? ''));
    }

    private function decodeVault(string $content, string $password): array
    {
        if (!str_starts_with($content, self::VAULT_MAGIC)) {
            throw new \RuntimeException('文件格式不正确。');
        }

        $encrypted = trim(substr($content, strlen(self::VAULT_MAGIC)));
        if ($encrypted === '') {
            throw new \RuntimeException('文件内容为空。');
        }

        $json = $this->decryptVaultContent($encrypted, $password);
        $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($payload) || ($payload['format'] ?? '') !== 'mail_app_vault' || (int) ($payload['version'] ?? 0) !== 1) {
            throw new \RuntimeException('加密包版本不兼容。');
        }

        if (!isset($payload['accounts']) || !is_array($payload['accounts'])) {
            throw new \RuntimeException('加密包里没有账号数据。');
        }

        return $payload;
    }

    private function encryptVaultContent(string $plainText, string $password): string
    {
        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $tag = '';
        $key = $this->vaultKey($password, $salt, self::VAULT_KDF_ITERATIONS);
        $cipherText = openssl_encrypt($plainText, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

        if ($cipherText === false) {
            throw new \RuntimeException('加密包加密失败。');
        }

        return base64_encode(json_encode([
            'format' => 'mail_app_vault_cipher',
            'version' => 1,
            'kdf' => 'pbkdf2-sha256',
            'iterations' => self::VAULT_KDF_ITERATIONS,
            'salt' => base64_encode($salt),
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'value' => base64_encode($cipherText),
        ], JSON_THROW_ON_ERROR));
    }

    private function decryptVaultContent(string $encrypted, string $password): string
    {
        $decoded = json_decode(base64_decode($encrypted, true) ?: '', true);
        if (!is_array($decoded) || ($decoded['format'] ?? '') !== 'mail_app_vault_cipher') {
            return $this->crypto->decrypt($encrypted);
        }

        $salt = base64_decode((string) ($decoded['salt'] ?? ''), true);
        $iv = base64_decode((string) ($decoded['iv'] ?? ''), true);
        $tag = base64_decode((string) ($decoded['tag'] ?? ''), true);
        $cipherText = base64_decode((string) ($decoded['value'] ?? ''), true);
        if ($salt === false || $iv === false || $tag === false || $cipherText === false) {
            throw new \RuntimeException('加密包内容格式不正确。');
        }

        $iterations = max(100000, (int) ($decoded['iterations'] ?? self::VAULT_KDF_ITERATIONS));
        $key = $this->vaultKey($password, $salt, $iterations);
        $plainText = openssl_decrypt($cipherText, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($plainText === false) {
            throw new \RuntimeException('加密包密码不正确，或文件已损坏。');
        }

        return $plainText;
    }

    private function vaultKey(string $password, string $salt, int $iterations): string
    {
        return hash_pbkdf2('sha256', $password, $salt, $iterations, 32, true);
    }

    private function importVaultAccounts(array $records): array
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $now = gmdate('c');

        foreach ($records as $record) {
            if (!is_array($record)) {
                $skipped++;
                continue;
            }

            $email = strtolower(trim((string) ($record['email'] ?? '')));
            $clientId = trim((string) ($record['client_id'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $clientId === '') {
                $skipped++;
                continue;
            }

            $refreshToken = (string) ($record['refresh_token'] ?? '');
            $params = [
                'email' => $email,
                'display_name' => (string) ($record['display_name'] ?? ''),
                'tenant' => trim((string) ($record['tenant'] ?? 'consumers')) ?: 'consumers',
                'client_id' => $clientId,
                'password_enc' => $this->encryptOptional((string) ($record['password'] ?? '')),
                'client_secret_enc' => $this->encryptOptional((string) ($record['client_secret'] ?? '')),
                'refresh_token_enc' => $this->crypto->encrypt($refreshToken),
                'scopes' => (string) (($record['scopes'] ?? '') ?: 'offline_access Mail.Read'),
                'oauth_redirect_uri' => $this->normalizeRedirectUri((string) ($record['oauth_redirect_uri'] ?? '')),
                'status' => $refreshToken === '' ? 'pending_token' : 'active',
                'updated_at' => $now,
            ];

            $existing = $this->database->fetch('SELECT id FROM accounts WHERE email = :email LIMIT 1', [
                'email' => $email,
            ]);

            if ($existing) {
                $params['id'] = (int) $existing['id'];
                $this->database->execute(
                    'UPDATE accounts
                     SET email = :email, display_name = :display_name, tenant = :tenant, client_id = :client_id,
                         password_enc = :password_enc, client_secret_enc = :client_secret_enc,
                         refresh_token_enc = :refresh_token_enc, scopes = :scopes, oauth_redirect_uri = :oauth_redirect_uri,
                         status = :status, last_error = NULL, updated_at = :updated_at
                     WHERE id = :id',
                    $params
                );
                $updated++;
                continue;
            }

            $params['created_at'] = $now;
            $this->database->execute(
                'INSERT INTO accounts
                 (email, display_name, tenant, client_id, password_enc, client_secret_enc, refresh_token_enc,
                  scopes, oauth_redirect_uri, status, last_error, created_at, updated_at)
                 VALUES
                 (:email, :display_name, :tenant, :client_id, :password_enc, :client_secret_enc, :refresh_token_enc,
                  :scopes, :oauth_redirect_uri, :status, NULL, :created_at, :updated_at)',
                $params
            );
            $created++;
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    private function normalizeRedirectUri(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_URL) ? $value : null;
    }

    private function accountRedirectUri(array $account): string
    {
        $saved = trim((string) ($account['oauth_redirect_uri'] ?? ''));
        return $saved !== '' ? $saved : $this->oauthRedirectUri();
    }

    private function oauthTenantForAuthorization(array $account): string
    {
        $tenant = strtolower(trim((string) ($account['tenant'] ?? '')));
        if ($tenant === '' || in_array($tenant, ['live', 'live.com', 'outlook', 'hotmail'], true)) {
            return 'consumers';
        }

        return $tenant;
    }

    private function oauthAuthorizationDetails(array $account, string $state): array
    {
        $redirectUri = $this->accountRedirectUri($account);
        $authTenant = $this->oauthTenantForAuthorization($account);
        $url = $this->graph->authorizationUrl([
            'tenant' => $authTenant,
            'client_id' => (string) ($account['client_id'] ?? ''),
            'scopes' => (string) (($account['scopes'] ?? '') ?: 'offline_access Mail.Read'),
            'email' => (string) ($account['email'] ?? ''),
        ], $redirectUri, $state);

        $parts = parse_url($url) ?: [];
        $endpoint = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . ($parts['path'] ?? '');

        return [
            'tenant' => $authTenant,
            'redirect_uri' => $redirectUri,
            'url' => $url,
            'endpoint' => $endpoint,
            'host' => $parts['host'] ?? '',
        ];
    }

    private function findOAuthState(string $state): ?array
    {
        if ($state === '') {
            return null;
        }

        return $this->database->fetch('SELECT * FROM oauth_states WHERE state = :state LIMIT 1', [
            'state' => $state,
        ]);
    }

    private function oauthReturnUri(?array $stateData): string
    {
        if (is_array($stateData) && !empty($stateData['return_uri'])) {
            return (string) $stateData['return_uri'];
        }

        return $this->auth->check() ? '/accounts' : '/login';
    }

    private function oauthUserName(array $stateData): ?string
    {
        if (!empty($_SESSION['username'])) {
            return (string) $_SESSION['username'];
        }

        $userId = (int) ($stateData['user_id'] ?? 0);
        if ($userId <= 0) {
            return null;
        }

        $user = $this->database->fetch('SELECT username FROM users WHERE id = :id LIMIT 1', [
            'id' => $userId,
        ]);

        return $user ? (string) $user['username'] : null;
    }

    private function appReturnUri(string $path): string
    {
        return $this->requestOrigin() . '/' . ltrim($path, '/');
    }

    private function parseImportLine(string $line, string $defaultClientId): ?array
    {
        $parts = array_map('trim', explode('----', $line, 4));
        if (count($parts) === 4) {
            [$email, $password, $clientId, $refreshToken] = $parts;
        } elseif (count($parts) === 3) {
            [$email, $clientId, $refreshToken] = $parts;
            $password = '';
        } elseif (count($parts) === 2) {
            [$email, $password] = $parts;
            $clientId = $defaultClientId;
            $refreshToken = '';
        } else {
            return null;
        }

        $email = strtolower($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $clientId === '') {
            return null;
        }

        return [$email, $password, $clientId, $refreshToken];
    }

    private function oauthRedirectUri(): string
    {
        [$scheme, $host] = $this->requestSchemeAndHost();
        return $scheme . '://' . $host . '/accounts/oauth/callback';
    }

    private function requestOrigin(): string
    {
        [$scheme, $host] = $this->requestSchemeAndHost();
        return $scheme . '://' . $host;
    }

    private function requestSchemeAndHost(): array
    {
        $forwardedProto = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]);
        $scheme = $forwardedProto !== ''
            ? strtolower($forwardedProto)
            : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http');

        $forwardedHost = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? ''))[0]);
        $host = $forwardedHost !== '' ? $forwardedHost : ($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8080');
        return [$scheme, $host];
    }
}
