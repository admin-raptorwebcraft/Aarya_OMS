<?php
/**
 * Aarya IMS — Printable invoice (A4, print-friendly)
 */
require_once __DIR__ . '/includes/auth.php';
require_login(['admin', 'staff', 'student']); // students may print their own via portal

$invId = (int)($_GET['id'] ?? 0);
$stmt = db()->prepare(
    'SELECT i.*, e.student_id, s.full_name AS student_name, s.email, s.phone, s.address, s.student_code,
            c.name AS course_name, c.department, e.batch
     FROM invoices i
     JOIN enrollments e ON e.id = i.enrollment_id
     JOIN students s ON s.id = e.student_id
     JOIN courses c ON c.id = e.course_id
     WHERE i.id = ?'
);
$stmt->execute([$invId]);
$inv = $stmt->fetch();

if (!$inv) {
    flash_set('danger', 'Invoice not found.');
    redirect('fees.php');
}

// students may only view their own invoices
if (current_user()['role'] === 'student') {
    $me = db()->prepare('SELECT id FROM students WHERE user_id = ?');
    $me->execute([current_user()['id']]);
    $sid = $me->fetchColumn();
    if (!$sid || (int)$sid !== (int)$inv['student_id']) {
        redirect('portal.php');
    }
}

$stmt = db()->prepare('SELECT * FROM invoice_items WHERE invoice_id = ?');
$stmt->execute([$invId]);
$items = $stmt->fetchAll();

$stmt = db()->prepare('SELECT * FROM payments WHERE invoice_id = ? ORDER BY paid_at DESC');
$stmt->execute([$invId]);
$payments = $stmt->fetchAll();

$status = invoice_status($inv);
$balance = invoice_balance($inv);

$pageTitle = 'Invoice ' . $inv['invoice_no'];
$activeNav = 'fees';
include __DIR__ . '/includes/header.php';
?>

<div class="card">
  <div class="card-body">
    <div class="no-print mb-3">
      <button class="btn btn-grad" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>Print / Save PDF</button>
      <a href="fees.php" class="btn btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Back to Fees</a>
    </div>

    <!-- ============ INVOICE ============ -->
    <div class="invoice-head d-flex justify-content-between align-items-start">
      <div>
        <h4 class="fw-bold mb-0" style="color:#0b1f3c"><?php echo h(settings('system_name', 'Aarya IMS: Smile Hospitality')); ?></h4>
        <div class="text-muted"><?php echo h(settings('institute_name', 'Aarya Institute')); ?></div>
        <div class="text-muted small"><?php echo h(settings('address', '')); ?> &middot; <?php echo h(settings('phone', '')); ?></div>
        <div class="text-muted small"><?php echo h(settings('support_email', '')); ?></div>
      </div>
      <div class="text-end">
        <h5 class="fw-bold mb-1" style="color:#0b1f3c">INVOICE</h5>
        <div class="fw-semibold"><?php echo h($inv['invoice_no']); ?></div>
        <div class="small text-muted">Issue: <?php echo format_date($inv['issue_date']); ?></div>
        <div class="small text-muted">Due: <?php echo format_date($inv['due_date']); ?></div>
        <div class="mt-1"><?php echo invoice_status_badge($status); ?></div>
      </div>
    </div>

    <div class="row mb-4">
      <div class="col-md-6">
        <strong class="small text-uppercase text-muted">Billed To</strong>
        <div class="fw-bold mt-1"><?php echo h($inv['student_name']); ?></div>
        <div class="small"><?php echo h($inv['student_code']); ?></div>
        <div class="small"><?php echo h($inv['email'] ?: ''); ?><?php echo $inv['phone'] ? ' · ' . h($inv['phone']) : ''; ?></div>
        <div class="small"><?php echo h($inv['address'] ?: ''); ?></div>
      </div>
      <div class="col-md-6 text-md-end">
        <strong class="small text-uppercase text-muted">Course</strong>
        <div class="fw-bold mt-1"><?php echo h($inv['course_name']); ?></div>
        <div class="small"><?php echo h($inv['department']); ?> &middot; Batch: <?php echo h($inv['batch'] ?: '—'); ?></div>
      </div>
    </div>

    <table class="table table-bordered">
      <thead class="table-light">
        <tr><th style="width:60%">Description</th><th class="text-end">Amount</th></tr>
      </thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr><td><?php echo h($it['description']); ?></td><td class="text-end"><?php echo money($it['amount']); ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="row justify-content-end">
      <div class="col-md-5">
        <table class="table table-sm table-borderless mb-1">
          <tr><td class="text-muted">Subtotal</td><td class="text-end"><?php echo money($inv['subtotal']); ?></td></tr>
          <?php if ((float)$inv['discount'] > 0): ?>
            <tr><td class="text-muted">Discount</td><td class="text-end">− <?php echo money($inv['discount']); ?></td></tr>
          <?php endif; ?>
          <?php if ((float)$inv['tax_amount'] > 0): ?>
            <tr><td class="text-muted">Tax (<?php echo rtrim(rtrim(number_format((float)$inv['tax_rate'], 2), '0'), '.'); ?>%)</td><td class="text-end"><?php echo money($inv['tax_amount']); ?></td></tr>
          <?php endif; ?>
          <tr class="fw-bold"><td>Total</td><td class="text-end"><?php echo money($inv['total']); ?></td></tr>
          <tr><td class="text-muted">Paid</td><td class="text-end text-success">− <?php echo money($inv['paid_amount']); ?></td></tr>
          <tr class="fw-bold" style="border-top:2px solid #0b1f3c"><td>Balance Due</td><td class="text-end <?php echo $balance > 0 ? 'text-danger' : 'text-success'; ?>"><?php echo money($balance); ?></td></tr>
        </table>
        <div class="invoice-amount text-end"><?php echo money($inv['total']); ?></div>
      </div>
    </div>

    <?php if ($payments): ?>
      <h6 class="fw-bold mt-4">Payment History</h6>
      <table class="table table-sm table-bordered">
        <thead class="table-light"><tr><th>Date</th><th>Method</th><th>Reference</th><th class="text-end">Amount</th></tr></thead>
        <tbody>
          <?php foreach ($payments as $p): ?>
            <tr>
              <td><?php echo format_date($p['paid_at']); ?></td>
              <td><?php echo h(ucfirst($p['pay_method'])); ?></td>
              <td class="small"><?php echo h($p['reference'] ?: '—'); ?></td>
              <td class="text-end"><?php echo money($p['amount']); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>

    <?php if ($inv['notes']): ?>
      <div class="alert alert-light border small"><?php echo h($inv['notes']); ?></div>
    <?php endif; ?>

    <div class="small text-muted mt-4"><?php echo h(settings('invoice_footer', 'Thank you for choosing Aarya Institute.')); ?></div>
    <div class="small text-muted mt-1">Generated by Aarya IMS: Smile Hospitality on <?php echo date('d M Y H:i'); ?></div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
