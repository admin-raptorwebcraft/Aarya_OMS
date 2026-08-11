<?php
require_once __DIR__ . '/includes/auth.php';
if (current_user()) {
    redirect(current_user()['role'] === 'student' ? 'portal.php' : 'dashboard.php');
}
redirect('login.php');
