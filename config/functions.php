<?php
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function slugify($text) {
    $tr = ['ç','Ç','ğ','Ğ','ı','İ','ö','Ö','ş','Ş','ü','Ü'];
    $en = ['c','c','g','g','i','i','o','o','s','s','u','u'];
    $text = str_replace($tr, $en, $text);
    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-');
}

function search_fold(string $s): string {
    $s = mb_strtolower($s, 'UTF-8');
    $s = strtr($s, [
        'i̇' => 'i', 'ı' => 'i', 'ç' => 'c', 'ğ' => 'g', 'ö' => 'o', 'ş' => 's', 'ü' => 'u',
        'â' => 'a', 'á' => 'a', 'à' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ñ' => 'n', 'ý' => 'y', 'ÿ' => 'y',
        'œ' => 'oe', 'æ' => 'ae', 'ß' => 'ss',
    ]);
    $s = preg_replace('/[\x{0300}-\x{036f}]/u', '', $s);
    $s = str_replace(["'", '’', '‘', '`', '´', 'ʼ'], '', $s);
    $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
    return trim(preg_replace('/\s+/', ' ', $s));
}

function search_tokens(string $q): array {
    $aliases = [
        'ysl' => 'yves saint laurent', 'jpg' => 'jean paul gaultier', 'pdm' => 'parfums de marly',
        'mfk' => 'maison francis kurkdjian', 'lv' => 'louis vuitton', 'tf' => 'tom ford',
        'bayan' => 'kadin', 'women' => 'kadin', 'woman' => 'kadin', 'men' => 'erkek', 'man' => 'erkek',
        'edp' => 'eau de parfum', 'edt' => 'eau de toilette',
    ];
    $folded = search_fold(mb_substr($q, 0, 120, 'UTF-8'));
    if ($folded === '') {
        return [];
    }
    $out = [];
    foreach (explode(' ', $folded) as $w) {
        $parts = isset($aliases[$w]) ? explode(' ', $aliases[$w]) : [$w];
        foreach ($parts as $p) {
            if ($p !== '' && strlen($p) <= 40) {
                $out[$p] = true;
            }
        }
    }
    return array_slice(array_keys($out), 0, 8);
}

function search_has(string $haystack, string $token): bool {
    if ($haystack === '' || $token === '') {
        return false;
    }
    if (strlen($token) === 1) {
        return (bool)preg_match('/(^| )' . preg_quote($token, '/') . '( |$)/', $haystack);
    }
    return str_contains($haystack, $token);
}

function search_osa(string $a, string $b): int {
    $la = strlen($a);
    $lb = strlen($b);
    if ($la === 0) {
        return $lb;
    }
    if ($lb === 0) {
        return $la;
    }
    $d = [];
    for ($i = 0; $i <= $la; $i++) {
        $d[$i][0] = $i;
    }
    for ($j = 0; $j <= $lb; $j++) {
        $d[0][$j] = $j;
    }
    for ($i = 1; $i <= $la; $i++) {
        for ($j = 1; $j <= $lb; $j++) {
            $cost = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
            $d[$i][$j] = min($d[$i - 1][$j] + 1, $d[$i][$j - 1] + 1, $d[$i - 1][$j - 1] + $cost);
            if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                $d[$i][$j] = min($d[$i][$j], $d[$i - 2][$j - 2] + 1);
            }
        }
    }
    return $d[$la][$lb];
}

function search_fuzzy_has(string $haystack, string $token): bool {
    $len = strlen($token);
    if ($len < 4 || $haystack === '') {
        return false;
    }
    $max = $len <= 5 ? 1 : 2;
    foreach (explode(' ', $haystack) as $w) {
        $wl = strlen($w);
        if ($wl < 3) {
            continue;
        }
        if ($len < 6 && $w[0] !== $token[0]) {
            continue;
        }
        if (abs($wl - $len) <= $max && search_osa($token, $w) <= $max) {
            return true;
        }
        if ($wl > $len && search_osa($token, substr($w, 0, $len)) <= $max) {
            return true;
        }
    }
    return false;
}

function search_score(array $p, array $tokens, string $phrase, bool $fuzzy = false): ?float {
    $accNames = [];
    $acc = json_decode((string)($p['accords'] ?? ''), true);
    if (is_array($acc)) {
        foreach ($acc as $a) {
            $accNames[] = (string)($a['name'] ?? '');
        }
    }
    $brand = search_fold((string)($p['brand_name'] ?? ''));
    $name  = search_fold((string)($p['name'] ?? ''));
    $bn    = trim($brand . ' ' . $name);
    $cat   = search_fold(trim((string)($p['category_name'] ?? '') . ' ' . (string)($p['concentration'] ?? '')));
    $notes = search_fold(trim((string)($p['top_notes'] ?? '') . ' ' . (string)($p['middle_notes'] ?? '') . ' ' . (string)($p['base_notes'] ?? '') . ' ' . implode(' ', $accNames)));
    $slug  = search_fold((string)($p['slug'] ?? ''));
    $volume = search_fold((string)($p['volume'] ?? ''));
    $rest  = trim($volume . ' ' . str_replace(' ', '', $volume) . ' ' . search_fold((string)($p['description'] ?? '')));

    $compact = str_replace(' ', '', $phrase);
    $bnCompact = str_replace(' ', '', $bn);
    $score = 0.0;
    $allInName = true;
    foreach ($tokens as $t) {
        $best = 0;
        if (search_has($name, $t)) {
            $best = 40;
        } elseif (search_has($brand, $t)) {
            $best = 30;
        }
        if ($best === 0) {
            $allInName = false;
            if (search_has($notes, $t)) {
                $best = 15;
            } elseif (search_has($cat, $t)) {
                $best = 12;
            } elseif (search_has($slug, $t)) {
                $best = 5;
            } elseif (search_has($rest, $t)) {
                $best = 3;
            } elseif ($fuzzy && (search_fuzzy_has($name, $t) || search_fuzzy_has($brand, $t))) {
                $best = 18;
                $allInName = true;
            } elseif ($fuzzy && search_fuzzy_has($notes, $t)) {
                $best = 7;
            } elseif ($fuzzy && search_fuzzy_has($cat, $t)) {
                $best = 5;
            } else {
                if (strlen($compact) >= 4 && str_contains($bnCompact, $compact)) {
                    return 180 - mb_strlen($bn, 'UTF-8') * 0.05;
                }
                return null;
            }
        } elseif (preg_match('/(^| )' . preg_quote($t, '/') . '/', $bn)) {
            $best += 8;
        }
        $score += $best;
    }
    if ($allInName) {
        $score += 60;
    }
    if ($phrase !== '' && str_contains($bn, $phrase)) {
        $score += 120;
        if ($bn === $phrase || $name === $phrase) {
            $score += 60;
        }
    }
    return $score - mb_strlen($bn, 'UTF-8') * 0.05;
}

function search_rank(array $products, array $tokens, bool $sortByScore = true): array {
    $phrase = implode(' ', $tokens);
    $result = ['rows' => [], 'fuzzy' => false];
    foreach ([false, true] as $fuzzy) {
        $ranked = [];
        foreach ($products as $p) {
            $score = search_score($p, $tokens, $phrase, $fuzzy);
            if ($score !== null) {
                $ranked[] = ['score' => $score, 'row' => $p];
            }
        }
        if (!empty($ranked)) {
            if ($sortByScore) {
                usort($ranked, function (array $a, array $b): int {
                    return ($b['score'] <=> $a['score'])
                        ?: ((int)($b['row']['is_featured'] ?? 0) <=> (int)($a['row']['is_featured'] ?? 0))
                        ?: strcmp((string)($b['row']['created_at'] ?? ''), (string)($a['row']['created_at'] ?? ''));
                });
            }
            $result = ['rows' => array_column($ranked, 'row'), 'fuzzy' => $fuzzy];
            break;
        }
    }
    return $result;
}
function volume_ml($volume): int {
    return (int)preg_replace('/\D+/', '', (string)$volume);
}

function product_variants(PDO $db, int $productId): array {
    $stmt = $db->prepare("SELECT * FROM product_variants WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
    $stmt->execute([$productId]);
    $rows = $stmt->fetchAll();
    if (empty($rows)) {
        $p = $db->prepare("SELECT id, volume, price, stock FROM products WHERE id = ?");
        $p->execute([$productId]);
        $prod = $p->fetch();
        if ($prod) {
            $db->prepare("INSERT INTO product_variants (product_id, volume, price, stock, is_default, sort_order) VALUES (?, ?, ?, ?, 1, 1)")
               ->execute([$productId, $prod['volume'], $prod['price'], max(0, (int)$prod['stock'])]);
            return product_variants($db, $productId);
        }
    }
    return $rows;
}

function pick_default_variant(array $variants, bool $inStockOnly = false): ?array {
    $candidates = $inStockOnly ? array_values(array_filter($variants, fn($v) => (int)$v['stock'] > 0)) : $variants;
    if (empty($candidates)) {
        return null;
    }
    foreach ($candidates as $v) {
        if ((int)$v['is_default'] === 1) {
            return $v;
        }
    }
    return $candidates[0];
}

function sync_product_from_variants(PDO $db, int $productId): void {
    $variants = product_variants($db, $productId);
    if (empty($variants)) {
        return;
    }
    $total = 0;
    foreach ($variants as $v) {
        $total += max(0, (int)$v['stock']);
    }
    $def = null;
    foreach ($variants as $v) {
        if ((int)$v['is_default'] === 1) { $def = $v; break; }
    }
    $def = $def ?? $variants[0];
    if (array_key_exists('old_price', $def)) {
        $db->prepare("UPDATE products SET volume = ?, price = ?, old_price = ?, stock = ? WHERE id = ?")
           ->execute([$def['volume'], $def['price'], $def['old_price'], $total, $productId]);
        return;
    }
    $db->prepare("UPDATE products SET volume = ?, price = ?, stock = ? WHERE id = ?")
       ->execute([$def['volume'], $def['price'], $total, $productId]);
}

function cart_key(int $productId, int $variantId = 0): string {
    return $productId . ':' . $variantId;
}

function cart_parse_key($key): array {
    $s = (string)$key;
    if (str_contains($s, ':')) {
        [$p, $v] = explode(':', $s, 2);
        return [(int)$p, (int)$v];
    }
    return [(int)$s, 0];
}

function cart_user_id(): int {
    return (int)($_SESSION['user_id'] ?? 0);
}

function cart_db_fetch(PDO $db, int $userId): array {
    $stmt = $db->prepare("SELECT product_id, variant_id, quantity FROM cart_items WHERE user_id = ? ORDER BY id ASC");
    $stmt->execute([$userId]);
    $map = [];
    foreach ($stmt->fetchAll() as $r) {
        $k = cart_key((int)$r['product_id'], (int)$r['variant_id']);
        $map[$k] = ($map[$k] ?? 0) + (int)$r['quantity'];
    }
    return $map;
}

function cart_db_replace(PDO $db, int $userId, array $map): void {
    $own = !$db->inTransaction();
    if ($own) {
        $db->beginTransaction();
    }
    try {
        $keep = [];
        $up = $db->prepare("
            INSERT INTO cart_items (user_id, product_id, variant_id, quantity)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)
        ");
        foreach ($map as $key => $qty) {
            [$pid, $vid] = cart_parse_key($key);
            $qty = (int)$qty;
            if ($pid <= 0 || $vid <= 0 || $qty <= 0) {
                continue;
            }
            $up->execute([$userId, $pid, $vid, $qty]);
            $keep[] = cart_key($pid, $vid);
        }
        $cur = $db->prepare("SELECT id, product_id, variant_id FROM cart_items WHERE user_id = ?");
        $cur->execute([$userId]);
        $del = $db->prepare("DELETE FROM cart_items WHERE id = ?");
        foreach ($cur->fetchAll() as $r) {
            if (!in_array(cart_key((int)$r['product_id'], (int)$r['variant_id']), $keep, true)) {
                $del->execute([(int)$r['id']]);
            }
        }
        if ($own) {
            $db->commit();
        }
    } catch (Throwable $e) {
        if ($own && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

function cart_raw(PDO $db): array {
    $uid = cart_user_id();
    if ($uid > 0) {
        return cart_db_fetch($db, $uid);
    }
    $cart = $_SESSION['cart'] ?? [];
    return is_array($cart) ? $cart : [];
}

function cart_write(PDO $db, array $map): void {
    $uid = cart_user_id();
    if ($uid > 0) {
        if (cart_db_fetch($db, $uid) !== $map) {
            cart_db_replace($db, $uid, $map);
        }
        return;
    }
    $_SESSION['cart'] = $map;
}

function cart_clear(PDO $db): void {
    $uid = cart_user_id();
    if ($uid > 0) {
        $db->prepare("DELETE FROM cart_items WHERE user_id = ?")->execute([$uid]);
    }
    $_SESSION['cart'] = [];
}

function cart_count(PDO $db): int {
    $uid = cart_user_id();
    if ($uid > 0) {
        try {
            $stmt = $db->prepare("SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE user_id = ?");
            $stmt->execute([$uid]);
            return (int)$stmt->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }
    $cart = $_SESSION['cart'] ?? [];
    return is_array($cart) ? (int)array_sum($cart) : 0;
}

function cart_build(PDO $db, array $cart): array {
    $norm = [];
    foreach ($cart as $key => $qty) {
        [$pid, $vid] = cart_parse_key($key);
        $qty = (int)$qty;
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }
        if ($vid <= 0) {
            $def = pick_default_variant(product_variants($db, $pid), true);
            if (!$def) {
                continue;
            }
            $vid = (int)$def['id'];
        }
        $k = cart_key($pid, $vid);
        $norm[$k] = ($norm[$k] ?? 0) + $qty;
    }

    if (empty($norm)) {
        return ['items' => [], 'clean' => []];
    }

    $vids = [];
    foreach (array_keys($norm) as $k) {
        $vids[] = cart_parse_key($k)[1];
    }
    $ph = implode(',', array_fill(0, count($vids), '?'));
    $stmt = $db->prepare("
        SELECT v.id AS variant_id, v.product_id, v.volume AS variant_volume, v.price AS variant_price, v.old_price AS variant_old_price, v.stock AS variant_stock,
               p.name, p.slug, p.concentration, p.image, b.name AS brand_name
        FROM product_variants v
        INNER JOIN products p ON p.id = v.product_id
        INNER JOIN brands b ON b.id = p.brand_id
        WHERE v.id IN ($ph)
    ");
    $stmt->execute($vids);
    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $rows[(int)$r['variant_id']] = $r;
    }

    $items = [];
    $clean = [];
    foreach ($norm as $k => $qty) {
        [$pid, $vid] = cart_parse_key($k);
        $r = $rows[$vid] ?? null;
        if (!$r || (int)$r['product_id'] !== $pid || (int)$r['variant_stock'] <= 0) {
            continue;
        }
        $qty = min($qty, (int)$r['variant_stock']);
        $price = (float)$r['variant_price'];
        $clean[$k] = $qty;
        $items[] = [
            'key'           => $k,
            'id'            => $pid,
            'variant_id'    => $vid,
            'name'          => $r['name'],
            'slug'          => $r['slug'],
            'concentration' => $r['concentration'],
            'image'         => $r['image'],
            'brand_name'    => $r['brand_name'],
            'volume'        => $r['variant_volume'],
            'price'         => $price,
            'old_price'     => $r['variant_old_price'] !== null ? (float)$r['variant_old_price'] : null,
            'stock'         => (int)$r['variant_stock'],
            'qty'           => $qty,
            'line_total'    => $price * $qty,
        ];
    }
    return ['items' => $items, 'clean' => $clean];
}

function cart_items(PDO $db): array {
    $built = cart_build($db, cart_raw($db));
    cart_write($db, $built['clean']);
    return $built['items'];
}

function cart_merge_session(PDO $db, int $userId): void {
    $session = $_SESSION['cart'] ?? [];
    if (!is_array($session) || empty($session) || $userId <= 0) {
        $_SESSION['cart'] = [];
        return;
    }
    $guest = cart_build($db, $session);
    try {
        $db->beginTransaction();
        $sel = $db->prepare("SELECT quantity FROM cart_items WHERE user_id = ? AND product_id = ? AND variant_id = ? FOR UPDATE");
        $up  = $db->prepare("
            INSERT INTO cart_items (user_id, product_id, variant_id, quantity)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)
        ");
        foreach ($guest['items'] as $it) {
            $sel->execute([$userId, $it['id'], $it['variant_id']]);
            $existing = (int)$sel->fetchColumn();
            $qty = min($existing + (int)$it['qty'], (int)$it['stock']);
            $up->execute([$userId, $it['id'], $it['variant_id'], $qty]);
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('VARENSA sepet birlestirme hatasi: ' . $e->getMessage());
        return;
    }
    $_SESSION['cart'] = [];
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_query(): string {
    return 'csrf_token=' . urlencode(csrf_token());
}

function csrf_request_valid(): bool {
    $sent = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $real = $_SESSION['csrf_token'] ?? '';
    return is_string($sent) && is_string($real) && $real !== '' && hash_equals($real, $sent);
}

function csrf_fail(): void {
    http_response_code(403);
    if (wants_json()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Oturum Doğrulanamadı</title><meta name="robots" content="noindex, nofollow">'
       . '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#111318;color:#F7F7F9;font-family:system-ui,sans-serif;padding:20px}'
       . '.b{max-width:420px;text-align:center;border:1px solid rgba(255,255,255,0.11);background:#191C24;padding:36px 28px;border-radius:10px}h1{font-size:20px;color:#E0B84C;margin:0 0 12px}'
       . 'p{color:#B8BFC9;line-height:1.6;margin:0 0 22px}a{display:inline-block;background:#E0B84C;color:#111318;padding:12px 22px;text-decoration:none;font-size:12px;letter-spacing:2px;text-transform:uppercase}</style></head>'
       . '<body><div class="b"><h1>Güvenlik doğrulaması başarısız</h1><p>Oturumunuzun süresi dolmuş veya istek doğrulanamamış olabilir. Lütfen sayfayı yenileyip işlemi tekrar deneyin.</p>'
       . '<a href="javascript:history.back()">Geri Dön</a></div></body></html>';
    exit;
}

function csrf_require_get(): void {
    if (!csrf_request_valid()) {
        csrf_fail();
    }
}

function csrf_inject_forms(string $html): string {
    if (stripos($html, '<form') === false) {
        return $html;
    }
    $field = csrf_field();
    return preg_replace_callback(
        '/<form\b[^>]*\bmethod\s*=\s*["\']?post["\']?[^>]*>(?!\s*<input type="hidden" name="csrf_token")/i',
        static fn(array $m): string => $m[0] . $field,
        $html
    ) ?? $html;
}

function client_ip(): string {
    return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function throttle_file(string $bucket): string {
    $dir = dirname(__DIR__) . '/storage/throttle';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir . '/' . sha1($bucket . '|' . client_ip()) . '.json';
}

function throttle_blocked(string $bucket, int $max = 5, int $window = 900): bool {
    $file = throttle_file($bucket);
    if (!is_file($file)) {
        return false;
    }
    $data = json_decode((string)@file_get_contents($file), true);
    if (!is_array($data) || (time() - (int)($data['first'] ?? 0)) > $window) {
        @unlink($file);
        return false;
    }
    return (int)($data['count'] ?? 0) >= $max;
}

function throttle_hit(string $bucket, int $window = 900): void {
    $file = throttle_file($bucket);
    $data = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    if (!is_array($data) || (time() - (int)($data['first'] ?? 0)) > $window) {
        $data = ['count' => 0, 'first' => time()];
    }
    $data['count'] = (int)$data['count'] + 1;
    @file_put_contents($file, json_encode($data), LOCK_EX);
}

function throttle_clear(string $bucket): void {
    $file = throttle_file($bucket);
    if (is_file($file)) {
        @unlink($file);
    }
}

function upload_is_real_image(string $tmpPath): bool {
    if (!is_uploaded_file($tmpPath)) {
        return false;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
    return in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) && @getimagesize($tmpPath) !== false;
}

function password_policy_error(string $password): ?string {
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Şifre en az 8 karakter olmalı, en az bir harf ve bir rakam içermelidir.';
    }
    return null;
}

function safe_redirect_path($target, string $default = '/'): string {
    $target = trim((string)$target);
    // Kontrol karakterleri (sekme dahil) reddedilir: tarayıcılar URL'den sekmeyi silince "/\t/x" -> "//x" dış yönlendirmeye döner.
    if ($target === '' || $target[0] !== '/' || str_starts_with($target, '//') || str_contains($target, '\\') || preg_match('/[\x00-\x1F\x7F]/', $target)) {
        return $default;
    }
    return $target;
}

function getSettings($db) {
    $stmt = $db->query("SELECT setting_key, setting_value FROM settings");
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

function setting($key, $default = '') {
    global $settings;
    return $settings[$key] ?? $default;
}

function site_base_url(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = (string)($_SERVER['HTTP_HOST'] ?? 'varensa.com');
    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $host)) {
        $host = 'varensa.com';
    }
    return $scheme . '://' . $host;
}

function seo_clean(string $s): string {
    return trim((string)preg_replace('/\s+/u', ' ', strip_tags($s)));
}

function seo_ucfirst(string $s): string {
    return mb_strtoupper(mb_substr($s, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($s, 1, null, 'UTF-8');
}

function seo_cut(string $s, int $max): string {
    $s = seo_clean($s);
    if (mb_strlen($s, 'UTF-8') <= $max) {
        return $s;
    }
    $s = mb_substr($s, 0, $max - 1, 'UTF-8');
    $s = (string)preg_replace('/\s+\S*$/u', '', $s);
    return rtrim($s, " ,;:-.") . '…';
}

function seo_title(string $core, array $tails = [], string $brand = 'VARENSA'): string {
    $title = seo_clean($core) . ' | ' . $brand;
    $len   = mb_strlen($title, 'UTF-8');
    if ($len < 50) {
        foreach ($tails as $tail) {
            $cand = $title . ' ' . $tail;
            if (mb_strlen($cand, 'UTF-8') <= 60) {
                $title = $cand;
                if (mb_strlen($title, 'UTF-8') >= 50) {
                    break;
                }
            }
        }
    }
    if (mb_strlen($title, 'UTF-8') > 60) {
        $coreMax = 60 - mb_strlen(' | ' . $brand, 'UTF-8');
        $title   = seo_cut($core, $coreMax) . ' | ' . $brand;
    }
    return $title;
}

function seo_description(string $main, array $extras = [], int $min = 140, int $max = 160): string {
    $d = seo_clean($main);
    foreach ($extras as $x) {
        if (mb_strlen($d, 'UTF-8') >= $min) {
            break;
        }
        $cand = $d . ' ' . seo_clean($x);
        if (mb_strlen($cand, 'UTF-8') <= $max) {
            $d = $cand;
        }
    }
    return seo_cut($d, $max);
}

function product_img_alt(array $p, ?string $volume = null): string {
    $vol = $volume ?? (string)($p['volume'] ?? '');
    return trim(($p['brand_name'] ?? '') . ' ' . ($p['name'] ?? '') . ' ' . $vol) . ' Parfüm - VARENSA';
}

function schema_add(array $node): void {
    $GLOBALS['schema_nodes'][] = $node;
}

function schema_render(): string {
    $out = '';
    foreach ($GLOBALS['schema_nodes'] ?? [] as $node) {
        $json = json_encode(
            ['@context' => 'https://schema.org'] + $node,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        if ($json !== false) {
            $out .= '    <script type="application/ld+json">' . $json . "</script>\n";
        }
    }
    return $out;
}

function toast_flash(string $type, string $message, ?array $action = null): void {
    if ($message === '') {
        return;
    }
    $_SESSION['site_toasts'][] = [
        'type'    => in_array($type, ['success', 'warning', 'error'], true) ? $type : 'success',
        'message' => $message,
        'action'  => $action,
    ];
}

function toast_collect(): array {
    $toasts = [];
    foreach ((array)($_SESSION['site_toasts'] ?? []) as $t) {
        if (!empty($t['message'])) {
            $toasts[] = $t;
        }
    }
    unset($_SESSION['site_toasts']);

    $legacy = [
        'cart_success'  => 'success',
        'coupon_msg'    => 'success',
        'contact_msg'   => 'success',
        'review_msg'    => 'success',
        'cart_error'    => 'error',
        'coupon_err'    => 'error',
        'contact_err'   => 'error',
        'review_err'    => 'error',
    ];
    foreach ($legacy as $key => $type) {
        if (empty($_SESSION[$key]) || !is_string($_SESSION[$key])) {
            unset($_SESSION[$key]);
            continue;
        }
        $msg    = $_SESSION[$key];
        $action = null;
        if ($key === 'cart_success' && str_contains($msg, 'sepetinize eklendi')) {
            $action = ['label' => 'Sepete Git', 'href' => '/sepet'];
        }
        if ($type === 'error' && (str_contains($msg, 'sınır') || str_contains($msg, 'En fazla'))) {
            $type = 'warning';
        }
        $toasts[] = ['type' => $type, 'message' => $msg, 'action' => $action];
        unset($_SESSION[$key]);
    }
    return $toasts;
}


/* ==========================================================================
   Vitrin yardımcıları: eski fiyat, koku ailesi, mevsim, cinsiyet etiketi
   ========================================================================== */

// products ve product_variants tablolarına NULL alabilen old_price (üstü çizili eski fiyat) ekler.
function ensure_old_price_schema(PDO $db): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        foreach (['products', 'product_variants'] as $table) {
            if (!$db->query("SHOW COLUMNS FROM `$table` LIKE 'old_price'")->fetch()) {
                $db->exec("ALTER TABLE `$table` ADD COLUMN old_price DECIMAL(10,2) NULL DEFAULT NULL");
            }
        }
    } catch (Throwable $e) {
        error_log('VARENSA old_price şeması: ' . $e->getMessage());
    }
}
// Kargo: orders.shipping_amount sütunu ve varsayılan ayarlar (free_shipping_limit, shipping_fee).
function ensure_shipping_schema(PDO $db): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        if (!$db->query("SHOW COLUMNS FROM `orders` LIKE 'shipping_amount'")->fetch()) {
            $db->exec("ALTER TABLE `orders` ADD COLUMN shipping_amount DECIMAL(10,2) NOT NULL DEFAULT 0");
        }
        $db->exec("INSERT IGNORE INTO settings (setting_key, setting_value) VALUES ('free_shipping_limit', '5000'), ('shipping_fee', '150')");
    } catch (Throwable $e) {
        error_log('VARENSA kargo şeması: ' . $e->getMessage());
    }
}
if (isset($db) && $db instanceof PDO) {
    ensure_old_price_schema($db);
    ensure_shipping_schema($db);
}

// AJAX isteği veya Accept: application/json gönderen istemciler (web JS, mobil uygulama) JSON yanıt alır.
function wants_json(): bool {
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
        || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
}

function money_try($value): string {
    return number_format((float)$value, 2, ',', '.') . ' ₺';
}

// Eski fiyat güncel fiyattan yüksekse indirim yüzdesini döndürür, değilse null.
function price_discount($price, $oldPrice): ?int {
    $price = (float)$price;
    $old   = (float)$oldPrice;
    if ($price <= 0 || $old <= $price) {
        return null;
    }
    $pct = (int)round((1 - $price / $old) * 100);
    return $pct >= 1 ? $pct : null;
}

// Koku ailesi eşlemesi: ilk eşleşen anahtar kelime kazanır (uzun ifadeler önce).
// Dönüş: ailenin anahtarı (CSS: .scent-<anahtar>) ya da null.
// Anahtar kelime -> koku ailesi tablosu (ürün formundaki canlı akor önizlemesi de bunu kullanır).
function scent_keyword_map(): array {
    return [
        'ferah baharat' => 'freshspicy', 'zencefil' => 'freshspicy', 'biber' => 'freshspicy',
        'sıcak baharat' => 'spicy', 'sicak baharat' => 'spicy', 'baharat' => 'spicy', 'tarçın' => 'spicy', 'tarcin' => 'spicy', 'karanfil' => 'spicy', 'kakule' => 'spicy', 'muskat' => 'spicy',
        'balsam' => 'resin', 'reçine' => 'resin', 'recine' => 'resin', 'labdanum' => 'resin', 'benzoin' => 'resin',
        'vanilya' => 'vanilla', 'vanilla' => 'vanilla', 'tonka' => 'vanilla',
        'tatlı' => 'sweet', 'tatli' => 'sweet', 'gurme' => 'sweet', 'karamel' => 'sweet', 'praline' => 'sweet', 'şeker' => 'sweet', 'hindistan' => 'sweet',
        'kakao' => 'cocoa', 'çikolata' => 'cocoa', 'cikolata' => 'cocoa', 'kahve' => 'cocoa',
        'badem' => 'almond',
        'bal' => 'honey', 'honey' => 'honey',
        'ambergris' => 'amber', 'amber' => 'amber', 'kehribar' => 'amber',
        'lavanta' => 'lavender', 'lavender' => 'lavender',
        'aromatik' => 'aromatic', 'adaçayı' => 'aromatic', 'nane' => 'aromatic', 'biberiye' => 'aromatic', 'kekik' => 'aromatic', 'rezene' => 'aromatic',
        'tütün' => 'tobacco', 'tutun' => 'tobacco',
        'tütsü' => 'smoky', 'tutsu' => 'smoky', 'dumanlı' => 'smoky', 'dumanli' => 'smoky', 'buhur' => 'smoky',
        'oud' => 'oud', 'agarwood' => 'oud',
        'odun' => 'wood', 'sedir' => 'wood', 'sandal' => 'wood', 'vetiver' => 'wood', 'gaiac' => 'wood', 'meşe' => 'wood',
        'narenciye' => 'citrus', 'bergamot' => 'citrus', 'limon' => 'citrus', 'portakal' => 'citrus', 'mandalina' => 'citrus', 'greyfurt' => 'citrus', 'turunç' => 'citrus', 'yuzu' => 'citrus',
        'yeşil' => 'green', 'yesil' => 'green', 'yaprak' => 'green', 'çimen' => 'green', 'çay' => 'green',
        'ferah' => 'fresh', 'temiz' => 'fresh', 'buz' => 'fresh', 'ozon' => 'fresh',
        'sucul' => 'aquatic', 'deniz' => 'aquatic', 'akuatik' => 'aquatic', 'tuz' => 'aquatic',
        'çiçek' => 'rose', 'cicek' => 'rose', 'gül' => 'rose', 'yasemin' => 'rose', 'iris' => 'rose', 'sümbül' => 'rose', 'zambak' => 'rose', 'orkide' => 'rose', 'manolya' => 'rose', 'ihlamur' => 'rose', 'tuberoz' => 'rose', 'frezya' => 'rose', 'menekşe' => 'rose',
        'pudra' => 'powdery',
        'misk' => 'musk', 'musk' => 'musk',
        'deri' => 'leather', 'süet' => 'leather',
        'meyve' => 'fruity', 'elma' => 'fruity', 'armut' => 'fruity', 'kiraz' => 'fruity', 'vişne' => 'fruity', 'şeftali' => 'fruity', 'ananas' => 'fruity', 'ahududu' => 'fruity', 'böğürtlen' => 'fruity', 'frenk üzümü' => 'fruity', 'erik' => 'fruity', 'incir' => 'fruity', 'çilek' => 'fruity', 'kayısı' => 'fruity',
        'paçuli' => 'patchouli', 'paculi' => 'patchouli', 'patchouli' => 'patchouli', 'yosun' => 'patchouli',
        'safran' => 'saffron', 'saffron' => 'saffron',
    ];
}

function scent_family(string $name): ?string {
    static $map = null;
    $map ??= scent_keyword_map();
    $lower = mb_strtolower(trim($name), 'UTF-8');
    if ($lower === '') {
        return null;
    }
    foreach ($map as $keyword => $family) {
        if (preg_match('/(^|[^\p{L}])' . preg_quote($keyword, '/') . '/u', $lower)) {
            return $family;
        }
    }
    return null;
}

// CSS sınıfı: eşleşme yoksa $fallback true ise nötr "default" ailesi.
function scent_css(string $name, bool $fallback = false): string {
    $family = scent_family($name);
    return $family !== null ? 'scent-' . $family : ($fallback ? 'scent-default' : '');
}

// Ürünün akor JSON'unu seviyeye göre sıralı dizi olarak döndürür.
function product_accords(array $product): array {
    $list = json_decode((string)($product['accords'] ?? '[]'), true);
    if (!is_array($list)) {
        return [];
    }
    $list = array_values(array_filter($list, fn($a) => is_array($a) && trim((string)($a['name'] ?? '')) !== ''));
    usort($list, fn($a, $b) => ((int)($b['level'] ?? 0)) <=> ((int)($a['level'] ?? 0)));
    return $list;
}

// Kategori adından cinsiyet etiketi (Erkek / Kadın / Unisex); eşleşmezse null.
function gender_tag(?string $categoryName): ?array {
    $n = mb_strtolower((string)$categoryName, 'UTF-8');
    if (str_contains($n, 'unisex')) {
        return ['label' => 'Unisex', 'tone' => 'plum'];
    }
    if (str_contains($n, 'erkek')) {
        return ['label' => 'Erkek', 'tone' => 'midnight'];
    }
    if (str_contains($n, 'kadın') || str_contains($n, 'kadin')) {
        return ['label' => 'Kadın', 'tone' => 'bordo'];
    }
    return null;
}

// Akorlardan mevsim önerisi (yalnızca ürün detayında gösterilir). En fazla iki mevsim döndürür.
function season_hint(array $accords): array {
    // [kış, sonbahar, ilkbahar, yaz] ağırlıkları
    $warm  = [2, 1.5, 0, 0];
    $table = [
        'oud' => $warm, 'cocoa' => $warm, 'tobacco' => $warm, 'leather' => $warm, 'smoky' => $warm, 'resin' => $warm,
        'amber' => $warm, 'honey' => $warm, 'spicy' => $warm, 'saffron' => $warm, 'vanilla' => $warm, 'sweet' => $warm, 'almond' => $warm,
        'wood' => [1, 2, 0.5, 0], 'patchouli' => [1, 2, 0.5, 0],
        'rose' => [0, 0.5, 2, 1], 'powdery' => [0, 0.5, 2, 1], 'musk' => [0.5, 1, 2, 1], 'lavender' => [0, 0.5, 2, 1.5],
        'fruity' => [0, 0.5, 1.5, 1.5],
        'citrus' => [0, 0, 1.5, 2], 'aquatic' => [0, 0, 1, 2], 'fresh' => [0, 0, 1.5, 2],
        'green' => [0, 0, 2, 1.5], 'freshspicy' => [0, 1, 1, 1.5], 'aromatic' => [0, 0.5, 1.5, 2],
    ];
    $labels = ['Kış', 'Sonbahar', 'İlkbahar', 'Yaz'];
    $score  = [0.0, 0.0, 0.0, 0.0];
    foreach ($accords as $a) {
        $family = scent_family((string)($a['name'] ?? ''));
        if ($family === null || !isset($table[$family])) {
            continue;
        }
        $w = max(0, min(100, (int)($a['level'] ?? 0))) / 100;
        foreach ($table[$family] as $i => $weight) {
            $score[$i] += $weight * $w;
        }
    }
    arsort($score);
    $top = reset($score);
    if ($top <= 0) {
        return [];
    }
    $out = [];
    foreach ($score as $i => $v) {
        if (count($out) < 2 && $v >= $top * 0.7) {
            $out[] = $labels[$i];
        }
    }
    return $out;
}

// Giriş yapmış üyenin favori ürün kimlikleri (istek başına bir sorgu).
function user_favorite_ids(PDO $db): array {
    static $ids = null;
    if ($ids !== null) {
        return $ids;
    }
    $ids = [];
    if (isset($_SESSION['user_id'])) {
        $stmt = $db->prepare("SELECT product_id FROM favorites WHERE user_id = ?");
        $stmt->execute([(int)$_SESSION['user_id']]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
    return $ids;
}

// Ücretsiz kargo eşiği (settings.free_shipping_limit). 0 = tüm siparişler ücretsiz kargo.
function free_shipping_limit(): float {
    return max(0.0, (float)setting('free_shipping_limit', '5000'));
}

// Eşiğin altındaki siparişlerde alınan standart kargo ücreti (settings.shipping_fee).
function shipping_flat_fee(): float {
    return max(0.0, (float)setting('shipping_fee', '150'));
}

// Kupon sonrası ürün tutarına göre kargo ücreti. Eşik 0 ise veya eşik aşıldıysa 0.
function shipping_fee_for(float $merchandiseTotal): float {
    $limit = free_shipping_limit();
    if ($limit <= 0 || $merchandiseTotal >= $limit || $merchandiseTotal <= 0) {
        return 0.0;
    }
    return round(shipping_flat_fee(), 2);
}
