<?php /** @var array $sec */ ?>
<div class="sec">
  <div class="sec-head">
    <input name="sec_heading[]" value="<?= h($sec['heading'] ?? '') ?>" placeholder="Heading, e.g. Steps for Waterproofing" aria-label="Heading">
    <select name="sec_style[]" aria-label="Style">
      <option value="bullets" <?= ($sec['style'] ?? '') === 'bullets' ? 'selected' : '' ?>>- Dash list</option>
      <option value="numbered" <?= ($sec['style'] ?? '') === 'numbered' ? 'selected' : '' ?>>1. Numbered</option>
      <option value="text" <?= ($sec['style'] ?? '') === 'text' ? 'selected' : '' ?>>Paragraph</option>
    </select>
  </div>
  <textarea name="sec_body[]" rows="4" placeholder="One point per line"><?= h($sec['body'] ?? '') ?></textarea>
  <div class="sec-tools">
    <button type="button" class="icon-btn" data-up title="Move up">↑</button>
    <button type="button" class="icon-btn" data-down title="Move down">↓</button>
    <button type="button" class="icon-btn" data-del-sec title="Remove section">✕</button>
  </div>
</div>
