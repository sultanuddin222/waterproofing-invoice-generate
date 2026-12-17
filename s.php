<?php
/** Public link to a single PDF, used in WhatsApp messages. Needs the secret token, no login. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/pdf.php';

$doc = document_by_token((string) ($_GET['t'] ?? ''));
if (!$doc) {
    http_response_code(404);
    exit('This link is not valid any more.');
}
$lh = $doc['letterhead_id'] ? letterhead((int) $doc['letterhead_id']) : null;
header('X-Robots-Tag: noindex, nofollow');
send_pdf($doc, $lh, false);
