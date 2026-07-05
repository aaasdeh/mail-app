<?php
$verificationUri = (string) ($device['verification_uri'] ?? 'https://microsoft.com/devicelogin');
$verificationUriComplete = (string) ($device['verification_uri_complete'] ?? $verificationUri);
$userCode = (string) ($device['user_code'] ?? '');
$loginLink = $verificationUriComplete !== $verificationUri ? $verificationUriComplete : $verificationUri . '?otc=' . rawurlencode($userCode);
$message = (string) ($device['message'] ?? '');
$secondsLeft = max(0, (int) $expiresAt - time());
ob_start();
?>
<a class="btn btn-secondary" href="/accounts">
  <?= icon('arrow-left') ?>
  返回
</a>
<?php $topbar = ob_get_clean(); ?>

<?php ob_start(); ?>
<section class="panel device-auth-panel" data-device-auth data-device-session="<?= e($deviceSession) ?>" data-interval="<?= (int) $interval ?>" data-csrf="<?= e(csrf_token()) ?>">
  <div class="panel-header">
    <div>
      <h2 class="panel-title">设备码登录</h2>
      <div class="panel-subtitle"><?= e($account['email'] ?? '') ?></div>
    </div>
    <span class="badge badge-muted">No Redirect URI</span>
  </div>
  <div class="panel-body device-auth-body">
    <div class="device-code-card">
      <span class="device-code-label">Microsoft 用户代码</span>
      <strong class="device-code" data-device-code><?= e($userCode) ?></strong>
      <div class="toolbar">
        <a class="btn btn-primary" href="<?= e($loginLink) ?>" target="_blank" rel="noopener">
          <?= icon('external') ?>
          打开 Microsoft 登录
        </a>
        <button class="btn btn-secondary" type="button" data-copy-login-link data-login-link="<?= e($loginLink) ?>">
          <?= icon('link') ?>
          复制登录链接
        </button>
        <button class="btn btn-secondary" type="button" data-copy-device-code>
          <?= icon('copy') ?>
          复制代码
        </button>
      </div>
    </div>

    <?php if (!empty($passwordInfo)): ?>
      <div class="device-account-card">
        <div class="device-account-header">
          <span class="badge badge-muted">导入账号</span>
          <strong><?= e($account['email'] ?? '') ?></strong>
        </div>
        <div class="account-password-row" data-copy-row>
          <span class="account-password-label">邮箱密码</span>
          <?php if (!empty($passwordInfo['error'])): ?>
            <span class="account-password-value muted"><?= e($passwordInfo['error']) ?></span>
          <?php else: ?>
            <code class="account-password-value" data-copy-text><?= e($passwordInfo['value']) ?></code>
            <button class="copy-mini-btn" type="button" data-copy-trigger>复制</button>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="device-auth-steps">
      <div class="device-step">
        <span>1</span>
        <p>打开微软登录页：<?= e($verificationUri) ?></p>
      </div>
      <div class="device-step">
        <span>2</span>
        <p>输入上面的用户代码，并登录这个邮箱账号。</p>
      </div>
      <div class="device-step">
        <span>3</span>
        <p>登录完成后保持本页打开，系统会自动保存 refresh_token。</p>
      </div>
    </div>

    <?php if ($message !== ''): ?>
      <div class="device-message"><?= e($message) ?></div>
    <?php endif; ?>

    <div class="device-poll-status" data-device-status>
      正在等待微软授权完成，设备码约 <?= (int) ceil($secondsLeft / 60) ?> 分钟内有效。
    </div>
  </div>
</section>

<script>
(() => {
  const panel = document.querySelector('[data-device-auth]');
  if (!panel) return;

  const statusEl = panel.querySelector('[data-device-status]');
  const copyButton = panel.querySelector('[data-copy-device-code]');
  const copyLinkButton = panel.querySelector('[data-copy-login-link]');
  const codeEl = panel.querySelector('[data-device-code]');
  const sessionId = panel.dataset.deviceSession || '';
  const csrf = panel.dataset.csrf || '';
  let interval = Math.max(3, Number(panel.dataset.interval || 5));
  let done = false;

  const setStatus = (message, state = 'waiting') => {
    statusEl.textContent = message;
    statusEl.dataset.state = state;
  };

  const flashCopied = (button) => {
    const oldText = button.textContent;
    button.textContent = '已复制';
    window.setTimeout(() => {
      button.textContent = oldText;
    }, 1200);
  };

  copyButton?.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(codeEl.textContent.trim());
      flashCopied(copyButton);
      setStatus('用户代码已复制，完成微软登录后这里会自动更新。');
    } catch (error) {
      setStatus('复制失败，可以手动选中代码复制。');
    }
  });

  copyLinkButton?.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(copyLinkButton.dataset.loginLink || '');
      flashCopied(copyLinkButton);
      setStatus('登录链接已复制，打开后按页面提示完成授权。');
    } catch (error) {
      setStatus('复制登录链接失败，可以手动复制页面上的 Microsoft 登录地址。');
    }
  });

  const poll = async () => {
    if (done) return;

    const body = new URLSearchParams();
    body.set('_csrf', csrf);
    body.set('device_session', sessionId);

    try {
      const response = await fetch('/accounts/oauth/device/poll', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: body.toString(),
      });
      const data = await response.json();

      if (data.status === 'success') {
        done = true;
        setStatus(data.message || '登录成功，正在返回账号列表。', 'success');
        window.setTimeout(() => {
          window.location.href = data.redirect || '/accounts';
        }, 900);
        return;
      }

      if (data.status === 'pending') {
        interval = Math.max(3, Number(data.interval || interval));
        setStatus(data.message || '等待微软登录完成...');
        window.setTimeout(poll, interval * 1000);
        return;
      }

      done = true;
      setStatus(data.message || '授权失败，请返回账号列表后重新开始。', 'error');
    } catch (error) {
      setStatus('暂时无法确认授权状态，稍后自动重试。');
      window.setTimeout(poll, interval * 1000);
    }
  };

  window.setTimeout(poll, interval * 1000);
})();
</script>
<?php
$content = ob_get_clean();
require dirname(__DIR__) . '/layout.php';
