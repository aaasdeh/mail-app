<?php
$isEdit = is_array($account);
$passwordMask = $isEdit && !empty($account['password_enc']) ? '•••••••• 已加密保存' : '';
$clientSecretMask = $isEdit && !empty($account['client_secret_enc']) ? '•••••••• 已加密保存' : '';
$refreshTokenMask = $isEdit && !empty($account['refresh_token_enc']) && ($account['status'] ?? '') !== 'pending_token' ? '•••••••• 已加密保存' : '';
ob_start();
?>
<a class="btn btn-secondary" href="/accounts">
  <?= icon('arrow-left') ?>
  返回
</a>
<?php $topbar = ob_get_clean(); ?>

<?php ob_start(); ?>
<section class="panel">
  <div class="panel-header">
    <h2 class="panel-title"><?= $isEdit ? '编辑邮箱账号' : '添加邮箱账号' ?></h2>
  </div>
  <div class="panel-body">
    <form class="form" method="post" action="<?= e($action) ?>">
      <?= csrf_field() ?>
      <?php if ($isEdit): ?>
        <input type="hidden" name="id" value="<?= (int) $account['id'] ?>">
      <?php endif; ?>
      <div class="grid-2">
        <div class="field">
          <label for="email">邮箱地址</label>
          <input id="email" name="email" type="email" value="<?= e($account['email'] ?? '') ?>" required>
        </div>
        <div class="field">
          <label for="display_name">显示名称</label>
          <input id="display_name" name="display_name" value="<?= e($account['display_name'] ?? '') ?>">
        </div>
      </div>
      <div class="field">
        <label for="account_password">邮箱密码</label>
        <input id="account_password" name="account_password" type="password" autocomplete="new-password" placeholder="<?= e($passwordMask) ?>">
        <small><?= $isEdit ? '留空表示保持原值；仅加密保存，Graph 读取邮件不会使用密码。' : '可选。批量导入格式里的密码会保存到这里。' ?></small>
      </div>
      <div class="grid-2">
        <div class="field">
          <label for="tenant">Tenant</label>
          <input id="tenant" name="tenant" value="<?= e($account['tenant'] ?? 'consumers') ?>">
          <small>个人 Outlook / Hotmail 账号建议用 consumers；工作或学校账号可用 organizations 或具体 tenant id。</small>
        </div>
        <div class="field">
          <label for="scopes">Scopes</label>
          <input id="scopes" name="scopes" value="<?= e($account['scopes'] ?? 'offline_access Mail.Read') ?>">
        </div>
      </div>
      <div class="field">
        <label for="client_id">Client ID</label>
        <input id="client_id" name="client_id" value="<?= e($account['client_id'] ?? '') ?>" required>
      </div>
      <div class="field">
        <label for="oauth_redirect_uri">OAuth 回调地址</label>
        <input id="oauth_redirect_uri" name="oauth_redirect_uri" value="<?= e($account['oauth_redirect_uri'] ?? $oauthRedirectUri ?? '') ?>" placeholder="<?= e($oauthRedirectUri ?? '') ?>">
        <small>需要和微软注册应用里的 Redirect URI 完全一致。默认本机地址：<?= e($oauthRedirectUri ?? '') ?></small>
      </div>
      <div class="field">
        <label for="client_secret">Client Secret</label>
        <input id="client_secret" name="client_secret" type="password" autocomplete="new-password" placeholder="<?= e($clientSecretMask) ?>">
        <?php if ($isEdit): ?><small>留空表示保持原值。</small><?php endif; ?>
      </div>
      <div class="field">
        <label for="refresh_token">Refresh Token</label>
        <textarea id="refresh_token" name="refresh_token" placeholder="<?= e($refreshTokenMask) ?>" <?= $isEdit ? '' : 'required' ?>></textarea>
        <?php if ($isEdit): ?><small>留空表示保持原值。</small><?php endif; ?>
      </div>
      <div class="toolbar">
        <button class="btn btn-primary" type="submit">
          <?= icon('save') ?>
          保存
        </button>
        <a class="btn btn-secondary" href="/accounts">取消</a>
      </div>
    </form>
  </div>
</section>
<?php
$content = ob_get_clean();
require dirname(__DIR__) . '/layout.php';
