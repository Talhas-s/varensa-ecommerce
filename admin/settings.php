<?php
$adminTitle = 'Site Ayarları';
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/_helpers.php';

$success = '';
$error   = '';

$upsertSetting = static function (PDO $db, string $key, string $value): void {
    $chk = $db->prepare("SELECT COUNT(*) FROM settings WHERE setting_key = ?");
    $chk->execute([$key]);
    if ((int)$chk->fetchColumn() > 0) {
        $upd = $db->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
        $upd->execute([$value, $key]);
    } else {
        $ins = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)");
        $ins->execute([$key, $value]);
    }
};

// --- Ana sayfa kampanya kartları (promo_cards): ekle / düzenle / aktif-pasif / sil ---------------------
$promoTable = admin_ensure_promo_cards($db);
$promoMsg   = (string)($_GET['pmsg'] ?? '');
$promoErr   = '';

if ($promoTable && isset($_GET['pdurum'])) {
    csrf_require_get();
    $pid = (int)$_GET['pdurum'];
    if ($pid > 0) {
        $db->prepare("UPDATE promo_cards SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?")->execute([$pid]);
    }
    header('Location: /admin/settings?pmsg=' . urlencode('Kart durumu güncellendi.') . '#promo');
    exit;
}

if ($promoTable && isset($_GET['psil'])) {
    csrf_require_get();
    $pid = (int)$_GET['psil'];
    if ($pid > 0) {
        $db->prepare("DELETE FROM promo_cards WHERE id = ?")->execute([$pid]);
    }
    header('Location: /admin/settings?pmsg=' . urlencode('Kart silindi.') . '#promo');
    exit;
}

$promoForm = null; // düzenleme / hata sonrası diyalogta gösterilecek kart
if ($promoTable && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['promo_card_form'])) {
    $pid   = (int)($_POST['id'] ?? 0);
    $label = mb_substr(trim((string)($_POST['label'] ?? '')), 0, 40, 'UTF-8');
    $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 90, 'UTF-8');
    $text  = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 160, 'UTF-8');
    $cta   = mb_substr(trim((string)($_POST['cta_text'] ?? '')), 0, 30, 'UTF-8');
    $act   = !empty($_POST['is_active']) ? 1 : 0;
    // Kupon: '' = otomatik (en yeni aktif kupon), '__none' = gösterme, aksi halde kupon kodu
    $pc     = strtoupper(trim((string)($_POST['coupon_code'] ?? '')));
    $coupon = ($pc === '__NONE') ? '__none' : mb_substr((string)preg_replace('/[^A-Z0-9_\-]/', '', $pc), 0, 40);
    // Buton hedefi: hazır liste veya özel adres
    $tgt = (string)($_POST['cta_target'] ?? '/koleksiyon');
    $url = $tgt === '__custom' ? trim((string)($_POST['cta_custom'] ?? '')) : $tgt;
    // Etiketler: işaretli kategori/markalar (ad ve adres sunucuda veritabanından üretilir)
    $lines = [];
    foreach (['link_cat' => ['categories', 'category'], 'link_brand' => ['brands', 'brand']] as $field => [$table, $param]) {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST[$field] ?? [])))));
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $st = $db->prepare("SELECT id, name FROM $table WHERE id IN ($in) ORDER BY name ASC");
            $st->execute($ids);
            foreach ($st->fetchAll() as $row) {
                $lines[] = mb_substr((string)$row['name'], 0, 30, 'UTF-8') . ' | /koleksiyon?' . $param . '=' . (int)$row['id'];
            }
        }
    }
    $links = $lines ? implode("\n", array_slice($lines, 0, 6)) : '-';

    $promoForm = ['id' => $pid, 'label' => $label, 'title' => $title, 'text' => $text, 'coupon_code' => $coupon,
                  'cta_text' => $cta, 'cta_url' => $url, 'links' => $links, 'is_active' => $act];

    if ($url === '' || !admin_url_ok($url)) {
        $promoErr = 'Buton adresi "/" ile başlamalı veya http(s):// içermelidir.';
    } else {
        if ($pid > 0) {
            $db->prepare("UPDATE promo_cards SET label=?, title=?, text=?, coupon_code=?, cta_text=?, cta_url=?, links=?, is_active=? WHERE id=?")
               ->execute([$label, $title, $text, $coupon, $cta, $url, $links, $act, $pid]);
            $done = 'Kart güncellendi.';
        } else {
            $db->prepare("INSERT INTO promo_cards (label, title, text, coupon_code, cta_text, cta_url, links, is_active) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$label, $title, $text, $coupon, $cta, $url, $links, $act]);
            $done = 'Kart eklendi.';
        }
        header('Location: /admin/settings?pmsg=' . urlencode($done) . '#promo');
        exit;
    }
}

// Düzenle / Yeni ekle diyaloğunun içeriği
$promoOpen = false;
if ($promoTable && $promoForm === null && isset($_GET['kart'])) {
    $kid = (int)$_GET['kart'];
    if ($kid > 0) {
        $st = $db->prepare("SELECT * FROM promo_cards WHERE id = ?");
        $st->execute([$kid]);
        $promoForm = $st->fetch() ?: null;
    } else {
        // Yeni kart: kategoriler ön seçili
        $promoForm = ['id' => 0, 'label' => '', 'title' => '', 'text' => '', 'coupon_code' => '', 'cta_text' => '', 'cta_url' => '/koleksiyon', 'links' => '', 'is_active' => 1];
    }
}
$promoOpen = $promoForm !== null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['promo_card_form'])) {
    $keys = [
        'site_name', 'site_title', 'hero_title', 'hero_subtitle',
        'contact_phone', 'contact_email', 'contact_address', 'footer_text'
    ];

    foreach ($keys as $key) {
        if (isset($_POST[$key])) {
            $upsertSetting($db, $key, trim((string)$_POST[$key]));
        }
    }

    // Marka alanları boş bırakılırsa geçerli VARENSA varsayılanlarına dönülür (boş/bozuk değer kaydedilmez)
    $brandDefaults = [
        'site_name'     => 'VARENSA',
        'site_title'    => 'VARENSA | Lüks Designer & Niş Parfüm Butiği',
        'hero_title'    => 'İmzanızı Kokunuzla Bırakın',
        'hero_subtitle' => 'Dünyanın en seçkin designer ve niş parfüm evlerinin ikonik kokuları tek çatı altında.',
    ];
    foreach ($brandDefaults as $bk => $bv) {
        if (isset($_POST[$bk]) && trim((string)$_POST[$bk]) === '') {
            $upsertSetting($db, $bk, $bv);
        }
    }

    // Kargo ayarları (ücretsiz kargo limiti 0 ise tüm siparişler ücretsiz kargo)
    foreach (['free_shipping_limit' => 'Ücretsiz kargo limiti', 'shipping_fee' => 'Standart kargo ücreti'] as $shipKey => $shipLabel) {
        if (!isset($_POST[$shipKey])) {
            continue;
        }
        $raw = str_replace(',', '.', trim((string)$_POST[$shipKey]));
        if ($raw === '' || !is_numeric($raw) || (float)$raw < 0 || (float)$raw > 1000000) {
            $error = $shipLabel . ' 0 ile 1.000.000 arasında bir sayı olmalıdır.';
        } else {
            $upsertSetting($db, $shipKey, rtrim(rtrim(number_format((float)$raw, 2, '.', ''), '0'), '.'));
        }
    }

    $uploadDir    = dirname(__DIR__) . '/assets/uploads';
    $currentHero  = trim((string)setting('hero_image', ''));

    // Mevcut Hero görselini kaldırma isteği
    if (!empty($_POST['remove_hero_image'])) {
        if ($currentHero !== '' && $currentHero !== 'hero-banner.png') {
            $oldPath = $uploadDir . '/' . basename($currentHero);
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }
        $upsertSetting($db, 'hero_image', '');
        $currentHero = '';
    }

    // Yeni Hero arka plan görseli yükleme
    if (isset($_FILES['hero_image']) && $_FILES['hero_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['hero_image'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Görsel yüklenirken bir hata oluştu. Lütfen tekrar deneyin.';
        } elseif ($file['size'] > 5 * 1024 * 1024) {
            $error = 'Hero görseli en fazla 5 MB boyutunda olabilir.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($file['tmp_name']);
            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];

            if (!isset($allowedMimes[$mime])) {
                $error = 'Yalnızca JPG, PNG veya WebP formatında görsel yükleyebilirsiniz.';
            } else {
                if (!is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0755, true);
                }

                $newFileName = 'hero-banner-' . time() . '.' . $allowedMimes[$mime];
                $targetPath  = $uploadDir . '/' . $newFileName;

                if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                    if ($currentHero !== '' && $currentHero !== 'hero-banner.png') {
                        $oldPath = $uploadDir . '/' . basename($currentHero);
                        if (is_file($oldPath)) {
                            @unlink($oldPath);
                        }
                    }
                    $upsertSetting($db, 'hero_image', $newFileName);
                } else {
                    $error = 'Görsel sunucuya kaydedilemedi. Klasör yazma izinlerini kontrol edin.';
                }
            }
        }
    }

    // Güncel ayarları anında yansıt
    $settings = getSettings($db);
    if ($error === '') {
        $success = 'Site ayarları başarıyla kaydedildi.';
    }
}

$activeHeroFile = trim((string)setting('hero_image', ''));
if ($activeHeroFile === '' && is_file(dirname(__DIR__) . '/assets/uploads/hero-banner.png')) {
    $activeHeroFile = 'hero-banner.png';
}
$activeHeroUrl = $activeHeroFile !== '' ? '/assets/uploads/' . rawurlencode($activeHeroFile) : '';
?>

<div class="page-head">
    <div>
        <h1>Site Ayarları</h1>
    </div>
</div>

<?php if ($success): ?><div class="alert alert--success" role="status"><?= e($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert--danger" role="alert"><?= e($error) ?></div><?php endif; ?>

<form method="POST" enctype="multipart/form-data" class="stack" style="--stack-gap: var(--sp-5)">

    <div class="grid-2 settings-grid" style="margin-bottom: 0">
        <section class="panel">
            <h2 class="panel__title">Marka &amp; ana sayfa</h2>
            <div class="stack">
                <div class="field">
                    <label class="field__label" for="site_name">Marka / logo adı</label>
                    <input type="text" id="site_name" name="site_name" class="input" value="<?= e(setting('site_name')) ?>" required>
                </div>
                <div class="field">
                    <label class="field__label" for="site_title">Tarayıcı sekme başlığı (SEO)</label>
                    <input type="text" id="site_title" name="site_title" class="input" value="<?= e(setting('site_title')) ?>" required>
                </div>
                <div class="field">
                    <label class="field__label" for="hero_title">Ana sayfa büyük başlık</label>
                    <input type="text" id="hero_title" name="hero_title" class="input" value="<?= e(setting('hero_title')) ?>" required>
                </div>
                <div class="field">
                    <label class="field__label" for="hero_subtitle">Ana sayfa alt açıklama</label>
                    <textarea id="hero_subtitle" name="hero_subtitle" class="textarea" required><?= e(setting('hero_subtitle')) ?></textarea>
                </div>
            </div>
        </section>

        <section class="panel">
            <h2 class="panel__title">İletişim bilgileri</h2>
            <div class="stack">
                <div class="field">
                    <label class="field__label" for="contact_phone">Telefon numarası</label>
                    <input type="text" id="contact_phone" name="contact_phone" class="input" value="<?= e(setting('contact_phone')) ?>">
                </div>
                <div class="field">
                    <label class="field__label" for="contact_email">E-posta adresi</label>
                    <input type="email" id="contact_email" name="contact_email" class="input" value="<?= e(setting('contact_email')) ?>">
                </div>
                <div class="field">
                    <label class="field__label" for="contact_address">Adres</label>
                    <input type="text" id="contact_address" name="contact_address" class="input" value="<?= e(setting('contact_address')) ?>">
                </div>
                <div class="field">
                    <label class="field__label" for="footer_text">Footer telif yazısı</label>
                    <input type="text" id="footer_text" name="footer_text" class="input" value="<?= e(setting('footer_text')) ?>">
                </div>
            </div>
        </section>
    </div>
    <section class="panel">
        <h2 class="panel__title">Kargo</h2>
        <div class="form-grid form-grid--2">
            <div class="field">
                <label class="field__label" for="free_shipping_limit">Ücretsiz kargo limiti (₺)</label>
                <input type="number" id="free_shipping_limit" name="free_shipping_limit" class="input" min="0" max="1000000" step="0.01" value="<?= e((string)free_shipping_limit()) ?>" required>
                <span class="field__hint">0 = tüm siparişlerde ücretsiz kargo</span>
            </div>
            <div class="field">
                <label class="field__label" for="shipping_fee">Standart kargo ücreti (₺)</label>
                <input type="number" id="shipping_fee" name="shipping_fee" class="input" min="0" max="1000000" step="0.01" value="<?= e((string)shipping_flat_fee()) ?>" required>
                <span class="field__hint">Limitin altındaki siparişlerde eklenir</span>
            </div>
        </div>
    </section>

    <section class="panel">
        <h2 class="panel__title">Ana sayfa vitrin görseli</h2>
        <p class="panel__hint" style="margin-bottom: var(--sp-4)">
            Önerilen ölçü <strong class="text-fg">1920 &times; 1080 px (16:9)</strong> &middot; JPG, PNG veya WebP &middot; en fazla <strong class="text-fg">5 MB</strong>
        </p>

        <div class="grid-2 settings-grid" style="margin-bottom: 0">
            <div class="stack">
                <div class="field">
                    <label class="field__label" for="heroImageInput">Yeni görsel yükle</label>
                    <input type="file" id="heroImageInput" name="hero_image" class="input" accept="image/jpeg,image/png,image/webp">
                </div>

                <?php if (trim((string)setting('hero_image', '')) !== ''): ?>
                    <label class="check text-danger">
                        <input type="checkbox" name="remove_hero_image" value="1">
                        <span>Özel görseli kaldır (varsayılana dön)</span>
                    </label>
                <?php endif; ?>
            </div>

            <div>
                <div class="field__label" style="margin-bottom: var(--sp-2)">Mevcut görsel önizleme (16:9)</div>
                <div class="hero-preview">
                    <img id="heroPreviewImg" src="<?= e($activeHeroUrl) ?>" alt="Vitrin görseli önizleme" <?= $activeHeroUrl !== '' ? '' : 'hidden' ?>>
                    <span id="heroPreviewEmpty" <?= $activeHeroUrl !== '' ? 'hidden' : '' ?>>Görsel tanımlı değil</span>
                </div>
            </div>
        </div>
    </section>

    <div class="form-actions" style="margin-top: 0">
        <button type="submit" class="btn btn--primary btn--lg">Ayarları Kaydet</button>
    </div>
</form>

<?php if ($promoTable): ?>
<?php
$promoCards   = $db->query("SELECT * FROM promo_cards ORDER BY is_active DESC, id DESC")->fetchAll();
$promoTargets = admin_link_targets($db);
$promoCoupons = admin_active_coupon_codes($db);
$flatTargets  = [];
foreach ($promoTargets as $items) { foreach ($items as [$tl, $tu]) { $flatTargets[$tu] = $tl; } }

$pf = $promoForm ?? ['id' => 0, 'label' => '', 'title' => '', 'text' => '', 'coupon_code' => '', 'cta_text' => '', 'cta_url' => '/koleksiyon', 'links' => '', 'is_active' => 1];
$pfUrl    = (string)($pf['cta_url'] ?: '/koleksiyon');
$pfCustom = !isset($flatTargets[$pfUrl]);
$pfCoupon = (string)$pf['coupon_code'];

// Seçili etiketler: kayıtlı satırlardan (boş = kategorilerin tümü, "-" = hiçbiri)
$pfLinks = trim((string)$pf['links']);
$pfChosen = [];
if ($pfLinks === '') {
    foreach ($promoTargets['Kategoriler'] ?? [] as [, $tu]) { $pfChosen[$tu] = true; }
} elseif ($pfLinks !== '-') {
    foreach (preg_split('/\R/u', $pfLinks) ?: [] as $ln) {
        $parts = array_map('trim', explode('|', $ln, 2));
        if (!empty($parts[1])) { $pfChosen[$parts[1]] = true; }
    }
}
$brandChosenCount = 0;
foreach ($promoTargets['Markalar'] ?? [] as [, $tu]) { if (isset($pfChosen[$tu])) { $brandChosenCount++; } }
?>
<section class="panel" id="promo" style="margin-top: var(--sp-5)">
    <div class="panel__head">
        <h2 class="panel__title">Ana sayfa kampanya kartları (<?= count($promoCards) ?>)</h2>
        <a href="/admin/settings?kart=0#promo" class="btn btn--primary btn--sm">+ Yeni Kampanya Kartı Ekle</a>
    </div>

    <?php if ($promoMsg): ?><div class="alert alert--success" role="status"><?= e($promoMsg) ?></div><?php endif; ?>
    <?php if ($promoErr): ?><div class="alert alert--danger" role="alert"><?= e($promoErr) ?></div><?php endif; ?>

    <?php if (empty($promoCards)): ?>
        <p class="empty-note">Henüz kampanya kartı yok. Ana sayfada kart gösterilmez.</p>
    <?php else: ?>
        <ul class="promo-rows" role="list">
            <?php foreach ($promoCards as $pc):
                $pcCoupon = $pc['coupon_code'] === '' ? 'Otomatik kupon' : ($pc['coupon_code'] === '__none' ? 'Kupon yok' : $pc['coupon_code']);
            ?>
                <li class="promo-row">
                    <div class="promo-row__info">
                        <strong><?= e($pc['title'] !== '' ? $pc['title'] : 'Otomatik başlık (kupon indirimi)') ?></strong>
                        <span class="muted-line"><?= e($pc['label'] !== '' ? $pc['label'] : 'Özel Kampanya') ?> · <?= e($pcCoupon) ?></span>
                    </div>
                    <span class="badge badge--dot <?= (int)$pc['is_active'] === 1 ? 'badge--success' : 'badge--muted' ?>"><?= (int)$pc['is_active'] === 1 ? 'Aktif' : 'Pasif' ?></span>
                    <span class="row-actions">
                        <a href="/admin/settings?pdurum=<?= (int)$pc['id'] ?>&<?= csrf_query() ?>" class="btn btn--outline btn--sm"><?= (int)$pc['is_active'] === 1 ? 'Pasif Yap' : 'Aktif Et' ?></a>
                        <a href="/admin/settings?kart=<?= (int)$pc['id'] ?>#promo" class="btn btn--outline btn--sm">Düzenle</a>
                        <a href="/admin/settings?psil=<?= (int)$pc['id'] ?>&<?= csrf_query() ?>" class="btn btn--danger btn--sm" onclick="return confirm('Bu kampanya kartını silmek istediğinize emin misiniz?');">Sil</a>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="field__hint">Aktif kartlar ana sayfada gösterilir (en fazla 3, en yeni üstte). Hiç aktif kart yoksa bölüm gizlenir.</p>
    <?php endif; ?>

    <dialog class="promo-dialog" id="promoDialog" <?= $promoOpen ? 'open' : '' ?>>
        <form method="POST" action="/admin/settings#promo" class="promo-dialog__form">
            <input type="hidden" name="promo_card_form" value="1">
            <input type="hidden" name="id" value="<?= (int)$pf['id'] ?>">
            <div class="promo-dialog__head">
                <h3><?= (int)$pf['id'] > 0 ? 'Kartı düzenle' : 'Yeni kampanya kartı' ?></h3>
                <a href="/admin/settings#promo" class="icon-btn" aria-label="Kapat" data-close-dialog>&times;</a>
            </div>

            <div class="promo-dialog__body">
                <?php if ($promoErr && $promoOpen): ?><div class="alert alert--danger" role="alert"><?= e($promoErr) ?></div><?php endif; ?>

                <div class="form-grid form-grid--2 form-grid--top">
                    <div class="field">
                        <label class="field__label" for="pc_label">Üst rozet yazısı</label>
                        <input type="text" id="pc_label" name="label" class="input" maxlength="40" placeholder="Özel Kampanya" value="<?= e($pf['label']) ?>">
                    </div>
                    <div class="field">
                        <label class="field__label" for="pc_title">Ana başlık</label>
                        <input type="text" id="pc_title" name="title" class="input" maxlength="90" placeholder="Boşsa kupon indiriminden üretilir" value="<?= e($pf['title']) ?>">
                    </div>
                    <div class="field field--full">
                        <label class="field__label" for="pc_text">Alt açıklama</label>
                        <input type="text" id="pc_text" name="text" class="input" maxlength="160" placeholder="Boşsa otomatik metin gösterilir" value="<?= e($pf['text']) ?>">
                    </div>
                    <div class="field">
                        <label class="field__label" for="pc_coupon">Gösterilecek kupon</label>
                        <select id="pc_coupon" name="coupon_code" class="select">
                            <option value="" <?= $pfCoupon === '' ? 'selected' : '' ?>>Otomatik (en yeni aktif kupon)</option>
                            <?php
                            $couponList = $promoCoupons;
                            if ($pfCoupon !== '' && $pfCoupon !== '__none' && !in_array($pfCoupon, $couponList, true)) { $couponList[] = $pfCoupon; }
                            foreach ($couponList as $cc): ?>
                                <option value="<?= e($cc) ?>" <?= $pfCoupon === $cc ? 'selected' : '' ?>><?= e($cc) ?></option>
                            <?php endforeach; ?>
                            <option value="__none" <?= $pfCoupon === '__none' ? 'selected' : '' ?>>Kupon gösterme</option>
                        </select>
                    </div>
                    <div class="field">
                        <label class="field__label" for="pc_cta">Buton yazısı</label>
                        <input type="text" id="pc_cta" name="cta_text" class="input" maxlength="30" placeholder="Koleksiyonu İncele" value="<?= e($pf['cta_text']) ?>">
                    </div>
                    <div class="field">
                        <label class="field__label" for="pc_target">Buton nereye gitsin?</label>
                        <select id="pc_target" name="cta_target" class="select" data-custom-target="pc_custom">
                            <?php foreach ($promoTargets as $group => $items): ?>
                                <optgroup label="<?= e($group) ?>">
                                    <?php foreach ($items as [$tl, $tu]): ?>
                                        <option value="<?= e($tu) ?>" <?= $pfUrl === $tu ? 'selected' : '' ?>><?= e($tl) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                            <option value="__custom" <?= $pfCustom ? 'selected' : '' ?>>Özel adres…</option>
                        </select>
                    </div>
                    <div class="field">
                        <label class="field__label" for="pc_custom">Özel adres</label>
                        <input type="text" id="pc_custom" name="cta_custom" class="input" maxlength="200" placeholder="/koleksiyon?sort=price_asc" value="<?= $pfCustom ? e($pfUrl) : '' ?>">
                    </div>
                </div>

                <div class="field" style="margin-top: var(--sp-4)">
                    <span class="field__label">Kartta görünecek etiketler</span>
                    <?php if (!empty($promoTargets['Kategoriler'])): ?>
                        <div class="pick-group" role="group" aria-label="Kategoriler">
                            <?php foreach ($promoTargets['Kategoriler'] as [$tl, $tu]):
                                $idv = (int)preg_replace('/\D+/', '', (string)parse_url($tu, PHP_URL_QUERY)); ?>
                                <label class="pick"><input type="checkbox" name="link_cat[]" value="<?= $idv ?>" <?= isset($pfChosen[$tu]) ? 'checked' : '' ?>><span><?= e($tl) ?></span></label>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($promoTargets['Markalar'])): ?>
                        <details class="pick-details"<?= $brandChosenCount > 0 ? ' open' : '' ?>>
                            <summary>Markalar <span class="pick-details__count"><?= $brandChosenCount > 0 ? $brandChosenCount . ' seçili' : 'isteğe bağlı' ?></span></summary>
                            <div class="pick-group pick-group--scroll" role="group" aria-label="Markalar">
                                <?php foreach ($promoTargets['Markalar'] as [$tl, $tu]):
                                    $idv = (int)preg_replace('/\D+/', '', (string)parse_url($tu, PHP_URL_QUERY)); ?>
                                    <label class="pick"><input type="checkbox" name="link_brand[]" value="<?= $idv ?>" <?= isset($pfChosen[$tu]) ? 'checked' : '' ?>><span><?= e($tl) ?></span></label>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endif; ?>
                    <span class="field__hint">En fazla 6 etiket gösterilir. Hiçbiri seçilmezse etiket satırı gizlenir.</span>
                </div>
            </div>

            <div class="promo-dialog__foot">
                <label class="switch">
                    <input type="checkbox" name="is_active" value="1" <?= (int)$pf['is_active'] === 1 ? 'checked' : '' ?>>
                    <span class="switch__track" aria-hidden="true"></span>
                    <span class="switch__text">Ana sayfada aktif</span>
                </label>
                <span class="promo-dialog__buttons">
                    <a href="/admin/settings#promo" class="btn btn--outline" data-close-dialog>Vazgeç</a>
                    <button type="submit" class="btn btn--primary"><?= (int)$pf['id'] > 0 ? 'Kaydet' : 'Kartı Ekle' ?></button>
                </span>
            </div>
        </form>
    </dialog>
</section>

<script>
(function () {
    var dlg = document.getElementById('promoDialog');
    if (!dlg) return;
    if (dlg.hasAttribute('open')) { dlg.removeAttribute('open'); if (dlg.showModal) dlg.showModal(); }
    function close(e) {
        if (e) e.preventDefault();
        if (dlg.close) dlg.close();
        history.replaceState(null, '', '/admin/settings#promo');
    }
    dlg.querySelectorAll('[data-close-dialog]').forEach(function (el) { el.addEventListener('click', close); });
    dlg.addEventListener('click', function (e) { if (e.target === dlg) close(); });
    dlg.querySelectorAll('select[data-custom-target]').forEach(function (sel) {
        var input = document.getElementById(sel.dataset.customTarget);
        var field = input ? input.closest('.field') : null;
        function sync() { if (field) field.hidden = sel.value !== '__custom'; if (input) input.required = sel.value === '__custom'; }
        sel.addEventListener('change', sync); sync();
    });
})();
</script>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const input = document.getElementById('heroImageInput');
    const img   = document.getElementById('heroPreviewImg');
    const empty = document.getElementById('heroPreviewEmpty');

    input?.addEventListener('change', function () {
        const file = this.files && this.files[0];
        if (!file || !img) return;
        img.src = URL.createObjectURL(file);
        img.hidden = false;
        if (empty) empty.hidden = true;
    });
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
