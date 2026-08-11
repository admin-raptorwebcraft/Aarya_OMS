<?php
/**
 * Aarya IMS: Smile Hospitality — authentication guard
 * Usage at the top of protected pages:
 *   require_once __DIR__ . '/includes/auth.php';
 *   require_login(['admin','staff']);   // allowed roles
 */

require_once __DIR__ . '/functions.php';

/**
 * Require an authenticated session; optionally restrict by role.
 * Students are only allowed into the student portal.
 */
function require_login(array $allowedRoles = ['admin', 'staff']): void
{
    $user = current_user();
    if (!$user) {
        redirect('login.php');
    }
    if (!in_array($user['role'], $allowedRoles, true)) {
        // Logged in but wrong role — send students to their portal.
        if ($user['role'] === 'student') {
            redirect('portal.php');
        }
        http_response_code(403);
        require __DIR__ . '/../403.php';
        exit;
    }
}

/**
 * Attempt login; returns the user row or null. Rate-limit aware.
 */
function attempt_login(string $username, string $password): ?array
{
    // simple brute-force throttle
    $key = 'login_attempts_' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $tries = (int)($_SESSION[$key] ?? 0);
    if ($tries >= 5) {
        $wait = 60;
        flash_set('danger', 'Too many failed attempts. Please wait ' . $wait . ' seconds and try again.');
        return null;
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE username = :u AND status = 1 LIMIT 1');
    $stmt->execute([':u' => $username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        unset($_SESSION[$key]);
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'       => (int)$user['id'],
            'full_name'=> $user['full_name'],
            'username' => $user['username'],
            'email'    => $user['email'],
            'role'     => $user['role'],
        ];
        log_audit('LOGIN', 'User ' . $user['username'] . ' logged in');
        return $user;
    }

    $_SESSION[$key] = $tries + 1;
    return null;
}

function logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
