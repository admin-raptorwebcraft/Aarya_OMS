<?php
/**
 * Aarya IMS — Student portal (self-service: progress, attendance, fees, invoices)
 */
require_once __DIR__ . '/includes/auth.php';
require_login(['student']);

$user = current_user();
$stmt = db()->prepare('SELECT * FROM students WHERE user_id = ? LIMIT 1');
$stmt->execute([$user['id']]);
$student = $stmt->fetch();

if (!$student) {
    flash_set('warning', 'No student profile is linked to this account. Please contact the administration.');
}

/* Change password */
$pwMsg = null; $pwType = 'info';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'password') {
    csrf_check();
    $cur  = (string)($_POST['current'] ?? '');
    $new  = (string)($_POST['new'] ?? '');
    $conf = (string)($_POST['confirm'] ?? '');
    $row = db()->prepare('SELECT password FROM users WHERE id = ?');
    $row->execute([$user['id']]);
    if (!password_verify($cur, $row->fetchColumn())) {
        $pwMsg = 'Current password is incorrect.'; $pwType = 'danger';
    } elseif (strlen($new) < 6) {
        $pwMsg = 'New password must be at least 6 characters.'; $pwType = 'danger';
    } elseif ($new !== $conf) {
        $pwMsg = 'New passwords do not match.'; $pwType = 'danger';
    } else {
        db()->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
        log_audit('PASSWORD_CHANGE', 'Student ' . $user['id'] . ' changed password');
        $pwMsg = 'Password updated successfully.'; $pwType = 'success';
    }
}

/* Data */
$enrollments = [];
$totalOutstanding = 0; $totalPaid = 0; $attendanceAvg = 0; $attCount = 0; $attPresent = 0;
if ($student) {
    $stmt = db()->prepare(
        'SELECT e.*, c.name AS course_name, c.department, c.duration_weeks
         FROM enrollments e JOIN courses c ON c.id = e.course_id
         WHERE e.student_id = ? ORDER BY e.created_at DESC'
    );
    $stmt->execute([$student['id']]);
    $enrollments = $stmt->fetchAll();

    foreach ($enrollments as &$enr) {
        $enr['_prog'] = enrollment_progress($enr['id']);
        $a = db()->prepare('SELECT att_status, COUNT(*) n FROM attendance WHERE enrollment_id = ? GROUP BY att_status');
        $a->execute([$enr['id']]);
        $sum = ['present' => 0, 'absent' => 0, 'leave' => 0];
        foreach ($a->fetchAll() as $r) { $sum[$r['att_status']] = (int)$r['n']; }
        $enr['_att'] = $sum;
        $attCount += array_sum($sum);
        $attPresent += $sum['present'];
    }
    unset($enr);
    $attendanceAvg = $attCount > 0 ? round($attPresent / $attCount * 100, 1) : 0;

    $stmt = db()->prepare(
        'SELECT i.*, c.name AS course_name, e.batch FROM invoices i
         JOIN enrollments e ON e.id = i.enrollment_id JOIN courses c ON c.id = e.course_id
         WHERE e.student_id = ? ORDER BY i.issue_date DESC'
    );
    $stmt->execute([$student['id']]);
    $invoices = $stmt->fetchAll();
    foreach ($invoices as &$inv) {
        $inv['_status'] = invoice_status($inv);
        $inv['_balance'] = invoice_balance($inv);
        $totalOutstanding += $inv['_balance'];
        $totalPaid += (float)$inv['paid_amount'];
    }
    unset($inv);
}
$invoices = $invoices ?? [];

$pageTitle = 'My Portal';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo h($pageTitle); ?> | Aarya Institute Management System</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body style="background:#f2f5fa">

<div class="topbar">
  <div class="d-flex align-items-center gap-2">
    <div style="width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,#0b1f3c,#1a4070);color:#fff;display:grid;place-items:center"><i class="fa-solid fa-user"></i></div>
    <div>
      <h5 class="mb-0">Student Portal</h5>
      <div class="text-muted" style="font-size:.72rem"><?php echo h(settings('system_name', 'Aarya IMS: Smile Hospitality')); ?></div>
    </div>
  </div>
  <div class="d-flex align-items-center gap-3">
    <span class="badge bg-success">Student</span>
    <span class="fw-semibold small"><?php echo h($user['full_name']); ?></span>
    <a href="profile.php" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-key"></i></a>
    <a href="logout.php" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-right-from-bracket"></i></a>
  </div>
</div>

<div class="content" style="max-width:1180px;margin:0 auto">
  <?php echo flash_render(); ?>

  <?php if (!$student): ?>
    <div class="alert alert-warning"><i class="fa-solid fa-triangle-exclamation me-1"></i>No student profile is linked to this account. Please contact the administration.</div>
  <?php else: ?>
    <div class="row g-3 mb-4">
      <div class="col-md-3"><div class="kpi kpi-navy"><div class="kpi-label">My Courses</div><div class="kpi-value"><?php echo count($enrollments); ?></div><div class="kpi-icon"><i class="fa-solid fa-book-open"></i></div></div></div>
      <div class="col-md-3"><div class="kpi kpi-blue"><div class="kpi-label">Attendance Rate</div><div class="kpi-value"><?php echo $attendanceAvg; ?>%</div><div class="kpi-icon"><i class="fa-solid fa-clipboard-check"></i></div></div></div>
      <div class="col-md-3"><div class="kpi kpi-green"><div class="kpi-label">Total Paid</div><div class="kpi-value"><?php echo money($totalPaid); ?></div><div class="kpi-icon"><i class="fa-solid fa-circle-check"></i></div></div></div>
      <div class="col-md-3"><div class="kpi kpi-amber"><div class="kpi-label">Outstanding Balance</div><div class="kpi-value"><?php echo money($totalOutstanding); ?></div><div class="kpi-icon"><i class="fa-solid fa-hourglass-half"></i></div></div></div>
    </div>

    <!-- My enrollments & progress -->
    <div class="card mb-4">
      <div class="card-header"><i class="fa-solid fa-chart-simple me-2 text-primary"></i>My Progress</div>
      <div class="card-body">
        <?php if (!$enrollments): ?><p class="text-muted mb-0">You are not enrolled in any course yet.</p><?php endif; ?>
        <?php foreach ($enrollments as $enr): $p = $enr['_prog']; ?>
          <div class="border rounded p-3 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
              <div>
                <h6 class="fw-bold mb-0"><?php echo h($enr['course_name']); ?>
                  <span class="badge bg-light text-dark border ms-1"><?php echo h($enr['department']); ?></span>
                </h6>
                <div class="text-muted small">Batch: <?php echo h($enr['batch'] ?: '—'); ?> &middot;
                  <?php echo format_date($enr['start_date']); ?> → <?php echo format_date($enr['end_date']); ?>
                </div>
              </div>
              <div>
                <span class="badge bg-<?php echo $enr['status'] === 'active' ? 'success' : ($enr['status'] === 'completed' ? 'primary' : 'warning text-dark'); ?>"><?php echo h(ucfirst($enr['status'])); ?></span>
              </div>
            </div>
            <div class="row g-2 mt-2">
              <div class="col-md-8">
                <div class="d-flex justify-content-between small mb-1">
                  <span class="text-muted">Overall progress</span>
                  <strong><?php echo $p['overall']; ?>%</strong>
                </div>
                <div class="progress" style="height:.85rem">
                  <div class="progress-bar <?php echo $p['overall'] >= 75 ? 'bg-success' : ($p['overall'] >= 50 ? '' : 'bg-danger'); ?>" style="width:<?php echo min(100, $p['overall']); ?>%"></div>
                </div>
                <div class="text-muted small mt-2">
                  Attendance: <strong><?php echo $p['attendance']; ?>%</strong> (<?php echo $enr['_att']['present']; ?> present, <?php echo $enr['_att']['absent']; ?> absent, <?php echo $enr['_att']['leave']; ?> leave)
                  &middot; Assessment average: <strong><?php echo $p['assessment']; ?>%</strong>
                </div>
              </div>
              <div class="col-md-4 text-md-end">
                <?php
                $a = db()->prepare('SELECT title, assess_type, score, max_score, assess_date FROM assessments WHERE enrollment_id = ? ORDER BY assess_date DESC LIMIT 3');
                $a->execute([$enr['id']]);
                $recent = $a->fetchAll();
                ?>
                <small class="text-muted">Recent assessments:</small>
                <?php if ($recent): ?>
                  <ul class="list-unstyled small mb-0">
                    <?php foreach ($recent as $as): ?>
                      <li><i class="fa-solid fa-circle-check text-success me-1"></i><?php echo h($as['title']); ?> — <?php echo rtrim(rtrim(number_format((float)$as['score'], 2), '0'), '.'); ?>/<?php echo rtrim(rtrim(number_format((float)$as['max_score'], 2), '0'), '.'); ?></li>
                    <?php endforeach; ?>
                  </ul>
                <?php else: ?><div class="text-muted small">None yet.</div><?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- My invoices -->
    <div class="card mb-4">
      <div class="card-header"><i class="fa-solid fa-file-invoice-dollar me-2 text-primary"></i>My Invoices &amp; Fees</div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead><tr><th>Invoice No.</th><th>Course</th><th>Issue</th><th>Due</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th class="text-center">Status</th><th class="text-end">Invoice</th></tr></thead>
          <tbody>
            <?php if (!$invoices): ?><tr><td colspan="9" class="text-center text-muted py-3">No invoices yet.</td></tr><?php endif; ?>
            <?php foreach ($invoices as $inv): ?>
              <tr>
                <td class="fw-semibold"><?php echo h($inv['invoice_no']); ?></td>
                <td><?php echo h($inv['course_name']); ?><div class="text-muted small"><?php echo h($inv['batch'] ?: '—'); ?></div></td>
                <td class="small"><?php echo format_date($inv['issue_date']); ?></td>
                <td class="small"><?php echo format_date($inv['due_date']); ?></td>
                <td class="text-end"><?php echo money($inv['total']); ?></td>
                <td class="text-end text-success"><?php echo money($inv['paid_amount']); ?></td>
                <td class="text-end fw-bold <?php echo $inv['_balance'] > 0 ? 'text-danger' : 'text-success'; ?>"><?php echo money($inv['_balance']); ?></td>
                <td class="text-center"><?php echo invoice_status_badge($inv['_status']); ?></td>
                <td class="text-end"><a href="invoice_print.php?id=<?php echo (int)$inv['id']; ?>" class="btn btn-sm btn-outline-info"><i class="fa-solid fa-print me-1"></i>Print</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Change password -->
    <div class="card">
      <div class="card-header"><i class="fa-solid fa-key me-2 text-primary"></i>Change Password</div>
      <div class="card-body" style="max-width:460px">
        <?php if ($pwMsg): ?><div class="alert alert-<?php echo $pwType; ?>"><?php echo h($pwMsg); ?></div><?php endif; ?>
        <form method="post" action="portal.php">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="password">
          <div class="mb-3"><label class="form-label small fw-semibold">Current Password</label>
            <input type="password" name="current" class="form-control" required></div>
          <div class="mb-3"><label class="form-label small fw-semibold">New Password</label>
            <input type="password" name="new" class="form-control" minlength="6" required></div>
          <div class="mb-3"><label class="form-label small fw-semibold">Confirm New Password</label>
            <input type="password" name="confirm" class="form-control" minlength="6" required></div>
          <button class="btn btn-grad"><i class="fa-solid fa-floppy-disk me-1"></i>Update Password</button>
        </form>
      </div>
    </div>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
