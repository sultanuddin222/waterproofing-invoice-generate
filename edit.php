<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/pdf.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
$doc = $id ? document($id) : null;
if ($id && !$doc) {
    flash('That document was not found.', 'err');
    redirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $data = document_from_post();
    if ($data['client_name'] === '' && $data['client_phone'] === '' && $data['client_address'] === '') {
        $error = 'Enter at least one customer detail: name, phone number or address.';
        $doc = array_merge($doc ?? [], $data);
    } else {
        if ($data['title'] === '') {
            $data['title'] = $data['doc_type'];
        }
        $savedId = save_document($data, $id ?: null);
        if ($data['letterhead_id']) {
            set_setting('last_letterhead', (string) $data['letterhead_id']);
        }
        flash($id ? 'Changes saved.' : 'Saved. Now send it on WhatsApp or open the PDF.');
        redirect('view.php?id=' . $savedId);
    }
}

$lhs = letterheads(true);
$svcs = services(true);
if (!$doc) {
    $last = (int) setting('last_letterhead', '0');
    $doc = [
        'doc_type' => 'Quotation', 'letterhead_id' => $last ?: ($lhs[0]['id'] ?? 0), 'service_id' => 0,
        'client_name' => '', 'client_address' => '', 'client_phone' => '', 'doc_date' => date('Y-m-d'),
        'title' => '', 'rate_label' => 'Rate sq ft', 'qty_label' => 'Area (sq ft)',
        'items' => [['desc' => '', 'qty' => '', 'unit' => '', 'rate' => '', 'amount' => '']],
        'sections' => [], 'discount' => 0, 'tax_percent' => 0, 'total_note' => 'Cost is without tax.',
        'show_words' => 0, 'status' => 'draft', 'doc_no' => '', 'table_mode' => 'full', 'show_total' => 1, 'client_id' => 0,
    ];
}
// "New quotation for this customer" from the Customers page.
if (!$id && !empty($_GET['client']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $c = client((int) $_GET['client']);
    if ($c) {
        $doc['client_id'] = (int) $c['id'];
        $doc['client_name'] = (string) $c['name'];
        $doc['client_phone'] = (string) $c['phone'];
        $doc['client_address'] = (string) $c['address'];
        if ($c['letterhead_id']) {
            $doc['letterhead_id'] = (int) $c['letterhead_id'];
        }
    }
}
if (!$doc['items']) {
    $doc['items'] = [['desc' => '', 'qty' => '', 'unit' => '', 'rate' => '', 'amount' => '']];
}

$clients = clients_by_letterhead();
$svcJson = [];
foreach ($svcs as $s) {
    $svcJson[$s['id']] = ['desc_label' => (string) ($s['desc_label'] ?? ''), 'mode' => $s['table_mode'] ?: 'full', 'total' => (int) ($s['show_total'] ?? 1), 'title' => $s['title'], 'desc' => $s['item_description'], 'rate' => (float) $s['default_rate'], 'rate_label' => $s['rate_label'], 'qty_label' => $s['qty_label'], 'sections' => $s['sections']];
}

$pageTitle = $id ? 'Edit ' . ($doc['doc_no'] ?? '') : 'New quotation';
$active = $id ? 'history' : 'new';
include __DIR__ . '/templates/header.php';
?>
<h1 class="page-title"><?= $id ? 'Edit ' . h($doc['doc_type']) . ' <span class="muted">' . h($doc['doc_no']) . '</span>' : 'New document' ?></h1>
<?php if (!empty($error)): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>

<form method="post" id="docForm" class="docform" autocomplete="off">
  <?= csrf_field() ?>
  <input type="hidden" name="doc_no" value="<?= h($doc['doc_no'] ?? '') ?>">

  <section class="card">
    <h2>Letterhead</h2>
    <?php if (!$lhs): ?><p class="muted">No letterheads yet. <a href="letterheads.php?edit=new">Add one</a>.</p><?php endif; ?>
    <div class="lh-picker">
      <?php foreach ($lhs as $l): ?>
      <label class="lh-opt">
        <input type="radio" name="letterhead_id" value="<?= (int) $l['id'] ?>" <?= (int) $doc['letterhead_id'] === (int) $l['id'] ? 'checked' : '' ?>>
        <span class="lh-thumb" style="<?= $l['bg_image'] ? "background-image:url('" . h(lh_thumb($l['bg_image'])) . "')" : '' ?>"></span>
        <span class="lh-name"><?= h($l['name']) ?></span>
      </label>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="card">
    <h2>Document</h2>
    <div class="seg">
      <?php foreach (doc_types() as $t): ?>
      <label><input type="radio" name="doc_type" value="<?= h($t) ?>" <?= $doc['doc_type'] === $t ? 'checked' : '' ?>><span><?= h($t) ?></span></label>
      <?php endforeach; ?>
    </div>
    <div class="row2">
      <label>Date<input type="date" name="doc_date" value="<?= h($doc['doc_date']) ?>" required></label>
      <label>Status<select name="status">
        <?php foreach (status_labels() as $k => $l): ?><option value="<?= h($k) ?>" <?= $doc['status'] === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?>
      </select></label>
    </div>
  </section>

  <section class="card">
    <h2>Customer</h2>
    <input type="hidden" name="client_id" id="clientId" value="<?= (int) ($doc['client_id'] ?? 0) ?>">
    <div class="cust-search">
      <input type="search" id="custSearch" placeholder="Search this company's saved customers…" aria-label="Search saved customers" autocomplete="off">
      <div class="cust-results" id="custResults" hidden></div>
    </div>
    <div class="cust-picked" id="custPicked" hidden><span>✓ Saved customer. Changes here update their details.</span><button type="button" class="mini" id="custNew">New customer</button></div>
    <p class="muted small">Fill in at least one: name, number or address. New customers are saved under the letterhead you picked.</p>
    <label>Name<input name="client_name" id="clientName" value="<?= h($doc['client_name']) ?>" placeholder="Mr Farhan Sultan"></label>
    <label>WhatsApp number<input name="client_phone" id="clientPhone" type="tel" inputmode="tel" value="<?= h($doc['client_phone']) ?>" placeholder="0300 1234567"></label>
    <label>Address<textarea name="client_address" id="clientAddress" rows="2" placeholder="House / company, area&#10;Karachi"><?= h($doc['client_address']) ?></textarea></label>
  </section>

  <section class="card">
    <h2>Service</h2>
    <label>Pick a service to fill the title, rate and steps
      <select name="service_id" id="serviceSelect">
        <option value="0">— Choose service —</option>
        <?php foreach ($svcs as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) ($doc['service_id'] ?? 0) === (int) $s['id'] ? 'selected' : '' ?>><?= h($s['name']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Title on the page<input name="title" id="docTitle" value="<?= h($doc['title']) ?>" placeholder="Quotation for Roof Waterproofing"></label>
  </section>

  <section class="card">
    <h2>Work and rates</h2>
    <?php $tm = in_array($doc['table_mode'] ?? '', ['full', 'rates', 'lump'], true) ? $doc['table_mode'] : 'full'; ?>
    <div class="seg seg-small" id="tableMode">
      <label><input type="radio" name="table_mode" value="full" <?= $tm === 'full' ? 'checked' : '' ?>><span>Rate × Qty</span></label>
      <label><input type="radio" name="table_mode" value="rates" <?= $tm === 'rates' ? 'checked' : '' ?>><span>Rates only</span></label>
      <label><input type="radio" name="table_mode" value="lump" <?= $tm === 'lump' ? 'checked' : '' ?>><span>Amount only</span></label>
    </div>
    <p class="muted small mode-hint" data-hint-full>Rate × area or quantity = amount. Leave quantity empty on a line to show just its rate, e.g. for a product price list. Pick a unit (roll, drum, coil…) or type your own; it prints as “8,800 / roll” and “200 rolls”.</p>
    <p class="muted small mode-hint" data-hint-rates>Only the rate is printed for each line: no area, amount or total. A unit prints after the rate, e.g. “8,800 / roll”.</p>
    <p class="muted small mode-hint" data-hint-lump>Only a fixed amount per line, without rate or area.</p>
    <div id="items">
      <?php foreach ($doc['items'] as $it): ?>
      <div class="item">
        <div class="item-head"><span class="item-no"></span><button type="button" class="icon-btn" data-del-item title="Remove line">✕</button></div>
        <div class="pick"><textarea name="item_desc[]" rows="1" placeholder="Work description, e.g. Roof Waterproofing"><?= h($it['desc']) ?></textarea></div>
        <div class="row3">
          <label data-col="qty"><span data-qty-label><?= h($doc['qty_label'] ?: 'Qty') ?></span><input name="item_qty[]" inputmode="decimal" value="<?= h(num_plain($it['qty'])) ?>" data-calc></label>
          <label data-col="unit" class="pick">Unit<input name="item_unit[]" maxlength="40" value="<?= h($it['unit'] ?? '') ?>" placeholder="roll, drum…" autocomplete="off" autocapitalize="none" data-unit></label>
          <label data-col="rate"><span data-rate-label><?= h($doc['rate_label'] ?: 'Rate') ?></span><input name="item_rate[]" inputmode="decimal" value="<?= h(num_plain($it['rate'])) ?>" data-calc></label>
          <label data-col="amount">Amount<input name="item_amount[]" inputmode="decimal" value="<?= h(num_plain($it['amount'])) ?>" data-amount></label>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <button type="button" class="btn ghost" id="addItem">+ Add line</button>
    <details class="more">
      <summary>Column headings</summary>
      <label>Description column<input name="desc_label" id="descLabel" value="<?= h($doc['desc_label'] ?? '') ?>" placeholder="Work Description"></label>
      <div class="row2">
        <label>Rate column<input name="rate_label" id="rateLabel" value="<?= h($doc['rate_label']) ?>" placeholder="Rate sq ft"></label>
        <label>Quantity column<input name="qty_label" id="qtyLabel" value="<?= h($doc['qty_label']) ?>" placeholder="Area (sq ft)"></label>
      </div>
    </details>
    <label class="check" data-col="amount"><input type="checkbox" name="show_total" value="1" id="showTotal" <?= !isset($doc['show_total']) || (int) $doc['show_total'] === 1 ? 'checked' : '' ?>> Show Total Amount at the bottom of the table</label>
    <div class="totals">
      <div class="row2">
        <label>Discount (<?= h(currency()) ?>)<input name="discount" id="discount" inputmode="decimal" value="<?= h(num_plain($doc['discount']) ?: '') ?>" placeholder="0"></label>
        <label>Tax %<input name="tax_percent" id="taxPercent" inputmode="decimal" value="<?= h(num_plain($doc['tax_percent']) ?: '') ?>" placeholder="0"></label>
      </div>
      <label>Note under total<input name="total_note" value="<?= h($doc['total_note']) ?>" placeholder="Cost is without tax."></label>
      <label class="check"><input type="checkbox" name="show_words" value="1" <?= !empty($doc['show_words']) ? 'checked' : '' ?>> Show amount in words</label>
      <div class="grand">Total <b id="grandTotal"><?= h(currency()) ?> 0</b></div>
    </div>
  </section>

  <section class="card">
    <h2>Steps, payment and warranty</h2>
    <p class="muted small">One point per line. These come from the service you picked; change anything you like for this client.</p>
    <div id="sections">
      <?php foreach ($doc['sections'] as $sec): ?>
        <?php include __DIR__ . '/templates/section_row.php'; ?>
      <?php endforeach; ?>
    </div>
    <button type="button" class="btn ghost" id="addSection">+ Add section</button>
  </section>

  <div class="savebar">
    <button type="button" class="btn" id="previewBtn">Preview</button>
    <button class="btn primary" type="submit">Save</button>
  </div>
</form>

<template id="itemTpl">
  <div class="item">
    <div class="item-head"><span class="item-no"></span><button type="button" class="icon-btn" data-del-item title="Remove line">✕</button></div>
    <div class="pick"><textarea name="item_desc[]" rows="1" placeholder="Work description"></textarea></div>
    <div class="row3">
      <label data-col="qty"><span data-qty-label>Qty</span><input name="item_qty[]" inputmode="decimal" data-calc></label>
      <label data-col="unit" class="pick">Unit<input name="item_unit[]" maxlength="40" placeholder="roll, drum…" autocomplete="off" autocapitalize="none" data-unit></label>
      <label data-col="rate"><span data-rate-label>Rate</span><input name="item_rate[]" inputmode="decimal" data-calc></label>
      <label data-col="amount">Amount<input name="item_amount[]" inputmode="decimal" data-amount></label>
    </div>
  </div>
</template>
<template id="sectionTpl"><?php $sec = ['heading' => '', 'style' => 'bullets', 'body' => '']; include __DIR__ . '/templates/section_row.php'; ?></template>

<div class="modal" id="previewModal" hidden>
  <div class="modal-bar"><b>Preview</b><span class="muted small">Not saved yet</span><button type="button" class="btn" data-close>Close</button></div>
  <iframe name="previewFrame" id="previewFrame" title="Preview"></iframe>
</div>

<script>
window.APP = {
  services: <?= json_encode($svcJson, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
  clients: <?= json_encode((object) $clients, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
  currency: <?= json_encode(currency()) ?>,
  units: <?= json_encode(unit_choices()) ?>,
  items: <?= json_encode(known_items(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
  isNew: <?= $id ? 'false' : 'true' ?>
};
</script>
<?php include __DIR__ . '/templates/footer.php'; ?>
