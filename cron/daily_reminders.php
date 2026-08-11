<?php
/**
 * Aarya IMS — Automated overdue payment reminders (CLI cron job)
 *
 * Setup (daily, e.g. 9:00 AM):
 *   Linux/Mac:   crontab -e
 *                0 9 * * * php /path/to/aarya-ims/cron/daily_reminders.php >> /path/to/aarya-ims/cron/reminders.log 2>&1
 *   Windows/XAMPP: Task Scheduler → php.exe C:\xampp\htdocs\aarya-ims\cron\daily_reminders.php
 *
 * Behaviour: emails every overdue invoice whose balance > 0, at most once every 3 days per invoice.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script may only be run from the command line.');
}

require_once __DIR__ . '/../includes/mailer.php';

$stmt = db()->prepare(
    "SELECT i.id, i.invoice_no, i.due_date, i.total, i.paid_amount,
            s.full_name, s.email, c.name AS course_name
     FROM invoices i
     JOIN enrollments e ON e.id = i.enrollment_id
     JOIN students s ON s.id = e.student_id
     JOIN courses c ON c.id = e.course_id
     WHERE i.due_date < CURDATE()
       AND (i.total - i.paid_amount) > 0.004
       AND (i.last_reminded_at IS NULL OR i.last_reminded_at < NOW() - INTERVAL 3 DAY)"
);
$stmt->execute();
$due = $stmt->fetchAll();

$sent = 0;
$failed = 0;
$upd = db()->prepare('UPDATE invoices SET last_reminded_at = NOW() WHERE id = ?');

foreach ($due as $inv) {
    if (!$inv['email']) {
        continue; // no address on file — skip
    }
    $balance = (float)$inv['total'] - (float)$inv['paid_amount'];
    $body = email_template('Payment reminder — ' . $inv['invoice_no'],
        '<p>Dear ' . h($inv['full_name']) . ',</p>'
        . '<p>Your invoice <strong>' . h($inv['invoice_no']) . '</strong> for <strong>' . h($inv['course_name']) . '</strong>'
        . ' was due on <strong>' . format_date($inv['due_date']) . '</strong> and still has an outstanding balance of'
        . ' <strong>' . money($balance) . '</strong>.</p>'
        . '<p>Please arrange payment as soon as possible. If you have already paid, kindly ignore this message.</p>'
        . '<p>Thank you,<br>' . h(settings('institute_name', 'Aarya Institute')) . '</p>');

    if (send_email($inv['email'], 'Overdue payment reminder — ' . $inv['invoice_no'], $body)) {
        $upd->execute([(int)$inv['id']]);
        $sent++;
    } else {
        $failed++;
    }
}

echo '[' . date('Y-m-d H:i:s') . "] Overdue reminder run complete: $sent sent, $failed failed (of " . count($due) . " due invoices).\n";
