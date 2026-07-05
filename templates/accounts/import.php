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
      <h2 class="panel-title">导入加密包</h2>
      <div class="panel-subtitle">选择由本后台导出的 .mailvault 文件，可直接恢复邮箱、密码、Client ID、Client Secret 和 refresh token。</div>
    </div>
  </div>
  <div class="panel-body">
    <form class="form" method="post" action="/accounts/import-vault" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <div class="field">
        <label for="vault_file">Mail App 加密包</label>
        <input id="vault_file" name="vault_file" type="file" accept=".mailvault,application/octet-stream" required>
        <small>文件整体加密，导入时填写导出时设置的同一个密码即可解析。</small>
      </div>
      <div class="field">
        <label for="vault_password">加密包密码</label>
        <input id="vault_password" name="vault_password" type="password" autocomplete="new-password" required>
        <small class="vault-password-hint">填写导出这个文件时设置的密码，不需要和 APP_KEY 一致。</small>
      </div>
      <div class="toolbar">
        <button class="btn btn-primary" type="submit">
          <?= icon('import') ?>
          导入加密包
        </button>
      </div>
    </form>
  </div>
</section>

<section class="panel panel-elevated">
  <div class="panel-header">
    <div>
      <h2 class="panel-title">批量导入邮箱</h2>
      <div class="panel-subtitle">支持：邮箱----密码，或 邮箱----密码----client_id----refresh_token。重复邮箱会更新原记录。</div>
    </div>
  </div>
  <div class="panel-body">
    <form class="form" method="post" action="/accounts/import">
      <?= csrf_field() ?>
      <div class="grid-2">
        <div class="field">
          <label for="tenant">Tenant / Token Endpoint</label>
          <input id="tenant" name="tenant" value="consumers">
          <small>个人 Outlook / Hotmail 账号建议用 consumers；工作或学校账号可用 organizations 或具体 tenant id。</small>
        </div>
        <div class="field">
          <label for="default_client_id">注册应用 Client ID</label>
          <input id="default_client_id" name="default_client_id" placeholder="只有邮箱----密码时会使用这个 ID">
          <small>先把网页号导入为待更新 Token；后面点每行“登录应用”自动保存 refresh token。</small>
        </div>
      </div>
      <div class="field">
        <label for="scopes">Scopes</label>
        <input id="scopes" name="scopes" value="offline_access Mail.Read">
      </div>
      <div class="import-format-box">
        <strong>可粘贴格式</strong>
        <span>网页号：email@outlook.com----password</span>
        <span>ID号：email@outlook.com----password----client-id----refresh-token</span>
        <span>兼容：email@outlook.com----client-id----refresh-token</span>
      </div>
      <div class="field">
        <label for="accounts_text">账号内容</label>
        <textarea id="accounts_text" name="accounts_text" class="import-textarea" placeholder="email@outlook.com----password" required></textarea>
      </div>
      <label class="check-row">
        <input type="checkbox" name="verify" value="1">
        <span>导入时验证已有 refresh token，并保存接口返回的新 token；只有邮箱密码的行会跳过验证</span>
      </label>
      <div class="toolbar">
        <button class="btn btn-primary" type="submit">
          <?= icon('import') ?>
          开始导入
        </button>
        <a class="btn btn-secondary" href="/accounts">取消</a>
      </div>
    </form>
  </div>
</section>
<?php
$content = ob_get_clean();
require dirname(__DIR__) . '/layout.php';
