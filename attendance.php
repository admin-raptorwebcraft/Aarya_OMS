<?php
/**
 * Aarya IMS — Attendance marking (per course + batch + date)
 */
require_once __DIR__ . '/includes/auth.php';
require_login(['admin', 'staff']);

$courseId = (int)($_GET['course'] ?? 0);
$batch    = trim($_GET['batch'] ?? '');
$attDate  = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attDate)) { $attDate = date('Y-m-d'); }

/* ---------- Save attendance ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $courseId = (int)$_POST['course_id'];
        $batch    = trim($_POST['batch'] ?? '');
        $attDate  = $_POST['att_date'] ?? date('Y-m-d');
        $rows     = $_POST['att'] ?? [];       // [enrollment_id] => ['status'=>..,'remarks'=>..]
        $statuses = ['present', 'absent', 'leave'];
        $uid      = current_user()['id'];
        $saved    = 0;

        $upsert = db()->prepare(
            'INSERT INTO attendance (enrollment_id, att_date, att_status, remarks, marked_by)
             VALUES (:eid, :d, :st, :rm, :uid)
             ON DUPLICATE KEY UPDATE att_status = VALUES(att_status), remarks = VALUES(remarks), marked_by = VALUES(marked_by)'
        );
        foreach ($rows as $eid => $data) {
            $st = in_array($data['status'] ?? '', $statuses, true) ? $data['status'] : 'present';
            $rm = trim($data['remarks'] ?? '');
            $upsert->execute([':eid' => (int)$eid, ':d' => $attDate, ':st' => $st, ':rm' => $rm, ':uid' => $uid]);
            $saved++;
        }
        log_audit('ATTENDANCE_SAVE', 'Saved ' . $saved . ' records for ' . $attDate . ' (' . $batch . ')');
        flash_set('success', 'Attendance saved for ' . $saved . ' students on ' . $attDate . '.');
        redirect('attendance.php?course=' . $courseId . '&batch=' . urlencode($batch) . '&date=' . $attDate);
    }
}

/* ---------- Courses + batches ---------- */
$courses = db()->query('SELECT id, name, course_code FROM courses WHERE status = 1 ORDER BY name')->fetchAll();

$batches = [];
if ($courseId > 0) {
    $stmt = db()->prepare('SELECT DISTINCT batch FROM enrollments WHERE course_id = ? AND batch IS NOT NULL AND batch <> "" ORDER BY batch');
    $stmt->execute([$courseId]);
    $batches = $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/* ---------- Enrollment grid for selected course+batch ---------- */
$grid = [];
if ($courseId > 0 && $batch !== '') {
    $stmt = db()->prepare(
        'SELECT e.id, s.full_name, s.student_code, e.status AS enroll_status
         FROM enrollments e JOIN students s ON s.id = e.student_id
         WHERE e.course_id = ? AND e.batch = ? AND e.status IN ("pending","active")
         ORDER BY s.full_name'
    );
    $stmt->execute([$courseId, $batch]);
    $grid = $stmt->fetchAll();

    // existing marks for that date
    if ($grid) {
        $ids = array_column($grid, 'id');
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $stmt = db()->prepare("SELECT enrollment_id, att_status, remarks FROM attendance WHERE att_date = ? AND enrollment_id IN ($ph)");
        $stmt->execute(array_merge([$attDate], $ids));
        foreach ($stmt->fetchAll() as $row) {
            $existing[$row['enrollment_id']] = $row;
        }
    }
}
$existing = $existing ?? [];

/* ---------- Recent records ---------- */
$recent = db()->query(
    'SELECT a.att_date, a.att_status, a.remarks, s.full_name, c.name AS course_name, e.batch
     FROM attendance a
     JOIN enrollments e ON e.id = a.enrollment_id
     JOIN students s ON s.id = e.student_id
     JOIN courses c ON c.id = e.course_id
     ORDER BY a.att_date DESC, a.id DESC LIMIT 15'
)->fetchAll();

$pageTitle = 'Attendance';
$activeNav = 'attendance';
include __DIR__ . '/includes/header.php';
?>

<div class="card mb-4">
  <div class="card-header"><i class="fa-solid fa-clipboard-check me-2 text-primary"></i>Mark Attendance</div>
  <div class="card-body">
    <form method="get" action="attendance.php" class="row g-3 align-items-end">
      <div class="col-md-4">
        <label class="form-label small fw-semibold">Course</label>
        <select name="course" class="form-select" onchange="this.form.submit()">
          <option value="0">— Select course —</option>
          <?php foreach ($courses as $c): ?>
            <option value="<?php echo (int)$c['id']; ?>" <?php echo $courseId === (int)$c['id'] ? 'selected' : ''; ?>><?php echo h($c['name']); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label small fw-semibold">Batch</label>
        <select name="batch" class="form-select" onchange="this.form.submit()">
          <option value="">— Select batch —</option>
          <?php foreach ($batches as $b): ?>
            <option value="<?php echo h($b); ?>" <?php echo $batch === $b ? 'selected' : ''; ?>><?php echo h($b); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label small fw-semibold">Date</label>
        <input type="date" name="date" class="form-control" value="<?php echo h($attDate); ?>" max="<?php echo date('Y-m-d'); ?>">
      </div>
      <div class="col-md-2">
        <button class="btn btn-navy w-100"><i class="fa-solid fa-filter me-1"></i>Load</button>
      </div>
    </form>

    <?php if ($courseId > 0 && $batch !== '' && $grid): ?>
      <hr>
      <form method="post" action="attendance.php">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="course_id" value="<?php echo (int)$courseId; ?>">
        <input type="hidden" name="batch" value="<?php echo h($batch); ?>">
        <input type="hidden" name="att_date" value="<?php echo h($attDate); ?>">
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead><tr><th>#</th><th>Student</th><th class="text-center">Status</th><th>Remarks</th></tr></thead>
            <tbody>
              <?php foreach ($grid as $i => $g): $cur = $existing[$g['id']] ?? null; ?>
                <tr>
                  <td><?php echo $i + 1; ?></td>
                  <td class="fw-semibold"><?php echo h($g['full_name']); ?>
                    <div class="text-muted small"><?php echo h($g['student_code']); ?></div>
                  </td>
                  <td style="min-width:220px">
                    <select name="att[<?php echo (int)$g['id']; ?>][status]" class="form-select form-select-sm">
                      <?php foreach (['present' => 'Present', 'absent' => 'Absent', 'leave' => 'Leave'] as $val => $lbl): ?>
                        <option value="<?php echo $val; ?>" <?php echo ($cur['att_status'] ?? 'present') === $val ? 'selected' : ''; ?>><?php echo $lbl; ?></option>
                      <?php endforeach; ?>
                    </select>
                  </td>
                  <td><input type="text" class="form-control form-control-sm" name="att[<?php echo (int)$g['id']; ?>][remarks]" value="<?php echo h($cur['remarks'] ?? ''); ?>" placeholder="Optional note"></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <button class="btn btn-grad"><i class="fa-solid fa-floppy-disk me-1"></i>Save Attendance</button>
        <?php if ($existing): ?>
          <span class="text-muted small ms-2"><i class="fa-solid fa-circle-check text-success"></i> This date already has marks — saving will update them.</span>
        <?php endif; ?>
      </form>
    <?php elseif ($courseId > 0 && $batch !== '' && !$grid): ?>
      <div class="alert alert-warning mt-3 mb-0">No active students found for this course + batch.</div>
    <?php else: ?>
      <div class="text-muted small mt-3"><i class="fa-solid fa-circle-info me-1"></i>Select a course and batch to mark attendance.</div>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-header"><i class="fa-solid fa-clock-rotate-left me-2 text-primary"></i>Recent Attendance Records</div>
  <div class="table-responsive">
    <table class="table table-sm mb-0">
      <thead><tr><th>Date</th><th>Student</th><th>Course</th><th>Batch</th><th class="text-center">Status</th><th>Remarks</th></tr></thead>
      <tbody>
        <?php foreach ($recent as $r): ?>
          <tr>
            <td><?php echo format_date($r['att_date']); ?></td>
            <td class="fw-semibold"><?php echo h($r['full_name']); ?></td>
            <td><?php echo h($r['course_name']); ?></td>
            <td><?php echo h($r['batch'] ?: '—'); ?></td>
            <td class="text-center">
              <span class="badge bg-<?php echo $r['att_status'] === 'present' ? 'success' : ($r['att_status'] === 'leave' ? 'info' : 'danger'); ?>">
                <?php echo h(ucfirst($r['att_status'])); ?>
              </span>
            </td>
            <td class="text-muted small"><?php echo h($r['remarks'] ?: '—'); ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$recent): ?><tr><td colspan="6" class="text-center text-muted py-3">No attendance records yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
