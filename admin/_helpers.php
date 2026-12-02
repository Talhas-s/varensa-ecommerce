<?php
// Yönetim paneli ortak yardımcıları (yalnızca fonksiyon tanımlar, çıktı üretmez).

/** Yalnızca "/yol" (// olmadan) veya http(s):// adreslerine izin verir; boş değer geçerlidir. */
function admin_url_ok(string $u): bool
{
    return $u === '' || (bool)preg_match('~^(/(?!/)[^\s]*|https?://[^\s]+)$~i', $u);
}

/** Yönlendirme hedefleri: ['Grup' => [[etiket, adres], ...]] */
function admin_link_targets(PDO $db): array
{
    $groups = ['Genel' => [['Tüm koleksiyon', '/koleksiyon'], ['İletişim', '/iletisim']]];
    try {
        foreach ($db->query("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll() as $c) {
            $groups['Kategoriler'][] = [(string)$c['name'], '/koleksiyon?category=' . (int)$c['id']];
        }
        foreach ($db->query("SELECT id, name FROM brands ORDER BY name ASC")->fetchAll() as $b) {
            $groups['Markalar'][] = [(string)$b['name'], '/koleksiyon?brand=' . (int)$b['id']];
        }
    } catch (Throwable $e) {
        // hedef listesi boş kalabilir; özel adres yine girilebilir
    }
    return $groups;
}

/** Aktif kuponların kodları (yeniden eskiye). */
function admin_active_coupon_codes(PDO $db): array
{
    try {
        return $db->query("SELECT code FROM coupons WHERE is_active = 1 AND (expires_at IS NULL OR expires_at >= CURDATE()) ORDER BY id DESC")->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        return [];
    }
}

/** campaigns tablosunu yoksa oluşturur (idempotent). Başarısızsa false. */
function admin_ensure_campaigns(PDO $db): bool
{
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS campaigns (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(120) NOT NULL,
            subtitle VARCHAR(255) NOT NULL DEFAULT '',
            badge VARCHAR(40) NOT NULL DEFAULT '',
            coupon_code VARCHAR(40) NOT NULL DEFAULT '',
            cta_text VARCHAR(40) NOT NULL DEFAULT '',
            cta_url VARCHAR(255) NOT NULL DEFAULT '',
            image VARCHAR(255) NOT NULL DEFAULT '',
            is_active TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        return true;
    } catch (Throwable $e) {
        error_log('VARENSA campaigns tablosu olusturulamadi: ' . $e->getMessage());
        return false;
    }
}

/**
 * Yüklenen görseli doğrular (boyut, gerçek MIME, görüntü ölçüsü) ve uploads klasörüne rastgele adla kaydeder.
 * Başarıda dosya adı, hatada null döner ve $error doldurulur.
 */
function admin_save_image(array $file, string $prefix, string &$error): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $error = 'Görsel yüklenirken bir hata oluştu. Lütfen tekrar deneyin.';
        return null;
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        $error = 'Görsel en fazla 5 MB olabilir.';
        return null;
    }
    $mime    = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
        $error = 'Yalnızca JPG, PNG veya WebP formatında geçerli bir görsel yükleyebilirsiniz.';
        return null;
    }
    $dir = dirname(__DIR__) . '/assets/uploads';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $name = $prefix . '-' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        $error = 'Görsel sunucuya kaydedilemedi. Klasör yazma izinlerini kontrol edin.';
        return null;
    }
    return $name;
}

/** Yalnızca bu modülün yüklediği görseli siler. */
function admin_delete_upload(string $file, string $prefix): void
{
    $file = basename($file);
    if ($file !== '' && str_starts_with($file, $prefix . '-')) {
        $path = dirname(__DIR__) . '/assets/uploads/' . $file;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

/**
 * promo_cards tablosunu yoksa oluşturur (idempotent). İlk oluşturulurken mevcut tek kart ayarlarını
 * (settings: promo_*) ilk kart olarak aktarır; böylece yayındaki kart ve içeriği kaybolmaz.
 */
function admin_ensure_promo_cards(PDO $db): bool
{
    try {
        $existed = (bool)$db->query("SHOW TABLES LIKE 'promo_cards'")->fetchColumn();
        $db->exec("CREATE TABLE IF NOT EXISTS promo_cards (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            label VARCHAR(40) NOT NULL DEFAULT '',
            title VARCHAR(90) NOT NULL DEFAULT '',
            text VARCHAR(160) NOT NULL DEFAULT '',
            coupon_code VARCHAR(40) NOT NULL DEFAULT '',
            cta_text VARCHAR(30) NOT NULL DEFAULT '',
            cta_url VARCHAR(255) NOT NULL DEFAULT '/koleksiyon',
            links TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (!$existed) {
            $s = $db->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'promo\_%'")->fetchAll(PDO::FETCH_KEY_PAIR);
            $db->prepare("INSERT INTO promo_cards (label, title, text, coupon_code, cta_text, cta_url, links, is_active) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([
                   (string)($s['promo_label'] ?? ''), (string)($s['promo_title'] ?? ''), (string)($s['promo_text'] ?? ''),
                   (string)($s['promo_coupon'] ?? ''), (string)($s['promo_cta_text'] ?? ''),
                   (string)(($s['promo_cta_url'] ?? '') !== '' ? $s['promo_cta_url'] : '/koleksiyon'),
                   (string)($s['promo_links'] ?? ''), (($s['promo_enabled'] ?? '1') === '0') ? 0 : 1,
               ]);
        }
        return true;
    } catch (Throwable $e) {
        error_log('VARENSA promo_cards tablosu hazirlanamadi: ' . $e->getMessage());
        return false;
    }
}

/** products.seasons sütununu (NULL = akorlardan otomatik) yoksa ekler (idempotent). Başarısızsa false. */
function admin_ensure_seasons_column(PDO $db): bool
{
    try {
        if ($db->query("SHOW COLUMNS FROM products LIKE 'seasons'")->fetch()) {
            return true;
        }
        $db->exec("ALTER TABLE products ADD COLUMN seasons VARCHAR(60) NULL DEFAULT NULL");
        return true;
    } catch (Throwable $e) {
        error_log('VARENSA products.seasons sutunu eklenemedi: ' . $e->getMessage());
        return false;
    }
}
