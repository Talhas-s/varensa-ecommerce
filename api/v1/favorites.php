<?php
require_once __DIR__ . '/_bootstrap.php';
api_require_method(['GET', 'POST', 'DELETE']);
$user = require_auth($db);
$uid  = $user['id'];

function favorites_payload(PDO $db, int $uid): array {
    $stmt = $db->prepare("
        SELECT p.*, b.name AS brand_name, c.name AS category_name, f.created_at AS favorited_at,
               COALESCE(r.avg_rating, 0) AS avg_rating, COALESCE(r.review_count, 0) AS review_count
        FROM favorites f
        INNER JOIN products p ON p.id = f.product_id
        LEFT JOIN brands b ON b.id = p.brand_id
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN (
            SELECT product_id, ROUND(AVG(rating), 1) AS avg_rating, COUNT(*) AS review_count
            FROM reviews WHERE is_approved = 1 GROUP BY product_id
        ) r ON r.product_id = p.id
        WHERE f.user_id = ?
        ORDER BY f.id DESC
    ");
    $stmt->execute([$uid]);
    $rows = $stmt->fetchAll();
    $defs = api_default_variants($db, array_map(fn($r) => (int)$r['id'], $rows));
    return [
        'items' => array_map(fn($r) => api_product_summary($r, $defs[(int)$r['id']] ?? null) + ['favorited_at' => $r['favorited_at']], $rows),
        'count' => count($rows),
    ];
}

if (api_method() === 'GET') {
    api_ok('Favoriler getirildi.', favorites_payload($db, $uid));
}

$in        = api_input();
$productId = (int)($in['product_id'] ?? $_GET['product_id'] ?? 0);
if ($productId <= 0) {
    api_error('product_id zorunludur.', 422);
}
$exists = $db->prepare("SELECT 1 FROM products WHERE id = ? LIMIT 1");
$exists->execute([$productId]);
if (!$exists->fetchColumn()) {
    api_error('Parfüm bulunamadı.', 404);
}

$chk = $db->prepare("SELECT id FROM favorites WHERE user_id = ? AND product_id = ? LIMIT 1");
$chk->execute([$uid, $productId]);
$row = $chk->fetch();

if (api_method() === 'DELETE') {
    if ($row) {
        $db->prepare("DELETE FROM favorites WHERE id = ?")->execute([(int)$row['id']]);
    }
    api_ok('Parfüm favorilerden çıkarıldı.', ['favorited' => false] + favorites_payload($db, $uid));
}

if ($row) {
    $db->prepare("DELETE FROM favorites WHERE id = ?")->execute([(int)$row['id']]);
    api_ok('Parfüm favorilerden çıkarıldı.', ['favorited' => false] + favorites_payload($db, $uid));
}
$db->prepare("INSERT IGNORE INTO favorites (user_id, product_id) VALUES (?, ?)")->execute([$uid, $productId]);
api_ok('Parfüm favorilere eklendi.', ['favorited' => true] + favorites_payload($db, $uid), 201);