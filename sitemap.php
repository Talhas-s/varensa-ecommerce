<?php
require_once __DIR__ . '/config/config.php';

header('Content-Type: application/xml; charset=UTF-8');

$baseUrl = site_base_url();
$today   = date('Y-m-d');

$staticUrls = [
    ['loc' => '/',                           'changefreq' => 'daily',   'priority' => '1.0'],
    ['loc' => '/koleksiyon',                 'changefreq' => 'daily',   'priority' => '0.9'],
    ['loc' => '/iletisim',                   'changefreq' => 'monthly', 'priority' => '0.6'],
    ['loc' => '/hakkimizda',                 'changefreq' => 'monthly', 'priority' => '0.5'],
    ['loc' => '/mesafeli-satis-sozlesmesi',  'changefreq' => 'yearly',  'priority' => '0.3'],
    ['loc' => '/kvkk-gizlilik',              'changefreq' => 'yearly',  'priority' => '0.3'],
    ['loc' => '/iade-kosullari',             'changefreq' => 'yearly',  'priority' => '0.3'],
];

$categories = [];
$brands     = [];
$products   = [];
$galleries  = [];
try {
    $categories = $db->query("SELECT DISTINCT c.id FROM categories c INNER JOIN products p ON p.category_id = c.id ORDER BY c.id")->fetchAll(PDO::FETCH_COLUMN);
    $brands     = $db->query("SELECT DISTINCT b.id FROM brands b INNER JOIN products p ON p.brand_id = b.id ORDER BY b.id")->fetchAll(PDO::FETCH_COLUMN);
    $products   = $db->query("
        SELECT p.id, p.slug, p.name, p.image, p.created_at, b.name AS brand_name
        FROM products p
        LEFT JOIN brands b ON b.id = p.brand_id
        WHERE p.slug IS NOT NULL AND p.slug != ''
        ORDER BY p.id DESC
    ")->fetchAll();
    foreach ($db->query("SELECT product_id, image_path FROM product_images ORDER BY sort_order ASC, id ASC")->fetchAll() as $g) {
        $galleries[(int)$g['product_id']][] = $g['image_path'];
    }
} catch (Throwable $e) {
}

$x = static fn(string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
<?php foreach ($staticUrls as $s): ?>
    <url>
        <loc><?= $x($baseUrl . $s['loc']) ?></loc>
        <lastmod><?= $today ?></lastmod>
        <changefreq><?= $s['changefreq'] ?></changefreq>
        <priority><?= $s['priority'] ?></priority>
    </url>
<?php endforeach; ?>
<?php foreach ($categories as $cid): ?>
    <url>
        <loc><?= $x($baseUrl . '/koleksiyon?category=' . (int)$cid) ?></loc>
        <lastmod><?= $today ?></lastmod>
        <changefreq>weekly</changefreq>
        <priority>0.7</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($brands as $bid): ?>
    <url>
        <loc><?= $x($baseUrl . '/koleksiyon?brand=' . (int)$bid) ?></loc>
        <lastmod><?= $today ?></lastmod>
        <changefreq>weekly</changefreq>
        <priority>0.7</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($products as $p):
    $imgs = [];
    if (!empty($p['image'])) {
        $imgs[] = $p['image'];
    }
    foreach ($galleries[(int)$p['id']] ?? [] as $gi) {
        if (!in_array($gi, $imgs, true)) {
            $imgs[] = $gi;
        }
    }
    $lastmod = !empty($p['created_at']) ? date('Y-m-d', strtotime((string)$p['created_at'])) : $today;
?>
    <url>
        <loc><?= $x($baseUrl . '/urun/' . rawurlencode((string)$p['slug'])) ?></loc>
        <lastmod><?= $lastmod ?></lastmod>
        <changefreq>weekly</changefreq>
        <priority>0.8</priority>
<?php foreach (array_slice($imgs, 0, 8) as $img): ?>
        <image:image>
            <image:loc><?= $x($baseUrl . '/assets/uploads/' . rawurlencode((string)$img)) ?></image:loc>
            <image:title><?= $x(trim(($p['brand_name'] ?? '') . ' ' . $p['name']) . ' Parfüm') ?></image:title>
        </image:image>
<?php endforeach; ?>
    </url>
<?php endforeach; ?>
</urlset>