<?php
/**
 * Aarya IMS — Inventory tracking (items + stock in/out transactions)
 */
require_once __DIR__ . '/includes/auth.php';
require_login(['admin', 'staff']);

$categories = ['Kitchen Supplies', 'Bakery', 'Bar', 'Housekeeping', 'Dining', 'Office'];
$editItem = null;

/* ---------- POST actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $uid = current_user()['id'];

    if ($action === 'add_item' || $action === 'update_item') {
        $id     = (int)($_POST['id'] ?? 0);
        $name   = trim($_POST['name'] ?? '');
        $sku    = trim($_POST['sku'] ?? '');
        $cat    = in_array($_POST['category'] ?? '', $categories, true) ? $_POST['category'] : 'Kitchen Supplies';
        $unit   = trim($_POST['unit'] ?? 'pcs') ?: 'pcs';
        $qty    = max(0, (float)($_POST['quantity'] ?? 0));
        $reorder= max(0, (float)($_POST['reorder_level'] ?? 0));
        $cost   = max(0, (float)($_POST['unit_cost'] ?? 0));
        $supplier = trim($_POST['supplier'] ?? '');
        $loc    = trim($_POST['location'] ?? '');
        $status = isset($_POST['status']) ? 1 : 0;

        if ($name === '') {
            flash_set('danger', 'Item name is required.');
        } elseif ($action === 'add_item') {
            $stmt = db()->prepare(
                'INSERT INTO inventory_items (name, sku, category, unit, quantity, reorder_level, unit_cost, supplier, location, status)
                 VALUES (?,?,?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([$name, $sku, $cat, $unit, $qty, $reorder, $cost, $supplier, $loc, $status]);
            if ($qty > 0) {
                db()->prepare(
                    'INSERT INTO inventory_transactions (item_id, txn_type, quantity, unit_cost, txn_date, reference, remarks, user_id)
                     VALUES (?, "in", ?, ?, CURDATE(), "OPENING", "Opening stock", ?)'
                )->execute([(int)db()->lastInsertId(), $qty, $cost, $uid]);
            }
            log_audit('INV_ADD', 'Added item ' . $name);
            flash_set('success', 'Inventory item "' . $name . '" added.');
        } else {
            $stmt = db()->prepare(
                'UPDATE inventory_items SET name=?, sku=?, category=?, unit=?, quantity=?, reorder_level=?, unit_cost=?, supplier=?, location=?, status=? WHERE id=?'
            );
            $stmt->execute([$name, $sku, $cat, $unit, $qty, $reorder, $cost, $supplier, $loc, $status, $id]);
            log_audit('INV_UPDATE', 'Updated item id ' . $id);
            flash_set('success', 'Item updated.');
        }
        redirect('inventory.php');
    }

    if ($action === 'stock_in' || $action === 'stock_out') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $qty    = max(0.01, (float)($_POST['quantity'] ?? 0));
        $cost   = isset($_POST['unit_cost']) && $_POST['unit_cost'] !== '' ? max(0, (float)$_POST['unit_cost']) : null;
        $date   = $_POST['txn_date'] ?? date('Y-m-d');
        $ref    = trim($_POST['reference'] ?? '');
        $rem    = trim($_POST['remarks'] ?? '');

        if ($itemId <= 0) { flash_set('danger', 'Please select an item.'); redirect('inventory.php'); }

        if ($action === 'stock_out') {
            $cur = db()->prepare('SELECT quantity, name FROM inventory_items WHERE id = ?');
            $cur->execute([$itemId]);
            $item = $cur->fetch();
            if (!$item) { flash_set('danger', 'Item not found.'); redirect('inventory.php'); }
            if ($qty > (float)$item['quantity']) {
                flash_set('danger', 'Stock-out rejected: only ' . $item['quantity'] . ' ' . $item['name'] . ' available.');
                redirect('inventory.php');
            }
            db()->prepare('UPDATE inventory_items SET quantity = quantity - ? WHERE id = ?')->execute([$qty, $itemId]);
        } else {
            db()->prepare('UPDATE inventory_items SET quantity = quantity + ? WHERE id = ?')->execute([$qty, $itemId]);
        }

        $stmt = db()->prepare(
            'INSERT INTO inventory_transactions (item_id, txn_type, quantity, unit_cost, txn_date, reference, remarks, user_id)
             VALUES (?,?,?,?,?,?,?,?)'
        );
        $stmt->execute([$itemId, $action === 'stock_in' ? 'in' : 'out', $qty, $cost, $date, $ref, $rem, $uid]);
        log_audit('INV_' . strtoupper($action), $qty . ' units on item ' . $itemId);
        flash_set('success', 'Stock ' . ($action === 'stock_in' ? 'received' : 'issued') . ' successfully.');
        redirect('inventory.php');
    }

    if ($action === 'delete_item') {
        $id = (int)$_POST['id'];
        $tx = db()->prepare('SELECT COUNT(*) FROM inventory_transactions WHERE item_id = ?');
        $tx->execute([$id]);
        if ((int)$tx->fetchColumn() > 0) {
            flash_set('danger', 'Cannot delete: stock transactions exist for this item. Set it inactive instead.');
        } else {
            db()->prepare('DELETE FROM inventory_items WHERE id = ?')->execute([$id]);
            flash_set('success', 'Item deleted.');
        }
        redirect('inventory.php');
    }
}

/* ---------- Edit mode ---------- */
if (isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['id'])) {
    $stmt = db()->prepare('SELECT * FROM inventory_items WHERE id = ?');
    $stmt->execute([(int)$_GET['id']]);
    $editItem = $stmt->fetch() ?: null;
}

/* ---------- List ---------- */
$search = trim($_GET['q'] ?? '');
$cat    = $_GET['category'] ?? '';
$sql = 'SELECT * FROM inventory_items WHERE 1=1';
$params = [];
if ($search !== '') { $sql .= ' AND (name LIKE ? OR sku LIKE ? OR supplier LIKE ?)'; array_push($params, "%$search%", "%$search%", "%$search%"); }
if ($cat !== '')    { $sql .= ' AND category = ?'; $params[] = $cat; }
$sql .= ' ORDER BY name';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();

$lowCount = 0;
foreach ($items as $it) {
    if ($it['status'] && (float)$it['quantity'] <= (float)$it['reorder_level']) { $lowCount++; }
}
$stockValue = array_sum(array_map(fn($i) => (float)$i['quantity'] * (float)$i['unit_cost'], $items));

/* ---------- Recent transactions ---------- */
$txns = db()->query(
    'SELECT t.*, i.name FROM inventory_transactions t JOIN inventory_items i ON i.id = t.item_id ORDER BY t.txn_date DESC, t.id DESC LIMIT 12'
)->fetchAll();

$pageTitle = 'Inventory';
$activeNav = 'inventory';
include __DIR__ . '/includes/header.php';
?>

<div class="row g-3 mb-4">
  <div class="col-md-3"><div class="kpi kpi-navy"><div class="kpi-label">Total Items</div><div class="kpi-value"><?php echo count($items); ?></div><div class="kpi-icon"><i class="fa-solid fa-boxes-stacked"></i></div></div></div>
  <div class="col-md-3"><div class="kpi kpi-red"><div class="kpi-label">Low Stock Alerts</div><div class="kpi-value"><?php echo $lowCount; ?></div><div class="kpi-icon"><i class="fa-solid fa-triangle-exclamation"></i></div></div></div>
  <div class="col-md-3"><div class="kpi kpi-green"><div class="kpi-label">Stock Value (<?php echo h(settings('currency', 'NPR ')); ?>)</div><div class="kpi-value"><?php echo number_format($stockValue, 2); ?></div><div class="kpi-icon"><i class="fa-solid fa-sack-dollar"></i></div></div></div>
  <div class="col-md-3"><div class="kpi kpi-blue"><div class="kpi-label">Recent Movements</div><div class="kpi-value"><?php echo count($txns); ?></div><div class="kpi-icon"><i class="fa-solid fa-arrows-rotate"></i></div></div></div>
</div>

<!-- Stock in/out quick forms -->
<div class="row g-3 mb-4">
  <div class="col-md-6">
    <div class="card h-100">
      <div class="card-header"><i class="fa-solid fa-arrow-down-wide-short me-2 text-success"></i>Stock In (Receive)</div>
      <div class="card-body">
        <form method="post" action="inventory.php" class="row g-2">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="stock_in">
          <div class="col-6">
            <select name="item_id" class="form-select form-select-sm" required>
              <option value="">— Item —</option>
              <?php foreach ($items as $it): ?><option value="<?php echo (int)$it['id']; ?>"><?php echo h($it['name']); ?> (<?php echo (float)$it['quantity']; ?> <?php echo h($it['unit']); ?>)</option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-3"><input type="number" step="0.01" min="0.01" name="quantity" class="form-control form-control-sm" placeholder="Qty" required></div>
          <div class="col-3"><input type="number" step="0.01" min="0" name="unit_cost" class="form-control form-control-sm" placeholder="Unit cost (optional)"></div>
          <div class="col-4"><input type="date" name="txn_date" class="form-control form-control-sm" value="<?php echo date('Y-m-d'); ?>"></div>
          <div class="col-4"><input type="text" name="reference" class="form-control form-control-sm" placeholder="Reference (PO no.)"></div>
          <div class="col-4"><button class="btn btn-sm btn-success w-100"><i class="fa-solid fa-arrow-down me-1"></i>Receive Stock</button></div>
        </form>
      </div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card h-100">
      <div class="card-header"><i class="fa-solid fa-arrow-up-wide-short me-2 text-danger"></i>Stock Out (Issue)</div>
      <div class="card-body">
        <form method="post" action="inventory.php" class="row g-2">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="stock_out">
          <div class="col-6">
            <select name="item_id" class="form-select form-select-sm" required>
              <option value="">— Item —</option>
              <?php foreach ($items as $it): ?><option value="<?php echo (int)$it['id']; ?>"><?php echo h($it['name']); ?> (<?php echo (float)$it['quantity']; ?> <?php echo h($it['unit']); ?>)</option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-3"><input type="number" step="0.01" min="0.01" name="quantity" class="form-control form-control-sm" placeholder="Qty" required></div>
          <div class="col-3"><input type="text" name="reference" class="form-control form-control-sm" placeholder="Reference"></div>
          <div class="col-4"><input type="date" name="txn_date" class="form-control form-control-sm" value="<?php echo date('Y-m-d'); ?>"></div>
          <div class="col-4"><input type="text" name="remarks" class="form-control form-control-sm" placeholder="Remarks"></div>
          <div class="col-4"><button class="btn btn-sm btn-danger w-100"><i class="fa-solid fa-arrow-up me-1"></i>Issue Stock</button></div>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Items table -->
<div class="card mb-4">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="fa-solid fa-box me-2 text-primary"></i>Inventory Items</span>
    <div class="d-flex gap-2 flex-wrap">
      <form method="get" class="d-flex gap-2">
        <input type="text" name="q" class="form-control form-control-sm" placeholder="Search name / SKU" value="<?php echo h($search); ?>">
        <select name="category" class="form-select form-select-sm" style="max-width:180px">
          <option value="">All categories</option>
          <?php foreach ($categories as $c): ?><option value="<?php echo h($c); ?>" <?php echo $cat === $c ? 'selected' : ''; ?>><?php echo h($c); ?></option><?php endforeach; ?>
        </select>
        <button class="btn btn-sm btn-navy"><i class="fa-solid fa-magnifying-glass"></i></button>
      </form>
      <button class="btn btn-sm btn-grad" data-bs-toggle="collapse" data-bs-target="#itemForm"><i class="fa-solid fa-plus me-1"></i><?php echo $editItem ? 'Edit Item' : 'Add Item'; ?></button>
    </div>
  </div>

  <?php if ($editItem): ?>
    <div class="alert alert-info d-flex justify-content-between align-items-center m-3 mb-0">
      Editing: <strong><?php echo h($editItem['name']); ?></strong>
      <a href="inventory.php" class="btn btn-sm btn-outline-secondary">Cancel edit</a>
    </div>
  <?php endif; ?>

  <div class="collapse <?php echo $editItem ? 'show' : ''; ?>" id="itemForm">
    <div class="card-body border-bottom">
      <form method="post" action="inventory.php">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="<?php echo $editItem ? 'update_item' : 'add_item'; ?>">
        <input type="hidden" name="id" value="<?php echo (int)($editItem['id'] ?? 0); ?>">
        <div class="row g-3">
          <div class="col-md-3"><label class="form-label small fw-semibold">Item Name *</label><input type="text" class="form-control" name="name" value="<?php echo h($editItem['name'] ?? ''); ?>" required></div>
          <div class="col-md-2"><label class="form-label small fw-semibold">SKU</label><input type="text" class="form-control" name="sku" value="<?php echo h($editItem['sku'] ?? ''); ?>"></div>
          <div class="col-md-2">
            <label class="form-label small fw-semibold">Category</label>
            <select name="category" class="form-select">
              <?php foreach ($categories as $c): ?><option value="<?php echo h($c); ?>" <?php echo ($editItem['category'] ?? '') === $c ? 'selected' : ''; ?>><?php echo h($c); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-1"><label class="form-label small fw-semibold">Unit</label><input type="text" class="form-control" name="unit" value="<?php echo h($editItem['unit'] ?? 'pcs'); ?>"></div>
          <div class="col-md-2"><label class="form-label small fw-semibold">Quantity</label><input type="number" step="0.01" min="0" class="form-control" name="quantity" value="<?php echo h($editItem['quantity'] ?? 0); ?>"></div>
          <div class="col-md-2"><label class="form-label small fw-semibold">Reorder Level</label><input type="number" step="0.01" min="0" class="form-control" name="reorder_level" value="<?php echo h($editItem['reorder_level'] ?? 0); ?>"></div>
          <div class="col-md-2"><label class="form-label small fw-semibold">Unit Cost</label><input type="number" step="0.01" min="0" class="form-control" name="unit_cost" value="<?php echo h($editItem['unit_cost'] ?? 0); ?>"></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Supplier</label><input type="text" class="form-control" name="supplier" value="<?php echo h($editItem['supplier'] ?? ''); ?>"></div>
          <div class="col-md-2"><label class="form-label small fw-semibold">Location</label><input type="text" class="form-control" name="location" value="<?php echo h($editItem['location'] ?? ''); ?>"></div>
          <div class="col-md-2 d-flex align-items-end">
            <div class="form-check form-switch mb-1">
              <input class="form-check-input" type="checkbox" name="status" id="invStatus" <?php echo ($editItem['status'] ?? 1) ? 'checked' : ''; ?>>
              <label class="form-check-label small" for="invStatus">Active</label>
            </div>
          </div>
          <div class="col-md-12"><button class="btn btn-grad"><?php echo $editItem ? '<i class="fa-solid fa-floppy-disk me-1"></i>Update Item' : '<i class="fa-solid fa-plus me-1"></i>Add Item'; ?></button></div>
        </div>
      </form>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Item</th><th>Category</th><th class="text-center">Qty On Hand</th><th class="text-center">Reorder Level</th><th class="text-end">Unit Cost</th><th class="text-end">Stock Value</th><th class="text-center">Status</th><th class="text-end">Actions</th></tr>
      </thead>
      <tbody>
        <?php if (!$items): ?><tr><td colspan="8" class="text-center text-muted py-4">No items found.</td></tr><?php endif; ?>
        <?php foreach ($items as $it):
            $low = $it['status'] && (float)$it['quantity'] <= (float)$it['reorder_level']; ?>
          <tr class="<?php echo $low ? 'low-stock' : ''; ?>">
            <td class="fw-semibold"><?php echo h($it['name']); ?>
              <?php if ($it['sku']): ?><div class="text-muted small"><?php echo h($it['sku']); ?></div><?php endif; ?>
              <?php if ($it['supplier']): ?><div class="text-muted small"><i class="fa-solid fa-truck"></i> <?php echo h($it['supplier']); ?><?php echo $it['location'] ? ' · ' . h($it['location']) : ''; ?></div><?php endif; ?>
            </td>
            <td><span class="badge bg-light text-dark border"><?php echo h($it['category']); ?></span></td>
            <td class="text-center">
              <strong><?php echo rtrim(rtrim(number_format((float)$it['quantity'], 2), '0'), '.'); ?></strong> <?php echo h($it['unit']); ?>
              <?php if ($low): ?><span class="badge bg-danger ms-1"><i class="fa-solid fa-triangle-exclamation"></i> LOW</span><?php endif; ?>
            </td>
            <td class="text-center"><?php echo rtrim(rtrim(number_format((float)$it['reorder_level'], 2), '0'), '.'); ?></td>
            <td class="text-end"><?php echo money($it['unit_cost']); ?></td>
            <td class="text-end fw-semibold"><?php echo money((float)$it['quantity'] * (float)$it['unit_cost']); ?></td>
            <td class="text-center"><span class="badge <?php echo $it['status'] ? 'bg-success' : 'bg-secondary'; ?>"><?php echo $it['status'] ? 'Active' : 'Inactive'; ?></span></td>
            <td class="text-end">
              <a href="inventory.php?action=edit&id=<?php echo (int)$it['id']; ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen"></i></a>
              <form method="post" action="inventory.php" class="d-inline" data-confirm="Delete this item?">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="delete_item"><input type="hidden" name="id" value="<?php echo (int)$it['id']; ?>">
                <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Recent transactions -->
<div class="card">
  <div class="card-header"><i class="fa-solid fa-clock-rotate-left me-2 text-primary"></i>Recent Stock Movements</div>
  <div class="table-responsive">
    <table class="table table-sm mb-0">
      <thead><tr><th>Date</th><th>Item</th><th>Type</th><th class="text-center">Qty</th><th>Reference</th><th>Remarks</th></tr></thead>
      <tbody>
        <?php foreach ($txns as $t): ?>
          <tr>
            <td><?php echo format_date($t['txn_date']); ?></td>
            <td class="fw-semibold"><?php echo h($t['name']); ?></td>
            <td><span class="badge bg-<?php echo $t['txn_type'] === 'in' ? 'success' : 'danger'; ?>"><?php echo strtoupper($t['txn_type']); ?></span></td>
            <td class="text-center"><?php echo rtrim(rtrim(number_format((float)$t['quantity'], 2), '0'), '.'); ?></td>
            <td class="small"><?php echo h($t['reference'] ?: '—'); ?></td>
            <td class="small text-muted"><?php echo h($t['remarks'] ?: '—'); ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$txns): ?><tr><td colspan="6" class="text-center text-muted py-3">No stock movements yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
