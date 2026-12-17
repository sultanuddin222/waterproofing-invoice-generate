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
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    migrate($pdo);
    return $pdo;
}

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

    $count = (int) $pdo->query('SELECT COUNT(*) FROM letterheads')->fetchColumn();
    if ($count === 0 && !setting_raw($pdo, 'seeded')) {
        require __DIR__ . '/seed.php';
        seed_defaults($pdo);
        $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute(['seeded', '1']);
    }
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
    $totals = compute_totals($d['items'], (float) $d['discount'], (float) $d['tax_percent']);
    $fields = [
        'doc_type'       => $d['doc_type'],
        'letterhead_id'  => $d['letterhead_id'] ?: null,
        'service_id'     => $d['service_id'] ?: null,
        'client_name'    => $d['client_name'],
        'client_address' => $d['client_address'],
        'client_phone'   => $d['client_phone'],
        'doc_date'       => $d['doc_date'],
        'title'          => $d['title'],
        'rate_label'     => $d['rate_label'],
        'qty_label'      => $d['qty_label'],
        'items'          => json_encode(array_values($d['items']), JSON_UNESCAPED_UNICODE),
        'sections'       => json_encode(array_values($d['sections']), JSON_UNESCAPED_UNICODE),
        'discount'       => (float) $d['discount'],
        'tax_percent'    => (float) $d['tax_percent'],
        'total'          => $totals['total'],
        'total_note'     => $d['total_note'],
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
