<?php
require_once __DIR__ . '/config/config.php';
$pageTitle       = 'VARENSA | Lüks Designer & Niş Parfüm Butiği';
$pageDescription = 'VARENSA’da Dior, Chanel, Tom Ford, Creed ve Parfums de Marly gibi seçkin designer ve niş parfümleri keşfedin. Orijinal ürün, sigortalı kargo, özenli paketleme.';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/product-card.php';

$stmt = $db->query("
    SELECT products.*, brands.name AS brand_name, categories.name AS category_name
    FROM products
    INNER JOIN brands ON products.brand_id = brands.id
    LEFT JOIN categories ON products.category_id = categories.id
    WHERE products.stock > 0
    ORDER BY products.is_featured DESC, products.id DESC
    LIMIT 10
");
$products = $stmt->fetchAll();


// Kime göre keşfet: kategoriler (Erkek / Kadın / Unisex) ve her birinin öne çıkan şişesi
$catRows = $db->query("
    SELECT c.id, c.name, COUNT(p.id) AS cnt
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id AND p.stock > 0
    GROUP BY c.id, c.name ORDER BY c.id ASC LIMIT 4
")->fetchAll();
$catImgStmt = $db->prepare("SELECT image FROM products WHERE category_id = ? AND stock > 0 AND image IS NOT NULL AND image <> '' ORDER BY is_featured DESC, created_at DESC LIMIT 1");
foreach ($catRows as &$cr) {
    $catImgStmt->execute([(int)$cr['id']]);
    $cr['image'] = (string)$catImgStmt->fetchColumn();
}
unset($cr);



// Kampanya kartları: admin > Site Ayarları > "Ana sayfa kampanya kartları" (promo_cards tablosu).
// Tablo henüz yoksa eski tek kart ayarları (settings: promo_*) okunur; yayında kart yoksa bölüm hiç çizilmez.
$promoSafeUrl = static fn(string $u): string => preg_match('~^(/(?!/)[^\s]*|https?://[^\s]+)$~i', $u) ? $u : '/koleksiyon';
try {
    $promoRows = $db->query("SELECT label, title, text, coupon_code, cta_text, cta_url, links FROM promo_cards WHERE is_active = 1 ORDER BY id DESC LIMIT 3")->fetchAll();
} catch (Throwable $e) {
    $promoRows = [];
    if (setting('promo_enabled', '1') !== '0') {
        $promoRows[] = [
            'label' => setting('promo_label', ''), 'title' => setting('promo_title', ''), 'text' => setting('promo_text', ''),
            'coupon_code' => setting('promo_coupon', ''), 'cta_text' => setting('promo_cta_text', ''),
            'cta_url' => setting('promo_cta_url', ''), 'links' => setting('promo_links', ''),
        ];
    }
}

$promoCards = [];
foreach ($promoRows as $pr) {
    // Kupon: '' = otomatik (en yeni aktif kupon), '__none' = gösterme, aksi halde seçilen kod
    $coupon = null;
    $chosen = trim((string)$pr['coupon_code']);
    if ($chosen !== '__none') {
        try {
            $cStmt = $db->prepare("SELECT code, discount_type, discount_value, min_order_amount FROM coupons
                WHERE is_active = 1 AND (expires_at IS NULL OR expires_at >= CURDATE()) AND (max_uses IS NULL OR used_count < max_uses)"
                . ($chosen !== '' ? " AND code = ?" : "") . " ORDER BY id DESC LIMIT 1");
            $cStmt->execute($chosen !== '' ? [$chosen] : []);
            $coupon = $cStmt->fetch() ?: null;
        } catch (Throwable $e) {
            $coupon = null;
        }
    }

    $title = trim((string)$pr['title']);
    if ($title === '') {
        $title = 'Seçkin parfümlerde özel fırsatlar';
        if ($coupon) {
            $dv = (float)$coupon['discount_value'];
            $title = $coupon['discount_type'] === 'percent'
                ? '%' . rtrim(rtrim(number_format($dv, 2, ',', ''), '0'), ',') . ' indirim sizi bekliyor'
                : money_try($dv) . ' indirim sizi bekliyor';
        }
    }
    $text = trim((string)$pr['text']);
    if ($text === '') {
        $text = $coupon
            ? 'Kodu sepette uygulayın' . ((float)$coupon['min_order_amount'] > 0 ? ' · ' . money_try($coupon['min_order_amount']) . ' üzeri siparişlerde' : '') . '.'
            : 'Designer ve niş parfümlerde sigortalı kargo ve özenli paketleme.';
    }

    // Etiket bağlantıları: "Etiket | /adres" satırları; boş = kategoriler, "-" = gizle
    $links    = [];
    $linksRaw = trim((string)$pr['links']);
    if ($linksRaw === '') {
        foreach ($catRows as $cr) {
            $links[] = [(string)$cr['name'], '/koleksiyon?category=' . (int)$cr['id']];
        }
    } elseif ($linksRaw !== '-') {
        foreach (preg_split('/\R/u', $linksRaw) ?: [] as $ln) {
            [$lbl, $url] = array_pad(array_map('trim', explode('|', $ln, 2)), 2, '');
            if ($lbl !== '' && $url !== '') {
                $links[] = [$lbl, $promoSafeUrl($url)];
            }
        }
    }

    $promoCards[] = [
        'label'   => trim((string)$pr['label']) ?: 'Özel Kampanya',
        'title'   => $title,
        'text'    => $text,
        'coupon'  => $coupon,
        'ctaText' => trim((string)$pr['cta_text']) ?: 'Koleksiyonu İncele',
        'ctaUrl'  => $promoSafeUrl(trim((string)$pr['cta_url']) ?: '/koleksiyon'),
        'links'   => $links,
    ];
}

// Özel gün kampanyası (admin > Özel Kampanyalar): en yeni yayındaki kampanya; tablo/kayıt yoksa hiçbir şey çizilmez
$campaign = null;
try {
    $campaign = $db->query("SELECT title, subtitle, badge, coupon_code, cta_text, cta_url, image FROM campaigns WHERE is_active = 1 ORDER BY id DESC LIMIT 1")->fetch() ?: null;
} catch (Throwable $e) {
    $campaign = null;
}
$heroImageFile = trim((string)setting('hero_image', ''));
if ($heroImageFile === '' && is_file(__DIR__ . '/assets/uploads/hero-banner.png')) {
    $heroImageFile = 'hero-banner.png';
}
$heroImageUrl = $heroImageFile !== '' ? '/assets/uploads/' . rawurlencode($heroImageFile) : '';
?>

<section class="hero">
    <div class="container hero__inner">
        <?php if ($heroImageUrl !== ''): ?>
            <a href="/koleksiyon" class="hero__frame" aria-label="Koleksiyonu keşfet">
                <img src="<?= e($heroImageUrl) ?>" alt="VARENSA vitrini: seçkin designer parfümler" width="1672" height="941" fetchpriority="high" decoding="async">
            </a>
        <?php endif; ?>
        <div class="hero__copy">
            <h1 class="hero__title"><?= e(setting('hero_title', 'İmzanızı Kokunuzla Bırakın')) ?></h1>
            <a href="/koleksiyon" class="btn btn--primary btn--lg">Koleksiyonu Keşfet</a>
        </div>
    </div>
</section>

<?php if ($campaign): ?>
<section class="section section--tight reveal">
    <div class="container">
        <article class="campaign<?= $campaign['image'] === '' ? ' campaign--plain' : '' ?>">
            <?php if ($campaign['image'] !== ''): ?>
                <div class="campaign__media">
                    <img src="/assets/uploads/<?= e($campaign['image']) ?>" alt="<?= e($campaign['title']) ?>" width="1600" height="900" loading="lazy" decoding="async">
                </div>
            <?php endif; ?>
            <div class="campaign__body">
                <?php if ($campaign['badge'] !== ''): ?>
                    <span class="campaign__badge"><?= e($campaign['badge']) ?></span>
                <?php endif; ?>
                <h2 class="campaign__title"><?= e($campaign['title']) ?></h2>
                <?php if ($campaign['subtitle'] !== ''): ?>
                    <p class="campaign__text"><?= e($campaign['subtitle']) ?></p>
                <?php endif; ?>
                <div class="campaign__actions">
                    <?php if ($campaign['coupon_code'] !== ''): ?>
                        <button type="button" class="promo__code" data-copy="<?= e($campaign['coupon_code']) ?>" aria-label="Kupon kodunu kopyala: <?= e($campaign['coupon_code']) ?>">
                            <span><?= e($campaign['coupon_code']) ?></span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>
                        </button>
                    <?php endif; ?>
                    <a href="<?= e($promoSafeUrl((string)$campaign['cta_url'])) ?>" class="btn btn--primary"><?= e($campaign['cta_text'] !== '' ? $campaign['cta_text'] : 'Fırsatları Gör') ?></a>
                </div>
            </div>
        </article>
    </div>
</section>
<?php endif; ?>

<?php if (!empty($catRows)): ?>
<section class="section section--tight reveal">
    <div class="container">
        <div class="section-head">
            <div class="section-head__text">
                <span class="eyebrow">Kime göre</span>
                <h2>Koleksiyonlar</h2>
            </div>
        </div>
        <div class="cat-grid">
            <?php foreach ($catRows as $cr): ?>
                <a href="/koleksiyon?category=<?= (int)$cr['id'] ?>" class="cat-card">
                    <div class="cat-card__text">
                        <h3><?= e($cr['name']) ?></h3>
                        <span class="cat-card__count"><?= (int)$cr['cnt'] ?> parfüm</span>
                    </div>
                    <?php if ($cr['image'] !== ''): ?>
                        <img src="/assets/uploads/<?= e($cr['image']) ?>" alt="" loading="lazy" decoding="async">
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="section section--tight reveal">
    <div class="container">
        <div class="section-head">
            <div class="section-head__text">
                <span class="eyebrow">Seçkin parfümler</span>
                <h2>Öne Çıkanlar</h2>
            </div>
            <?php if (!empty($products)): ?>
                <a href="/koleksiyon" class="link-arrow">Tümünü Gör</a>
            <?php endif; ?>
        </div>

        <?php if (empty($products)): ?>
            <div class="empty">
                <span class="empty__title">Vitrinde henüz öne çıkan parfüm yok</span>
                <a href="/koleksiyon" class="btn btn--primary">Koleksiyona Git</a>
            </div>
        <?php else: ?>
            <div class="pgrid pgrid--home">
                <?php foreach ($products as $p): ?>
                    <?= render_product_card($db, $p, '/') ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php foreach ($promoCards as $pc): ?>
<section class="section section--tight reveal">
    <div class="container">
        <div class="promo">
            <div class="promo__body">
                <span class="promo__label"><?= e($pc['label']) ?></span>
                <h2 class="promo__title"><?= e($pc['title']) ?></h2>
                <p class="promo__text"><?= e($pc['text']) ?></p>
                <?php if (!empty($pc['links'])): ?>
                    <div class="promo__links">
                        <?php foreach ($pc['links'] as [$plLabel, $plUrl]): ?>
                            <a href="<?= e($plUrl) ?>" class="promo__chip"><?= e($plLabel) ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="promo__action">
                <?php if ($pc['coupon']): ?>
                    <button type="button" class="promo__code" data-copy="<?= e($pc['coupon']['code']) ?>" aria-label="Kupon kodunu kopyala: <?= e($pc['coupon']['code']) ?>">
                        <span><?= e($pc['coupon']['code']) ?></span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>
                    </button>
                <?php endif; ?>
                <a href="<?= e($pc['ctaUrl']) ?>" class="btn btn--primary"><?= e($pc['ctaText']) ?></a>
            </div>
        </div>
    </div>
</section>
<?php endforeach; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
