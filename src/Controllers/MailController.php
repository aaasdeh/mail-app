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

final class MailController
{
    public function __construct(
        private Auth $auth,
        private Database $database,
        private View $view,
        private CryptoService $crypto,
        private GraphClient $graph
    ) {
    }

    public function index(Request $request): Response
    {
        if (empty($_SESSION['user_id'])) {
            return Response::redirect('/login');
        }

        $accounts = $this->accessibleAccounts();
        $requestedId = $request->int('account_id');
        $selectedId = $requestedId > 0 ? $requestedId : (isset($accounts[0]) ? (int) $accounts[0]['id'] : 0);
        $query = $request->input('q');
        $messages = [];
        $error = null;

        $account = $selectedId > 0 ? $this->findAccessibleAccount($selectedId) : null;
        if (!$account && isset($accounts[0])) {
            $selectedId = (int) $accounts[0]['id'];
            $account = $this->findAccessibleAccount($selectedId);
        }

        if ($account) {
            try {
                $messages = $this->graph->listMessages($this->accountCredentials($account), $query);
                $this->markAccountOk((int) $account['id']);
            } catch (\Throwable $exception) {
                $error = $exception->getMessage();
                $this->markAccountError((int) $account['id'], $error);
            }
        }

        return $this->view->render('mail/index.php', [
            'title' => '邮件',
            'accounts' => $accounts,
            'account' => $account,
            'selectedId' => $selectedId,
            'messages' => $messages,
            'query' => $query,
            'error' => $error,
        ]);
    }

    public function view(Request $request): Response
    {
        $account = $this->findAccessibleAccount($request->int('account_id'));

        if (!$account) {
            return Response::redirect('/mail');
        }

        try {
            $message = $this->graph->getMessage($this->accountCredentials($account), $request->input('message_id'));
            $this->markAccountOk((int) $account['id']);
            $error = null;
        } catch (\Throwable $exception) {
            $message = null;
            $error = $exception->getMessage();
            $this->markAccountError((int) $account['id'], $error);
        }

        return $this->view->render('mail/view.php', [
            'title' => $message['subject'] ?? '邮件详情',
            'account' => $account,
            'message' => $message,
            'error' => $error,
        ]);
    }

    public function attachment(Request $request): Response
    {
        $account = $this->findAccessibleAccount($request->int('account_id'));

        if (!$account) {
            return Response::redirect('/mail');
        }

        $attachment = $this->graph->getAttachment(
            $this->accountCredentials($account),
            $request->input('message_id'),
            $request->input('attachment_id')
        );

        if (empty($attachment['contentBytes'])) {
            return $this->view->render('error.php', [
                'title' => '附件无法下载',
                'message' => '这个附件没有可下载内容，可能是在线附件或超大附件。',
            ], 422);
        }

        $bytes = base64_decode((string) $attachment['contentBytes'], true);
        if ($bytes === false) {
            return $this->view->render('error.php', [
                'title' => '附件无法下载',
                'message' => '附件内容格式无法解析。',
            ], 422);
        }

        $name = (string) ($attachment['name'] ?? 'attachment');
        $asciiName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?: 'attachment';

        return new Response($bytes, 200, [
            'Content-Type' => (string) ($attachment['contentType'] ?? 'application/octet-stream'),
            'Content-Length' => (string) strlen($bytes),
            'Content-Disposition' => 'attachment; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($name),
        ]);
    }

    private function accessibleAccounts(): array
    {
        if ($this->auth->isAdmin()) {
            return $this->database->fetchAll('SELECT * FROM accounts ORDER BY email ASC');
        }

        return $this->database->fetchAll(
            'SELECT a.*
             FROM accounts a
             INNER JOIN user_accounts ua ON ua.account_id = a.id
             WHERE ua.user_id = :user_id
             ORDER BY a.email ASC',
            ['user_id' => $this->auth->userId()]
        );
    }

    private function findAccessibleAccount(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        if ($this->auth->isAdmin()) {
            return $this->database->fetch('SELECT * FROM accounts WHERE id = :id', ['id' => $id]);
        }

        return $this->database->fetch(
            'SELECT a.*
             FROM accounts a
             INNER JOIN user_accounts ua ON ua.account_id = a.id
             WHERE a.id = :id AND ua.user_id = :user_id
             LIMIT 1',
            [
                'id' => $id,
                'user_id' => $this->auth->userId(),
            ]
        );
    }

    private function accountCredentials(array $account): array
    {
        $refreshToken = $this->crypto->decrypt((string) $account['refresh_token_enc']);
        if ($refreshToken === '') {
            throw new \RuntimeException('这个账号还没有 refresh token，请先在账号列表点击“更新Token”。');
        }

        return [
            'tenant' => (string) $account['tenant'],
            'client_id' => (string) $account['client_id'],
            'client_secret' => $account['client_secret_enc'] ? $this->crypto->decrypt((string) $account['client_secret_enc']) : null,
            'refresh_token' => $refreshToken,
            'scopes' => (string) ($account['scopes'] ?: 'offline_access Mail.Read'),
            'refresh_token_updated' => function (string $refreshToken) use ($account): void {
                $this->database->execute(
                    'UPDATE accounts SET refresh_token_enc = :refresh_token_enc, updated_at = :updated WHERE id = :id',
                    [
                        'refresh_token_enc' => $this->crypto->encrypt($refreshToken),
                        'updated' => gmdate('c'),
                        'id' => (int) $account['id'],
                    ]
                );
            },
        ];
    }

    private function markAccountOk(int $id): void
    {
        $this->database->execute(
            'UPDATE accounts SET status = :status, last_error = NULL, last_checked_at = :checked, updated_at = :updated WHERE id = :id',
            [
                'status' => 'active',
                'checked' => gmdate('c'),
                'updated' => gmdate('c'),
                'id' => $id,
            ]
        );
    }

    private function markAccountError(int $id, string $error): void
    {
        $this->database->execute(
            'UPDATE accounts SET status = :status, last_error = :error, last_checked_at = :checked, updated_at = :updated WHERE id = :id',
            [
                'status' => 'error',
                'error' => substr($error, 0, 900),
                'checked' => gmdate('c'),
                'updated' => gmdate('c'),
                'id' => $id,
            ]
        );
    }
}
