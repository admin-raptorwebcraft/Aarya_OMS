<?php
/**
 * Aarya IMS — Fee management, invoices & payments
 * Includes automated email notifications (invoice issued / payment receipt / overdue reminder).
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mailer.php';
require_login(['admin', 'staff']);

$methods = ['cash', 'card', 'bank', 'online'];

/* ---------- POST actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $uid = current_user()['id'];

    /* ---- Create invoice from enrollment ---- */
    if ($action === 'create_invoice') {
        $enrollId = (int)($_POST['enrollment_id'] ?? 0);
        $discount = max(0, (float)($_POST['discount'] ?? 0));
        $taxRate  = max(0, (float)($_POST['tax_rate'] ?? (float)settings('tax_rate', 0)));
        $notes    = trim($_POST['notes'] ?? '');
        $issueDate = $_POST['issue_date'] ?? date('Y-m-d');
        $dueDate   = $_POST['due_date'] ?? date('Y-m-d', strtotime($issueDate . ' +15 days'));

        // load enrollment + course fee + student
        $stmt = db()->prepare(
            'SELECT e.*, c.name AS course_name, c.fee AS course_fee, s.full_name, s.email
             FROM enrollments e
             JOIN courses c ON c.id = e.course_id
             JOIN students s ON s.id = e.student_id
             WHERE e.id = ?'
        );
        $stmt->execute([$enrollId]);
        $enr = $stmt->fetch();

        if (!$enr) {
            flash_set('danger', 'Enrollment not found.');
        } else {
            $dup = db()->prepare('SELECT COUNT(*) FROM invoices WHERE enrollment_id = ?');
            $dup->execute([$enrollId]);
            if ((int)$dup->fetchColumn() > 0) {
                flash_set('warning', 'This enrollment already has an invoice. Record additional payments on the existing invoice instead.');
            } else {
                $regFee   = (float)settings('registration_fee', 50);
                $subtotal = (float)$enr['course_fee'] + $regFee;
                $taxAmt   = round(($subtotal - $discount) * $taxRate / 100, 2);
                $total    = round($subtotal - $discount + $taxAmt, 2);

                $seq = (int)db()->query('SELECT COALESCE(MAX(id),0)+1 FROM invoices')->fetchColumn();
                $invNo = 'INV-' . date('Ymd') . '-' . str_pad($seq, 4, '0', STR_PAD_LEFT);

                try {
                    db()->beginTransaction();
                    $stmt = db()->prepare(
                        'INSERT INTO invoices (invoice_no, enrollment_id, issue_date, due_date, subtotal, discount, tax_rate, tax_amount, total, notes)
                         VALUES (?,?,?,?,?,?,?,?,?,?)'
                    );
                    $stmt->execute([$invNo, $enrollId, $issueDate, $dueDate, $subtotal, $discount, $taxRate, $taxAmt, $total, $notes]);
                    $invId = (int)db()->lastInsertId();

                    $stmt = db()->prepare('INSERT INTO invoice_items (invoice_id, description, amount) VALUES (?,?,?)');
                    $stmt->execute([$invId, 'Course Fee - ' . $enr['course_name'], (float)$enr['course_fee']]);
                    if ($regFee > 0) { $stmt->execute([$invId, 'Registration Fee', $regFee]); }
                    db()->commit();

                    log_audit('INVOICE_CREATE', 'Invoice ' . $invNo . ' for enrollment ' . $enrollId);

                    // Automated notification: invoice issued
                    if ($enr['email']) {
                        $body = email_template('Invoice ' . $invNo . ' issued',
                            '<p>Dear ' . h($enr['full_name']) . ',</p>'
                            . '<p>An invoice has been issued for your enrollment in <strong>' . h($enr['course_name']) . '</strong>.</p>'
                            . '<table cellpadding="6" style="border-collapse:collapse;font-size:13px;width:100%">'
                            . '<tr><td style="border:1px solid #e3e8f0">Invoice No.</td><td style="border:1px solid #e3e8f0"><strong>' . $invNo . '</strong></td></tr>'
                            . '<tr><td style="border:1px solid #e3e8f0">Issue Date</td><td style="border:1px solid #e3e8f0">' . format_date($issueDate) . '</td></tr>'
                            . '<tr><td style="border:1px solid #e3e8f0">Due Date</td><td style="border:1px solid #e3e8f0">' . format_date($dueDate) . '</td></tr>'
                            . '<tr><td style="border:1px solid #e3e8f0">Total Amount</td><td style="border:1px solid #e3e8f0"><strong>' . money($total) . '</strong></td></tr>'
                            . '</table>'
                            . '<p style="margin-top:16px">Please make the payment by the due date. You can view your invoice in the student portal.</p>');
                        send_email($enr['email'], 'Invoice ' . $invNo . ' issued', $body);
                    }
                    flash_set('success', 'Invoice ' . $invNo . ' created' . ($enr['email'] ? ' and emailed to the student.' : '.'));
                } catch (Exception $e) {
                    db()->rollBack();
                    flash_set('danger', 'Invoice creation failed: ' . $e->getMessage());
                }
            }
        }
        redirect('fees.php');
    }

    /* ---- Record payment ---- */
    if ($action === 'payment') {
        $invId  = (int)($_POST['invoice_id'] ?? 0);
        $amount = max(0.01, (float)($_POST['amount'] ?? 0));
        $method = in_array($_POST['pay_method'] ?? '', $methods, true) ? $_POST['pay_method'] : 'cash';
        $ref    = trim($_POST['reference'] ?? '');
        $paidAt = $_POST['paid_at'] ?? date('Y-m-d H:i:s');
        $note   = trim($_POST['note'] ?? '');

        $stmt = db()->prepare(
            'SELECT i.*, e.id AS enrollment_id, s.full_name, s.email, c.name AS course_name
             FROM invoices i
             JOIN enrollments e ON e.id = i.enrollment_id
             JOIN students s ON s.id = e.student_id
             JOIN courses c ON c.id = e.course_id
             WHERE i.id = ?'
        );
        $stmt->execute([$invId]);
        $inv = $stmt->fetch();
        if (!$inv) { flash_set('danger', 'Invoice not found.'); redirect('fees.php'); }

        $balance = (float)$inv['total'] - (float)$inv['paid_amount'];
        if ($amount > $balance) {
            flash_set('danger', 'Payment exceeds outstanding balance (' . money($balance) . ').');
        } else {
            $stmt = db()->prepare(
                'INSERT INTO payments (invoice_id, amount, pay_method, reference, received_by, paid_at, note) VALUES (?,?,?,?,?,?,?)'
            );
            $stmt->execute([$invId, $amount, $method, $ref, $uid, $paidAt, $note]);
            db()->prepare('UPDATE invoices SET paid_amount = paid_amount + ? WHERE id = ?')->execute([$amount, $invId]);

            $newPaid = (float)$inv['paid_amount'] + $amount;
            $remaining = round((float)$inv['total'] - $newPaid, 2);
            log_audit('PAYMENT_ADD', money($amount) . ' on invoice ' . $inv['invoice_no']);

            // Automated notification: payment receipt
            if ($inv['email']) {
                $body = email_template('Payment received — ' . $inv['invoice_no'],
                    '<p>Dear ' . h($inv['full_name']) . ',</p>'
                    . '<p>We have received your payment of <strong>' . money($amount) . '</strong> via <strong>' . strtoupper($method) . '</strong>'
                    . ($ref ? ' (Ref: ' . h($ref) . ')' : '') . ' for invoice <strong>' . h($inv['invoice_no']) . '</strong>.</p>'
                    . '<p>Total invoice: ' . money($inv['total']) . '<br>'
                    . 'Amount paid: ' . money($newPaid) . '<br>'
                    . ($remaining > 0 ? 'Balance remaining: <strong>' . money($remaining) . '</strong>' : 'This invoice is now fully paid. Thank you!') . '</p>');
                send_email($inv['email'], 'Payment received for invoice ' . $inv['invoice_no'], $body);
            }
            flash_set('success', 'Payment of ' . money($amount) . ' recorded' . ($remaining > 0 ? '. Balance remaining: ' . money($remaining) : ' — invoice fully paid.'));
        }
        redirect('fees.php');
    }

    /* ---- Overdue reminder email ---- */
    if ($action === 'remind') {
        $invId = (int)$_POST['invoice_id'];
        $stmt = db()->prepare(
            'SELECT i.*, s.full_name, s.email, c.name AS course_name
             FROM invoices i JOIN enrollments e ON e.id = i.enrollment_id
             JOIN students s ON s.id = e.student_id JOIN courses c ON c.id = e.course_id
             WHERE i.id = ?'
        );
        $stmt->execute([$invId]);
        $inv = $stmt->fetch();
        if ($inv && $inv['email']) {
            $bal = (float)$inv['total'] - (float)$inv['paid_amount'];
            $body = email_template('Payment reminder — ' . $inv['invoice_no'],
                '<p>Dear ' . h($inv['full_name']) . ',</p>'
                . '<p>This is a friendly reminder that invoice <strong>' . h($inv['invoice_no']) . '</strong>'
                . ' (' . h($inv['course_name']) . ') has an outstanding balance of <strong>' . money($bal) . '</strong>,'
                . ' due on <strong>' . format_date($inv['due_date']) . '</strong>.</p>'
                . '<p>Please settle the balance at your earliest convenience. Thank you for your cooperation.</p>');
            send_email($inv['email'], 'Payment reminder for invoice ' . $inv['invoice_no'], $body);
            db()->prepare('UPDATE invoices SET last_reminded_at = NOW() WHERE id = ?')->execute([$invId]);
            log_audit('INVOICE_REMIND', 'Reminder sent for ' . $inv['invoice_no']);
            flash_set('success', 'Reminder email sent for ' . $inv['invoice_no'] . '.');
        } else {
            flash_set('warning', 'Student has no email address on file — reminder not sent.');
        }
        redirect('fees.php');
    }

    /* ---- Delete invoice (only if no payments) ---- */
    if ($action === 'delete_invoice') {
        $invId = (int)$_POST['invoice_id'];
        $cnt = db()->prepare('SELECT COUNT(*) FROM payments WHERE invoice_id = ?');
        $cnt->execute([$invId]);
        if ((int)$cnt->fetchColumn() > 0) {
            flash_set('danger', 'Cannot delete an invoice that has payments.');
        } else {
            db()->prepare('DELETE FROM invoices WHERE id = ?')->execute([$invId]);
            flash_set('success', 'Invoice deleted.');
        }
        redirect('fees.php');
    }
}

/* ---------- List data ---------- */
$fStatus = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$sql = 'SELECT i.*, s.full_name, s.email, c.name AS course_name, e.batch
        FROM invoices i
        JOIN enrollments e ON e.id = i.enrollment_id
        JOIN students s ON s.id = e.student_id
        JOIN courses c ON c.id = e.course_id
        WHERE 1=1';
$params = [];
if ($q !== '') { $sql .= ' AND (i.invoice_no LIKE ? OR s.full_name LIKE ?)'; array_push($params, "%$q%", "%$q%"); }
$sql .= ' ORDER BY i.issue_date DESC, i.id DESC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$raw = $stmt->fetchAll();

// derive status and filter
$invoices = [];
foreach ($raw as $r) {
    $st = invoice_status($r);
    if ($fStatus !== '' && $st !== $fStatus) { continue; }
    $r['_status'] = $st;
    $r['_balance'] = invoice_balance($r);
    $invoices[] = $r;
}

/* ---- KPIs ---- */
$totalOutstanding = 0; $overdueCount = 0; $overdueAmt = 0; $monthlyCollected = 0; $monthlyInvoices = 0;
foreach ($invoices as $inv) {
    $totalOutstanding += $inv['_balance'];
    if ($inv['_status'] === 'overdue') { $overdueCount++; $overdueAmt += $inv['_balance']; }
    if (date('Y-m', strtotime($inv['issue_date'])) === date('Y-m')) { $monthlyInvoices++; }
}
$mc = db()->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE DATE_FORMAT(paid_at, "%Y-%m") = ?');
$mc->execute([date('Y-m')]);
$monthlyCollected = (float)$mc->fetchColumn();

/* ---- Enrollments available for invoicing ---- */
$avail = db()->query(
    'SELECT e.id, s.full_name, c.name AS course_name, e.batch
     FROM enrollments e
     JOIN students s ON s.id = e.student_id
     JOIN courses c ON c.id = e.course_id
     WHERE e.status IN ("pending","active")
       AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.enrollment_id = e.id)
     ORDER BY s.full_name'
)->fetchAll();

$pageTitle = 'Fees & Invoices';
$activeNav = 'fees';
include __DIR__ . '/includes/header.php';
?>

<div class="row g-3 mb-4">
  <div class="col-md-3"><div class="kpi kpi-green"><div class="kpi-label">Collected This Month</div><div class="kpi-value"><?php echo money($monthlyCollected); ?></div><div class="kpi-icon"><i class="fa-solid fa-circle-dollar-to-slot"></i></div></div></div>
  <div class="col-md-3"><div class="kpi kpi-navy"><div class="kpi-label">Outstanding Balance</div><div class="kpi-value"><?php echo money($totalOutstanding); ?></div><div class="kpi-icon"><i class="fa-solid fa-hourglass-half"></i></div></div></div>
  <div class="col-md-3"><div class="kpi kpi-red"><div class="kpi-label">Overdue Invoices</div><div class="kpi-value"><?php echo $overdueCount; ?> (<?php echo money($overdueAmt); ?>)</div><div class="kpi-icon"><i class="fa-solid fa-triangle-exclamation"></i></div></div></div>
  <div class="col-md-3"><div class="kpi kpi-blue"><div class="kpi-label">Invoices (<?php echo h(date('M Y')); ?>)</div><div class="kpi-value"><?php echo $monthlyInvoices; ?></div><div class="kpi-icon"><i class="fa-solid fa-file-invoice-dollar"></i></div></div></div>
</div>

<div class="card">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="fa-solid fa-file-invoice me-2 text-primary"></i>Invoices &amp; Payments (<?php echo count($invoices); ?>)</span>
    <div class="d-flex gap-2 flex-wrap">
      <form method="get" class="d-flex gap-2">
        <input type="text" name="q" class="form-control form-control-sm" placeholder="Search invoice no / student" value="<?php echo h($q); ?>">
        <select name="status" class="form-select form-select-sm" style="max-width:130px">
          <option value="">All statuses</option>
          <?php foreach (['unpaid', 'partial', 'paid', 'overdue'] as $s): ?>
            <option value="<?php echo $s; ?>" <?php echo $fStatus === $s ? 'selected' : ''; ?>><?php echo ucfirst($s); ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn btn-sm btn-navy"><i class="fa-solid fa-filter"></i></button>
      </form>
      <button class="btn btn-sm btn-grad" data-bs-toggle="collapse" data-bs-target="#invForm" <?php echo $avail ? '' : 'disabled'; ?>>
        <i class="fa-solid fa-plus me-1"></i>New Invoice
      </button>
    </div>
  </div>

  <div class="collapse" id="invForm">
    <div class="card-body border-bottom">
      <?php if (!$avail): ?>
        <div class="alert alert-info mb-0">All active enrollments already have invoices.</div>
      <?php else: ?>
        <form method="post" action="fees.php">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="create_invoice">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label small fw-semibold">Enrollment *</label>
              <select name="enrollment_id" class="form-select" required>
                <option value="">— Select enrollment —</option>
                <?php foreach ($avail as $a): ?>
                  <option value="<?php echo (int)$a['id']; ?>"><?php echo h($a['full_name'] . ' — ' . $a['course_name'] . ' (' . $a['batch'] . ')'); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-2">
              <label class="form-label small fw-semibold">Issue Date</label>
              <input type="date" class="form-control" name="issue_date" value="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <div class="col-md-2">
              <label class="form-label small fw-semibold">Due Date</label>
              <input type="date" class="form-control" name="due_date" value="<?php echo date('Y-m-d', strtotime('+15 days')); ?>" required>
            </div>
            <div class="col-md-2">
              <label class="form-label small fw-semibold">Discount (<?php echo h(settings('currency', 'NPR ')); ?>)</label>
              <input type="number" step="0.01" min="0" class="form-control" name="discount" value="0">
            </div>
            <div class="col-md-2">
              <label class="form-label small fw-semibold">Tax Rate (%)</label>
              <input type="number" step="0.01" min="0" class="form-control" name="tax_rate" value="<?php echo h(settings('tax_rate', 0)); ?>">
            </div>
            <div class="col-md-12">
              <label class="form-label small fw-semibold">Notes</label>
              <input type="text" class="form-control" name="notes" placeholder="Optional note on the invoice">
            </div>
            <div class="col-md-12">
              <button class="btn btn-grad"><i class="fa-solid fa-file-circle-plus me-1"></i>Generate Invoice</button>
              <span class="text-muted small ms-2">Includes course fee + registration fee (<?php echo money(settings('registration_fee', 50)); ?>) automatically.</span>
            </div>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Invoice No.</th><th>Student</th><th>Course / Batch</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Due Date</th><th class="text-center">Status</th><th class="text-end">Actions</th></tr>
      </thead>
      <tbody>
        <?php if (!$invoices): ?><tr><td colspan="9" class="text-center text-muted py-4">No invoices found.</td></tr><?php endif; ?>
        <?php foreach ($invoices as $inv): ?>
          <tr>
            <td><a href="invoice_print.php?id=<?php echo (int)$inv['id']; ?>" class="fw-semibold"><?php echo h($inv['invoice_no']); ?></a></td>
            <td><?php echo h($inv['full_name']); ?></td>
            <td class="small"><?php echo h($inv['course_name']); ?><br><span class="text-muted"><?php echo h($inv['batch'] ?: '—'); ?></span></td>
            <td class="text-end fw-semibold"><?php echo money($inv['total']); ?></td>
            <td class="text-end text-success"><?php echo money($inv['paid_amount']); ?></td>
            <td class="text-end fw-bold <?php echo $inv['_balance'] > 0 ? 'text-danger' : ''; ?>"><?php echo money($inv['_balance']); ?></td>
            <td class="small"><?php echo format_date($inv['due_date']); ?></td>
            <td class="text-center"><?php echo invoice_status_badge($inv['_status']); ?></td>
            <td class="text-end">
              <button class="btn btn-sm btn-outline-success" data-bs-toggle="collapse" data-bs-target="#pay<?php echo (int)$inv['id']; ?>" <?php echo $inv['_balance'] <= 0 ? 'disabled' : ''; ?> title="Record payment"><i class="fa-solid fa-hand-holding-dollar"></i></button>
              <?php if ($inv['_balance'] > 0): ?>
                <form method="post" action="fees.php" class="d-inline" data-confirm="Send an overdue payment reminder email?">
                  <?php echo csrf_field(); ?>
                  <input type="hidden" name="action" value="remind"><input type="hidden" name="invoice_id" value="<?php echo (int)$inv['id']; ?>">
                  <button class="btn btn-sm btn-outline-warning" title="Email reminder"><i class="fa-solid fa-envelope-circle-check"></i></button>
                </form>
              <?php endif; ?>
              <a href="invoice_print.php?id=<?php echo (int)$inv['id']; ?>" class="btn btn-sm btn-outline-info" title="View / Print"><i class="fa-solid fa-print"></i></a>
              <form method="post" action="fees.php" class="d-inline" data-confirm="Delete this invoice?">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="delete_invoice"><input type="hidden" name="invoice_id" value="<?php echo (int)$inv['id']; ?>">
                <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
              </form>
            </td>
          </tr>
          <tr class="collapse" id="pay<?php echo (int)$inv['id']; ?>">
            <td colspan="9" class="p-3 bg-light">
              <form method="post" action="fees.php" class="row g-2 align-items-end">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="payment">
                <input type="hidden" name="invoice_id" value="<?php echo (int)$inv['id']; ?>">
                <div class="col-md-2">
                  <label class="form-label small fw-semibold">Amount *</label>
                  <input type="number" step="0.01" min="0.01" max="<?php echo $inv['_balance']; ?>" name="amount" class="form-control form-control-sm" value="<?php echo $inv['_balance']; ?>" required>
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-semibold">Method</label>
                  <select name="pay_method" class="form-select form-select-sm">
                    <?php foreach ($methods as $m): ?><option value="<?php echo $m; ?>"><?php echo ucfirst($m); ?></option><?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-semibold">Reference</label>
                  <input type="text" name="reference" class="form-control form-control-sm" placeholder="TRX no.">
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-semibold">Date &amp; Time</label>
                  <input type="datetime-local" name="paid_at" class="form-control form-control-sm" value="<?php echo date('Y-m-d\TH:i'); ?>">
                </div>
                <div class="col-md-3">
                  <label class="form-label small fw-semibold">Note</label>
                  <input type="text" name="note" class="form-control form-control-sm" placeholder="Optional">
                </div>
                <div class="col-md-1">
                  <button class="btn btn-sm btn-success w-100"><i class="fa-solid fa-check"></i></button>
                </div>
              </form>
              <?php
              $pStmt = db()->prepare('SELECT * FROM payments WHERE invoice_id = ? ORDER BY paid_at DESC');
              $pStmt->execute([(int)$inv['id']]);
              $pays = $pStmt->fetchAll();
              if ($pays): ?>
                <div class="small text-muted mt-2">
                  <strong>Payment history:</strong>
                  <?php foreach ($pays as $p): ?>
                    <span class="badge bg-light text-dark border me-2"><?php echo format_date($p['paid_at']); ?> · <?php echo money($p['amount']); ?> · <?php echo h(ucfirst($p['pay_method'])); ?></span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
