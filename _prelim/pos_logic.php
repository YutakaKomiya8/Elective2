<?php
// ================= POS LOGIC (calculations + session + POST/PRG) =================
// Included by index.php AFTER session_start(). Outputs nothing; on POST it
// redirects (PRG) and exits. Sets $AISLES, $CATALOG, $DISCOUNTS, $page.
// NOTE: intentionally no closing tag at end of file (avoids stray whitespace breaking headers).

// ================= CATALOG (trusted source of id/name/cat/price/img) =================
$AISLES = [
  'games' => 'Video Games',
  'books' => 'Books',
  'sports' => 'Sports Equipment',
  'computer' => 'Computer Parts',
  'furniture' => 'Furniture',
];

$CATALOG = [
  'games' => [
    'dota2' => ['name' => 'Dota 2', 'cat' => 'MOBA', 'price' => 1299.00, 'img' => 'https://upload.wikimedia.org/wikipedia/en/3/31/Dota_2_Steam_artwork.jpg'],
    'tekken8' => ['name' => 'Tekken 8', 'cat' => 'Fighting', 'price' => 2899.00, 'img' => 'https://encrypted-tbn2.gstatic.com/images?q=tbn:ANd9GcTWivDIPpQYlkvnztT5ua9mlhMd8pkeU6rNP7UPtN06mQZW0l9L'],
    'eldenring' => ['name' => 'Elden Ring', 'cat' => 'Action RPG', 'price' => 2499.00, 'img' => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcSNhzMqBnyE8eJebI8qI9fJgV8L-24UeRfDEWGcxhB6QeJbpJ4p'],
    'palworld' => ['name' => 'Palworld', 'cat' => 'Adventure', 'price' => 1499.00, 'img' => 'https://encrypted-tbn3.gstatic.com/images?q=tbn:ANd9GcT0AZc3Ls8-JHZupuNST874fMrB_dtcdlxlfU9syzpl7Un2LfPy'],
    'gowr' => ['name' => 'God of War Ragnarök', 'cat' => 'Story Action', 'price' => 3199.00, 'img' => 'https://encrypted-tbn3.gstatic.com/images?q=tbn:ANd9GcRYqvGZy040Fx-IvUBKs3HA4mez8oLVyvug5IIyi67KdQJW9f2L'],
    'cyberpunk2077' => ['name' => 'Cyberpunk 2077', 'cat' => 'Open World', 'price' => 1999.00, 'img' => 'https://encrypted-tbn3.gstatic.com/images?q=tbn:ANd9GcS1dtbBhNNHqyHAUugdokcqjmfvEZgr46h6oVQsLayl0K880gCw'],
    'hollowknight' => ['name' => 'Hollow Knight', 'cat' => '2D Metroidvania', 'price' => 999.00, 'img' => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRfGCf98td_1NMhbHiPbwKB9BTpMOsS1uQa2CGlVHL95upC5AsI'],
    'mhwilds' => ['name' => 'Monster Hunter Wilds', 'cat' => 'Hunting RPG', 'price' => 3399.00, 'img' => 'https://encrypted-tbn3.gstatic.com/images?q=tbn:ANd9GcSbeDErRIUlAT3zcncaJTlEkqa8xJ39i3411RWdqc-6BX6POSeh'],
    'sts2' => ['name' => 'Slay the Spire 2', 'cat' => 'Roguelike Deck-Builder', 'price' => 1199.00, 'img' => 'https://upload.wikimedia.org/wikipedia/en/thumb/7/7b/Slay_the_Spire_II_steam_art.jpg/250px-Slay_the_Spire_II_steam_art.jpg'],
    'stardew' => ['name' => 'Stardew Valley', 'cat' => 'Role-playing', 'price' => 2799.00, 'img' => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcTpPzj8lHV6gBO1COq6wzPSIIdrNUe9Oaez1hIE5I3FIinwauBa'],
  ],
  'books' => [
    'bible' => ['name' => 'The Holy Bible', 'cat' => 'Scripture', 'price' => 895.00, 'img' => 'https://images.pexels.com/photos/3822681/pexels-photo-3822681.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'atomichabits' => ['name' => 'Atomic Habits', 'cat' => 'Self-Help', 'price' => 599.00, 'img' => 'https://images.pexels.com/photos/4069090/pexels-photo-4069090.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'subconscious' => ['name' => 'The Power of Your Subconscious Mind', 'cat' => 'Self-Help', 'price' => 450.00, 'img' => 'https://images.pexels.com/photos/27565801/pexels-photo-27565801.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'courage' => ['name' => 'The Courage to Be Disliked', 'cat' => 'Self-Help', 'price' => 520.00, 'img' => 'https://images.pexels.com/photos/29378821/pexels-photo-29378821.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'awaken' => ['name' => 'Awaken the Giant Within', 'cat' => 'Self-Help', 'price' => 650.00, 'img' => 'https://images.pexels.com/photos/19879394/pexels-photo-19879394.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'richdad' => ['name' => 'Rich Dad Poor Dad', 'cat' => 'Finance', 'price' => 480.00, 'img' => 'https://images.pexels.com/photos/1132577/pexels-photo-1132577.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'thinkgrow' => ['name' => 'Think and Grow Rich', 'cat' => 'Self-Help', 'price' => 420.00, 'img' => 'https://images.pexels.com/photos/7431280/pexels-photo-7431280.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    '7habits' => ['name' => 'The 7 Habits of Highly Effective People', 'cat' => 'Self-Help', 'price' => 550.00, 'img' => 'https://images.pexels.com/photos/34042183/pexels-photo-34042183.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'friends' => ['name' => 'How to Win Friends and Influence People', 'cat' => 'Self-Help', 'price' => 399.00, 'img' => 'https://images.pexels.com/photos/28426413/pexels-photo-28426413.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'canthurtme' => ['name' => "Can't Hurt Me", 'cat' => 'Self-Help', 'price' => 499.00, 'img' => 'https://images.pexels.com/photos/9247608/pexels-photo-9247608.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
  ],
  'sports' => [
    'probasketball' => ['name' => 'Pro Basketball', 'cat' => 'Basketball', 'price' => 1499.00, 'img' => 'https://images.pexels.com/photos/3621104/pexels-photo-3621104.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'hoopset' => ['name' => 'Basketball Hoop Set', 'cat' => 'Basketball', 'price' => 8999.00, 'img' => 'https://images.pexels.com/photos/1080884/pexels-photo-1080884.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'bbshoes' => ['name' => 'Basketball Shoes', 'cat' => 'Footwear', 'price' => 5499.00, 'img' => 'https://images.pexels.com/photos/2529159/pexels-photo-2529159.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'jersey' => ['name' => 'Team Jersey', 'cat' => 'Apparel', 'price' => 1299.00, 'img' => 'https://images.pexels.com/photos/700446/pexels-photo-700446.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'dumbbell20' => ['name' => 'Dumbbell Set 20kg', 'cat' => 'Fitness', 'price' => 3499.00, 'img' => 'https://images.pexels.com/photos/1552242/pexels-photo-1552242.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'volleyball' => ['name' => 'Volleyball', 'cat' => 'Volleyball', 'price' => 999.00, 'img' => 'https://images.pexels.com/photos/2444858/pexels-photo-2444858.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'tennisracket' => ['name' => 'Tennis Racket', 'cat' => 'Racket Sports', 'price' => 2899.00, 'img' => 'https://images.pexels.com/photos/1432039/pexels-photo-1432039.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'soccerball' => ['name' => 'Soccer Ball', 'cat' => 'Football', 'price' => 999.00, 'img' => 'https://images.pexels.com/photos/209977/pexels-photo-209977.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'badmintonset' => ['name' => 'Badminton Set', 'cat' => 'Racket Sports', 'price' => 1599.00, 'img' => 'https://images.pexels.com/photos/3660204/pexels-photo-3660204.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'duffelbag' => ['name' => 'Gym Duffel Bag', 'cat' => 'Accessories', 'price' => 1199.00, 'img' => 'https://images.pexels.com/photos/4761792/pexels-photo-4761792.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
  ],
  'computer' => [
    'ryzen55600' => ['name' => 'Ryzen 5 5600 CPU', 'cat' => 'Processor', 'price' => 8999.00, 'img' => 'https://images.pexels.com/photos/32300577/pexels-photo-32300577.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'rtx4060' => ['name' => 'RTX 4060 8GB GPU', 'cat' => 'Graphics Card', 'price' => 24999.00, 'img' => 'https://images.pexels.com/photos/1029757/pexels-photo-1029757.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'b550' => ['name' => 'B550 Motherboard', 'cat' => 'Motherboard', 'price' => 7499.00, 'img' => 'https://images.pexels.com/photos/3527162/pexels-photo-3527162.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'ddr416gb' => ['name' => '16GB DDR4 RAM', 'cat' => 'Memory', 'price' => 3299.00, 'img' => 'https://images.pexels.com/photos/33384161/pexels-photo-33384161.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'nvme1tb' => ['name' => '1TB NVMe SSD', 'cat' => 'Storage', 'price' => 5499.00, 'img' => 'https://images.pexels.com/photos/30758128/pexels-photo-30758128.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'psu650' => ['name' => '650W Power Supply', 'cat' => 'Power', 'price' => 3999.00, 'img' => 'https://images.pexels.com/photos/29185662/pexels-photo-29185662.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'atxcase' => ['name' => 'ATX Mid Tower Case', 'cat' => 'Chassis', 'price' => 3499.00, 'img' => 'https://images.pexels.com/photos/34552788/pexels-photo-34552788.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'aircooler' => ['name' => 'Tower Air Cooler', 'cat' => 'Cooling', 'price' => 2499.00, 'img' => 'https://images.pexels.com/photos/343457/pexels-photo-343457.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'monitor24' => ['name' => '24 inch Monitor', 'cat' => 'Display', 'price' => 8999.00, 'img' => 'https://images.pexels.com/photos/777001/pexels-photo-777001.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'mechkb' => ['name' => 'Mechanical Keyboard', 'cat' => 'Peripherals', 'price' => 2999.00, 'img' => 'https://images.pexels.com/photos/2588757/pexels-photo-2588757.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
  ],
  'furniture' => [
    'sofa3s' => ['name' => '3-Seater Sofa', 'cat' => 'Living Room', 'price' => 18999.00, 'img' => 'https://images.pexels.com/photos/1571460/pexels-photo-1571460.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'diningtable' => ['name' => 'Dining Table', 'cat' => 'Dining', 'price' => 12999.00, 'img' => 'https://images.pexels.com/photos/1538688/pexels-photo-1538688.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'officechair' => ['name' => 'Office Chair', 'cat' => 'Office', 'price' => 5999.00, 'img' => 'https://images.pexels.com/photos/1350789/pexels-photo-1350789.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'queenbed' => ['name' => 'Queen Bed Frame', 'cat' => 'Bedroom', 'price' => 15999.00, 'img' => 'https://images.pexels.com/photos/1505692/pexels-photo-1505692.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'bookshelf5' => ['name' => 'Bookshelf 5-Tier', 'cat' => 'Storage', 'price' => 4999.00, 'img' => 'https://images.pexels.com/photos/9572370/pexels-photo-9572370.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'wardrobe' => ['name' => 'Wardrobe Cabinet', 'cat' => 'Bedroom', 'price' => 10999.00, 'img' => 'https://images.pexels.com/photos/149366/pexels-photo-149366.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'coffeetable' => ['name' => 'Coffee Table', 'cat' => 'Living Room', 'price' => 3999.00, 'img' => 'https://images.pexels.com/photos/1524759/pexels-photo-1524759.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'studydesk' => ['name' => 'Study Desk', 'cat' => 'Office', 'price' => 6999.00, 'img' => 'https://images.pexels.com/photos/29304264/pexels-photo-29304264.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'floorlamp' => ['name' => 'Floor Lamp', 'cat' => 'Lighting', 'price' => 1999.00, 'img' => 'https://images.pexels.com/photos/26546549/pexels-photo-26546549.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
    'storagecab' => ['name' => 'Storage Cabinet', 'cat' => 'Storage', 'price' => 7999.00, 'img' => 'https://images.pexels.com/photos/1595526/pexels-photo-1595526.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'],
  ],
];

$DISCOUNTS = [
  'senior' => ['label' => 'Senior Citizen', 'rate' => 0.20],
  'card' => ['label' => 'With Disc. Card', 'rate' => 0.10],
  'employee' => ['label' => 'Employee Disc', 'rate' => 0.10],
  'none' => ['label' => 'No Discount', 'rate' => 0.00],
];

// ================= SESSION DEFAULTS (5 separate carts) =================
if (!isset($_SESSION['orders']) || !is_array($_SESSION['orders'])) $_SESSION['orders'] = [];
foreach ($AISLES as $aisle => $label) {
  if (!isset($_SESSION['orders'][$aisle])) {
    $_SESSION['orders'][$aisle] = ['items' => [], 'discount' => 'none', 'cash' => '', 'change' => null, 'msg' => '', 'editing' => null];
  } else {
    $_SESSION['orders'][$aisle] += ['items' => [], 'discount' => 'none', 'cash' => '', 'change' => null, 'msg' => '', 'editing' => null];
    if (!is_array($_SESSION['orders'][$aisle]['items'])) $_SESSION['orders'][$aisle]['items'] = [];
    if (!isset($DISCOUNTS[$_SESSION['orders'][$aisle]['discount']])) $_SESSION['orders'][$aisle]['discount'] = 'none';
  }
}
if (!isset($_SESSION['transactions']) || !is_array($_SESSION['transactions'])) $_SESSION['transactions'] = [];
if (!isset($_SESSION['seq'])) $_SESSION['seq'] = 1;

// ================= HELPERS (PHP does ALL math) =================
function peso($n) { return '₱' . number_format((float)$n, 2, '.', ','); }
function parse_cash($raw) {
  if ($raw === null || $raw === '') return 0.0;
  $clean = preg_replace('/[^0-9.]/', '', (string)$raw);
  if ($clean === '' || $clean === '.') return 0.0;
  if (substr_count($clean, '.') > 1) return null; // invalid
  return (float)$clean;
}
function aisle_totals($aisle) {
  global $CATALOG, $DISCOUNTS;
  $order = $_SESSION['orders'][$aisle];
  $subtotal = 0.0; $qty = 0;
  foreach ($order['items'] as $pid => $q) {
    if (!isset($CATALOG[$aisle][$pid])) continue;
    $q = max(0, (int)$q);
    $subtotal += $CATALOG[$aisle][$pid]['price'] * $q;
    $qty += $q;
  }
  $rate = $DISCOUNTS[$order['discount']]['rate'];
  $disc = $subtotal * $rate;
  $total = $subtotal - $disc;
  return ['subtotal' => $subtotal, 'qty' => $qty, 'rate' => $rate, 'discount' => $disc, 'total' => $total];
}
function split_aisle_pid($v) {
  $parts = explode(':', (string)$v, 2);
  if (count($parts) !== 2) return [null, null];
  return [$parts[0], $parts[1]];
}
function find_tx($id) {
  foreach ($_SESSION['transactions'] as $i => $t) { if ($t['id'] === $id) return $i; }
  return null;
}

// ================= POST HANDLING + PRG =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $go = 'games';
  if (isset($_POST['current_page']) && isset($AISLES[$_POST['current_page']])) $go = $_POST['current_page'];

  // Every POST carries cash_given + discount for ALL aisles (single form)
  foreach ($AISLES as $aisle => $label) {
    if (isset($_POST['discount']) && is_array($_POST['discount']) && isset($_POST['discount'][$aisle]) && isset($DISCOUNTS[$_POST['discount'][$aisle]])) {
      $_SESSION['orders'][$aisle]['discount'] = $_POST['discount'][$aisle];
    }
    if (isset($_POST['cash_given']) && is_array($_POST['cash_given']) && array_key_exists($aisle, $_POST['cash_given'])) {
      $raw = substr(trim((string)$_POST['cash_given'][$aisle]), 0, 20);
      // validate cash-ish (digits + single dot)
      if ($raw === '' || preg_match('/^\d{0,10}(\.\d{0,2})?$/', $raw)) {
        $_SESSION['orders'][$aisle]['cash'] = $raw;
      }
    }
  }

  $flash = function ($aisle, $msg) { $_SESSION['orders'][$aisle]['msg'] = $msg; };
  $reevaluate = function ($aisle) use ($flash) {
    $t = aisle_totals($aisle);
    $cash = parse_cash($_SESSION['orders'][$aisle]['cash']);
    if ($cash === null) { $_SESSION['orders'][$aisle]['change'] = null; $flash($aisle, 'Invalid cash amount'); return; }
    if ($t['qty'] === 0) { return; } // keep change as-is until calculate; msg set by calculate
    if ($_SESSION['orders'][$aisle]['change'] !== null) {
      if ($cash < $t['total']) { $_SESSION['orders'][$aisle]['change'] = null; $flash($aisle, 'Insufficient cash'); }
      else { $_SESSION['orders'][$aisle]['change'] = $cash - $t['total']; }
    }
  };

  if (isset($_POST['add'])) {
    list($a, $pid) = split_aisle_pid($_POST['add']);
    if ($a && $pid && isset($CATALOG[$a][$pid])) {
      $go = $a;
      $items = &$_SESSION['orders'][$a]['items'];
      $items[$pid] = isset($items[$pid]) ? (int)$items[$pid] + 1 : 1;
      $_SESSION['orders'][$a]['change'] = null;
      $_SESSION['orders'][$a]['msg'] = '';
      $reevaluate($a);
    }
  } elseif (isset($_POST['increase'])) {
    list($a, $pid) = split_aisle_pid($_POST['increase']);
    if ($a && $pid && isset($CATALOG[$a][$pid]) && isset($_SESSION['orders'][$a]['items'][$pid])) {
      $go = $a;
      $_SESSION['orders'][$a]['items'][$pid]++;
      $_SESSION['orders'][$a]['change'] = null; $_SESSION['orders'][$a]['msg'] = '';
      $reevaluate($a);
    }
  } elseif (isset($_POST['decrease'])) {
    list($a, $pid) = split_aisle_pid($_POST['decrease']);
    if ($a && $pid && isset($CATALOG[$a][$pid]) && isset($_SESSION['orders'][$a]['items'][$pid])) {
      $go = $a;
      $_SESSION['orders'][$a]['items'][$pid]--;
      if ($_SESSION['orders'][$a]['items'][$pid] <= 0) unset($_SESSION['orders'][$a]['items'][$pid]);
      $_SESSION['orders'][$a]['change'] = null; $_SESSION['orders'][$a]['msg'] = '';
      $reevaluate($a);
    }
  } elseif (isset($_POST['remove'])) {
    list($a, $pid) = split_aisle_pid($_POST['remove']);
    if ($a && $pid && isset($_SESSION['orders'][$a]['items'][$pid])) {
      $go = $a;
      unset($_SESSION['orders'][$a]['items'][$pid]);
      $_SESSION['orders'][$a]['change'] = null; $_SESSION['orders'][$a]['msg'] = '';
      $reevaluate($a);
    }
  } elseif (isset($_POST['calculate'])) {
    $a = $_POST['calculate'];
    if (isset($AISLES[$a])) {
      $go = $a;
      $t = aisle_totals($a);
      if ($t['qty'] === 0) { $_SESSION['orders'][$a]['change'] = null; $flash($a, 'Order is empty'); }
      else {
        $cash = parse_cash($_SESSION['orders'][$a]['cash']);
        if ($cash === null) { $_SESSION['orders'][$a]['change'] = null; $flash($a, 'Invalid cash amount'); }
        elseif ($cash < $t['total']) { $_SESSION['orders'][$a]['change'] = null; $flash($a, 'Insufficient cash'); }
        else { $_SESSION['orders'][$a]['change'] = $cash - $t['total']; $flash($a, ''); }
      }
    }
  } elseif (isset($_POST['new'])) {
    $a = $_POST['new'];
    if (isset($AISLES[$a])) {
      $go = $a;
      $_SESSION['orders'][$a] = ['items' => [], 'discount' => 'none', 'cash' => '', 'change' => null, 'msg' => 'New transaction started', 'editing' => null];
    }
  } elseif (isset($_POST['save'])) {
    $a = $_POST['save'];
    if (isset($AISLES[$a])) {
      $go = $a;
      $t = aisle_totals($a);
      $cash = parse_cash($_SESSION['orders'][$a]['cash']);
      if ($t['qty'] === 0) { $flash($a, 'Order is empty'); }
      elseif ($cash === null || $cash < $t['total']) { $_SESSION['orders'][$a]['change'] = null; $flash($a, 'Insufficient cash'); }
      else {
        $id = sprintf('%04d', $_SESSION['seq']++);
        $_SESSION['transactions'][] = [
          'id' => $id, 'aisle' => $a, 'items' => $_SESSION['orders'][$a]['items'],
          'discount' => $_SESSION['orders'][$a]['discount'], 'rate' => $t['rate'],
          'subtotal' => $t['subtotal'], 'disc_amt' => $t['discount'], 'total' => $t['total'],
          'cash' => $cash, 'change' => $cash - $t['total'], 'ts' => date('M j, Y g:i A'),
        ];
        $_SESSION['orders'][$a] = ['items' => [], 'discount' => 'none', 'cash' => '', 'change' => null, 'msg' => 'Saved Transaction #' . $id, 'editing' => null];
      }
    }
  } elseif (isset($_POST['load'])) {
    $id = (string)$_POST['load'];
    $i = find_tx($id);
    if ($i !== null) {
      $tx = $_SESSION['transactions'][$i];
      $a = $tx['aisle'];
      $go = $a;
      // validate items against catalog
      $items = [];
      foreach ($tx['items'] as $pid => $q) { if (isset($CATALOG[$a][$pid]) && (int)$q > 0) $items[$pid] = (int)$q; }
      $_SESSION['orders'][$a] = ['items' => $items, 'discount' => $tx['discount'], 'cash' => (string)$tx['cash'], 'change' => null, 'msg' => 'Loaded Transaction #' . $id . ' — press UPDATE to save changes', 'editing' => $id];
    }
  } elseif (isset($_POST['update'])) {
    $id = (string)$_POST['update'];
    $i = find_tx($id);
    if ($i !== null) {
      $tx = $_SESSION['transactions'][$i];
      $a = $tx['aisle'];
      $go = $a;
      $t = aisle_totals($a);
      $cash = parse_cash($_SESSION['orders'][$a]['cash']);
      if ($t['qty'] === 0) { $flash($a, 'Order is empty'); }
      elseif ($cash === null || $cash < $t['total']) { $_SESSION['orders'][$a]['change'] = null; $flash($a, 'Insufficient cash'); }
      else {
        $_SESSION['transactions'][$i] = [
          'id' => $id, 'aisle' => $a, 'items' => $_SESSION['orders'][$a]['items'],
          'discount' => $_SESSION['orders'][$a]['discount'], 'rate' => $t['rate'],
          'subtotal' => $t['subtotal'], 'disc_amt' => $t['discount'], 'total' => $t['total'],
          'cash' => $cash, 'change' => $cash - $t['total'], 'ts' => date('M j, Y g:i A'),
        ];
        $_SESSION['orders'][$a]['change'] = $cash - $t['total'];
        $_SESSION['orders'][$a]['editing'] = null;
        $flash($a, 'Updated Transaction #' . $id);
      }
    }
  } else {
    // discount radio auto-submit or cash sync only: re-evaluate current page
    $reevaluate($go);
  }

  header('Location: index.php?page=' . urlencode($go));
  exit;
}

$page = (isset($_GET['page']) && isset($AISLES[$_GET['page']])) ? $_GET['page'] : 'games';
