<?php
require_once __DIR__ . '/../config/config.php';

$cartCount = cart_count($db);

$currentScript = basename($_SERVER['PHP_SELF']);
$currentUri    = strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?') ?: '/';
$activeCatId   = ($currentScript === 'koleksiyon.php') ? (int)($_GET['category'] ?? 0) : -1;
$headerSearchQ = trim((string)($_GET['q'] ?? ''));

// Üst kategori şeridi için kategorileri çek
$navCategories = [];
try {
    $navCategories = $db->query("SELECT id, name FROM categories ORDER BY name ASC LIMIT 6")->fetchAll();
} catch (Throwable $e) {
    $navCategories = [];
}

// SEO, Open Graph ve yapısal veri
$siteName     = setting('site_name', 'VARENSA');
$defaultTitle = 'VARENSA | Lüks Designer & Niş Parfüm Butiği';
$defaultDesc  = setting('site_description', 'VARENSA ile zamansız, kalıcı ve seçkin lüks parfüm koleksiyonlarını keşfedin. Sigortalı ücretsiz kargo ve özenli paketleme.');

$privateTitles = [
    'sepet.php' => 'Alışveriş Sepeti', 'giris.php' => 'Giriş Yap', 'kayit.php' => 'Kayıt Ol',
    'hesabim.php' => 'Hesabım', 'siparislerim.php' => 'Siparişlerim', 'favoriler.php' => 'Favorilerim',
    'odeme.php' => 'Siparişi Tamamla',
];
if (empty($pageTitle) && isset($privateTitles[$currentScript])) {
    $pageTitle = $privateTitles[$currentScript];
}

if (!empty($pageTitle)) {
    $metaTitle = (stripos($pageTitle, $siteName) !== false) ? $pageTitle : ($pageTitle . ' | ' . $siteName);
} else {
    $metaTitle = $defaultTitle;
}

$metaDesc = !empty($pageDescription) ? $pageDescription : $defaultDesc;
$metaType = !empty($pageType) ? $pageType : 'website';

$baseUrl = site_base_url();

$noindexScripts = ['sepet.php', 'sepet-islem.php', 'odeme.php', 'hesabim.php', 'siparislerim.php', 'favoriler.php', 'giris.php', 'kayit.php', 'fatura.php', '404.php', 'cikis.php', 'sifre-sifirla.php', 'sifremi-unuttum.php'];
$metaRobots = !empty($pageRobots) ? $pageRobots : 'index, follow';
if (in_array($currentScript, $noindexScripts, true) || http_response_code() === 404) {
    $metaRobots = 'noindex, nofollow';
}

$canonicalPath  = preg_replace('/\.php$/', '', $currentUri);
$canonicalQuery = [];
if ($canonicalPath === '/index' || $canonicalPath === '') {
    $canonicalPath = '/';
}
if ($canonicalPath === '/urunler') {
    $canonicalPath = '/koleksiyon';
}
if ($currentScript === 'koleksiyon.php') {
    $canonicalPath = '/koleksiyon';
    $cCat   = (int)($_GET['category'] ?? 0);
    $cBrand = (int)($_GET['brand'] ?? 0);
    if ($cCat > 0) {
        $canonicalQuery['category'] = $cCat;
    } elseif ($cBrand > 0) {
        $canonicalQuery['brand'] = $cBrand;
    }
    $noindexParams = ['q', 'sort', 'min_price', 'max_price', 'concentration', 'note', 'in_stock', 'page'];
    foreach ($noindexParams as $np) {
        if (isset($_GET[$np]) && $_GET[$np] !== '') {
            $metaRobots = 'noindex, follow';
            break;
        }
    }
}
$canonicalUrl = $baseUrl . $canonicalPath . ($canonicalQuery ? '?' . http_build_query($canonicalQuery) : '');

$heroOgFile = trim((string)setting('hero_image', ''));
if ($heroOgFile === '' && is_file(__DIR__ . '/../assets/uploads/hero-banner.png')) {
    $heroOgFile = 'hero-banner.png';
}
$heroOgUrl = $heroOgFile !== '' ? '/assets/uploads/' . rawurlencode($heroOgFile) : '/assets/images/logo.png';

$metaImage = !empty($pageImage) ? $pageImage : $heroOgUrl;
if (strpos($metaImage, 'http://') !== 0 && strpos($metaImage, 'https://') !== 0) {
    $metaImage = $baseUrl . '/' . ltrim($metaImage, '/');
}

if ($currentScript === 'index.php') {
    $heroPreload = $heroOgUrl !== '/assets/images/logo.png' ? $heroOgUrl : '';
    $orgEmail = trim((string)setting('contact_email', ''));
    $orgPhone = trim((string)setting('contact_phone', ''));
    schema_add(array_filter([
        '@type'        => ['Organization', 'Store'],
        'name'         => 'VARENSA',
        'alternateName' => ['Varensa', 'VARENSA Parfüm'],
        'url'          => $baseUrl . '/',
        'logo'         => $baseUrl . '/assets/images/logo.png',
        'image'        => $baseUrl . '/assets/images/logo.png',
        'email'        => $orgEmail !== '' ? $orgEmail : 'info@varensa.com',
        'telephone'    => $orgPhone !== '' ? $orgPhone : null,
        'address'      => trim((string)setting('contact_address', '')) !== '' ? ['@type' => 'PostalAddress', 'streetAddress' => trim((string)setting('contact_address', '')), 'addressCountry' => 'TR'] : null,
    ], static fn($v) => $v !== null));
    schema_add([
        '@type'           => 'WebSite',
        'name'            => 'VARENSA',
        'alternateName'   => ['Varensa', 'VARENSA Parfüm'],
        'url'             => 'https://varensa.gt.tc/',
        'inLanguage'      => 'tr-TR',
        'potentialAction' => [
            '@type'       => 'SearchAction',
            'target'      => ['@type' => 'EntryPoint', 'urlTemplate' => $baseUrl . '/koleksiyon?q={search_term_string}'],
            'query-input' => 'required name=search_term_string',
        ],
    ]);
}

// Profil bilgisi (Üye veya Yönetici)
$isAdminLogged = isset($_SESSION['admin_id']);
$isUserLogged  = isset($_SESSION['user_id']);
$isLoggedIn    = $isAdminLogged || $isUserLogged;
$profileName   = trim((string)($isAdminLogged ? ($_SESSION['admin_name'] ?? 'Yönetici') : ($_SESSION['user_name'] ?? 'Hesabım')));
$profileInit   = mb_strtoupper(mb_substr($profileName, 0, 1, 'UTF-8'), 'UTF-8') ?: 'V';

$siteToasts = toast_collect();

$favCount  = ($isUserLogged && !$isAdminLogged) ? count(user_favorite_ids($db)) : 0;
$cssV      = static fn(string $file): int => (int)@filemtime(__DIR__ . '/../assets/css/' . $file);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($metaTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="/assets/images/favicon.svg">
    <link rel="apple-touch-icon" href="/assets/images/logo.png">
    <meta name="description" content="<?= e($metaDesc) ?>">
    <meta name="robots" content="<?= e($metaRobots) ?>">
    <meta name="application-name" content="VARENSA">
    <meta name="apple-mobile-web-app-title" content="VARENSA">
    <meta name="theme-color" content="#0A0B0D">
    <link rel="canonical" href="<?= e($canonicalUrl) ?>">

    <meta property="og:locale" content="tr_TR">
    <meta property="og:type" content="<?= e($metaType) ?>">
    <meta property="og:site_name" content="VARENSA">
    <meta property="og:title" content="<?= e($metaTitle) ?>">
    <meta property="og:description" content="<?= e($metaDesc) ?>">
    <meta property="og:url" content="<?= e($canonicalUrl) ?>">
    <meta property="og:image" content="<?= e($metaImage) ?>">
    <meta property="og:image:alt" content="<?= e($metaTitle) ?>">
<?php if (!empty($pagePrice)): ?>
    <meta property="product:price:amount" content="<?= e($pagePrice) ?>">
    <meta property="product:price:currency" content="TRY">
<?php endif; ?>

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($metaTitle) ?>">
    <meta name="twitter:description" content="<?= e($metaDesc) ?>">
    <meta name="twitter:image" content="<?= e($metaImage) ?>">

<?php if (!empty($heroPreload)): ?>
    <link rel="preload" as="image" href="<?= e($heroPreload) ?>" fetchpriority="high">
<?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;500;600&family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@400;500&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap">
    <link rel="stylesheet" href="/assets/css/core.css?v=<?= $cssV('core.css') ?>">
    <link rel="stylesheet" href="/assets/css/store.css?v=<?= $cssV('store.css') ?>">
    <script>document.documentElement.classList.add('js');</script>
<?= schema_render() ?></head>
<body class="ui-store">
<a class="skip-link" href="#main">Ana içeriğe geç</a>

<div class="site-header" id="siteHeader" role="banner">
    <div class="container site-header__bar">
        <button type="button" class="icon-btn mobile-nav-toggle" id="siteNavToggle" aria-label="Menüyü aç" aria-expanded="false" aria-controls="mobileDrawer">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="7" x2="20" y2="7"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="17" x2="14" y2="17"/></svg>
        </button>

        <a href="/" class="brand" aria-label="<?= e($siteName) ?> ana sayfa"><?= e($siteName) ?></a>

        <nav class="site-nav" aria-label="Ana menü">
            <a href="/koleksiyon" class="site-nav__link <?= ($currentScript === 'koleksiyon.php' && $activeCatId === 0) ? 'is-active' : '' ?>">Koleksiyon</a>
            <?php foreach ($navCategories as $nc): ?>
                <a href="/koleksiyon?category=<?= (int)$nc['id'] ?>" class="site-nav__link <?= $activeCatId === (int)$nc['id'] ? 'is-active' : '' ?>"><?= e($nc['name']) ?></a>
            <?php endforeach; ?>
            <a href="/iletisim" class="site-nav__link <?= $currentScript === 'iletisim.php' ? 'is-active' : '' ?>">İletişim</a>
        </nav>

        <form action="/koleksiyon" method="GET" class="site-search" role="search">
            <input type="search" name="q" class="site-search__input" value="<?= e($headerSearchQ) ?>" placeholder="Parfüm, marka veya nota ara" aria-label="Parfüm ara" autocomplete="off">
            <button type="submit" class="site-search__submit" aria-label="Ara">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7.5"/><line x1="20.5" y1="20.5" x2="16.4" y2="16.4"/></svg>
            </button>
        </form>

        <div class="site-actions">
            <?php if ($isUserLogged && !$isAdminLogged): ?>
                <a href="/favoriler" class="icon-btn <?= $currentScript === 'favoriler.php' ? 'is-active' : '' ?>" aria-label="Favorilerim" title="Favorilerim">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"/></svg>
                    <span class="count-badge icon-btn__count" data-count="fav"<?= $favCount > 0 ? '' : ' hidden' ?>><?= $favCount ?></span>
                </a>
            <?php endif; ?>

            <a href="/sepet" class="icon-btn <?= $currentScript === 'sepet.php' ? 'is-active' : '' ?>" aria-label="Sepetim" title="Sepetim">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                <span class="count-badge icon-btn__count" data-count="cart"<?= $cartCount > 0 ? '' : ' hidden' ?>><?= $cartCount ?></span>
            </a>

            <?php if ($isLoggedIn): ?>
                <div class="profile-dropdown-wrap" id="profileDropdownWrap">
                    <button type="button" class="profile-trigger" id="profileDropdownBtn" aria-expanded="false" aria-haspopup="true">
                        <span class="avatar"><?= e($profileInit) ?></span>
                        <span class="profile-trigger__name"><?= e($profileName) ?></span>
                        <svg class="profile-trigger__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>

                    <div class="profile-menu" id="profileDropdownMenu" role="menu">
                        <div class="profile-menu__head">
                            <span class="label"><?= $isAdminLogged ? 'Yönetici hesabı' : 'Üye hesabı' ?></span>
                            <strong><?= e($profileName) ?></strong>
                        </div>
                        <?php if ($isAdminLogged): ?>
                            <a href="/admin/" class="profile-menu__item" role="menuitem">Yönetim Paneli</a>
                        <?php else: ?>
                            <a href="/hesabim" class="profile-menu__item" role="menuitem">Hesabım</a>
                            <a href="/siparislerim" class="profile-menu__item" role="menuitem">Siparişlerim</a>
                            <a href="/favoriler" class="profile-menu__item" role="menuitem">Favorilerim</a>
                        <?php endif; ?>
                        <a href="/cikis" class="profile-menu__item is-danger" role="menuitem">Çıkış Yap</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="site-auth">
                    <a href="/giris" class="btn btn--ghost btn--sm">Giriş Yap</a>
                    <a href="/kayit" class="btn btn--primary btn--sm">Kayıt Ol</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="drawer-overlay" id="mobileDrawerOverlay"></div>
<aside class="mobile-drawer theme-midnight" id="mobileDrawer" aria-hidden="true" aria-label="Menü">
    <div class="mobile-drawer__head">
        <span class="brand"><?= e($siteName) ?></span>
        <button type="button" class="icon-btn" id="mobileDrawerClose" aria-label="Menüyü kapat">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"/><line x1="18" y1="6" x2="6" y2="18"/></svg>
        </button>
    </div>

    <div class="mobile-drawer__body">
        <form action="/koleksiyon" method="GET" class="mobile-drawer-search site-search" role="search">
            <input type="search" name="q" class="site-search__input" value="<?= e($headerSearchQ) ?>" placeholder="Parfüm veya marka ara" aria-label="Parfüm ara" autocomplete="off">
            <button type="submit" class="site-search__submit" aria-label="Ara">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7.5"/><line x1="20.5" y1="20.5" x2="16.4" y2="16.4"/></svg>
            </button>
        </form>

        <?php if ($isLoggedIn): ?>
            <div class="drawer-user">
                <span class="avatar"><?= e($profileInit) ?></span>
                <div><strong><?= e($profileName) ?></strong><span><?= $isAdminLogged ? 'Yönetici hesabı' : 'Üye hesabı' ?></span></div>
            </div>
        <?php endif; ?>

        <span class="label drawer-group">Mağaza</span>
        <a href="/" class="drawer-link <?= $currentScript === 'index.php' ? 'is-active' : '' ?>">Ana Sayfa</a>
        <a href="/koleksiyon" class="drawer-link <?= ($currentScript === 'koleksiyon.php' && $activeCatId === 0) ? 'is-active' : '' ?>">Tüm Koleksiyon</a>
        <?php foreach ($navCategories as $nc): ?>
            <a href="/koleksiyon?category=<?= (int)$nc['id'] ?>" class="drawer-link <?= $activeCatId === (int)$nc['id'] ? 'is-active' : '' ?>"><?= e($nc['name']) ?></a>
        <?php endforeach; ?>
        <a href="/iletisim" class="drawer-link <?= $currentScript === 'iletisim.php' ? 'is-active' : '' ?>">İletişim</a>

        <span class="label drawer-group">Hesap</span>
        <?php if ($isAdminLogged): ?>
            <a href="/admin/" class="drawer-link">Yönetim Paneli</a>
            <a href="/cikis" class="drawer-link is-danger">Çıkış Yap</a>
        <?php elseif ($isUserLogged): ?>
            <a href="/hesabim" class="drawer-link <?= $currentScript === 'hesabim.php' ? 'is-active' : '' ?>">Hesabım</a>
            <a href="/siparislerim" class="drawer-link <?= $currentScript === 'siparislerim.php' ? 'is-active' : '' ?>">Siparişlerim</a>
            <a href="/favoriler" class="drawer-link <?= $currentScript === 'favoriler.php' ? 'is-active' : '' ?>">Favorilerim</a>
            <a href="/cikis" class="drawer-link is-danger">Çıkış Yap</a>
        <?php else: ?>
            <div class="drawer-auth">
                <a href="/giris" class="btn btn--outline">Giriş Yap</a>
                <a href="/kayit" class="btn btn--primary">Kayıt Ol</a>
            </div>
        <?php endif; ?>
    </div>
</aside>

<div class="toast-stack" id="toastStack" role="region" aria-label="Bildirimler" aria-live="polite"></div>
<script>
window.VarensaToast = (function () {
    var stack = document.getElementById('toastStack');
    var DURATION = 3500;
    function show(opts) {
        if (!stack || !opts || !opts.message) return null;
        var type = ['success', 'warning', 'error'].indexOf(opts.type) > -1 ? opts.type : 'success';
        var el = document.createElement('div');
        el.className = 'toast toast-' + type;
        el.setAttribute('role', type === 'error' ? 'alert' : 'status');

        var body = document.createElement('div');
        body.className = 'toast-body';
        var msg = document.createElement('span');
        msg.className = 'toast-msg';
        msg.textContent = opts.message;
        body.appendChild(msg);
        if (opts.action && opts.action.href && /^\/(?!\/)/.test(opts.action.href)) {
            var a = document.createElement('a');
            a.className = 'toast-action';
            a.href = opts.action.href;
            a.textContent = (opts.action.label || 'Görüntüle') + ' \u2192';
            body.appendChild(a);
        }
        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'toast-close';
        close.setAttribute('aria-label', 'Kapat');
        close.textContent = '\u00d7';

        var bar = document.createElement('span');
        bar.className = 'toast-timer';
        bar.style.animationDuration = DURATION + 'ms';

        el.appendChild(body);
        el.appendChild(close);
        el.appendChild(bar);
        stack.appendChild(el);
        while (stack.children.length > 4) stack.firstElementChild.remove();
        requestAnimationFrame(function () { el.classList.add('is-in'); });

        var timer = null;
        function dismiss() {
            clearTimeout(timer);
            el.classList.remove('is-in');
            el.classList.add('is-out');
            setTimeout(function () { el.remove(); }, 380);
        }
        function arm() { timer = setTimeout(dismiss, DURATION); }
        el.addEventListener('mouseenter', function () { clearTimeout(timer); el.classList.add('is-paused'); });
        el.addEventListener('mouseleave', function () { el.classList.remove('is-paused'); bar.style.animation = 'none'; void bar.offsetWidth; bar.style.animation = ''; bar.style.animationDuration = DURATION + 'ms'; arm(); });
        close.addEventListener('click', dismiss);
        arm();
        return el;
    }
    return { show: show };
})();
(function () {
    var flash = <?= json_encode($siteToasts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    function run() { flash.forEach(function (t, i) { setTimeout(function () { window.VarensaToast.show(t); }, i * 220); }); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
</script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const pWrap = document.getElementById('profileDropdownWrap');
    const pBtn  = document.getElementById('profileDropdownBtn');
    const pMenu = document.getElementById('profileDropdownMenu');

    if (pBtn && pMenu && pWrap) {
        pBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            const isOpen = pWrap.classList.toggle('is-open');
            pBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
        document.addEventListener('click', function (e) {
            if (!pWrap.contains(e.target)) {
                pWrap.classList.remove('is-open');
                pBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    const toggle  = document.getElementById('siteNavToggle');
    const drawer  = document.getElementById('mobileDrawer');
    const overlay = document.getElementById('mobileDrawerOverlay');
    const close   = document.getElementById('mobileDrawerClose');

    function setMobileMenu(open) {
        if (!drawer || !overlay) return;
        drawer.classList.toggle('is-open', open);
        overlay.classList.toggle('is-open', open);
        drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
        if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        document.documentElement.classList.toggle('mobile-menu-open', open);
        document.body.classList.toggle('mobile-menu-open', open);
    }

    toggle?.addEventListener('click', () => setMobileMenu(!drawer.classList.contains('is-open')));
    close?.addEventListener('click', () => setMobileMenu(false));
    overlay?.addEventListener('click', () => setMobileMenu(false));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            setMobileMenu(false);
            pWrap?.classList.remove('is-open');
        }
    });


    function attachSearchSuggest(input) {
        if (!input) return;
        const form = input.closest('form');
        if (!form) return;

        const panel = document.createElement('div');
        panel.className = 'search-suggest';
        panel.id = 'suggest-' + Math.random().toString(36).slice(2, 8);
        panel.setAttribute('role', 'listbox');
        panel.hidden = true;
        form.appendChild(panel);

        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', panel.id);
        input.setAttribute('aria-expanded', 'false');

        let timer = null, controller = null, active = -1, links = [], lastQuery = '';

        function el(tag, cls, text) {
            const n = document.createElement(tag);
            if (cls) n.className = cls;
            if (text !== undefined) n.textContent = text;
            return n;
        }
        function close() {
            panel.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            active = -1;
        }
        function setActive(i) {
            links.forEach((a, idx) => {
                a.classList.toggle('is-active', idx === i);
                a.setAttribute('aria-selected', idx === i ? 'true' : 'false');
            });
            active = i;
            if (i >= 0) {
                input.setAttribute('aria-activedescendant', links[i].id);
                links[i].scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }
        function render(data, q) {
            panel.textContent = '';
            links = [];
            active = -1;
            const moreUrl = '/koleksiyon?q=' + encodeURIComponent(q);

            if (!data.items.length) {
                panel.appendChild(el('div', 'suggest-empty', '"' + q + '" için öneri bulunamadı'));
                const all = el('a', 'suggest-more', 'Koleksiyonda ara \u2192');
                all.href = moreUrl;
                panel.appendChild(all);
            } else {
                if (data.fuzzy) panel.appendChild(el('div', 'suggest-note', 'Benzer sonuçlar'));
                data.items.forEach((it, idx) => {
                    const a = el('a', 'suggest-item');
                    a.href = it.url;
                    a.id = panel.id + '-o' + idx;
                    a.setAttribute('role', 'option');
                    a.setAttribute('aria-selected', 'false');

                    const thumb = el('span', 'suggest-thumb');
                    if (it.image) {
                        const img = document.createElement('img');
                        img.src = it.image;
                        img.alt = '';
                        img.loading = 'lazy';
                        thumb.appendChild(img);
                    }
                    const info = el('span', 'suggest-info');
                    const brand = el('span', 'suggest-brand', it.brand);
                    brand.lang = 'en';
                    info.appendChild(brand);
                    info.appendChild(el('span', 'suggest-name', it.name));
                    info.appendChild(el('span', 'suggest-meta', it.meta));

                    a.appendChild(thumb);
                    a.appendChild(info);
                    a.appendChild(el('span', 'suggest-price', it.price));
                    panel.appendChild(a);
                    links.push(a);
                });
                const more = el('a', 'suggest-more', 'Tüm sonuçları gör (' + data.total + ') \u2192');
                more.href = moreUrl;
                panel.appendChild(more);
            }
            panel.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }
        function fetchSuggest() {
            const q = input.value.trim();
            if (q.length < 2) { close(); return; }
            if (q === lastQuery && links.length) { panel.hidden = false; input.setAttribute('aria-expanded', 'true'); return; }
            lastQuery = q;
            if (controller) controller.abort();
            controller = new AbortController();
            fetch('/api/search-suggest?q=' + encodeURIComponent(q), {
                signal: controller.signal,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(r => r.ok ? r.json() : null)
            .then(d => { if (d && input.value.trim() === q) render(d, q); })
            .catch(err => { if (err.name !== 'AbortError') close(); });
        }

        input.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(fetchSuggest, 250);
        });
        input.addEventListener('focus', () => {
            if (input.value.trim().length >= 2) fetchSuggest();
        });
        input.addEventListener('keydown', (e) => {
            if (panel.hidden || !links.length) {
                if (e.key === 'ArrowDown' && input.value.trim().length >= 2) fetchSuggest();
                return;
            }
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                setActive((active + 1) % links.length);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                setActive(active <= 0 ? links.length - 1 : active - 1);
            } else if (e.key === 'Enter' && active >= 0) {
                e.preventDefault();
                window.location.href = links[active].href;
            } else if (e.key === 'Escape') {
                e.stopPropagation();
                close();
            }
        });
        document.addEventListener('click', (e) => {
            if (!form.contains(e.target)) close();
        });
        form.addEventListener('submit', close);
    }
    attachSearchSuggest(document.querySelector('.site-header .site-search__input'));
    attachSearchSuggest(document.querySelector('.mobile-drawer-search input'));
});
</script>
<script>
// Kaydırınca belirme
document.addEventListener('DOMContentLoaded', function () {
    var items = document.querySelectorAll('.reveal');
    if (!items.length) return;
    if (!('IntersectionObserver' in window)) { items.forEach(function (el) { el.classList.add('is-visible'); }); return; }
    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('is-visible'); io.unobserve(en.target); } });
    }, { rootMargin: '0px 0px -8% 0px' });
    items.forEach(function (el) { io.observe(el); });
});
</script>

<script src="/assets/js/shop.js?v=<?= (int)@filemtime(__DIR__ . '/../assets/js/shop.js') ?>" defer></script>
<main id="main">
