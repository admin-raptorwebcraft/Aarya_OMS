<?php
/**
 * Aarya IMS — Enrollments (student → course)
 */
require_once __DIR__ . '/includes/auth.php';
require_login(['admin', 'staff']);

$statuses = ['pending', 'active', 'completed', 'dropped'];

/* ---------- POST actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $studentId  = (int)($_POST['student_id'] ?? 0);
        $courseId   = (int)($_POST['course_id'] ?? 0);
        $batch      = trim($_POST['batch'] ?? '');
        $start      = $_POST['start_date'] ?? null;
        $end        = $_POST['end_date'] ?? null;
        $status     = in_array($_POST['status'] ?? '', $statuses, true) ? $_POST['status'] : 'pending';

        if ($studentId <= 0 || $courseId <= 0) {
            flash_set('danger', 'Please select both a student and a course.');
        } elseif ($batch === '') {
            flash_set('danger', 'Batch name is required.');
        } else {
            // Prevent duplicate ACTIVE/PENDING enrollment of same student in same course
            $chk = db()->prepare(
                'SELECT COUNT(*) FROM enrollments WHERE student_id = :s AND course_id = :c AND status IN ("pending","active")'
            );
            $chk->execute([':s' => $studentId, ':c' => $courseId]);
            if ((int)$chk->fetchColumn() > 0) {
                flash_set('warning', 'This student already has an active/pending enrollment in this course.');
            } else {
                try {
                    $stmt = db()->prepare(
                        'INSERT INTO enrollments (student_id, course_id, batch, start_date, end_date, status, enrolled_by)
                         VALUES (?,?,?,?,?,?,?)'
                    );
                    $stmt->execute([$studentId, $courseId, $batch, $start, $end, $status, current_user()['id']]);
                    log_audit('ENROLL_ADD', 'Enrolled student ' . $studentId . ' into course ' . $courseId . ' (' . $batch . ')');
                    flash_set('success', 'Enrollment created. You can now generate an invoice from the Fees module.');
                } catch (PDOException $e) {
                    flash_set('danger', 'Enrollment failed (duplicate student + course + batch?).');
                }
            }
        }
        redirect('enrollments.php');
    }

    if ($action === 'status') {
        $id = (int)$_POST['id'];
        $st = in_array($_POST['status'] ?? '', $statuses, true) ? $_POST['status'] : 'active';
        $stmt = db()->prepare('UPDATE enrollments SET status = ? WHERE id = ?');
        $stmt->execute([$st, $id]);
        log_audit('ENROLL_STATUS', 'Enrollment ' . $id . ' -> ' . $st);
        flash_set('success', 'Enrollment status updated to ' . ucfirst($st) . '.');
        redirect('enrollments.php');
    }

    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $inv = db()->prepare('SELECT COUNT(*) FROM invoices WHERE enrollment_id = ?');
        $inv->execute([$id]);
        if ((int)$inv->fetchColumn() > 0) {
            flash_set('danger', 'Cannot delete: invoices exist for this enrollment. Mark it dropped instead.');
        } else {
            db()->prepare('DELETE FROM enrollments WHERE id = ?')->execute([$id]);
            log_audit('ENROLL_DELETE', 'Deleted enrollment ' . $id);
            flash_set('success', 'Enrollment deleted.');
        }
        redirect('enrollments.php');
    }
}

/* ---------- List data ---------- */
$fStatus = $_GET['status'] ?? '';
$fCourse = (int)($_GET['course'] ?? 0);
$sql = 'SELECT e.*, s.full_name, s.student_code, s.email, c.name AS course_name, c.department, c.fee AS course_fee,
               (SELECT COUNT(*) FROM attendance a WHERE a.enrollment_id = e.id) AS att_count
        FROM enrollments e
        JOIN students s ON s.id = e.student_id
        JOIN courses c  ON c.id = e.course_id
        WHERE 1=1';
$params = [];
if ($fStatus !== '') { $sql .= ' AND e.status = ?'; $params[] = $fStatus; }
if ($fCourse > 0)    { $sql .= ' AND e.course_id = ?'; $params[] = $fCourse; }
$sql .= ' ORDER BY e.created_at DESC, e.id DESC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$enrollments = $stmt->fetchAll();

$students = db()->query('SELECT id, student_code, full_name FROM students WHERE status = "active" ORDER BY full_name')->fetchAll();
$courses  = db()->query('SELECT id, name, course_code FROM courses WHERE status = 1 ORDER BY name')->fetchAll();

$pageTitle = 'Enrollments';
$activeNav = 'enrollments';
include __DIR__ . '/includes/header.php';
?>

<div class="card mb-4">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="fa-solid fa-user-graduate me-2 text-primary"></i>Enrollment List (<?php echo count($enrollments); ?>)</span>
    <div class="d-flex gap-2 flex-wrap">
      <form method="get" class="d-flex gap-2">
        <select name="status" class="form-select form-select-sm" style="max-width:150px">
          <option value="">All statuses</option>
          <?php foreach ($statuses as $s): ?>
            <option value="<?php echo $s; ?>" <?php echo $fStatus === $s ? 'selected' : ''; ?>><?php echo ucfirst($s); ?></option>
          <?php endforeach; ?>
        </select>
        <select name="course" class="form-select form-select-sm" style="max-width:210px">
          <option value="0">All courses</option>
          <?php foreach ($courses as $c): ?>
            <option value="<?php echo (int)$c['id']; ?>" <?php echo $fCourse === (int)$c['id'] ? 'selected' : ''; ?>><?php echo h($c['name']); ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn btn-sm btn-navy"><i class="fa-solid fa-filter"></i></button>
      </form>
      <button class="btn btn-sm btn-grad" data-bs-toggle="collapse" data-bs-target="#enrollForm">
        <i class="fa-solid fa-plus me-1"></i>New Enrollment
      </button>
    </div>
  </div>

  <div class="collapse" id="enrollForm">
    <div class="card-body border-bottom">
      <form method="post" action="enrollments.php">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="add">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Student *</label>
            <select name="student_id" class="form-select" required>
              <option value="">— Select student —</option>
              <?php foreach ($students as $s): ?>
                <option value="<?php echo (int)$s['id']; ?>"><?php echo h($s['student_code'] . ' — ' . $s['full_name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Course *</label>
            <select name="course_id" class="form-select" required>
              <option value="">— Select course —</option>
              <?php foreach ($courses as $c): ?>
                <option value="<?php echo (int)$c['id']; ?>"><?php echo h($c['name']); ?> (<?php echo h($c['course_code']); ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Batch *</label>
            <input type="text" class="form-control" name="batch" placeholder="e.g. Batch 2026-C" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Start Date</label>
            <input type="date" class="form-control" name="start_date">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">End Date</label>
            <input type="date" class="form-control" name="end_date">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Status</label>
            <select name="status" class="form-select">
              <option value="pending">Pending</option>
              <option value="active" selected>Active</option>
              <option value="completed">Completed</option>
              <option value="dropped">Dropped</option>
            </select>
          </div>
          <div class="col-md-3 d-flex align-items-end">
            <button class="btn btn-grad w-100"><i class="fa-solid fa-user-plus me-1"></i>Enroll Student</button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Student</th><th>Course</th><th>Batch</th><th>Period</th><th class="text-center">Attendance Days</th><th>Status</th><th class="text-end">Actions</th></tr>
      </thead>
      <tbody>
        <?php if (!$enrollments): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">No enrollments found.</td></tr>
        <?php endif; ?>
        <?php foreach ($enrollments as $e): ?>
          <tr>
            <td>
              <span class="fw-semibold"><?php echo h($e['full_name']); ?></span>
              <div class="text-muted small"><?php echo h($e['student_code']); ?></div>
            </td>
            <td>
              <?php echo h($e['course_name']); ?>
              <div class="text-muted small"><?php echo h($e['department']); ?> &middot; <?php echo money($e['course_fee']); ?></div>
            </td>
            <td><?php echo h($e['batch'] ?: '—'); ?></td>
            <td class="small"><?php echo format_date($e['start_date']); ?><br><?php echo format_date($e['end_date']); ?></td>
            <td class="text-center"><span class="badge bg-light text-dark border"><?php echo (int)$e['att_count']; ?></span></td>
            <td>
              <form method="post" action="enrollments.php" class="d-inline">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="status">
                <input type="hidden" name="id" value="<?php echo (int)$e['id']; ?>">
                <select name="status" class="form-select form-select-sm" style="width:130px" onchange="this.form.submit()">
                  <?php foreach ($statuses as $s): ?>
                    <option value="<?php echo $s; ?>" <?php echo $e['status'] === $s ? 'selected' : ''; ?>><?php echo ucfirst($s); ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
            </td>
            <td class="text-end">
              <a href="progress.php?enrollment=<?php echo (int)$e['id']; ?>" class="btn btn-sm btn-outline-info" title="Progress"><i class="fa-solid fa-chart-simple"></i></a>
              <a href="students.php?view=<?php echo (int)$e['student_id']; ?>" class="btn btn-sm btn-outline-secondary" title="Student profile"><i class="fa-solid fa-eye"></i></a>
              <form method="post" action="enrollments.php" class="d-inline" data-confirm="Delete this enrollment?">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int)$e['id']; ?>">
                <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
