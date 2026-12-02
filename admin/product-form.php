<?php
$editId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$adminTitle = $editId ? 'Parfümü Düzenle' : 'Yeni Parfüm Ekle';
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/_helpers.php';

$hasSeasons = admin_ensure_seasons_column($db);
$seasonKeys = ['ilkbahar' => 'İlkbahar', 'yaz' => 'Yaz', 'sonbahar' => 'Sonbahar', 'kis' => 'Kış'];

function makeProductSlug(string $text): string {
    $tr = ['ç','Ç','ğ','Ğ','ı','İ','ö','Ö','ş','Ş','ü','Ü'];
    $en = ['c','c','g','g','i','i','o','o','s','s','u','u'];
    $text = str_replace($tr, $en, $text);
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-');
}

$brands = $db->query("SELECT id, name FROM brands ORDER BY name ASC")->fetchAll();
$categories = $db->query("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll();

$product = [
    'brand_id'      => '',
    'category_id'   => '',
    'name'          => '',
    'concentration' => 'Eau de Parfum',
    'volume'        => '100 ml',
    'price'         => '',
    'stock'         => 10,
    'top_notes'     => '',
    'middle_notes'  => '',
    'base_notes'    => '',
    'accords'       => '[]',
    'description'   => '',
    'image'         => '',
    'is_featured'   => 1
];

$galleryImages = [];

if ($editId > 0) {
    $stmt = $db->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$editId]);
    $found = $stmt->fetch();
    if (!$found) {
        header('Location: /admin/products');
        exit;
    }
    $product = $found;

    $gStmt = $db->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
    $gStmt->execute([$editId]);
    $galleryImages = $gStmt->fetchAll();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $brandId       = (int)($_POST['brand_id'] ?? 0);
    $categoryId    = (int)($_POST['category_id'] ?? 0);
    $name          = trim($_POST['name'] ?? '');
    $concentration = trim($_POST['concentration'] ?? 'Eau de Parfum');
    $volume        = trim($_POST['volume'] ?? '');
    $price         = (float)str_replace(',', '.', $_POST['price'] ?? '0');
    $stock         = (int)($_POST['stock'] ?? 0);
    $topNotes      = trim($_POST['top_notes'] ?? '');
    $middleNotes   = trim($_POST['middle_notes'] ?? '');
    $baseNotes     = trim($_POST['base_notes'] ?? '');
    $description   = trim($_POST['description'] ?? '');
    $isFeatured    = isset($_POST['is_featured']) ? 1 : 0;
    $imageName     = $product['image'];

    // Akorları topla ve JSON formatına çevir
    $accordNames  = $_POST['accord_name'] ?? [];
    $accordLevels = $_POST['accord_level'] ?? [];
    $validLevels  = [100, 82, 65, 48, 32];
    $accordsArr   = [];

    $seenAccords  = [];

    for ($i = 0; $i < count($accordNames); $i++) {
        $aName = trim((string)($accordNames[$i] ?? ''));
        $aLevel = (int)($accordLevels[$i] ?? 65);
        if (!in_array($aLevel, $validLevels, true)) {
            // Eski/özel değerler kaybolmasın: en yakın standart seviyeye oturt
            $best = PHP_INT_MAX; $snap = 65;
            foreach ($validLevels as $vl) {
                if (abs($vl - $aLevel) < $best) { $best = abs($vl - $aLevel); $snap = $vl; }
            }
            $aLevel = $snap;
        }
        $aKey = mb_strtolower($aName, 'UTF-8');
        if ($aName !== '' && !isset($seenAccords[$aKey])) {
            $seenAccords[$aKey] = true;
            $accordsArr[] = ['name' => $aName, 'level' => $aLevel];
        }
    }
    $accordsJson = !empty($accordsArr) ? json_encode($accordsArr, JSON_UNESCAPED_UNICODE) : null;

    // Önerilen mevsimler: seçim akorlardan otomatik öneriyle aynıysa NULL (otomatik kalır), farklıysa açıkça saklanır
    $postedSeasons = array_values(array_intersect(array_keys($seasonKeys), array_map('strval', (array)($_POST['seasons'] ?? []))));
    $autoKeys      = array_map(fn($label) => (string)array_search($label, $seasonKeys, true), season_hint($accordsArr));
    $a = $postedSeasons; $b = $autoKeys; sort($a); sort($b);
    $seasonsValue = ($postedSeasons === [] || $a === $b) ? null : implode(',', $postedSeasons);

    $vIds    = (array)($_POST['variant_id'] ?? []);
    $vKeys   = (array)($_POST['variant_key'] ?? []);
    $vVols   = (array)($_POST['variant_volume'] ?? []);
    $vPrices = (array)($_POST['variant_price'] ?? []);
    $vStocks = (array)($_POST['variant_stock'] ?? []);
    $vOlds   = (array)($_POST['variant_old_price'] ?? []);
    $vDefKey = (string)($_POST['variant_default'] ?? '');
    $variantRows  = [];
    $variantError = '';
    $seenVolumes  = [];

    for ($i = 0; $i < count($vVols); $i++) {
        $vVol   = trim((string)$vVols[$i]);
        $vPrice = (float)str_replace(',', '.', (string)($vPrices[$i] ?? '0'));
        $vStock = (int)($vStocks[$i] ?? 0);
        $vOldRaw = trim((string)($vOlds[$i] ?? ''));
        $vOld    = $vOldRaw !== '' ? (float)str_replace(',', '.', $vOldRaw) : 0.0;
        if ($vVol === '' && $vPrice <= 0) {
            continue;
        }
        if (preg_match('/^\d+$/', $vVol)) {
            $vVol .= ' ml';
        }
        if ($vVol === '' || mb_strlen($vVol) > 30) {
            $variantError = 'Hacim alanı boş olamaz ve en fazla 30 karakter olabilir.';
        } elseif ($vPrice <= 0 || $vPrice > 9999999.99) {
            $variantError = '"' . $vVol . '" için geçerli bir fiyat girin.';
        } elseif ($vStock < 0) {
            $variantError = '"' . $vVol . '" için stok adedi negatif olamaz.';
        } elseif ($vOld > 0 && ($vOld <= $vPrice || $vOld > 9999999.99)) {
            $variantError = '"' . $vVol . '" için eski fiyat güncel fiyattan yüksek olmalıdır (indirimi kaldırmak için boş bırakın).';
        } elseif (isset($seenVolumes[mb_strtolower($vVol, 'UTF-8')])) {
            $variantError = '"' . $vVol . '" hacmi birden fazla kez girilmiş.';
        }
        $seenVolumes[mb_strtolower($vVol, 'UTF-8')] = true;
        $variantRows[] = [
            'id'     => (int)($vIds[$i] ?? 0),
            'key'    => (string)($vKeys[$i] ?? ('r' . $i)),
            'volume' => $vVol,
            'price'  => $vPrice,
            'stock'  => $vStock,
            'old_price' => $vOld > 0 ? $vOld : null,
        ];
    }

    if (empty($variantRows) && $volume !== '' && $price > 0) {
        $variantRows[] = ['id' => 0, 'key' => 'base', 'volume' => $volume, 'price' => $price, 'stock' => max(0, $stock), 'old_price' => null];
        $vDefKey = 'base';
    }

    $defaultRow = null;
    foreach ($variantRows as $vr) {
        if ($vr['key'] === $vDefKey) { $defaultRow = $vr; break; }
    }
    if (!$defaultRow && !empty($variantRows)) {
        $defaultRow = $variantRows[0];
        $vDefKey = $defaultRow['key'];
    }
    if ($defaultRow) {
        $volume = $defaultRow['volume'];
        $price  = $defaultRow['price'];
        $stock  = array_sum(array_column($variantRows, 'stock'));
    }

    if ($brandId <= 0 || $categoryId <= 0 || $name === '') {
        $error = 'Marka, kategori ve parfüm adı alanları zorunludur.';
    } elseif (empty($variantRows)) {
        $error = 'En az bir hacim seçeneği (hacim, fiyat ve stok) eklemelisiniz.';
    } elseif ($variantError !== '') {
        $error = $variantError;
    } elseif (count($variantRows) > 8) {
        $error = 'En fazla 8 hacim seçeneği ekleyebilirsiniz.';
    } elseif (mb_strlen($name) > 180) {
        $error = 'Parfüm adı en fazla 180 karakter olabilir.';
    } else {
        $uploadDir = __DIR__ . '/../assets/uploads/';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        // 0) Ana fotoğrafı kaldırma isteği
        if ($editId > 0 && !empty($_POST['remove_main_image']) && empty($_FILES['image']['name'])) {
            if (!empty($product['image']) && is_file($uploadDir . basename($product['image']))) {
                @unlink($uploadDir . basename($product['image']));
            }
            $imageName = '';
        }

        // 1) Ana Kapak Fotoğrafı Yükleme
        if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'webp'];

            if (!in_array($ext, $allowed, true)) {
                $error = 'Sadece JPG, JPEG, PNG veya WEBP formatında fotoğraf yükleyebilirsiniz.';
            } elseif ($_FILES['image']['size'] > 5 * 1024 * 1024) {
                $error = 'Fotoğraf boyutu en fazla 5 MB olabilir.';
            } elseif (!upload_is_real_image($_FILES['image']['tmp_name'])) {
                $error = 'Yüklenen dosya geçerli bir görsel değil.';
            } else {
                $newFileName = makeProductSlug($name) . '-' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadDir . $newFileName)) {
                    if ($editId > 0 && !empty($product['image']) && is_file($uploadDir . basename($product['image']))) {
                        @unlink($uploadDir . basename($product['image']));
                    }
                    $imageName = $newFileName;
                } else {
                    $error = 'Ana fotoğraf yüklenirken bir hata oluştu.';
                }
            }
        }
    }

    if ($error === '') {
        $baseSlug = makeProductSlug($name);
        $slug = $baseSlug;
        $slugCheck = $db->prepare("SELECT id FROM products WHERE slug = ? AND id != ?");
        $slugCheck->execute([$slug, $editId]);
        if ($slugCheck->fetch()) {
            $slug = $baseSlug . '-' . time();
        }

        if ($editId > 0) {
            $stmt = $db->prepare("
                UPDATE products SET
                    brand_id = ?, category_id = ?, name = ?, slug = ?, concentration = ?,
                    volume = ?, price = ?, stock = ?, top_notes = ?, middle_notes = ?,
                    base_notes = ?, accords = ?, description = ?, image = ?, is_featured = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $brandId, $categoryId, $name, $slug, $concentration,
                $volume, $price, $stock, $topNotes, $middleNotes,
                $baseNotes, $accordsJson, $description, $imageName, $isFeatured, $editId
            ]);
            $savedProductId = $editId;
        } else {
            $stmt = $db->prepare("
                INSERT INTO products
                    (brand_id, category_id, name, slug, concentration, volume, price, stock, top_notes, middle_notes, base_notes, accords, description, image, is_featured)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $brandId, $categoryId, $name, $slug, $concentration,
                $volume, $price, $stock, $topNotes, $middleNotes,
                $baseNotes, $accordsJson, $description, $imageName, $isFeatured
            ]);
            $savedProductId = (int)$db->lastInsertId();
        }

        $existingVariantIds = [];
        if ($editId > 0) {
            $exStmt = $db->prepare("SELECT id FROM product_variants WHERE product_id = ?");
            $exStmt->execute([$savedProductId]);
            $existingVariantIds = array_map('intval', $exStmt->fetchAll(PDO::FETCH_COLUMN));
        }
        $updVariant = $db->prepare("UPDATE product_variants SET volume = ?, price = ?, old_price = ?, stock = ?, is_default = ?, sort_order = ? WHERE id = ? AND product_id = ?");
        $insVariant = $db->prepare("INSERT INTO product_variants (product_id, volume, price, old_price, stock, is_default, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $keepIds = [];
        foreach ($variantRows as $order => $vr) {
            $isDef = ($vr['key'] === $vDefKey) ? 1 : 0;
            if ($vr['id'] > 0 && in_array($vr['id'], $existingVariantIds, true)) {
                $updVariant->execute([$vr['volume'], $vr['price'], $vr['old_price'], $vr['stock'], $isDef, $order + 1, $vr['id'], $savedProductId]);
                $keepIds[] = $vr['id'];
            } else {
                $insVariant->execute([$savedProductId, $vr['volume'], $vr['price'], $vr['old_price'], $vr['stock'], $isDef, $order + 1]);
                $keepIds[] = (int)$db->lastInsertId();
            }
        }
        if (!empty($keepIds)) {
            $ph = implode(',', array_fill(0, count($keepIds), '?'));
            $db->prepare("DELETE FROM product_variants WHERE product_id = ? AND id NOT IN ($ph)")->execute(array_merge([$savedProductId], $keepIds));
        }
        sync_product_from_variants($db, $savedProductId);
        if ($hasSeasons) {
            $db->prepare("UPDATE products SET seasons = ? WHERE id = ?")->execute([$seasonsValue, $savedProductId]);
        }

        $uploadDir = __DIR__ . '/../assets/uploads/';

        // 2) Silinmek istenen mevcut galeri fotoğraflarını kaldır
        if ($editId > 0 && !empty($_POST['delete_gallery_ids']) && is_array($_POST['delete_gallery_ids'])) {
            $delSel = $db->prepare("SELECT id, image_path FROM product_images WHERE id = ? AND product_id = ?");
            $delImg = $db->prepare("DELETE FROM product_images WHERE id = ? AND product_id = ?");
            foreach ($_POST['delete_gallery_ids'] as $gid) {
                $gid = (int)$gid;
                if ($gid <= 0) continue;
                $delSel->execute([$gid, $savedProductId]);
                $row = $delSel->fetch();
                if ($row) {
                    $filePath = $uploadDir . basename($row['image_path']);
                    if (is_file($filePath)) {
                        @unlink($filePath);
                    }
                    $delImg->execute([$gid, $savedProductId]);
                }
            }
        }

        // 3) Yeni Eklenen Çoklu Galeri Fotoğraflarını Kaydet (geçersiz dosyalar sayılır ve kullanıcıya bildirilir)
        $galleryRejected = 0;
        if (!empty($_FILES['gallery_images']['name'][0])) {
            $allowed  = ['jpg', 'jpeg', 'png', 'webp'];
            $insGal   = $db->prepare("INSERT INTO product_images (product_id, image_path, sort_order) VALUES (?, ?, ?)");
            $maxOrder = (int)$db->query("SELECT COALESCE(MAX(sort_order), 0) FROM product_images WHERE product_id = " . (int)$savedProductId)->fetchColumn();

            $fileCount = count($_FILES['gallery_images']['name']);
            for ($i = 0; $i < $fileCount; $i++) {
                if ($_FILES['gallery_images']['error'][$i] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $ext = strtolower(pathinfo($_FILES['gallery_images']['name'][$i], PATHINFO_EXTENSION));
                if (
                    $_FILES['gallery_images']['error'][$i] !== UPLOAD_ERR_OK
                    || $_FILES['gallery_images']['size'][$i] > 5 * 1024 * 1024
                    || !in_array($ext, $allowed, true)
                    || !upload_is_real_image($_FILES['gallery_images']['tmp_name'][$i])
                ) {
                    $galleryRejected++;
                    continue;
                }

                $galFileName = $baseSlug . '-gal-' . time() . '-' . $i . '-' . random_int(100, 999) . '.' . $ext;
                if (move_uploaded_file($_FILES['gallery_images']['tmp_name'][$i], $uploadDir . $galFileName)) {
                    $maxOrder++;
                    $insGal->execute([$savedProductId, $galFileName, $maxOrder]);
                }
            }
        }

        // Ana görsel yoksa (kaldırıldı / hiç yüklenmedi) ilk galeri görseli ana görsel olur; kartlar ve arama boş kalmaz
        if ($imageName === '' || $imageName === null) {
            $firstGal = $db->prepare("SELECT id, image_path FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1");
            $firstGal->execute([$savedProductId]);
            if ($fg = $firstGal->fetch()) {
                $db->prepare("UPDATE products SET image = ? WHERE id = ?")->execute([$fg['image_path'], $savedProductId]);
                $db->prepare("DELETE FROM product_images WHERE id = ? AND product_id = ?")->execute([$fg['id'], $savedProductId]);
            }
        }

        $msg = $editId > 0 ? 'Parfüm başarıyla güncellendi.' : 'Yeni parfüm başarıyla eklendi.';
        if ($galleryRejected > 0) {
            $msg .= ' ' . $galleryRejected . ' galeri dosyası geçersiz (JPG/PNG/WebP, en fazla 5 MB olmalı) olduğu için eklenmedi.';
        }
        header('Location: /admin/products?msg=' . urlencode($msg));
        exit;
    }
}

$variantRowsView = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['variant_volume'])) {
    $pvIds = (array)($_POST['variant_id'] ?? []);
    $pvKeys = (array)($_POST['variant_key'] ?? []);
    $pvPrices = (array)($_POST['variant_price'] ?? []);
    $pvStocks = (array)($_POST['variant_stock'] ?? []);
    $pvOlds = (array)($_POST['variant_old_price'] ?? []);
    $pvDef = (string)($_POST['variant_default'] ?? '');
    foreach ((array)$_POST['variant_volume'] as $i => $pvVol) {
        $k = (string)($pvKeys[$i] ?? ('r' . $i));
        $variantRowsView[] = ['id' => (int)($pvIds[$i] ?? 0), 'key' => $k, 'volume' => (string)$pvVol, 'price' => (string)($pvPrices[$i] ?? ''), 'stock' => (string)($pvStocks[$i] ?? ''), 'old_price' => (string)($pvOlds[$i] ?? ''), 'is_default' => ($k === $pvDef) ? 1 : 0];
    }
} elseif ($editId > 0) {
    foreach (product_variants($db, $editId) as $v) {
        $variantRowsView[] = ['id' => (int)$v['id'], 'key' => 'v' . (int)$v['id'], 'volume' => $v['volume'], 'price' => $v['price'], 'stock' => $v['stock'], 'old_price' => $v['old_price'] ?? '', 'is_default' => (int)$v['is_default']];
    }
} else {
    $variantRowsView[] = ['id' => 0, 'key' => 'n0', 'volume' => '100 ml', 'price' => '', 'stock' => 10, 'old_price' => '', 'is_default' => 1];
}
if (!empty($variantRowsView) && !array_filter($variantRowsView, fn($r) => $r['is_default'])) {
    $variantRowsView[0]['is_default'] = 1;
}

$existingAccords = json_decode($product['accords'] ?? '[]', true);
if (!is_array($existingAccords)) {
    $existingAccords = [];
}
?>

<div class="page-head">
    <div>
        <h1><?= $editId ? 'Parfümü Düzenle' : 'Yeni Parfüm Ekle' ?></h1>
    </div>
    <a href="/admin/products" class="btn btn--ghost">&larr; Listeye Dön</a>
</div>

<?php if ($error): ?><div class="alert alert--danger" role="alert"><?= e($error) ?></div><?php endif; ?>

<form method="POST" enctype="multipart/form-data" class="stack" style="--stack-gap: var(--sp-5)">

    <section class="panel">
        <h2 class="panel__title">Temel bilgiler</h2>
        <div class="form-grid form-grid--2">
            <div class="field">
                <label class="field__label" for="brand_id">Marka <span class="req">*</span></label>
                <select id="brand_id" name="brand_id" class="select" required>
                    <option value="">Marka seçin</option>
                    <?php foreach ($brands as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= (int)$product['brand_id'] === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="category_id">Kategori <span class="req">*</span></label>
                <select id="category_id" name="category_id" class="select" required>
                    <option value="">Kategori seçin</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (int)$product['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="name">Parfüm adı <span class="req">*</span></label>
                <input type="text" id="name" name="name" class="input" placeholder="Örn: Le Male Elixir" value="<?= e($product['name']) ?>" required>
            </div>

            <div class="field">
                <label class="field__label" for="concentration">Konsantrasyon</label>
                <select id="concentration" name="concentration" class="select">
                    <?php foreach (['Eau de Parfum', 'Extrait de Parfum', 'Parfum', 'Eau de Toilette', 'Elixir', 'Eau de Cologne'] as $t): ?>
                        <option value="<?= e($t) ?>" <?= $product['concentration'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">Hacim, fiyat ve indirim <span class="req text-danger">*</span></h2>
            </div>
        </div>

        <div class="alert">
            <span><strong>İndirim:</strong> Eski fiyat girerseniz vitrinde üstü çizili görünür ve indirim yüzdesi otomatik hesaplanır. Eski fiyat boşsa indirim yoktur.</span>
        </div>

        <div class="variants-box">
            <div id="variants-container">
                <?php foreach ($variantRowsView as $vr): $vKey = $vr['key']; ?>
                    <div class="variant-row">
                        <input type="hidden" name="variant_id[]" value="<?= (int)$vr['id'] ?>">
                        <input type="hidden" name="variant_key[]" value="<?= e($vKey) ?>">
                        <label class="vcell"><span class="vcell__label">Hacim</span><input type="text" name="variant_volume[]" class="input" placeholder="Örn: 100 ml" value="<?= e($vr['volume']) ?>"></label>
                        <label class="vcell"><span class="vcell__label">Güncel fiyat (₺)</span><input type="number" step="0.01" min="0" name="variant_price[]" class="input js-price" placeholder="Örn: 12000" value="<?= e($vr['price']) ?>"></label>
                        <label class="vcell"><span class="vcell__label">Eski fiyat (₺)</span><input type="number" step="0.01" min="0" name="variant_old_price[]" class="input js-old" placeholder="Örn: 14000" value="<?= e($vr['old_price']) ?>"></label>
                        <label class="vcell"><span class="vcell__label">Stok</span><input type="number" min="0" name="variant_stock[]" class="input" placeholder="Stok" value="<?= e($vr['stock']) ?>"></label>
                        <div class="vcell"><span class="vcell__label">İndirim</span><span class="variant-disc js-disc" aria-live="polite"></span></div>
                        <label class="variant-default"><input type="radio" name="variant_default" value="<?= e($vKey) ?>" <?= $vr['is_default'] ? 'checked' : '' ?>> <span>Varsayılan</span></label>
                        <button type="button" class="btn btn--danger btn--sm" onclick="removeVariantRow(this)">Sil</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <div><button type="button" class="btn btn--outline btn--sm" onclick="addVariantRow()">+ Hacim Ekle</button></div>
        </div>
    </section>

    <section class="panel">
        <h2 class="panel__title">Koku profili</h2>
        <div class="form-grid" style="grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr))">
            <div class="field">
                <label class="field__label" for="top_notes">Üst notalar</label>
                <input type="text" id="top_notes" name="top_notes" class="input" placeholder="Örn: Lavanta, Nane" value="<?= e($product['top_notes']) ?>">
            </div>
            <div class="field">
                <label class="field__label" for="middle_notes">Orta notalar</label>
                <input type="text" id="middle_notes" name="middle_notes" class="input" placeholder="Örn: Vanilya, Benzoin" value="<?= e($product['middle_notes']) ?>">
            </div>
            <div class="field">
                <label class="field__label" for="base_notes">Dip notalar</label>
                <input type="text" id="base_notes" name="base_notes" class="input" placeholder="Örn: Bal, Tonka, Tütün" value="<?= e($product['base_notes']) ?>">
            </div>
        </div>

        <div class="section-sep">
            <h3 class="field__label" style="margin-bottom: var(--sp-3)">Ana akorlar</h3>
            <?php
            $accordPresets = ['Vanilya', 'Tatlı', 'Bal', 'Amber', 'Aromatik', 'Lavanta', 'Tütün', 'Odunsu', 'Sıcak Baharatlı', 'Ferah Baharatlı', 'Narenciye', 'Ferah', 'Çiçeksi', 'Pudralı', 'Yeşil', 'Deri', 'Oud', 'Misk', 'Meyveli', 'Sucul'];
            $accordLevelOpts = [100 => 'Çok baskın', 82 => 'Baskın', 65 => 'Orta', 48 => 'Hafif', 32 => 'Alt ton'];
            ?>
            <div class="accord-picker" id="accordPicker" role="group" aria-label="Hızlı akor seç">
                <?php foreach ($accordPresets as $sg): ?>
                    <button type="button" class="chip <?= e(scent_css($sg, true)) ?>" data-accord="<?= e($sg) ?>"><?= e($sg) ?></button>
                <?php endforeach; ?>
            </div>
            <div id="accords-container">
                <?php foreach ($existingAccords as $acc):
                    $curLv = (int)($acc['level'] ?? 65);
                    $nearest = 65; $best = PHP_INT_MAX;
                    foreach (array_keys($accordLevelOpts) as $lv) { if (abs($lv - $curLv) < $best) { $best = abs($lv - $curLv); $nearest = $lv; } }
                ?>
                    <div class="accord-edit <?= e(scent_css((string)($acc['name'] ?? ''))) ?>">
                        <span class="accord-edit__dot" aria-hidden="true"></span>
                        <input type="text" name="accord_name[]" list="accordSuggestions" class="input js-accord-name" placeholder="Akor adı (örn: Vanilya)" aria-label="Akor adı" value="<?= e($acc['name'] ?? '') ?>">
                        <select name="accord_level[]" class="select" aria-label="Akor yoğunluğu">
                            <?php foreach ($accordLevelOpts as $lv => $lbl): ?>
                                <option value="<?= $lv ?>" <?= $nearest === $lv ? 'selected' : '' ?>><?= e($lbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="accord-edit__tools">
                            <button type="button" class="icon-btn" onclick="moveAccord(this, -1)" aria-label="Yukarı taşı">&#8593;</button>
                            <button type="button" class="icon-btn" onclick="moveAccord(this, 1)" aria-label="Aşağı taşı">&#8595;</button>
                            <button type="button" class="icon-btn" onclick="this.closest('.accord-edit').remove(); syncAccordPicker()" aria-label="Akoru sil">&times;</button>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="field__hint">Üstten akor seçin; yoğunluk vitrindeki sırayı, aynı yoğunlukta ise buradaki sıra belirler.</p>

            <datalist id="accordSuggestions">
                <?php foreach ($accordPresets as $sg): ?>
                    <option value="<?= e($sg) ?>">
                <?php endforeach; ?>
            </datalist>
        </div>

        <?php if ($hasSeasons):
            $autoSeasonKeys = array_map(fn($label) => (string)array_search($label, $seasonKeys, true), season_hint(product_accords(['accords' => json_encode($existingAccords ?: [], JSON_UNESCAPED_UNICODE)])));
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $selSeasons = array_values(array_intersect(array_keys($seasonKeys), array_map('strval', (array)($_POST['seasons'] ?? []))));
            } elseif (!empty($product['seasons'])) {
                $selSeasons = array_values(array_intersect(array_keys($seasonKeys), explode(',', (string)$product['seasons'])));
            } else {
                $selSeasons = $autoSeasonKeys;
            }
        ?>
        <div class="section-sep">
            <h3 class="field__label" style="margin-bottom: var(--sp-3)">Önerilen mevsimler</h3>
            <div class="pick-group" role="group" aria-label="Önerilen mevsimler">
                <?php foreach ($seasonKeys as $sk => $sl): ?>
                    <label class="pick"><input type="checkbox" name="seasons[]" value="<?= e($sk) ?>" <?= in_array($sk, $selSeasons, true) ? 'checked' : '' ?>><span><?= e($sl) ?></span></label>
                <?php endforeach; ?>
            </div>
            <p class="field__hint">Başlangıçta akorlara göre otomatik önerilir; seçimi değiştirirseniz ürün sayfasında sizin seçiminiz görünür.</p>
        </div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2 class="panel__title">Açıklama</h2>
        <div class="field">
            <label class="field__label" for="description">Parfüm açıklaması</label>
            <textarea id="description" name="description" class="textarea" placeholder="Parfümün karakterini, mevsimini ve kalıcılığını anlatan açıklama..."><?= e($product['description']) ?></textarea>
        </div>
    </section>

    <section class="panel">
        <h2 class="panel__title">Görseller</h2>

        <div class="dropzone" id="mainDropzone">
            <strong class="field__label">Ana vitrin fotoğrafı</strong>
            <input type="file" name="image" id="mainImageInput" accept=".jpg,.jpeg,.png,.webp" hidden>
            <input type="hidden" name="remove_main_image" id="removeMainImageInput" value="0">
            <div class="dropzone__bar">
                <button type="button" id="addMainImageBtn" class="btn btn--outline btn--sm">+ Fotoğraf Ekle</button>
                <span id="mainImageStatus" class="panel__hint"></span>
            </div>
            <div class="thumb-grid" id="mainImagePreviewWrap">
                <?php if (!empty($product['image'])): ?>
                    <div class="thumb-card" id="mainImageCard">
                        <img src="/assets/uploads/<?= e($product['image']) ?>" alt="Ana görsel">
                        <button type="button" class="btn btn--danger btn--sm" onclick="removeMainImage()">Sil</button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="dropzone section-sep" id="galleryDropzone">
            <strong class="field__label">Ek galeri fotoğrafları</strong>
            <input type="file" name="gallery_images[]" id="galleryRealInput" multiple hidden>
            <input type="file" id="galleryPickerInput" accept=".jpg,.jpeg,.png,.webp" multiple hidden>
            <div id="deletedGalleryInputs"></div>
            <div class="dropzone__bar">
                <button type="button" id="addGalleryBtn" class="btn btn--outline btn--sm">+ Fotoğraf Ekle</button>
                <span id="galleryPendingCount" class="panel__hint"></span>
            </div>
            <div class="thumb-grid" id="galleryPreviewGrid">
                <?php foreach ($galleryImages as $gi): ?>
                    <div class="thumb-card">
                        <img src="/assets/uploads/<?= e($gi['image_path']) ?>" alt="Galeri görseli">
                        <button type="button" class="btn btn--danger btn--sm" onclick="markGalleryDelete(this, <?= (int)$gi['id'] ?>)">Sil</button>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="panel">
        <label class="checkbox-row" style="margin-bottom: 0">
            <input type="checkbox" name="is_featured" value="1" <?= (int)$product['is_featured'] === 1 ? 'checked' : '' ?>>
            <span>Ana sayfadaki <strong>Öne Çıkan Parfümler</strong> vitrininde göster</span>
        </label>
    </section>

    <div class="form-actions" style="margin-top: 0">
        <button type="submit" class="btn btn--primary btn--lg"><?= $editId ? 'Değişiklikleri Kaydet' : 'Parfümü Yayınla' ?></button>
        <a href="/admin/products" class="btn btn--ghost btn--lg">Vazgeç</a>
    </div>
</form>

<script>
const SCENT_KEYWORDS = <?= json_encode(scent_keyword_map(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const LEVEL_OPTS = [[100, 'Çok baskın'], [82, 'Baskın'], [65, 'Orta'], [48, 'Hafif'], [32, 'Alt ton']];

/* --- Akor: canlı koku ailesi rengi (PHP scent_family() ile aynı eşleme) --- */
function scentFamily(name) {
    const lower = name.trim().toLocaleLowerCase('tr');
    if (!lower) return '';
    for (const kw of Object.keys(SCENT_KEYWORDS)) {
        const esc = kw.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        if (new RegExp('(^|[^\\p{L}])' + esc, 'u').test(lower)) return SCENT_KEYWORDS[kw];
    }
    return '';
}

function paintAccord(row) {
    const input = row.querySelector('.js-accord-name');
    Array.from(row.classList).filter(c => c.startsWith('scent-')).forEach(c => row.classList.remove(c));
    const fam = scentFamily(input ? input.value : '');
    if (fam) row.classList.add('scent-' + fam);
}

document.getElementById('accords-container').addEventListener('input', function (e) {
    if (e.target.classList.contains('js-accord-name')) paintAccord(e.target.closest('.accord-edit'));
});

function accordNames() {
    return Array.from(document.querySelectorAll('#accords-container .js-accord-name'))
        .map(i => i.value.trim().toLocaleLowerCase('tr')).filter(Boolean);
}

// Hızlı seçim çiplerinde eklenmiş akorları pasifleştir
function syncAccordPicker() {
    const used = accordNames();
    document.querySelectorAll('#accordPicker [data-accord]').forEach(b => {
        const on = used.includes(b.dataset.accord.toLocaleLowerCase('tr'));
        b.classList.toggle('is-active', on);
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
}

function moveAccord(btn, dir) {
    const row = btn.closest('.accord-edit');
    if (!row) return;
    const sib = dir < 0 ? row.previousElementSibling : row.nextElementSibling;
    if (!sib) return;
    if (dir < 0) sib.before(row); else sib.after(row);
    btn.focus();
}

function addAccordRow(presetName) {
    const container = document.getElementById('accords-container');
    const row = document.createElement('div');
    row.className = 'accord-edit';

    const dot = document.createElement('span');
    dot.className = 'accord-edit__dot';
    dot.setAttribute('aria-hidden', 'true');

    const name = document.createElement('input');
    name.type = 'text';
    name.name = 'accord_name[]';
    name.setAttribute('list', 'accordSuggestions');
    name.className = 'input js-accord-name';
    name.placeholder = 'Akor adı (örn: Vanilya)';
    name.setAttribute('aria-label', 'Akor adı');
    if (typeof presetName === 'string') name.value = presetName;

    const level = document.createElement('select');
    level.name = 'accord_level[]';
    level.className = 'select';
    level.setAttribute('aria-label', 'Akor yoğunluğu');
    LEVEL_OPTS.forEach(([v, t]) => {
        const o = document.createElement('option');
        o.value = v; o.textContent = t;
        if (v === 82) o.selected = true;
        level.appendChild(o);
    });

    const tools = document.createElement('span');
    tools.className = 'accord-edit__tools';
    [['↑', 'Yukarı taşı', b => moveAccord(b, -1)], ['↓', 'Aşağı taşı', b => moveAccord(b, 1)],
     ['×', 'Akoru sil', b => { row.remove(); syncAccordPicker(); }]].forEach(([txt, label, fn]) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'icon-btn';
        b.textContent = txt;
        b.setAttribute('aria-label', label);
        b.addEventListener('click', () => fn(b));
        tools.appendChild(b);
    });

    row.append(dot, name, level, tools);
    container.appendChild(row);
    paintAccord(row);
    syncAccordPicker();
    if (typeof presetName !== 'string') name.focus();
}

document.getElementById('accordPicker').addEventListener('click', function (e) {
    const b = e.target.closest('[data-accord]');
    if (!b) return;
    if (accordNames().includes(b.dataset.accord.toLocaleLowerCase('tr'))) return;
    addAccordRow(b.dataset.accord);
});
document.getElementById('accords-container').addEventListener('input', syncAccordPicker);
syncAccordPicker();

/* --- Hacim satırları + canlı indirim önizlemesi --- */
function updateDiscount(row) {
    const price = parseFloat(row.querySelector('.js-price').value);
    const old   = parseFloat(row.querySelector('.js-old').value);
    const out   = row.querySelector('.js-disc');
    out.textContent = '';
    if (!(old > 0)) return;

    const el = document.createElement('span');
    if (price > 0 && old > price) {
        el.className = 'tag tag--amber';
        el.textContent = '-%' + Math.round((1 - price / old) * 100);
    } else {
        el.className = 'badge badge--danger';
        el.textContent = 'Eski fiyat düşük';
    }
    out.appendChild(el);
}

const variantsContainer = document.getElementById('variants-container');
variantsContainer.addEventListener('input', function (e) {
    if (e.target.classList.contains('js-price') || e.target.classList.contains('js-old')) {
        updateDiscount(e.target.closest('.variant-row'));
    }
});
variantsContainer.querySelectorAll('.variant-row').forEach(updateDiscount);

let variantSeq = 0;
function addVariantRow() {
    const key = 'n' + Date.now() + '_' + (variantSeq++);
    const hasDefault = variantsContainer.querySelector('input[name="variant_default"]:checked');
    const row = document.createElement('div');
    row.className = 'variant-row';
    row.innerHTML = `
        <input type="hidden" name="variant_id[]" value="0">
        <input type="hidden" name="variant_key[]" value="${key}">
        <label class="vcell"><span class="vcell__label">Hacim</span><input type="text" name="variant_volume[]" class="input" placeholder="Örn: 100 ml"></label>
        <label class="vcell"><span class="vcell__label">Güncel fiyat (₺)</span><input type="number" step="0.01" min="0" name="variant_price[]" class="input js-price" placeholder="Örn: 12000"></label>
        <label class="vcell"><span class="vcell__label">Eski fiyat (₺)</span><input type="number" step="0.01" min="0" name="variant_old_price[]" class="input js-old" placeholder="Örn: 14000"></label>
        <label class="vcell"><span class="vcell__label">Stok</span><input type="number" min="0" name="variant_stock[]" class="input" placeholder="Stok" value="10"></label>
        <div class="vcell"><span class="vcell__label">İndirim</span><span class="variant-disc js-disc" aria-live="polite"></span></div>
        <label class="variant-default"><input type="radio" name="variant_default" value="${key}" ${hasDefault ? '' : 'checked'}> <span>Varsayılan</span></label>
        <button type="button" class="btn btn--danger btn--sm" onclick="removeVariantRow(this)">Sil</button>
    `;
    variantsContainer.appendChild(row);
}

function removeVariantRow(btn) {
    const row = btn.closest('.variant-row');
    if (variantsContainer.querySelectorAll('.variant-row').length <= 1) {
        alert('En az bir hacim seçeneği kalmalıdır.');
        return;
    }
    const wasDefault = row.querySelector('input[name="variant_default"]').checked;
    row.remove();
    if (wasDefault) {
        const first = variantsContainer.querySelector('input[name="variant_default"]');
        if (first) first.checked = true;
    }
}

/* --- Görsel yükleme alanları --- */
function bindDropzone(zoneEl, onFilesDropped) {
    if (!zoneEl) return;
    ['dragenter', 'dragover'].forEach(evt => zoneEl.addEventListener(evt, function (e) {
        e.preventDefault();
        zoneEl.classList.add('is-over');
    }));
    ['dragleave', 'drop'].forEach(evt => zoneEl.addEventListener(evt, function (e) {
        e.preventDefault();
        zoneEl.classList.remove('is-over');
    }));
    zoneEl.addEventListener('drop', function (e) {
        const files = Array.from(e.dataTransfer?.files || []).filter(f => /^image\/(jpeg|png|webp)$/i.test(f.type));
        if (files.length > 0) onFilesDropped(files);
    });
}

function makeThumbCard(src, alt, isNew, onDelete) {
    const card = document.createElement('div');
    card.className = 'thumb-card' + (isNew ? ' is-new' : '');
    const img = document.createElement('img');
    img.src = src;
    img.alt = alt;
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn btn--danger btn--sm';
    btn.textContent = 'Sil';
    btn.addEventListener('click', onDelete);
    card.append(img, btn);
    return card;
}

/* Görsel ön kontrolü (sunucu yine doğrular): JPG/PNG/WebP, en fazla 5 MB */
const IMG_OK_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
function imageProblem(file) {
    if (!IMG_OK_TYPES.includes(file.type)) return file.name + ': yalnızca JPG, PNG veya WebP yüklenebilir.';
    if (file.size > 5 * 1024 * 1024) return file.name + ': en fazla 5 MB olabilir.';
    return '';
}

const mainDropzone         = document.getElementById('mainDropzone');
const mainImageInput       = document.getElementById('mainImageInput');
const addMainImageBtn      = document.getElementById('addMainImageBtn');
const mainImagePreviewWrap = document.getElementById('mainImagePreviewWrap');
const mainImageStatus      = document.getElementById('mainImageStatus');
const removeMainImageInput = document.getElementById('removeMainImageInput');

function setMainImageFile(file) {
    if (!file || !mainImageInput) return;
    const problem = imageProblem(file);
    if (problem) {
        mainImageInput.value = '';
        if (mainImageStatus) mainImageStatus.textContent = problem;
        return;
    }
    const dt = new DataTransfer();
    dt.items.add(file);
    mainImageInput.files = dt.files;
    if (removeMainImageInput) removeMainImageInput.value = '0';
    if (mainImageStatus) mainImageStatus.textContent = 'Yeni ana fotoğraf seçildi';
    if (mainImagePreviewWrap) {
        mainImagePreviewWrap.innerHTML = '';
        mainImagePreviewWrap.appendChild(makeThumbCard(URL.createObjectURL(file), file.name, true, removeMainImage));
    }
}

function removeMainImage() {
    if (mainImageInput) mainImageInput.value = '';
    if (mainImagePreviewWrap) mainImagePreviewWrap.innerHTML = '';
    if (removeMainImageInput) removeMainImageInput.value = '1';
    if (mainImageStatus) mainImageStatus.textContent = 'Ana fotoğraf kaldırılacak';
}

if (addMainImageBtn && mainImageInput) {
    addMainImageBtn.addEventListener('click', () => mainImageInput.click());
    mainImageInput.addEventListener('change', function () {
        if (this.files && this.files[0]) setMainImageFile(this.files[0]);
    });
}
bindDropzone(mainDropzone, (files) => setMainImageFile(files[0]));

const galleryDropzone    = document.getElementById('galleryDropzone');
const galleryDT          = new DataTransfer();
const galleryRealInput   = document.getElementById('galleryRealInput');
const galleryPickerInput = document.getElementById('galleryPickerInput');
const addGalleryBtn      = document.getElementById('addGalleryBtn');
const galleryPreviewGrid = document.getElementById('galleryPreviewGrid');
const galleryPendingCnt  = document.getElementById('galleryPendingCount');
const deletedInputsWrap  = document.getElementById('deletedGalleryInputs');

function updateGalleryCount() {
    if (!galleryPendingCnt) return;
    const count = galleryDT.files.length;
    galleryPendingCnt.textContent = count > 0 ? (count + ' yeni fotoğraf eklenecek') : '';
}

function addGalleryFiles(files) {
    const problems = [];
    files.forEach(file => {
        const p = imageProblem(file);
        if (p) problems.push(p); else galleryDT.items.add(file);
    });
    galleryRealInput.files = galleryDT.files;
    renderNewGalleryPreviews();
    updateGalleryCount();
    if (problems.length && galleryPendingCnt) galleryPendingCnt.textContent = (galleryPendingCnt.textContent + ' ' + problems.join(' ')).trim();
}

function renderNewGalleryPreviews() {
    if (!galleryPreviewGrid) return;
    galleryPreviewGrid.querySelectorAll('.thumb-card.is-new').forEach(el => el.remove());

    Array.from(galleryDT.files).forEach((file, index) => {
        galleryPreviewGrid.appendChild(makeThumbCard(URL.createObjectURL(file), file.name, true, function () {
            const nextDT = new DataTransfer();
            Array.from(galleryDT.files).forEach((f, i) => { if (i !== index) nextDT.items.add(f); });
            galleryDT.items.clear();
            Array.from(nextDT.files).forEach(f => galleryDT.items.add(f));
            galleryRealInput.files = galleryDT.files;
            renderNewGalleryPreviews();
            updateGalleryCount();
        }));
    });
}

if (addGalleryBtn && galleryPickerInput && galleryRealInput) {
    addGalleryBtn.addEventListener('click', () => galleryPickerInput.click());
    galleryPickerInput.addEventListener('change', function () {
        addGalleryFiles(Array.from(this.files));
        this.value = '';
    });
}
bindDropzone(galleryDropzone, (files) => addGalleryFiles(files));

function markGalleryDelete(btnEl, imageId) {
    const card = btnEl.closest('.thumb-card');
    if (card) card.remove();

    if (deletedInputsWrap) {
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'delete_gallery_ids[]';
        hidden.value = imageId;
        deletedInputsWrap.appendChild(hidden);
    }
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
