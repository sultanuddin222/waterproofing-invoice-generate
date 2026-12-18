<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$edit = $_GET['edit'] ?? null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $pdo = db();
    if (($_POST['do'] ?? '') === 'delete' && $id) {
        $used = $pdo->prepare('SELECT COUNT(*) FROM documents WHERE letterhead_id = ?');
        $used->execute([$id]);
        if ((int) $used->fetchColumn() > 0) {
            $pdo->prepare('UPDATE letterheads SET active = 0 WHERE id = ?')->execute([$id]);
            flash('This letterhead is used by saved documents, so it was hidden instead of deleted.');
        } else {
            $pdo->prepare('DELETE FROM letterheads WHERE id = ?')->execute([$id]);
            flash('Letterhead deleted.');
        }
        redirect('letterheads.php');
    }
    try {
        $bg = save_upload('bg_image', 'letterheads');
        $sig = save_upload('signature_image', 'signatures');
        $f = [
            'name'          => trim((string) $_POST['name']) ?: 'Letterhead',
            'company_name'  => trim((string) $_POST['company_name']),
            'signer_name'   => trim((string) $_POST['signer_name']),
            'signer_title'  => trim((string) $_POST['signer_title']),
            'phone'         => trim((string) $_POST['phone']),
            'paper'         => ($_POST['paper'] ?? '') === 'letter' ? 'letter' : 'a4',
            'margin_top'    => max(0, (float) $_POST['margin_top']),
            'margin_bottom' => max(0, (float) $_POST['margin_bottom']),
            'margin_left'   => max(0, (float) $_POST['margin_left']),
            'margin_right'  => max(0, (float) $_POST['margin_right']),
            'accent_color'  => preg_match('/^#[0-9a-f]{6}$/i', (string) $_POST['accent_color']) ? $_POST['accent_color'] : '#1f6fbf',
            'title_underline' => !empty($_POST['title_underline']) ? 1 : 0,
            'show_signature'  => !empty($_POST['show_signature']) ? 1 : 0,
            'bank_details'  => trim(str_replace("\r", '', (string) $_POST['bank_details'])),
            'active'        => !empty($_POST['active']) ? 1 : 0,
            'sort_order'    => (int) $_POST['sort_order'],
        ];
        if ($bg) {
            $f['bg_image'] = $bg;
            if (empty($_POST['paper_manual'])) {
                $f['paper'] = guess_paper($bg);
            }
        }
        if ($sig) {
            $f['signature_image'] = $sig;
        }
        if (!empty($_POST['remove_signature'])) {
            $f['signature_image'] = null;
        }
        if ($id) {
            $set = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($f)));
            $pdo->prepare("UPDATE letterheads SET $set WHERE id = ?")->execute([...array_values($f), $id]);
        } else {
            $f['created_at'] = date('Y-m-d H:i:s');
            $cols = implode(', ', array_keys($f));
            $pdo->prepare("INSERT INTO letterheads ($cols) VALUES (" . implode(',', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
            $id = (int) $pdo->lastInsertId();
        }
        flash('Letterhead saved. Use "Preview PDF" to check the text sits between the header and footer.');
        redirect('letterheads.php?edit=' . $id);
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
        $edit = $id ?: 'new';
    }
}

$pageTitle = 'Letterheads';
$active = 'letterheads';
include __DIR__ . '/templates/header.php';

if ($edit !== null):
    $l = $edit === 'new' ? null : letterhead((int) $edit);
    $l = $l ?: ['id' => 0, 'name' => '', 'company_name' => '', 'signer_name' => '', 'signer_title' => '', 'phone' => '', 'bg_image' => '', 'signature_image' => '',
        'paper' => 'a4', 'margin_top' => 45, 'margin_bottom' => 35, 'margin_left' => 20, 'margin_right' => 20, 'accent_color' => '#1f6fbf',
        'title_underline' => 0, 'show_signature' => 1, 'bank_details' => '', 'active' => 1, 'sort_order' => 0];
?>
<p><a href="letterheads.php">‹ All letterheads</a></p>
<h1 class="page-title"><?= $l['id'] ? 'Edit letterhead' : 'Add letterhead' ?></h1>
<?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="card form">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
  <label>Name in the app<input name="name" value="<?= h($l['name']) ?>" required placeholder="Paragon Chemical Services"></label>
  <div class="lh-edit">
    <div class="lh-big" style="<?= $l['bg_image'] ? "background-image:url('" . h($l['bg_image']) . "')" : '' ?>"><?= $l['bg_image'] ? '' : '<span>No image yet</span>' ?></div>
    <div>
      <label>Letterhead page image (JPG or PNG)
        <input type="file" name="bg_image" accept="image/png,image/jpeg">
      </label>
      <p class="muted small">Use a full blank page with your header, footer and watermark, like the one you use in Word. Tip: in Word, File › Export as PDF, then save the page as an image, or ask your designer for a PNG.</p>
    </div>
  </div>
  <fieldset>
    <legend>Where the text goes (mm from the page edge)</legend>
    <div class="row4">
      <label>Top<input name="margin_top" inputmode="decimal" value="<?= h(num_plain($l['margin_top'])) ?>"></label>
      <label>Bottom<input name="margin_bottom" inputmode="decimal" value="<?= h(num_plain($l['margin_bottom'])) ?>"></label>
      <label>Left<input name="margin_left" inputmode="decimal" value="<?= h(num_plain($l['margin_left'])) ?>"></label>
      <label>Right<input name="margin_right" inputmode="decimal" value="<?= h(num_plain($l['margin_right'])) ?>"></label>
    </div>
    <div class="row2">
      <label>Paper size<select name="paper">
        <option value="a4" <?= $l['paper'] === 'a4' ? 'selected' : '' ?>>A4</option>
        <option value="letter" <?= $l['paper'] === 'letter' ? 'selected' : '' ?>>Letter</option>
      </select></label>
      <label class="check"><input type="checkbox" name="paper_manual" value="1"> Keep this paper size when I upload a new image</label>
    </div>
  </fieldset>
  <fieldset>
    <legend>Signature block</legend>
    <div class="row2">
      <label>Company name<input name="company_name" value="<?= h($l['company_name']) ?>"></label>
      <label>Signed by<input name="signer_name" value="<?= h($l['signer_name']) ?>" placeholder="Salman Ali"></label>
    </div>
    <div class="row2">
      <label>Designation (optional)<input name="signer_title" value="<?= h($l['signer_title']) ?>" placeholder="Manager"></label>
      <label>Company phone (optional)<input name="phone" value="<?= h($l['phone']) ?>"></label>
    </div>
    <label>Signature or stamp image (optional, PNG with transparent background looks best)
      <input type="file" name="signature_image" accept="image/png,image/jpeg">
    </label>
    <?php if ($l['signature_image']): ?>
      <div class="sig-prev"><img src="<?= h($l['signature_image']) ?>" alt="Signature"> <label class="check"><input type="checkbox" name="remove_signature" value="1"> Remove</label></div>
    <?php endif; ?>
    <label class="check"><input type="checkbox" name="show_signature" value="1" <?= $l['show_signature'] ? 'checked' : '' ?>> Print the signature block</label>
    <label>Bank details (optional, printed at the end)<textarea name="bank_details" rows="2" placeholder="Bank name&#10;IBAN"><?= h($l['bank_details']) ?></textarea></label>
  </fieldset>
  <fieldset>
    <legend>Style</legend>
    <div class="row2">
      <label>Colour in the app<input type="color" name="accent_color" value="<?= h($l['accent_color']) ?>"></label>
      <label>Order in lists<input name="sort_order" inputmode="numeric" value="<?= (int) $l['sort_order'] ?>"></label>
    </div>
    <label class="check"><input type="checkbox" name="title_underline" value="1" <?= $l['title_underline'] ? 'checked' : '' ?>> Underline the title</label>
    <label class="check"><input type="checkbox" name="active" value="1" <?= $l['active'] ? 'checked' : '' ?>> Show in the letterhead picker</label>
  </fieldset>
  <div class="btnrow">
    <button class="btn primary">Save</button>
    <?php if ($l['id']): ?><a class="btn" href="pdf.php?letterhead=<?= (int) $l['id'] ?>" target="_blank">Preview PDF</a><?php endif; ?>
  </div>
</form>
<?php if ($l['id']): ?>
<form method="post" onsubmit="return confirm('Delete this letterhead?')" class="danger-zone">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><input type="hidden" name="do" value="delete">
  <button class="btn danger">Delete letterhead</button>
</form>
<?php endif; ?>

<?php else: $all = letterheads(); ?>
<div class="title-row"><h1 class="page-title">Letterheads</h1><a class="btn primary" href="letterheads.php?edit=new">+ Add</a></div>
<div class="lh-grid">
<?php foreach ($all as $l): ?>
  <div class="card lh-card <?= $l['active'] ? '' : 'inactive' ?>">
    <a href="letterheads.php?edit=<?= (int) $l['id'] ?>" class="lh-big small" style="<?= $l['bg_image'] ? "background-image:url('" . h(lh_thumb($l['bg_image'])) . "')" : '' ?>"></a>
    <div class="lh-info">
      <b><?= h($l['name']) ?></b>
      <span class="muted small"><?= strtoupper(h($l['paper'])) ?><?= $l['signer_name'] ? ' · ' . h($l['signer_name']) : '' ?><?= $l['active'] ? '' : ' · hidden' ?></span>
      <div class="btnrow"><a class="btn" href="letterheads.php?edit=<?= (int) $l['id'] ?>">Edit</a><a class="btn" href="pdf.php?letterhead=<?= (int) $l['id'] ?>" target="_blank">Preview</a></div>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php include __DIR__ . '/templates/footer.php'; ?>
