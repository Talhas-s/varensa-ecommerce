<div align="center">

# VARENSA

**Lüks designer & niş parfüm e-ticaret platformu — özel admin paneli, koku akor sistemi ve AJAX sepet ile PHP 8, MySQL & Vanilla JS kullanılarak sıfırdan geliştirildi.**

[![Canlı Demo](https://img.shields.io/badge/Canl%C4%B1_Demo-varensa.gt.tc-C9A227?style=for-the-badge&logo=googlechrome&logoColor=white)]([https://varensa.gt.tc](https://varensa.talhasehidoglu.com/))

![PHP](https://img.shields.io/badge/PHP_8-777BB4?style=flat-square&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-4479A1?style=flat-square&logo=mysql&logoColor=white)
![JavaScript](https://img.shields.io/badge/Vanilla_JS-F7DF1E?style=flat-square&logo=javascript&logoColor=black)
![HTML5](https://img.shields.io/badge/HTML5-E34F26?style=flat-square&logo=html5&logoColor=white)
![CSS3](https://img.shields.io/badge/CSS3-1572B6?style=flat-square&logo=css3&logoColor=white)
![Apache](https://img.shields.io/badge/Apache-D22128?style=flat-square&logo=apache&logoColor=white)

</div>

![VARENSA ana sayfa](docs/screenshots/01-home.png)

---

## Öne Çıkan Özellikler

### Müşteri Tarafı
- **Antrasit–altın lüks arayüz** — framework kullanılmadan, design token tabanlı özel CSS mimarisi.
- **Koku notaları ve ana akorlar** — üst / kalp / dip nota piramidi, yüzdesel akor çubukları ve önerilen mevsim gösterimi.
- **Hacim (variant) seçimi** — her ürün için ayrı fiyat ve stok takibi olan ml seçenekleri.
- **AJAX sepet ve kupon sistemi** — sayfa yenilemeden ürün ekleme, adet güncelleme, kupon uygulama; ücretsiz kargo ilerleme çubuğu.
- **Çoklu kampanya kartları** — admin panelinden yönetilen, kupon kodlu ana sayfa kampanya alanları.
- **Akıllı arama** — Türkçe karakter normalizasyonu ve yazım hatasına toleranslı (fuzzy) ürün / marka / nota araması.
- **Kullanıcı hesabı** — kayıt/giriş, favoriler, sipariş takibi ve yazdırılabilir fatura.
- **Mobil uyumlu** — tüm sayfalar responsive tasarım.

### Yönetim Paneli
- Gelir analizi grafiği ve sipariş durumu özetleri içeren **dashboard**.
- **Ürün yönetimi** (çoklu görsel, varyant, nota/akor girişi), kategori ve marka yönetimi.
- **Sipariş yönetimi** — durum güncelleme, sipariş onayı ve kargo aşamasında müşteriye otomatik e-posta bildirimi.
- **Kampanya & kupon yönetimi**, müşteri listesi, yorum onayı, iletişim mesajları.
- Site ayarları (vitrin görseli, iletişim bilgileri, kargo limiti) ve çoklu admin hesabı.

### SEO & Güvenlik
- Dinamik **`sitemap.php`** (`/sitemap.xml`), **`robots.txt`**, Schema.org JSON-LD ve SEO dostu URL'ler (`/urun/{slug}`).
- PDO **prepared statements**, tüm POST formlarında **CSRF** koruması, `password_hash` ile şifreleme.
- Giriş denemelerinde **rate limiting**, güvenli dosya yükleme kontrolü ve `.htaccess` güvenlik başlıkları.
- Mobil/harici istemciler için Bearer token tabanlı **REST API** (`/api/v1`).

---

## Ekran Görüntüleri

| Ürün Detayı | Koku Akorları & Notalar |
|:---:|:---:|
| ![Ürün detay](docs/screenshots/02-product-detail.png) | ![Akorlar ve notalar](docs/screenshots/03-fragrance-accords.png) |
| **AJAX Sepet & Kupon** | **Admin Dashboard** |
| ![Sepet](docs/screenshots/04-cart.png) | ![Admin paneli](docs/screenshots/05-admin-dashboard.png) |

---

## Kullanılan Teknolojiler

| Katman | Teknoloji |
|---|---|
| Backend | PHP 8 (PDO, session, native SMTP mailer) |
| Veritabanı | MySQL 8 (InnoDB, foreign key ilişkileri) |
| Frontend | HTML5, CSS3 (custom properties), Vanilla JavaScript, AJAX / Fetch API |
| Sunucu | Apache (`mod_rewrite`, `.htaccess`) |
| Araçlar | Laragon, HeidiSQL, Git, Figma |

---

## Yerel Kurulum

**Gereksinimler:** PHP 8.1+, MySQL 8 (veya MariaDB 10.4+), Apache + `mod_rewrite`

> Uygulama kök dizin (`/`) yollarını kullandığı için bir alan adının köküne kurulmalıdır. Laragon bunu otomatik olarak `http://varensa-ecommerce.test` şeklinde yapar.

1. **Projeyi klonlayın**
   ```bash
   # Laragon: C:\laragon\www   |   XAMPP: C:\xampp\htdocs
   git clone https://github.com/Talhas-s/varensa-ecommerce.git
   ```

2. **Veritabanını oluşturun ve şemayı içe aktarın** (HeidiSQL, phpMyAdmin veya terminal ile)
   ```bash
   mysql -u root -e "CREATE DATABASE varensa_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   mysql -u root varensa_db < database/varensa_schema.sql
   ```

3. **Yapılandırma dosyalarını oluşturun**
   ```bash
   cp config/config.example.php config/config.php
   cp config/mail.example.php   config/mail.php
   ```
   `config/config.php` içindeki `$host`, `$dbname`, `$username`, `$password` değerlerini kendi ortamınıza göre düzenleyin. E-posta `demo` modunda gönderilmez, `storage/mail-logs/` altına kaydedilir.

4. **Çalıştırın**
   - **Laragon:** *Menu → Apache → Reload* sonrası `http://varensa-ecommerce.test`
   - **XAMPP:** `httpd-vhosts.conf` içinde proje klasörünü gösteren bir VirtualHost tanımlayın.

5. **Admin paneli:** `/admin` — kullanıcı adı `admin`, şifre `Admin12345` *(ilk girişten sonra değiştirin)*

---

## Proje Yapısı

```
├── admin/          # Yönetim paneli sayfaları
├── api/            # AJAX arama + REST API (v1)
├── assets/         # CSS, JS, görseller ve ürün yüklemeleri
├── config/         # Yapılandırma ve yardımcı fonksiyonlar
├── database/       # Temiz veritabanı şeması + örnek ürünler
├── includes/       # Header, footer, mailer, sipariş servisi
├── storage/        # Mail logları ve rate-limit verileri (git'e dahil değil)
└── *.php           # Mağaza sayfaları (ana sayfa, koleksiyon, ürün, sepet, ödeme...)
```

---

## Geliştirici

**Talha Şehidoğlu** — Web Tasarım & Junior Full-Stack Geliştirici

[![LinkedIn](https://img.shields.io/badge/LinkedIn-0A66C2?style=flat-square&logo=linkedin&logoColor=white)](https://www.linkedin.com/in/talha-sehidoglu)
[![GitHub](https://img.shields.io/badge/GitHub-181717?style=flat-square&logo=github&logoColor=white)](https://github.com/Talhas-s)

> Bu proje eğitim ve portfolyo amaçlıdır. Ürün görselleri ve marka adları ilgili marka sahiplerine aittir; gerçek satış yapılmamaktadır.
