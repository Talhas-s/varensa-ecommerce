</main>
<?php
$trustStrip = [
    ['%100 Orijinal', '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/>'],
    ['Sigortalı Kargo', '<rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>'],
    ['Özenli Paketleme', '<polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/>'],
    ['Güvenli Ödeme', '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>'],
];
?>
<section class="trust-strip" aria-label="Güvence">
    <ul class="container trust-strip__list" role="list">
        <?php foreach ($trustStrip as [$tsTitle, $tsIcon]): ?>
            <li>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $tsIcon ?></svg>
                <span><?= e($tsTitle) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<div class="site-footer" role="contentinfo">
    <div class="container">
        <div class="footer-grid">
            <div class="footer-brand-col">
                <a href="/" class="brand footer-brand"><?= e(setting('site_name', 'VARENSA')) ?></a>
                <p>Seçkin designer ve niş parfüm butiği.</p>
            </div>
            <nav class="footer-col" aria-label="Koleksiyon">
                <h2 class="footer-heading">Koleksiyon</h2>
                <ul>
                    <li><a href="/koleksiyon">Tüm Parfümler</a></li>
                    <?php foreach (($navCategories ?? []) as $fc): ?>
                        <li><a href="/koleksiyon?category=<?= (int)$fc['id'] ?>"><?= e($fc['name']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>
            <nav class="footer-col" aria-label="Kurumsal">
                <h2 class="footer-heading">Kurumsal</h2>
                <ul>
                    <li><a href="/hakkimizda">Hakkımızda</a></li>
                    <li><a href="/mesafeli-satis-sozlesmesi">Mesafeli Satış Sözleşmesi</a></li>
                    <li><a href="/kvkk-gizlilik">KVKK ve Gizlilik</a></li>
                    <li><a href="/iade-kosullari">İade ve Değişim</a></li>
                    <li><a href="#" data-open-cookie-prefs>Çerez Tercihleri</a></li>
                </ul>
            </nav>
            <div class="footer-col">
                <h2 class="footer-heading">İletişim</h2>
                <ul>
                    <li><?= e(setting('contact_phone')) ?></li>
                    <li><?= e(setting('contact_email')) ?></li>
                    <li><?= e(setting('contact_address')) ?></li>
                    <li><a href="/iletisim" class="link-arrow">Bize yazın</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <span>&copy; <?= date('Y') ?> <?= e(setting('footer_text')) ?></span>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/cookie-banner.php'; ?>
</body>
</html>
