<?php
/**
 * Aarya IMS: Smile Hospitality — shared helpers
 * Security conventions used across the whole app:
 *  - PDO prepared statements for EVERY query
 *  - h() for HTML output escaping
 *  - CSRF token on every POST form
 *  - password_hash() / password_verify()
 */

require_once __DIR__ . '/../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ---------------- Settings ---------------- */

function settings(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $stmt = db()->query('SELECT setting_key, setting_value FROM settings');
            foreach ($stmt->fetchAll() as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Exception $e) {
            $cache = [];
        }
    }
    return array_key_exists($key, $cache) ? $cache[$key] : $default;
}

/* ---------------- Output escaping ---------------- */

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function money($amount): string
{
    return settings('currency', 'NPR ') . number_format((float)$amount, 2);
}

/* ---------------- CSRF protection ---------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(400);
        die('Invalid security token. Please go back, refresh the page and try again.');
    }
}

/* ---------------- Flash messages ---------------- */

function flash_set(string $type, string $msg): void
{
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function flash_get(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function flash_render(): string
{
    $f = flash_get();
    if (!$f) {
        return '';
    }
    $map = ['success' => 'alert-success', 'danger' => 'alert-danger', 'warning' => 'alert-warning', 'info' => 'alert-info'];
    $cls = $map[$f['type']] ?? 'alert-info';
    return '<div class="alert ' . $cls . ' alert-dismissible fade show" role="alert">'
        . h($f['msg'])
        . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
}

/* ---------------- Redirect / misc ---------------- */

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function format_date(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date('d M Y', $ts) : h($date);
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/* ---------------- Audit log ---------------- */

function log_audit(string $action, string $details = ''): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO audit_log (user_id, action, details, ip) VALUES (:uid, :action, :details, :ip)'
        );
        $stmt->execute([
            ':uid'     => current_user()['id'] ?? null,
            ':action'  => $action,
            ':details' => $details,
            ':ip'      => $_SERVER['REMOTE_ADDR'] ?? '',
        ]);
    } catch (Exception $e) {
        // audit logging must never break the main flow
    }
}

/* ---------------- CSV export ---------------- */

function csv_export(string $filename, array $headers, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

/* ---------------- Invoice status (derived) ---------------- */

function invoice_status(array $inv): string
{
    $balance = (float)$inv['total'] - (float)$inv['paid_amount'];
    if ($balance <= 0) {
        return 'paid';
    }
    if (strtotime($inv['due_date']) < strtotime(date('Y-m-d'))) {
        return 'overdue';
    }
    return $inv['paid_amount'] > 0 ? 'partial' : 'unpaid';
}

function invoice_status_badge(string $status): string
{
    $map = [
        'paid'    => 'bg-success',
        'unpaid'  => 'bg-warning text-dark',
        'partial' => 'bg-info text-dark',
        'overdue' => 'bg-danger',
    ];
    $label = ucfirst($status);
    return '<span class="badge ' . ($map[$status] ?? 'bg-secondary') . '">' . $label . '</span>';
}

function invoice_balance(array $inv): float
{
    return max(0, (float)$inv['total'] - (float)$inv['paid_amount']);
}

/* ---------------- Enrollment progress computation ---------------- */

/**
 * Returns [attendance_pct, assessment_avg, overall_pct] for an enrollment.
 * Overall = 40% attendance + 60% assessment average.
 */
function enrollment_progress(int $enrollmentId): array
{
    $att = db()->prepare(
        'SELECT COUNT(*) AS total, SUM(att_status = "present") AS present
         FROM attendance WHERE enrollment_id = :eid'
    );
    $att->execute([':eid' => $enrollmentId]);
    $a = $att->fetch();
    $total = (int)$a['total'];
    $present = (int)$a['present'];
    $attPct = $total > 0 ? round($present / $total * 100, 1) : 0;

    $as = db()->prepare(
        'SELECT AVG(score / max_score * 100) AS avg_pct FROM assessments WHERE enrollment_id = :eid'
    );
    $as->execute([':eid' => $enrollmentId]);
    $avgPct = round((float)$as->fetchColumn(), 1);

    $overall = round($attPct * 0.4 + $avgPct * 0.6, 1);

    return ['attendance' => $attPct, 'assessment' => $avgPct, 'overall' => $overall];
}
