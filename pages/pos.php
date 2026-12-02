<?php
// Phase 1 — POS Terminal (ported from Prelim _prelim/index.php + _prelim/pos_logic.php)
// Session holds the in-progress 5-cart state. Transactions persist to Postgres.
// Catalog comes from the products table (seeded in migrations/002_products.sql).

$PAGE_TITLE = 'POS Terminal';
$PAGE_KEY   = 'pos';

// --------------------------------------------------------------------------
// Config
// --------------------------------------------------------------------------
$AISLES = [
  'games'     => 'Video Games',
  'books'     => 'Books',
  'sports'    => 'Sports Equipment',
  'computer'  => 'Computer Parts',
  'furniture' => 'Furniture',
];
$DISCOUNTS = [
  'senior'   => ['label' => 'Senior Citizen',  'rate' => 0.20],
  'card'     => ['label' => 'With Disc. Card', 'rate' => 0.10],
  'employee' => ['label' => 'Employee Disc',   'rate' => 0.10],
  'none'     => ['label' => 'No Discount',     'rate' => 0.00],
];

// --------------------------------------------------------------------------
// Catalog from DB (grouped by aisle)
// --------------------------------------------------------------------------
$CATALOG = [];
foreach ($AISLES as $a => $_) $CATALOG[$a] = [];
$rows = db()->query("SELECT id, aisle, name, category, price, image_url, stock FROM products WHERE active = TRUE ORDER BY aisle, name")->fetchAll();
foreach ($rows as $r) {
  if (!isset($CATALOG[$r['aisle']])) continue;
  $CATALOG[$r['aisle']][$r['id']] = [
    'name'  => $r['name'],
    'cat'   => (string)$r['category'],
    'price' => (float)$r['price'],
    'img'   => (string)$r['image_url'],
    'stock' => (int)$r['stock'],
  ];
}

// --------------------------------------------------------------------------
// Session defaults (5 separate carts, same shape as Prelim)
// --------------------------------------------------------------------------
if (!isset($_SESSION['orders']) || !is_array($_SESSION['orders'])) $_SESSION['orders'] = [];
foreach ($AISLES as $a => $_) {
  $defaults = ['items' => [], 'discount' => 'none', 'cash' => '', 'change' => null, 'msg' => '', 'editing' => null];
  if (!isset($_SESSION['orders'][$a])) {
    $_SESSION['orders'][$a] = $defaults;
  } else {
    $_SESSION['orders'][$a] += $defaults;
    if (!is_array($_SESSION['orders'][$a]['items'])) $_SESSION['orders'][$a]['items'] = [];
    if (!isset($DISCOUNTS[$_SESSION['orders'][$a]['discount']])) $_SESSION['orders'][$a]['discount'] = 'none';
  }
}

// --------------------------------------------------------------------------
// Helpers
// --------------------------------------------------------------------------
$aisle_totals = function (string $aisle) use (&$CATALOG, &$DISCOUNTS): array {
  $o = $_SESSION['orders'][$aisle];
  $subtotal = 0.0; $qty = 0;
  foreach ($o['items'] as $pid => $q) {
    if (!isset($CATALOG[$aisle][$pid])) continue;
    $q = max(0, (int)$q);
    $subtotal += $CATALOG[$aisle][$pid]['price'] * $q;
    $qty += $q;
  }
  $rate = $DISCOUNTS[$o['discount']]['rate'];
  $disc = $subtotal * $rate;
  return ['subtotal' => $subtotal, 'qty' => $qty, 'rate' => $rate, 'discount' => $disc, 'total' => $subtotal - $disc];
};

$parse_cash = function ($raw) {
  if ($raw === null || $raw === '') return 0.0;
  $c = preg_replace('/[^0-9.]/', '', (string)$raw);
  if ($c === '' || $c === '.') return 0.0;
  if (substr_count($c, '.') > 1) return null;
  return (float)$c;
};

$split_aisle_pid = function ($v): array {
  $p = explode(':', (string)$v, 2);
  return (count($p) === 2) ? [$p[0], $p[1]] : [null, null];
};

$next_sale_id = function (): string {
  return sprintf('%04d', (int)db()->query("SELECT nextval('sale_id_seq')")->fetchColumn());
};

$load_tx_by_sale = function (string $sale_id): ?array {
  $st = db()->prepare("SELECT * FROM transactions WHERE sale_id = ? LIMIT 1");
  $st->execute([$sale_id]);
  $tx = $st->fetch();
  if (!$tx) return null;
  $st2 = db()->prepare("SELECT product_id, quantity FROM transaction_items WHERE transaction_id = ?");
  $st2->execute([$tx['id']]);
  $items = [];
  foreach ($st2->fetchAll() as $it) $items[$it['product_id']] = (int)$it['quantity'];
  $tx['items'] = $items;
  return $tx;
};

$write_items = function (int $txId, string $aisle) use (&$CATALOG) {
  $ins = db()->prepare("INSERT INTO transaction_items (transaction_id, product_id, quantity, unit_price, line_total) VALUES (?,?,?,?,?)");
  foreach ($_SESSION['orders'][$aisle]['items'] as $pid => $q) {
    if (!isset($CATALOG[$aisle][$pid])) continue;
    $price = $CATALOG[$aisle][$pid]['price'];
    $ins->execute([$txId, $pid, (int)$q, $price, $price * (int)$q]);
  }
};

$insert_tx = function (string $aisle, string $sale_id, array $t, float $cash, ?int $cashier_id) use ($write_items, &$CATALOG) {
  $pdo = db(); $pdo->beginTransaction();
  try {
    // Inventory check — lock the rows we're about to decrement, verify stock >= qty.
    $items = $_SESSION['orders'][$aisle]['items'];
    foreach ($items as $pid => $q) {
      if (!isset($CATALOG[$aisle][$pid])) continue;
      $st = $pdo->prepare("SELECT stock FROM products WHERE id = ? FOR UPDATE");
      $st->execute([$pid]);
      $stock = (int)$st->fetchColumn();
      if ($stock < (int)$q) {
        $pdo->rollBack();
        throw new RuntimeException("Not enough stock of '{$CATALOG[$aisle][$pid]['name']}': need " . (int)$q . ", only $stock available.");
      }
    }
    // Insert the transaction
    $disc = $_SESSION['orders'][$aisle]['discount'];
    $st = $pdo->prepare("INSERT INTO transactions
        (sale_id, aisle, discount_type, discount_rate, subtotal, discount_amt, total, cash_given, change_due, cashier_id)
        VALUES (?,?,?,?,?,?,?,?,?,?) RETURNING id");
    $st->execute([$sale_id, $aisle, $disc, $t['rate'], $t['subtotal'], $t['discount'], $t['total'], $cash, $cash - $t['total'], $cashier_id]);
    $txId = (int)$st->fetchColumn();
    $write_items($txId, $aisle);
    // Decrement stock
    $dec = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
    foreach ($items as $pid => $q) {
      if (!isset($CATALOG[$aisle][$pid])) continue;
      $dec->execute([(int)$q, $pid]);
    }
    $pdo->commit();
    return $txId;
  } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
};

$update_tx = function (string $sale_id, string $aisle, array $t, float $cash) use ($write_items, &$CATALOG) {
  $pdo = db(); $pdo->beginTransaction();
  try {
    $st = $pdo->prepare("SELECT id FROM transactions WHERE sale_id = ?");
    $st->execute([$sale_id]);
    $txId = (int)$st->fetchColumn();
    if (!$txId) throw new RuntimeException("Transaction not found");

    // Compute stock delta per product: new_qty − old_qty
    // Positive delta = sell more units → need stock; negative = returning units → add back
    $oldSt = $pdo->prepare("SELECT product_id, quantity FROM transaction_items WHERE transaction_id = ?");
    $oldSt->execute([$txId]);
    $oldItems = [];
    foreach ($oldSt->fetchAll() as $row) $oldItems[$row['product_id']] = (int)$row['quantity'];

    $newItems = [];
    foreach ($_SESSION['orders'][$aisle]['items'] as $pid => $q) {
      if (isset($CATALOG[$aisle][$pid])) $newItems[$pid] = (int)$q;
    }

    $deltas = []; // pid => delta
    foreach ($newItems as $pid => $q) $deltas[$pid] = ($deltas[$pid] ?? 0) + $q;
    foreach ($oldItems as $pid => $q) $deltas[$pid] = ($deltas[$pid] ?? 0) - $q;

    // Verify stock availability for positive deltas
    foreach ($deltas as $pid => $d) {
      if ($d <= 0) continue;
      $stSt = $pdo->prepare("SELECT stock, name FROM products WHERE id = ? FOR UPDATE");
      $stSt->execute([$pid]);
      $row = $stSt->fetch();
      $stockLeft = (int)($row['stock'] ?? 0);
      if ($stockLeft < $d) {
        $pdo->rollBack();
        throw new RuntimeException("Not enough stock of '" . ($row['name'] ?? $pid) . "': need $d more, only $stockLeft available.");
      }
    }

    // Update transaction + items
    $disc = $_SESSION['orders'][$aisle]['discount'];
    $pdo->prepare("UPDATE transactions SET aisle=?, discount_type=?, discount_rate=?, subtotal=?, discount_amt=?, total=?, cash_given=?, change_due=? WHERE id=?")
        ->execute([$aisle, $disc, $t['rate'], $t['subtotal'], $t['discount'], $t['total'], $cash, $cash - $t['total'], $txId]);
    $pdo->prepare("DELETE FROM transaction_items WHERE transaction_id = ?")->execute([$txId]);
    $write_items($txId, $aisle);

    // Apply deltas to product stock
    $adj = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
    foreach ($deltas as $pid => $d) {
      if ($d === 0) continue;
      $adj->execute([$d, $pid]);
    }

    $pdo->commit();
    return $txId;
  } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
};

$aisle_current = (isset($_GET['aisle']) && isset($AISLES[$_GET['aisle']])) ? $_GET['aisle'] : 'games';

// --------------------------------------------------------------------------
// POST + PRG
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $go = $aisle_current;
  if (isset($_POST['current_page']) && isset($AISLES[$_POST['current_page']])) $go = $_POST['current_page'];

  // Pull cash + discount for every aisle submitted (the form only renders the active aisle)
  foreach ($AISLES as $a => $_) {
    if (isset($_POST['discount'][$a]) && isset($DISCOUNTS[$_POST['discount'][$a]])) {
      $_SESSION['orders'][$a]['discount'] = $_POST['discount'][$a];
    }
    if (isset($_POST['cash_given'][$a])) {
      $raw = substr(trim((string)$_POST['cash_given'][$a]), 0, 20);
      if ($raw === '' || preg_match('/^\d{0,10}(\.\d{0,2})?$/', $raw)) {
        $_SESSION['orders'][$a]['cash'] = $raw;
      }
    }
  }

  $set_msg = function (string $a, string $m) { $_SESSION['orders'][$a]['msg'] = $m; };
  $reeval  = function (string $a) use ($aisle_totals, $parse_cash, $set_msg) {
    $t = $aisle_totals($a);
    $cash = $parse_cash($_SESSION['orders'][$a]['cash']);
    if ($cash === null) { $_SESSION['orders'][$a]['change'] = null; $set_msg($a, 'Invalid cash amount'); return; }
    if ($t['qty'] === 0) return;
    if ($_SESSION['orders'][$a]['change'] !== null) {
      if ($cash < $t['total']) { $_SESSION['orders'][$a]['change'] = null; $set_msg($a, 'Insufficient cash'); }
      else { $_SESSION['orders'][$a]['change'] = $cash - $t['total']; }
    }
  };

  if (isset($_POST['add'])) {
    [$a, $pid] = $split_aisle_pid($_POST['add']);
    if ($a && $pid && isset($CATALOG[$a][$pid])) {
      $go = $a;
      $_SESSION['orders'][$a]['items'][$pid] = (int)($_SESSION['orders'][$a]['items'][$pid] ?? 0) + 1;
      $_SESSION['orders'][$a]['change'] = null; $_SESSION['orders'][$a]['msg'] = '';
      $reeval($a);
    }
  } elseif (isset($_POST['increase'])) {
    [$a, $pid] = $split_aisle_pid($_POST['increase']);
    if ($a && $pid && isset($CATALOG[$a][$pid]) && isset($_SESSION['orders'][$a]['items'][$pid])) {
      $go = $a; $_SESSION['orders'][$a]['items'][$pid]++;
      $_SESSION['orders'][$a]['change'] = null; $_SESSION['orders'][$a]['msg'] = ''; $reeval($a);
    }
  } elseif (isset($_POST['decrease'])) {
    [$a, $pid] = $split_aisle_pid($_POST['decrease']);
    if ($a && $pid && isset($CATALOG[$a][$pid]) && isset($_SESSION['orders'][$a]['items'][$pid])) {
      $go = $a; $_SESSION['orders'][$a]['items'][$pid]--;
      if ($_SESSION['orders'][$a]['items'][$pid] <= 0) unset($_SESSION['orders'][$a]['items'][$pid]);
      $_SESSION['orders'][$a]['change'] = null; $_SESSION['orders'][$a]['msg'] = ''; $reeval($a);
    }
  } elseif (isset($_POST['remove'])) {
    [$a, $pid] = $split_aisle_pid($_POST['remove']);
    if ($a && $pid && isset($_SESSION['orders'][$a]['items'][$pid])) {
      $go = $a; unset($_SESSION['orders'][$a]['items'][$pid]);
      $_SESSION['orders'][$a]['change'] = null; $_SESSION['orders'][$a]['msg'] = ''; $reeval($a);
    }
  } elseif (isset($_POST['calculate'])) {
    $a = (string)$_POST['calculate'];
    if (isset($AISLES[$a])) {
      $go = $a; $t = $aisle_totals($a);
      if ($t['qty'] === 0) { $_SESSION['orders'][$a]['change'] = null; $set_msg($a, 'Order is empty'); }
      else {
        $cash = $parse_cash($_SESSION['orders'][$a]['cash']);
        if ($cash === null)              { $_SESSION['orders'][$a]['change'] = null; $set_msg($a, 'Invalid cash amount'); }
        elseif ($cash < $t['total'])     { $_SESSION['orders'][$a]['change'] = null; $set_msg($a, 'Insufficient cash'); }
        else                             { $_SESSION['orders'][$a]['change'] = $cash - $t['total']; $set_msg($a, ''); }
      }
    }
  } elseif (isset($_POST['new'])) {
    $a = (string)$_POST['new'];
    if (isset($AISLES[$a])) {
      $go = $a;
      $_SESSION['orders'][$a] = ['items'=>[], 'discount'=>'none', 'cash'=>'', 'change'=>null, 'msg'=>'New transaction started', 'editing'=>null];
    }
  } elseif (isset($_POST['save'])) {
    $a = (string)$_POST['save'];
    if (isset($AISLES[$a])) {
      $go = $a; $t = $aisle_totals($a);
      $cash = $parse_cash($_SESSION['orders'][$a]['cash']);
      if ($t['qty'] === 0)                      $set_msg($a, 'Order is empty');
      elseif ($cash === null || $cash < $t['total']) { $_SESSION['orders'][$a]['change'] = null; $set_msg($a, 'Insufficient cash'); }
      else {
        try {
          $sale_id = $next_sale_id();
          $insert_tx($a, $sale_id, $t, $cash, (int)current_user()['id']);
          audit('INSERT', 'transactions', $sale_id, "POS sale #$sale_id · $a · " . peso($t['total']));
          $_SESSION['orders'][$a] = ['items'=>[], 'discount'=>'none', 'cash'=>'', 'change'=>null, 'msg'=>"Saved Transaction #$sale_id", 'editing'=>null];
          flash('ok', "Saved transaction #$sale_id");
        } catch (Throwable $e) { $set_msg($a, 'Save failed: ' . $e->getMessage()); }
      }
    }
  } elseif (isset($_POST['load'])) {
    $sale_id = (string)$_POST['load'];
    $tx = $load_tx_by_sale($sale_id);
    if ($tx) {
      $a = $tx['aisle']; $go = $a;
      $items = [];
      foreach ($tx['items'] as $pid => $q) { if (isset($CATALOG[$a][$pid]) && (int)$q > 0) $items[$pid] = (int)$q; }
      $_SESSION['orders'][$a] = [
        'items'    => $items,
        'discount' => isset($DISCOUNTS[$tx['discount_type']]) ? $tx['discount_type'] : 'none',
        'cash'     => (string)$tx['cash_given'],
        'change'   => null,
        'msg'      => "Loaded Transaction #$sale_id — press UPDATE to save changes",
        'editing'  => $sale_id,
      ];
    }
  } elseif (isset($_POST['update'])) {
    $sale_id = (string)$_POST['update'];
    $tx = $load_tx_by_sale($sale_id);
    if ($tx) {
      $a = $tx['aisle']; $go = $a; $t = $aisle_totals($a);
      $cash = $parse_cash($_SESSION['orders'][$a]['cash']);
      if ($t['qty'] === 0)                      $set_msg($a, 'Order is empty');
      elseif ($cash === null || $cash < $t['total']) { $_SESSION['orders'][$a]['change'] = null; $set_msg($a, 'Insufficient cash'); }
      else {
        try {
          $update_tx($sale_id, $a, $t, $cash);
          audit('UPDATE', 'transactions', $sale_id, "Updated POS sale #$sale_id · $a · " . peso($t['total']));
          $_SESSION['orders'][$a]['change'] = $cash - $t['total'];
          $_SESSION['orders'][$a]['editing'] = null;
          $set_msg($a, "Updated Transaction #$sale_id");
          flash('ok', "Updated transaction #$sale_id");
        } catch (Throwable $e) { $set_msg($a, 'Update failed: ' . $e->getMessage()); }
      }
    }
  } else {
    $reeval($go);
  }

  redirect('index.php?page=pos&aisle=' . urlencode($go));
}

// --------------------------------------------------------------------------
// Render (one aisle at a time)
// --------------------------------------------------------------------------
$aisle  = $aisle_current;
$order  = $_SESSION['orders'][$aisle];
$totals = $aisle_totals($aisle);
$cashRaw = $order['cash'];
$change  = $order['change'];
$msg     = $order['msg'];
$editing = $order['editing'];

// Saved transactions for this aisle (oldest → newest, we show newest first in the dropdown)
$st = db()->prepare("SELECT sale_id, total, created_at FROM transactions WHERE aisle = ? ORDER BY id ASC");
$st->execute([$aisle]);
$txs = $st->fetchAll();
$updateVal = $editing ?: ($txs ? end($txs)['sale_id'] : '');

ob_start(); ?>
<div class="page-head pos-head">
  <div>
    <p class="eyebrow-brand">Point of Sale</p>
    <h1 class="page-h1">POS Terminal</h1>
    <p class="page-sub">Select an aisle, build the order, apply a discount, take cash, give change.</p>
  </div>
  <div class="pos-head-meta">
    <span class="pos-meta-pill"><?= count($CATALOG[$aisle]) ?> items in this aisle</span>
    <span class="pos-meta-pill"><?= count($txs) ?> saved transactions</span>
  </div>
</div>

<div class="aisle-tabs" role="tablist">
  <?php foreach ($AISLES as $k => $label): $act = $k === $aisle; ?>
    <a role="tab" class="aisle-tab<?= $act ? ' active' : '' ?>" href="index.php?page=pos&amp;aisle=<?= e($k) ?>">
      <span class="aisle-tab-label"><?= e($label) ?></span>
      <span class="aisle-tab-count"><?= count($CATALOG[$k]) ?></span>
    </a>
  <?php endforeach; ?>
</div>

<form method="POST" class="pos-form" id="posForm">
  <?= csrf_field() ?>
  <!-- Hidden CALCULATE must be first inside the form: Enter in Cash Given triggers this, not a product. -->
  <button type="submit" name="calculate" value="<?= e($aisle) ?>" class="sr-only" tabindex="-1">CALCULATE CHANGE</button>
  <input type="hidden" name="current_page" id="currentPage" value="<?= e($aisle) ?>">

  <div class="product-head">
    <h2><?= e($AISLES[$aisle]) ?></h2>
    <label class="pos-search">
      <input id="productSearch" type="text" value="" placeholder="Search in this aisle" autocomplete="off">
    </label>
  </div>

  <section class="grid pos-grid">
    <?php foreach ($CATALOG[$aisle] as $pid => $p):
      $stock = (int)$p['stock'];
      $inCart = (int)($order['items'][$pid] ?? 0);
      $available = max(0, $stock - $inCart);
      $out = $stock <= 0;
      $low = !$out && $stock < 10;
    ?>
      <button type="submit" name="add" value="<?= e($aisle . ':' . $pid) ?>"
              class="card prod<?= isset($order['items'][$pid]) ? ' selected' : '' ?><?= $out ? ' out-of-stock' : '' ?>"
              title="<?= $out ? 'Out of stock' : ('Add ' . e($p['name']) . ' (' . $available . ' left)') ?>"
              data-search="<?= e(mb_strtolower($p['name'] . ' ' . $p['cat'], 'UTF-8')) ?>"
              <?= $out ? 'disabled' : '' ?>>
        <span class="media"><img src="<?= e($p['img']) ?>" alt="<?= e($p['name']) ?>" loading="lazy"></span>
        <span class="card-body">
          <span class="name"><?= e($p['name']) ?></span>
          <span class="cat"><?= e($p['cat']) ?></span>
          <span class="price"><?= peso($p['price']) ?></span>
          <span class="stock-badge <?= $out ? 'out' : ($low ? 'low' : 'ok') ?>">
            <?= $out ? 'Out of stock' : ($stock . ' in stock') ?>
          </span>
          <?php if (isset($order['items'][$pid])): ?>
            <span class="inqty">× <?= $inCart ?></span>
          <?php endif; ?>
        </span>
      </button>
    <?php endforeach; ?>
    <p class="no-match" hidden>No products match your search.</p>
  </section>

  <section class="order">
    <!-- LEFT: Order details -->
    <div class="order-col">
      <h2>Order Details<?php if ($editing): ?> <small class="editing-badge">Editing #<?= e($editing) ?></small><?php endif; ?></h2>
      <div class="panel">
        <?php if ($msg): ?>
          <?php $err = (strpos($msg,'Insufficient')!==false || strpos($msg,'empty')!==false || strpos($msg,'Invalid')!==false); ?>
          <p class="notice <?= $err ? 'err' : 'ok' ?>"><?= e($msg) ?></p>
        <?php endif; ?>
        <div class="rows">
          <?php if (empty($order['items'])): ?>
            <div class="detail-row"><span>Order is empty</span><strong>—</strong></div>
          <?php else: foreach ($order['items'] as $pid => $q): if (!isset($CATALOG[$aisle][$pid])) continue; $p = $CATALOG[$aisle][$pid]; $line = $p['price'] * (int)$q; ?>
            <div class="oline">
              <div class="order-head">
                <img src="<?= e($p['img']) ?>" alt="<?= e($p['name']) ?>">
                <div>
                  <p class="oh-name"><?= e($p['name']) ?></p>
                  <p class="oh-cat"><?= e($p['cat']) ?> · <?= peso($p['price']) ?></p>
                </div>
              </div>
              <div class="detail-row">
                <span>Quantity</span>
                <span class="qty">
                  <button type="submit" name="decrease" value="<?= e($aisle . ':' . $pid) ?>">−</button>
                  <b><?= (int)$q ?></b>
                  <button type="submit" name="increase" value="<?= e($aisle . ':' . $pid) ?>">+</button>
                </span>
              </div>
              <div class="detail-row"><span>Line Total</span><strong><?= peso($line) ?></strong></div>
              <div class="detail-row">
                <span></span>
                <button type="submit" name="remove" value="<?= e($aisle . ':' . $pid) ?>" class="link-remove">Remove</button>
              </div>
            </div>
          <?php endforeach; endif; ?>

          <div class="detail-row"><span>Subtotal</span><strong><?= peso($totals['subtotal']) ?></strong></div>
          <div class="detail-row"><span>Total Quantity</span><strong><?= (int)$totals['qty'] ?></strong></div>
          <div class="detail-row">
            <span>Total Discount Given (<?= e($DISCOUNTS[$order['discount']]['label']) ?>)</span>
            <strong class="red"><?= peso($totals['discount']) ?></strong>
          </div>
          <div class="detail-row"><span>Total Discounted Amount</span><strong class="black"><?= peso($totals['total']) ?></strong></div>

          <div class="cash-row">
            <span><label for="cash-<?= e($aisle) ?>">Cash Given</label></span>
            <input id="cash-<?= e($aisle) ?>" type="text" inputmode="decimal"
                   name="cash_given[<?= e($aisle) ?>]" placeholder="0.00" value="<?= e($cashRaw) ?>">
          </div>
          <div class="detail-row">
            <span>Change</span>
            <strong class="black"><?= $change === null ? ($msg !== '' ? e($msg) : peso(0)) : peso($change) ?></strong>
          </div>
        </div>
      </div>

      <!-- Saved Transactions -->
      <div class="panel saved">
        <h3>Saved Transactions</h3>
        <?php if (empty($txs)): ?>
          <p class="muted">No saved transactions for this aisle yet.</p>
        <?php else: ?>
          <div class="saved-row">
            <select name="load_pick[<?= e($aisle) ?>]" class="pos-select" id="loadPick-<?= e($aisle) ?>">
              <?php foreach (array_reverse($txs) as $tx): ?>
                <option value="<?= e($tx['sale_id']) ?>">
                  Transaction #<?= e($tx['sale_id']) ?> — <?= e(date('M j, Y g:i A', strtotime($tx['created_at']))) ?> — <?= peso($tx['total']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <button type="submit" name="load" value="" class="btn dark load-btn" data-aisle="<?= e($aisle) ?>">LOAD</button>
          </div>
          <p class="muted">LOAD copies it into this cart — edit, then press UPDATE to replace the same transaction.</p>
        <?php endif; ?>
      </div>
    </div>

    <!-- RIGHT: Discount, actions, keypad, totals -->
    <div class="order-col">
      <h2>Order Discount Options</h2>
      <div class="panel">
        <div class="radios" data-aisle="<?= e($aisle) ?>">
          <?php foreach ($DISCOUNTS as $dk => $d): ?>
            <label>
              <input type="radio" name="discount[<?= e($aisle) ?>]" value="<?= e($dk) ?>"
                     <?= $order['discount'] === $dk ? 'checked' : '' ?>>
              <?= e($d['label']) ?>
            </label>
          <?php endforeach; ?>
        </div>

        <div class="actions">
          <button type="submit" name="calculate" value="<?= e($aisle) ?>" class="btn blue">CALCULATE CHANGE</button>
          <button type="submit" name="new"       value="<?= e($aisle) ?>" class="btn red">NEW</button>
          <button type="submit" name="save"      value="<?= e($aisle) ?>" class="btn amber">SAVE</button>
          <button type="submit" name="update"    value="<?= e($updateVal) ?>" class="btn dark"
                  <?= $updateVal === '' ? 'disabled' : '' ?>>UPDATE</button>
        </div>

        <div class="pad">
          <div class="keys" data-aisle="<?= e($aisle) ?>">
            <button type="button" data-k="C">C</button>
            <button type="button" data-k="noop">÷</button>
            <button type="button" data-k="noop">×</button>
            <button type="button" data-k="back" aria-label="Backspace">←</button>
            <button type="button" data-k="7">7</button>
            <button type="button" data-k="8">8</button>
            <button type="button" data-k="9">9</button>
            <button type="button" data-k="noop">−</button>
            <button type="button" data-k="4">4</button>
            <button type="button" data-k="5">5</button>
            <button type="button" data-k="6">6</button>
            <button type="button" data-k="noop">+</button>
            <button type="button" data-k="1">1</button>
            <button type="button" data-k="2">2</button>
            <button type="button" data-k="3">3</button>
            <button type="submit"  name="calculate" value="<?= e($aisle) ?>" class="btn blue enter">ENTER</button>
            <button type="button" data-k="0" class="zero">0</button>
            <button type="button" data-k=".">.</button>
          </div>
        </div>

        <div class="totals">
          <div>
            <p>Total discounted amount</p>
            <p class="big-blue"><?= peso($totals['total']) ?></p>
          </div>
          <div>
            <p>Change due</p>
            <p class="big-dark"><?= $change === null ? peso(0) : peso($change) ?></p>
          </div>
        </div>
      </div>
    </div>
  </section>
</form>

<script>
/* -----------------------------------------------------------------------
   POS Terminal client (vanilla JS — runs before jQuery/bootstrap load).
   Uses document-level event delegation so handlers survive DOM swaps.

   Primary goal: when the user clicks +, −, add (whole card), or remove,
   the page MUST NOT reload or jump. Instead, fetch() the same POST handler,
   parse the response HTML, and swap just .pos-grid + .order in place.

   Fallback: if fetch() is unavailable or the swap fails, save the current
   scroll position to sessionStorage and let the native form submit happen;
   on the next GET, restore the scroll so the user stays where they were.
   ----------------------------------------------------------------------- */
(function () {
  'use strict';

  var AISLE       = <?= json_encode($aisle) ?>;
  var SCROLL_KEY  = 'pos_scroll_' + AISLE;
  if ('scrollRestoration' in history) history.scrollRestoration = 'manual';

  function saveScroll() {
    try { sessionStorage.setItem(SCROLL_KEY, String(window.scrollY || window.pageYOffset || 0)); } catch (e) {}
  }
  function restoreScroll() {
    var raw = sessionStorage.getItem(SCROLL_KEY);
    if (!raw) return;
    sessionStorage.removeItem(SCROLL_KEY);
    var y = parseInt(raw, 10);
    if (!isFinite(y)) return;
    window.scrollTo(0, y);
    // Re-apply once more after images load (late images can push layout down).
    window.addEventListener('load', function () { window.scrollTo(0, y); }, { once: true });
  }

  // Restore as soon as we have a body (prior paint may already have happened,
  // but one-frame flash is acceptable as a last-resort fallback path).
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', restoreScroll);
  } else {
    restoreScroll();
  }

  /* --- Reusable smooth-update helper --- */
  function smoothUpdate(form, data, busyEl) {
    if (!window.fetch || !window.FormData || !window.DOMParser) {
      // Progressive enhancement: let the browser do a normal submit, after saving scroll.
      saveScroll();
      form.submit();
      return;
    }
    document.body.classList.add('pos-updating');
    if (busyEl) busyEl.disabled = true;

    var scrollY = window.scrollY || window.pageYOffset || 0;
    var url = form.getAttribute('action') || window.location.href;

    fetch(url, {
      method: 'POST',
      body: data,
      credentials: 'same-origin',
      redirect: 'follow',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function (r) { return r.text(); })
    .then(function (html) {
      var doc = new DOMParser().parseFromString(html, 'text/html');
      [['.pos-grid', '.pos-grid'], ['.order', '.order']].forEach(function (pair) {
        var neu = doc.querySelector(pair[0]);
        var old = document.querySelector(pair[1]);
        if (neu && old) old.replaceWith(neu);
      });
      window.scrollTo(0, scrollY);
    })
    .catch(function (err) {
      console.error('POS smooth update failed, submitting form', err);
      saveScroll();
      form.submit();
    })
    .then(function () {
      document.body.classList.remove('pos-updating');
      try { if (busyEl) busyEl.disabled = false; } catch (e) {}
    });
  }

  /* --- Smooth AJAX for +/−/add/remove --- */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('button[name="add"], button[name="increase"], button[name="decrease"], button[name="remove"]');
    if (!btn) return;
    var form = btn.form;
    if (!form) return;
    e.preventDefault();
    var data = new FormData(form);
    data.set(btn.name, btn.value);
    smoothUpdate(form, data, btn);
  });

  /* --- Save scroll before non-AJAX submits (CALCULATE, SAVE, UPDATE, NEW, LOAD) --- */
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form && form.id === 'posForm') saveScroll();
  });

  /* --- Keypad types into Cash Given (delegated) --- */
  document.addEventListener('click', function (e) {
    var kbtn = e.target.closest('.keys button[data-k]');
    if (!kbtn) return;
    var keys  = kbtn.closest('.keys');
    var aisle = keys && keys.getAttribute('data-aisle');
    var cash  = aisle && document.getElementById('cash-' + aisle);
    if (!cash) return;
    var k = kbtn.getAttribute('data-k');
    var cur = cash.value || '';
    if      (k === 'C')    { cash.value = ''; }
    else if (k === 'back') { cash.value = cur.slice(0, -1); }
    else if (k === 'noop') { return; }
    else if (k === '.')    { if (cur.indexOf('.') === -1) cash.value = cur === '' ? '0.' : cur + '.'; }
    else                   { cash.value = cur + String(k); }
    cash.focus();
  });

  /* --- Discount radio: smooth in-place update (no scroll jump) --- */
  document.addEventListener('change', function (e) {
    var t = e.target;
    if (!t || !t.matches || !t.matches('input[name^="discount"]')) return;
    var form = t.closest('form');
    if (!form) return;
    // Sync the hidden current_page input so PHP redirects (fallback) to the right aisle
    var cur = form.querySelector('input[name="current_page"]');
    var radios = t.closest('.radios');
    if (cur && radios && radios.getAttribute('data-aisle')) {
      cur.value = radios.getAttribute('data-aisle');
    }
    var data = new FormData(form);
    // Ensure the chosen discount value is in the payload (FormData captures checked state)
    smoothUpdate(form, data, null);
  });

  /* --- LOAD button carries the selected sale id as its value --- */
  document.addEventListener('click', function (e) {
    var lbtn = e.target.closest('.load-btn');
    if (!lbtn) return;
    var aisle = lbtn.getAttribute('data-aisle');
    var sel   = aisle && document.querySelector('select[name="load_pick[' + aisle + ']"]');
    if (sel && sel.value) lbtn.value = sel.value;
  });

  /* --- Product search filter (delegated) --- */
  document.addEventListener('input', function (e) {
    if (!e.target || e.target.id !== 'productSearch') return;
    var q = (e.target.value || '').toLowerCase().trim();
    var anyVisible = false;
    document.querySelectorAll('.pos-grid .prod').forEach(function (card) {
      var hit = !q || (card.getAttribute('data-search') || '').indexOf(q) !== -1;
      card.style.display = hit ? '' : 'none';
      if (hit) anyVisible = true;
    });
    var noMatch = document.querySelector('.pos-grid .no-match');
    if (noMatch) noMatch.hidden = !q || anyVisible;
  });
})();
</script>
<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
