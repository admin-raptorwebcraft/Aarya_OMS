<?php
/**
 * Aarya IMS — Courses (Hotel + Restaurant training curriculum)
 */
require_once __DIR__ . '/includes/auth.php';
require_login(['admin', 'staff']);

$departments = ['Hotel Operations', 'Restaurant & Culinary', 'Bakery & Patisserie', 'Media & Content'];
$editCourse = null;

/* ---------- POST actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'update') {
        $id         = (int)($_POST['id'] ?? 0);
        $code       = trim($_POST['course_code'] ?? '');
        $name       = trim($_POST['name'] ?? '');
        $dept       = in_array($_POST['department'] ?? '', $departments, true) ? $_POST['department'] : 'Hotel Operations';
        $weeks      = max(1, (int)($_POST['duration_weeks'] ?? 1));
        $fee        = max(0, (float)($_POST['fee'] ?? 0));
        $desc       = trim($_POST['description'] ?? '');
        $status     = isset($_POST['status']) ? 1 : 0;

        if ($code === '' || $name === '') {
            flash_set('danger', 'Course code and name are required.');
        } elseif ($action === 'add') {
            $stmt = db()->prepare('INSERT INTO courses (course_code, name, department, duration_weeks, fee, description, status) VALUES (?,?,?,?,?,?,?)');
            $stmt->execute([$code, $name, $dept, $weeks, $fee, $desc, $status]);
            log_audit('COURSE_ADD', 'Added course ' . $name);
            flash_set('success', 'Course "' . $name . '" added successfully.');
        } else {
            $stmt = db()->prepare('UPDATE courses SET course_code=?, name=?, department=?, duration_weeks=?, fee=?, description=?, status=? WHERE id=?');
            $stmt->execute([$code, $name, $dept, $weeks, $fee, $desc, $status, $id]);
            log_audit('COURSE_UPDATE', 'Updated course id ' . $id);
            flash_set('success', 'Course updated successfully.');
        }
        redirect('courses.php');
    }

    if ($action === 'toggle') {
        $stmt = db()->prepare('UPDATE courses SET status = 1 - status WHERE id = ?');
        $stmt->execute([(int)$_POST['id']]);
        redirect('courses.php');
    }

    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $stmt = db()->prepare('SELECT COUNT(*) FROM enrollments WHERE course_id = ?');
        $stmt->execute([$id]);
        if ((int)$stmt->fetchColumn() > 0) {
            flash_set('danger', 'Cannot delete: this course has enrollments. Deactivate it instead.');
        } else {
            db()->prepare('DELETE FROM courses WHERE id = ?')->execute([$id]);
            log_audit('COURSE_DELETE', 'Deleted course id ' . $id);
            flash_set('success', 'Course deleted.');
        }
        redirect('courses.php');
    }
}

/* ---------- Edit mode ---------- */
if (isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['id'])) {
    $stmt = db()->prepare('SELECT * FROM courses WHERE id = ?');
    $stmt->execute([(int)$_GET['id']]);
    $editCourse = $stmt->fetch() ?: null;
}

/* ---------- List data ---------- */
$search = trim($_GET['q'] ?? '');
$dept   = $_GET['dept'] ?? '';
$sql = 'SELECT c.*,
               (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS enroll_count
        FROM courses c WHERE 1=1';
$params = [];
if ($search !== '') { $sql .= ' AND (c.name LIKE ? OR c.course_code LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($dept !== '')   { $sql .= ' AND c.department = ?'; $params[] = $dept; }
$sql .= ' ORDER BY c.department, c.name';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$courses = $stmt->fetchAll();

$pageTitle = 'Courses';
$activeNav = 'courses';
include __DIR__ . '/includes/header.php';
?>

<div class="card mb-4">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="fa-solid fa-book-open me-2 text-primary"></i>Course List (<?php echo count($courses); ?>)</span>
    <div class="d-flex gap-2 flex-wrap">
      <form method="get" class="d-flex gap-2">
        <input type="text" name="q" class="form-control form-control-sm" placeholder="Search name / code" value="<?php echo h($search); ?>">
        <select name="dept" class="form-select form-select-sm" style="max-width:210px">
          <option value="">All departments</option>
          <?php foreach ($departments as $d): ?>
            <option value="<?php echo h($d); ?>" <?php echo $dept === $d ? 'selected' : ''; ?>><?php echo h($d); ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn btn-sm btn-navy"><i class="fa-solid fa-magnifying-glass"></i></button>
      </form>
      <button class="btn btn-sm btn-grad" data-bs-toggle="collapse" data-bs-target="#courseForm">
        <i class="fa-solid fa-plus me-1"></i><?php echo $editCourse ? 'Edit Course' : 'Add Course'; ?>
      </button>
    </div>
  </div>

  <?php if ($editCourse): ?>
    <div class="alert alert-info d-flex justify-content-between align-items-center m-3 mb-0">
      Editing: <strong><?php echo h($editCourse['name']); ?></strong>
      <a href="courses.php" class="btn btn-sm btn-outline-secondary">Cancel edit</a>
    </div>
  <?php endif; ?>

  <div class="collapse <?php echo $editCourse ? 'show' : ''; ?>" id="courseForm">
    <div class="card-body border-bottom">
      <form method="post" action="courses.php">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="<?php echo $editCourse ? 'update' : 'add'; ?>">
        <input type="hidden" name="id" value="<?php echo (int)($editCourse['id'] ?? 0); ?>">
        <div class="row g-3">
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Course Code</label>
            <input type="text" class="form-control" name="course_code" value="<?php echo h($editCourse['course_code'] ?? ''); ?>" placeholder="CRS-001" required>
          </div>
          <div class="col-md-5">
            <label class="form-label small fw-semibold">Course Name</label>
            <input type="text" class="form-control" name="name" value="<?php echo h($editCourse['name'] ?? ''); ?>" placeholder="e.g. Cook" required>
          </div>
          <div class="col-md-2">
            <label class="form-label small fw-semibold">Department</label>
            <select name="department" class="form-select">
              <?php foreach ($departments as $d): ?>
                <option value="<?php echo h($d); ?>" <?php echo ($editCourse['department'] ?? '') === $d ? 'selected' : ''; ?>><?php echo h($d); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label small fw-semibold">Duration (wks)</label>
            <input type="number" min="1" class="form-control" name="duration_weeks" value="<?php echo h($editCourse['duration_weeks'] ?? 4); ?>" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Course Fee (<?php echo h(settings('currency', 'NPR ')); ?>)</label>
            <input type="number" step="0.01" min="0" class="form-control" name="fee" value="<?php echo h($editCourse['fee'] ?? 0); ?>" required>
          </div>
          <div class="col-md-7">
            <label class="form-label small fw-semibold">Description</label>
            <input type="text" class="form-control" name="description" value="<?php echo h($editCourse['description'] ?? ''); ?>" placeholder="Short description">
          </div>
          <div class="col-md-2 d-flex align-items-end">
            <div class="form-check form-switch mb-1">
              <input class="form-check-input" type="checkbox" name="status" id="courseStatus" <?php echo ($editCourse['status'] ?? 1) ? 'checked' : ''; ?>>
              <label class="form-check-label small" for="courseStatus">Active</label>
            </div>
          </div>
          <div class="col-md-12">
            <button class="btn btn-grad"><?php echo $editCourse ? '<i class="fa-solid fa-floppy-disk me-1"></i>Update Course' : '<i class="fa-solid fa-plus me-1"></i>Add Course'; ?></button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead>
        <tr>
          <th>Code</th><th>Course</th><th>Department</th><th>Duration</th><th>Fee</th>
          <th class="text-center">Enrollments</th><th class="text-center">Status</th><th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$courses): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">No courses found.</td></tr>
        <?php endif; ?>
        <?php foreach ($courses as $c): ?>
          <tr>
            <td><span class="badge bg-light text-dark border"><?php echo h($c['course_code']); ?></span></td>
            <td class="fw-semibold"><?php echo h($c['name']); ?>
              <?php if ($c['description']): ?><div class="text-muted small" style="max-width:340px"><?php echo h($c['description']); ?></div><?php endif; ?>
            </td>
            <td><?php echo h($c['department']); ?></td>
            <td><?php echo (int)$c['duration_weeks']; ?> weeks</td>
            <td class="fw-semibold"><?php echo money($c['fee']); ?></td>
            <td class="text-center"><span class="badge bg-light text-dark border"><?php echo (int)$c['enroll_count']; ?></span></td>
            <td class="text-center">
              <form method="post" action="courses.php" class="d-inline">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                <button class="btn btn-sm <?php echo $c['status'] ? 'btn-success' : 'btn-secondary'; ?>">
                  <?php echo $c['status'] ? 'Active' : 'Inactive'; ?>
                </button>
              </form>
            </td>
            <td class="text-end">
              <a href="courses.php?action=edit&id=<?php echo (int)$c['id']; ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen"></i></a>
              <form method="post" action="courses.php" class="d-inline" data-confirm="Delete this course?">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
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
