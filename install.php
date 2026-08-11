<?php
/**
 * Aarya IMS — One-click installer
 * Creates the database and imports sql/database.sql, then redirects to login.
 * (You can also import sql/database.sql manually via phpMyAdmin or the mysql CLI.)
 */
require_once __DIR__ . '/includes/functions.php';

$done = false;
$error = null;

try {
    // already installed?
    $check = db()->query('SELECT COUNT(*) FROM users');
    if ((int)$check->fetchColumn() > 0) {
        redirect('login.php');
    }
} catch (Exception $e) {
    // database/schema missing — proceed with import
}

if (!$done && $error === null) {
    try {
        $sql = file_get_contents(__DIR__ . '/sql/database.sql');
        if ($sql === false) {
            $error = 'Could not read sql/database.sql';
        } else {
            // Ensure the connection can run multi-statement SQL
            $pdo = db();
            $pdo->exec($sql);
            $done = true;
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install | Aarya Institute Management System</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body style="background:#f2f5fa;min-height:100vh;display:grid;place-items:center;padding:1rem">
  <div class="card p-4" style="max-width:520px;width:100%">
    <div class="text-center mb-3">
      <div style="font-size:3rem;color:<?php echo $done ? '#16a34a' : '#b91c1c'; ?>">
        <i class="fa-solid <?php echo $done ? 'fa-circle-check' : 'fa-circle-xmark'; ?>"></i>
      </div>
      <h4 class="fw-bold" style="color:#0b1f3c"><?php echo $done ? 'Installation Complete' : 'Installation Failed'; ?></h4>
    </div>
    <?php if ($done): ?>
      <p class="text-muted small text-center">The Aarya IMS database has been created and seeded with demo data.</p>
      <div class="alert alert-info small">
        <strong>Demo logins:</strong><br>
        Admin: <code>admin</code> / <code>admin123</code><br>
        Staff: <code>staff</code> / <code>staff123</code><br>
        Student: <code>student</code> / <code>student123</code>
      </div>
      <a href="login.php" class="btn btn-grad w-100" style="background:linear-gradient(135deg,#2563eb,#38bdf8);border:0;color:#fff;font-weight:600">
        Go to Login <i class="fa-solid fa-arrow-right ms-1"></i>
      </a>
    <?php else: ?>
      <div class="alert alert-danger small"><?php echo h($error ?? 'Unknown error'); ?></div>
      <p class="text-muted small">Please check the database credentials in <code>config/db.php</code> (host, name, user, password) and that MySQL is running, then refresh this page.</p>
    <?php endif; ?>
  </div>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</body>
</html>
