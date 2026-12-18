<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$q = trim((string) ($_GET['q'] ?? ''));
$type = (string) ($_GET['type'] ?? '');
$status = (string) ($_GET['status'] ?? '');
// Each letterhead is its own company: remember which one you were looking at.
$lhId = isset($_GET['lh']) ? (int) $_GET['lh'] : (int) ($_SESSION['hist_lh'] ?? 0);
$_SESSION['hist_lh'] = $lhId;
$page = max(1, (int) ($_GET['page'] ?? 1));
$per = 30;

$lhs = letterheads();
$lhById = [];
foreach ($lhs as $l) {
    $lhById[(int) $l['id']] = $l;
}
$labels = status_labels();
$pdo = db();

$filters = ['d.deleted_at IS NULL'];
$fargs = [];
if ($q !== '') {
    $f = '(d.client_name LIKE ? OR d.title LIKE ? OR d.client_phone LIKE ? OR d.doc_no LIKE ? OR d.client_address LIKE ?';
    array_push($fargs, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
    $digits = preg_replace('/\D+/', '', $q) ?? '';
    if (strlen($digits) >= 3) {
        $f .= " OR REPLACE(REPLACE(REPLACE(d.client_phone, ' ', ''), '-', ''), '+', '') LIKE ?";
        $fargs[] = '%' . ltrim($digits, '0') . '%';
    }
    $filters[] = $f . ')';
}
if (in_array($type, doc_types(), true)) {
    $filters[] = 'd.doc_type = ?';
    $fargs[] = $type;
}
if (isset($labels[$status])) {
    $filters[] = 'd.status = ?';
    $fargs[] = $status;
}

// Counts per letterhead for the tabs (respecting search and filters).
$st = $pdo->prepare('SELECT d.letterhead_id, COUNT(*) n FROM documents d WHERE ' . implode(' AND ', $filters) . ' GROUP BY d.letterhead_id');
$st->execute($fargs);
$tabCounts = [];
foreach ($st->fetchAll() as $r) {
    $tabCounts[(int) $r['letterhead_id']] = (int) $r['n'];
}

$where = $filters;
$args = $fargs;
if ($lhId) {
    $where[] = 'd.letterhead_id = ?';
    $args[] = $lhId;
}
$w = implode(' AND ', $where);
$st = $pdo->prepare("SELECT COUNT(*) FROM documents d WHERE $w");
$st->execute($args);
$count = (int) $st->fetchColumn();
$offset = ($page - 1) * $per;
$order = $lhId ? 'd.doc_date DESC, d.id DESC' : 'COALESCE(l.sort_order, 9999), l.name, d.doc_date DESC, d.id DESC';
$st = $pdo->prepare("SELECT d.*, l.name AS lh_name, l.accent_color FROM documents d LEFT JOIN letterheads l ON l.id = d.letterhead_id WHERE $w ORDER BY $order LIMIT $per OFFSET $offset");
$st->execute($args);
$rows = $st->fetchAll();

// Totals for this month (for the selected company, or all).
$monthArgs = [date('Y-m-01')];
$monthSql = 'SELECT doc_type, COUNT(*) c, COALESCE(SUM(total),0) s FROM documents WHERE deleted_at IS NULL AND doc_date >= ?';
if ($lhId) {
    $monthSql .= ' AND letterhead_id = ?';
    $monthArgs[] = $lhId;
}
$st = $pdo->prepare($monthSql . ' GROUP BY doc_type');
$st->execute($monthArgs);
$stats = [];
foreach ($st->fetchAll() as $r) {
    $stats[$r['doc_type']] = $r;
}

$pageTitle = 'History';
$active = 'history';
$qs = fn (array $over) => 'index.php?' . http_build_query(array_filter(array_merge(['q' => $q, 'type' => $type, 'status' => $status, 'lh' => $lhId], $over), fn ($v) => $v !== '' && $v !== null));
include __DIR__ . '/templates/header.php';
?>
<nav class="lh-tabs">
  <a href="<?= h($qs(['lh' => 0, 'page' => null])) ?>" class="<?= $lhId ? '' : 'on' ?>">All companies <small><?= array_sum($tabCounts) ?></small></a>
  <?php foreach ($lhs as $l): $n = $tabCounts[(int) $l['id']] ?? 0; if (!$l['active'] && !$n) continue; ?>
  <a href="<?= h($qs(['lh' => (int) $l['id'], 'page' => null])) ?>" class="<?= $lhId === (int) $l['id'] ? 'on' : '' ?>"><i style="background:<?= h($l['accent_color']) ?>"></i><?= h($l['name']) ?> <small><?= $n ?></small></a>
  <?php endforeach; ?>
</nav>

<div class="stats">
  <div class="stat"><span>Quotations this month</span><b><?= (int) ($stats['Quotation']['c'] ?? 0) ?></b><small><?= h(currency()) ?> <?= money($stats['Quotation']['s'] ?? 0) ?></small></div>
  <div class="stat"><span>Bills / invoices this month</span><b><?= (int) (($stats['Bill']['c'] ?? 0) + ($stats['Invoice']['c'] ?? 0)) ?></b><small><?= h(currency()) ?> <?= money(($stats['Bill']['s'] ?? 0) + ($stats['Invoice']['s'] ?? 0)) ?></small></div>
</div>

<form class="search" method="get">
  <input type="hidden" name="lh" value="<?= $lhId ?>">
  <input type="search" name="q" value="<?= h($q) ?>" placeholder="Search customer, phone, title, number…" aria-label="Search">
  <select name="type" onchange="this.form.submit()" aria-label="Type">
    <option value="">All types</option>
    <?php foreach (doc_types() as $t): ?><option <?= $t === $type ? 'selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?>
  </select>
  <select name="status" onchange="this.form.submit()" aria-label="Status">
    <option value="">Any status</option>
    <?php foreach ($labels as $k => $l): ?><option value="<?= h($k) ?>" <?= $k === $status ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?>
  </select>
  <button class="btn">Search</button>
</form>

<?php if (!$rows): ?>
  <div class="empty card">
    <?php if ($q || $type || $status): ?>
      <p>Nothing matches that search<?= $lhId ? ' for ' . h($lhById[$lhId]['name'] ?? 'this letterhead') : '' ?>.</p><a class="btn" href="<?= h($qs(['q' => '', 'type' => '', 'status' => ''])) ?>">Clear search</a>
    <?php else: ?>
      <p>No quotations<?= $lhId ? ' for ' . h($lhById[$lhId]['name'] ?? 'this letterhead') : '' ?> yet.</p><a class="btn primary" href="edit.php">Create a quotation</a>
    <?php endif; ?>
  </div>
<?php else: ?>
<p class="muted small"><?= $count ?> document<?= $count === 1 ? '' : 's' ?></p>
<?php $currentGroup = null; foreach ($rows as $r):
    $g = (int) $r['letterhead_id'];
    if (!$lhId && $g !== $currentGroup):
        if ($currentGroup !== null) {
            echo '</ul>';
        }
        $currentGroup = $g; ?>
  <div class="lh-section-head"><h2><i style="background:<?= h($r['accent_color'] ?: '#888') ?>"></i><?= h($r['lh_name'] ?? 'No letterhead') ?></h2>
    <?php if ($g): ?><a class="small" href="<?= h($qs(['lh' => $g, 'page' => null])) ?>">Only this company ›</a><?php endif; ?></div>
  <ul class="doclist">
<?php elseif ($currentGroup === null): $currentGroup = $g; ?>
  <ul class="doclist">
<?php endif; ?>
  <li class="doc">
    <a class="doc-main" href="view.php?id=<?= (int) $r['id'] ?>">
      <span class="doc-bar" style="background:<?= h($r['accent_color'] ?: '#888') ?>"></span>
      <span class="doc-body">
        <span class="doc-top"><b><?= h(client_label($r)) ?></b><span class="amt"><?= h(doc_amount_label($r)) ?></span></span>
        <span class="doc-title"><?= h($r['title']) ?></span>
        <span class="doc-meta">
          <span class="pill t-<?= h(strtolower($r['doc_type'])) ?>"><?= h($r['doc_type']) ?></span>
          <span class="pill s-<?= h($r['status']) ?>"><?= h($labels[$r['status']] ?? $r['status']) ?></span>
          <span><?= h(fmt_date($r['doc_date'], 'd M Y')) ?></span>
          <span class="muted">· <?= h($r['doc_no']) ?></span>
        </span>
      </span>
    </a>
    <div class="doc-actions">
      <a href="pdf.php?id=<?= (int) $r['id'] ?>" target="_blank" class="mini">PDF</a>
      <a href="edit.php?id=<?= (int) $r['id'] ?>" class="mini">Edit</a>
      <button type="button" class="mini wa" data-share="<?= (int) $r['id'] ?>">WhatsApp</button>
    </div>
  </li>
<?php endforeach; ?>
</ul>
<?php $pages = (int) ceil($count / $per); if ($pages > 1): ?>
<div class="pager">
  <?php if ($page > 1): ?><a class="btn" href="<?= h($qs(['page' => $page - 1])) ?>">‹ Back</a><?php endif; ?>
  <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
  <?php if ($page < $pages): ?><a class="btn" href="<?= h($qs(['page' => $page + 1])) ?>">More ›</a><?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>
<?php include __DIR__ . '/templates/footer.php'; ?>
