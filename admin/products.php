<?php
$adminTitle = 'Parfümler';
require_once __DIR__ . '/header.php';

$success = $_GET['msg'] ?? '';
$error = '';

// Parfüm Silme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_product') {
    $deleteId = (int)($_POST['id'] ?? 0);

    // Önce görsel adını çek ki diskten de silelim
    $imgStmt = $db->prepare("SELECT image FROM products WHERE id = ?");
    $imgStmt->execute([$deleteId]);
    $oldImage = $imgStmt->fetchColumn();

    $galleryFiles = [];
    try {
        $galStmt = $db->prepare("SELECT image_path FROM product_images WHERE product_id = ?");
        $galStmt->execute([$deleteId]);
        $galleryFiles = $galStmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        $galleryFiles = [];
    }

    $delStmt = $db->prepare("DELETE FROM products WHERE id = ?");
    $delStmt->execute([$deleteId]);

    if ($delStmt->rowCount() > 0) {
        try {
            $db->prepare("DELETE FROM product_images WHERE product_id = ?")->execute([$deleteId]);
        } catch (Throwable $e) {
            // galeri tablosu yoksa sessizce devam et
        }
        $uploadBase = __DIR__ . '/../assets/uploads/';
        foreach (array_merge([$oldImage], $galleryFiles) as $fileName) {
            $fileName = basename((string)$fileName);
            if ($fileName !== '' && is_file($uploadBase . $fileName)) {
                @unlink($uploadBase . $fileName);
            }
        }
        $success = 'Parfüm başarıyla silindi.';
    } else {
        $error = 'Silinecek parfüm bulunamadı.';
    }
}

$search = trim((string)($_GET['q'] ?? ''));
$stokF  = in_array($_GET['stok'] ?? '', ['az', 'yok'], true) ? $_GET['stok'] : '';

$where  = [];
$params = [];
if ($search !== '') {
    $where[]  = "(p.name LIKE ? OR b.name LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($stokF === 'az') {
    $where[] = "p.stock <= 5";
} elseif ($stokF === 'yok') {
    $where[] = "p.stock <= 0";
}

$stmt = $db->prepare("
    SELECT p.*, b.name AS brand_name, c.name AS category_name
    FROM products p
    LEFT JOIN brands b ON p.brand_id = b.id
    LEFT JOIN categories c ON p.category_id = c.id
    " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
    ORDER BY p.id DESC
");
$stmt->execute($params);
$products = $stmt->fetchAll();

$stockCounts = $db->query("SELECT COUNT(*) AS total, SUM(stock <= 5) AS low, SUM(stock <= 0) AS out_cnt FROM products")->fetch();

$buildUrl = function (array $o = []) use ($search, $stokF): string {
    $q = array_filter(array_merge(['q' => $search, 'stok' => $stokF], $o), fn($v) => $v !== '' && $v !== null);
    return '/admin/products' . ($q ? '?' . http_build_query($q) : '');
};
?>

<div class="page-head">
    <div>
        <h1>Parfüm Yönetimi</h1>
    </div>
    <a href="/admin/product-form" class="btn btn--primary">+ Yeni Parfüm Ekle</a>
</div>

<?php if ($success): ?><div class="alert alert--success" role="status"><?= e($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert--danger" role="alert"><?= e($error) ?></div><?php endif; ?>

<div class="filter-bar">
    <nav class="filter-tabs" aria-label="Stok filtresi">
        <a href="<?= e($buildUrl(['stok' => ''])) ?>" class="chip<?= $stokF === '' ? ' is-active' : '' ?>">Tümü <span class="chip__count"><?= (int)$stockCounts['total'] ?></span></a>
        <a href="<?= e($buildUrl(['stok' => 'az'])) ?>" class="chip<?= $stokF === 'az' ? ' is-active' : '' ?>">Az stok <span class="chip__count"><?= (int)$stockCounts['low'] ?></span></a>
        <a href="<?= e($buildUrl(['stok' => 'yok'])) ?>" class="chip<?= $stokF === 'yok' ? ' is-active' : '' ?>">Tükenen <span class="chip__count"><?= (int)$stockCounts['out_cnt'] ?></span></a>
    </nav>

    <form method="GET" action="/admin/products" class="search-form" role="search">
        <?php if ($stokF !== ''): ?><input type="hidden" name="stok" value="<?= e($stokF) ?>"><?php endif; ?>
        <input type="search" name="q" class="input" value="<?= e($search) ?>" placeholder="Parfüm veya marka ara..." aria-label="Parfüm veya marka ara">
        <button type="submit" class="btn btn--primary">Ara</button>
        <?php if ($search !== ''): ?><a href="<?= e($buildUrl(['q' => ''])) ?>" class="btn btn--ghost">Sıfırla</a><?php endif; ?>
    </form>
</div>

<section class="panel panel--flush">
    <?php if (empty($products)): ?>
        <p class="empty-note">
            <?= ($search !== '' || $stokF !== '') ? 'Bu kriterlere uygun parfüm bulunamadı.' : 'Henüz parfüm eklenmemiş. Sağ üstteki "Yeni Parfüm Ekle" ile ilk parfümü ekleyebilirsiniz.' ?>
        </p>
    <?php else: ?>
        <div class="table-wrap table-responsive" style="border: 0; border-radius: 0; background: none">
            <table class="table table--stack">
                <thead>
                    <tr><th>Görsel</th><th>Parfüm &amp; marka</th><th>Kategori / hacim</th><th>Baskın akor</th><th class="num">Fiyat</th><th>Stok</th><th>Vitrin</th><th class="actions">İşlem</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $p):
                        $gender   = gender_tag($p['category_name'] ?? '');
                        $accords  = product_accords($p);
                        $lead     = $accords[0]['name'] ?? '';
                        $disc     = price_discount($p['price'], $p['old_price'] ?? null);
                        $stock    = (int)$p['stock'];
                    ?>
                        <tr>
                            <td data-label="Görsel">
                                <?php if (!empty($p['image'])): ?>
                                    <img src="/assets/uploads/<?= e($p['image']) ?>" alt="<?= e($p['name']) ?>" class="thumb" loading="lazy">
                                <?php else: ?>
                                    <span class="thumb thumb--empty">Yok</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Parfüm">
                                <span class="cell-title">
                                    <span class="cell-eyebrow" lang="en"><?= e($p['brand_name'] ?? '-') ?></span>
                                    <strong><?= e($p['name']) ?></strong>
                                    <span class="muted-line"><?= e($p['concentration']) ?></span>
                                </span>
                            </td>
                            <td data-label="Kategori / hacim">
                                <span class="cluster">
                                    <?php if ($gender): ?><span class="tag tag--<?= e($gender['tone']) ?>"><?= e($gender['label']) ?></span><?php endif; ?>
                                    <span class="badge"><?= e($p['volume']) ?></span>
                                </span>
                            </td>
                            <td data-label="Baskın akor">
                                <?php if ($lead !== ''): ?><span class="note <?= e(scent_css($lead, true)) ?>"><?= e($lead) ?></span><?php else: ?><span class="text-subtle">—</span><?php endif; ?>
                            </td>
                            <td data-label="Fiyat" class="num">
                                <span class="price-cell">
                                    <span class="price"><?= e(money_try($p['price'])) ?></span>
                                    <?php if ($disc): ?>
                                        <span class="cluster"><s class="price price--old"><?= e(money_try($p['old_price'])) ?></s><span class="tag tag--amber">-%<?= $disc ?></span></span>
                                    <?php endif; ?>
                                </span>
                            </td>
                            <td data-label="Stok">
                                <?php if ($stock <= 0): ?>
                                    <span class="badge badge--dot badge--danger">Tükendi</span>
                                <?php elseif ($stock <= 5): ?>
                                    <span class="badge badge--dot badge--warning">Son <?= $stock ?></span>
                                <?php else: ?>
                                    <span class="badge badge--dot badge--success"><?= $stock ?> adet</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Vitrin">
                                <?php if ((int)$p['is_featured'] === 1): ?>
                                    <span class="tag tag--gold">Öne çıkan</span>
                                <?php else: ?>
                                    <span class="text-subtle">Standart</span>
                                <?php endif; ?>
                            </td>
                            <td class="actions">
                                <span class="row-actions">
                                    <a href="/admin/product-form?id=<?= (int)$p['id'] ?>" class="btn btn--outline btn--sm">Düzenle</a>
                                    <form method="POST" onsubmit="return confirm('Bu parfümü silmek istediğine emin misin?');">
                                        <input type="hidden" name="action" value="delete_product">
                                        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                        <button type="submit" class="btn btn--danger btn--sm">Sil</button>
                                    </form>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/footer.php'; ?>
