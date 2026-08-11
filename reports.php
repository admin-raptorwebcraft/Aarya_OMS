<?php
/**
 * Aarya IMS — Reporting module
 * Monthly revenue summary + attendance summary, with CSV export.
 */
require_once __DIR__ . '/includes/auth.php';
require_login(['admin', 'staff']);

$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to'] ?? date('Y-m-t');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $from = date('Y-m-01'); }
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   { $to = date('Y-m-t'); }
$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) { $month = date('Y-m'); }
$courseId = (int)($_GET['course'] ?? 0);

/* ---------------- CSV exports ---------------- */
if (isset($_GET['export'])) {
    if ($_GET['export'] === 'revenue') {
        $rows = [];
        $stmt = db()->prepare(
            "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS ym, COUNT(*) AS n, SUM(amount) AS total
             FROM payments WHERE paid_at BETWEEN ? AND ? GROUP BY ym ORDER BY ym"
        );
        $stmt->execute([$from . ' 00:00:00', $to . ' 23:59:59']);
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = [date('F Y', strtotime($r['ym'] . '-01')), (int)$r['n'], number_format((float)$r['total'], 2)];
        }
        csv_export('revenue_report_' . $from . '_' . $to . '.csv', ['Month', 'Payments', 'Collected'], $rows);
    }
    if ($_GET['export'] === 'attendance') {
        $stmt = db()->prepare(
            "SELECT s.full_name, s.student_code, c.name AS course_name, e.batch,
                    COUNT(a.id) AS total,
                    COALESCE(SUM(a.att_status = 'present'),0) AS present,
                    COALESCE(SUM(a.att_status = 'absent'),0) AS absent,
                    COALESCE(SUM(a.att_status = 'leave'),0) AS leave
             FROM enrollments e
             JOIN students s ON s.id = e.student_id
             JOIN courses c ON c.id = e.course_id
             LEFT JOIN attendance a ON a.enrollment_id = e.id AND DATE_FORMAT(a.att_date, '%Y-%m') = ?
             WHERE e.course_id = ? AND e.status IN ('pending','active','completed')
             GROUP BY e.id, s.full_name, s.student_code, c.name, e.batch
             ORDER BY s.full_name"
        );
        $stmt->execute([$month, $courseId]);
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $pct = $r['total'] > 0 ? round($r['present'] / $r['total'] * 100, 1) : 0;
            $rows[] = [$r['full_name'], $r['student_code'], $r['course_name'], $r['batch'] ?: '', (int)$r['present'], (int)$r['absent'], (int)$r['leave'], (int)$r['total'], $pct];
        }
        csv_export('attendance_report_' . $month . '.csv', ['Student', 'Code', 'Course', 'Batch', 'Present', 'Absent', 'Leave', 'Total', 'Attendance %'], $rows);
    }
}

/* ---------------- Revenue data ---------------- */
$stmt = db()->prepare(
    "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS ym, COUNT(*) AS n, SUM(amount) AS total
     FROM payments WHERE paid_at BETWEEN ? AND ? GROUP BY ym ORDER BY ym"
);
$stmt->execute([$from . ' 00:00:00', $to . ' 23:59:59']);
$revByMonth = $stmt->fetchAll();

$stmt = db()->prepare(
    'SELECT pay_method, COUNT(*) AS n, SUM(amount) AS total
     FROM payments WHERE paid_at BETWEEN ? AND ? GROUP BY pay_method ORDER BY total DESC'
);
$stmt->execute([$from . ' 00:00:00', $to . ' 23:59:59']);
$revByMethod = $stmt->fetchAll();

$revTotal = array_sum(array_column($revByMonth, 'total'));
$revCount = array_sum(array_column($revByMonth, 'n'));

$stmt = db()->query('SELECT COUNT(*) AS n, COALESCE(SUM(total - paid_amount),0) AS amt FROM invoices WHERE total - paid_amount > 0.004');
$outstanding = $stmt->fetch();
$stmt = db()->query('SELECT COUNT(*) AS n FROM invoices WHERE due_date < CURDATE() AND total - paid_amount > 0.004');
$overdueCount = (int)$stmt->fetchColumn();

$stmt = db()->prepare(
    'SELECT c.name, SUM(p.amount) AS total
     FROM payments p
     JOIN invoices i ON i.id = p.invoice_id
     JOIN enrollments e ON e.id = i.enrollment_id
     JOIN courses c ON c.id = e.course_id
     WHERE p.paid_at BETWEEN ? AND ?
     GROUP BY c.name ORDER BY total DESC LIMIT 5'
);
$stmt->execute([$from . ' 00:00:00', $to . ' 23:59:59']);
$topCourses = $stmt->fetchAll();

/* 6-month trend (with zero-filled months) */
$stmt = db()->query(
    "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS ym, SUM(amount) AS total
     FROM payments WHERE paid_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY ym"
);
$trendMap = [];
foreach ($stmt->fetchAll() as $r) { $trendMap[$r['ym']] = (float)$r['total']; }
$trendLabels = []; $trendValues = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-$i months"));
    $trendLabels[] = date('M Y', strtotime($ym . '-01'));
    $trendValues[] = $trendMap[$ym] ?? 0;
}

/* ---------------- Attendance data ---------------- */
$courses = db()->query('SELECT id, name FROM courses WHERE status = 1 ORDER BY name')->fetchAll();
$attRows = [];
if ($courseId > 0) {
    $stmt = db()->prepare(
        "SELECT s.full_name, s.student_code, c.name AS course_name, e.batch,
                COUNT(a.id) AS total,
                COALESCE(SUM(a.att_status = 'present'),0) AS present,
                COALESCE(SUM(a.att_status = 'absent'),0) AS absent,
                COALESCE(SUM(a.att_status = 'leave'),0) AS leave
         FROM enrollments e
         JOIN students s ON s.id = e.student_id
         JOIN courses c ON c.id = e.course_id
         LEFT JOIN attendance a ON a.enrollment_id = e.id AND DATE_FORMAT(a.att_date, '%Y-%m') = ?
         WHERE e.course_id = ? AND e.status IN ('pending','active','completed')
         GROUP BY e.id, s.full_name, s.student_code, c.name, e.batch
         ORDER BY s.full_name"
    );
    $stmt->execute([$month, $courseId]);
    $attRows = $stmt->fetchAll();
}
$attOverall = 0; $attTotalRec = 0; $attTotalPresent = 0;
foreach ($attRows as $r) { $attTotalRec += (int)$r['total']; $attTotalPresent += (int)$r['present']; }
$attOverall = $attTotalRec > 0 ? round($attTotalPresent / $attTotalRec * 100, 1) : 0;

$pageTitle = 'Reports';
$activeNav = 'reports';
include __DIR__ . '/includes/header.php';
?>

<ul class="nav nav-tabs mb-4" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabRevenue" type="button"><i class="fa-solid fa-chart-line me-1"></i>Revenue Summary</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabAttendance" type="button"><i class="fa-solid fa-calendar-check me-1"></i>Attendance Summary</button></li>
</ul>

<div class="tab-content">

  <!-- ================= REVENUE ================= -->
  <div class="tab-pane fade show active" id="tabRevenue">
    <div class="card mb-4">
      <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="fa-solid fa-money-bill-trend-up me-2 text-primary"></i>Revenue — <?php echo date('d M Y', strtotime($from)); ?> to <?php echo date('d M Y', strtotime($to)); ?></span>
        <div class="d-flex gap-2">
          <form method="get" class="d-flex gap-2 align-items-center">
            <input type="hidden" name="tab" value="revenue">
            <input type="date" name="from" class="form-control form-control-sm" value="<?php echo h($from); ?>">
            <span>—</span>
            <input type="date" name="to" class="form-control form-control-sm" value="<?php echo h($to); ?>">
            <button class="btn btn-sm btn-navy"><i class="fa-solid fa-filter"></i></button>
          </form>
          <a href="reports.php?export=revenue&from=<?php echo h($from); ?>&to=<?php echo h($to); ?>" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</a>
        </div>
      </div>
      <div class="card-body">
        <div class="row g-3 mb-4">
          <div class="col-md-3"><div class="kpi kpi-green"><div class="kpi-label">Collected (range)</div><div class="kpi-value"><?php echo money($revTotal); ?></div><div class="kpi-icon"><i class="fa-solid fa-coins"></i></div></div></div>
          <div class="col-md-3"><div class="kpi kpi-blue"><div class="kpi-label">Payments Received</div><div class="kpi-value"><?php echo $revCount; ?></div><div class="kpi-icon"><i class="fa-solid fa-receipt"></i></div></div></div>
          <div class="col-md-3"><div class="kpi kpi-navy"><div class="kpi-label">Total Outstanding</div><div class="kpi-value"><?php echo money($outstanding['amt']); ?></div><div class="kpi-icon"><i class="fa-solid fa-hourglass-half"></i></div></div></div>
          <div class="col-md-3"><div class="kpi kpi-red"><div class="kpi-label">Overdue Invoices</div><div class="kpi-value"><?php echo $overdueCount; ?></div><div class="kpi-icon"><i class="fa-solid fa-triangle-exclamation"></i></div></div></div>
        </div>

        <div class="row g-4">
          <div class="col-lg-7">
            <h6 class="fw-bold mb-3">Revenue — Last 6 Months</h6>
            <canvas id="revenueChart" height="120"></canvas>
          </div>
          <div class="col-lg-5">
            <h6 class="fw-bold mb-3">By Payment Method</h6>
            <table class="table table-sm">
              <thead><tr><th>Method</th><th class="text-center">Payments</th><th class="text-end">Amount</th></tr></thead>
              <tbody>
                <?php if (!$revByMethod): ?><tr><td colspan="3" class="text-center text-muted">No payments in range.</td></tr><?php endif; ?>
                <?php foreach ($revByMethod as $m): ?>
                  <tr>
                    <td><span class="badge bg-light text-dark border"><?php echo h(ucfirst($m['pay_method'])); ?></span></td>
                    <td class="text-center"><?php echo (int)$m['n']; ?></td>
                    <td class="text-end fw-semibold"><?php echo money($m['total']); ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
            <h6 class="fw-bold mb-3 mt-4">Top Courses by Revenue</h6>
            <table class="table table-sm">
              <thead><tr><th>Course</th><th class="text-end">Revenue</th></tr></thead>
              <tbody>
                <?php if (!$topCourses): ?><tr><td colspan="2" class="text-center text-muted">No data.</td></tr><?php endif; ?>
                <?php foreach ($topCourses as $tc): ?>
                  <tr><td><?php echo h($tc['name']); ?></td><td class="text-end"><?php echo money($tc['total']); ?></td></tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <?php if ($revByMonth): ?>
          <h6 class="fw-bold mb-3 mt-4">Monthly Breakdown</h6>
          <table class="table table-sm">
            <thead><tr><th>Month</th><th class="text-center">Payments</th><th class="text-end">Collected</th></tr></thead>
            <tbody>
              <?php foreach ($revByMonth as $r): ?>
                <tr><td><?php echo date('F Y', strtotime($r['ym'] . '-01')); ?></td><td class="text-center"><?php echo (int)$r['n']; ?></td><td class="text-end"><?php echo money($r['total']); ?></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ================= ATTENDANCE ================= -->
  <div class="tab-pane fade" id="tabAttendance">
    <div class="card">
      <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="fa-solid fa-clipboard-user me-2 text-primary"></i>Attendance Summary — <?php echo date('F Y', strtotime($month . '-01')); ?></span>
        <div class="d-flex gap-2">
          <form method="get" class="d-flex gap-2 align-items-center">
            <input type="hidden" name="tab" value="attendance">
            <select name="course" class="form-select form-select-sm" style="min-width:200px" required>
              <option value="0">— Select course —</option>
              <?php foreach ($courses as $c): ?><option value="<?php echo (int)$c['id']; ?>" <?php echo $courseId === (int)$c['id'] ? 'selected' : ''; ?>><?php echo h($c['name']); ?></option><?php endforeach; ?>
            </select>
            <input type="month" name="month" class="form-control form-control-sm" value="<?php echo h($month); ?>">
            <button class="btn btn-sm btn-navy"><i class="fa-solid fa-filter"></i></button>
          </form>
          <?php if ($courseId > 0): ?>
            <a href="reports.php?export=attendance&course=<?php echo $courseId; ?>&month=<?php echo h($month); ?>" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</a>
          <?php endif; ?>
        </div>
      </div>
      <div class="card-body">
        <?php if ($courseId <= 0): ?>
          <div class="alert alert-info mb-0"><i class="fa-solid fa-circle-info me-1"></i>Select a course and month to view the attendance summary.</div>
        <?php else: ?>
          <div class="alert alert-light border mb-3">
            <strong>Course attendance rate for <?php echo date('F Y', strtotime($month . '-01')); ?>:</strong>
            <span class="badge bg-primary ms-2"><?php echo $attOverall; ?>%</span>
            <span class="text-muted ms-2">(<?php echo $attTotalPresent; ?> / <?php echo $attTotalRec; ?> student-days present)</span>
          </div>
          <div class="table-responsive">
            <table class="table table-sm table-hover align-middle">
              <thead><tr><th>Student</th><th>Code</th><th>Batch</th><th class="text-center">Present</th><th class="text-center">Absent</th><th class="text-center">Leave</th><th class="text-center">Total</th><th style="min-width:160px">Attendance %</th></tr></thead>
              <tbody>
                <?php if (!$attRows): ?><tr><td colspan="8" class="text-center text-muted py-4">No attendance records for this course and month.</td></tr><?php endif; ?>
                <?php foreach ($attRows as $r):
                    $pct = $r['total'] > 0 ? round($r['present'] / $r['total'] * 100, 1) : 0; ?>
                  <tr>
                    <td class="fw-semibold"><?php echo h($r['full_name']); ?></td>
                    <td class="small"><?php echo h($r['student_code']); ?></td>
                    <td class="small"><?php echo h($r['batch'] ?: '—'); ?></td>
                    <td class="text-center text-success fw-semibold"><?php echo (int)$r['present']; ?></td>
                    <td class="text-center text-danger"><?php echo (int)$r['absent']; ?></td>
                    <td class="text-center text-info"><?php echo (int)$r['leave']; ?></td>
                    <td class="text-center"><?php echo (int)$r['total']; ?></td>
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <div class="progress flex-grow-1"><div class="progress-bar <?php echo $pct >= 75 ? 'bg-success' : ($pct >= 50 ? '' : 'bg-danger'); ?>" style="width:<?php echo $pct; ?>%"></div></div>
                        <span class="small fw-semibold" style="min-width:44px"><?php echo $pct; ?>%</span>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script>
  document.addEventListener('DOMContentLoaded', function () {
    // keep tab active after filter submit
    var params = new URLSearchParams(window.location.search);
    var tab = params.get('tab');
    if (tab === 'attendance') {
      var btn = document.querySelector('[data-bs-target="#tabAttendance"]');
      if (btn) { new bootstrap.Tab(btn).show(); }
    }
    var ctx = document.getElementById('revenueChart');
    if (ctx) {
      new Chart(ctx, {
        type: 'bar',
        data: {
          labels: <?php echo json_encode($trendLabels); ?>,
          datasets: [{
            label: 'Revenue (<?php echo h(settings('currency', 'NPR ')); ?>)',
            data: <?php echo json_encode($trendValues); ?>,
            backgroundColor: 'rgba(37,99,235,.75)',
            borderRadius: 6
          }]
        },
        options: {
          responsive: true,
          plugins: { legend: { display: false } },
          scales: { y: { beginAtZero: true, ticks: { callback: function (v) { return '<?php echo h(settings('currency', 'NPR ')); ?>' + v; } } } }
        }
      });
    }
  });
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
