<?php ob_start(); ?>
<a class="btn btn-secondary" href="/mail?account_id=<?= (int) $account['id'] ?>">
  <?= icon('arrow-left') ?>
  返回邮件列表
</a>
<?php $topbar = ob_get_clean(); ?>

<?php ob_start(); ?>
<section class="panel mail-view-panel">
  <?php if ($error): ?>
    <div class="panel-body mail-view-body">
      <div class="alert alert-error"><?= e($error) ?></div>
    </div>
  <?php elseif ($message): ?>
    <div class="panel-header">
      <div>
        <h2 class="panel-title"><?= e($message['subject'] ?: '(无主题)') ?></h2>
        <div class="meta">
          来自：<?= e($message['from']['emailAddress']['name'] ?? $message['from']['emailAddress']['address'] ?? '') ?>
          &nbsp; · &nbsp;
          <?= e(format_date($message['receivedDateTime'] ?? '')) ?>
        </div>
      </div>
    </div>
    <div class="panel-body">
      <div class="meta">
        收件人：<?= e(join_recipients($message['toRecipients'] ?? [])) ?>
        <?php if (!empty($message['ccRecipients'])): ?>
          <br>抄送：<?= e(join_recipients($message['ccRecipients'])) ?>
        <?php endif; ?>
      </div>
      <hr>
      <article class="mail-body">
        <?= clean_mail_html($message['body']['content'] ?? '') ?>
      </article>
      <?php if (!empty($message['attachments'])): ?>
        <hr>
        <h3 class="panel-title">附件</h3>
        <ul>
          <?php foreach ($message['attachments'] as $attachment): ?>
            <li>
              <a href="/mail/attachment?account_id=<?= (int) $account['id'] ?>&message_id=<?= urlencode($message['id']) ?>&attachment_id=<?= urlencode($attachment['id']) ?>"><?= e($attachment['name'] ?? 'attachment') ?></a>
              <span class="meta"><?= e(format_size((int) ($attachment['size'] ?? 0))) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="empty">邮件不存在。</div>
  <?php endif; ?>
</section>
<?php
$content = ob_get_clean();
require dirname(__DIR__) . '/layout.php';
