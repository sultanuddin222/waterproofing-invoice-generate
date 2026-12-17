<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/pdf.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $doc = document_from_post();
} else {
    $doc = document((int) ($_GET['id'] ?? 0));
}
if (!$doc) {
    http_response_code(404);
    exit('Not found');
}
$lh = $doc['letterhead_id'] ? letterhead((int) $doc['letterhead_id']) : null;
header('Content-Type: text/html; charset=utf-8');
echo render_document_html($doc, $lh, true);
