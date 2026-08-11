<?php
/**
 * Aarya IMS — Institute settings (admin only) + email log
 */
require_once __DIR__ . '/includes/auth.php';
require_login(['admin']);

$fields = [
    'institute_name', 'system_name', 'tagline', 'address', 'phone',
    'email_from', 'support_email', 'currency', 'tax_rate', 'registration_fee', 'invoice_footer',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $stmt = db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    $ok = true;
    foreach ($fields as $f) {
        $val = trim($_POST[$f] ?? '');
        if (($f === 'tax_rate' || $f === 'registration_fee') && !is_numeric($val)) {
            flash_set('danger', 'Tax rate and registration fee must be numeric.');
            $ok = false;
            break;
        }
        if (strlen($val) > 500) { $val = substr($val, 0, 500); }
        $stmt->execute([$f, $val]);
    }
    if ($ok) {
        log_audit('SETTINGS_UPDATE', 'Institute settings updated');
        flash_set('success', 'Settings saved successfully.');
    }
    redirect('settings.php');
}

$emailLog = db()->query('SELECT * FROM email_log ORDER BY id DESC LIMIT 20')->fetchAll();

$pageTitle = 'Settings';
$activeNav = 'settings';
include __DIR__ . '/includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="card">
      <div class="card-header"><i class="fa-solid fa-gear me-2 text-primary"></i>Institute Settings</div>
      <div class="card-body">
        <form method="post" action="settings.php">
          <?php echo csrf_field(); ?>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Institute Name</label>
              <input type="text" class="form-control" name="institute_name" value="<?php echo h(settings('institute_name')); ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">System Name</label>
              <input type="text" class="form-control" name="system_name" value="<?php echo h(settings('system_name')); ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Tagline</label>
              <input type="text" class="form-control" name="tagline" value="<?php echo h(settings('tagline')); ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Address</label>
              <input type="text" class="form-control" name="address" value="<?php echo h(settings('address')); ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">Phone</label>
              <input type="text" class="form-control" name="phone" value="<?php echo h(settings('phone')); ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">Email From (notifications)</label>
              <input type="email" class="form-control" name="email_from" value="<?php echo h(settings('email_from')); ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">Support Email</label>
              <input type="email" class="form-control" name="support_email" value="<?php echo h(settings('support_email')); ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label small fw-semibold">Currency Symbol</label>
              <input type="text" class="form-control" name="currency" maxlength="3" value="<?php echo h(settings('currency')); ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label small fw-semibold">Tax Rate (%)</label>
              <input type="number" step="0.01" min="0" class="form-control" name="tax_rate" value="<?php echo h(settings('tax_rate')); ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label small fw-semibold">Registration Fee</label>
              <input type="number" step="0.01" min="0" class="form-control" name="registration_fee" value="<?php echo h(settings('registration_fee')); ?>">
            </div>
            <div class="col-md-12">
              <label class="form-label small fw-semibold">Invoice Footer</label>
              <input type="text" class="form-control" name="invoice_footer" value="<?php echo h(settings('invoice_footer')); ?>">
            </div>
            <div class="col-md-12">
              <button class="btn btn-grad"><i class="fa-solid fa-floppy-disk me-1"></i>Save Settings</button>
            </div>
          </div>
        </form>
      </div>
    </div>

    <div class="card mt-4">
      <div class="card-header"><i class="fa-solid fa-shield-halved me-2 text-primary"></i>Security Notes</div>
      <div class="card-body small">
        <ul class="mb-0">
          <li>All database queries use <strong>PDO prepared statements</strong> — SQL injection is prevented.</li>
          <li>Passwords are stored with <strong>bcrypt</strong> (password_hash / password_verify).</li>
          <li>Every form is protected with a <strong>CSRF token</strong>, and all output is HTML-escaped (XSS-safe).</li>
          <li>Login is throttled after 5 failed attempts per IP.</li>
          <li><code>config/</code>, <code>includes/</code>, <code>sql/</code> and <code>cron/</code> are blocked by .htaccess.</li>
        </ul>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card">
      <div class="card-header"><i class="fa-solid fa-envelope me-2 text-primary"></i>Email Notification Log (last 20)</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Time</th><th>To</th><th>Subject</th><th class="text-center">Status</th></tr></thead>
          <tbody>
            <?php foreach ($emailLog as $el): ?>
              <tr>
                <td class="small text-nowrap"><?php echo date('d M H:i', strtotime($el['created_at'])); ?></td>
                <td class="small"><?php echo h($el['recipient']); ?></td>
                <td class="small"><?php echo h(function_exists('mb_strimwidth') ? mb_strimwidth($el['subject'], 0, 38, '…') : substr($el['subject'], 0, 38)); ?></td>
                <td class="text-center"><span class="badge bg-<?php echo $el['status'] === 'sent' ? 'success' : 'danger'; ?>"><?php echo h($el['status']); ?></span></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$emailLog): ?><tr><td colspan="4" class="text-center text-muted py-3">No emails sent yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
