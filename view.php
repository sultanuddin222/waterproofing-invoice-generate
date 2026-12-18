<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
$doc = document($id);
if (!$doc) {
    flash('That document was not found.', 'err');
    redirect('index.php');
}
$lh = $doc['letterhead_id'] ? letterhead((int) $doc['letterhead_id']) : null;

$phone = wa_phone($doc['client_phone']);
$msg = whatsapp_message($doc, $lh, false);
$msgLink = whatsapp_message($doc, $lh, true);
$waLink = 'https://wa.me/' . $phone . '?text=' . rawurlencode($msgLink);
$labels = status_labels();

$parent = null;
if (!empty($doc['parent_id'])) {
    $st = db()->prepare('SELECT id, doc_type, doc_no FROM documents WHERE id = ? AND deleted_at IS NULL');
    $st->execute([(int) $doc['parent_id']]);
    $parent = $st->fetch() ?: null;
}
$st = db()->prepare('SELECT id, doc_type, doc_no FROM documents WHERE parent_id = ? AND deleted_at IS NULL ORDER BY id');
$st->execute([$id]);
$children = $st->fetchAll();

$pageTitle = client_label($doc);
$active = 'history';
include __DIR__ . '/templates/header.php';
?>
<div class="view-head">
  <div>
    <div class="muted small"><?= h($doc['doc_type']) ?> · <?= h($doc['doc_no']) ?> · <?= h(fmt_date($doc['doc_date'], 'd M Y')) ?></div>
    <h1><?= h(client_label($doc)) ?></h1>
    <?php if (!empty($doc['client_id'])): ?><a class="small" href="customers.php?id=<?= (int) $doc['client_id'] ?>">Customer details and history ›</a><?php endif; ?>
    <div><?= h($doc['title']) ?></div>
    <div class="big-amt"><?= h(doc_amount_label($doc)) ?></div>
    <div class="muted small"><?= h($lh['name'] ?? 'No letterhead') ?><?php if ($doc['client_phone']): ?> · <?= h($doc['client_phone']) ?><?php endif; ?></div>
  </div>
  <form method="post" action="action.php" class="status-form">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="do" value="status">
    <label class="small muted">Status
    <select name="status" onchange="this.form.submit()">
      <?php foreach ($labels as $k => $l): ?><option value="<?= h($k) ?>" <?= $k === $doc['status'] ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?>
    </select></label>
  </form>
</div>

<div class="share card" id="share"
     data-id="<?= $id ?>"
     data-pdf="pdf.php?id=<?= $id ?>"
     data-filename="<?= h(pdf_filename($doc)) ?>"
     data-msg="<?= h($msg) ?>"
     data-walink="<?= h($waLink) ?>"
     data-phone="<?= h($phone) ?>">
  <button type="button" class="btn wa block" data-act="share-file">
    <svg viewBox="0 0 24 24" class="ico"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Z"/></svg>
    Send PDF on WhatsApp
  </button>
  <a class="btn block" href="<?= h($waLink) ?>" target="_blank" rel="noopener" data-act="share-link">
    Send link to <?= $phone ? h($doc['client_phone']) : 'a WhatsApp chat' ?>
  </a>
  <p class="muted small share-hint" data-hint>“Send PDF” opens your phone’s share menu: pick WhatsApp, then the contact. “Send link” opens the client’s chat directly with a message and a link to the PDF.</p>
</div>

<div class="actions-grid">
  <a class="btn" href="pdf.php?id=<?= $id ?>" target="_blank">Open PDF</a>
  <a class="btn" href="pdf.php?id=<?= $id ?>&amp;download=1">Download</a>
  <a class="btn primary" href="edit.php?id=<?= $id ?>">Edit</a>
  <form method="post" action="action.php"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="duplicate"><button class="btn block">Duplicate</button></form>
  <?php if ($doc['doc_type'] === 'Quotation'): ?>
  <form method="post" action="action.php"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="convert"><input type="hidden" name="to" value="Bill"><button class="btn block">Make Bill from this</button></form>
  <?php endif; ?>
  <form method="post" action="action.php" onsubmit="return confirm('Delete this document? It moves to Deleted in Settings, where you can restore it.')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="delete"><button class="btn danger block">Delete</button></form>
</div>

<?php if ($parent || $children): ?>
<div class="card small">
  <?php if ($parent): ?><div>Made from <a href="view.php?id=<?= (int) $parent['id'] ?>"><?= h($parent['doc_type'] . ' ' . $parent['doc_no']) ?></a></div><?php endif; ?>
  <?php foreach ($children as $c): ?><div>Copied to <a href="view.php?id=<?= (int) $c['id'] ?>"><?= h($c['doc_type'] . ' ' . $c['doc_no']) ?></a></div><?php endforeach; ?>
</div>
<?php endif; ?>

<div class="preview card">
  <iframe src="preview.php?id=<?= $id ?>" title="Preview" loading="lazy"></iframe>
</div>
<?php include __DIR__ . '/templates/footer.php'; ?>
