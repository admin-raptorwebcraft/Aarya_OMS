<?php
/**
 * Aarya IMS — Student Progress Tracking
 * Board view: all enrollments with computed progress.
 * Detail view (?enrollment=ID): attendance %, assessments CRUD, overall progress.
 */
require_once __DIR__ . '/includes/auth.php';
require_login(['admin', 'staff']);

$types = ['assignment', 'exam', 'practical', 'project'];

/* ---------- POST actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $enrollId = (int)($_POST['enrollment_id'] ?? 0);

    if ($action === 'add_assessment') {
        $title  = trim($_POST['title'] ?? '');
        $type   = in_array($_POST['assess_type'] ?? '', $types, true) ? $_POST['assess_type'] : 'assignment';
        $score  = max(0, (float)($_POST['score'] ?? 0));
        $max    = max(1, (float)($_POST['max_score'] ?? 100));
        $date   = $_POST['assess_date'] ?? date('Y-m-d');
        $rem    = trim($_POST['remarks'] ?? '');

        if ($title === '' || $enrollId <= 0) {
            flash_set('danger', 'Assessment title is required.');
        } else {
            $stmt = db()->prepare(
                'INSERT INTO assessments (enrollment_id, title, assess_type, score, max_score, assess_date, remarks)
                 VALUES (?,?,?,?,?,?,?)'
            );
            $stmt->execute([$enrollId, $title, $type, $score, $max, $date, $rem]);
            log_audit('ASSESS_ADD', 'Added assessment "' . $title . '" to enrollment ' . $enrollId);
            flash_set('success', 'Assessment recorded.');
        }
        redirect('progress.php?enrollment=' . $enrollId);
    }

    if ($action === 'update_assessment') {
        $id = (int)$_POST['id'];
        $stmt = db()->prepare(
            'UPDATE assessments SET title=?, assess_type=?, score=?, max_score=?, assess_date=?, remarks=? WHERE id=?'
        );
        $stmt->execute([
            trim($_POST['title'] ?? ''),
            in_array($_POST['assess_type'] ?? '', $types, true) ? $_POST['assess_type'] : 'assignment',
            max(0, (float)($_POST['score'] ?? 0)),
            max(1, (float)($_POST['max_score'] ?? 100)),
            $_POST['assess_date'] ?? date('Y-m-d'),
            trim($_POST['remarks'] ?? ''),
            $id,
        ]);
        flash_set('success', 'Assessment updated.');
        redirect('progress.php?enrollment=' . $enrollId);
    }

    if ($action === 'delete_assessment') {
        db()->prepare('DELETE FROM assessments WHERE id = ?')->execute([(int)$_POST['id']]);
        flash_set('success', 'Assessment deleted.');
        redirect('progress.php?enrollment=' . $enrollId);
    }
}

/* ---------- Detail mode ---------- */
$detail = null;
if (isset($_GET['enrollment'])) {
    $stmt = db()->prepare(
        'SELECT e.*, s.full_name, s.student_code, s.email, s.phone, c.name AS course_name, c.department, c.duration_weeks
         FROM enrollments e
         JOIN students s ON s.id = e.student_id
         JOIN courses c ON c.id = e.course_id
         WHERE e.id = ?'
    );
    $stmt->execute([(int)$_GET['enrollment']]);
    $detail = $stmt->fetch() ?: null;

    if ($detail) {
        $prog = enrollment_progress($detail['id']);

        $stmt = db()->prepare(
            'SELECT att_status, COUNT(*) AS n FROM attendance WHERE enrollment_id = ? GROUP BY att_status'
        );
        $stmt->execute([$detail['id']]);
        $attSummary = [];
        foreach ($stmt->fetchAll() as $r) { $attSummary[$r['att_status']] = (int)$r['n']; }

        $stmt = db()->prepare('SELECT * FROM assessments WHERE enrollment_id = ? ORDER BY assess_date DESC, id DESC');
        $stmt->execute([$detail['id']]);
        $assessments = $stmt->fetchAll();
    }
}

/* ---------- Board data ---------- */
$fCourse = (int)($_GET['course'] ?? 0);
$sql = 'SELECT e.id, e.batch, e.status AS enroll_status, s.full_name, s.student_code, c.name AS course_name, c.department
        FROM enrollments e
        JOIN students s ON s.id = e.student_id
        JOIN courses c ON c.id = e.course_id
        WHERE e.status IN ("pending","active","completed")';
$params = [];
if ($fCourse > 0) { $sql .= ' AND e.course_id = ?'; $params[] = $fCourse; }
$sql .= ' ORDER BY e.status = "active" DESC, s.full_name';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$board = $stmt->fetchAll();

$boardProg = [];
foreach ($board as $row) {
    $boardProg[$row['id']] = enrollment_progress($row['id']);
}

$courses = db()->query('SELECT id, name FROM courses WHERE status = 1 ORDER BY name')->fetchAll();

$pageTitle = 'Student Progress';
$activeNav = 'progress';
include __DIR__ . '/includes/header.php';
?>

<?php if ($detail): ?>
  <!-- ============ DETAIL VIEW ============ -->
  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span><i class="fa-solid fa-chart-simple me-2 text-primary"></i>Progress — <?php echo h($detail['full_name']); ?></span>
      <a href="progress.php" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back to board</a>
    </div>
    <div class="card-body">
      <div class="row g-4">
        <div class="col-md-5">
          <div class="mb-3">
            <h6 class="fw-bold mb-1"><?php echo h($detail['course_name']); ?> <span class="badge bg-light text-dark border"><?php echo h($detail['batch'] ?: '—'); ?></span></h6>
            <div class="text-muted small"><?php echo h($detail['student_code']); ?> &middot; <?php echo h($detail['department']); ?> &middot;
              <?php echo format_date($detail['start_date']); ?> → <?php echo format_date($detail['end_date']); ?>
            </div>
            <span class="badge bg-<?php echo $detail['status'] === 'active' ? 'success' : ($detail['status'] === 'completed' ? 'primary' : 'warning text-dark'); ?> mt-2"><?php echo h(ucfirst($detail['status'])); ?></span>
          </div>

          <h6 class="fw-bold mb-2"><i class="fa-solid fa-calendar-check me-1 text-success"></i>Attendance Summary</h6>
          <div class="row text-center g-2 mb-3">
            <div class="col-3"><div class="border rounded p-2"><div class="fs-5 fw-bold text-success"><?php echo $attSummary['present'] ?? 0; ?></div><small class="text-muted">Present</small></div></div>
            <div class="col-3"><div class="border rounded p-2"><div class="fs-5 fw-bold text-danger"><?php echo $attSummary['absent'] ?? 0; ?></div><small class="text-muted">Absent</small></div></div>
            <div class="col-3"><div class="border rounded p-2"><div class="fs-5 fw-bold text-info"><?php echo $attSummary['leave'] ?? 0; ?></div><small class="text-muted">Leave</small></div></div>
            <div class="col-3"><div class="border rounded p-2"><div class="fs-5 fw-bold"><?php echo array_sum($attSummary); ?></div><small class="text-muted">Total</small></div></div>
          </div>

          <h6 class="fw-bold mb-2"><i class="fa-solid fa-gauge-high me-1 text-primary"></i>Overall Progress</h6>
          <?php $barColor = $prog['overall'] >= 75 ? 'bg-success' : ($prog['overall'] >= 50 ? '' : 'bg-danger'); ?>
          <div class="d-flex justify-content-between small mb-1">
            <span>Attendance (40%) — <strong><?php echo $prog['attendance']; ?>%</strong></span>
            <span>Assessments (60%) — <strong><?php echo $prog['assessment']; ?>%</strong></span>
          </div>
          <div class="progress" style="height:1.1rem">
            <div class="progress-bar <?php echo $barColor; ?>" style="width:<?php echo min(100, $prog['overall']); ?>%">
              <?php echo $prog['overall']; ?>%
            </div>
          </div>
          <div class="text-muted small mt-1">Overall = 40% attendance + 60% average assessment score.</div>
        </div>

        <div class="col-md-7">
          <h6 class="fw-bold mb-3"><i class="fa-solid fa-list-check me-1 text-primary"></i>Assessments</h6>

          <form method="post" action="progress.php" class="border rounded p-3 mb-3 bg-light">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="add_assessment">
            <input type="hidden" name="enrollment_id" value="<?php echo (int)$detail['id']; ?>">
            <div class="row g-2">
              <div class="col-md-4">
                <input type="text" name="title" class="form-control form-control-sm" placeholder="Assessment title *" required>
              </div>
              <div class="col-md-2">
                <select name="assess_type" class="form-select form-select-sm">
                  <?php foreach ($types as $t): ?><option value="<?php echo $t; ?>"><?php echo ucfirst($t); ?></option><?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-2">
                <input type="number" step="0.01" min="0" name="score" class="form-control form-control-sm" placeholder="Score" required>
              </div>
              <div class="col-md-2">
                <input type="number" step="0.01" min="1" name="max_score" class="form-control form-control-sm" value="100">
              </div>
              <div class="col-md-2">
                <input type="date" name="assess_date" class="form-control form-control-sm" value="<?php echo date('Y-m-d'); ?>">
              </div>
              <div class="col-md-12 d-flex gap-2">
                <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Remarks (optional)">
                <button class="btn btn-sm btn-grad text-nowrap"><i class="fa-solid fa-plus"></i> Add</button>
              </div>
            </div>
          </form>

          <div class="table-responsive">
            <table class="table table-sm align-middle">
              <thead><tr><th>Title</th><th>Type</th><th class="text-center">Score</th><th class="text-center">%</th><th>Date</th><th class="text-end">Actions</th></tr></thead>
              <tbody>
                <?php if (!$assessments): ?><tr><td colspan="6" class="text-center text-muted py-3">No assessments recorded yet.</td></tr><?php endif; ?>
                <?php foreach ($assessments as $a): ?>
                  <tr>
                    <td class="fw-semibold"><?php echo h($a['title']); ?>
                      <?php if ($a['remarks']): ?><div class="text-muted small"><?php echo h($a['remarks']); ?></div><?php endif; ?>
                    </td>
                    <td><span class="badge bg-light text-dark border"><?php echo h(ucfirst($a['assess_type'])); ?></span></td>
                    <td class="text-center"><?php echo rtrim(rtrim(number_format((float)$a['score'], 2), '0'), '.'); ?> / <?php echo rtrim(rtrim(number_format((float)$a['max_score'], 2), '0'), '.'); ?></td>
                    <td class="text-center">
                      <?php $pct = $a['max_score'] > 0 ? round($a['score'] / $a['max_score'] * 100) : 0; ?>
                      <span class="badge bg-<?php echo $pct >= 75 ? 'success' : ($pct >= 50 ? 'warning text-dark' : 'danger'); ?>"><?php echo $pct; ?>%</span>
                    </td>
                    <td class="small"><?php echo format_date($a['assess_date']); ?></td>
                    <td class="text-end">
                      <button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#editAssess<?php echo (int)$a['id']; ?>"><i class="fa-solid fa-pen"></i></button>
                      <form method="post" action="progress.php" class="d-inline" data-confirm="Delete this assessment?">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete_assessment">
                        <input type="hidden" name="enrollment_id" value="<?php echo (int)$detail['id']; ?>">
                        <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                        <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                      </form>
                    </td>
                  </tr>
                  <tr class="collapse" id="editAssess<?php echo (int)$a['id']; ?>">
                    <td colspan="6" class="p-2 bg-light">
                      <form method="post" action="progress.php" class="row g-2 align-items-end">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="update_assessment">
                        <input type="hidden" name="enrollment_id" value="<?php echo (int)$detail['id']; ?>">
                        <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                        <div class="col-md-3"><input type="text" name="title" class="form-control form-control-sm" value="<?php echo h($a['title']); ?>" required></div>
                        <div class="col-md-2">
                          <select name="assess_type" class="form-select form-select-sm">
                            <?php foreach ($types as $t): ?><option value="<?php echo $t; ?>" <?php echo $a['assess_type'] === $t ? 'selected' : ''; ?>><?php echo ucfirst($t); ?></option><?php endforeach; ?>
                          </select>
                        </div>
                        <div class="col-md-2"><input type="number" step="0.01" name="score" class="form-control form-control-sm" value="<?php echo h($a['score']); ?>" required></div>
                        <div class="col-md-2"><input type="number" step="0.01" name="max_score" class="form-control form-control-sm" value="<?php echo h($a['max_score']); ?>"></div>
                        <div class="col-md-2"><input type="date" name="assess_date" class="form-control form-control-sm" value="<?php echo h($a['assess_date']); ?>"></div>
                        <div class="col-md-3"><input type="text" name="remarks" class="form-control form-control-sm" value="<?php echo h($a['remarks'] ?? ''); ?>"></div>
                        <div class="col-md-2"><button class="btn btn-sm btn-grad w-100">Save</button></div>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- ============ BOARD VIEW ============ -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center gap-2">
    <span><i class="fa-solid fa-chart-column me-2 text-primary"></i>Progress Board (<?php echo count($board); ?>)</span>
    <form method="get" class="d-flex gap-2">
      <select name="course" class="form-select form-select-sm" style="max-width:220px" onchange="this.form.submit()">
        <option value="0">All courses</option>
        <?php foreach ($courses as $c): ?>
          <option value="<?php echo (int)$c['id']; ?>" <?php echo $fCourse === (int)$c['id'] ? 'selected' : ''; ?>><?php echo h($c['name']); ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Student</th><th>Course</th><th>Batch</th><th style="min-width:180px">Attendance</th><th style="min-width:180px">Assessments</th><th style="min-width:200px">Overall Progress</th><th class="text-end">Action</th></tr>
      </thead>
      <tbody>
        <?php if (!$board): ?><tr><td colspan="7" class="text-center text-muted py-4">No enrollments found.</td></tr><?php endif; ?>
        <?php foreach ($board as $row): $p = $boardProg[$row['id']]; ?>
          <tr>
            <td class="fw-semibold"><?php echo h($row['full_name']); ?>
              <div class="text-muted small"><?php echo h($row['student_code']); ?></div>
            </td>
            <td><?php echo h($row['course_name']); ?><div class="text-muted small"><?php echo h($row['department']); ?></div></td>
            <td><?php echo h($row['batch'] ?: '—'); ?></td>
            <td>
              <div class="progress mb-1"><div class="progress-bar bg-success" style="width:<?php echo $p['attendance']; ?>%"></div></div>
              <small class="text-muted"><?php echo $p['attendance']; ?>%</small>
            </td>
            <td>
              <div class="progress mb-1"><div class="progress-bar" style="width:<?php echo $p['assessment']; ?>%"></div></div>
              <small class="text-muted"><?php echo $p['assessment']; ?>%</small>
            </td>
            <td>
              <div class="progress mb-1" style="height:.9rem">
                <div class="progress-bar <?php echo $p['overall'] >= 75 ? 'bg-success' : ($p['overall'] >= 50 ? '' : 'bg-danger'); ?>" style="width:<?php echo min(100, $p['overall']); ?>%"><?php echo $p['overall']; ?>%</div>
              </div>
              <small class="text-muted"><?php echo $row['enroll_status']; ?></small>
            </td>
            <td class="text-end">
              <a href="progress.php?enrollment=<?php echo (int)$row['id']; ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-magnifying-glass-plus me-1"></i>Details</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
