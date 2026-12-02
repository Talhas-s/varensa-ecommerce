<?php
require_once __DIR__ . '/_bootstrap.php';
api_require_method(['GET']);

$id   = (int)($_GET['id'] ?? 0);
$slug = trim((string)($_GET['slug'] ?? ''));

if ($id > 0 || $slug !== '') {
    $stmt = $db->prepare("
        SELECT p.*, b.name AS brand_name, c.name AS category_name
        FROM products p
        LEFT JOIN brands b ON b.id = p.brand_id
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE " . ($id > 0 ? 'p.id = ?' : 'p.slug = ?') . "
        LIMIT 1
    ");
    $stmt->execute([$id > 0 ? $id : $slug]);
    $p = $stmt->fetch();
    if (!$p) {
        api_error('Parfüm bulunamadı.', 404);
    }

    $variants = product_variants($db, (int)$p['id']);
    $def      = pick_default_variant($variants, true) ?? pick_default_variant($variants);

    $gallery = [];
    if (!empty($p['image'])) {
        $gallery[] = api_image_url($p['image']);
    }
    $g = $db->prepare("SELECT image_path FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
    $g->execute([(int)$p['id']]);
    foreach ($g->fetchAll(PDO::FETCH_COLUMN) as $path) {
        $url = api_image_url($path);
        if ($url !== null && !in_array($url, $gallery, true)) {
            $gallery[] = $url;
        }
    }

    $rv = $db->prepare("SELECT user_name, rating, comment, created_at FROM reviews WHERE product_id = ? AND is_approved = 1 ORDER BY created_at DESC");
    $rv->execute([(int)$p['id']]);
    $reviews = array_map(fn($r) => ['user_name' => $r['user_name'], 'rating' => (int)$r['rating'], 'comment' => $r['comment'], 'created_at' => $r['created_at']], $rv->fetchAll());
    $p['review_count'] = count($reviews);
    $p['avg_rating']   = $reviews ? round(array_sum(array_column($reviews, 'rating')) / count($reviews), 1) : 0;

    $accords = json_decode((string)($p['accords'] ?? ''), true);
    $accords = is_array($accords) ? array_map(fn($a) => ['name' => (string)($a['name'] ?? ''), 'level' => (int)($a['level'] ?? 0)], $accords) : [];
    usort($accords, fn($a, $b) => $b['level'] <=> $a['level']);

    $data = api_product_summary($p, $def) + [
        'description' => trim(strip_tags((string)$p['description'])),
        'gallery'     => $gallery,
        'notes'       => [
            'top'    => api_split_notes($p['top_notes']),
            'middle' => api_split_notes($p['middle_notes']),
            'base'   => api_split_notes($p['base_notes']),
        ],
        'accords'     => $accords,
        'variants'    => array_map(fn($v) => [
            'id'         => (int)$v['id'],
            'volume'     => $v['volume'],
            'volume_ml'  => volume_ml($v['volume']),
            'price'      => api_money($v['price']),
            'stock'      => (int)$v['stock'],
            'is_default' => $def && (int)$v['id'] === (int)$def['id'],
        ], $variants),
        'reviews'     => $reviews,
        'url'         => site_base_url() . '/urun/' . rawurlencode((string)$p['slug']),
    ];
    api_ok('Parfüm getirildi.', $data);
}

$q        = trim((string)($_GET['q'] ?? ''));
$brandId  = (int)($_GET['brand'] ?? 0);
$catId    = (int)($_GET['category'] ?? 0);
$min      = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? (float)$_GET['min_price'] : null;
$max      = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? (float)$_GET['max_price'] : null;
$inStock  = !empty($_GET['in_stock']);
$sort     = (string)($_GET['sort'] ?? 'featured');
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = min(100, max(1, (int)($_GET['per_page'] ?? 20)));

$where = [];
$params = [];
if ($brandId > 0) { $where[] = 'p.brand_id = ?'; $params[] = $brandId; }
if ($catId > 0)   { $where[] = 'p.category_id = ?'; $params[] = $catId; }
if ($min !== null) { $where[] = 'p.price >= ?'; $params[] = $min; }
if ($max !== null) { $where[] = 'p.price <= ?'; $params[] = $max; }
if ($inStock)      { $where[] = 'p.stock > 0'; }

$orderMap = [
    'featured'   => 'p.is_featured DESC, p.created_at DESC',
    'newest'     => 'p.created_at DESC',
    'price_asc'  => 'p.price ASC',
    'price_desc' => 'p.price DESC',
    'rating'     => 'avg_rating DESC, review_count DESC, p.created_at DESC',
];
$orderSql = $orderMap[$sort] ?? $orderMap['featured'];

$sql = "
    SELECT p.*, b.name AS brand_name, c.name AS category_name,
           COALESCE(r.avg_rating, 0) AS avg_rating, COALESCE(r.review_count, 0) AS review_count
    FROM products p
    LEFT JOIN brands b ON b.id = p.brand_id
    LEFT JOIN categories c ON c.id = p.category_id
    LEFT JOIN (
        SELECT product_id, ROUND(AVG(rating), 1) AS avg_rating, COUNT(*) AS review_count
        FROM reviews WHERE is_approved = 1 GROUP BY product_id
    ) r ON r.product_id = p.id
";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY ' . $orderSql;
$stmt = $db->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$fuzzy = false;
if ($q !== '') {
    $tokens = search_tokens($q);
    if (empty($tokens)) {
        $rows = [];
    } else {
        $rank  = search_rank($rows, $tokens, $sort === 'featured' || !isset($orderMap[$sort]));
        $rows  = $rank['rows'];
        $fuzzy = $rank['fuzzy'];
    }
}

$total = count($rows);
$slice = array_slice($rows, ($page - 1) * $perPage, $perPage);
$defs  = api_default_variants($db, array_map(fn($r) => (int)$r['id'], $slice));
$items = array_map(fn($r) => api_product_summary($r, $defs[(int)$r['id']] ?? null), $slice);

api_ok('Parfümler listelendi.', [
    'items' => $items,
    'meta'  => ['total' => $total, 'page' => $page, 'per_page' => $perPage, 'total_pages' => (int)ceil($total / $perPage), 'fuzzy' => $fuzzy],
]);