<?php
/**
 * Aarya IMS — Reset password using emailed token
 */
require_once __DIR__ . '/includes/functions.php';

$token = $_GET['token'] ?? ($_POST['token'] ?? '');
$error = null;
$ok = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['confirm'] ?? '');
    if (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $stmt = db()->prepare(
            'SELECT pr.id, pr.user_id FROM password_resets pr
             WHERE pr.token = :t AND pr.used = 0 AND pr.expires_at > NOW() LIMIT 1'
        );
        $stmt->execute([':t' => $token]);
        $reset = $stmt->fetch();
        if (!$reset) {
            $error = 'This reset link is invalid or has expired. Please request a new one.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = db()->prepare('UPDATE users SET password = :p WHERE id = :uid');
            $stmt->execute([':p' => $hash, ':uid' => $reset['user_id']]);
            $stmt = db()->prepare('UPDATE password_resets SET used = 1 WHERE id = :id');
            $stmt->execute([':id' => $reset['id']]);
            log_audit('PASSWORD_RESET', 'Password reset for user id ' . $reset['user_id']);
            $ok = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Aarya Institute Management System</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body style="background:#f2f5fa;min-height:100vh;display:grid;place-items:center;padding:1rem">
  <div class="card p-4" style="max-width:440px;width:100%">
    <div class="text-center mb-3">
      <div class="mx-auto mb-2" style="width:54px;height:54px;border-radius:50%;background:linear-gradient(135deg,#0b1f3c,#1a4070);color:#fff;display:grid;place-items:center;font-size:1.4rem">
        <i class="fa-solid fa-key"></i>
      </div>
      <h4 class="fw-bold" style="color:#0b1f3c">Set New Password</h4>
    </div>
    <?php if ($ok): ?>
      <div class="alert alert-success">Password updated successfully. <a href="login.php">Sign in now</a>.</div>
    <?php else: ?>
      <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
      <form method="post" action="reset_password.php">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="token" value="<?php echo h($token); ?>">
        <div class="mb-3">
          <label class="form-label fw-semibold">New Password</label>
          <input type="password" class="form-control" name="password" minlength="6" required>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Confirm Password</label>
          <input type="password" class="form-control" name="confirm" minlength="6" required>
        </div>
        <button type="submit" class="btn btn-grad w-100">Update Password</button>
      </form>
    <?php endif; ?>
    <div class="text-center mt-3"><a href="login.php" class="small">Back to login</a></div>
  </div>
</body>
</html>
