<?php
/**
 * Aarya IMS — My profile & change password (all roles)
 */
require_once __DIR__ . '/includes/auth.php';
require_login(['admin', 'staff', 'student']);

$msg = null; $type = 'info';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $cur  = (string)($_POST['current'] ?? '');
    $new  = (string)($_POST['new'] ?? '');
    $conf = (string)($_POST['confirm'] ?? '');

    $row = db()->prepare('SELECT password FROM users WHERE id = ?');
    $row->execute([current_user()['id']]);
    if (!password_verify($cur, $row->fetchColumn())) {
        $msg = 'Current password is incorrect.'; $type = 'danger';
    } elseif (strlen($new) < 6) {
        $msg = 'New password must be at least 6 characters.'; $type = 'danger';
    } elseif ($new !== $conf) {
        $msg = 'New passwords do not match.'; $type = 'danger';
    } else {
        db()->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), current_user()['id']]);
        log_audit('PASSWORD_CHANGE', 'User ' . current_user()['id'] . ' changed password');
        $msg = 'Password updated successfully.'; $type = 'success';
    }
}

$pageTitle = 'My Profile';
$activeNav = '';
include __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-6">
    <div class="card mb-4">
      <div class="card-header"><i class="fa-solid fa-user-gear me-2 text-primary"></i>Account Information</div>
      <div class="card-body">
        <div class="d-flex align-items-center gap-3 mb-3">
          <div style="width:64px;height:64px;border-radius:50%;background:linear-gradient(135deg,#0b1f3c,#1a4070);color:#fff;display:grid;place-items:center;font-size:1.6rem;font-weight:700">
            <?php echo h(strtoupper(substr(current_user()['full_name'], 0, 1))); ?>
          </div>
          <div>
            <h5 class="fw-bold mb-0"><?php echo h(current_user()['full_name']); ?></h5>
            <span class="badge bg-<?php echo current_user()['role'] === 'admin' ? 'danger' : (current_user()['role'] === 'student' ? 'success' : 'primary'); ?>"><?php echo h(ucfirst(current_user()['role'])); ?></span>
          </div>
        </div>
        <table class="table table-sm table-borderless mb-0">
          <tr><td class="text-muted" style="width:140px">Username</td><td class="fw-semibold"><?php echo h(current_user()['username']); ?></td></tr>
          <tr><td class="text-muted">Email</td><td><?php echo h(current_user()['email']); ?></td></tr>
          <tr><td class="text-muted">Last login IP</td><td><?php echo h($_SERVER['REMOTE_ADDR'] ?? '—'); ?></td></tr>
        </table>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><i class="fa-solid fa-key me-2 text-primary"></i>Change Password</div>
      <div class="card-body">
        <?php if ($msg): ?><div class="alert alert-<?php echo $type; ?>"><?php echo h($msg); ?></div><?php endif; ?>
        <form method="post" action="profile.php">
          <?php echo csrf_field(); ?>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Current Password</label>
            <input type="password" name="current" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">New Password</label>
            <input type="password" name="new" class="form-control" minlength="6" required>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Confirm New Password</label>
            <input type="password" name="confirm" class="form-control" minlength="6" required>
          </div>
          <button class="btn btn-grad"><i class="fa-solid fa-floppy-disk me-1"></i>Update Password</button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
