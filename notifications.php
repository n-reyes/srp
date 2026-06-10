<?php
$pageTitle = 'Notifications';
require_once __DIR__ . '/includes/header.php';

$uid = srp_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    srp_csrf_check();
    if (isset($_POST['mark_all'])) {
        $stmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?');
        $stmt->bind_param('i', $uid);
        $stmt->execute();
        srp_flash('All notifications marked as read.');
        srp_redirect('/notifications.php');
    }
    if (isset($_POST['mark_one'])) {
        $nid = (int) $_POST['mark_one'];
        $stmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
        $stmt->bind_param('ii', $nid, $uid);
        $stmt->execute();
        srp_redirect('/notifications.php');
    }
}

$res = $conn->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100');
$res->bind_param('i', $uid);
$res->execute();
$rows = $res->get_result();
?>
<div class="srp-card">
  <div class="srp-card-h">
    <h3><i data-lucide="bell" style="width:18px;height:18px;vertical-align:-3px"></i> Notifications</h3>
    <form method="post">
      <?= srp_csrf_field() ?>
      <button type="submit" name="mark_all" value="1" class="btn btn-sm btn-outline-secondary">
        <i data-lucide="check-check" style="width:14px;height:14px;vertical-align:-2px"></i> Mark all read
      </button>
    </form>
  </div>

  <?php if ($rows->num_rows === 0): ?>
    <div class="empty-state">
      <i data-lucide="bell-off"></i>
      <div class="empty-state-title">No notifications</div>
      <p>You'll see updates here as requests progress through the workflow.</p>
    </div>
  <?php else: ?>
    <div class="list-group">
      <?php while ($n = $rows->fetch_assoc()): ?>
        <div class="list-group-item d-flex align-items-start gap-3 <?= $n['is_read'] ? '' : 'bg-light' ?>">
          <div class="srp-stat-icon" style="position:static;width:36px;height:36px;flex-shrink:0">
            <i data-lucide="<?= $n['type'] === 'success' ? 'check-circle' : ($n['type'] === 'warning' ? 'alert-triangle' : ($n['type'] === 'danger' ? 'x-circle' : 'info')) ?>"></i>
          </div>
          <div class="flex-grow-1">
            <div class="d-flex justify-content-between">
              <strong><?= h($n['title']) ?></strong>
              <small class="text-muted"><?= h(date('M d, Y h:i A', strtotime($n['created_at']))) ?></small>
            </div>
            <div class="text-muted small"><?= nl2br(h($n['message'])) ?></div>
            <?php if ($n['link']): ?>
              <a href="<?= h($n['link']) ?>" class="small">Open →</a>
            <?php endif; ?>
            <?php if ($n['email_status']): ?>
              <span class="badge bg-light text-dark border ms-2 small">Email: <?= h($n['email_status']) ?></span>
            <?php endif; ?>
          </div>
          <?php if (!$n['is_read']): ?>
            <form method="post" class="m-0">
              <?= srp_csrf_field() ?>
              <button name="mark_one" value="<?= (int) $n['id'] ?>" class="btn btn-sm btn-light" title="Mark read">
                <i data-lucide="check" style="width:14px;height:14px"></i>
              </button>
            </form>
          <?php endif; ?>
        </div>
      <?php endwhile; ?>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
