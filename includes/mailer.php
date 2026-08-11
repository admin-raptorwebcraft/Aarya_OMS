<?php
/**
 * Aarya IMS: Smile Hospitality — email dispatcher
 * Uses PHP mail() (sendmail) and records every attempt in email_log.
 * For production SMTP (Gmail etc.), replace the body of send_email()
 * with PHPMailer/SwiftMailer using settings stored in the settings table.
 */

require_once __DIR__ . '/functions.php';

function send_email(string $to, string $subject, string $body): bool
{
    $fromName  = settings('institute_name', 'Aarya Institute');
    $fromEmail = settings('email_from', 'no-reply@aarya-ims.com');
    $subject   = '[' . settings('system_name', 'Aarya IMS') . '] ' . $subject;

    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: " . $fromName . " <" . $fromEmail . ">\r\n";
    $headers .= "X-Mailer: Aarya-IMS/1.0\r\n";

    $ok = false;
    $error = null;
    if (function_exists('mail')) {
        try {
            $ok = @mail($to, $subject, $body, $headers);
            if (!$ok) {
                $error = 'PHP mail() returned false';
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    } else {
        $error = 'mail() is not available on this server';
    }

    // Persist every notification attempt
    try {
        $stmt = db()->prepare(
            'INSERT INTO email_log (recipient, subject, body, status, error) VALUES (:to, :sub, :body, :st, :err)'
        );
        $stmt->execute([
            ':to'   => $to,
            ':sub'  => $subject,
            ':body' => $body,
            ':st'   => $ok ? 'sent' : 'failed',
            ':err'  => $error,
        ]);
    } catch (Exception $e) {
        // never break the main flow because logging failed
    }

    return $ok;
}

/** Standard branded HTML email wrapper. */
function email_template(string $heading, string $content): string
{
    $name = h(settings('institute_name', 'Aarya Institute'));
    $addr = h(settings('address', ''));
    $phone = h(settings('phone', ''));
    return '<div style="font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;border:1px solid #e3e8f0;border-radius:8px;overflow:hidden">'
        . '<div style="background:#0b1f3c;color:#fff;padding:18px 24px">'
        . '<strong style="font-size:17px">' . h(settings('system_name', 'Aarya IMS: Smile Hospitality')) . '</strong><br>'
        . '<span style="font-size:12px;color:#9fc4f0">' . $name . '</span></div>'
        . '<div style="padding:24px">'
        . '<h3 style="color:#0b1f3c;margin-top:0">' . h($heading) . '</h3>'
        . $content
        . '</div>'
        . '<div style="background:#f4f7fb;padding:12px 24px;font-size:12px;color:#667;text-align:center">'
        . $name . ($addr ? ' &middot; ' . $addr : '') . ($phone ? ' &middot; ' . $phone : '')
        . '<br>&copy; ' . date('Y') . ' Aarya Institute. All rights reserved.</div></div>';
}
