<?php
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$q      = trim((string)($_GET['q'] ?? ''));
$tokens = mb_strlen($q, 'UTF-8') >= 2 ? search_tokens($q) : [];

if (empty($tokens)) {
    echo json_encode(['items' => [], 'total' => 0, 'fuzzy' => false], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt = $db->prepare("
    SELECT p.*, b.name AS brand_name, c.name AS category_name
    FROM products p
    LEFT JOIN brands b ON b.id = p.brand_id
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE p.stock > 0
");
$stmt->execute();

$rank  = search_rank($stmt->fetchAll(), $tokens, true);
$rows  = $rank['rows'];
$items = [];

foreach (array_slice($rows, 0, 6) as $r) {
    $items[] = [
        'brand' => (string)($r['brand_name'] ?? ''),
        'name'  => (string)$r['name'],
        'slug'  => (string)$r['slug'],
        'meta'  => trim((string)$r['concentration'] . ' • ' . (string)$r['volume'], ' •'),
        'price' => number_format((float)$r['price'], 2, ',', '.') . ' ₺',
        'url'   => '/urun/' . rawurlencode((string)$r['slug']),
        'image' => !empty($r['image']) ? '/assets/uploads/' . rawurlencode((string)$r['image']) : '',
    ];
}

echo json_encode([
    'items' => $items,
    'total' => count($rows),
    'fuzzy' => $rank['fuzzy'],
], JSON_UNESCAPED_UNICODE);