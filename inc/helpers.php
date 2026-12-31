<?php
declare(strict_types=1);

function h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_name(): string
{
    global $CONFIG;
    return setting('app_name') ?: $CONFIG['app_name'];
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(?string $msg = null, string $type = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">';
}

function check_csrf(): void
{
    $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Your session expired. Please go back, refresh the page and try again.');
    }
}

/* ---------- Auth ---------- */

function is_setup_done(): bool
{
    return (bool) setting('password_hash');
}

function is_logged_in(): bool
{
    return !empty($_SESSION['uid']);
}

function require_login(): void
{
    if (!is_setup_done()) {
        redirect('login.php?setup=1');
    }
    if (!is_logged_in()) {
        redirect('login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
    }
}

/* ---------- Formatting ---------- */

function money($n): string
{
    $n = (float) $n;
    $dec = abs($n - round($n)) > 0.004 ? 2 : 0;
    return number_format($n, $dec);
}

function num_plain($n): string
{
    if ($n === '' || $n === null) {
        return '';
    }
    $n = (float) $n;
    return abs($n - round($n)) > 0.0001 ? rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.') : (string) (int) round($n);
}

function fmt_date(?string $ymd, string $fmt = 'd-m-Y'): string
{
    if (!$ymd) {
        return '';
    }
    $t = strtotime($ymd);
    return $t ? date($fmt, $t) : $ymd;
}

function currency(): string
{
    return setting('currency', 'Rs') ?? 'Rs';
}

/** Amount in words using Pakistani lakh / crore grouping. */
function amount_in_words(float $amount): string
{
    $amount = (int) round($amount);
    if ($amount === 0) {
        return 'Zero Rupees Only';
    }
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $two = function (int $n) use ($ones, $tens): string {
        if ($n < 20) {
            return $ones[$n];
        }
        return trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
    };
    $parts = [];
    $crore = intdiv($amount, 10000000);
    $amount %= 10000000;
    $lakh = intdiv($amount, 100000);
    $amount %= 100000;
    $thousand = intdiv($amount, 1000);
    $amount %= 1000;
    $hundred = intdiv($amount, 100);
    $rest = $amount % 100;
    if ($crore) {
        $parts[] = ($crore >= 100 ? amount_in_words_plain($crore) : $two($crore)) . ' Crore';
    }
    if ($lakh) {
        $parts[] = $two($lakh) . ' Lakh';
    }
    if ($thousand) {
        $parts[] = $two($thousand) . ' Thousand';
    }
    if ($hundred) {
        $parts[] = $ones[$hundred] . ' Hundred';
    }
    if ($rest) {
        $parts[] = $two($rest);
    }
    return 'Rupees ' . implode(' ', $parts) . ' Only';
}

function amount_in_words_plain(int $n): string
{
    return preg_replace('/^Rupees | Only$/', '', amount_in_words((float) $n)) ?? '';
}

/** Turn a Pakistani mobile number into WhatsApp's international format (92XXXXXXXXXX). */
function wa_phone(?string $phone): string
{
    $p = preg_replace('/\D+/', '', (string) $phone) ?? '';
    if ($p === '') {
        return '';
    }
    if (str_starts_with($p, '00')) {
        $p = substr($p, 2);
    }
    if (str_starts_with($p, '03') && strlen($p) === 11) {
        $p = '92' . substr($p, 1);
    } elseif (str_starts_with($p, '3') && strlen($p) === 10) {
        $p = '92' . $p;
    }
    return $p;
}

function base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

function share_url(array $doc): string
{
    return base_url() . '/s.php?t=' . urlencode((string) $doc['share_token']);
}

function pdf_filename(array $doc): string
{
    $name = trim(client_label($doc) . ' - ' . ($doc['doc_type'] ?? 'Quotation'));
    $name = preg_replace('/[^\w\s\-\.\(\)&]+/u', '', $name) ?: 'document';
    return $name . '.pdf';
}

function whatsapp_message(array $doc, ?array $lh, bool $withLink): string
{
    $tpl = setting('wa_template') ?: "Assalam o Alaikum {client},\nPlease find attached the {type} for {title}.\nTotal: {currency} {total}\n\nRegards,\n{signer}\n{company}";
    $hasTotal = ($doc['table_mode'] ?? 'full') !== 'rates' && (!isset($doc['show_total']) || (int) $doc['show_total'] === 1);
    if (!$hasTotal) {
        $tpl = implode("\n", array_filter(explode("\n", $tpl), fn ($l) => !str_contains($l, '{total}')));
    }
    $msg = strtr($tpl, [
        '{client}'   => trim((string) $doc['client_name']) !== '' ? (string) $doc['client_name'] : 'Sir',
        '{type}'     => strtolower((string) $doc['doc_type']),
        '{title}'    => preg_replace('/^(Quotation|Bill|Invoice)s?\s+(for|of)\s+/i', '', (string) $doc['title']),
        '{total}'    => money($doc['total'] ?? 0),
        '{currency}' => currency(),
        '{signer}'   => (string) ($lh['signer_name'] ?? ''),
        '{company}'  => (string) ($lh['company_name'] ?? ''),
        '{doc_no}'   => (string) $doc['doc_no'],
    ]);
    $msg = trim(preg_replace("/\n{3,}/", "\n\n", $msg) ?? $msg);
    if ($withLink) {
        $msg .= "\n\nPDF: " . share_url($doc);
    }
    return $msg;
}

/* ---------- Forms ---------- */

/** Read the sections editor (arrays of heading/style/body) from POST. */
function sections_from_post(): array
{
    $out = [];
    $heads = $_POST['sec_heading'] ?? [];
    $styles = $_POST['sec_style'] ?? [];
    $bodies = $_POST['sec_body'] ?? [];
    foreach ((array) $heads as $i => $head) {
        $body = trim(str_replace("\r", '', (string) ($bodies[$i] ?? '')));
        $head = trim((string) $head);
        if ($head === '' && $body === '') {
            continue;
        }
        $style = in_array($styles[$i] ?? '', ['bullets', 'numbered', 'text'], true) ? $styles[$i] : 'bullets';
        $out[] = ['heading' => $head, 'style' => $style, 'body' => $body];
    }
    return $out;
}

/** Units offered in the editor. Any other unit can be typed. */
function unit_choices(): array
{
    return ['drum', 'roll', 'coil', 'kit', 'bag', 'bucket', 'can', 'gallon', 'litre', 'kg', 'ft', 'running ft', 'sq ft', 'meter', 'sq meter', 'sheet', 'packet', 'box', 'piece', 'set'];
}

/** Tidy a typed unit: single spaces, no leading "/" or "per", and "rolls" stored as "roll". */
function clean_unit(string $unit): string
{
    $unit = trim((string) preg_replace('/\s+/u', ' ', $unit));
    $unit = mb_substr((string) preg_replace('~^(/|per\s)\s*~i', '', $unit), 0, 40);
    foreach (unit_choices() as $u) {
        if (strcasecmp($unit, $u) === 0 || strcasecmp($unit, unit_plural($u)) === 0) {
            return $u;
        }
    }
    return $unit;
}

/** "roll" becomes "rolls"; short forms such as ft, kg or pcs stay as they are. */
function unit_plural(string $unit): string
{
    if (preg_match('/(^|[^a-z])(ft|sft|rft|rmt|mm|cm|m|kg|kgs|g|gm|l|ltr|ml|no|nos|pcs|pc|each|feet|inch|dozen)$/i', $unit) || !preg_match('/[a-z]{3,}$/i', $unit)) {
        return $unit;
    }
    if (preg_match('/(x|ch|sh)$/i', $unit)) {
        return $unit . 'es';
    }
    return preg_match('/s$/i', $unit) ? $unit : $unit . 's';
}

/** Unit as printed after a quantity: "31 coils", "1 kit". A note in brackets stays with the rate only. */
function qty_unit(string $unit, float $qty): string
{
    $unit = trim((string) preg_replace('/\s*\([^)]*\)\s*$/u', '', $unit));
    return abs($qty) == 1.0 ? $unit : unit_plural($unit);
}

function items_from_post(): array
{
    $out = [];
    $desc = $_POST['item_desc'] ?? [];
    foreach ((array) $desc as $i => $d) {
        $d = trim(str_replace("\r", '', (string) $d));
        $qty = trim((string) ($_POST['item_qty'][$i] ?? ''));
        $rate = trim((string) ($_POST['item_rate'][$i] ?? ''));
        $amount = trim((string) ($_POST['item_amount'][$i] ?? ''));
        $unit = clean_unit((string) ($_POST['item_unit'][$i] ?? ''));
        $clean = fn ($v) => $v === '' ? '' : (float) str_replace([',', ' '], '', $v);
        $qty = $clean($qty);
        $rate = $clean($rate);
        $amount = $clean($amount);
        if ($d === '' && $qty === '' && $rate === '' && $amount === '') {
            continue;
        }
        if ($amount === '' && $qty !== '' && $rate !== '') {
            $amount = round($qty * $rate, 2);
        }
        $out[] = ['desc' => $d, 'qty' => $qty, 'unit' => $unit, 'rate' => $rate, 'amount' => $amount];
    }
    return $out;
}

/** Store an uploaded image in uploads/<sub>/ and return its relative path, or null. */
function save_upload(string $field, string $sub): ?string
{
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed (error ' . $f['error'] . '). The file may be too large for your hosting limit.');
    }
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'];
    if (!$info || !isset($types[$info[2]])) {
        throw new RuntimeException('Please upload a JPG or PNG image.');
    }
    $dir = APP_ROOT . '/uploads/' . $sub;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $name = date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.' . $types[$info[2]];
    $dest = $dir . '/' . $name;

    // Shrink very large letterheads so PDFs stay small and fast on shared hosting.
    if (function_exists('imagecreatefromstring') && $info[0] > 1400) {
        $src = imagecreatefromstring((string) file_get_contents($f['tmp_name']));
        if ($src) {
            $w = 1300;
            $hgt = (int) round($info[1] * $w / $info[0]);
            $dst = imagecreatetruecolor($w, $hgt);
            if ($types[$info[2]] === 'png') {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
            }
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $hgt, $info[0], $info[1]);
            $types[$info[2]] === 'png' ? imagepng($dst, $dest, 6) : imagejpeg($dst, $dest, 85);
            imagedestroy($src);
            imagedestroy($dst);
            return 'uploads/' . $sub . '/' . $name;
        }
    }
    if (!move_uploaded_file($f['tmp_name'], $dest)) {
        throw new RuntimeException('Could not save the uploaded file. Check that the uploads folder is writable.');
    }
    return 'uploads/' . $sub . '/' . $name;
}

/** Guess A4 vs Letter from an image's shape. */
function guess_paper(string $relPath): string
{
    $info = @getimagesize(APP_ROOT . '/' . $relPath);
    if (!$info) {
        return 'a4';
    }
    $ratio = $info[0] / max(1, $info[1]);
    return abs($ratio - 0.773) < abs($ratio - 0.707) ? 'letter' : 'a4';
}

function status_labels(): array
{
    return ['draft' => 'Draft', 'sent' => 'Sent', 'approved' => 'Approved', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];
}

function doc_types(): array
{
    return ['Quotation', 'Bill', 'Invoice'];
}

/** What to show as a document's amount in lists: the total, or a word when it has none. */
function doc_amount_label(array $doc): string
{
    if (($doc['table_mode'] ?? 'full') === 'rates') {
        return 'Rates only';
    }
    if (isset($doc['show_total']) && (int) $doc['show_total'] === 0) {
        return 'Price list';
    }
    return currency() . ' ' . money($doc['total'] ?? 0);
}

/**
 * Small preview of a letterhead's top part (about 30 KB instead of 100-150 KB),
 * made once with GD and kept in uploads/letterheads/thumbs/. Falls back to the full image.
 */
function lh_thumb(?string $rel): string
{
    $rel = (string) $rel;
    if ($rel === '' || !is_file(APP_ROOT . '/' . $rel)) {
        return $rel;
    }
    $thumbRel = 'uploads/letterheads/thumbs/' . pathinfo($rel, PATHINFO_FILENAME) . '-' . substr(md5($rel . filemtime(APP_ROOT . '/' . $rel)), 0, 8) . '.jpg';
    $thumb = APP_ROOT . '/' . $thumbRel;
    if (is_file($thumb)) {
        return $thumbRel;
    }
    if (!function_exists('imagecreatefromstring')) {
        return $rel;
    }
    $src = @imagecreatefromstring((string) file_get_contents(APP_ROOT . '/' . $rel));
    if (!$src) {
        return $rel;
    }
    $w = imagesx($src);
    $hgt = imagesy($src);
    $cropH = (int) round($hgt * 0.42);
    $tw = 420;
    $th = (int) round($cropH * $tw / $w);
    $dst = imagecreatetruecolor($tw, $th);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $cropH);
    if (!is_dir(dirname($thumb))) {
        @mkdir(dirname($thumb), 0755, true);
    }
    $ok = @imagejpeg($dst, $thumb, 78);
    imagedestroy($src);
    imagedestroy($dst);
    return $ok ? $thumbRel : $rel;
}

/** True when the page is shown inside the Android app (it adds "QuotationsApp" to its user agent). */
function in_app(): bool
{
    return str_contains($_SERVER['HTTP_USER_AGENT'] ?? '', 'QuotationsApp/');
}
