<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$q = trim((string) ($_GET['q'] ?? ''));
$type = (string) ($_GET['type'] ?? '');
$status = (string) ($_GET['status'] ?? '');
$lhId = (int) ($_GET['lh'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));
$per = 30;

$where = ['d.deleted_at IS NULL'];
$args = [];
if ($q !== '') {
    $where[] = '(d.client_name LIKE ? OR d.title LIKE ? OR d.client_phone LIKE ? OR d.doc_no LIKE ? OR d.client_address LIKE ?)';
    array_push($args, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
}
if (in_array($type, doc_types(), true)) {
    $where[] = 'd.doc_type = ?';
    $args[] = $type;
}
if (isset(status_labels()[$status])) {
    $where[] = 'd.status = ?';
    $args[] = $status;
}
if ($lhId) {
    $where[] = 'd.letterhead_id = ?';
    $args[] = $lhId;
}
$w = implode(' AND ', $where);
$st = db()->prepare("SELECT COUNT(*) FROM documents d WHERE $w");
$st->execute($args);
$count = (int) $st->fetchColumn();
$offset = ($page - 1) * $per;
$st = db()->prepare("SELECT d.*, l.name AS lh_name, l.accent_color FROM documents d LEFT JOIN letterheads l ON l.id = d.letterhead_id WHERE $w ORDER BY d.doc_date DESC, d.id DESC LIMIT $per OFFSET $offset");
$st->execute($args);
$rows = $st->fetchAll();

$monthStart = date('Y-m-01');
$st = db()->prepare("SELECT doc_type, COUNT(*) c, COALESCE(SUM(total),0) s FROM documents WHERE deleted_at IS NULL AND doc_date >= ? GROUP BY doc_type");
$st->execute([$monthStart]);
$stats = [];
foreach ($st->fetchAll() as $r) {
    $stats[$r['doc_type']] = $r;
}

$pageTitle = 'History';
$active = 'history';
$lhs = letterheads();
$labels = status_labels();
$qs = fn (array $over) => 'index.php?' . http_build_query(array_filter(array_merge(['q' => $q, 'type' => $type, 'status' => $status, 'lh' => $lhId ?: ''], $over), fn ($v) => $v !== '' && $v !== null));
include __DIR__ . '/templates/header.php';
?>
<div class="stats">
  <div class="stat"><span>Quotations this month</span><b><?= (int) ($stats['Quotation']['c'] ?? 0) ?></b><small><?= h(currency()) ?> <?= money($stats['Quotation']['s'] ?? 0) ?></small></div>
  <div class="stat"><span>Bills / invoices this month</span><b><?= (int) (($stats['Bill']['c'] ?? 0) + ($stats['Invoice']['c'] ?? 0)) ?></b><small><?= h(currency()) ?> <?= money(($stats['Bill']['s'] ?? 0) + ($stats['Invoice']['s'] ?? 0)) ?></small></div>
</div>

<form class="search" method="get">
  <input type="search" name="q" value="<?= h($q) ?>" placeholder="Search client, phone, title, number…" aria-label="Search">
  <select name="type" onchange="this.form.submit()" aria-label="Type">
    <option value="">All types</option>
    <?php foreach (doc_types() as $t): ?><option <?= $t === $type ? 'selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?>
  </select>
  <select name="status" onchange="this.form.submit()" aria-label="Status">
    <option value="">Any status</option>
    <?php foreach ($labels as $k => $l): ?><option value="<?= h($k) ?>" <?= $k === $status ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?>
  </select>
  <select name="lh" onchange="this.form.submit()" aria-label="Letterhead">
    <option value="">All letterheads</option>
    <?php foreach ($lhs as $l): ?><option value="<?= (int) $l['id'] ?>" <?= $lhId === (int) $l['id'] ? 'selected' : '' ?>><?= h($l['name']) ?></option><?php endforeach; ?>
  </select>
  <button class="btn">Search</button>
</form>

<?php if (!$rows): ?>
  <div class="empty card">
    <?php if ($q || $type || $status || $lhId): ?>
      <p>Nothing matches that search.</p><a class="btn" href="index.php">Clear search</a>
    <?php else: ?>
      <p>No quotations yet.</p><a class="btn primary" href="edit.php">Create your first quotation</a>
    <?php endif; ?>
  </div>
<?php else: ?>
<p class="muted small"><?= $count ?> document<?= $count === 1 ? '' : 's' ?></p>
<ul class="doclist">
<?php foreach ($rows as $r): ?>
  <li class="doc">
    <a class="doc-main" href="view.php?id=<?= (int) $r['id'] ?>">
      <span class="doc-bar" style="background:<?= h($r['accent_color'] ?: '#888') ?>"></span>
      <span class="doc-body">
        <span class="doc-top"><b><?= h($r['client_name'] ?: '(no client)') ?></b><span class="amt"><?= h(currency()) ?> <?= money($r['total']) ?></span></span>
        <span class="doc-title"><?= h($r['title']) ?></span>
        <span class="doc-meta">
          <span class="pill t-<?= h(strtolower($r['doc_type'])) ?>"><?= h($r['doc_type']) ?></span>
          <span class="pill s-<?= h($r['status']) ?>"><?= h($labels[$r['status']] ?? $r['status']) ?></span>
          <span><?= h(fmt_date($r['doc_date'], 'd M Y')) ?></span>
          <span class="muted">· <?= h($r['lh_name'] ?? 'No letterhead') ?></span>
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
  <?php if ($page > 1): ?><a class="btn" href="<?= h($qs(['page' => $page - 1])) ?>">‹ Newer</a><?php endif; ?>
  <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
  <?php if ($page < $pages): ?><a class="btn" href="<?= h($qs(['page' => $page + 1])) ?>">Older ›</a><?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>
<?php include __DIR__ . '/templates/footer.php'; ?>
