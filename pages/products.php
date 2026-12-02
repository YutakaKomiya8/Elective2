<?php
// Phase 2 — Products CRUD.
// Modes: list (default), new (?action=new), edit (?edit=<id>).
// Actions via POST: action=create | update | delete.

$PAGE_TITLE = 'Products';
$PAGE_KEY   = 'products';

// Inventory management is admin-only
require_admin();

$AISLES = [
  'games'     => 'Video Games',
  'books'     => 'Books',
  'sports'    => 'Sports Equipment',
  'computer'  => 'Computer Parts',
  'furniture' => 'Furniture',
];

// --------------------------------------------------------------------------
// POST + PRG
// --------------------------------------------------------------------------
$errors = [];

function validate_product(array $in, array $AISLES, bool $isUpdate): array {
  $errs = [];
  $id       = trim((string)($in['id'] ?? ''));
  $aisle    = (string)($in['aisle'] ?? '');
  $name     = trim((string)($in['name'] ?? ''));
  $category = trim((string)($in['category'] ?? ''));
  $price    = (string)($in['price'] ?? '');
  $stock    = (string)($in['stock'] ?? '0');
  $image    = trim((string)($in['image_url'] ?? ''));
  $active   = !empty($in['active']);

  if ($id === '' || !preg_match('/^[a-z0-9_]{1,40}$/', $id)) {
    $errs['id'] = 'SKU is required, lowercase letters/numbers/underscores only, max 40.';
  }
  if (!isset($AISLES[$aisle])) {
    $errs['aisle'] = 'Pick an aisle.';
  }
  if ($name === '' || mb_strlen($name) > 120) {
    $errs['name'] = 'Name is required (max 120 characters).';
  }
  if (mb_strlen($category) > 80) {
    $errs['category'] = 'Category max 80 characters.';
  }
  if (!is_numeric($price) || (float)$price < 0) {
    $errs['price'] = 'Price must be a non-negative number.';
  }
  if (!ctype_digit(ltrim($stock, '-')) || (int)$stock < 0) {
    $errs['stock'] = 'Stock must be a whole non-negative number.';
  }
  if ($image !== '' && !filter_var($image, FILTER_VALIDATE_URL)) {
    $errs['image_url'] = 'Image URL is not valid.';
  }
  $clean = [
    'id' => $id, 'aisle' => $aisle, 'name' => $name,
    'category' => $category ?: null, 'price' => (float)$price, 'stock' => (int)$stock,
    'image_url' => $image ?: null, 'active' => $active,
  ];
  return [$clean, $errs];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? '');

  if ($action === 'delete') {
    $pid = (string)($_POST['id'] ?? '');
    try {
      // Check if referenced by any transaction_item
      $st = db()->prepare("SELECT COUNT(*) FROM transaction_items WHERE product_id = ?");
      $st->execute([$pid]);
      if ((int)$st->fetchColumn() > 0) {
        // Soft-delete: flip active=false so existing transactions keep their reference intact.
        db()->prepare("UPDATE products SET active = FALSE WHERE id = ?")->execute([$pid]);
        audit('UPDATE', 'products', $pid, "Soft-deactivated product '$pid' (referenced by transactions)");
        flash('ok', "Product '$pid' deactivated (it is referenced by saved transactions).");
      } else {
        db()->prepare("DELETE FROM products WHERE id = ?")->execute([$pid]);
        audit('DELETE', 'products', $pid, "Deleted product '$pid'");
        flash('ok', "Product '$pid' deleted.");
      }
    } catch (Throwable $e) {
      flash('err', 'Delete failed: ' . $e->getMessage());
    }
    redirect('index.php?page=products');
  }

  if ($action === 'create' || $action === 'update') {
    [$clean, $errors] = validate_product($_POST, $AISLES, $action === 'update');
    if ($errors) {
      // Re-render form with errors + submitted values
      $form   = $clean;
      $mode   = $action === 'create' ? 'new' : 'edit';
      $editId = $clean['id'] ?? '';
    } else {
      try {
        if ($action === 'create') {
          db()->prepare("INSERT INTO products (id, aisle, name, category, price, stock, image_url, active)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
             ->execute([$clean['id'], $clean['aisle'], $clean['name'], $clean['category'], $clean['price'], $clean['stock'], $clean['image_url'], $clean['active']]);
          audit('INSERT', 'products', $clean['id'], "Created product '{$clean['name']}' (" . peso($clean['price']) . ", stock {$clean['stock']})");
          flash('ok', "Product '{$clean['name']}' created with stock {$clean['stock']}.");
        } else {
          $orig = (string)($_POST['original_id'] ?? '');
          if ($orig === '' || $orig !== $clean['id']) {
            // Changing the primary key is forbidden to keep FK history stable.
            flash('err', 'SKU cannot be changed after creation.');
            redirect('index.php?page=products&edit=' . urlencode($orig));
          }
          db()->prepare("UPDATE products SET aisle=?, name=?, category=?, price=?, stock=?, image_url=?, active=? WHERE id=?")
             ->execute([$clean['aisle'], $clean['name'], $clean['category'], $clean['price'], $clean['stock'], $clean['image_url'], $clean['active'], $clean['id']]);
          audit('UPDATE', 'products', $clean['id'], "Updated product '{$clean['name']}' (" . peso($clean['price']) . ", stock {$clean['stock']})");
          flash('ok', "Product '{$clean['name']}' updated.");
        }
        redirect('index.php?page=products');
      } catch (PDOException $e) {
        if ((int)$e->getCode() === 23505) { // unique_violation
          flash('err', "A product with SKU '{$clean['id']}' already exists.");
          redirect('index.php?page=products&action=new');
        }
        flash('err', 'Save failed: ' . $e->getMessage());
        redirect('index.php?page=products');
      }
    }
  }
}

// --------------------------------------------------------------------------
// Mode routing
// --------------------------------------------------------------------------
$mode   = $mode   ?? ((isset($_GET['action']) && $_GET['action'] === 'new') ? 'new' : (isset($_GET['edit']) ? 'edit' : 'list'));
$editId = $editId ?? (string)($_GET['edit'] ?? '');
$form   = $form   ?? null;

if ($mode === 'edit' && $form === null) {
  $st = db()->prepare("SELECT * FROM products WHERE id = ?");
  $st->execute([$editId]);
  $form = $st->fetch();
  if (!$form) { flash('err', "Product '$editId' not found."); redirect('index.php?page=products'); }
}

// Default blank form for "new"
if ($mode === 'new' && $form === null) {
  $form = ['id' => '', 'aisle' => 'games', 'name' => '', 'category' => '', 'price' => '', 'stock' => 0, 'image_url' => '', 'active' => true];
}

// --------------------------------------------------------------------------
// List data (list mode only)
// --------------------------------------------------------------------------
if ($mode === 'list') {
  $q = trim((string)($_GET['q'] ?? ''));
  if ($q !== '') {
    $st = db()->prepare("SELECT * FROM products WHERE name ILIKE ? OR id ILIKE ? ORDER BY aisle, name");
    $st->execute(["%$q%", "%$q%"]);
  } else {
    $st = db()->query("SELECT * FROM products ORDER BY aisle, name");
  }
  $products = $st->fetchAll();
}

ob_start(); ?>

<?php if ($mode === 'list'): ?>
  <div class="page-head page-head-row">
    <div>
      <p class="eyebrow-brand">Point of Sale</p>
      <h1 class="page-h1">Products</h1>
      <p class="page-sub">Manage the catalog that feeds the POS Terminal.</p>
    </div>
    <div class="page-head-actions">
      <form method="GET" action="index.php" class="inline-search">
        <input type="hidden" name="page" value="products">
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search by name or SKU…" aria-label="Search products">
        <?php if ($q): ?><a class="inline-search-clear" href="index.php?page=products" aria-label="Clear">×</a><?php endif; ?>
      </form>
      <a class="btn blue" href="index.php?page=products&action=new">＋ Add Product</a>
    </div>
  </div>

  <div class="data-table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>SKU</th>
          <th>Image</th>
          <th>Product Name</th>
          <th>Aisle</th>
          <th>Category</th>
          <th class="num">Price</th>
          <th class="num">Stock</th>
          <th>Status</th>
          <th class="actions">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($products)): ?>
          <tr><td colspan="9" class="data-empty">No products match “<?= e($q) ?>”.</td></tr>
        <?php else: foreach ($products as $p): ?>
          <tr>
            <td class="mono"><?= e($p['id']) ?></td>
            <td><?php if ($p['image_url']): ?><img class="thumb" src="<?= e($p['image_url']) ?>" alt="" loading="lazy"><?php else: ?><span class="thumb thumb-empty">—</span><?php endif; ?></td>
            <td class="strong"><?= e($p['name']) ?></td>
            <td><?= e($AISLES[$p['aisle']] ?? $p['aisle']) ?></td>
            <td class="muted-cell"><?= e((string)$p['category']) ?></td>
            <td class="num strong"><?= peso($p['price']) ?></td>
            <td class="num">
              <?php $s = (int)$p['stock']; $k = 'badge-success';
                if ($s === 0) $k = 'badge-danger';
                elseif ($s < 10) $k = 'badge-warning';
              ?>
              <span class="badge <?= $k ?>"><?= $s ?></span>
            </td>
            <td>
              <?php if ($p['active']): ?>
                <span class="badge badge-success">Active</span>
              <?php else: ?>
                <span class="badge badge-muted">Inactive</span>
              <?php endif; ?>
            </td>
            <td class="actions">
              <a class="btn-icon" href="index.php?page=products&edit=<?= e(urlencode($p['id'])) ?>" title="Edit">✎</a>
              <button type="button" class="btn-icon btn-icon-danger"
                      data-confirm="Delete product “<?= e($p['name']) ?>” (SKU <?= e($p['id']) ?>)? This cannot be undone."
                      data-confirm-form="#form-del-<?= e($p['id']) ?>"
                      title="Delete">🗑</button>
              <form id="form-del-<?= e($p['id']) ?>" method="POST" action="index.php?page=products" style="display:none">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= e($p['id']) ?>">
              </form>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

<?php else: /* FORM MODE: new or edit */ ?>

  <div class="page-head">
    <p class="eyebrow-brand">Point of Sale · Products</p>
    <h1 class="page-h1"><?= $mode === 'new' ? 'Add Product' : 'Edit · ' . e($form['name'] ?: $form['id']) ?></h1>
  </div>

  <form method="POST" action="index.php?page=products" class="form-card">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $mode === 'new' ? 'create' : 'update' ?>">
    <?php if ($mode === 'edit'): ?><input type="hidden" name="original_id" value="<?= e($form['id']) ?>"><?php endif; ?>

    <div class="form-grid">
      <label class="field">
        <span class="field-label">SKU (ID) <span class="req">*</span></span>
        <input type="text" name="id" value="<?= e($form['id']) ?>" <?= $mode === 'edit' ? 'readonly' : 'required pattern="[a-z0-9_]{1,40}"' ?>>
        <?php if (!empty($errors['id'])): ?><span class="field-err"><?= e($errors['id']) ?></span><?php endif; ?>
        <span class="field-hint">Lowercase letters, numbers, underscores. Max 40. Example: <span class="mono">leather_satchel</span></span>
      </label>

      <label class="field">
        <span class="field-label">Aisle <span class="req">*</span></span>
        <select name="aisle" required>
          <?php foreach ($AISLES as $k => $lbl): ?>
            <option value="<?= e($k) ?>" <?= $form['aisle'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['aisle'])): ?><span class="field-err"><?= e($errors['aisle']) ?></span><?php endif; ?>
      </label>

      <label class="field field-wide">
        <span class="field-label">Product Name <span class="req">*</span></span>
        <input type="text" name="name" value="<?= e($form['name']) ?>" required maxlength="120">
        <?php if (!empty($errors['name'])): ?><span class="field-err"><?= e($errors['name']) ?></span><?php endif; ?>
      </label>

      <label class="field">
        <span class="field-label">Category</span>
        <input type="text" name="category" value="<?= e((string)$form['category']) ?>" maxlength="80" placeholder="e.g. Fitness, MOBA, Self-Help">
        <?php if (!empty($errors['category'])): ?><span class="field-err"><?= e($errors['category']) ?></span><?php endif; ?>
      </label>

      <label class="field">
        <span class="field-label">Price (₱) <span class="req">*</span></span>
        <input type="number" step="0.01" min="0" name="price" value="<?= e((string)$form['price']) ?>" required>
        <?php if (!empty($errors['price'])): ?><span class="field-err"><?= e($errors['price']) ?></span><?php endif; ?>
      </label>

      <label class="field">
        <span class="field-label">Stock on Hand <span class="req">*</span></span>
        <input type="number" step="1" min="0" name="stock" value="<?= e((string)($form['stock'] ?? 0)) ?>" required>
        <span class="field-hint">Units available. POS SAVE decrements this. Set to 0 to mark as out of stock without hiding the product.</span>
        <?php if (!empty($errors['stock'])): ?><span class="field-err"><?= e($errors['stock']) ?></span><?php endif; ?>
      </label>

      <label class="field field-wide">
        <span class="field-label">Image URL</span>
        <input type="url" name="image_url" value="<?= e((string)$form['image_url']) ?>" placeholder="https://…">
        <?php if (!empty($errors['image_url'])): ?><span class="field-err"><?= e($errors['image_url']) ?></span><?php endif; ?>
        <span class="field-hint">Paste a direct image link. Leave blank to show a grey placeholder in the POS.</span>
      </label>

      <label class="field checkbox-field">
        <input type="checkbox" name="active" value="1" <?= $form['active'] ? 'checked' : '' ?>>
        <span>Active (visible in POS Terminal)</span>
      </label>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn blue"><?= $mode === 'new' ? 'Save Product' : 'Update Product' ?></button>
      <a class="btn-outline" href="index.php?page=products">Cancel</a>
    </div>
  </form>

<?php endif; $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
