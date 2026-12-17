<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
check_csrf();

$id = (int) ($_POST['id'] ?? 0);
$do = (string) ($_POST['do'] ?? '');
$pdo = db();

switch ($do) {
    case 'status':
        $status = (string) ($_POST['status'] ?? '');
        if (isset(status_labels()[$status])) {
            $pdo->prepare('UPDATE documents SET status = ?, updated_at = ? WHERE id = ?')->execute([$status, date('Y-m-d H:i:s'), $id]);
        }
        if (!empty($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true]);
            exit;
        }
        flash('Status changed to ' . (status_labels()[$status] ?? $status) . '.');
        redirect('view.php?id=' . $id);

    case 'duplicate':
        $new = duplicate_document($id);
        flash('Copy created. Change what you need and save.');
        redirect('edit.php?id=' . $new);

    case 'convert':
        $to = in_array($_POST['to'] ?? '', doc_types(), true) ? $_POST['to'] : 'Bill';
        $new = duplicate_document($id, $to);
        $pdo->prepare("UPDATE documents SET status = 'approved' WHERE id = ? AND status IN ('draft','sent')")->execute([$id]);
        flash("$to created from the quotation. Check the amounts and save.");
        redirect('edit.php?id=' . $new);

    case 'delete':
        $pdo->prepare('UPDATE documents SET deleted_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $id]);
        flash('Deleted. You can restore it from Settings › Deleted documents.');
        redirect('index.php');

    case 'restore':
        $pdo->prepare('UPDATE documents SET deleted_at = NULL WHERE id = ?')->execute([$id]);
        flash('Restored.');
        redirect('view.php?id=' . $id);

    case 'purge':
        $pdo->prepare('DELETE FROM documents WHERE id = ? AND deleted_at IS NOT NULL')->execute([$id]);
        flash('Permanently deleted.');
        redirect('settings.php#deleted');
}
redirect('index.php');
