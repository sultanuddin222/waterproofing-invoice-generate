<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$edit = $_GET['edit'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $pdo = db();
    $do = $_POST['do'] ?? 'save';
    if ($do === 'delete' && $id) {
        $pdo->prepare('DELETE FROM services WHERE id = ?')->execute([$id]);
        flash('Service deleted. Saved documents keep their own copy of the steps.');
        redirect('services.php');
    }
    if ($do === 'copy' && $id) {
        $s = service($id);
        if ($s) {
            $pdo->prepare('INSERT INTO services (name, title, item_description, rate_label, desc_label, qty_label, default_rate, sections, table_mode, show_total, sort_order, active, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?)')
                ->execute([$s['name'] . ' (copy)', $s['title'], $s['item_description'], $s['rate_label'], $s['desc_label'] ?? '', $s['qty_label'], $s['default_rate'], json_encode($s['sections'], JSON_UNESCAPED_UNICODE), $s['table_mode'] ?: 'full', (int) $s['show_total'], $s['sort_order'], date('Y-m-d H:i:s')]);
            redirect('services.php?edit=' . (int) $pdo->lastInsertId());
        }
    }
    $f = [
        'name'             => trim((string) $_POST['name']) ?: 'Service',
        'title'            => trim((string) $_POST['title']),
        'item_description' => trim((string) $_POST['item_description']),
        'rate_label'       => trim((string) $_POST['rate_label']),
        'desc_label'       => trim((string) ($_POST['desc_label'] ?? '')),
        'qty_label'        => trim((string) $_POST['qty_label']),
        'default_rate'     => (float) str_replace(',', '', (string) $_POST['default_rate']),
        'sections'         => json_encode(sections_from_post(), JSON_UNESCAPED_UNICODE),
        'table_mode'       => in_array($_POST['table_mode'] ?? '', ['full', 'rates', 'lump'], true) ? $_POST['table_mode'] : 'full',
        'show_total'       => !empty($_POST['show_total']) ? 1 : 0,
        'active'           => !empty($_POST['active']) ? 1 : 0,
        'sort_order'       => (int) $_POST['sort_order'],
    ];
    if ($id) {
        $set = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($f)));
        $pdo->prepare("UPDATE services SET $set WHERE id = ?")->execute([...array_values($f), $id]);
    } else {
        $f['created_at'] = date('Y-m-d H:i:s');
        $cols = implode(', ', array_keys($f));
        $pdo->prepare("INSERT INTO services ($cols) VALUES (" . implode(',', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
        $id = (int) $pdo->lastInsertId();
    }
    flash('Service saved. New documents will use it; old ones are not changed.');
    redirect('services.php');
}

$pageTitle = 'Services';
$active = 'services';
include __DIR__ . '/templates/header.php';

if ($edit !== null):
    $s = $edit === 'new' ? null : service((int) $edit);
    $s = $s ?: ['id' => 0, 'name' => '', 'title' => 'Quotation for ', 'item_description' => '', 'rate_label' => 'Rate sq ft', 'qty_label' => 'Area (sq ft)', 'default_rate' => 0,
        'sections' => [['heading' => 'Steps for Waterproofing', 'style' => 'bullets', 'body' => ''], ['heading' => 'Payment Schedule', 'style' => 'text', 'body' => ''], ['heading' => 'Warranty of Work', 'style' => 'text', 'body' => '']],
        'active' => 1, 'sort_order' => 0, 'table_mode' => 'full', 'show_total' => 1];
?>
<p><a href="services.php">‹ All services</a></p>
<h1 class="page-title"><?= $s['id'] ? 'Edit service' : 'Add service' ?></h1>
<form method="post" class="docform">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
  <section class="card">
    <label>Service name (for the picker)<input name="name" value="<?= h($s['name']) ?>" required placeholder="Roof Waterproofing (Chemical)"></label>
    <label>Title on the page<input name="title" value="<?= h($s['title']) ?>" placeholder="Quotation for Roof Waterproofing"></label>
    <p class="muted small">When you make a Bill from a quotation, the word “Quotation” in the title changes to “Bill” by itself.</p>
    <label>Line description<input name="item_description" value="<?= h($s['item_description']) ?>" placeholder="Roof Waterproofing"></label>
    <label>Description column heading<input name="desc_label" value="<?= h($s['desc_label'] ?? '') ?>" placeholder="Work Description"></label>
    <div class="row3">
      <label>Default rate<input name="default_rate" inputmode="decimal" value="<?= h(num_plain($s['default_rate']) ?: '') ?>"></label>
      <label>Rate column<input name="rate_label" value="<?= h($s['rate_label']) ?>"></label>
      <label>Qty column<input name="qty_label" value="<?= h($s['qty_label']) ?>"></label>
    </div>
    <div class="row2">
      <label>Table type<select name="table_mode">
        <option value="full" <?= ($s['table_mode'] ?: 'full') === 'full' ? 'selected' : '' ?>>Rate × Qty = Amount</option>
        <option value="rates" <?= $s['table_mode'] === 'rates' ? 'selected' : '' ?>>Rates only (no area, no total)</option>
        <option value="lump" <?= $s['table_mode'] === 'lump' ? 'selected' : '' ?>>Amount only</option>
      </select></label>
      <label class="check"><input type="checkbox" name="show_total" value="1" <?= (int) ($s['show_total'] ?? 1) === 1 ? 'checked' : '' ?>> Show Total Amount</label>
    </div>
  </section>
  <section class="card">
    <h2>Steps, payment and warranty</h2>
    <p class="muted small">One point per line. These are copied into each new document, where you can still edit them.</p>
    <div id="sections">
      <?php foreach ($s['sections'] as $sec): include __DIR__ . '/templates/section_row.php'; endforeach; ?>
    </div>
    <button type="button" class="btn ghost" id="addSection">+ Add section</button>
  </section>
  <section class="card">
    <div class="row2">
      <label>Order in list<input name="sort_order" inputmode="numeric" value="<?= (int) $s['sort_order'] ?>"></label>
      <label class="check"><input type="checkbox" name="active" value="1" <?= $s['active'] ? 'checked' : '' ?>> Show in the service picker</label>
    </div>
  </section>
  <div class="savebar">
    <?php if ($s['id']): ?><a class="btn" href="pdf.php?service=<?= (int) $s['id'] ?>" target="_blank">Preview</a><?php endif; ?>
    <button class="btn primary">Save service</button>
  </div>
</form>
<template id="sectionTpl"><?php $sec = ['heading' => '', 'style' => 'bullets', 'body' => '']; include __DIR__ . '/templates/section_row.php'; ?></template>
<?php if ($s['id']): ?>
<div class="btnrow danger-zone">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="do" value="copy"><button class="btn">Make a copy</button></form>
  <form method="post" onsubmit="return confirm('Delete this service template?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="do" value="delete"><button class="btn danger">Delete</button></form>
</div>
<?php endif; ?>

<?php else: $all = services(); ?>
<div class="title-row"><h1 class="page-title">Services</h1><a class="btn primary" href="services.php?edit=new">+ Add</a></div>
<p class="muted small">Each service fills in the title, rate and step list when you pick it on a new document.</p>
<ul class="svc-list">
<?php foreach ($all as $s): $stepCount = 0; foreach ($s['sections'] as $sec) { if ($sec['style'] !== 'text') { $stepCount += count(array_filter(explode("\n", $sec['body']), 'trim')); } } ?>
  <li class="card <?= $s['active'] ? '' : 'inactive' ?>">
    <a href="services.php?edit=<?= (int) $s['id'] ?>">
      <b><?= h($s['name']) ?></b>
      <span class="muted small"><?= h($s['title']) ?></span>
      <span class="small"><?= $s['default_rate'] ? h(currency()) . ' ' . money($s['default_rate']) . ' · ' . h($s['rate_label']) : 'No default rate' ?> · <?= $stepCount ?> steps<?= $s['active'] ? '' : ' · hidden' ?></span>
    </a>
  </li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php include __DIR__ . '/templates/footer.php'; ?>
