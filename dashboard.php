<?php
/**
 * Aarya IMS — Admin dashboard
 * KPIs, charts, recent activity, alerts (enrollment + inventory tracking overview).
 */
require_once __DIR__ . '/includes/auth.php';
require_login(['admin', 'staff']);

$curMonth = date('Y-m');

/* ---- KPIs ---- */
$stmt = db()->query('SELECT COUNT(*) FROM students WHERE status = "active"');
$kpiStudents = (int)$stmt->fetchColumn();

$stmt = db()->query('SELECT COUNT(*) FROM enrollments WHERE status IN ("pending","active")');
$kpiEnrollments = (int)$stmt->fetchColumn();

$stmt = db()->query('SELECT COUNT(*) FROM courses WHERE status = 1');
$kpiCourses = (int)$stmt->fetchColumn();

$stmt = db()->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE DATE_FORMAT(paid_at, "%Y-%m") = ?');
$stmt->execute([$curMonth]);
$kpiRevenue = (float)$stmt->fetchColumn();

$stmt = db()->query('SELECT COALESCE(SUM(total - paid_amount),0) FROM invoices WHERE total - paid_amount > 0.004');
$kpiOutstanding = (float)$stmt->fetchColumn();

$stmt = db()->query('SELECT COUNT(*) FROM inventory_items WHERE status = 1 AND quantity <= reorder_level');
$kpiLowStock = (int)$stmt->fetchColumn();

/* ---- Charts ---- */
$stmt = db()->query(
    "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS ym, SUM(amount) AS total
     FROM payments WHERE paid_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY ym"
);
$trendMap = [];
foreach ($stmt->fetchAll() as $r) { $trendMap[$r['ym']] = (float)$r['total']; }
$revLabels = []; $revValues = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-$i months"));
    $revLabels[] = date('M', strtotime($ym . '-01'));
    $revValues[] = $trendMap[$ym] ?? 0;
}

$stmt = db()->query(
    'SELECT c.department, COUNT(*) AS n FROM enrollments e JOIN courses c ON c.id = e.course_id
     WHERE e.status IN ("pending","active") GROUP BY c.department ORDER BY n DESC'
);
$deptLabels = []; $deptValues = []; $deptColors = [];
$palette = ['#2563eb', '#0e9f6e', '#d97706', '#6d28d9'];
foreach ($stmt->fetchAll() as $i => $r) {
    $deptLabels[] = $r['department'];
    $deptValues[] = (int)$r['n'];
    $deptColors[] = $palette[$i % count($palette)];
}

/* ---- Tables ---- */
$recentEnroll = db()->query(
    'SELECT e.id, s.full_name, c.name AS course_name, e.batch, e.status, e.created_at
     FROM enrollments e JOIN students s ON s.id = e.student_id JOIN courses c ON c.id = e.course_id
     ORDER BY e.created_at DESC, e.id DESC LIMIT 6'
)->fetchAll();

$recentPayments = db()->query(
    'SELECT p.amount, p.pay_method, p.paid_at, i.invoice_no, s.full_name
     FROM payments p JOIN invoices i ON i.id = p.invoice_id
     JOIN enrollments e ON e.id = i.enrollment_id JOIN students s ON s.id = e.student_id
     ORDER BY p.paid_at DESC LIMIT 6'
)->fetchAll();

$lowStock = db()->query(
    'SELECT name, quantity, reorder_level, unit FROM inventory_items WHERE status = 1 AND quantity <= reorder_level ORDER BY quantity ASC LIMIT 6'
)->fetchAll();

$overdue = db()->query(
    'SELECT i.invoice_no, i.due_date, i.total, i.paid_amount, s.full_name
     FROM invoices i JOIN enrollments e ON e.id = i.enrollment_id
     JOIN students s ON s.id = e.student_id
     WHERE i.due_date < CURDATE() AND i.total - i.paid_amount > 0.004
     ORDER BY i.due_date ASC LIMIT 6'
)->fetchAll();

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
include __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h4 class="fw-bold mb-0" style="color:#0b1f3c">Welcome back, <?php echo h(current_user()['full_name']); ?></h4>
    <div class="text-muted small"><?php echo h(settings('system_name', 'Aarya IMS: Smile Hospitality')); ?> — here is what is happening today, <?php echo date('l, d F Y'); ?>.</div>
  </div>
  <div class="d-flex gap-2">
    <a href="enrollments.php" class="btn btn-grad"><i class="fa-solid fa-user-plus me-1"></i>New Enrollment</a>
    <a href="fees.php" class="btn btn-navy"><i class="fa-solid fa-file-invoice me-1"></i>Fees &amp; Invoices</a>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-2"><div class="kpi kpi-navy"><div class="kpi-label">Students</div><div class="kpi-value"><?php echo $kpiStudents; ?></div><div class="kpi-icon"><i class="fa-solid fa-users"></i></div></div></div>
  <div class="col-6 col-lg-2"><div class="kpi kpi-blue"><div class="kpi-label">Active Enrollments</div><div class="kpi-value"><?php echo $kpiEnrollments; ?></div><div class="kpi-icon"><i class="fa-solid fa-user-graduate"></i></div></div></div>
  <div class="col-6 col-lg-2"><div class="kpi kpi-purple"><div class="kpi-label">Courses</div><div class="kpi-value"><?php echo $kpiCourses; ?></div><div class="kpi-icon"><i class="fa-solid fa-book-open"></i></div></div></div>
  <div class="col-6 col-lg-2"><div class="kpi kpi-green"><div class="kpi-label">Revenue (<?php echo date('M'); ?>)</div><div class="kpi-value"><?php echo money($kpiRevenue); ?></div><div class="kpi-icon"><i class="fa-solid fa-coins"></i></div></div></div>
  <div class="col-6 col-lg-2"><div class="kpi kpi-amber"><div class="kpi-label">Outstanding Fees</div><div class="kpi-value"><?php echo money($kpiOutstanding); ?></div><div class="kpi-icon"><i class="fa-solid fa-hourglass-half"></i></div></div></div>
  <div class="col-6 col-lg-2"><div class="kpi kpi-red"><div class="kpi-label">Low Stock Items</div><div class="kpi-value"><?php echo $kpiLowStock; ?></div><div class="kpi-icon"><i class="fa-solid fa-boxes-stacked"></i></div></div></div>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header"><i class="fa-solid fa-chart-line me-2 text-primary"></i>Revenue — Last 6 Months</div>
      <div class="card-body">
        <canvas id="revenueChart" height="110"></canvas>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header"><i class="fa-solid fa-chart-pie me-2 text-primary"></i>Enrollments by Department</div>
      <div class="card-body">
        <canvas id="deptChart" height="110"></canvas>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fa-solid fa-user-plus me-2 text-primary"></i>Recent Enrollments</span>
        <a href="enrollments.php" class="small">View all</a>
      </div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Student</th><th>Course</th><th>Batch</th><th class="text-center">Status</th></tr></thead>
          <tbody>
            <?php foreach ($recentEnroll as $e): ?>
              <tr>
                <td class="fw-semibold"><?php echo h($e['full_name']); ?></td>
                <td><?php echo h($e['course_name']); ?></td>
                <td><?php echo h($e['batch'] ?: '—'); ?></td>
                <td class="text-center"><span class="badge bg-<?php echo $e['status'] === 'active' ? 'success' : ($e['status'] === 'completed' ? 'primary' : 'warning text-dark'); ?>"><?php echo h(ucfirst($e['status'])); ?></span></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$recentEnroll): ?><tr><td colspan="4" class="text-center text-muted py-3">No enrollments yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fa-solid fa-hand-holding-dollar me-2 text-primary"></i>Recent Payments</span>
        <a href="fees.php" class="small">View all</a>
      </div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Invoice</th><th>Student</th><th class="text-end">Amount</th><th>Method</th></tr></thead>
          <tbody>
            <?php foreach ($recentPayments as $p): ?>
              <tr>
                <td class="small"><?php echo h($p['invoice_no']); ?></td>
                <td class="fw-semibold"><?php echo h($p['full_name']); ?></td>
                <td class="text-end text-success fw-semibold"><?php echo money($p['amount']); ?></td>
                <td><span class="badge bg-light text-dark border"><?php echo h(ucfirst($p['pay_method'])); ?></span></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$recentPayments): ?><tr><td colspan="4" class="text-center text-muted py-3">No payments yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fa-solid fa-triangle-exclamation me-2 text-danger"></i>Low Stock Alerts</span>
        <a href="inventory.php" class="small">Manage</a>
      </div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Item</th><th class="text-center">On Hand</th><th class="text-center">Reorder Level</th></tr></thead>
          <tbody>
            <?php foreach ($lowStock as $l): ?>
              <tr class="low-stock">
                <td><?php echo h($l['name']); ?></td>
                <td class="text-center"><?php echo rtrim(rtrim(number_format((float)$l['quantity'], 2), '0'), '.'); ?> <?php echo h($l['unit']); ?></td>
                <td class="text-center"><?php echo rtrim(rtrim(number_format((float)$l['reorder_level'], 2), '0'), '.'); ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$lowStock): ?><tr><td colspan="3" class="text-center text-muted py-3">All stock levels are healthy.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fa-solid fa-clock me-2 text-danger"></i>Overdue Invoices</span>
        <a href="fees.php?status=overdue" class="small">View all</a>
      </div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Invoice</th><th>Student</th><th>Due</th><th class="text-end">Balance</th></tr></thead>
          <tbody>
            <?php foreach ($overdue as $o): ?>
              <tr>
                <td class="small"><?php echo h($o['invoice_no']); ?></td>
                <td class="fw-semibold"><?php echo h($o['full_name']); ?></td>
                <td class="text-danger small"><?php echo format_date($o['due_date']); ?></td>
                <td class="text-end text-danger fw-semibold"><?php echo money((float)$o['total'] - (float)$o['paid_amount']); ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$overdue): ?><tr><td colspan="4" class="text-center text-muted py-3">No overdue invoices. </td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script>
  document.addEventListener('DOMContentLoaded', function () {
    var rctx = document.getElementById('revenueChart');
    if (rctx) {
      new Chart(rctx, {
        type: 'bar',
        data: {
          labels: <?php echo json_encode($revLabels); ?>,
          datasets: [{
            label: 'Revenue (<?php echo h(settings('currency', 'NPR ')); ?>)',
            data: <?php echo json_encode($revValues); ?>,
            backgroundColor: 'rgba(37,99,235,.78)',
            borderRadius: 6
          }]
        },
        options: {
          responsive: true,
          plugins: { legend: { display: false } },
          scales: { y: { beginAtZero: true } }
        }
      });
    }
    var dctx = document.getElementById('deptChart');
    if (dctx) {
      new Chart(dctx, {
        type: 'doughnut',
        data: {
          labels: <?php echo json_encode($deptLabels); ?>,
          datasets: [{ data: <?php echo json_encode($deptValues); ?>, backgroundColor: <?php echo json_encode($deptColors); ?> }]
        },
        options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
      });
    }
  });
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
