<?php
$adminTitle = 'Özel Kampanyalar';
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/_helpers.php';

$tableOk = admin_ensure_campaigns($db);
$msg     = (string)($_GET['msg'] ?? '');
$err     = '';

if (!$tableOk) {
    $err = 'Kampanya tablosu oluşturulamadı. Veritabanı kullanıcısının CREATE TABLE yetkisini kontrol edin.';
}

// Aktif / pasif
if ($tableOk && isset($_GET['durum'])) {
    csrf_require_get();
    $id = (int)$_GET['durum'];
    if ($id > 0) {
        $db->prepare("UPDATE campaigns SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?")->execute([$id]);
        header('Location: /admin/campaigns?msg=' . urlencode('Kampanya durumu güncellendi.'));
        exit;
    }
}

// Silme (yalnızca bu modülün yüklediği görsel de silinir)
if ($tableOk && isset($_GET['sil'])) {
    csrf_require_get();
    $id = (int)$_GET['sil'];
    if ($id > 0) {
        $st = $db->prepare("SELECT image FROM campaigns WHERE id = ?");
        $st->execute([$id]);
        $img = (string)$st->fetchColumn();
        $db->prepare("DELETE FROM campaigns WHERE id = ?")->execute([$id]);
        admin_delete_upload($img, 'campaign');
        header('Location: /admin/campaigns?msg=' . urlencode('Kampanya silindi.'));
        exit;
    }
}

$editId   = (int)($_GET['duzenle'] ?? 0);
$editing  = null;
if ($tableOk && $editId > 0) {
    $st = $db->prepare("SELECT * FROM campaigns WHERE id = ?");
    $st->execute([$editId]);
    $editing = $st->fetch() ?: null;
}

$targets = admin_link_targets($db);
$coupons = admin_active_coupon_codes($db);
$flat    = [];
foreach ($targets as $items) {
    foreach ($items as [$tl, $tu]) {
        $flat[$tu] = $tl;
    }
}

// Kaydet (yeni / düzenleme)
if ($tableOk && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $postId   = (int)($_POST['id'] ?? 0);
    $title    = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 120, 'UTF-8');
    $subtitle = mb_substr(trim((string)($_POST['subtitle'] ?? '')), 0, 255, 'UTF-8');
    $badge    = mb_substr(trim((string)($_POST['badge'] ?? '')), 0, 40, 'UTF-8');
    $ctaText  = mb_substr(trim((string)($_POST['cta_text'] ?? '')), 0, 40, 'UTF-8');
    $coupon   = strtoupper(preg_replace('/[^A-Za-z0-9_\-]/', '', (string)($_POST['coupon_code'] ?? '')));
    $target   = (string)($_POST['cta_target'] ?? '/koleksiyon');
    $ctaUrl   = $target === '__custom' ? trim((string)($_POST['cta_custom'] ?? '')) : $target;
    $active   = !empty($_POST['is_active']) ? 1 : 0;

    $current = null;
    if ($postId > 0) {
        $st = $db->prepare("SELECT * FROM campaigns WHERE id = ?");
        $st->execute([$postId]);
        $current = $st->fetch() ?: null;
    }

    if ($title === '') {
        $err = 'Kampanya başlığı boş bırakılamaz.';
    } elseif ($ctaUrl === '' || !admin_url_ok($ctaUrl)) {
        $err = 'Buton adresi "/" ile başlamalı veya http(s):// içermelidir.';
    } else {
        $image = $current['image'] ?? '';
        $newImage = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $newImage = admin_save_image($_FILES['image'], 'campaign', $err);
        }
        if ($err === '') {
            if ($newImage !== null) {
                admin_delete_upload($image, 'campaign');
                $image = $newImage;
            } elseif (!empty($_POST['remove_image'])) {
                admin_delete_upload($image, 'campaign');
                $image = '';
            }
            if ($current) {
                $db->prepare("UPDATE campaigns SET title=?, subtitle=?, badge=?, coupon_code=?, cta_text=?, cta_url=?, image=?, is_active=? WHERE id=?")
                   ->execute([$title, $subtitle, $badge, $coupon, $ctaText, $ctaUrl, $image, $active, $postId]);
                $done = 'Kampanya güncellendi.';
            } else {
                $db->prepare("INSERT INTO campaigns (title, subtitle, badge, coupon_code, cta_text, cta_url, image, is_active) VALUES (?,?,?,?,?,?,?,?)")
                   ->execute([$title, $subtitle, $badge, $coupon, $ctaText, $ctaUrl, $image, $active]);
                $done = 'Kampanya oluşturuldu.';
            }
            header('Location: /admin/campaigns?msg=' . urlencode($done));
            exit;
        }
    }
    // Hata: formu girilen değerlerle yeniden göster
    $editing = ['id' => $postId, 'title' => $title, 'subtitle' => $subtitle, 'badge' => $badge, 'coupon_code' => $coupon,
                'cta_text' => $ctaText, 'cta_url' => $ctaUrl, 'image' => $current['image'] ?? '', 'is_active' => $active];
}

$campaigns = $tableOk ? $db->query("SELECT * FROM campaigns ORDER BY is_active DESC, id DESC")->fetchAll() : [];

$f = $editing ?: ['id' => 0, 'title' => '', 'subtitle' => '', 'badge' => '', 'coupon_code' => '', 'cta_text' => '', 'cta_url' => '/koleksiyon', 'image' => '', 'is_active' => 1];
$isCustomUrl = !isset($flat[$f['cta_url']]);
?>

<div class="page-head">
    <div>
        <h1>Özel Kampanyalar</h1>
    </div>
    <?php if ($editing && (int)$f['id'] > 0): ?>
        <a href="/admin/campaigns" class="btn btn--outline">+ Yeni kampanya</a>
    <?php endif; ?>
</div>

<?php if ($msg): ?><div class="alert alert--success" role="status"><?= e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert--danger" role="alert"><?= e($err) ?></div><?php endif; ?>

<?php if ($tableOk): ?>
<div class="grid-side">
    <section class="panel">
        <h2 class="panel__title"><?= (int)$f['id'] > 0 ? 'Kampanyayı düzenle' : 'Yeni kampanya' ?></h2>
        <form method="POST" enctype="multipart/form-data" class="stack">
            <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">

            <div class="field">
                <label class="field__label" for="c_title">Başlık</label>
                <input type="text" id="c_title" name="title" class="input" maxlength="120" placeholder="Black Friday" value="<?= e($f['title']) ?>" required>
            </div>
            <div class="field">
                <label class="field__label" for="c_subtitle">Kısa alt metin</label>
                <input type="text" id="c_subtitle" name="subtitle" class="input" maxlength="255" placeholder="Seçili parfümlerde sınırlı süre" value="<?= e($f['subtitle']) ?>">
            </div>
            <div class="form-grid form-grid--2">
                <div class="field">
                    <label class="field__label" for="c_badge">İndirim rozeti</label>
                    <input type="text" id="c_badge" name="badge" class="input" maxlength="40" placeholder="%25" value="<?= e($f['badge']) ?>">
                </div>
                <div class="field">
                    <label class="field__label" for="c_coupon">Kupon kodu</label>
                    <select id="c_coupon" name="coupon_code" class="select">
                        <option value="">Kupon yok</option>
                        <?php
                        $couponList = $coupons;
                        if ($f['coupon_code'] !== '' && !in_array($f['coupon_code'], $couponList, true)) {
                            $couponList[] = $f['coupon_code'];
                        }
                        foreach ($couponList as $cc): ?>
                            <option value="<?= e($cc) ?>" <?= $f['coupon_code'] === $cc ? 'selected' : '' ?>><?= e($cc) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-grid form-grid--2">
                <div class="field">
                    <label class="field__label" for="c_cta">Buton yazısı</label>
                    <input type="text" id="c_cta" name="cta_text" class="input" maxlength="40" placeholder="Fırsatları Gör" value="<?= e($f['cta_text']) ?>">
                </div>
                <div class="field">
                    <label class="field__label" for="c_target">Buton nereye gitsin?</label>
                    <select id="c_target" name="cta_target" class="select" data-custom-target="c_custom">
                        <?php foreach ($targets as $group => $items): ?>
                            <optgroup label="<?= e($group) ?>">
                                <?php foreach ($items as [$tl, $tu]): ?>
                                    <option value="<?= e($tu) ?>" <?= $f['cta_url'] === $tu ? 'selected' : '' ?>><?= e($tl) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                        <option value="__custom" <?= $isCustomUrl ? 'selected' : '' ?>>Özel adres…</option>
                    </select>
                </div>
            </div>
            <div class="field" id="c_custom_wrap" <?= $isCustomUrl ? '' : 'hidden' ?>>
                <label class="field__label" for="c_custom">Özel adres</label>
                <input type="text" id="c_custom" name="cta_custom" class="input" maxlength="255" placeholder="/koleksiyon?sort=price_asc" value="<?= $isCustomUrl ? e($f['cta_url']) : '' ?>">
            </div>

            <div class="field">
                <label class="field__label" for="c_image">Kampanya görseli</label>
                <?php if ($f['image'] !== ''): ?>
                    <div class="campaign-admin__thumb"><img src="/assets/uploads/<?= e($f['image']) ?>" alt="" loading="lazy"></div>
                <?php endif; ?>
                <input type="file" id="c_image" name="image" class="input" accept=".jpg,.jpeg,.png,.webp">
                <span class="field__hint">Önerilen 1600 × 900 px (16:9), JPG/PNG/WebP, en fazla 5 MB.</span>
                <?php if ($f['image'] !== ''): ?>
                    <label class="check"><input type="checkbox" name="remove_image" value="1"><span>Mevcut görseli kaldır</span></label>
                <?php endif; ?>
            </div>

            <label class="switch">
                <input type="checkbox" name="is_active" value="1" <?= (int)$f['is_active'] === 1 ? 'checked' : '' ?>>
                <span class="switch__track" aria-hidden="true"></span>
                <span class="switch__text">Ana sayfada yayında</span>
            </label>

            <button type="submit" class="btn btn--primary btn--block"><?= (int)$f['id'] > 0 ? 'Değişiklikleri Kaydet' : 'Kampanyayı Oluştur' ?></button>
        </form>
    </section>

    <section class="panel panel--flush">
        <div class="panel__head" style="padding: var(--sp-5) var(--sp-5) 0">
            <h2 class="panel__title">Kampanyalar (<?= count($campaigns) ?>)</h2>
        </div>
        <?php if (empty($campaigns)): ?>
            <p class="empty-note">Henüz kampanya yok. Soldaki formdan saniyeler içinde oluşturabilirsiniz.</p>
        <?php else: ?>
            <ul class="campaign-admin-list" role="list">
                <?php foreach ($campaigns as $c): ?>
                    <li class="campaign-admin">
                        <div class="campaign-admin__thumb">
                            <?php if ($c['image'] !== ''): ?>
                                <img src="/assets/uploads/<?= e($c['image']) ?>" alt="" loading="lazy">
                            <?php endif; ?>
                        </div>
                        <div class="campaign-admin__info">
                            <strong><?= e($c['title']) ?></strong>
                            <span class="muted-line"><?= e($c['subtitle']) ?></span>
                            <span class="badge badge--dot <?= (int)$c['is_active'] === 1 ? 'badge--success' : 'badge--muted' ?>"><?= (int)$c['is_active'] === 1 ? 'Yayında' : 'Pasif' ?></span>
                        </div>
                        <span class="row-actions">
                            <a href="/admin/campaigns?durum=<?= (int)$c['id'] ?>&<?= csrf_query() ?>" class="btn btn--outline btn--sm"><?= (int)$c['is_active'] === 1 ? 'Pasif Yap' : 'Aktif Et' ?></a>
                            <a href="/admin/campaigns?duzenle=<?= (int)$c['id'] ?>" class="btn btn--outline btn--sm">Düzenle</a>
                            <a href="/admin/campaigns?sil=<?= (int)$c['id'] ?>&<?= csrf_query() ?>" class="btn btn--danger btn--sm" onclick="return confirm('Bu kampanyayı silmek istediğinize emin misiniz?');">Sil</a>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="field__hint" style="padding: 0 var(--sp-5) var(--sp-5)">Ana sayfada en yeni yayındaki kampanya gösterilir. Hepsi pasif veya silinmişse ana sayfa eski haline döner.</p>
        <?php endif; ?>
    </section>
</div>
<?php endif; ?>

<script>
document.querySelectorAll('select[data-custom-target]').forEach(function (sel) {
    var input = document.getElementById(sel.dataset.customTarget);
    var wrap = input ? input.closest('.field') : null;
    function sync() { if (wrap) wrap.hidden = sel.value !== '__custom'; if (input) input.required = sel.value === '__custom'; }
    sel.addEventListener('change', sync); sync();
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
