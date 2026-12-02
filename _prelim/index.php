<?php
session_start();
require __DIR__ . '/pos_logic.php';
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Simple Store — Sales and inventory</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body data-active="<?php echo htmlspecialchars($page); ?>">
<form method="POST">
  <!-- Hidden CALCULATE CHANGE first: Enter inside Cash Given triggers this, not a product -->
  <button type="submit" name="calculate" value="<?php echo htmlspecialchars($page); ?>" class="sr-only" tabindex="-1">CALCULATE CHANGE</button>
  <input type="hidden" name="current_page" id="currentPage" value="<?php echo htmlspecialchars($page); ?>">
<div class="store-wrap">
  <header class="topbar">
    <div class="brand">
      <div>
        <p class="brand-title">Simple Store</p>
        <p class="eyebrow">Sales and inventory</p>
      </div>
    </div>
  </header>

  <section class="hero">
    <div class="hero-left">
      <div>
        <p class="eyebrow-blue">Browse the aisles</p>
        <h1 class="page-title">Simple Store</h1>
      </div>
    </div>
    <div class="hero-right">
      <label class="search"><input id="productSearch" type="text" value="" placeholder="Search products" autocomplete="off"></label>
      <select id="pageSelect"><option value="" disabled>Choose a product page</option><?php foreach ($AISLES as $k => $lbl): ?><option value="<?php echo $k; ?>"<?php echo $k === $page ? ' selected' : ''; ?>><?php echo htmlspecialchars($lbl); ?></option><?php endforeach; ?></select>
    </div>
  </section>

<?php foreach ($AISLES as $aisle => $aisleLabel):
  $order = $_SESSION['orders'][$aisle];
  $t = aisle_totals($aisle);
  $cashRaw = $order['cash'];
  $change = $order['change'];
  $msg = $order['msg'];
  $editing = $order['editing'];
  $txs = array_values(array_filter($_SESSION['transactions'], function ($x) use ($aisle) { return $x['aisle'] === $aisle; }));
  $updateVal = $editing ? $editing : ($txs ? end($txs)['id'] : '');
?>
  <div class="page<?php echo $aisle === $page ? ' active' : ''; ?>" data-page="<?php echo $aisle; ?>">
    <p class="eyebrow-blue"><?php echo htmlspecialchars($aisleLabel); ?></p>
    <div class="product-head"><h2>Available products</h2><span><?php echo count($CATALOG[$aisle]); ?> items</span></div>
    <section class="grid">
<?php foreach ($CATALOG[$aisle] as $pid => $p): ?>
      <button type="submit" name="add" value="<?php echo $aisle . ':' . $pid; ?>" class="card prod<?php echo isset($order['items'][$pid]) ? ' selected' : ''; ?>" title="Add <?php echo htmlspecialchars($p['name']); ?>" data-search="<?php echo htmlspecialchars(mb_strtolower($p['name'] . ' ' . $p['cat'], 'UTF-8')); ?>">
        <span class="media"><img src="<?php echo htmlspecialchars($p['img']); ?>" alt="<?php echo htmlspecialchars($p['name']); ?>" loading="lazy"></span>
        <span class="card-body"><span class="name"><?php echo htmlspecialchars($p['name']); ?></span><span class="cat"><?php echo htmlspecialchars($p['cat']); ?></span><span class="price"><?php echo peso($p['price']); ?></span><?php if (isset($order['items'][$pid])): ?><span class="inqty">× <?php echo (int)$order['items'][$pid]; ?></span><?php endif; ?></span>
      </button>
<?php endforeach; ?>
      <p class="no-match" hidden>No products match your search.</p>
    </section>
    <section class="order">
      <div class="order-col">
        <h2>Order Details:<?php if ($editing): ?> <small class="editing-badge">Editing #<?php echo htmlspecialchars($editing); ?></small><?php endif; ?></h2>
        <div class="panel">
          <?php if ($msg): ?><p class="notice<?php echo (strpos($msg, 'Insufficient') !== false || strpos($msg, 'empty') !== false || strpos($msg, 'Invalid') !== false) ? ' err' : ' ok'; ?>"><?php echo htmlspecialchars($msg); ?></p><?php endif; ?>
          <div class="rows">
<?php if (empty($order['items'])): ?>
            <div class="detail-row"><span>Order is empty</span><strong>—</strong></div>
<?php else: ?>
<?php foreach ($order['items'] as $pid => $q): if (!isset($CATALOG[$aisle][$pid])) continue; $p = $CATALOG[$aisle][$pid]; $line = $p['price'] * (int)$q; ?>
            <div class="oline">
              <div class="order-head"><img src="<?php echo htmlspecialchars($p['img']); ?>" alt="<?php echo htmlspecialchars($p['name']); ?>"><div><p class="oh-name"><?php echo htmlspecialchars($p['name']); ?></p><p class="oh-cat"><?php echo htmlspecialchars($p['cat']); ?> · <?php echo peso($p['price']); ?></p></div></div>
              <div class="detail-row"><span>Quantity:</span><span class="qty"><button type="submit" name="decrease" value="<?php echo $aisle . ':' . $pid; ?>">-</button><b><?php echo (int)$q; ?></b><button type="submit" name="increase" value="<?php echo $aisle . ':' . $pid; ?>">+</button></span></div>
              <div class="detail-row"><span>Line Total:</span><strong><?php echo peso($line); ?></strong></div>
              <div class="detail-row"><span></span><button type="submit" name="remove" value="<?php echo $aisle . ':' . $pid; ?>" class="link-remove">Remove</button></div>
            </div>
<?php endforeach; ?>
<?php endif; ?>
            <div class="detail-row"><span>Subtotal:</span><strong><?php echo peso($t['subtotal']); ?></strong></div>
            <div class="detail-row"><span>Total Quantity:</span><strong><?php echo (int)$t['qty']; ?></strong></div>
            <div class="detail-row"><span>Total Discount Given (<?php echo htmlspecialchars($DISCOUNTS[$order['discount']]['label']); ?>):</span><strong class="red"><?php echo peso($t['discount']); ?></strong></div>
            <div class="detail-row"><span>Total Discounted Amount:</span><strong class="black"><?php echo peso($t['total']); ?></strong></div>
            <div class="cash-row"><span><label for="cash-<?php echo $aisle; ?>">Cash Given:</label></span><input id="cash-<?php echo $aisle; ?>" type="text" inputmode="decimal" name="cash_given[<?php echo $aisle; ?>]" placeholder="0.00" value="<?php echo htmlspecialchars($cashRaw); ?>"></div>
            <div class="detail-row"><span>Change:</span><strong class="black"><?php echo $change === null ? ($msg !== '' ? htmlspecialchars($msg) : peso(0)) : peso($change); ?></strong></div>
          </div>
        </div>
        <div class="panel saved">
          <h3>Saved Transactions</h3>
          <?php if (empty($txs)): ?><p class="muted">No saved transactions for this aisle yet.</p>
          <?php else: ?>
          <div class="saved-row">
            <select name="load_pick[<?php echo $aisle; ?>]" class="form-control">
              <?php foreach (array_reverse($txs) as $tx): ?><option value="<?php echo htmlspecialchars($tx['id']); ?>">Transaction #<?php echo htmlspecialchars($tx['id']); ?> — <?php echo htmlspecialchars($tx['ts']); ?> — <?php echo peso($tx['total']); ?></option><?php endforeach; ?>
            </select>
            <button type="submit" name="load" value="" class="btn dark load-btn" data-aisle="<?php echo $aisle; ?>">LOAD</button>
          </div>
          <p class="muted">LOAD copies it into this cart — edit, then press UPDATE to replace the same ID.</p>
          <?php endif; ?>
        </div>
      </div>
      <div class="order-col">
        <h2>Order Discount Options:</h2>
        <div class="panel">
          <div class="radios" data-aisle="<?php echo $aisle; ?>">
            <?php foreach ($DISCOUNTS as $dk => $d): ?><label><input type="radio" name="discount[<?php echo $aisle; ?>]" value="<?php echo $dk; ?>"<?php echo $order['discount'] === $dk ? ' checked' : ''; ?>><?php echo htmlspecialchars($d['label']); ?></label><?php endforeach; ?>
          </div>
          <div class="actions">
            <button type="submit" name="calculate" value="<?php echo $aisle; ?>" class="btn blue">CALCULATE CHANGE</button>
            <button type="submit" name="new" value="<?php echo $aisle; ?>" class="btn red">NEW</button>
            <button type="submit" name="save" value="<?php echo $aisle; ?>" class="btn amber">SAVE</button>
            <button type="submit" name="update" value="<?php echo htmlspecialchars($updateVal); ?>" class="btn dark"<?php echo $updateVal === '' ? ' disabled' : ''; ?>>UPDATE</button>
          </div>
          <div class="pad"><div class="keys" data-aisle="<?php echo $aisle; ?>">
            <button type="button" data-k="C">C</button><button type="button" data-k="noop">÷</button><button type="button" data-k="noop">×</button><button type="button" data-k="back" aria-label="Backspace">←</button>
            <button type="button" data-k="7">7</button><button type="button" data-k="8">8</button><button type="button" data-k="9">9</button><button type="button" data-k="noop">-</button>
            <button type="button" data-k="4">4</button><button type="button" data-k="5">5</button><button type="button" data-k="6">6</button><button type="button" data-k="noop">+</button>
            <button type="button" data-k="1">1</button><button type="button" data-k="2">2</button><button type="button" data-k="3">3</button>
            <button type="submit" name="calculate" value="<?php echo $aisle; ?>" class="btn blue enter">ENTER</button>
            <button type="button" data-k="0" class="zero">0</button><button type="button" data-k=".">.</button>
          </div></div>
          <div class="totals"><div><p>Total discounted amount</p><p class="big-blue"><?php echo peso($t['total']); ?></p></div><div><p>Change due</p><p class="big-dark"><?php echo $change === null ? peso(0) : peso($change); ?></p></div></div>
        </div>
      </div>
    </section>
  </div>

<?php endforeach; ?>
  <footer><span>Simple Store · Product order calculator</span><span>5 product pages · 5 separate carts.</span></footer>
</div>
</form>
<script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
<script src="assets/js/pages.js"></script>
<script>
// jQuery ONLY: (1) discount auto-submit, (2) keypad typing. No calculations.
$(function () {
  var $sel = $('#pageSelect');
  $sel.on('change', function () { window.location = 'index.php?page=' + encodeURIComponent($(this).val()); });
  function show(key) {
    $('.page').each(function () { $(this).toggleClass('active', $(this).data('page') === key); });
    document.body.dataset.active = key;
    $('#currentPage').val(key);
  }
  show($sel.val() || 'games');

  // 1. discount change -> submit single form (PHP recalculates)
  $('input[name^="discount"]').on('change', function () {
    var aisle = $(this).closest('.radios').data('aisle');
    if (aisle) $('#currentPage').val(aisle);
    $(this).closest('form').submit();
  });

  // LOAD buttons: use selected option of same aisle panel
  $('.load-btn').on('click', function () {
    var aisle = $(this).data('aisle');
    var v = $('select[name="load_pick[' + aisle + ']"]').val();
    if (v) $(this).val(v);
  });

  // 2. keypad -> type into that aisle's Cash Given only
  $('.keys button[data-k]').on('click', function () {
    var $keys = $(this).closest('.keys');
    var aisle = $keys.data('aisle');
    var $cash = $('#cash-' + aisle);
    if (!$cash.length) return;
    var k = $(this).data('k');
    var cur = $cash.val() || '';
    if (k === 'C') { $cash.val(''); }
    else if (k === 'back') { $cash.val(cur.slice(0, -1)); }
    else if (k === 'noop') { return; }
    else if (k === '.') { if (cur.indexOf('.') === -1) $cash.val(cur === '' ? '0.' : cur + '.'); }
    else { $cash.val(cur + String(k)); }
    $cash.focus();
  });
});
</script>
</body>
</html>
