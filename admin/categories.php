<?php
$adminTitle = 'Kategori Yönetimi';
require_once __DIR__ . '/header.php';

$msg = $_GET['msg'] ?? '';
$err = '';

// Tabloda slug sütunu var mı otomatik kontrol et
$hasSlug = (bool)$db->query("SHOW COLUMNS FROM categories LIKE 'slug'")->fetch();

function makeCategorySlug(string $text): string {
    $tr  = ['ç','Ç','ğ','Ğ','ı','İ','ö','Ö','ş','Ş','ü','Ü'];
    $en  = ['c','c','g','g','i','i','o','o','s','s','u','u'];
    $str = str_replace($tr, $en, trim($text));
    $str = strtolower($str);
    $str = preg_replace('/[^a-z0-9]+/', '-', $str);
    return trim($str, '-') ?: 'kategori-' . time();
}

// Kategori Silme
if (isset($_GET['sil'])) {
    csrf_require_get();
    $delId = (int)$_GET['sil'];
    if ($delId > 0) {
        $chk = $db->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
        $chk->execute([$delId]);
        $usedCount = (int)$chk->fetchColumn();

        if ($usedCount > 0) {
            $err = "Bu kategoriye bağlı {$usedCount} parfüm bulunuyor. Önce ürünlerin kategorisini değiştirin.";
        } else {
            $del = $db->prepare("DELETE FROM categories WHERE id = ?");
            $del->execute([$delId]);
            header('Location: /admin/categories?msg=' . urlencode('Kategori silindi.'));
            exit;
        }
    }
}

// Düzenleme için seçili kategori
$editCategory = null;
if (isset($_GET['duzenle'])) {
    $editId = (int)$_GET['duzenle'];
    $stmt = $db->prepare("SELECT * FROM categories WHERE id = ? LIMIT 1");
    $stmt->execute([$editId]);
    $editCategory = $stmt->fetch() ?: null;
}

// Ekleme veya Güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $catId = (int)($_POST['id'] ?? 0);
    $name  = trim($_POST['name'] ?? '');

    if ($name === '') {
        $err = 'Kategori adı boş bırakılamaz.';
    } else {
        $slug = makeCategorySlug($name);

        if ($catId > 0) {
            if ($hasSlug) {
                $stmt = $db->prepare("UPDATE categories SET name = ?, slug = ? WHERE id = ?");
                $stmt->execute([$name, $slug, $catId]);
            } else {
                $stmt = $db->prepare("UPDATE categories SET name = ? WHERE id = ?");
                $stmt->execute([$name, $catId]);
            }
            header('Location: /admin/categories?msg=' . urlencode('Kategori güncellendi.'));
            exit;
        } else {
            if ($hasSlug) {
                $stmt = $db->prepare("INSERT INTO categories (name, slug) VALUES (?, ?)");
                $stmt->execute([$name, $slug]);
            } else {
                $stmt = $db->prepare("INSERT INTO categories (name) VALUES (?)");
                $stmt->execute([$name]);
            }
            header('Location: /admin/categories?msg=' . urlencode('Yeni kategori eklendi.'));
            exit;
        }
    }
}

// Tüm kategorileri ürün sayılarıyla çek
$categories = $db->query("
    SELECT c.*, COUNT(p.id) AS product_count
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id
    GROUP BY c.id
    ORDER BY c.name ASC
")->fetchAll();
?>

<div class="page-head">
    <div>
        <h1>Kategori Yönetimi</h1>
    </div>
</div>

<?php if ($msg): ?><div class="alert alert--success" role="status"><?= e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert--danger" role="alert"><?= e($err) ?></div><?php endif; ?>

<div class="grid-side">
    <section class="panel">
        <h2 class="panel__title"><?= $editCategory ? 'Kategoriyi düzenle' : 'Yeni kategori ekle' ?></h2>

        <form method="POST" class="stack">
            <input type="hidden" name="id" value="<?= (int)($editCategory['id'] ?? 0) ?>">

            <div class="field">
                <label class="field__label" for="name">Kategori adı</label>
                <input type="text" id="name" name="name" class="input" value="<?= e($editCategory['name'] ?? '') ?>" placeholder="Örn: Niş Parfümler, Erkek, Unisex" required>
            </div>

            <div class="cluster">
                <button type="submit" class="btn btn--primary"><?= $editCategory ? 'Güncelle' : 'Kategori Ekle' ?></button>
                <?php if ($editCategory): ?><a href="/admin/categories" class="btn btn--ghost">İptal</a><?php endif; ?>
            </div>
        </form>
    </section>

    <section class="panel panel--flush">
        <div class="panel__head" style="padding: var(--sp-5) var(--sp-5) 0">
            <h2 class="panel__title">Mevcut kategoriler (<?= count($categories) ?>)</h2>
        </div>

        <?php if (empty($categories)): ?>
            <p class="empty-note">Henüz kategori eklenmemiş.</p>
        <?php else: ?>
            <div class="table-wrap table-responsive" style="border: 0; border-radius: 0; background: none">
                <table class="table table--stack">
                    <thead>
                        <tr><th>ID</th><th>Kategori</th><th>Parfüm sayısı</th><th class="actions">İşlem</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): $g = gender_tag($cat['name']); ?>
                            <tr>
                                <td data-label="ID">#<?= (int)$cat['id'] ?></td>
                                <td data-label="Kategori">
                                    <span class="cluster">
                                        <strong><?= e($cat['name']) ?></strong>
                                        <?php if ($g): ?><span class="tag tag--<?= e($g['tone']) ?>"><?= e($g['label']) ?></span><?php endif; ?>
                                    </span>
                                </td>
                                <td data-label="Parfüm sayısı"><span class="badge <?= (int)$cat['product_count'] > 0 ? 'badge--emerald' : '' ?>"><?= (int)$cat['product_count'] ?> ürün</span></td>
                                <td class="actions">
                                    <span class="row-actions">
                                        <a href="/admin/categories?duzenle=<?= (int)$cat['id'] ?>" class="btn btn--outline btn--sm">Düzenle</a>
                                        <a href="/admin/categories?sil=<?= (int)$cat['id'] ?>&<?= csrf_query() ?>" class="btn btn--danger btn--sm" onclick="return confirm('Bu kategoriyi silmek istediğinize emin misiniz?');">Sil</a>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
