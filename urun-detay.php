<?php
require_once __DIR__ . '/config/config.php';

require_once __DIR__ . '/includes/product-card.php';

$slug = trim($_GET['slug'] ?? '');

$stmt = $db->prepare("
    SELECT p.*, b.name AS brand_name, c.name AS category_name
    FROM products p
    INNER JOIN brands b ON p.brand_id = b.id
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.slug = ?
    LIMIT 1
");
$stmt->execute([$slug]);
$product = $stmt->fetch();

if (!$product) {
    http_response_code(404);
    $pageTitle  = 'Parfüm Bulunamadı';
    $pageRobots = 'noindex, nofollow';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="section">
        <div class="container container--narrow">
            <div class="empty">
                <h1 class="t-title">Parfüm Bulunamadı</h1>
                <p>Aradığınız ürün kaldırılmış, tükenmiş veya bağlantı hatalı olabilir.</p>
                <a href="/koleksiyon" class="btn btn--primary">Koleksiyona Dön</a>
            </div>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$variants   = product_variants($db, (int)$product['id']);
$selVariant = pick_default_variant($variants, true) ?? pick_default_variant($variants);
if ($selVariant) {
    $product['volume'] = $selVariant['volume'];
    $product['price']  = $selVariant['price'];
    $product['old_price'] = $selVariant['old_price'] ?? null;
    $product['stock']  = (int)$selVariant['stock'];
}

$rawDesc  = trim(strip_tags((string)($product['description'] ?? '')));
$pageType = 'product';
if (!empty($product['image'])) {
    $pageImage = '/assets/uploads/' . $product['image'];
}

$galleryList = [];
if (!empty($product['image'])) {
    $galleryList[] = $product['image'];
}
try {
    $galStmt = $db->prepare("SELECT image_path FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
    $galStmt->execute([(int)$product['id']]);
    foreach ($galStmt->fetchAll(PDO::FETCH_COLUMN) as $gImg) {
        if ($gImg !== '' && !in_array($gImg, $galleryList, true)) {
            $galleryList[] = $gImg;
        }
    }
} catch (Throwable $e) {
    // product_images tablosu yoksa ana görselle devam et
}

$revStmt = $db->prepare("
    SELECT user_name, rating, comment, created_at
    FROM reviews
    WHERE product_id = ? AND is_approved = 1
    ORDER BY created_at DESC
");
$revStmt->execute([(int)$product['id']]);
$approvedReviews = $revStmt->fetchAll();

$reviewCount = count($approvedReviews);
$avgRating   = $reviewCount > 0
    ? round(array_sum(array_column($approvedReviews, 'rating')) / $reviewCount, 1)
    : 0;

// Favori Durumu
$isFav = false;
if (isset($_SESSION['user_id'])) {
    $favChk = $db->prepare("SELECT id FROM favorites WHERE user_id = ? AND product_id = ? LIMIT 1");
    $favChk->execute([(int)$_SESSION['user_id'], (int)$product['id']]);
    $isFav = (bool)$favChk->fetch();
}

// Yorum Yapma Yetkisi Kontrolü
$canReview   = false;
$hasReviewed = false;
if (isset($_SESSION['user_id'])) {
    $uid = (int)$_SESSION['user_id'];

    $chkUserRev = $db->prepare("SELECT id FROM reviews WHERE product_id = ? AND user_id = ? LIMIT 1");
    $chkUserRev->execute([(int)$product['id'], $uid]);
    $hasReviewed = (bool)$chkUserRev->fetch();

    if (!$hasReviewed) {
        $chkUserBuy = $db->prepare("
            SELECT o.id
            FROM orders o
            INNER JOIN order_items oi ON oi.order_id = o.id
            WHERE o.user_id = ?
              AND oi.product_id = ?
              AND LOWER(COALESCE(o.status, '')) NOT LIKE '%iptal%'
            LIMIT 1
        ");
        $chkUserBuy->execute([$uid, (int)$product['id']]);
        $canReview = (bool)$chkUserBuy->fetch();
    }
}

$accords = product_accords($product);

$baseUrl     = site_base_url();
$productUrl  = $baseUrl . '/urun/' . rawurlencode((string)$product['slug']);
$productSku  = 'VRN-' . str_pad((string)(int)$product['id'], 5, '0', STR_PAD_LEFT);
$variantRows = !empty($variants) ? $variants : [['id' => 0, 'volume' => $product['volume'], 'price' => $product['price'], 'old_price' => $product['old_price'] ?? null, 'stock' => $product['stock']]];

$fullName   = trim($product['brand_name'] . ' ' . $product['name']);
$titleCore  = trim($fullName . ' ' . $product['concentration']);
$pageTitle  = seo_title($titleCore);
if (mb_strlen($titleCore . ' | VARENSA', 'UTF-8') > 60) {
    $pageTitle = seo_title($fullName);
}

$noteLabels = ['top_notes' => 'üst notalar', 'middle_notes' => 'kalp notaları', 'base_notes' => 'baz notalar'];
$noteLong   = [];
$noteShort  = [];
foreach ($noteLabels as $col => $label) {
    $parts = array_values(array_filter(array_map('trim', explode(',', seo_clean((string)($product[$col] ?? ''))))));
    if ($parts) {
        $noteLong[]  = $label . ' ' . implode(', ', array_slice($parts, 0, 2));
        $noteShort[] = $label . ' ' . $parts[0];
    }
}
$minVariantPrice = min(array_map(fn($v) => (float)$v['price'], $variantRows));
$volumeList      = implode(', ', array_column($variantRows, 'volume'));
$pagePrice       = number_format($minVariantPrice, 2, '.', '');
$descMain        = $titleCore . ' ' . number_format($minVariantPrice, 0, ',', '.') . ' ₺’den başlayan fiyatlarla.';
$extras          = [];
if ($noteLong) {
    $extras[] = seo_ucfirst(implode(', ', $noteLong)) . '.';
    $extras[] = seo_ucfirst(implode(', ', $noteShort)) . '.';
}
$extras[] = $volumeList . ' seçenekleriyle sunulur.';
$extras[] = 'Orijinal ürün ve sigortalı kargo.';
$extras[] = 'Özenli paketleme, hızlı teslimat.';
$extras[] = 'VARENSA güvencesiyle sipariş verin.';
$extras[] = 'Sigortalı kargo.';
$extras[] = 'Orijinal ürün.';
$extras[] = 'Hızlı teslimat.';
$pageDescription = seo_description($descMain, $extras);
$schemaImages = array_map(fn($f) => $baseUrl . '/assets/uploads/' . rawurlencode((string)$f), $galleryList);
$offerNodes   = [];
foreach ($variantRows as $v) {
    $offerNodes[] = [
        '@type'           => 'Offer',
        'name'            => $fullName . ' ' . $v['volume'],
        'sku'             => $productSku . '-' . preg_replace('/\D+/', '', (string)$v['volume']),
        'url'             => $productUrl,
        'priceCurrency'   => 'TRY',
        'price'           => number_format((float)$v['price'], 2, '.', ''),
        'priceValidUntil' => date('Y-12-31'),
        'itemCondition'   => 'https://schema.org/NewCondition',
        'availability'    => ((int)$v['stock'] > 0) ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
    ];
}
$allPrices = array_map(fn($v) => (float)$v['price'], $variantRows);
$anyInStock = false;
foreach ($variantRows as $v) {
    if ((int)$v['stock'] > 0) {
        $anyInStock = true;
    }
}
$offersSchema = count($offerNodes) > 1
    ? [
        '@type'         => 'AggregateOffer',
        'priceCurrency' => 'TRY',
        'lowPrice'      => number_format(min($allPrices), 2, '.', ''),
        'highPrice'     => number_format(max($allPrices), 2, '.', ''),
        'offerCount'    => count($offerNodes),
        'availability'  => $anyInStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'offers'        => $offerNodes,
    ]
    : $offerNodes[0];

$productSchema = [
    '@type'       => 'Product',
    '@id'         => $productUrl . '#product',
    'name'        => $fullName . ' ' . $product['concentration'],
    'url'         => $productUrl,
    'sku'         => $productSku,
    'brand'       => ['@type' => 'Brand', 'name' => $product['brand_name']],
    'category'    => (string)($product['category_name'] ?? 'Parfüm'),
    'description' => seo_cut($rawDesc !== '' ? $rawDesc : $pageDescription, 500),
    'offers'      => $offersSchema,
];
if (!empty($schemaImages)) {
    $productSchema['image'] = $schemaImages;
}
if ($reviewCount > 0) {
    $productSchema['aggregateRating'] = [
        '@type'       => 'AggregateRating',
        'ratingValue' => number_format((float)$avgRating, 1, '.', ''),
        'reviewCount' => $reviewCount,
        'bestRating'  => '5',
        'worstRating' => '1',
    ];
}
schema_add($productSchema);

$crumbNodes = [['Ana Sayfa', $baseUrl . '/'], ['Koleksiyon', $baseUrl . '/koleksiyon']];
if (!empty($product['category_name'])) {
    $crumbNodes[] = [$product['category_name'], $baseUrl . '/koleksiyon?category=' . (int)$product['category_id']];
}
$crumbNodes[] = [$product['brand_name'], $baseUrl . '/koleksiyon?brand=' . (int)$product['brand_id']];
$crumbNodes[] = [$product['name'], $productUrl];
schema_add([
    '@type'           => 'BreadcrumbList',
    'itemListElement' => array_map(fn($i, $c) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1]], array_keys($crumbNodes), $crumbNodes),
]);

// Son incelenen parfümler (oturumda tutulur, mevcut ürün hariç)
$currentId   = (int)$product['id'];
$recentIds   = array_values(array_diff(array_filter(array_map('intval', (array)($_SESSION['recent_products'] ?? []))), [$currentId]));
$recentShown = [];
if (!empty($recentIds)) {
    $recentIds = array_slice($recentIds, 0, 6);
    $ph = implode(',', array_fill(0, count($recentIds), '?'));
    $rs = $db->prepare("SELECT p.id, p.name, p.slug, p.image, p.price, p.volume, b.name AS brand_name FROM products p LEFT JOIN brands b ON b.id = p.brand_id WHERE p.id IN ($ph)");
    $rs->execute($recentIds);
    $byId = [];
    foreach ($rs->fetchAll() as $row) {
        $byId[(int)$row['id']] = $row;
    }
    foreach ($recentIds as $rid) {
        if (isset($byId[$rid])) {
            $recentShown[] = $byId[$rid];
        }
    }
}
$_SESSION['recent_products'] = array_slice(array_merge([$currentId], $recentIds), 0, 7);

require_once __DIR__ . '/includes/header.php';

// Koku profili ve satın alma alanı için türetilen bilgiler
$leadScent   = scent_css($accords[0]['name'] ?? '', true);
$seasons     = season_hint($accords);
// Yönetimden seçilmiş mevsimler (products.seasons, örn. "yaz,ilkbahar"); boşsa akorlardan otomatik öneri kullanılır
if (!empty($product['seasons'])) {
    $seasonLabels = ['ilkbahar' => 'İlkbahar', 'yaz' => 'Yaz', 'sonbahar' => 'Sonbahar', 'kis' => 'Kış'];
    $chosenSeasons = [];
    foreach (explode(',', (string)$product['seasons']) as $sk) {
        if (isset($seasonLabels[$sk])) { $chosenSeasons[] = $seasonLabels[$sk]; }
    }
    if ($chosenSeasons) { $seasons = $chosenSeasons; }
}
$seasonKey   = ['Kış' => 'kis', 'Sonbahar' => 'sonbahar', 'İlkbahar' => 'ilkbahar', 'Yaz' => 'yaz'];
$gender      = gender_tag($product['category_name'] ?? '');
$stockNow    = (int)$product['stock'];
$selDiscount = price_discount($product['price'], $product['old_price'] ?? null);

// Ücretsiz kargo: mevcut sepet + seçili varyant fiyatı x adet ile hesaplanır (varyant/adet değişince JS günceller)
$shipLimit    = free_shipping_limit();
$cartSubtotal = $shipLimit > 0 ? (float)array_sum(array_column(cart_items($db), 'line_total')) : 0.0;
$shipProjected = $cartSubtotal + (float)$product['price'];
$shipLeft      = max(0.0, $shipLimit - $shipProjected);
$shipPct       = $shipLimit > 0 ? (int)min(100, round($shipProjected / $shipLimit * 100)) : 100;

$noteTiers = [
    ['top',   'Üst notalar',   'Açılış · ilk dakikalar', (string)($product['top_notes'] ?? '')],
    ['heart', 'Kalp notaları', 'Karakter · birkaç saat',  (string)($product['middle_notes'] ?? '')],
    ['base',  'Dip notalar',   'Kalıcılık · gün boyu',    (string)($product['base_notes'] ?? '')],
];
$hasNotes = false;
foreach ($noteTiers as $nt) {
    if (trim($nt[3]) !== '') { $hasNotes = true; }
}
$ratingStars = static fn(int $n): string => str_repeat('★', $n) . str_repeat('☆', 5 - $n);
?>

<section class="section section--tight pdp">
    <div class="container">
        <nav class="breadcrumb" aria-label="Konum">
            <a href="/">Ana Sayfa</a>
            <a href="/koleksiyon">Koleksiyon</a>
            <?php if (!empty($product['category_name'])): ?>
                <a href="/koleksiyon?category=<?= (int)$product['category_id'] ?>"><?= e($product['category_name']) ?></a>
            <?php endif; ?>
            <a href="/koleksiyon?brand=<?= (int)$product['brand_id'] ?>" lang="en"><?= e($product['brand_name']) ?></a>
            <span class="breadcrumb__current" aria-current="page" lang="en"><?= e($product['name']) ?></span>
        </nav>

        <div class="pdp__grid">
            <div class="gallery" id="sephoraGallery">
                <?php if (!empty($galleryList)): ?>
                    <div class="gallery__stage <?= e($leadScent) ?>" id="sephoraMainStage">
                        <?php if ($selDiscount): ?>
                            <span class="tag tag--amber gallery__badge">-%<?= $selDiscount ?></span>
                        <?php elseif ((int)$product['is_featured'] === 1): ?>
                            <span class="tag tag--gold gallery__badge">Seçkin</span>
                        <?php endif; ?>

                        <?php if (count($galleryList) > 1): ?>
                            <button type="button" class="gallery__nav is-prev" id="galleryPrevBtn" aria-label="Önceki görsel">&#8249;</button>
                            <button type="button" class="gallery__nav is-next" id="galleryNextBtn" aria-label="Sonraki görsel">&#8250;</button>
                            <span class="gallery__counter" id="galleryCounter">1 / <?= count($galleryList) ?></span>
                        <?php endif; ?>

                        <img id="sephoraMainImg"
                             src="/assets/uploads/<?= e($galleryList[0]) ?>"
                             alt="<?= e(product_img_alt($product)) ?>"
                             title="Yakınlaştırmak için tıklayın"
                             fetchpriority="high" decoding="async">

                        <button type="button" class="btn btn--sm gallery__zoom" id="galleryZoomBtn" aria-label="Görseli büyüt">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/></svg>
                            <span>Büyüt</span>
                        </button>
                    </div>

                    <?php if (count($galleryList) > 1): ?>
                        <div class="gallery__thumbs" role="tablist" aria-label="Ürün görselleri">
                            <?php foreach ($galleryList as $idx => $gFile): ?>
                                <button type="button"
                                        class="thumb-btn <?= $idx === 0 ? 'is-active' : '' ?>"
                                        data-index="<?= $idx ?>"
                                        data-img-src="/assets/uploads/<?= e($gFile) ?>"
                                        aria-label="Görsel <?= $idx + 1 ?>"
                                        aria-selected="<?= $idx === 0 ? 'true' : 'false' ?>">
                                    <img src="/assets/uploads/<?= e($gFile) ?>" alt="" loading="lazy" decoding="async">
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="gallery__stage <?= e($leadScent) ?>" id="sephoraMainStage">
                        <span class="text-muted">Görsel bulunmuyor</span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="pdp__info">
                <a href="/koleksiyon?brand=<?= (int)$product['brand_id'] ?>" class="pdp__brand" lang="en"><?= e($product['brand_name']) ?></a>
                <h1 class="pdp__title"><?= e($product['name']) ?></h1>

                <div class="pdp__meta">
                    <?php if ($gender): ?>
                        <span class="tag tag--<?= e($gender['tone']) ?>"><?= e($gender['label']) ?></span>
                    <?php endif; ?>
                    <span class="badge"><?= e($product['concentration']) ?></span>
                    <span class="badge" id="detailVolumeBadge"><?= e($product['volume']) ?></span>
                    <span class="badge badge--dot <?= $stockNow > 0 ? 'badge--success' : 'badge--danger' ?>" id="detailStockBadge"><?= $stockNow > 0 ? 'Stokta var' : 'Tükendi' ?></span>
                    <?php if ($reviewCount > 0): ?>
                        <a href="#yorumlar" class="pdp__rating">
                            <span aria-hidden="true">★</span>
                            <strong><?= number_format($avgRating, 1, ',', '.') ?></strong>
                            <span>(<?= $reviewCount ?> yorum)</span>
                        </a>
                    <?php endif; ?>
                </div>

                <div class="pdp-price">
                    <span class="price pdp-price__now" id="detailPrice"><?= e(money_try($product['price'])) ?></span>
                    <s class="price price--old" id="detailOldPrice"<?= $selDiscount ? '' : ' hidden' ?>><?= $selDiscount ? e(money_try($product['old_price'])) : '' ?></s>
                    <span class="tag tag--amber" id="detailDiscount"<?= $selDiscount ? '' : ' hidden' ?>><?= $selDiscount ? '-%' . $selDiscount : '' ?></span>
                </div>

                <p class="urgency" id="detailUrgency"<?= ($stockNow > 0 && $stockNow <= 3) ? '' : ' hidden' ?>>
                    <span class="urgency__dot" aria-hidden="true"></span>
                    <span id="detailUrgencyText">Son <?= $stockNow ?> adet</span>
                </p>

                <?php if (count($variants) > 1): ?>
                    <div class="vol-select" id="volumeSelector" role="radiogroup" aria-label="Hacim seçin">
                        <div class="vol-select__head">
                            <span class="field__label">Hacim</span>
                            <span class="vol-select__current" id="volumeCurrent"><?= e($product['volume']) ?></span>
                        </div>
                        <div class="vol-select__options">
                            <?php foreach ($variants as $v):
                                $vStock   = (int)$v['stock'];
                                $isSold   = $vStock <= 0;
                                $isChosen = $selVariant && (int)$selVariant['id'] === (int)$v['id'];
                                $vDisc    = price_discount($v['price'], $v['old_price'] ?? null);
                            ?>
                                <button type="button"
                                        class="vol-option<?= $isChosen ? ' is-selected' : '' ?><?= $isSold ? ' is-soldout' : '' ?>"
                                        role="radio"
                                        aria-checked="<?= $isChosen ? 'true' : 'false' ?>"
                                        <?= $isSold ? 'disabled aria-disabled="true"' : '' ?>
                                        data-variant-id="<?= (int)$v['id'] ?>"
                                        data-volume="<?= e($v['volume']) ?>"
                                        data-price="<?= e(money_try($v['price'])) ?>"
                                        data-price-raw="<?= e(number_format((float)$v['price'], 2, '.', '')) ?>"
                                        data-old="<?= $vDisc ? e(money_try($v['old_price'])) : '' ?>"
                                        data-discount="<?= $vDisc ? (int)$vDisc : '' ?>"
                                        data-stock="<?= $vStock ?>">
                                    <span class="vol-option__ml"><?= e($v['volume']) ?></span>
                                    <span class="vol-option__price"><?= $isSold ? 'Tükendi' : e(money_try($v['price'])) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($shipLimit > 0): ?>
                    <div class="ship-bar<?= $shipLeft <= 0 ? ' is-won' : '' ?>" id="shipBar" role="status" aria-live="polite"
                         data-limit="<?= e(number_format($shipLimit, 2, '.', '')) ?>"
                         data-cart="<?= e(number_format($cartSubtotal, 2, '.', '')) ?>"
                         data-price="<?= e(number_format((float)$product['price'], 2, '.', '')) ?>">
                        <p id="shipBarText">
                            <?php if ($cartSubtotal >= $shipLimit): ?>
                                <strong>Sepetiniz ücretsiz kargo kazandı.</strong>
                            <?php elseif ($shipLeft <= 0): ?>
                                <strong>Sepete eklediğinizde ücretsiz kargo kazanırsınız.</strong>
                            <?php else: ?>
                                Sepete eklediğinizde ücretsiz kargoya <strong><?= e(money_try($shipLeft)) ?></strong> kalır.
                            <?php endif; ?>
                        </p>
                        <div class="ship-bar__track"><span id="shipBarFill" style="--p: <?= $shipPct ?>%; --pn: <?= $shipPct ?>"></span></div>
                    </div>
                <?php else: ?>
                    <p class="ship-note">Bu ürün ücretsiz kargo ile gönderilir.</p>
                <?php endif; ?>

                <div class="pdp__buy">
                    <?php if ($stockNow > 0): ?>
                        <form method="POST" action="/sepet-islem" class="pdp__buyform" data-ajax="cart">
                            <input type="hidden" name="action" value="add">
                            <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                            <input type="hidden" name="variant_id" id="detailVariantId" value="<?= $selVariant ? (int)$selVariant['id'] : 0 ?>">
                            <input type="hidden" name="redirect" value="/urun/<?= e($product['slug']) ?>">

                            <div class="qty-stepper" data-max="<?= $stockNow ?>">
                                <button type="button" class="qty-step-btn" data-step="-1" aria-label="Adeti azalt">&minus;</button>
                                <input type="number" name="quantity" id="detailQtyInput" value="1" min="1" max="<?= $stockNow ?>" class="qty-step-input" aria-label="Adet">
                                <button type="button" class="qty-step-btn" data-step="1" aria-label="Adeti artır">+</button>
                            </div>

                            <button type="submit" class="btn btn--primary btn--lg detail-add-btn">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                                <span>Sepete Ekle</span>
                            </button>
                        </form>
                    <?php else: ?>
                        <button type="button" class="btn btn--lg btn--block detail-add-btn" disabled>Stokta Tükendi</button>
                    <?php endif; ?>

                    <form action="/favori-islem" method="POST" class="pdp__fav" data-ajax="fav">
                        <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                        <input type="hidden" name="redirect" value="/urun/<?= e($product['slug']) ?>">
                        <button type="submit" class="fav-btn fav-btn--lg<?= $isFav ? ' is-active' : '' ?>"
                                title="<?= $isFav ? 'Favorilerden çıkar' : 'Favorilere ekle' ?>"
                                aria-label="<?= $isFav ? 'Favorilerden çıkar' : 'Favorilere ekle' ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"/></svg>
                        </button>
                    </form>
                </div>

                <ul class="pdp-trust" role="list">
                    <li>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                        <span>Aynı Gün Kargo</span>
                    </li>
                    <li>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>
                        <span>%100 Orijinal</span>
                    </li>
                    <li>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <span>Güvenli Ödeme</span>
                    </li>
                </ul>

                <?php if (!empty($product['description'])): ?>
                    <p class="pdp__desc"><?= nl2br(e($product['description'])) ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php if ($stockNow > 0): ?>
<div class="pdp-sticky" id="pdpSticky" aria-hidden="true">
    <div class="container pdp-sticky__inner">
        <div class="pdp-sticky__product">
            <?php if (!empty($galleryList)): ?>
                <img src="/assets/uploads/<?= e($galleryList[0]) ?>" alt="" class="pdp-sticky__thumb" loading="lazy" decoding="async">
            <?php endif; ?>
            <div class="pdp-sticky__text">
                <strong><?= e($product['name']) ?></strong>
                <span><span id="stickyVolume"><?= e($product['volume']) ?></span> · <span class="pdp-sticky__price" id="stickyPrice"><?= e(money_try($product['price'])) ?></span></span>
            </div>
        </div>
        <button type="button" class="btn btn--primary pdp-sticky__btn" id="stickyAddBtn" tabindex="-1">Sepete Ekle</button>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($accords) || $hasNotes): ?>
<?php
$seasonIcons = [
    'İlkbahar' => '<path d="M12 21v-8"/><path d="M12 13c0-4 3-6 7-6 0 4-3 6-7 6z"/><path d="M12 15c0-3-2-5-6-5 0 3 2 5 6 5z"/>',
    'Yaz'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
    'Sonbahar' => '<path d="M5 19c0-8 5-14 15-14 0 10-6 15-14 15"/><path d="M5 19c3-5 6-8 10-10"/>',
    'Kış'      => '<path d="M12 2v20M4.2 7l15.6 10M19.8 7 4.2 17"/><path d="M9.5 3.5 12 6l2.5-2.5M9.5 20.5 12 18l2.5 2.5"/>',
];
?>
<section class="section section--tight">
    <div class="container">
        <div class="section-head">
            <div class="section-head__text">
                <span class="eyebrow">Koku profili</span>
                <h2>Akorlar ve notalar</h2>
            </div>
        </div>

        <div class="profile-grid">
            <?php if (!empty($accords)): ?>
                <div class="card profile-card">
                    <h3 class="card__title">Ana akorlar</h3>
                    <ul class="accord-bars" role="list">
                        <?php foreach ($accords as $i => $acc):
                            $w = max(30, min(100, (int)($acc['level'] ?? 65)));
                        ?>
                            <li class="accord-bar <?= e(scent_css((string)($acc['name'] ?? ''), true)) ?>" style="--w: <?= $w ?>%; --i: <?= (int)$i ?>;"><span><?= e($acc['name']) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if (!empty($seasons)): ?>
                <div class="card profile-card">
                    <h3 class="card__title">Önerilen mevsim</h3>
                    <ul class="season-grid" role="list">
                        <?php foreach ($seasonIcons as $sName => $sIcon): $on = in_array($sName, $seasons, true); ?>
                            <li class="season<?= $on ? ' is-on' : '' ?>"<?= $on ? ' aria-label="' . e($sName) . ' önerilir"' : '' ?>>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $sIcon ?></svg>
                                <span><?= e($sName) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($hasNotes): ?>
            <div class="card profile-card pyramid-card">
                <h3 class="card__title">Koku piramidi</h3>
                <div class="pyramid">
                    <?php foreach ($noteTiers as [$tier, $label, $hint, $raw]):
                        $list = array_values(array_filter(array_map('trim', explode(',', $raw)), fn($n) => $n !== ''));
                        if (!$list) { continue; }
                    ?>
                        <div class="pyramid__tier pyramid__tier--<?= $tier ?>">
                            <span class="pyramid__label"><?= e($label) ?><small><?= e($hint) ?></small></span>
                            <div class="pyramid__notes">
                                <?php foreach ($list as $note): ?>
                                    <span class="note <?= e(scent_css($note)) ?>"><?= e($note) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<?php if (!empty($galleryList)): ?>
<div class="lightbox" id="galleryLightbox" aria-hidden="true" role="dialog" aria-modal="true" aria-label="Görsel yakınlaştırma">
    <button type="button" class="lightbox__close" id="lightboxClose" aria-label="Kapat">&times;</button>
    <?php if (count($galleryList) > 1): ?>
        <button type="button" class="gallery__nav is-prev" id="lightboxPrev" aria-label="Önceki">&#8249;</button>
        <button type="button" class="gallery__nav is-next" id="lightboxNext" aria-label="Sonraki">&#8250;</button>
    <?php endif; ?>
    <div class="lightbox__content">
        <img id="lightboxImg" src="/assets/uploads/<?= e($galleryList[0]) ?>" alt="<?= e(product_img_alt($product)) ?>" loading="lazy" decoding="async">
        <?php if (count($galleryList) > 1): ?>
            <div class="lightbox__caption" id="lightboxCaption">1 / <?= count($galleryList) ?></div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<section id="yorumlar" class="section section--tight theme-ivory">
    <div class="container">
        <div class="section-head">
            <div class="section-head__text">
                <span class="eyebrow eyebrow--line">Değerlendirmeler</span>
                <h2>Müşteri Yorumları</h2>
            </div>
            <?php if ($reviewCount > 0): ?>
                <div class="reviews-summary">
                    <strong><?= number_format($avgRating, 1, ',', '.') ?></strong>
                    <span class="stars" aria-hidden="true"><?= $ratingStars((int)round($avgRating)) ?></span>
                    <span class="text-muted"><?= $reviewCount ?> değerlendirme</span>
                </div>
            <?php endif; ?>
        </div>

        <div class="reviews-grid">
            <div class="card review-form-box">
                <h3 class="card__title">Değerlendirme yap</h3>

                <?php if (!isset($_SESSION['user_id'])): ?>
                    <p class="text-muted">Bu parfümü değerlendirmek için hesabınıza giriş yapmalısınız.</p>
                    <a href="/giris" class="btn btn--primary">Giriş Yap</a>

                <?php elseif ($hasReviewed): ?>
                    <p class="alert alert--success">Bu parfüm için değerlendirmenizi zaten ilettiniz. Katkınız için teşekkür ederiz.</p>

                <?php elseif (!$canReview): ?>
                    <p class="text-muted">Gerçek müşteri deneyimini korumak için yalnızca bu parfümü satın alan kullanıcılarımız yorum yapabilir.</p>

                <?php else: ?>
                    <form action="/yorum-islem" method="POST" class="stack">
                        <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                        <input type="hidden" name="redirect" value="/urun/<?= e($product['slug']) ?>">

                        <div class="star-rating-input" role="radiogroup" aria-label="Puan">
                            <?php for ($i = 5; $i >= 1; $i--): ?>
                                <input type="radio" id="star<?= $i ?>" name="rating" value="<?= $i ?>" <?= $i === 5 ? 'checked' : '' ?>>
                                <label for="star<?= $i ?>" title="<?= $i ?> yıldız"><span aria-hidden="true">★</span><span class="sr-only"><?= $i ?> yıldız</span></label>
                            <?php endfor; ?>
                        </div>

                        <label class="field">
                            <span class="field__label">Yorumunuz</span>
                            <textarea name="comment" class="textarea" rows="4" placeholder="Koku, kalıcılık ve yayılım hakkındaki düşüncelerinizi yazın..." required></textarea>
                        </label>
                        <button type="submit" class="btn btn--primary btn--block">Yorumu Gönder</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="review-list">
                <?php if (empty($approvedReviews)): ?>
                    <div class="empty"><span class="empty__title">İlk değerlendirmeyi siz yapın</span></div>
                <?php else: ?>
                    <?php foreach ($approvedReviews as $rev): ?>
                        <article class="card review-card">
                            <div class="review-card__top">
                                <div class="cluster">
                                    <strong><?= e($rev['user_name']) ?></strong>
                                    <span class="badge badge--success">Onaylı alıcı</span>
                                </div>
                                <span class="stars" aria-label="<?= (int)$rev['rating'] ?> / 5"><?= $ratingStars((int)$rev['rating']) ?></span>
                            </div>
                            <p class="review-card__text"><?= nl2br(e($rev['comment'])) ?></p>
                            <time class="review-card__date"><?= date('d.m.Y', strtotime($rev['created_at'])) ?></time>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php
$relatedPerfumes = [];
$extractNotes = static function (array $row): array {
    $notes = [];
    foreach (['top_notes', 'middle_notes', 'base_notes'] as $col) {
        if (empty($row[$col])) continue;
        foreach (explode(',', $row[$col]) as $part) {
            $clean = trim($part);
            if ($clean !== '') {
                $notes[mb_strtolower($clean, 'UTF-8')] = $clean;
            }
        }
    }
    return $notes;
};

$currentNotes = $extractNotes($product);
$currentPrice = (float)($product['price'] ?? 0);

$candStmt = $db->prepare("
    SELECT
        p.*,
        b.name AS brand_name,
        c.name AS category_name,
        COALESCE(r.avg_rating, 0) AS avg_rating,
        COALESCE(r.review_count, 0) AS review_count
    FROM products p
    LEFT JOIN brands b ON b.id = p.brand_id
    LEFT JOIN categories c ON c.id = p.category_id
    LEFT JOIN (
        SELECT product_id, ROUND(AVG(rating), 1) AS avg_rating, COUNT(*) AS review_count
        FROM reviews
        WHERE is_approved = 1
        GROUP BY product_id
    ) r ON r.product_id = p.id
    WHERE p.id != ? AND p.stock > 0
    ORDER BY p.is_featured DESC, p.created_at DESC
    LIMIT 60
");
$candStmt->execute([(int)$product['id']]);
$candidates = $candStmt->fetchAll();

foreach ($candidates as $cand) {
    $score      = 0;
    $candNotes  = $extractNotes($cand);
    $sharedKeys = array_intersect(array_keys($currentNotes), array_keys($candNotes));
    $sharedNames = [];
    foreach ($sharedKeys as $k) {
        $sharedNames[] = $candNotes[$k];
    }

    $score += count($sharedNames) * 3;
    if (!empty($product['category_id']) && (int)$cand['category_id'] === (int)$product['category_id']) $score += 2;
    if (!empty($product['brand_id']) && (int)$cand['brand_id'] === (int)$product['brand_id']) $score += 1;

    $candPrice = (float)$cand['price'];
    if ($currentPrice > 0 && abs($candPrice - $currentPrice) <= ($currentPrice * 0.30)) $score += 1;

    $cand['_match_score']  = $score;
    $cand['_shared_notes'] = array_slice($sharedNames, 0, 2);
    $relatedPerfumes[]     = $cand;
}

usort($relatedPerfumes, static function ($a, $b) {
    if ($b['_match_score'] !== $a['_match_score']) {
        return $b['_match_score'] <=> $a['_match_score'];
    }
    return (int)$b['id'] <=> (int)$a['id'];
});

$relatedPerfumes = array_slice($relatedPerfumes, 0, 4);
?>

<?php if (!empty($relatedPerfumes)): ?>
<section class="section">
    <div class="container">
        <div class="section-head">
            <div class="section-head__text">
                <span class="eyebrow eyebrow--line">Size özel seçilenler</span>
                <h2>Benzer koku profilindeki parfümler</h2>
            </div>
            <a href="/koleksiyon" class="link-arrow">Tüm Koleksiyon</a>
        </div>

        <div class="pgrid">
            <?php foreach ($relatedPerfumes as $rp): ?>
                <div class="related-item">
                    <?= render_product_card($db, $rp, '/urun/' . $product['slug']) ?>
                    <?php if (!empty($rp['_shared_notes'])): ?>
                        <p class="related-item__shared">Ortak nota: <?= e(implode(', ', $rp['_shared_notes'])) ?></p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if (!empty($recentShown)): ?>
<section class="section section--tight" aria-labelledby="recentTitle">
    <div class="container">
        <h2 class="t-heading" id="recentTitle">Son İnceledikleriniz</h2>
        <div class="recent-strip">
            <?php foreach ($recentShown as $rv): ?>
                <a href="/urun/<?= e($rv['slug']) ?>" class="recent-card">
                    <span class="recent-card__thumb">
                        <?php if (!empty($rv['image'])): ?>
                            <img src="/assets/uploads/<?= e($rv['image']) ?>" alt="<?= e(product_img_alt($rv)) ?>" loading="lazy" decoding="async">
                        <?php endif; ?>
                    </span>
                    <span class="recent-card__info">
                        <small lang="en"><?= e($rv['brand_name'] ?? '') ?></small>
                        <strong><?= e($rv['name']) ?></strong>
                        <span class="price"><?= e(money_try($rv['price'])) ?></span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const mainImg     = document.getElementById('sephoraMainImg');
    const mainStage   = document.getElementById('sephoraMainStage');
    const thumbBtns   = Array.from(document.querySelectorAll('.thumb-btn'));
    const prevBtn     = document.getElementById('galleryPrevBtn');
    const nextBtn     = document.getElementById('galleryNextBtn');
    const counterEl   = document.getElementById('galleryCounter');
    const zoomBtn     = document.getElementById('galleryZoomBtn');

    const lightbox    = document.getElementById('galleryLightbox');
    const lbImg       = document.getElementById('lightboxImg');
    const lbCaption   = document.getElementById('lightboxCaption');
    const lbClose     = document.getElementById('lightboxClose');
    const lbPrev      = document.getElementById('lightboxPrev');
    const lbNext      = document.getElementById('lightboxNext');

    // Adet artırma / azaltma (- 1 +)
    const stepper  = document.querySelector('.qty-stepper');
    const qtyInput = document.getElementById('detailQtyInput');
    const getMax   = () => parseInt((stepper && stepper.getAttribute('data-max')) || '99', 10) || 1;
    if (stepper && qtyInput) {
        stepper.querySelectorAll('.qty-step-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const step    = parseInt(this.getAttribute('data-step') || '0', 10);
                const current = parseInt(qtyInput.value || '1', 10) || 1;
                qtyInput.value = Math.max(1, Math.min(getMax(), current + step));
            });
        });
        qtyInput.addEventListener('change', function () {
            const val = parseInt(this.value || '1', 10) || 1;
            this.value = Math.max(1, Math.min(getMax(), val));
        });
    }

    // Ücretsiz kargo mesajı: mevcut sepet + seçili varyant fiyatı x adet
    const shipBar = document.getElementById('shipBar');
    const fmtTL = (n) => new Intl.NumberFormat('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n) + ' ₺';
    function updateShip() {
        if (!shipBar) return;
        const limit = parseFloat(shipBar.dataset.limit) || 0;
        const cart  = parseFloat(shipBar.dataset.cart) || 0;
        const price = parseFloat(shipBar.dataset.price) || 0;
        const qty   = Math.max(1, parseInt((qtyInput && qtyInput.value) || '1', 10) || 1);
        const total = cart + price * qty;
        const left  = Math.max(0, limit - total);
        const text  = document.getElementById('shipBarText');
        const fill  = document.getElementById('shipBarFill');
        text.textContent = '';
        if (cart >= limit) {
            const b = document.createElement('strong'); b.textContent = 'Sepetiniz ücretsiz kargo kazandı.'; text.appendChild(b);
        } else if (left <= 0) {
            const b = document.createElement('strong'); b.textContent = 'Sepete eklediğinizde ücretsiz kargo kazanırsınız.'; text.appendChild(b);
        } else {
            const b = document.createElement('strong'); b.textContent = fmtTL(left);
            text.append('Sepete eklediğinizde ücretsiz kargoya ', b, ' kalır.');
        }
        shipBar.classList.toggle('is-won', left <= 0);
        if (fill) { const pct = Math.min(100, Math.round(total / limit * 100)); fill.style.setProperty('--p', pct + '%'); fill.style.setProperty('--pn', pct); }
    }
    if (qtyInput) {
        qtyInput.addEventListener('change', updateShip);
        stepper?.querySelectorAll('.qty-step-btn').forEach(b => b.addEventListener('click', updateShip));
    }

    // Sabit alt bar: ana "Sepete Ekle" ekrandan çıkınca belirir; ana formu gönderir (varyant + adet aynı kalır)
    const sticky    = document.getElementById('pdpSticky');
    const buyForm   = document.querySelector('.pdp__buyform');
    const mainAdd   = document.querySelector('.pdp__buyform .detail-add-btn');
    if (sticky && buyForm && mainAdd && 'IntersectionObserver' in window) {
        const stickyBtn = document.getElementById('stickyAddBtn');
        new IntersectionObserver(function (entries) {
            const hidden = !entries[0].isIntersecting && entries[0].boundingClientRect.top < 0;
            sticky.classList.toggle('is-visible', hidden);
            sticky.setAttribute('aria-hidden', hidden ? 'false' : 'true');
            if (stickyBtn) stickyBtn.tabIndex = hidden ? 0 : -1;
            document.body.classList.toggle('has-pdp-sticky', hidden);
        }).observe(mainAdd);
        stickyBtn?.addEventListener('click', function () {
            if (buyForm.requestSubmit) buyForm.requestSubmit(mainAdd); else mainAdd.click();
        });
    }

    // Hacim seçici: fiyat, eski fiyat, indirim, stok, adet sınırı ve gizli varyant alanı anında güncellenir
    const volSel = document.getElementById('volumeSelector');
    if (volSel) {
        const priceEl    = document.getElementById('detailPrice');
        const oldEl      = document.getElementById('detailOldPrice');
        const discEl     = document.getElementById('detailDiscount');
        const volBadge   = document.getElementById('detailVolumeBadge');
        const stockBadge = document.getElementById('detailStockBadge');
        const urgency    = document.getElementById('detailUrgency');
        const urgencyTxt = document.getElementById('detailUrgencyText');
        const volCurrent = document.getElementById('volumeCurrent');
        const variantIn  = document.getElementById('detailVariantId');
        const addBtn     = document.querySelector('.detail-add-btn');
        const stageTag   = document.querySelector('.gallery__badge');

        function applyStock(stock) {
            if (stockBadge) {
                stockBadge.classList.toggle('badge--success', stock > 0);
                stockBadge.classList.toggle('badge--danger', stock <= 0);
                stockBadge.textContent = stock > 0 ? 'Stokta var' : 'Tükendi';
            }
            if (urgency) {
                const low = stock > 0 && stock <= 3;
                urgency.hidden = !low;
                if (low && urgencyTxt) urgencyTxt.textContent = 'Son ' + stock + ' adet';
            }
        }

        volSel.querySelectorAll('.vol-option').forEach(opt => {
            opt.addEventListener('click', function () {
                if (this.disabled) return;
                const stock    = parseInt(this.getAttribute('data-stock') || '0', 10);
                const oldPrice = this.getAttribute('data-old') || '';
                const discount = this.getAttribute('data-discount') || '';

                volSel.querySelectorAll('.vol-option').forEach(o => {
                    o.classList.remove('is-selected');
                    o.setAttribute('aria-checked', 'false');
                });
                this.classList.add('is-selected');
                this.setAttribute('aria-checked', 'true');

                if (priceEl)    priceEl.textContent = this.getAttribute('data-price');
                if (oldEl)      { oldEl.textContent = oldPrice; oldEl.hidden = oldPrice === ''; }
                if (discEl)     { discEl.textContent = discount ? '-%' + discount : ''; discEl.hidden = !discount; }
                if (stageTag && stageTag.classList.contains('tag--amber')) {
                    stageTag.textContent = discount ? '-%' + discount : '';
                    stageTag.hidden = !discount;
                }
                if (volBadge)   volBadge.textContent = this.getAttribute('data-volume');
                if (volCurrent) volCurrent.textContent = this.getAttribute('data-volume');
                const stickyVol = document.getElementById('stickyVolume');
                const stickyPr  = document.getElementById('stickyPrice');
                const stickyBtn = document.getElementById('stickyAddBtn');
                if (stickyVol) stickyVol.textContent = this.getAttribute('data-volume');
                if (stickyPr)  stickyPr.textContent = this.getAttribute('data-price');
                if (stickyBtn) stickyBtn.disabled = stock <= 0;
                if (variantIn)  variantIn.value = this.getAttribute('data-variant-id');
                applyStock(stock);

                if (stepper && qtyInput) {
                    const max = Math.max(1, stock);
                    stepper.setAttribute('data-max', String(max));
                    qtyInput.setAttribute('max', String(max));
                    qtyInput.value = Math.max(1, Math.min(max, parseInt(qtyInput.value || '1', 10) || 1));
                }
                if (addBtn) {
                    addBtn.disabled = stock <= 0;
                    addBtn.classList.toggle('is-disabled', stock <= 0);
                }
                if (shipBar) {
                    shipBar.dataset.price = this.getAttribute('data-price-raw') || shipBar.dataset.price;
                    updateShip();
                }
            });
        });
    }

    if (!mainImg) return;

    const images = thumbBtns.length
        ? thumbBtns.map(b => b.getAttribute('data-img-src'))
        : [mainImg.getAttribute('src')];

    let currentIndex = 0;

    function goToSlide(idx) {
        if (!images.length) return;
        currentIndex = (idx + images.length) % images.length;
        const nextSrc = images[currentIndex];

        mainImg.style.opacity = '0.25';
        setTimeout(() => {
            mainImg.src = nextSrc;
            mainImg.style.opacity = '1';
        }, 85);

        if (lbImg) lbImg.src = nextSrc;

        const label = (currentIndex + 1) + ' / ' + images.length;
        if (counterEl) counterEl.textContent = label;
        if (lbCaption) lbCaption.textContent = label;

        thumbBtns.forEach((btn, i) => {
            const active = i === currentIndex;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
            if (active) {
                const thumbsBox = btn.parentElement;
                if (thumbsBox && thumbsBox.scrollWidth > thumbsBox.clientWidth) {
                    const targetLeft = btn.offsetLeft - (thumbsBox.clientWidth - btn.clientWidth) / 2;
                    thumbsBox.scrollTo({ left: Math.max(0, targetLeft), behavior: 'smooth' });
                }
            }
        });
    }

    thumbBtns.forEach((btn, i) => {
        btn.addEventListener('click', () => goToSlide(i));
    });

    prevBtn?.addEventListener('click', (e) => { e.stopPropagation(); goToSlide(currentIndex - 1); });
    nextBtn?.addEventListener('click', (e) => { e.stopPropagation(); goToSlide(currentIndex + 1); });

    // Tam ekran lightbox
    function openLightbox() {
        if (!lightbox) return;
        if (lbImg) lbImg.src = images[currentIndex];
        lightbox.classList.add('is-open');
        lightbox.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }

    function closeLightbox() {
        if (!lightbox) return;
        lightbox.classList.remove('is-open');
        lightbox.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    mainImg.addEventListener('click', openLightbox);
    zoomBtn?.addEventListener('click', (e) => { e.stopPropagation(); openLightbox(); });
    lbClose?.addEventListener('click', closeLightbox);
    lbPrev?.addEventListener('click', (e) => { e.stopPropagation(); goToSlide(currentIndex - 1); });
    lbNext?.addEventListener('click', (e) => { e.stopPropagation(); goToSlide(currentIndex + 1); });

    lightbox?.addEventListener('click', function (e) {
        if (e.target === lightbox) closeLightbox();
    });

    document.addEventListener('keydown', function (e) {
        if (lightbox?.classList.contains('is-open')) {
            if (e.key === 'Escape') closeLightbox();
            if (e.key === 'ArrowLeft') goToSlide(currentIndex - 1);
            if (e.key === 'ArrowRight') goToSlide(currentIndex + 1);
        }
    });

    // Mobilde parmakla kaydırma
    let touchStartX = 0;
    function attachSwipe(el) {
        if (!el || images.length < 2) return;
        el.addEventListener('touchstart', (e) => {
            touchStartX = e.changedTouches[0].screenX;
        }, { passive: true });
        el.addEventListener('touchend', (e) => {
            const diff = e.changedTouches[0].screenX - touchStartX;
            if (Math.abs(diff) > 45) {
                goToSlide(diff < 0 ? currentIndex + 1 : currentIndex - 1);
            }
        }, { passive: true });
    }
    attachSwipe(mainStage);
    attachSwipe(lightbox);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
