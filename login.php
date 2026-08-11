<?php
/**
 * Aarya IMS: Smile Hospitality — Login
 * Split-screen design modelled on the Aarya HMS / Aarya RMS references.
 */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

if (current_user()) {
    redirect(current_user()['role'] === 'student' ? 'portal.php' : 'dashboard.php');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $remember = isset($_POST['remember']);

    if ($username === '' || $password === '') {
        $error = 'Please enter both username and password.';
    } else {
        $user = attempt_login($username, $password);
        if ($user) {
            if ($remember) {
                setcookie(session_name(), session_id(), [
                    'expires' => time() + 30 * 86400,
                    'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
                ]);
            }
            redirect($user['role'] === 'student' ? 'portal.php' : 'dashboard.php');
        }
        $error = 'Invalid username or password. Please try again.';
    }
}

$inst = settings('institute_name', 'Aarya Institute of Hotel & Restaurant Management');
$supportEmail = settings('support_email', 'support@aarya-ims.com');
$phone = settings('phone', '+977 9800000000');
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
<body class="login-page">

  <!-- ================= LEFT: Branding panel ================= -->
  <div class="login-left">
    <div class="logo-row">
      <div class="login-logo"><i class="fa-solid fa-user"></i></div>
      <div>
        <div class="lt">Aarya IMS</div>
        <div class="ls">Aarya Institute &amp; Management</div>
      </div>
    </div>

    <div class="login-hero">
      <div class="title-line">
        <h1>Aarya IMS<span class="hl">: Smile Hospitality</span></h1>
      </div>
      <div class="subtitle">Institute Management System</div>
      <div class="org"><?php echo h($inst); ?></div>
    </div>

    <div class="login-tagline">
      Transforming<br>Hospitality Education<br><span class="t3">Through Innovation...</span>
    </div>

    <p class="login-desc">
      All-in-one management software for Hotel &amp; Restaurant Training Institutes.
      Streamline enrollment, boost revenue, and deliver exceptional learning experiences.
    </p>

    <div class="login-features">
      <div class="login-feature">
        <div class="f-icon"><i class="fa-solid fa-building"></i></div>
        <div class="f-title">All-in-One Platform</div>
        <div class="f-text">Courses, Enrollments, Fees, Inventory &amp; more.</div>
      </div>
      <div class="login-feature">
        <div class="f-icon"><i class="fa-solid fa-chart-line"></i></div>
        <div class="f-title">Real-time Insights</div>
        <div class="f-text">Data-driven dashboards for smarter decisions.</div>
      </div>
      <div class="login-feature">
        <div class="f-icon"><i class="fa-solid fa-shield-halved"></i></div>
        <div class="f-title">Secure &amp; Reliable</div>
        <div class="f-text">Enterprise-grade security for your data.</div>
      </div>
    </div>

    <div class="login-copy">&copy; 2026 Aarya Institute of Hotel &amp; Restaurant Management. All rights reserved.</div>
  </div>

  <!-- ================= RIGHT: Login card ================= -->
  <div class="login-right">
    <div class="login-card">
      <?php echo flash_render(); ?>
      <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo h($error); ?></div>
      <?php endif; ?>

      <h2>Welcome Back!</h2>
      <p class="login-sub">Sign in to access your Aarya IMS dashboard</p>

      <form method="post" action="login.php" class="mt-4" autocomplete="off">
        <?php echo csrf_field(); ?>

        <div class="mb-3">
          <label class="form-label fw-semibold">Username</label>
          <div class="input-icon">
            <i class="fa-solid fa-user"></i>
            <input type="text" class="form-control login-input" name="username"
                   placeholder="Enter your username" value="<?php echo h($_POST['username'] ?? ''); ?>" required>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">Password</label>
          <div class="input-icon">
            <i class="fa-solid fa-lock"></i>
            <input type="password" class="form-control login-input" name="password" id="loginPassword"
                   placeholder="Enter your password" required>
            <button type="button" class="eye-toggle" data-target="loginPassword" tabindex="-1" aria-label="Toggle password">
              <i class="fa-solid fa-eye"></i>
            </button>
          </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-3">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="remember" id="rememberMe">
            <label class="form-check-label small" for="rememberMe">Remember Me</label>
          </div>
          <a href="forgot_password.php" class="small fw-semibold" style="color:#2563eb">Forgot Password?</a>
        </div>

        <button type="submit" class="btn btn-grad login-btn">
          Sign In <i class="fa-solid fa-arrow-right-to-bracket ms-1"></i>
        </button>

        <div class="security-note">
          <i class="fa-solid fa-shield-halved"></i>
          <span><strong>Secure Login</strong> — Your data is protected with industry-standard encryption.</span>
        </div>
      </form>

      <div class="support-box">
        <div>
          <div class="s-title"><i class="fa-solid fa-headset me-1"></i>Need Help?</div>
          <div class="s-sub">Contact our support team.</div>
        </div>
        <div class="s-meta">
          <div><i class="fa-solid fa-phone"></i><?php echo h($phone); ?></div>
          <div><i class="fa-solid fa-envelope"></i><?php echo h($supportEmail); ?></div>
        </div>
      </div>

      <div class="login-version">Aarya IMS Demo v1.0.0</div>
    </div>
  </div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
