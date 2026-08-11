<?php
/**
 * Aarya IMS: Smile Hospitality — admin layout header (sidebar + topbar)
 * Expects: $pageTitle (string), $activeNav (string key)
 */
if (!isset($pageTitle)) { $pageTitle = 'Dashboard'; }
$user = current_user();
$roleBadge = ['admin' => 'bg-danger', 'staff' => 'bg-primary', 'student' => 'bg-success'];

$navItems = [
    ['key' => 'dashboard',   'label' => 'Dashboard',       'icon' => 'fa-gauge-high',        'href' => 'dashboard.php',  'roles' => ['admin', 'staff']],
    ['key' => 'courses',     'label' => 'Courses',         'icon' => 'fa-book-open',         'href' => 'courses.php',    'roles' => ['admin', 'staff']],
    ['key' => 'students',    'label' => 'Students',        'icon' => 'fa-users',             'href' => 'students.php',   'roles' => ['admin', 'staff']],
    ['key' => 'enrollments', 'label' => 'Enrollments',     'icon' => 'fa-user-graduate',     'href' => 'enrollments.php','roles' => ['admin', 'staff']],
    ['key' => 'attendance',  'label' => 'Attendance',      'icon' => 'fa-clipboard-check',   'href' => 'attendance.php', 'roles' => ['admin', 'staff']],
    ['key' => 'progress',    'label' => 'Progress',        'icon' => 'fa-chart-simple',      'href' => 'progress.php',   'roles' => ['admin', 'staff']],
    ['key' => 'inventory',   'label' => 'Inventory',       'icon' => 'fa-boxes-stacked',     'href' => 'inventory.php',  'roles' => ['admin', 'staff']],
    ['key' => 'fees',        'label' => 'Fees & Invoices', 'icon' => 'fa-money-bill-wave',   'href' => 'fees.php',       'roles' => ['admin', 'staff']],
    ['key' => 'reports',     'label' => 'Reports',         'icon' => 'fa-file-chart-column', 'href' => 'reports.php',    'roles' => ['admin', 'staff']],
    ['key' => 'settings',    'label' => 'Settings',        'icon' => 'fa-gear',              'href' => 'settings.php',   'roles' => ['admin']],
];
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
<body>

<!-- Sidebar -->
<aside class="sidebar" id="appSidebar">
  <div class="brand">
    <div class="logo-dot"><i class="fa-solid fa-user"></i></div>
    <div>
      <div class="brand-name">Aarya IMS</div>
      <div class="brand-sub">Smile Hospitality</div>
    </div>
  </div>

  <nav class="nav flex-column">
    <div class="nav-section">Main</div>
    <?php foreach ($navItems as $item):
        if (!in_array($user['role'], $item['roles'], true)) { continue; } ?>
      <a class="nav-link <?php echo $activeNav === $item['key'] ? 'active' : ''; ?>" href="<?php echo h($item['href']); ?>">
        <i class="fa-solid <?php echo h($item['icon']); ?>"></i><?php echo h($item['label']); ?>
      </a>
    <?php endforeach; ?>
  </nav>

  <div class="sidebar-footer">
    <i class="fa-solid fa-shield-halved me-1"></i> Secure connection enabled<br>
    &copy; 2026 Aarya Institute. All rights reserved.
  </div>
</aside>

<!-- Main -->
<div class="main-wrap">
  <div class="topbar">
    <div class="d-flex align-items-center gap-3">
      <button class="btn btn-light d-lg-none" id="sidebarToggle"><i class="fa-solid fa-bars"></i></button>
      <h5><?php echo h($pageTitle); ?></h5>
    </div>
    <div class="d-flex align-items-center gap-2">
      <span class="badge <?php echo $roleBadge[$user['role']] ?? 'bg-secondary'; ?>"><?php echo h(ucfirst($user['role'])); ?></span>
      <div class="text-end me-2 d-none d-sm-block">
        <div class="fw-semibold small"><?php echo h($user['full_name']); ?></div>
        <div class="text-muted" style="font-size:.72rem"><?php echo h($user['email']); ?></div>
      </div>
      <a href="profile.php" class="btn btn-sm btn-outline-secondary" title="My profile"><i class="fa-solid fa-user-gear"></i></a>
      <a href="logout.php" class="btn btn-sm btn-outline-danger" title="Logout"><i class="fa-solid fa-right-from-bracket"></i></a>
    </div>
  </div>

  <div class="content">
    <?php echo flash_render(); ?>
