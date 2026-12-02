<?php
$adminTitle = 'Markalar';
require_once __DIR__ . '/header.php';

function makeBrandSlug(string $text): string {
    $tr = ['ç','Ç','ğ','Ğ','ı','İ','ö','Ö','ş','Ş','ü','Ü'];
    $en = ['c','c','g','g','i','i','o','o','s','s','u','u'];
    $text = str_replace($tr, $en, $text);
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-');
}

$success = '';
$error = '';

// Düzenlenecek marka seçildiyse bilgilerini al
$editBrand = null;
if (isset($_GET['edit'])) {
    $editStmt = $db->prepare("SELECT * FROM brands WHERE id = ?");
    $editStmt->execute([(int)$_GET['edit']]);
    $editBrand = $editStmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Yeni Marka Ekle
    if ($action === 'add_brand') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            $error = 'Marka adı boş bırakılamaz.';
        } else {
            $slug = makeBrandSlug($name);
            $check = $db->prepare("SELECT id FROM brands WHERE slug = ?");
            $check->execute([$slug]);
            if ($check->fetch()) {
                $error = 'Bu marka zaten kayıtlı.';
            } else {
                $stmt = $db->prepare("INSERT INTO brands (name, slug) VALUES (?, ?)");
                $stmt->execute([$name, $slug]);
                $success = 'Marka başarıyla eklendi.';
            }
        }
    }

    // 2. Marka Güncelle
    if ($action === 'update_brand') {
        $id   = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            $error = 'Marka adı boş bırakılamaz.';
        } else {
            $slug = makeBrandSlug($name);
            $check = $db->prepare("SELECT id FROM brands WHERE slug = ? AND id != ?");
            $check->execute([$slug, $id]);
            if ($check->fetch()) {
                $error = 'Bu isimde başka bir marka zaten mevcut.';
            } else {
                $stmt = $db->prepare("UPDATE brands SET name = ?, slug = ? WHERE id = ?");
                $stmt->execute([$name, $slug, $id]);
                $success = 'Marka güncellendi.';
                $editBrand = null;
            }
        }
    }

    // 3. Marka Sil (Bağlı parfüm varsa engelle)
    if ($action === 'delete_brand') {
        $id = (int)($_POST['id'] ?? 0);
        $countStmt = $db->prepare("SELECT COUNT(*) FROM products WHERE brand_id = ?");
        $countStmt->execute([$id]);
        if ((int)$countStmt->fetchColumn() > 0) {
            $error = 'Bu markaya ait parfümler bulunduğu için silemezsin. Önce ilgili parfümlerin markasını değiştir veya sil.';
        } else {
            $stmt = $db->prepare("DELETE FROM brands WHERE id = ?");
            $stmt->execute([$id]);
            $success = 'Marka silindi.';
        }
    }
}

$brands = $db->query("
    SELECT b.*, COUNT(p.id) AS product_count
    FROM brands b
    LEFT JOIN products p ON p.brand_id = b.id
    GROUP BY b.id
    ORDER BY b.name ASC
")->fetchAll();
?>

<div class="page-head">
    <div>
        <h1>Marka Yönetimi</h1>
    </div>
</div>

<?php if ($success): ?><div class="alert alert--success" role="status"><?= e($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert--danger" role="alert"><?= e($error) ?></div><?php endif; ?>

<div class="grid-side">
    <section class="panel">
        <h2 class="panel__title"><?= $editBrand ? 'Markayı düzenle' : 'Yeni marka ekle' ?></h2>
        <form method="POST" class="stack">
            <input type="hidden" name="action" value="<?= $editBrand ? 'update_brand' : 'add_brand' ?>">
            <?php if ($editBrand): ?>
                <input type="hidden" name="id" value="<?= (int)$editBrand['id'] ?>">
            <?php endif; ?>

            <div class="field">
                <label class="field__label" for="name">Marka adı</label>
                <input type="text" id="name" name="name" class="input" placeholder="Örn: Xerjoff, Dior, Creed..." value="<?= e($editBrand['name'] ?? '') ?>" required>
            </div>

            <div class="cluster">
                <button type="submit" class="btn btn--primary"><?= $editBrand ? 'Değişiklikleri Kaydet' : '+ Marka Ekle' ?></button>
                <?php if ($editBrand): ?><a href="/admin/brands" class="btn btn--ghost">İptal</a><?php endif; ?>
            </div>
        </form>
    </section>

    <section class="panel panel--flush">
        <div class="panel__head" style="padding: var(--sp-5) var(--sp-5) 0">
            <h2 class="panel__title">Kayıtlı markalar (<?= count($brands) ?>)</h2>
        </div>
        <div class="table-wrap table-responsive" style="border: 0; border-radius: 0; background: none">
            <table class="table table--stack">
                <thead>
                    <tr><th>Marka</th><th>Slug</th><th>Parfüm</th><th class="actions">İşlem</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($brands as $b): ?>
                        <tr>
                            <td data-label="Marka"><strong lang="en"><?= e($b['name']) ?></strong></td>
                            <td data-label="Slug"><span class="muted-line"><?= e($b['slug']) ?></span></td>
                            <td data-label="Parfüm"><span class="badge <?= (int)$b['product_count'] > 0 ? 'badge--emerald' : '' ?>"><?= (int)$b['product_count'] ?></span></td>
                            <td class="actions">
                                <span class="row-actions">
                                    <a href="/admin/brands?edit=<?= (int)$b['id'] ?>" class="btn btn--outline btn--sm">Düzenle</a>
                                    <form method="POST" onsubmit="return confirm('Bu markayı silmek istediğine emin misin?');">
                                        <input type="hidden" name="action" value="delete_brand">
                                        <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                                        <button type="submit" class="btn btn--danger btn--sm">Sil</button>
                                    </form>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
