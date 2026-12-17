<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/pdf.php';
require_login();

// Unsaved preview straight from the editor form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $doc = document_from_post();
    $lh = $doc['letterhead_id'] ? letterhead((int) $doc['letterhead_id']) : null;
    send_pdf($doc, $lh, false);
}

// Sample page for checking a letterhead's margins or a service template.
if (isset($_GET['letterhead']) || isset($_GET['service'])) {
    $svc = isset($_GET['service']) ? service((int) $_GET['service']) : null;
    $lh = isset($_GET['letterhead']) ? letterhead((int) $_GET['letterhead']) : (letterheads(true)[0] ?? null);
    send_pdf(sample_document($svc), $lh, false);
}

$doc = document((int) ($_GET['id'] ?? 0));
if (!$doc) {
    http_response_code(404);
    exit('Not found');
}
$lh = $doc['letterhead_id'] ? letterhead((int) $doc['letterhead_id']) : null;
send_pdf($doc, $lh, !empty($_GET['download']));
