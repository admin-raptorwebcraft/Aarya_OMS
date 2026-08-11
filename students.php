<?php
/**
 * Aarya IMS — Students (registration + profiles)
 */
require_once __DIR__ . '/includes/auth.php';
require_login(['admin', 'staff']);

$editStudent = null;
$viewStudent = null;

/* ---------- POST actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'update') {
        $id       = (int)($_POST['id'] ?? 0);
        $name     = trim($_POST['full_name'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');
        $address  = trim($_POST['address'] ?? '');
        $dob      = $_POST['dob'] ?? null;
        $guardian = trim($_POST['guardian_name'] ?? '');
        $gphone   = trim($_POST['guardian_phone'] ?? '');
        $status   = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

        if ($name === '') {
            flash_set('danger', 'Student full name is required.');
        } elseif ($action === 'add') {
            $code = 'STU-' . date('Y') . '-' . str_pad((int)db()->query('SELECT COALESCE(MAX(id),0)+1 FROM students')->fetchColumn(), 3, '0', STR_PAD_LEFT);
            $stmt = db()->prepare(
                'INSERT INTO students (student_code, full_name, email, phone, address, dob, guardian_name, guardian_phone, status)
                 VALUES (?,?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([$code, $name, $email, $phone, $address, $dob, $guardian, $gphone, $status]);
            log_audit('STUDENT_ADD', 'Added student ' . $name);
            flash_set('success', 'Student "' . $name . '" registered (Code: ' . $code . ').');
        } else {
            $stmt = db()->prepare(
                'UPDATE students SET full_name=?, email=?, phone=?, address=?, dob=?, guardian_name=?, guardian_phone=?, status=? WHERE id=?'
            );
            $stmt->execute([$name, $email, $phone, $address, $dob, $guardian, $gphone, $status, $id]);
            log_audit('STUDENT_UPDATE', 'Updated student id ' . $id);
            flash_set('success', 'Student updated successfully.');
        }
        redirect('students.php');
    }

    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $stmt = db()->prepare('SELECT COUNT(*) FROM enrollments WHERE student_id = ?');
        $stmt->execute([$id]);
        if ((int)$stmt->fetchColumn() > 0) {
            flash_set('danger', 'Cannot delete: this student has enrollments. Set them to inactive instead.');
        } else {
            db()->prepare('DELETE FROM students WHERE id = ?')->execute([$id]);
            log_audit('STUDENT_DELETE', 'Deleted student id ' . $id);
            flash_set('success', 'Student deleted.');
        }
        redirect('students.php');
    }
}

/* ---------- View / edit modes ---------- */
if (isset($_GET['view'])) {
    $stmt = db()->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([(int)$_GET['view']]);
    $viewStudent = $stmt->fetch() ?: null;
    if (!$viewStudent) { redirect('students.php'); }
}
if (isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['id'])) {
    $stmt = db()->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([(int)$_GET['id']]);
    $editStudent = $stmt->fetch() ?: null;
}

/* ---------- List data ---------- */
$search = trim($_GET['q'] ?? '');
$sql = 'SELECT s.*, (SELECT COUNT(*) FROM enrollments e WHERE e.student_id = s.id) AS enroll_count
        FROM students s WHERE 1=1';
$params = [];
if ($search !== '') {
    $sql .= ' AND (s.full_name LIKE ? OR s.student_code LIKE ? OR s.email LIKE ? OR s.phone LIKE ?)';
    array_push($params, "%$search%", "%$search%", "%$search%", "%$search%");
}
$sql .= ' ORDER BY s.created_at DESC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll();

$pageTitle = 'Students';
$activeNav = 'students';
include __DIR__ . '/includes/header.php';
?>

<?php if ($viewStudent): ?>
  <!-- ================= STUDENT PROFILE ================= -->
  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span><i class="fa-solid fa-user me-2 text-primary"></i>Student Profile</span>
      <div>
        <a href="students.php?action=edit&id=<?php echo (int)$viewStudent['id']; ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen me-1"></i>Edit</a>
        <a href="students.php" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
      </div>
    </div>
    <div class="card-body">
      <div class="row">
        <div class="col-md-4">
          <div class="text-center mb-3">
            <div style="width:88px;height:88px;border-radius:50%;background:linear-gradient(135deg,#0b1f3c,#1a4070);color:#fff;display:grid;place-items:center;margin:0 auto;font-size:2rem;font-weight:700">
              <?php echo h(strtoupper(substr($viewStudent['full_name'], 0, 1))); ?>
            </div>
            <h5 class="mt-3 mb-0 fw-bold"><?php echo h($viewStudent['full_name']); ?></h5>
            <span class="badge <?php echo $viewStudent['status'] === 'active' ? 'bg-success' : 'bg-secondary'; ?>"><?php echo h(ucfirst($viewStudent['status'])); ?></span>
          </div>
          <ul class="list-group list-group-flush small">
            <li class="list-group-item d-flex justify-content-between"><span class="text-muted">Student Code</span><strong><?php echo h($viewStudent['student_code']); ?></strong></li>
            <li class="list-group-item d-flex justify-content-between"><span class="text-muted">Email</span><span><?php echo h($viewStudent['email'] ?: '—'); ?></span></li>
            <li class="list-group-item d-flex justify-content-between"><span class="text-muted">Phone</span><span><?php echo h($viewStudent['phone'] ?: '—'); ?></span></li>
            <li class="list-group-item d-flex justify-content-between"><span class="text-muted">Address</span><span><?php echo h($viewStudent['address'] ?: '—'); ?></span></li>
            <li class="list-group-item d-flex justify-content-between"><span class="text-muted">Date of Birth</span><span><?php echo format_date($viewStudent['dob']); ?></span></li>
            <li class="list-group-item d-flex justify-content-between"><span class="text-muted">Guardian</span><span><?php echo h($viewStudent['guardian_name'] ?: '—'); ?></span></li>
            <li class="list-group-item d-flex justify-content-between"><span class="text-muted">Guardian Phone</span><span><?php echo h($viewStudent['guardian_phone'] ?: '—'); ?></span></li>
            <li class="list-group-item d-flex justify-content-between"><span class="text-muted">Registered</span><span><?php echo format_date($viewStudent['created_at']); ?></span></li>
          </ul>
        </div>
        <div class="col-md-8">
          <?php
          $stmt = db()->prepare(
              'SELECT e.id, e.batch, e.start_date, e.end_date, e.status, e.created_at,
                      c.name AS course_name, c.department, c.fee
               FROM enrollments e JOIN courses c ON c.id = e.course_id
               WHERE e.student_id = ? ORDER BY e.created_at DESC'
          );
          $stmt->execute([(int)$viewStudent['id']]);
          $enrollments = $stmt->fetchAll();
          ?>
          <h6 class="fw-bold mb-3">Enrollments (<?php echo count($enrollments); ?>)</h6>
          <?php if (!$enrollments): ?><p class="text-muted small">No enrollments yet.</p><?php endif; ?>
          <div class="table-responsive">
            <table class="table table-sm align-middle">
              <thead><tr><th>Course</th><th>Batch</th><th>Period</th><th>Status</th><th class="text-end">Invoice</th></tr></thead>
              <tbody>
                <?php foreach ($enrollments as $e): ?>
                  <tr>
                    <td class="fw-semibold"><?php echo h($e['course_name']); ?><div class="text-muted small"><?php echo h($e['department']); ?></div></td>
                    <td><?php echo h($e['batch'] ?: '—'); ?></td>
                    <td><?php echo format_date($e['start_date']); ?> → <?php echo format_date($e['end_date']); ?></td>
                    <td><span class="badge bg-<?php echo $e['status'] === 'active' ? 'success' : ($e['status'] === 'completed' ? 'primary' : 'warning text-dark'); ?>"><?php echo h(ucfirst($e['status'])); ?></span></td>
                    <td class="text-end">
                      <?php
                      $inv = db()->prepare('SELECT id, invoice_no, total, paid_amount, due_date FROM invoices WHERE enrollment_id = ? ORDER BY id DESC LIMIT 1');
                      $inv->execute([(int)$e['id']]);
                      $row = $inv->fetch();
                      ?>
                      <?php if ($row): ?><a href="invoice_print.php?id=<?php echo (int)$row['id']; ?>" class="small"><?php echo h($row['invoice_no']); ?></a><?php else: ?>—<?php endif; ?>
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

<!-- ================= LIST ================= -->
<div class="card">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="fa-solid fa-users me-2 text-primary"></i>Student List (<?php echo count($students); ?>)</span>
    <div class="d-flex gap-2">
      <form method="get" class="d-flex gap-2">
        <input type="text" name="q" class="form-control form-control-sm" placeholder="Search name / code / email" value="<?php echo h($search); ?>">
        <button class="btn btn-sm btn-navy"><i class="fa-solid fa-magnifying-glass"></i></button>
      </form>
      <button class="btn btn-sm btn-grad" data-bs-toggle="collapse" data-bs-target="#studentForm">
        <i class="fa-solid fa-plus me-1"></i><?php echo $editStudent ? 'Edit Student' : 'Add Student'; ?>
      </button>
    </div>
  </div>

  <?php if ($editStudent): ?>
    <div class="alert alert-info d-flex justify-content-between align-items-center m-3 mb-0">
      Editing: <strong><?php echo h($editStudent['full_name']); ?></strong>
      <a href="students.php" class="btn btn-sm btn-outline-secondary">Cancel edit</a>
    </div>
  <?php endif; ?>

  <div class="collapse <?php echo $editStudent ? 'show' : ''; ?>" id="studentForm">
    <div class="card-body border-bottom">
      <form method="post" action="students.php">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="<?php echo $editStudent ? 'update' : 'add'; ?>">
        <input type="hidden" name="id" value="<?php echo (int)($editStudent['id'] ?? 0); ?>">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Full Name *</label>
            <input type="text" class="form-control" name="full_name" value="<?php echo h($editStudent['full_name'] ?? ''); ?>" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Email</label>
            <input type="email" class="form-control" name="email" value="<?php echo h($editStudent['email'] ?? ''); ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Phone</label>
            <input type="text" class="form-control" name="phone" value="<?php echo h($editStudent['phone'] ?? ''); ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Address</label>
            <input type="text" class="form-control" name="address" value="<?php echo h($editStudent['address'] ?? ''); ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Date of Birth</label>
            <input type="date" class="form-control" name="dob" value="<?php echo h($editStudent['dob'] ?? ''); ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Status</label>
            <select name="status" class="form-select">
              <option value="active" <?php echo ($editStudent['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>>Active</option>
              <option value="inactive" <?php echo ($editStudent['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Guardian Name</label>
            <input type="text" class="form-control" name="guardian_name" value="<?php echo h($editStudent['guardian_name'] ?? ''); ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Guardian Phone</label>
            <input type="text" class="form-control" name="guardian_phone" value="<?php echo h($editStudent['guardian_phone'] ?? ''); ?>">
          </div>
          <div class="col-md-12">
            <button class="btn btn-grad"><?php echo $editStudent ? '<i class="fa-solid fa-floppy-disk me-1"></i>Update Student' : '<i class="fa-solid fa-user-plus me-1"></i>Register Student'; ?></button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Code</th><th>Student</th><th>Contact</th><th>Guardian</th><th class="text-center">Enrollments</th><th class="text-center">Status</th><th class="text-end">Actions</th></tr>
      </thead>
      <tbody>
        <?php if (!$students): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">No students found.</td></tr>
        <?php endif; ?>
        <?php foreach ($students as $s): ?>
          <tr>
            <td><span class="badge bg-light text-dark border"><?php echo h($s['student_code']); ?></span></td>
            <td class="fw-semibold"><?php echo h($s['full_name']); ?></td>
            <td class="small"><?php echo h($s['email'] ?: '—'); ?><br><?php echo h($s['phone'] ?: '—'); ?></td>
            <td class="small"><?php echo h($s['guardian_name'] ?: '—'); ?><?php echo $s['guardian_phone'] ? '<br>' . h($s['guardian_phone']) : ''; ?></td>
            <td class="text-center"><span class="badge bg-light text-dark border"><?php echo (int)$s['enroll_count']; ?></span></td>
            <td class="text-center"><span class="badge <?php echo $s['status'] === 'active' ? 'bg-success' : 'bg-secondary'; ?>"><?php echo h(ucfirst($s['status'])); ?></span></td>
            <td class="text-end">
              <a href="students.php?view=<?php echo (int)$s['id']; ?>" class="btn btn-sm btn-outline-info" title="View profile"><i class="fa-solid fa-eye"></i></a>
              <a href="students.php?action=edit&id=<?php echo (int)$s['id']; ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen"></i></a>
              <form method="post" action="students.php" class="d-inline" data-confirm="Delete this student?">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int)$s['id']; ?>">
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
