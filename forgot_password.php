<?php
/**
 * Aarya IMS — Forgot password (email reset link)
 */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mailer.php';

$message = null;
$type = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    if ($email === '') {
        $message = 'Please enter your email address.';
        $type = 'danger';
    } else {
        $stmt = db()->prepare('SELECT id, full_name FROM users WHERE email = :e AND status = 1 LIMIT 1');
        $stmt->execute([':e' => $email]);
        $user = $stmt->fetch();

        if ($user) {
            $token = bin2hex(random_bytes(32));
            $stmt = db()->prepare(
                'INSERT INTO password_resets (user_id, token, expires_at) VALUES (:uid, :token, DATE_ADD(NOW(), INTERVAL 2 HOUR))'
            );
            $stmt->execute([':uid' => $user['id'], ':token' => $token]);

            $link = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
                  . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
                  . dirname($_SERVER['SCRIPT_NAME']) . '/reset_password.php?token=' . $token;

            $body = email_template('Reset your password', '<p>Hello ' . h($user['full_name']) . ',</p>'
                . '<p>We received a request to reset your password. Click the button below to choose a new one. This link expires in 2 hours.</p>'
                . '<p style="text-align:center;margin:22px 0"><a href="' . $link . '" style="background:#2563eb;color:#fff;padding:10px 22px;border-radius:6px;text-decoration:none;font-weight:600">Reset Password</a></p>'
                . '<p style="font-size:12px;color:#889">If you did not request this, you can safely ignore this email.</p>');
            send_email($email, 'Password Reset Request', $body);
        }
        // Always show the same message to avoid user enumeration.
        $message = 'If that email exists in our system, a password reset link has been sent. Please check your inbox.';
        $type = 'success';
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
        <i class="fa-solid fa-user"></i>
      </div>
      <h4 class="fw-bold" style="color:#0b1f3c">Forgot Password?</h4>
      <p class="text-muted small">Enter your account email and we will send you a reset link.</p>
    </div>
    <?php if ($message): ?><div class="alert alert-<?php echo $type; ?>"><?php echo h($message); ?></div><?php endif; ?>
    <form method="post" action="forgot_password.php">
      <?php echo csrf_field(); ?>
      <div class="mb-3">
        <label class="form-label fw-semibold">Email Address</label>
        <input type="email" class="form-control" name="email" placeholder="you@example.com" required>
      </div>
      <button type="submit" class="btn btn-grad w-100">Send Reset Link</button>
    </form>
    <div class="text-center mt-3"><a href="login.php" class="small">Back to login</a></div>
  </div>
</body>
</html>
