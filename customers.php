<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$pdo = db();
$id = isset($_GET['id']) ? (string) $_GET['id'] : null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $cid = (int) ($_POST['id'] ?? 0);
    if (($_POST['do'] ?? '') === 'delete' && $cid) {
        $pdo->prepare('UPDATE documents SET client_id = NULL WHERE client_id = ?')->execute([$cid]);
        $pdo->prepare('DELETE FROM clients WHERE id = ?')->execute([$cid]);
        flash('Customer removed. Their quotations are still in History.');
        redirect('customers.php');
    }
    $name = trim((string) ($_POST['name'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $address = trim(str_replace("\r", '', (string) ($_POST['address'] ?? '')));
    $notes = trim(str_replace("\r", '', (string) ($_POST['notes'] ?? '')));
    $lhId = (int) ($_POST['letterhead_id'] ?? 0) ?: null;
    if ($name === '' && $phone === '' && $address === '') {
        $error = 'Enter at least one detail: name, phone number or address.';
        $id = $cid ? (string) $cid : 'new';
    } else {
        $now = date('Y-m-d H:i:s');
        if ($cid) {
            $pdo->prepare('UPDATE clients SET letterhead_id = ?, name = ?, phone = ?, address = ?, notes = ?, updated_at = ? WHERE id = ?')
                ->execute([$lhId, $name, $phone, $address, $notes, $now, $cid]);
        } else {
            $pdo->prepare('INSERT INTO clients (letterhead_id, name, phone, address, notes, created_at, updated_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$lhId, $name, $phone, $address, $notes, $now, $now]);
            $cid = (int) $pdo->lastInsertId();
        }
        flash('Customer saved.');
        redirect('customers.php?id=' . $cid);
    }
}

$lhs = letterheads();
$lhById = [];
foreach ($lhs as $l) {
    $lhById[(int) $l['id']] = $l;
}

$pageTitle = 'Customers';
$active = 'customers';
include __DIR__ . '/templates/header.php';

if ($id !== null):
    $c = $id === 'new' ? null : client((int) $id);
    if ($id !== 'new' && !$c) {
        echo '<p>Customer not found. <a href="customers.php">Back</a></p>';
        include __DIR__ . '/templates/footer.php';
        exit;
    }
    $c = $c ?: ['id' => 0, 'letterhead_id' => (int) ($_GET['lh'] ?? setting('last_letterhead', '0')), 'name' => '', 'phone' => '', 'address' => '', 'notes' => ''];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $c = array_merge($c, ['name' => $_POST['name'] ?? '', 'phone' => $_POST['phone'] ?? '', 'address' => $_POST['address'] ?? '', 'notes' => $_POST['notes'] ?? '', 'letterhead_id' => (int) ($_POST['letterhead_id'] ?? 0)]);
    }
    $docs = [];
    if ($c['id']) {
        $st = $pdo->prepare('SELECT d.*, l.name lh_name FROM documents d LEFT JOIN letterheads l ON l.id = d.letterhead_id WHERE d.client_id = ? AND d.deleted_at IS NULL ORDER BY d.doc_date DESC, d.id DESC');
        $st->execute([(int) $c['id']]);
        $docs = $st->fetchAll();
    }
    $wa = wa_phone((string) $c['phone']);
?>
<p><a href="customers.php<?= $c['letterhead_id'] ? '?lh=' . (int) $c['letterhead_id'] : '' ?>">‹ Customers</a></p>
<?php if ($c['id']): ?>
  <div class="view-head">
    <div>
      <div class="muted small"><?= h($lhById[(int) $c['letterhead_id']]['name'] ?? 'No letterhead') ?></div>
      <h1><?= h(client_label($c)) ?></h1>
      <?php if ($c['phone'] && trim((string) $c['name']) !== ''): ?><div><?= h($c['phone']) ?></div><?php endif; ?>
      <?php if ($c['address']): ?><div class="muted small"><?= nl2br(h($c['address'])) ?></div><?php endif; ?>
    </div>
  </div>
  <div class="actions-grid">
    <a class="btn primary" href="edit.php?client=<?= (int) $c['id'] ?>">New quotation</a>
    <?php if ($wa): ?><a class="btn wa" href="https://wa.me/<?= h($wa) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>
    <?php if ($c['phone']): ?><a class="btn" href="tel:<?= h(preg_replace('/[^\d+]/', '', (string) $c['phone'])) ?>">Call</a><?php endif; ?>
  </div>
  <h2><?= count($docs) ?> document<?= count($docs) === 1 ? '' : 's' ?></h2>
  <ul class="doclist">
  <?php foreach ($docs as $r): ?>
    <li class="doc"><a class="doc-main" href="view.php?id=<?= (int) $r['id'] ?>"><span class="doc-body">
      <span class="doc-top"><b><?= h($r['title']) ?></b><span class="amt"><?= h(doc_amount_label($r)) ?></span></span>
      <span class="doc-meta"><span class="pill t-<?= h(strtolower($r['doc_type'])) ?>"><?= h($r['doc_type']) ?></span><span class="pill s-<?= h($r['status']) ?>"><?= h(status_labels()[$r['status']] ?? $r['status']) ?></span><span><?= h(fmt_date($r['doc_date'], 'd M Y')) ?></span><span class="muted"><?= h($r['doc_no']) ?></span></span>
    </span></a></li>
  <?php endforeach; ?>
  </ul>
<?php endif; ?>

<form method="post" class="card form">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
  <h2><?= $c['id'] ? 'Edit details' : 'Add customer' ?></h2>
  <?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
  <label>Company (letterhead)<select name="letterhead_id">
    <option value="0">— None —</option>
    <?php foreach ($lhs as $l): ?><option value="<?= (int) $l['id'] ?>" <?= (int) $c['letterhead_id'] === (int) $l['id'] ? 'selected' : '' ?>><?= h($l['name']) ?></option><?php endforeach; ?>
  </select></label>
  <p class="muted small">Fill in at least one: name, number or address.</p>
  <label>Name<input name="name" value="<?= h($c['name']) ?>"></label>
  <label>WhatsApp / phone<input name="phone" type="tel" inputmode="tel" value="<?= h($c['phone']) ?>"></label>
  <label>Address<textarea name="address" rows="2"><?= h($c['address']) ?></textarea></label>
  <label>Private notes (not printed)<textarea name="notes" rows="2" placeholder="e.g. site location, contact person, payment habits"><?= h($c['notes']) ?></textarea></label>
  <p class="muted small">Changing details here doesn't change quotations already made; new ones use the new details.</p>
  <button class="btn primary">Save customer</button>
</form>
<?php if ($c['id']): ?>
<form method="post" class="danger-zone" onsubmit="return confirm('Remove this customer? Their quotations stay in History.')">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="do" value="delete">
  <button class="btn danger">Remove customer</button>
</form>
<?php endif; ?>

<?php else:
    $lhSel = isset($_GET['lh']) ? (int) $_GET['lh'] : (int) ($_SESSION['cust_lh'] ?? 0);
    $_SESSION['cust_lh'] = $lhSel;
    $q = trim((string) ($_GET['q'] ?? ''));
    $where = [];
    $args = [];
    if ($lhSel) {
        $where[] = 'c.letterhead_id = ?';
        $args[] = $lhSel;
    }
    if ($q !== '') {
        $digits = preg_replace('/\D+/', '', $q) ?? '';
        $w = '(c.name LIKE ? OR c.address LIKE ? OR c.phone LIKE ? OR c.notes LIKE ?';
        array_push($args, "%$q%", "%$q%", "%$q%", "%$q%");
        if (strlen($digits) >= 3) {
            $w .= " OR REPLACE(REPLACE(REPLACE(c.phone, ' ', ''), '-', ''), '+', '') LIKE ?";
            $args[] = '%' . ltrim($digits, '0') . '%';
        }
        $where[] = $w . ')';
    }
    $sql = 'SELECT c.id, c.letterhead_id, c.name, c.phone, c.address, c.updated_at, COUNT(d.id) AS n, MAX(d.doc_date) AS last_date
            FROM clients c LEFT JOIN documents d ON d.client_id = c.id AND d.deleted_at IS NULL'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' GROUP BY c.id, c.letterhead_id, c.name, c.phone, c.address, c.updated_at ORDER BY COALESCE(MAX(d.doc_date), c.updated_at) DESC LIMIT 300';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    $rows = $st->fetchAll();
    $counts = [];
    foreach ($pdo->query('SELECT letterhead_id, COUNT(*) n FROM clients GROUP BY letterhead_id')->fetchAll() as $r) {
        $counts[(int) $r['letterhead_id']] = (int) $r['n'];
    }
?>
<div class="title-row"><h1 class="page-title">Customers</h1><a class="btn primary" href="customers.php?id=new<?= $lhSel ? '&amp;lh=' . $lhSel : '' ?>">+ Add</a></div>
<nav class="lh-tabs">
  <a href="customers.php?lh=0<?= $q !== '' ? '&amp;q=' . urlencode($q) : '' ?>" class="<?= $lhSel ? '' : 'on' ?>">All <small><?= array_sum($counts) ?></small></a>
  <?php foreach ($lhs as $l): if (!$l['active'] && empty($counts[(int) $l['id']])) continue; ?>
  <a href="customers.php?lh=<?= (int) $l['id'] ?><?= $q !== '' ? '&amp;q=' . urlencode($q) : '' ?>" class="<?= $lhSel === (int) $l['id'] ? 'on' : '' ?>"><i style="background:<?= h($l['accent_color']) ?>"></i><?= h($l['name']) ?> <small><?= $counts[(int) $l['id']] ?? 0 ?></small></a>
  <?php endforeach; ?>
</nav>
<form method="get" class="search one">
  <input type="hidden" name="lh" value="<?= $lhSel ?>">
  <input type="search" name="q" value="<?= h($q) ?>" placeholder="Search name, number, address…" aria-label="Search customers">
</form>
<?php if (!$rows): ?>
  <div class="empty card"><p><?= $q !== '' ? 'No customer matches.' : 'No customers yet. They are saved automatically when you save a quotation.' ?></p></div>
<?php else: ?>
<ul class="cust-list">
  <?php foreach ($rows as $r): ?>
  <li><a href="customers.php?id=<?= (int) $r['id'] ?>">
    <span class="c-main"><b><?= h(client_label($r)) ?></b>
      <span><?= h(implode(' · ', array_filter([trim((string) $r['name']) !== '' ? $r['phone'] : '', strtok((string) $r['address'], "\n") ?: '']))) ?></span>
      <?php if (!$lhSel): ?><span><?= h($lhById[(int) $r['letterhead_id']]['name'] ?? 'No letterhead') ?></span><?php endif; ?>
    </span>
    <span class="c-side"><b><?= (int) $r['n'] ?></b><?= (int) $r['n'] === 1 ? 'document' : 'documents' ?><?php if ($r['last_date']): ?><br><?= h(fmt_date($r['last_date'], 'd M Y')) ?><?php endif; ?></span>
  </a></li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
<?php endif; ?>
<?php include __DIR__ . '/templates/footer.php'; ?>
