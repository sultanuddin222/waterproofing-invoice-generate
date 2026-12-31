<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo) {
        return $pdo;
    }
    if ($CONFIG['db_driver'] === 'mysql') {
        $dsn = 'mysql:host=' . $CONFIG['mysql_host'] . ';dbname=' . $CONFIG['mysql_name'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $CONFIG['mysql_user'], $CONFIG['mysql_pass']);
    } else {
        $dir = dirname($CONFIG['sqlite_path']);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $pdo = new PDO('sqlite:' . $CONFIG['sqlite_path']);
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    // Check and upgrade the tables only when the app's schema version changed, not on every page.
    $ver = null;
    try {
        $ver = $pdo->query("SELECT v FROM settings WHERE k = 'schema_version'")->fetchColumn();
    } catch (PDOException $e) {
        $ver = false;
    }
    if ((string) $ver !== SCHEMA_VERSION) {
        if (!is_mysql()) {
            $pdo->exec('PRAGMA journal_mode = WAL');
        }
        migrate($pdo);
        $pdo->prepare('DELETE FROM settings WHERE k = ?')->execute(['schema_version']);
        $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute(['schema_version', SCHEMA_VERSION]);
    }
    return $pdo;
}

/** Bump this whenever migrate() learns something new. */
const SCHEMA_VERSION = '3';

function is_mysql(): bool
{
    global $CONFIG;
    return $CONFIG['db_driver'] === 'mysql';
}

function migrate(PDO $pdo): void
{
    $id = is_mysql() ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $text = is_mysql() ? 'MEDIUMTEXT' : 'TEXT';
    $str = is_mysql() ? 'VARCHAR(255)' : 'TEXT';
    $engine = is_mysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        k VARCHAR(100) PRIMARY KEY,
        v $text
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS letterheads (
        id $id,
        name $str NOT NULL,
        company_name $str,
        signer_name $str,
        signer_title $str,
        phone $str,
        bg_image $str,
        signature_image $str,
        paper VARCHAR(10) DEFAULT 'a4',
        margin_top REAL DEFAULT 45,
        margin_bottom REAL DEFAULT 35,
        margin_left REAL DEFAULT 18,
        margin_right REAL DEFAULT 18,
        accent_color VARCHAR(20) DEFAULT '#1f6fbf',
        title_underline INTEGER DEFAULT 0,
        show_signature INTEGER DEFAULT 1,
        bank_details $text,
        active INTEGER DEFAULT 1,
        sort_order INTEGER DEFAULT 0,
        created_at $str
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS services (
        id $id,
        name $str NOT NULL,
        title $str,
        item_description $str,
        rate_label $str,
        qty_label $str,
        default_rate REAL DEFAULT 0,
        sections $text,
        active INTEGER DEFAULT 1,
        sort_order INTEGER DEFAULT 0,
        created_at $str
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS documents (
        id $id,
        doc_no $str,
        doc_type VARCHAR(30) DEFAULT 'Quotation',
        letterhead_id INTEGER,
        service_id INTEGER,
        client_name $str,
        client_address $text,
        client_phone $str,
        doc_date VARCHAR(20),
        title $str,
        rate_label $str,
        qty_label $str,
        items $text,
        sections $text,
        discount REAL DEFAULT 0,
        tax_percent REAL DEFAULT 0,
        total REAL DEFAULT 0,
        total_note $str,
        show_words INTEGER DEFAULT 0,
        status VARCHAR(20) DEFAULT 'draft',
        share_token VARCHAR(64),
        parent_id INTEGER,
        created_at $str,
        updated_at $str,
        deleted_at $str
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS clients (
        id $id,
        letterhead_id INTEGER,
        name $str,
        phone $str,
        address $text,
        notes $text,
        created_at $str,
        updated_at $str
    )$engine");

    if (!column_exists($pdo, 'documents', 'client_id')) {
        $pdo->exec('ALTER TABLE documents ADD COLUMN client_id INTEGER');
    }
    // Table type: full (rate x qty = amount), rates (rates only) or lump (amount only); total row on/off.
    foreach (['documents', 'services'] as $t) {
        if (!column_exists($pdo, $t, 'table_mode')) {
            $pdo->exec("ALTER TABLE $t ADD COLUMN table_mode VARCHAR(10) DEFAULT 'full'");
        }
        if (!column_exists($pdo, $t, 'desc_label')) {
            $pdo->exec("ALTER TABLE $t ADD COLUMN desc_label VARCHAR(100)");
        }
        if (!column_exists($pdo, $t, 'show_total')) {
            $pdo->exec("ALTER TABLE $t ADD COLUMN show_total INTEGER DEFAULT 1");
        }
    }

    $count = (int) $pdo->query('SELECT COUNT(*) FROM letterheads')->fetchColumn();
    if ($count === 0 && !setting_raw($pdo, 'seeded')) {
        require __DIR__ . '/seed.php';
        seed_defaults($pdo);
        $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute(['seeded', '1']);
    }

    // One-time: add the rate-list and price-list templates.
    if (!setting_raw($pdo, 'services_v2')) {
        $now = date('Y-m-d H:i:s');
        $max = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM services')->fetchColumn();
        $ins = $pdo->prepare('INSERT INTO services (name, title, item_description, rate_label, qty_label, default_rate, sections, table_mode, show_total, sort_order, active, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,1,?)');
        $ins->execute(['Rates only (no area / total)', 'Quotation for Waterproofing Rates', 'Roof Waterproofing (Chemical)', 'Rate per sq ft', '', 0,
            json_encode([['heading' => 'Note', 'style' => 'bullets', 'body' => "Rates are per square foot, including material and labour.\nFinal amount will be calculated after measurement of the area.\nRates are without tax."]], JSON_UNESCAPED_UNICODE),
            'rates', 0, $max + 1, $now]);
        $ins->execute(['Product Price List', 'Waterproofing Materials – Price Schedule', '', 'Unit Rate (PKR)', 'Quantity', 0,
            json_encode([['heading' => 'Note', 'style' => 'bullets', 'body' => "Prices are without tax.\nDelivery charges will be extra, if applicable."]], JSON_UNESCAPED_UNICODE),
            'full', 0, $max + 2, $now]);
        $pdo->prepare("UPDATE services SET desc_label = 'Product Description' WHERE name = 'Product Price List' AND (desc_label IS NULL OR desc_label = '')")->execute();
        $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute(['services_v2', '1']);
    }

    // One-time: turn the clients of documents made before the Customers feature into saved customers.
    if (!setting_raw($pdo, 'clients_backfilled')) {
        $rows = $pdo->query('SELECT id, letterhead_id, client_name, client_phone, client_address FROM documents WHERE client_id IS NULL ORDER BY id')->fetchAll();
        foreach ($rows as $r) {
            $cid = upsert_client($pdo, (int) $r['letterhead_id'], (string) $r['client_name'], (string) $r['client_phone'], (string) $r['client_address']);
            if ($cid) {
                $pdo->prepare('UPDATE documents SET client_id = ? WHERE id = ?')->execute([$cid, $r['id']]);
            }
        }
        $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute(['clients_backfilled', '1']);
    }
}

function column_exists(PDO $pdo, string $table, string $col): bool
{
    if (is_mysql()) {
        $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $st->execute([$col]);
        return (bool) $st->fetch();
    }
    foreach ($pdo->query("PRAGMA table_info($table)")->fetchAll() as $c) {
        if (strcasecmp((string) $c['name'], $col) === 0) {
            return true;
        }
    }
    return false;
}

/* ---------- Clients (saved customers, one list per letterhead) ---------- */

function phone_key(string $phone): string
{
    $p = preg_replace('/\D+/', '', $phone) ?? '';
    return strlen($p) >= 10 ? substr($p, -10) : $p;
}

/**
 * Find the matching saved customer under this letterhead, or create one.
 * Matches by client id, then phone number, then name. Empty fields of an existing
 * customer are filled in; filled fields are updated with what was typed.
 * Returns the client id, or 0 when name, phone and address are all empty.
 */
function upsert_client(PDO $pdo, int $letterheadId, string $name, string $phone, string $address, int $clientId = 0): int
{
    $name = trim($name);
    $phone = trim($phone);
    $address = trim(str_replace("\r", '', $address));
    if ($name === '' && $phone === '' && $address === '') {
        return 0;
    }
    $lh = $letterheadId ?: null;
    $match = null;
    if ($clientId) {
        $st = $pdo->prepare('SELECT * FROM clients WHERE id = ?');
        $st->execute([$clientId]);
        $match = $st->fetch() ?: null;
        if ($match && (int) $match['letterhead_id'] !== (int) $letterheadId) {
            $match = null; // picked under another company: keep that company's list separate
        }
    }
    if (!$match) {
        $st = $pdo->prepare('SELECT * FROM clients WHERE ' . ($lh ? 'letterhead_id = ?' : 'letterhead_id IS NULL') . ' ORDER BY id');
        $st->execute($lh ? [$lh] : []);
        $all = $st->fetchAll();
        $pk = phone_key($phone);
        $nk = mb_strtolower($name);
        foreach ($all as $c) {
            if ($pk !== '' && phone_key((string) $c['phone']) === $pk) {
                $match = $c;
                break;
            }
        }
        if (!$match && $nk !== '') {
            foreach ($all as $c) {
                if (mb_strtolower(trim((string) $c['name'])) === $nk
                    && ($pk === '' || phone_key((string) $c['phone']) === '')) {
                    $match = $c;
                    break;
                }
            }
        }
        if (!$match && $nk === '' && $pk === '') {
            foreach ($all as $c) {
                if (trim((string) $c['name']) === '' && trim((string) $c['phone']) === '' && mb_strtolower(trim((string) $c['address'])) === mb_strtolower($address)) {
                    $match = $c;
                    break;
                }
            }
        }
    }
    $now = date('Y-m-d H:i:s');
    if ($match) {
        $pdo->prepare('UPDATE clients SET name = ?, phone = ?, address = ?, updated_at = ? WHERE id = ?')->execute([
            $name !== '' ? $name : $match['name'],
            $phone !== '' ? $phone : $match['phone'],
            $address !== '' ? $address : $match['address'],
            $now,
            $match['id'],
        ]);
        return (int) $match['id'];
    }
    $pdo->prepare('INSERT INTO clients (letterhead_id, name, phone, address, notes, created_at, updated_at) VALUES (?,?,?,?,?,?,?)')
        ->execute([$lh, $name, $phone, $address, '', $now, $now]);
    return (int) $pdo->lastInsertId();
}

function client(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM clients WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Saved customers grouped by letterhead id, for the editor's customer picker. */
function clients_by_letterhead(): array
{
    $out = [];
    foreach (db()->query('SELECT id, letterhead_id, name, phone, address FROM clients ORDER BY updated_at DESC, id DESC')->fetchAll() as $c) {
        $out[(int) $c['letterhead_id']][] = ['id' => (int) $c['id'], 'name' => (string) $c['name'], 'phone' => (string) $c['phone'], 'address' => (string) $c['address']];
    }
    return $out;
}

function client_label(array $c): string
{
    $name = trim((string) ($c['name'] ?? $c['client_name'] ?? ''));
    if ($name !== '') {
        return $name;
    }
    $phone = trim((string) ($c['phone'] ?? $c['client_phone'] ?? ''));
    if ($phone !== '') {
        return $phone;
    }
    $addr = trim((string) ($c['address'] ?? $c['client_address'] ?? ''));
    return $addr !== '' ? strtok($addr, "\n") : '(no details)';
}

function setting_raw(PDO $pdo, string $key): ?string
{
    $st = $pdo->prepare('SELECT v FROM settings WHERE k = ?');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false ? null : (string) $v;
}

function setting(string $key, ?string $default = null): ?string
{
    $v = setting_raw(db(), $key);
    return $v ?? $default;
}

function set_setting(string $key, string $value): void
{
    $pdo = db();
    $pdo->prepare('DELETE FROM settings WHERE k = ?')->execute([$key]);
    $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute([$key, $value]);
}

/* ---------- Letterheads ---------- */

function letterheads(bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM letterheads' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort_order, name';
    return db()->query($sql)->fetchAll();
}

function letterhead(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM letterheads WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/* ---------- Services ---------- */

function services(bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM services' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort_order, name';
    $rows = db()->query($sql)->fetchAll();
    foreach ($rows as &$r) {
        $r['sections'] = json_decode($r['sections'] ?: '[]', true) ?: [];
    }
    return $rows;
}

function service(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM services WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) {
        return null;
    }
    $r['sections'] = json_decode($r['sections'] ?: '[]', true) ?: [];
    return $r;
}

/* ---------- Documents ---------- */

function document(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM documents WHERE id = ? AND deleted_at IS NULL');
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ? hydrate_document($r) : null;
}

/** Items used in recent documents with their latest rate and unit, for the editor's suggestions. */
function known_items(int $limit = 300): array
{
    $out = [];
    $rows = db()->query('SELECT items FROM documents WHERE deleted_at IS NULL ORDER BY id DESC LIMIT 500')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($rows as $json) {
        foreach (json_decode($json ?: '[]', true) ?: [] as $it) {
            $desc = trim((string) ($it['desc'] ?? ''));
            if ($desc === '') {
                continue;
            }
            $key = mb_strtolower((string) preg_replace('/\s+/u', ' ', $desc));
            if (!isset($out[$key])) {
                if (count($out) >= $limit) {
                    continue;
                }
                $out[$key] = ['desc' => $desc, 'rate' => '', 'unit' => ''];
            }
            // Newest first: take the rate and unit from the same line, so they always belong together.
            if ($out[$key]['rate'] === '' && $out[$key]['unit'] === '') {
                $out[$key]['rate'] = num_plain($it['rate'] ?? '');
                $out[$key]['unit'] = (string) ($it['unit'] ?? '');
            }
        }
    }
    return array_values($out);
}

function document_by_token(string $token): ?array
{
    if (strlen($token) < 20) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM documents WHERE share_token = ? AND deleted_at IS NULL');
    $st->execute([$token]);
    $r = $st->fetch();
    return $r ? hydrate_document($r) : null;
}

function hydrate_document(array $r): array
{
    $r['items'] = json_decode($r['items'] ?: '[]', true) ?: [];
    $r['sections'] = json_decode($r['sections'] ?: '[]', true) ?: [];
    return $r;
}

function next_doc_no(string $type): string
{
    $prefixes = ['Quotation' => 'Q', 'Bill' => 'B', 'Invoice' => 'INV'];
    $prefix = $prefixes[$type] ?? 'D';
    $year = date('Y');
    $st = db()->prepare('SELECT doc_no FROM documents WHERE doc_no LIKE ? ORDER BY id DESC');
    $st->execute(["$prefix-$year-%"]);
    $max = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $no) {
        $n = (int) substr((string) $no, strrpos((string) $no, '-') + 1);
        $max = max($max, $n);
    }
    return sprintf('%s-%s-%03d', $prefix, $year, $max + 1);
}

function compute_totals(array $items, float $discount, float $taxPercent): array
{
    $subtotal = 0.0;
    foreach ($items as $it) {
        $subtotal += (float) ($it['amount'] ?? 0);
    }
    $afterDiscount = max(0, $subtotal - $discount);
    $tax = round($afterDiscount * $taxPercent / 100, 2);
    return [
        'subtotal' => $subtotal,
        'discount' => $discount,
        'tax'      => $tax,
        'total'    => $afterDiscount + $tax,
    ];
}

function save_document(array $d, ?int $id = null): int
{
    $pdo = db();
    $totals = compute_totals(($d['table_mode'] ?? 'full') === 'rates' ? [] : $d['items'], (float) $d['discount'], (float) $d['tax_percent']);
    $clientId = upsert_client($pdo, (int) ($d['letterhead_id'] ?? 0), (string) $d['client_name'], (string) $d['client_phone'], (string) $d['client_address'], (int) ($d['client_id'] ?? 0));
    $fields = [
        'doc_type'       => $d['doc_type'],
        'letterhead_id'  => $d['letterhead_id'] ?: null,
        'service_id'     => $d['service_id'] ?: null,
        'client_id'      => $clientId ?: null,
        'client_name'    => $d['client_name'],
        'client_address' => $d['client_address'],
        'client_phone'   => $d['client_phone'],
        'doc_date'       => $d['doc_date'],
        'title'          => $d['title'],
        'rate_label'     => $d['rate_label'],
        'desc_label'     => $d['desc_label'] ?? '',
        'qty_label'      => $d['qty_label'],
        'items'          => json_encode(array_values($d['items']), JSON_UNESCAPED_UNICODE),
        'sections'       => json_encode(array_values($d['sections']), JSON_UNESCAPED_UNICODE),
        'discount'       => (float) $d['discount'],
        'tax_percent'    => (float) $d['tax_percent'],
        'total'          => $totals['total'],
        'total_note'     => $d['total_note'],
        'table_mode'     => in_array($d['table_mode'] ?? '', ['full', 'rates', 'lump'], true) ? $d['table_mode'] : 'full',
        'show_total'     => !isset($d['show_total']) || !empty($d['show_total']) ? 1 : 0,
        'show_words'     => !empty($d['show_words']) ? 1 : 0,
        'status'         => $d['status'] ?: 'draft',
        'updated_at'     => date('Y-m-d H:i:s'),
    ];
    if ($id) {
        $set = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($fields)));
        $st = $pdo->prepare("UPDATE documents SET $set WHERE id = ?");
        $st->execute([...array_values($fields), $id]);
        return $id;
    }
    $fields['doc_no'] = !empty($d['doc_no']) ? $d['doc_no'] : next_doc_no($d['doc_type']);
    $fields['share_token'] = bin2hex(random_bytes(16));
    $fields['parent_id'] = $d['parent_id'] ?? null;
    $fields['created_at'] = date('Y-m-d H:i:s');
    $cols = implode(', ', array_keys($fields));
    $qs = implode(', ', array_fill(0, count($fields), '?'));
    $pdo->prepare("INSERT INTO documents ($cols) VALUES ($qs)")->execute(array_values($fields));
    return (int) $pdo->lastInsertId();
}

function duplicate_document(int $id, ?string $asType = null): int
{
    $doc = document($id);
    if (!$doc) {
        throw new RuntimeException('Not found');
    }
    $doc['parent_id'] = $id;
    if ($asType && $asType !== $doc['doc_type']) {
        $doc['title'] = preg_replace('/^(Quotation|Bill|Invoice)s?\b/i', $asType, (string) $doc['title']) ?? $doc['title'];
        $doc['doc_type'] = $asType;
    }
    $doc['status'] = 'draft';
    $doc['doc_date'] = date('Y-m-d');
    unset($doc['doc_no']);
    return save_document($doc);
}
