<?php
define('API_REQUEST', true);
require_once __DIR__ . '/../../config/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Max-Age: 86400');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function api_respond(bool $success, string $message, $data = null, int $status = 200): void {
    http_response_code($status);
    echo json_encode(
        ['success' => $success, 'message' => $message, 'data' => $data],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
    );
    exit;
}

function api_ok(string $message, $data = null, int $status = 200): void {
    api_respond(true, $message, $data, $status);
}

function api_error(string $message, int $status = 400, $data = null): void {
    api_respond(false, $message, $data, $status);
}

set_exception_handler(function (Throwable $e): void {
    error_log('VARENSA API hatasi: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo json_encode(['success' => false, 'message' => 'Sunucu hatası oluştu. Lütfen daha sonra tekrar deneyin.', 'data' => null], JSON_UNESCAPED_UNICODE);
});

function api_method(): string {
    return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
}

function api_require_method(array $allowed): void {
    if (!in_array(api_method(), $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed) . ', OPTIONS');
        api_error('Bu uç nokta için ' . api_method() . ' yöntemi desteklenmiyor.', 405);
    }
}

function api_input(): array {
    static $input = null;
    if ($input !== null) {
        return $input;
    }
    $input = $_POST;
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $input = $json + $input;
        } elseif (stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false) {
            api_error('Geçersiz JSON gövdesi.', 400);
        } elseif (api_method() !== 'POST') {
            parse_str($raw, $parsed);
            $input = $parsed + $input;
        }
    }
    return $input;
}

function api_param(string $key, $default = null) {
    $in = api_input();
    return $in[$key] ?? $_GET[$key] ?? $default;
}

function api_bearer_token(): ?string {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp($name, 'Authorization') === 0) {
                $header = $value;
                break;
            }
        }
    }
    if (preg_match('/^\s*Bearer\s+([A-Fa-f0-9]{64})\s*$/', (string)$header, $m)) {
        return strtolower($m[1]);
    }
    return null;
}

function require_auth(PDO $db): array {
    $token = api_bearer_token();
    if ($token === null) {
        header('WWW-Authenticate: Bearer');
        api_error('Bu işlem için giriş yapmalısınız.', 401);
    }
    $hash = hash('sha256', $token);
    $stmt = $db->prepare("
        SELECT t.id AS token_id, u.id, u.full_name, u.email, u.role, u.created_at
        FROM user_tokens t
        INNER JOIN users u ON u.id = t.user_id
        WHERE t.token_hash = ? AND t.expires_at > NOW()
        LIMIT 1
    ");
    $stmt->execute([$hash]);
    $user = $stmt->fetch();
    if (!$user) {
        header('WWW-Authenticate: Bearer error="invalid_token"');
        api_error('Oturum geçersiz veya süresi dolmuş. Lütfen tekrar giriş yapın.', 401);
    }
    $db->prepare("UPDATE user_tokens SET last_used_at = NOW() WHERE id = ?")->execute([(int)$user['token_id']]);
    $user['id'] = (int)$user['id'];
    $user['token_id'] = (int)$user['token_id'];
    return $user;
}

function api_issue_token(PDO $db, int $userId, ?string $deviceName): array {
    $db->exec("DELETE FROM user_tokens WHERE expires_at < NOW()");
    $raw     = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', time() + 30 * 86400);
    $device  = $deviceName !== null && $deviceName !== '' ? mb_substr(trim($deviceName), 0, 100, 'UTF-8') : null;
    $db->prepare("INSERT INTO user_tokens (user_id, token_hash, device_name, last_used_at, expires_at) VALUES (?, ?, ?, NOW(), ?)")
       ->execute([$userId, hash('sha256', $raw), $device, $expires]);
    return ['token' => $raw, 'token_type' => 'Bearer', 'expires_at' => $expires];
}

function api_user_payload(PDO $db, array $user): array {
    return [
        'id'         => (int)$user['id'],
        'full_name'  => $user['full_name'],
        'email'      => $user['email'],
        'created_at' => $user['created_at'] ?? null,
    ];
}

function api_image_url(?string $file): ?string {
    $file = trim((string)$file);
    if ($file === '') {
        return null;
    }
    return site_base_url() . '/assets/uploads/' . rawurlencode($file);
}

function api_money($value): float {
    return round((float)$value, 2);
}

function api_split_notes(?string $notes): array {
    return array_values(array_filter(array_map('trim', explode(',', (string)$notes)), fn($n) => $n !== ''));
}

function api_default_variants(PDO $db, array $productIds): array {
    $out = [];
    if (empty($productIds)) {
        return $out;
    }
    $ph = implode(',', array_fill(0, count($productIds), '?'));
    $stmt = $db->prepare("SELECT id, product_id, volume, price, stock, is_default FROM product_variants WHERE product_id IN ($ph) ORDER BY sort_order ASC, id ASC");
    $stmt->execute(array_values($productIds));
    $byProduct = [];
    foreach ($stmt->fetchAll() as $v) {
        $byProduct[(int)$v['product_id']][] = $v;
    }
    foreach ($byProduct as $pid => $vars) {
        $out[$pid] = pick_default_variant($vars, true) ?? pick_default_variant($vars);
    }
    return $out;
}

function api_product_summary(array $p, ?array $defVariant): array {
    $volume = $defVariant['volume'] ?? $p['volume'];
    $price  = $defVariant['price'] ?? $p['price'];
    $stock  = $defVariant ? (int)$p['stock'] : (int)$p['stock'];
    return [
        'id'                 => (int)$p['id'],
        'slug'               => $p['slug'],
        'name'               => $p['name'],
        'brand'              => ['id' => (int)$p['brand_id'], 'name' => $p['brand_name'] ?? null],
        'category'           => ['id' => (int)$p['category_id'], 'name' => $p['category_name'] ?? null],
        'concentration'      => $p['concentration'],
        'image'              => api_image_url($p['image'] ?? null),
        'default_variant_id' => $defVariant ? (int)$defVariant['id'] : null,
        'default_volume'     => $volume,
        'default_volume_ml'  => volume_ml($volume),
        'price'              => api_money($price),
        'currency'           => 'TRY',
        'in_stock'           => $stock > 0,
        'is_featured'        => (int)($p['is_featured'] ?? 0) === 1,
        'avg_rating'         => isset($p['avg_rating']) ? (float)$p['avg_rating'] : 0.0,
        'review_count'       => isset($p['review_count']) ? (int)$p['review_count'] : 0,
    ];
}

function api_cart_payload(PDO $db, int $userId): array {
    $built = cart_build($db, cart_db_fetch($db, $userId));
    if ($built['clean'] !== cart_db_fetch($db, $userId)) {
        cart_db_replace($db, $userId, $built['clean']);
    }
    $items = [];
    $subtotal = 0.0;
    $qtyTotal = 0;
    foreach ($built['items'] as $it) {
        $items[] = [
            'product_id'    => $it['id'],
            'variant_id'    => $it['variant_id'],
            'slug'          => $it['slug'],
            'name'          => $it['name'],
            'brand'         => $it['brand_name'],
            'concentration' => $it['concentration'],
            'image'         => api_image_url($it['image']),
            'volume'        => $it['volume'],
            'volume_ml'     => volume_ml($it['volume']),
            'unit_price'    => api_money($it['price']),
            'old_price'     => $it['old_price'] !== null ? api_money($it['old_price']) : null,
            'stock'         => $it['stock'],
            'quantity'      => $it['qty'],
            'line_total'    => api_money($it['line_total']),
        ];
        $subtotal += $it['line_total'];
        $qtyTotal += $it['qty'];
    }
    return [
        'items'          => $items,
        'total_quantity' => $qtyTotal,
        'subtotal'       => api_money($subtotal),
        'total'          => api_money($subtotal),
        'shipping'       => api_money(shipping_fee_for($subtotal)),
        'grand_total'    => api_money($subtotal + shipping_fee_for($subtotal)),
        'free_shipping_limit' => api_money(free_shipping_limit()),
        'currency'       => 'TRY',
    ];
}