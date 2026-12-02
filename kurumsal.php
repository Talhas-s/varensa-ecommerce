<?php
require_once __DIR__ . '/config/config.php';

$slug      = strtolower(trim((string)($_GET['sayfa'] ?? 'hakkimizda')));
$isModal   = isset($_GET['modal']) && $_GET['modal'] === '1';
$siteName  = function_exists('setting') ? setting('site_name', 'VARENSA') : 'VARENSA';
$sitePhone = function_exists('setting') ? setting('phone', '+90 500 000 00 00') : '+90 500 000 00 00';
$siteEmail = function_exists('setting') ? setting('email', 'info@varensa.com') : 'info@varensa.com';

$legalPages = [
    'hakkimizda' => [
        'title'       => 'Hakkımızda',
        'eyebrow'     => 'MARKA HİKAYESİ',
        'description' => $siteName . ' niş ve designer parfüm koleksiyonu, orijinallik standartları ve koku kürasyonu.',
        'updated'     => 'Kasım 2026',
        'sections'    => [
            [
                'heading' => 'Seçkin Koku Kürasyonu',
                'body'    => $siteName . ', kalıcılığı, nota dengesi ve karakteriyle öne çıkan designer ve niş parfümleri tek çatı altında buluşturan modern bir parfümeri platformudur. Koleksiyondaki her koku; üst, orta ve dip notalarıyla şeffaf biçimde sunulur.',
                'list'    => [
                    'Nota bazlı akıllı filtreleme ve benzer koku profili eşleştirmesi',
                    'Isı ve ışık kontrollü depolama standartlarıyla korunan orijinal stok',
                    'Siparişten teslimata kadar şeffaf süreç takibi ve anlık dijital fiş'
                ]
            ],
            [
                'heading' => 'Kalite ve Güven Politikamız',
                'body'    => 'Tüm ürünler yetkili tedarik zincirinden temin edilir. Ambalaj bütünlüğü bozulmamış, seri numarası doğrulanabilir ürünler özel koruyucu kutularda gönderilir.'
            ]
        ]
    ],
    'mesafeli-satis-sozlesmesi' => [
        'title'       => 'Mesafeli Satış Sözleşmesi',
        'eyebrow'     => 'YASAL METİN',
        'description' => '6502 Sayılı Tüketicinin Korunması Hakkında Kanun kapsamında mesafeli satış sözleşmesi.',
        'updated'     => 'Kasım 2026',
        'sections'    => [
            [
                'heading' => '1. Taraflar ve Sözleşmenin Konusu',
                'body'    => 'İşbu sözleşme, Alıcı\'nın ' . $siteName . ' internet sitesi üzerinden elektronik ortamda sipariş verdiği parfüm ve kozmetik ürünlerinin satışı, bedelinin ödenmesi ve teslimine ilişkin tarafların hak ve yükümlülüklerini düzenler.'
            ],
            [
                'heading' => '2. Teslimat Koşulları',
                'body'    => 'Sipariş edilen ürünler, stok onayının ardından yasal 30 günlük süreyi aşmamak kaydıyla Alıcı\'nın belirttiği adrese anlaşmalı kargo firması ile teslim edilir. Kargo takip bilgisi üye panelinden canlı izlenebilir.'
            ],
            [
                'heading' => '3. Cayma Hakkı ve Hijyen İstisnası',
                'body'    => 'Mesafeli Sözleşmeler Yönetmeliği\'nin 15/1-ç maddesi gereğince; tesliminden sonra dış jelatini, güvenlik bandı, mührü veya koruyucu ambalajı açılmış parfüm ve kozmetik ürünlerinde sağlık ve hijyen nedeniyle cayma hakkı kullanılamaz.'
            ]
        ]
    ],
    'kvkk-gizlilik' => [
        'title'       => 'KVKK ve Gizlilik Politikası',
        'eyebrow'     => 'VERİ GÜVENLİĞİ',
        'description' => '6698 Sayılı KVKK kapsamında kişisel verilerin işlenmesi, saklanması ve güvenliği.',
        'updated'     => 'Kasım 2026',
        'sections'    => [
            [
                'heading' => '1. İşlenen Veriler ve Amaç',
                'body'    => 'Üyelik oluşturma, sipariş yürütme, faturalandırma ve teslimat operasyonları için ad-soyad, e-posta, telefon, teslimat adresi ve işlem güvenliği kayıtları işlenir.'
            ],
            [
                'heading' => '2. Teknik Güvenlik Önlemleri',
                'body'    => 'Kişisel verileriniz güncel güvenlik standartlarıyla korunur:',
                'list'    => [
                    'Parolalar tek yönlü kriptografik hash (bcrypt/argon2) ile saklanır',
                    'Tüm veritabanı sorguları Prepared Statements (PDO) ile SQL enjeksiyonuna karşı korunur',
                    'Formlar CSRF doğrulaması ve Google reCAPTCHA katmanıyla güvence altına alınır'
                ]
            ],
            [
                'heading' => '3. Veri Sahibi Başvuru Hakları',
                'body'    => 'KVKK\'nın 11. maddesi kapsamındaki bilgi alma, düzeltme ve silme talepleriniz için ' . $siteEmail . ' adresine ulaşabilirsiniz.'
            ]
        ]
    ],
    'iade-kosullari' => [
        'title'       => 'İade ve Değişim Koşulları',
        'eyebrow'     => 'MÜŞTERİ DESTEK',
        'description' => 'Ambalajı açılmamış ürün iadesi, hasarlı kargo tutanağı ve geri ödeme süreci.',
        'updated'     => 'Kasım 2026',
        'sections'    => [
            [
                'heading' => '1. 14 Gün İçinde Koşulsuz İade',
                'body'    => 'Dış jelatini, koruma bandı ve orijinal kutusu açılmamış, yeniden satılabilir özelliğini kaybetmemiş ürünler teslim tarihinden itibaren 14 gün içinde iade edilebilir.'
            ],
            [
                'heading' => '2. Hasarlı veya Yanlış Teslimat',
                'body'    => 'Kargo taşıması sırasında kırılan, akma yapan veya hatalı gönderilen ürünlerde kargo görevlisine hasar tespit tutanağı tutturulması ve ' . $sitePhone . ' hattından bildirim yapılması halinde ücretsiz değişim sağlanır.'
            ],
            [
                'heading' => '3. Geri Ödeme Süresi',
                'body'    => 'Depo kontrolünden onaylanan iadelerin bedeli, kullanılan ödeme yöntemine bağlı olarak 3–7 iş günü içinde hesabınıza aktarılır.'
            ]
        ]
    ]
];

if (!isset($legalPages[$slug])) {
    http_response_code(404);
    $slug = 'hakkimizda';
}

$page = $legalPages[$slug];

if ($isModal) {
    header('Content-Type: text/html; charset=UTF-8');
    echo '<div class="legal-modal-inner">';
    echo '<div class="legal-modal-meta">Son güncelleme: ' . e($page['updated']) . '</div>';
    foreach ($page['sections'] as $sec) {
        echo '<h4>' . e($sec['heading']) . '</h4>';
        echo '<p>' . e($sec['body']) . '</p>';
        if (!empty($sec['list'])) {
            echo '<ul>';
            foreach ($sec['list'] as $li) {
                echo '<li>' . e($li) . '</li>';
            }
            echo '</ul>';
        }
    }
    echo '</div>';
    exit;
}

$pageTitle       = seo_title($page['title'], ['Lüks Designer & Niş Parfüm Butiği', 'Lüks Parfüm Butiği', 'Parfüm Butiği']);
$pageDescription = seo_description($page['description'], ['VARENSA ile güvenli, şeffaf ve özenli alışveriş deneyimi yaşayın.', 'Sorularınız için müşteri hizmetlerimize ulaşabilirsiniz.']);
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-hero theme-plum">
    <div class="container">
        <nav class="breadcrumb" aria-label="Sayfa yolu">
            <a href="/">Ana Sayfa</a>
            <span>Kurumsal</span>
            <span class="breadcrumb__current" aria-current="page"><?= e($page['title']) ?></span>
        </nav>
        <span class="eyebrow eyebrow--line"><?= e($page['eyebrow']) ?></span>
        <h1 class="t-title"><?= e($page['title']) ?></h1>
        <p class="lead"><?= e($page['description']) ?></p>
    </div>
</section>

<section class="section section--tight">
    <div class="container legal-grid">
        <aside class="legal-side">
            <nav class="legal-nav" aria-label="Kurumsal menü">
                <?php foreach ($legalPages as $key => $item): ?>
                    <a href="/<?= e($key) ?>" class="legal-nav__item <?= $slug === $key ? 'is-active' : '' ?>"<?= $slug === $key ? ' aria-current="page"' : '' ?>><?= e($item['title']) ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="card theme-emerald legal-support">
                <span class="label">Destek hattı</span>
                <p>Sipariş veya yasal süreçlerle ilgili sorularınız için bize doğrudan ulaşabilirsiniz.</p>
                <a href="/iletisim" class="btn btn--outline btn--sm">İletişime Geç</a>
            </div>
        </aside>

        <article class="legal-article">
            <p class="legal-article__meta">Belge: <strong><?= e($page['title']) ?></strong> &middot; Son güncelleme: <?= e($page['updated']) ?></p>

            <?php foreach ($page['sections'] as $sec): ?>
                <section class="legal-article__section">
                    <h2><?= e($sec['heading']) ?></h2>
                    <p><?= e($sec['body']) ?></p>
                    <?php if (!empty($sec['list'])): ?>
                        <ul>
                            <?php foreach ($sec['list'] as $li): ?>
                                <li><?= e($li) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </article>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
