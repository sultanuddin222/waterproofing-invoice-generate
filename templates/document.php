<?php
/**
 * PDF layout. Variables: $doc (array), $lh (letterhead array or null), $totals (array).
 * Mirrors the sample quotations: To/Dated block, centred title, bordered table, then
 * step lists, payment schedule, warranty and the signer.
 */
$paper = ($lh['paper'] ?? 'a4') === 'letter' ? [215.9, 279.4] : [210, 297];
$mt = (float) ($lh['margin_top'] ?? 40);
$mb = (float) ($lh['margin_bottom'] ?? 30);
$ml = (float) ($lh['margin_left'] ?? 20);
$mr = (float) ($lh['margin_right'] ?? 20);
$bg = !empty($lh['bg_image']) && is_file(APP_ROOT . '/' . $lh['bg_image']) ? APP_ROOT . '/' . $lh['bg_image'] : null;
$sig = !empty($lh['signature_image']) && is_file(APP_ROOT . '/' . $lh['signature_image']) ? APP_ROOT . '/' . $lh['signature_image'] : null;
$screen = !empty($screen);
$font = $screen ? 'assets/fonts/' : APP_ROOT . '/assets/fonts/';
$bgUrl = $bg ? ($screen ? $lh['bg_image'] : $bg) : null;
$sigUrl = $sig ? ($screen ? $lh['signature_image'] : $sig) : null;
$cur = currency();

$items = $doc['items'] ?? [];
$mode = in_array($doc['table_mode'] ?? '', ['full', 'rates', 'lump'], true) ? $doc['table_mode'] : 'full';
if ($mode === 'full') {
    // Older documents: no quantity or rate on any line means an amount-only table.
    $any = false;
    foreach ($items as $it) {
        if (($it['qty'] ?? '') !== '' || ($it['rate'] ?? '') !== '') {
            $any = true;
        }
    }
    if (!$any && $items) {
        $mode = 'lump';
    }
}
$showRate = $mode !== 'lump';
$showQty = $mode === 'full';
$showAmount = $mode !== 'rates';
$showTotal = $showAmount && (!isset($doc['show_total']) || (int) $doc['show_total'] === 1);
$rateLabel = trim((string) ($doc['rate_label'] ?? '')) ?: 'Rate';
$qtyLabel = trim((string) ($doc['qty_label'] ?? '')) ?: 'Qty';
$cols = 2 + ($showRate ? 1 : 0) + ($showQty ? 1 : 0) + ($showAmount ? 1 : 0);
$descW = ['5' => 37, '4' => 55, '3' => 66][(string) $cols] ?? 50;
$cell = fn ($v) => ($v === '' || $v === null) ? '-' : h(money($v));
$unitOf = fn (array $it): string => trim((string) ($it['unit'] ?? ''));
$rateCell = fn (array $it): string => $cell($it['rate'] ?? '') . (($it['rate'] ?? '') !== '' && $unitOf($it) !== '' ? ' / ' . h($unitOf($it)) : '');
$qtyCell = fn (array $it): string => $cell($it['qty'] ?? '') . (($it['qty'] ?? '') !== '' && $unitOf($it) !== '' ? ' ' . h(qty_unit($unitOf($it), (float) $it['qty'])) : '');
if ($cols === 5 && array_filter($items, $unitOf)) {
    $descW = 34; // units need a little more room in the rate and quantity columns
}
$hasAdjust = ($totals['discount'] ?? 0) > 0 || ($totals['tax'] ?? 0) > 0;
$underline = !empty($lh['title_underline']);
$showDocNo = setting('show_doc_no') === '1';

$lines = function (string $body): array {
    $out = [];
    foreach (explode("\n", str_replace("\r", '', $body)) as $l) {
        $l = trim($l);
        if ($l !== '') {
            $out[] = preg_replace('/^[-•*]\s*/u', '', $l);
        }
    }
    return $out;
};
?><!DOCTYPE html>
<html><head><meta charset="utf-8">
<style>
<?php if (!$screen): // the on-screen preview uses Calibri/system fonts instead of downloading 1.3 MB of font files ?>
@font-face { font-family: 'Carlito'; font-weight: normal; src: url('<?= h($font) ?>Carlito-Regular.ttf') format('truetype'); }
@font-face { font-family: 'Carlito'; font-weight: bold; src: url('<?= h($font) ?>Carlito-Bold.ttf') format('truetype'); }
<?php endif; ?>
@page { size: <?= $paper[0] ?>mm <?= $paper[1] ?>mm; margin: <?= $mt ?>mm <?= $mr ?>mm <?= $mb ?>mm <?= $ml ?>mm; }
body { font-family: 'Carlito', Calibri, 'DejaVu Sans', Arial, sans-serif; font-size: 11pt; color: #111; line-height: 1.18; }
#bg { position: fixed; top: -<?= $mt ?>mm; left: -<?= $ml ?>mm; width: <?= $paper[0] ?>mm; height: <?= $paper[1] ?>mm; z-index: -10; }
#bg img { width: <?= $paper[0] ?>mm; height: <?= $paper[1] ?>mm; }
<?php if ($screen): ?>
html { background: #e9edf2; }
body { margin: 0; }
#bg { display: none; }
.page { width: <?= $paper[0] ?>mm; min-height: <?= $paper[1] ?>mm; box-sizing: border-box; padding: <?= $mt ?>mm <?= $mr ?>mm <?= $mb ?>mm <?= $ml ?>mm; margin: 0 auto; background: #fff <?= $bgUrl ? "url('" . h($bgUrl) . "') top left / 100% " . $paper[1] . "mm no-repeat" : '' ?>; transform-origin: top left; }
<?php endif; ?>
.head { width: 100%; border-collapse: collapse; }
.head td { vertical-align: top; padding: 0; font-size: 11pt; }
.date { text-align: right; white-space: nowrap; }
.title { text-align: center; font-weight: bold; font-size: 12.5pt; margin: 7mm 0 4mm; <?= $underline ? 'text-decoration: underline;' : '' ?> }
table.items { width: 100%; border-collapse: collapse; }
table.items th, table.items td { border: 0.8pt solid #000; padding: 3pt 5pt; font-size: 10.5pt; vertical-align: top; text-align: left; }
table.items th { font-weight: bold; }
table.items td.num, table.items th.num { text-align: left; }
.total-row td { font-weight: bold; }
.total-note { text-align: right; font-size: 9.5pt; margin-top: 2pt; }
.words { font-size: 10pt; margin-top: 4pt; }
.section { margin-top: 6mm; page-break-inside: avoid; }
.section h3 { font-size: 13.5pt; font-weight: bold; margin: 0 0 1.5mm; }
.section p { margin: 0; font-size: 10.5pt; }
.section ol { margin: 0; padding-left: 6mm; font-size: 10.5pt; }
.section ol li { margin-bottom: 0; }
.sign { margin-top: 10mm; page-break-inside: avoid; font-size: 10.5pt; }
.sign img { height: 16mm; }
.bank { margin-top: 4mm; font-size: 10pt; }
.ref { font-size: 10pt; color: #333; }
</style></head>
<body>
<?php if ($bg && !$screen): ?><div id="bg"><img src="<?= h($bg) ?>"></div><?php endif; ?>
<?php if ($screen): ?><div class="page" id="page"><?php endif; ?>

<table class="head"><tr>
<td>To,<br>
<?= nl2br(h($doc['client_name'] ?? '')) ?>
<?php if (trim((string) ($doc['client_name'] ?? '')) === '' && trim((string) ($doc['client_phone'] ?? '')) !== ''): ?><?= h($doc['client_phone']) ?><?php endif; ?>
<?php foreach ($lines((string) ($doc['client_address'] ?? '')) as $l): ?><br><?= h($l) ?><?php endforeach; ?>
</td>
<td class="date">Dated: <?= h(fmt_date($doc['doc_date'] ?? '')) ?>
<?php if ($showDocNo && !empty($doc['doc_no'])): ?><br><span class="ref">Ref: <?= h($doc['doc_no']) ?></span><?php endif; ?>
</td>
</tr></table>

<div class="title"><?= h($doc['title'] ?? '') ?></div>

<table class="items">
<thead><tr>
<th style="width:9%">S.No</th>
<th style="width:<?= $descW ?>%"><?= h(trim((string) ($doc['desc_label'] ?? '')) ?: 'Work Description') ?></th>
<?php if ($showRate): ?><th class="num"><?= h($rateLabel) ?></th><?php endif; ?>
<?php if ($showQty): ?><th class="num"><?= h($qtyLabel) ?></th><?php endif; ?>
<?php if ($showAmount): ?><th class="num" style="width:<?= $cols === 5 ? 21 : 25 ?>%">Amount</th><?php endif; ?>
</tr></thead>
<tbody>
<?php foreach ($items as $i => $it): ?>
<tr>
<td><?= $i + 1 ?>.</td>
<td><?= nl2br(h($it['desc'] ?? '')) ?></td>
<?php if ($showRate): ?><td class="num"><?= $rateCell($it) ?></td><?php endif; ?>
<?php if ($showQty): ?><td class="num"><?= $qtyCell($it) ?></td><?php endif; ?>
<?php if ($showAmount): ?><td class="num"><?= $cell($it['amount'] ?? '') ?></td><?php endif; ?>
</tr>
<?php endforeach; ?>
<?php if ($showTotal): ?>
<?php if ($hasAdjust): ?>
<tr><td></td><td colspan="<?= $cols - 2 ?>">Sub Total</td><td class="num"><?= h($cur . ' ' . money($totals['subtotal'])) ?></td></tr>
<?php if ($totals['discount'] > 0): ?>
<tr><td></td><td colspan="<?= $cols - 2 ?>">Discount</td><td class="num">- <?= h($cur . ' ' . money($totals['discount'])) ?></td></tr>
<?php endif; ?>
<?php if ($totals['tax'] > 0): ?>
<tr><td></td><td colspan="<?= $cols - 2 ?>">Tax (<?= h(num_plain($doc['tax_percent'])) ?>%)</td><td class="num"><?= h($cur . ' ' . money($totals['tax'])) ?></td></tr>
<?php endif; ?>
<?php endif; ?>
<tr class="total-row"><td></td><td colspan="<?= $cols - 2 ?>">Total Amount</td><td class="num"><?= h($cur . ' ' . money($totals['total'])) ?></td></tr>
<?php endif; ?>
</tbody>
</table>
<?php if (trim((string) ($doc['total_note'] ?? '')) !== ''): ?>
<div class="total-note"><?= h($doc['total_note']) ?></div>
<?php endif; ?>
<?php if (!empty($doc['show_words']) && $showTotal): ?>
<div class="words"><b>Amount in words:</b> <?= h(amount_in_words((float) $totals['total'])) ?></div>
<?php endif; ?>

<?php foreach (($doc['sections'] ?? []) as $sec): $ls = $lines((string) ($sec['body'] ?? '')); ?>
<div class="section">
<?php if (trim((string) ($sec['heading'] ?? '')) !== ''): ?><h3><?= h($sec['heading']) ?></h3><?php endif; ?>
<?php if (($sec['style'] ?? '') === 'numbered'): ?>
<ol><?php foreach ($ls as $l): ?><li><?= h($l) ?></li><?php endforeach; ?></ol>
<?php elseif (($sec['style'] ?? '') === 'text'): ?>
<?php foreach (explode("\n", str_replace("\r", '', (string) $sec['body'])) as $p): if (trim($p) === '') continue; ?><p><?= h(trim($p)) ?></p><?php endforeach; ?>
<?php else: ?>
<?php foreach ($ls as $l): ?><p>- <?= h($l) ?></p><?php endforeach; ?>
<?php endif; ?>
</div>
<?php endforeach; ?>

<?php if ($lh && (!empty($lh['show_signature']) && (trim((string) $lh['signer_name']) !== '' || $sig))): ?>
<div class="sign">
<?php if ($sig): ?><img src="<?= h($sigUrl) ?>"><br><?php endif; ?>
<?php if (trim((string) $lh['signer_name']) !== ''): ?><?= h($lh['signer_name']) ?><br><?php endif; ?>
<?php if (trim((string) ($lh['signer_title'] ?? '')) !== ''): ?><?= h($lh['signer_title']) ?><br><?php endif; ?>
<?= h($lh['company_name'] ?? '') ?>
</div>
<?php endif; ?>
<?php if ($lh && trim((string) ($lh['bank_details'] ?? '')) !== ''): ?>
<div class="bank"><b>Bank Details:</b><br><?= nl2br(h($lh['bank_details'])) ?></div>
<?php endif; ?>
<?php if ($screen): ?></div>
<script>
(function () {
  var p = document.getElementById('page');
  function fit() {
    var w = p.offsetWidth, s = Math.min(1, window.innerWidth / w);
    p.style.transform = 'scale(' + s + ')';
    document.body.style.height = (p.offsetHeight * s) + 'px';
    document.body.style.overflow = 'hidden';
    try { parent.postMessage({ previewHeight: p.offsetHeight * s }, '*'); } catch (e) {}
  }
  window.addEventListener('resize', fit); fit(); setTimeout(fit, 300);
})();
</script>
<?php endif; ?>
</body></html>
