<?php
declare(strict_types=1);

require_once APP_ROOT . '/vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

function render_document_html(array $doc, ?array $lh, bool $screen = false): string
{
    $totals = compute_totals(($doc['table_mode'] ?? 'full') === 'rates' ? [] : ($doc['items'] ?? []), (float) ($doc['discount'] ?? 0), (float) ($doc['tax_percent'] ?? 0));
    ob_start();
    include APP_ROOT . '/templates/document.php';
    return (string) ob_get_clean();
}

/** A sample document used to preview a letterhead or service template. */
function sample_document(?array $svc = null): array
{
    $svc = $svc ?: (services(true)[0] ?? null);
    $rate = (float) ($svc['default_rate'] ?? 70) ?: 70;
    return [
        'doc_no' => 'Q-' . date('Y') . '-000', 'doc_type' => 'Quotation',
        'client_name' => 'Mr Sample Client', 'client_address' => "Gulshan-e-Iqbal\nKarachi", 'client_phone' => '',
        'doc_date' => date('Y-m-d'), 'title' => $svc['title'] ?? 'Quotation for Roof Waterproofing',
        'rate_label' => $svc['rate_label'] ?? 'Rate sq ft', 'qty_label' => $svc['qty_label'] ?? 'Area (sq ft)',
        'items' => [['desc' => $svc['item_description'] ?? 'Roof Waterproofing', 'qty' => 1000, 'rate' => $rate, 'amount' => 1000 * $rate]],
        'desc_label' => $svc['desc_label'] ?? '', 'table_mode' => $svc['table_mode'] ?? 'full', 'show_total' => $svc['show_total'] ?? 1,
        'sections' => $svc['sections'] ?? [], 'discount' => 0, 'tax_percent' => 0, 'total_note' => 'Cost is without tax.', 'show_words' => 0,
    ];
}

/** Build an unsaved document from the editor form (for previews). */
function document_from_post(): array
{
    return [
        'doc_no'         => (string) ($_POST['doc_no'] ?? ''),
        'doc_type'       => in_array($_POST['doc_type'] ?? '', doc_types(), true) ? $_POST['doc_type'] : 'Quotation',
        'letterhead_id'  => (int) ($_POST['letterhead_id'] ?? 0),
        'service_id'     => (int) ($_POST['service_id'] ?? 0),
        'client_id'      => (int) ($_POST['client_id'] ?? 0),
        'client_name'    => trim((string) ($_POST['client_name'] ?? '')),
        'client_address' => trim(str_replace("\r", '', (string) ($_POST['client_address'] ?? ''))),
        'client_phone'   => trim((string) ($_POST['client_phone'] ?? '')),
        'doc_date'       => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['doc_date'] ?? '')) ? $_POST['doc_date'] : date('Y-m-d'),
        'title'          => trim((string) ($_POST['title'] ?? '')),
        'rate_label'     => trim((string) ($_POST['rate_label'] ?? '')),
        'desc_label'     => trim((string) ($_POST['desc_label'] ?? '')),
        'qty_label'      => trim((string) ($_POST['qty_label'] ?? '')),
        'items'          => items_from_post(),
        'sections'       => sections_from_post(),
        'discount'       => (float) str_replace(',', '', (string) ($_POST['discount'] ?? 0)),
        'tax_percent'    => (float) ($_POST['tax_percent'] ?? 0),
        'total_note'     => trim((string) ($_POST['total_note'] ?? '')),
        'show_words'     => !empty($_POST['show_words']) ? 1 : 0,
        'table_mode'     => in_array($_POST['table_mode'] ?? '', ['full', 'rates', 'lump'], true) ? $_POST['table_mode'] : 'full',
        'show_total'     => !empty($_POST['show_total']) ? 1 : 0,
        'status'         => isset(status_labels()[$_POST['status'] ?? '']) ? $_POST['status'] : 'draft',
    ];
}

function render_pdf(array $doc, ?array $lh): string
{
    @set_time_limit(60);
    @ini_set('memory_limit', '256M');
    $cache = APP_ROOT . '/data/fonts';
    if (!is_dir($cache)) {
        mkdir($cache, 0755, true);
    }
    $opt = new Options();
    $opt->setChroot([APP_ROOT]);
    $opt->setFontDir($cache);
    $opt->setFontCache($cache);
    $tmp = APP_ROOT . '/data/tmp';
    if (!is_dir($tmp)) {
        mkdir($tmp, 0755, true);
    }
    $opt->setTempDir($tmp);
    $opt->setIsRemoteEnabled(false);
    $opt->setDefaultFont('Carlito');
    $opt->setDpi(96);
    $dompdf = new Dompdf($opt);
    $dompdf->setBasePath(APP_ROOT);
    $dompdf->loadHtml(render_document_html($doc, $lh), 'UTF-8');
    $dompdf->render();
    $dompdf->addInfo('Title', (string) ($doc['title'] ?? 'Document'));
    $dompdf->addInfo('Author', (string) ($lh['company_name'] ?? ''));
    return (string) $dompdf->output();
}

function send_pdf(array $doc, ?array $lh, bool $download): never
{
    $bytes = render_pdf($doc, $lh);
    $name = pdf_filename($doc);
    header('Content-Type: application/pdf');
    header('Content-Length: ' . strlen($bytes));
    header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . str_replace('"', '', $name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    header('Cache-Control: private, no-store');
    echo $bytes;
    exit;
}
