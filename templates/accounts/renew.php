<?php ob_start(); ?>
<a class="btn btn-secondary" href="/accounts">
  <?= icon('arrow-left') ?>
  返回
</a>
<?php $topbar = ob_get_clean(); ?>

<?php ob_start(); ?>
<section class="panel panel-elevated">
  <div class="panel-header">
    <div>
      <h2 class="panel-title">更新 Token</h2>
      <div class="panel-subtitle"><?= e($account['email']) ?> 的 Client ID / Refresh Token 过期后在这里替换。</div>
    </div>
  </div>
  <div class="panel-body">
    <form class="form" method="post" action="/accounts/renew">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int) $account['id'] ?>">
      <div class="grid-2">
        <div class="field">
          <label for="email">邮箱</label>
          <input id="email" value="<?= e($account['email']) ?>" disabled>
        </div>
        <div class="field">
          <label for="account_password">新邮箱密码</label>
          <input id="account_password" name="account_password" type="password" autocomplete="new-password">
          <small>可选；留空表示保持原值。</small>
        </div>
      </div>
      <div class="grid-2">
        <div class="field">
          <label for="tenant">Tenant / Token Endpoint</label>
          <input id="tenant" name="tenant" value="<?= e($account['tenant'] ?: 'live') ?>">
          <small>M.C 开头 refresh_token 通常用 live；标准 Graph OAuth 可用 common 或 consumers。</small>
        </div>
        <div class="field">
          <label for="scopes">Scopes</label>
          <input id="scopes" name="scopes" value="<?= e($account['scopes'] ?: 'offline_access Mail.Read') ?>">
        </div>
      </div>
      <div class="field">
        <label for="client_id">新 Client ID</label>
        <input id="client_id" name="client_id" value="<?= e($account['client_id']) ?>" required>
      </div>
      <div class="field">
        <label for="client_secret">新 Client Secret</label>
        <input id="client_secret" name="client_secret" type="password" autocomplete="new-password">
        <small>可选；留空表示保持原值。</small>
      </div>
      <div class="field">
        <label for="refresh_token">新 Refresh Token</label>
        <textarea id="refresh_token" name="refresh_token" required></textarea>
        <small>提交后会先换取 access token；如果接口返回新的 refresh token，会保存返回值。</small>
      </div>
      <div class="toolbar">
        <button class="btn btn-primary" type="submit">
          <?= icon('sync') ?>
          验证并更新
        </button>
        <a class="btn btn-secondary" href="/accounts">取消</a>
      </div>
    </form>
  </div>
</section>
<?php
$content = ob_get_clean();
require dirname(__DIR__) . '/layout.php';
