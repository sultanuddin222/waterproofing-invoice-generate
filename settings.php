<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$pdo = db();

// Downloads
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="documents-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Number', 'Type', 'Date', 'Client', 'Phone', 'Address', 'Title', 'Letterhead', 'Total', 'Status']);
    $rows = $pdo->query('SELECT d.*, l.name lh FROM documents d LEFT JOIN letterheads l ON l.id = d.letterhead_id WHERE d.deleted_at IS NULL ORDER BY d.doc_date DESC, d.id DESC');
    foreach ($rows as $r) {
        fputcsv($out, [$r['doc_no'], $r['doc_type'], fmt_date($r['doc_date']), $r['client_name'], $r['client_phone'], $r['client_address'], $r['title'], $r['lh'], $r['total'], $r['status']]);
    }
    exit;
}
if (($_GET['export'] ?? '') === 'backup') {
    $data = ['app' => 'waterproofing-invoice', 'exported_at' => date('c')];
    foreach (['letterheads', 'services', 'documents'] as $t) {
        $data[$t] = $pdo->query("SELECT * FROM $t")->fetchAll();
    }
    $data['settings'] = $pdo->query("SELECT * FROM settings WHERE k <> 'password_hash'")->fetchAll();
    header('Content-Type: application/json');
    header('Content-Disposition: attachment; filename="backup-' . date('Y-m-d') . '.json"');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = $_POST['do'] ?? '';
    if ($do === 'general') {
        set_setting('app_name', trim((string) $_POST['app_name']) ?: 'Quotation Maker');
        set_setting('currency', trim((string) $_POST['currency']) ?: 'Rs');
        set_setting('show_doc_no', !empty($_POST['show_doc_no']) ? '1' : '0');
        set_setting('wa_template', trim(str_replace("\r", '', (string) $_POST['wa_template'])));
        flash('Settings saved.');
        redirect('settings.php');
    }
    if ($do === 'password') {
        if (!password_verify((string) $_POST['current'], (string) setting('password_hash'))) {
            $error = 'Your current password is not right.';
        } elseif (strlen((string) $_POST['new']) < 6) {
            $error = 'Use at least 6 characters for the new password.';
        } else {
            set_setting('password_hash', password_hash((string) $_POST['new'], PASSWORD_DEFAULT));
            flash('Password changed.');
            redirect('settings.php');
        }
    }
}

$deleted = $pdo->query('SELECT id, doc_no, doc_type, client_name, total, deleted_at FROM documents WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC LIMIT 100')->fetchAll();
$waDefault = "Assalam o Alaikum {client},\nPlease find attached the {type} for {title}.\nTotal: {currency} {total}\n\nRegards,\n{signer}\n{company}";

$pageTitle = 'Settings';
$active = 'settings';
include __DIR__ . '/templates/header.php';
?>
<h1 class="page-title">Settings</h1>
<?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>

<div class="linkcards">
  <a class="card" href="letterheads.php"><b>Letterheads</b><span class="muted small">Add or change company letterheads, signatures and margins</span></a>
  <a class="card" href="customers.php"><b>Customers</b><span class="muted small">Saved customers of each company</span></a>
  <a class="card" href="services.php"><b>Services</b><span class="muted small">Roof, bathroom, tank… titles, rates and step lists</span></a>
</div>

<form method="post" class="card form">
  <?= csrf_field() ?><input type="hidden" name="do" value="general">
  <h2>General</h2>
  <div class="row2">
    <label>App name<input name="app_name" value="<?= h(app_name()) ?>"></label>
    <label>Currency label<input name="currency" value="<?= h(currency()) ?>"></label>
  </div>
  <label class="check"><input type="checkbox" name="show_doc_no" value="1" <?= setting('show_doc_no') === '1' ? 'checked' : '' ?>> Print the reference number (e.g. Q-2026-014) under the date</label>
  <label>WhatsApp message
    <textarea name="wa_template" rows="6"><?= h(setting('wa_template') ?: $waDefault) ?></textarea>
  </label>
  <p class="muted small">You can use {client}, {type}, {title}, {total}, {currency}, {doc_no}, {signer} and {company}.</p>
  <button class="btn primary">Save</button>
</form>

<form method="post" class="card form">
  <?= csrf_field() ?><input type="hidden" name="do" value="password">
  <h2>Change password</h2>
  <div class="row2">
    <label>Current password<input type="password" name="current" required autocomplete="current-password"></label>
    <label>New password<input type="password" name="new" required minlength="6" autocomplete="new-password"></label>
  </div>
  <button class="btn">Change password</button>
</form>

<div class="card">
  <h2>Backup and export</h2>
  <p class="muted small">Download a backup now and then and keep it on your computer or Google Drive.</p>
  <div class="btnrow">
    <a class="btn" href="settings.php?export=backup">Download full backup (.json)</a>
    <a class="btn" href="settings.php?export=csv">Export list to Excel (.csv)</a>
  </div>
</div>

<div class="card" id="deleted">
  <h2>Deleted documents</h2>
  <?php if (!$deleted): ?><p class="muted small">Nothing here.</p><?php endif; ?>
  <?php foreach ($deleted as $d): ?>
  <div class="del-row">
    <span><b><?= h($d['client_name']) ?></b> <span class="muted small"><?= h($d['doc_type'] . ' ' . $d['doc_no']) ?> · <?= h(currency()) ?> <?= money($d['total']) ?></span></span>
    <form method="post" action="action.php"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $d['id'] ?>"><input type="hidden" name="do" value="restore"><button class="mini">Restore</button></form>
    <form method="post" action="action.php" onsubmit="return confirm('Delete forever? This cannot be undone.')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $d['id'] ?>"><input type="hidden" name="do" value="purge"><button class="mini danger">Delete forever</button></form>
  </div>
  <?php endforeach; ?>
</div>

<p><a class="btn" href="logout.php">Sign out</a></p>
<?php include __DIR__ . '/templates/footer.php'; ?>
