<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/product-card.php';

// Filtre parametrelerini al
$q             = trim($_GET['q'] ?? '');
$brandId       = (int)($_GET['brand'] ?? 0);
$categoryId    = (int)($_GET['category'] ?? 0);
$concentration = trim($_GET['concentration'] ?? '');
$note          = trim($_GET['note'] ?? '');
$minPrice      = ($_GET['min_price'] ?? '') !== '' ? max(0, (float)$_GET['min_price']) : null;
$maxPrice      = ($_GET['max_price'] ?? '') !== '' ? max(0, (float)$_GET['max_price']) : null;
$inStock       = isset($_GET['in_stock']) && $_GET['in_stock'] === '1';
$sort          = $_GET['sort'] ?? 'featured';
$isAjax        = isset($_GET['ajax']) && $_GET['ajax'] === '1';

// Dinamik WHERE koşulları
$where = ['p.stock > 0'];
$params = [];

$searchTokens = $q !== '' ? search_tokens($q) : [];

if ($brandId > 0) {
    $where[]  = "p.brand_id = ?";
    $params[] = $brandId;
}

if ($categoryId > 0) {
    $where[]  = "p.category_id = ?";
    $params[] = $categoryId;
}

if ($concentration !== '') {
    $where[]  = "p.concentration = ?";
    $params[] = $concentration;
}

if ($note !== '') {
    $noteLike = '%' . $note . '%';
    $where[]  = "(p.top_notes LIKE ? OR p.middle_notes LIKE ? OR p.base_notes LIKE ? OR p.accords LIKE ?)";
    array_push($params, $noteLike, $noteLike, $noteLike, $noteLike);
}

if ($minPrice !== null) {
    $where[]  = "p.price >= ?";
    $params[] = $minPrice;
}

if ($maxPrice !== null) {
    $where[]  = "p.price <= ?";
    $params[] = $maxPrice;
}

if ($inStock) {
    $where[] = "p.stock > 0";
}

// Sıralama seçenekleri
$orderByMap = [
    'featured'   => 'p.is_featured DESC, p.created_at DESC',
    'newest'     => 'p.created_at DESC',
    'price_asc'  => 'p.price ASC',
    'price_desc' => 'p.price DESC',
    'rating'     => 'avg_rating DESC, review_count DESC, p.created_at DESC',
];
$orderSql = $orderByMap[$sort] ?? $orderByMap['featured'];

// Ürünleri çek
$sql = "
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
";

if (!empty($where)) {
    $sql .= " WHERE " . implode(' AND ', $where);
}
$sql .= " ORDER BY " . $orderSql;

$stmt = $db->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

if ($q !== '' && !empty($searchTokens)) {
    $rank = search_rank($products, $searchTokens, $sort === 'featured' || !isset($orderByMap[$sort]));
    $products = $rank['rows'];
} elseif ($q !== '') {
    $products = [];
}
// Parfüm kartları HTML üreticisi
$renderProductsHtml = function (array $items) use ($db): string {
    if (empty($items)) {
        return '<div class="empty pgrid__empty"><span class="empty__title">Aradığınız kriterlere uygun parfüm bulunamadı</span>'
             . '<p>Filtreleri temizleyerek tüm koleksiyonu inceleyebilirsiniz.</p></div>';
    }
    $html = '';
    foreach ($items as $p) {
        $html .= render_product_card($db, $p, '/koleksiyon');
    }
    return $html;
};

// AJAX isteğiyse JSON döndür
if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'count' => count($products),
        'html'  => $renderProductsHtml($products),
    ]);
    exit;
}

// Dinamik filtre seçenekleri
$brands         = $db->query("SELECT id, name FROM brands ORDER BY name ASC")->fetchAll();
$categories     = $db->query("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll();
$concentrations = $db->query("SELECT DISTINCT concentration FROM products WHERE concentration IS NOT NULL AND concentration != '' ORDER BY concentration ASC")->fetchAll(PDO::FETCH_COLUMN);

$noteRows = $db->query("SELECT top_notes, middle_notes, base_notes, accords FROM products WHERE stock > 0")->fetchAll();
$notesMap = [];
foreach ($noteRows as $nr) {
    foreach (['top_notes', 'middle_notes', 'base_notes'] as $col) {
        if (empty($nr[$col])) continue;
        foreach (explode(',', $nr[$col]) as $part) {
            $clean = trim($part);
            if ($clean !== '') {
                $key = mb_strtolower($clean, 'UTF-8');
                if (!isset($notesMap[$key])) {
                    $notesMap[$key] = $clean;
                }
            }
        }
    }
}
asort($notesMap, SORT_LOCALE_STRING);
$allNotes = array_values($notesMap);

// Koku ailesi (akor) adları: ürünlerdeki akorlardan, renkli chip olarak listelenir
$accordMap = [];
foreach ($noteRows as $nr) {
    foreach ((array)json_decode((string)($nr['accords'] ?? ''), true) as $a) {
        $an = trim((string)($a['name'] ?? ''));
        if ($an !== '') {
            $accordMap[mb_strtolower($an, 'UTF-8')] = $an;
        }
    }
}
asort($accordMap, SORT_LOCALE_STRING);
$allAccords = array_values($accordMap);

$brandName    = '';
$categoryName = '';
foreach ($brands as $b) {
    if ((int)$b['id'] === $brandId) {
        $brandName = $b['name'];
    }
}
foreach ($categories as $c) {
    if ((int)$c['id'] === $categoryId) {
        $categoryName = $c['name'];
    }
}

$resultTotal = count($products);
$minListed   = $resultTotal > 0 ? min(array_map(fn($p) => (float)$p['price'], $products)) : 0;
$fromPrice   = $minListed > 0 ? number_format($minListed, 0, ',', '.') . ' ₺’den başlayan fiyatlarla' : 'uygun fiyatlarla';
$collectionH1 = 'Koleksiyon';

if ($q !== '') {
    $pageTitle       = seo_title('“' . mb_substr($q, 0, 30, 'UTF-8') . '” Parfüm Arama Sonuçları', ['Lüks Parfüm Butiği']);
    $pageDescription = seo_description('VARENSA koleksiyonunda “' . mb_substr($q, 0, 60, 'UTF-8') . '” aramasıyla eşleşen ' . $resultTotal . ' parfüm listeleniyor.', ['Designer ve niş parfümleri marka, nota ve fiyata göre filtreleyin.', 'Sigortalı kargo ile güvenle sipariş verin.']);
} elseif ($brandName !== '') {
    $collectionH1    = $brandName . ' Parfümleri';
    $pageTitle       = seo_title($brandName . ' Parfümleri ve Fiyatları', ['Lüks Parfüm Butiği', 'Parfüm Butiği']);
    $pageDescription = seo_description($brandName . ' parfümlerini VARENSA’da keşfedin: ' . $resultTotal . ' farklı koku ' . $fromPrice . ' sizi bekliyor.', ['Orijinal ürün garantisi, farklı ml seçenekleri ve sigortalı kargo.', 'Notalarına göre karşılaştırın, size en uygun kokuyu seçin.']);
} elseif ($categoryName !== '') {
    $collectionH1    = $categoryName;
    $pageTitle       = seo_title($categoryName . ' | Orijinal Parfüm Koleksiyonu', ['Lüks Butik']);
    $pageDescription = seo_description('VARENSA ' . $categoryName . ' koleksiyonunda ' . $resultTotal . ' seçkin parfüm ' . $fromPrice . ' sizi bekliyor.', ['Designer ve niş markalardan orijinal ürünler, farklı ml seçenekleri ve sigortalı kargo.', 'Marka, nota ve fiyata göre filtreleyin.']);
} else {
    $pageTitle       = seo_title('Parfüm Koleksiyonu: Designer & Niş Parfümler');
    $pageDescription = seo_description('VARENSA koleksiyonunda ' . $resultTotal . ' designer ve niş parfümü marka, kategori ve koku notalarına göre filtreleyin; ' . $fromPrice . ' orijinal parfüm.', ['Farklı ml seçenekleri, sigortalı kargo ve özenli paketleme.', 'Size en uygun imza kokuyu bugün keşfedin.']);
}

$crumbs = [['name' => 'Ana Sayfa', 'url' => site_base_url() . '/'], ['name' => 'Koleksiyon', 'url' => site_base_url() . '/koleksiyon']];
if ($brandName !== '' && $q === '') {
    $crumbs[] = ['name' => $brandName, 'url' => site_base_url() . '/koleksiyon?brand=' . $brandId];
} elseif ($categoryName !== '' && $q === '') {
    $crumbs[] = ['name' => $categoryName, 'url' => site_base_url() . '/koleksiyon?category=' . $categoryId];
}
schema_add([
    '@type'           => 'BreadcrumbList',
    'itemListElement' => array_map(fn($i, $c) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c['name'], 'item' => $c['url']], array_keys($crumbs), $crumbs),
]);

require_once __DIR__ . '/includes/header.php';
?>

<?php $heroTone = gender_tag($categoryName)['tone'] ?? 'midnight'; ?>
<section class="page-hero theme-<?= e($heroTone) ?>">
    <div class="container">
        <span class="eyebrow eyebrow--line">VARENSA Koleksiyon</span>
        <h1 class="t-title"><?= e($collectionH1) ?></h1>
    </div>
</section>

<section class="section section--tight collection-section">
    <div class="container">
        <?php if (!empty($categories)): ?>
            <div class="category-pills" role="group" aria-label="Kategori">
                <button type="button" class="cat-pill chip <?= $categoryId === 0 ? 'active' : '' ?>" data-cat="0">Tümü</button>
                <?php foreach ($categories as $c): $cg = gender_tag($c['name']); ?>
                    <button type="button"
                            class="cat-pill chip<?= $cg ? ' chip--' . e($cg['tone']) : '' ?> <?= $categoryId === (int)$c['id'] ? 'active' : '' ?>"
                            data-cat="<?= (int)$c['id'] ?>">
                        <?= e($c['name']) ?>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="collection-toolbar">
            <div class="collection-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7.5"/><line x1="20.5" y1="20.5" x2="16.4" y2="16.4"/></svg>
                <input type="text"
                       id="liveSearchInput"
                       class="input"
                       value="<?= e($q) ?>"
                       aria-label="Koleksiyonda ara"
                       placeholder="Parfüm, marka veya nota ara (örn: Le Male, Vanilya)">
                <span class="search-status-dot" id="searchSpinner" style="display:none;"></span>
                <button type="button" class="search-clear-btn" id="searchClearBtn" aria-label="Aramayı temizle" style="<?= $q !== '' ? '' : 'display:none;' ?>">&times;</button>
            </div>

            <div class="collection-toolbar__actions">
                <span class="collection-count"><strong id="resultCount"><?= count($products) ?></strong> parfüm</span>

                <select id="sortSelect" class="select input--sm" aria-label="Sıralama">
                    <option value="featured" <?= $sort === 'featured' ? 'selected' : '' ?>>Öne Çıkanlar</option>
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>En Yeniler</option>
                    <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Fiyat: Artan</option>
                    <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Fiyat: Azalan</option>
                    <option value="rating" <?= $sort === 'rating' ? 'selected' : '' ?>>En Yüksek Puan</option>
                </select>

                <button type="button" class="btn btn--outline btn--sm" id="openFilterDrawer">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="6" x2="20" y2="6"/><line x1="7" y1="12" x2="17" y2="12"/><line x1="10" y1="18" x2="14" y2="18"/></svg>
                    <span>Filtrele</span>
                    <span class="count-badge" id="activeFilterCount" style="display:none;">0</span>
                </button>
            </div>
        </div>

        <div class="active-filters-bar" id="activeFiltersBar" style="display:none;"></div>

        <h2 class="sr-only">Parfüm Listesi</h2>
        <div class="pgrid" id="productsGrid">
            <?= $renderProductsHtml($products) ?>
        </div>
    </div>
</section>

<div class="drawer-overlay" id="filterDrawerOverlay"></div>
<aside class="filter-drawer" id="filterDrawer" aria-hidden="true" aria-label="Filtreler">
    <div class="filter-drawer__head">
        <h2>Filtrele</h2>
        <button type="button" class="icon-btn" id="closeFilterDrawer" aria-label="Kapat">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"/><line x1="18" y1="6" x2="6" y2="18"/></svg>
        </button>
    </div>

    <form id="collectionFilterForm" class="filter-drawer__body" method="GET" action="/koleksiyon">
        <input type="hidden" name="category" id="categoryInput" value="<?= $categoryId > 0 ? $categoryId : '' ?>">

        <div class="field">
            <label class="field__label" for="brandSelect">Marka</label>
            <select name="brand" id="brandSelect" class="select filter-control">
                <option value="">Tüm Markalar</option>
                <?php foreach ($brands as $b): ?>
                    <option value="<?= (int)$b['id'] ?>" <?= $brandId === (int)$b['id'] ? 'selected' : '' ?>>
                        <?= e($b['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php if (!empty($concentrations)): ?>
            <div class="field">
                <label class="field__label" for="concentrationSelect">Konsantrasyon</label>
                <select name="concentration" id="concentrationSelect" class="select filter-control">
                    <option value="">Tümü</option>
                    <?php foreach ($concentrations as $conc): ?>
                        <option value="<?= e($conc) ?>" <?= $concentration === $conc ? 'selected' : '' ?>>
                            <?= e($conc) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <input type="hidden" name="note" id="noteInput" value="<?= e($note) ?>">

        <?php if (!empty($allAccords)): ?>
            <div class="field">
                <span class="field__label">Koku ailesi</span>
                <div class="chip-wrap">
                    <?php foreach ($allAccords as $n): ?>
                        <button type="button"
                                class="note-chip chip <?= e(scent_css($n)) ?> <?= mb_strtolower($note, 'UTF-8') === mb_strtolower($n, 'UTF-8') ? 'active' : '' ?>"
                                data-note="<?= e($n) ?>"><?= e($n) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($allNotes)): ?>
            <div class="field">
                <span class="field__label">Koku notası</span>
                <div class="chip-wrap chip-wrap--scroll">
                    <?php foreach ($allNotes as $n): ?>
                        <button type="button"
                                class="note-chip chip <?= e(scent_css($n)) ?> <?= mb_strtolower($note, 'UTF-8') === mb_strtolower($n, 'UTF-8') ? 'active' : '' ?>"
                                data-note="<?= e($n) ?>"><?= e($n) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="field">
            <span class="field__label">Fiyat aralığı (₺)</span>
            <div class="price-range-inputs">
                <input type="number" name="min_price" id="minPriceInput" class="input filter-price" placeholder="En az" aria-label="En düşük fiyat" min="0" step="50" value="<?= $minPrice !== null ? e((string)$minPrice) : '' ?>">
                <span aria-hidden="true">–</span>
                <input type="number" name="max_price" id="maxPriceInput" class="input filter-price" placeholder="En çok" aria-label="En yüksek fiyat" min="0" step="50" value="<?= $maxPrice !== null ? e((string)$maxPrice) : '' ?>">
            </div>
        </div>
    </form>

    <div class="filter-drawer__foot">
        <button type="button" id="resetFiltersBtn" class="btn btn--ghost">Temizle</button>
        <button type="button" id="applyDrawerBtn" class="btn btn--primary">
            Sonuçları Gör (<span id="drawerResultCount"><?= count($products) ?></span>)
        </button>
    </div>
</aside>

<script>
(function () {
    const form           = document.getElementById('collectionFilterForm');
    const searchInput    = document.getElementById('liveSearchInput');
    const sortSelect     = document.getElementById('sortSelect');
    const categoryInput  = document.getElementById('categoryInput');
    const brandSelect    = document.getElementById('brandSelect');
    const concSelect     = document.getElementById('concentrationSelect');
    const noteInput      = document.getElementById('noteInput');
    const minPriceInput  = document.getElementById('minPriceInput');
    const maxPriceInput  = document.getElementById('maxPriceInput');
    const inStockCheck   = document.getElementById('inStockCheck');

    const grid           = document.getElementById('productsGrid');
    const countEl        = document.getElementById('resultCount');
    const drawerCountEl  = document.getElementById('drawerResultCount');
    const spinner        = document.getElementById('searchSpinner');
    const searchClearBtn = document.getElementById('searchClearBtn');
    const activeBar      = document.getElementById('activeFiltersBar');
    const filterBadge    = document.getElementById('activeFilterCount');

    const drawer         = document.getElementById('filterDrawer');
    const overlay        = document.getElementById('filterDrawerOverlay');
    const openBtn        = document.getElementById('openFilterDrawer');
    const closeBtn       = document.getElementById('closeFilterDrawer');
    const applyBtn       = document.getElementById('applyDrawerBtn');
    const resetBtn       = document.getElementById('resetFiltersBtn');

    let debounceTimer    = null;
    let activeController = null;

    function openDrawer() {
        drawer.classList.add('open');
        overlay.classList.add('open');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }

    function closeDrawer() {
        drawer.classList.remove('open');
        overlay.classList.remove('open');
        drawer.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    openBtn.addEventListener('click', openDrawer);
    closeBtn.addEventListener('click', closeDrawer);
    applyBtn.addEventListener('click', closeDrawer);
    overlay.addEventListener('click', closeDrawer);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && drawer.classList.contains('open')) closeDrawer();
    });

    function buildQueryParams() {
        const params = new URLSearchParams();
        const qVal = searchInput.value.trim();
        if (qVal) params.set('q', qVal);

        const fd = new FormData(form);
        for (const [key, val] of fd.entries()) {
            if (typeof val === 'string' && val.trim() !== '') {
                params.set(key, val.trim());
            }
        }

        if (sortSelect.value && sortSelect.value !== 'featured') {
            params.set('sort', sortSelect.value);
        }
        return params;
    }

    function renderActiveFilters() {
        const chips = [];
        let drawerFilterCount = 0;

        if (brandSelect && brandSelect.value) {
            const label = brandSelect.options[brandSelect.selectedIndex].text;
            chips.push({ label: 'Marka: ' + label, clear: () => { brandSelect.value = ''; } });
            drawerFilterCount++;
        }
        if (concSelect && concSelect.value) {
            chips.push({ label: concSelect.value, clear: () => { concSelect.value = ''; } });
            drawerFilterCount++;
        }
        if (noteInput && noteInput.value) {
            chips.push({
                label: 'Nota: ' + noteInput.value,
                clear: () => {
                    noteInput.value = '';
                    document.querySelectorAll('.note-chip').forEach(b => b.classList.remove('active'));
                }
            });
            drawerFilterCount++;
        }
        if (minPriceInput.value || maxPriceInput.value) {
            const minTxt = minPriceInput.value ? minPriceInput.value + ' ₺' : '0 ₺';
            const maxTxt = maxPriceInput.value ? maxPriceInput.value + ' ₺' : '∞';
            chips.push({
                label: minTxt + ' – ' + maxTxt,
                clear: () => { minPriceInput.value = ''; maxPriceInput.value = ''; }
            });
            drawerFilterCount++;
        }
        if (inStockCheck && inStockCheck.checked) {
            chips.push({ label: 'Stokta Olanlar', clear: () => { inStockCheck.checked = false; } });
            drawerFilterCount++;
        }

        filterBadge.textContent = drawerFilterCount;
        filterBadge.style.display = drawerFilterCount > 0 ? 'inline-flex' : 'none';

        activeBar.innerHTML = '';
        if (chips.length === 0) {
            activeBar.style.display = 'none';
            return;
        }

        activeBar.style.display = 'flex';
        chips.forEach(item => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'chip active-filter-chip';
            btn.innerHTML = '<span></span><em>&times;</em>';
            btn.querySelector('span').textContent = item.label;
            btn.addEventListener('click', () => {
                item.clear();
                fetchFilteredProducts();
            });
            activeBar.appendChild(btn);
        });

        const clearAll = document.createElement('button');
        clearAll.type = 'button';
        clearAll.className = 'active-filter-clear';
        clearAll.textContent = 'Tümünü Temizle';
        clearAll.addEventListener('click', resetAllFilters);
        activeBar.appendChild(clearAll);
    }

    function fetchFilteredProducts() {
        renderActiveFilters();

        const params = buildQueryParams();
        const cleanQs = params.toString();
        window.history.replaceState({}, '', '/koleksiyon' + (cleanQs ? '?' + cleanQs : ''));

        params.set('ajax', '1');
        if (activeController) activeController.abort();
        activeController = new AbortController();

        if (spinner) spinner.style.display = 'block';
        grid.style.opacity = '0.55';

        fetch('/koleksiyon?' + params.toString(), {
            signal: activeController.signal,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => res.ok ? res.json() : null)
        .then(data => {
            if (!data) return;
            grid.innerHTML = data.html;
            countEl.textContent = data.count;
            if (drawerCountEl) drawerCountEl.textContent = data.count;
        })
        .catch(err => {
            if (err.name !== 'AbortError') console.error(err);
        })
        .finally(() => {
            if (spinner) spinner.style.display = 'none';
            grid.style.opacity = '1';
        });
    }

    function scheduleFetch(delay = 250) {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(fetchFilteredProducts, delay);
    }

    function resetAllFilters() {
        form.reset();
        searchInput.value = '';
        sortSelect.value = 'featured';
        categoryInput.value = '';
        if (noteInput) noteInput.value = '';
        document.querySelectorAll('.note-chip').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.cat-pill').forEach(p => {
            p.classList.toggle('active', p.getAttribute('data-cat') === '0');
        });
        fetchFilteredProducts();
    }

    // Hızlı kategori sekmeleri
    document.querySelectorAll('.cat-pill').forEach(pill => {
        pill.addEventListener('click', function () {
            const catId = this.getAttribute('data-cat');
            document.querySelectorAll('.cat-pill').forEach(p => p.classList.remove('active'));
            this.classList.add('active');
            categoryInput.value = catId === '0' ? '' : catId;
            fetchFilteredProducts();
        });
    });

    function toggleSearchClear() {
        if (!searchClearBtn) return;
        searchClearBtn.style.display = searchInput.value.trim() ? 'flex' : 'none';
    }

    searchInput.addEventListener('input', () => {
        toggleSearchClear();
        scheduleFetch(250);
    });

    if (searchClearBtn) {
        searchClearBtn.addEventListener('click', () => {
            searchInput.value = '';
            toggleSearchClear();
            searchInput.focus();
            fetchFilteredProducts();
        });
    }
    form.querySelectorAll('.filter-price').forEach(el => {
        el.addEventListener('input', () => scheduleFetch(350));
    });
    form.querySelectorAll('.filter-control').forEach(el => {
        el.addEventListener('change', fetchFilteredProducts);
    });
    sortSelect.addEventListener('change', fetchFilteredProducts);

    document.querySelectorAll('.note-chip').forEach(btn => {
        btn.addEventListener('click', function () {
            const val = this.getAttribute('data-note');
            const isActive = this.classList.contains('active');
            document.querySelectorAll('.note-chip').forEach(b => b.classList.remove('active'));
            if (isActive) {
                noteInput.value = '';
            } else {
                this.classList.add('active');
                noteInput.value = val;
            }
            fetchFilteredProducts();
        });
    });

    resetBtn.addEventListener('click', resetAllFilters);

    // İlk yüklemede URL'den gelen aktif filtreleri göster
    renderActiveFilters();
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>