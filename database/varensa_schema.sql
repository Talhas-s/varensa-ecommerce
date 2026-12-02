-- ============================================================
-- VARENSA — Database Schema & Sample Data
-- Tablo yapıları + örnek ürün/marka/kategori kayıtları.
-- Gerçek kullanıcı, sipariş, mesaj ve yorum verileri içermez.
--
-- Demo admin girişi:  kullanıcı adı: admin   şifre: Admin12345
-- (Kurulumdan sonra admin panelinden şifreyi değiştirin.)
-- ============================================================

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET NAMES utf8 */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

-- ------------------------------------------------------------
-- Table: admins
DROP TABLE IF EXISTS `admins`;
CREATE TABLE IF NOT EXISTS `admins` (
  `id` int NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ------------------------------------------------------------
-- Table: brands
DROP TABLE IF EXISTS `brands`;
CREATE TABLE IF NOT EXISTS `brands` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Sample data: brands
INSERT INTO `brands` (`id`, `name`, `slug`) VALUES
	(1, 'Dior', 'dior'),
	(2, 'Giorgio Armani', 'giorgio-armani'),
	(3, 'Jean Paul Gaultier', 'jean-paul-gaultier'),
	(4, 'Versace', 'versace'),
	(5, 'Yves Saint Laurent', 'yves-saint-laurent'),
	(6, 'Tom Ford', 'tom-ford'),
	(7, 'Chanel', 'chanel'),
	(8, 'Valentino', 'valentino'),
	(9, 'Paco Rabanne', 'paco-rabanne'),
	(10, 'Prada', 'prada'),
	(11, 'Gucci', 'gucci'),
	(12, 'Hermes', 'hermes'),
	(13, 'Creed', 'creed'),
	(14, 'Xerjoff', 'xerjoff'),
	(15, 'Kilian', 'kilian'),
	(16, 'Maison Francis Kurkdjian', 'maison-francis-kurkdjian'),
	(17, 'Givenchy', 'givenchy'),
	(18, 'Louis Vuitton', 'louis-vuitton'),
	(19, 'Bvlgari', 'bvlgari'),
	(21, 'Parfums de Marly', 'parfums-de-marly'),
	(22, 'Lancôme', 'lancome'),
	(23, 'Carolina Herrera', 'carolina-herrera'),
	(24, 'Initio', 'initio'),
	(25, 'Emporio Armani', 'emporio-armani'),
	(26, 'Mugler', 'mugler');

-- ------------------------------------------------------------
-- Table: campaigns
DROP TABLE IF EXISTS `campaigns`;
CREATE TABLE IF NOT EXISTS `campaigns` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(120) NOT NULL,
  `subtitle` varchar(255) NOT NULL DEFAULT '',
  `badge` varchar(40) NOT NULL DEFAULT '',
  `coupon_code` varchar(40) NOT NULL DEFAULT '',
  `cta_text` varchar(40) NOT NULL DEFAULT '',
  `cta_url` varchar(255) NOT NULL DEFAULT '',
  `image` varchar(255) NOT NULL DEFAULT '',
  `is_active` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ------------------------------------------------------------
-- Table: cart_items
DROP TABLE IF EXISTS `cart_items`;
CREATE TABLE IF NOT EXISTS `cart_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `product_id` int NOT NULL,
  `variant_id` int DEFAULT NULL,
  `quantity` int NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_cart_line` (`user_id`,`product_id`,`variant_id`),
  KEY `idx_cart_product` (`product_id`),
  CONSTRAINT `fk_cart_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: categories
DROP TABLE IF EXISTS `categories`;
CREATE TABLE IF NOT EXISTS `categories` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Sample data: categories
INSERT INTO `categories` (`id`, `name`, `slug`) VALUES
	(1, 'Erkek Parfümleri', 'erkek-parfumleri'),
	(2, 'Kadın Parfümleri', 'kadin-parfumleri'),
	(3, 'Unisex Parfümler', 'unisex-parfumler');

-- ------------------------------------------------------------
-- Table: contact_messages
DROP TABLE IF EXISTS `contact_messages`;
CREATE TABLE IF NOT EXISTS `contact_messages` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int DEFAULT NULL,
  `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `subject` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `admin_reply` text COLLATE utf8mb4_unicode_ci,
  `replied_at` timestamp NULL DEFAULT NULL,
  `is_read` tinyint NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_is_read` (`is_read`),
  KEY `fk_contact_user` (`user_id`),
  CONSTRAINT `fk_contact_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: coupons
DROP TABLE IF EXISTS `coupons`;
CREATE TABLE IF NOT EXISTS `coupons` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `discount_type` enum('percent','fixed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'percent',
  `discount_value` decimal(10,2) NOT NULL,
  `min_order_amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  `max_uses` int DEFAULT NULL,
  `used_count` int NOT NULL DEFAULT '0',
  `expires_at` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample data: coupons
INSERT INTO `coupons` (`id`, `code`, `discount_type`, `discount_value`, `min_order_amount`, `max_uses`, `used_count`, `expires_at`, `is_active`, `created_at`) VALUES
	(1, 'VARENSA10', 'percent', 10.00, 0.00, 50, 0, '2027-12-25', 1, '2026-11-20 15:32:54');

-- ------------------------------------------------------------
-- Table: favorites
DROP TABLE IF EXISTS `favorites`;
CREATE TABLE IF NOT EXISTS `favorites` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `product_id` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_user_product` (`user_id`,`product_id`),
  KEY `fk_fav_product` (`product_id`),
  CONSTRAINT `fk_fav_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fav_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: orders
DROP TABLE IF EXISTS `orders`;
CREATE TABLE IF NOT EXISTS `orders` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int DEFAULT NULL,
  `customer_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_email` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_phone` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `city` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `district` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `address` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `order_note` text COLLATE utf8mb4_unicode_ci,
  `payment_method` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Kapıda Ödeme',
  `total_amount` decimal(10,2) NOT NULL,
  `coupon_code` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discount_amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  `status` enum('Beklemede','Hazırlanıyor','Kargoya Verildi','Teslim Edildi','İptal Edildi') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Beklemede',
  `tracking_code` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `shipping_amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_code` (`order_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: order_items
DROP TABLE IF EXISTS `order_items`;
CREATE TABLE IF NOT EXISTS `order_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_id` int NOT NULL,
  `product_id` int NOT NULL,
  `variant_id` int DEFAULT NULL,
  `product_name` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `brand_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `volume` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit_price` decimal(10,2) NOT NULL,
  `quantity` int NOT NULL,
  `line_total` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_order_items_order` (`order_id`),
  CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: products
DROP TABLE IF EXISTS `products`;
CREATE TABLE IF NOT EXISTS `products` (
  `id` int NOT NULL AUTO_INCREMENT,
  `brand_id` int NOT NULL,
  `category_id` int NOT NULL,
  `name` varchar(150) NOT NULL,
  `slug` varchar(180) DEFAULT NULL,
  `concentration` varchar(50) DEFAULT 'Eau de Parfum',
  `volume` varchar(50) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `stock` int DEFAULT '10',
  `top_notes` varchar(255) DEFAULT NULL,
  `middle_notes` varchar(255) DEFAULT NULL,
  `base_notes` varchar(255) DEFAULT NULL,
  `accords` text,
  `description` text,
  `image` varchar(255) DEFAULT NULL,
  `is_featured` tinyint(1) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `old_price` decimal(10,2) DEFAULT NULL,
  `seasons` varchar(60) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `brand_id` (`brand_id`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `products_ibfk_1` FOREIGN KEY (`brand_id`) REFERENCES `brands` (`id`) ON DELETE CASCADE,
  CONSTRAINT `products_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Sample data: products
INSERT INTO `products` (`id`, `brand_id`, `category_id`, `name`, `slug`, `concentration`, `volume`, `price`, `stock`, `top_notes`, `middle_notes`, `base_notes`, `accords`, `description`, `image`, `is_featured`, `created_at`, `old_price`, `seasons`) VALUES
	(1, 3, 1, 'Le Male Elixir', 'le-male-elixir', 'Parfum', '125 ml', 7450.00, 21, 'Lavanta, Nane', 'Vanilya, Benzoin', 'Bal, Tonka Fasulyesi, Tütün', '[{"name":"Tatlı","level":100},{"name":"Vanilya","level":82},{"name":"Tütün","level":65},{"name":"Bal","level":48},{"name":"Aromatik","level":32}]', 'Le Male serisinin en yoğun, en tatlı ve en karizmatik yorumu. Lavanta ve nanenin aromatik açılışı vanilya ve benzoinin kadifemsi kalbine akar; bal, tonka fasulyesi ve tütünün oluşturduğu sıcak taban kokuyu ciltte saatlerce kalan, zengin ve baştan çıkarıcı bir izle tamamlar. Soğuk mevsimlerin ve geceye yakışan güçlü bir imza.', 'le-male-elixir-1795531650.png', 1, '2026-11-19 16:36:57', NULL, NULL),
	(3, 1, 1, 'Sauvage Elixir', 'sauvage-elixir', 'Elixir', '60 ml', 6950.00, 21, 'Greyfurt, Tarçın, Küçük Hindistan Cevizi, Kakule', 'Lavanta, Meyan Kökü', 'Sandal Ağacı, Amber, Paçuli, Haiti Vetiveri', '[{"name":"Baharatlı","level":100},{"name":"Amber","level":82},{"name":"Aromatik","level":65},{"name":"Odunsu","level":65},{"name":"Tatlı","level":48}]', 'Sauvage ailesinin en yoğun ve en karakterli yorumu. Greyfurtun parlak açılışı tarçın ve kakulenin sıcak baharatlarıyla buluşurken, meyan kökü ve lavanta kalbe yumuşak ama kararlı bir derinlik katar. Sandal ağacı ve amberin sardığı kuru bitiş, ciltte uzun süre kalan güçlü bir iz bırakır.', 'sauvage-elixir-1795708205.png', 1, '2026-11-26 13:59:24', NULL, NULL),
	(4, 7, 1, 'Bleu de Chanel', 'bleu-de-chanel', 'Eau de Parfum', '100 ml', 7650.00, 41, 'Greyfurt, Limon, Nane, Pembe Biber', 'Zencefil, Küçük Hindistan Cevizi, Yasemin', 'Tütsü, Amber, Sedir, Sandal Ağacı, Paçuli', '[{"name":"Odunsu","level":100},{"name":"Narenciye","level":82},{"name":"Aromatik","level":65},{"name":"Amber","level":48},{"name":"Baharatlı","level":32}]', 'Özgür ruhlu erkeğin zarif imzası. Narenciyenin ferah açılışı, zencefil ve yasemin kalbinden geçip tütsü, sedir ve sandal ağacının sakin gücüne uzanır. İş toplantısından akşam yemeğine her ortama yakışan, sofistike ve zamansız bir koku.', 'bleu-de-chanel-1795708196.png', 0, '2026-11-26 13:59:24', NULL, NULL),
	(5, 5, 1, 'Y', 'y', 'Eau de Parfum', '100 ml', 5850.00, 20, 'Elma, Zencefil, Bergamot', 'Adaçayı, Ardıç Meyvesi, Sardunya', 'Tonka Fasulyesi, Sedir, Amberwood, Vetiver, Tütsü', '[{"name":"Aromatik","level":100},{"name":"Odunsu","level":82},{"name":"Narenciye","level":65},{"name":"Amber","level":48},{"name":"Meyvemsi","level":32}]', 'Modern erkeğin temiz ve kendinden emin hali. Elma ve bergamotun ferahlığı adaçayı ile ardıç meyvesinin aromatik kalbinde derinleşir; tonka fasulyesi, sedir ve amberwood ise sıcak, odunsu bir son nota bırakır. Gündüzden geceye kolayca eşlik eden dengeli bir kompozisyon.', 'y-1795708187.png', 0, '2026-11-26 13:59:24', NULL, NULL),
	(6, 2, 1, 'Acqua di Giò Profondo', 'acqua-di-gi-profondo', 'Eau de Parfum', '100 ml', 4950.00, 46, 'Deniz Notaları, Bergamot, Yeşil Mandalina', 'Biberiye, Lavanta, Servi, Mastik', 'Paçuli, Mineral Notalar, Misk, Amber', '[{"name":"Sucul","level":100},{"name":"Ferah","level":82},{"name":"Aromatik","level":65},{"name":"Odunsu","level":48},{"name":"Misk","level":32}]', 'Akdeniz derinliklerinden ilham alan serin ve ferah bir koku. Deniz notaları ve yeşil mandalina, biberiye ile lavantanın aromatik kalbine akar; paçuli, mineral notalar ve misk ise dingin bir iz bırakır. Yaz günlerinin vazgeçilmezi.', 'acqua-di-gi-profondo-1795708178.png', 0, '2026-11-26 13:59:24', NULL, NULL),
	(7, 13, 1, 'Aventus', 'aventus', 'Eau de Parfum', '100 ml', 14500.00, 3, 'Bergamot, Siyah Frenk Üzümü, Elma, Ananas', 'Huş Ağacı, Gül, Fas Yasemini, Paçuli', 'Misk, Meşe Yosunu, Amber, Vanilya', '[{"name":"Meyvemsi","level":100},{"name":"Odunsu","level":82},{"name":"Dumanlı","level":65},{"name":"Misk","level":48},{"name":"Vanilya","level":32}]', 'Niş parfümerinin modern efsanesi. Ananas ve siyah frenk üzümünün canlı açılışı, huş ağacının dumanlı dokusu ve meşe yosununun toprağımsı derinliğiyle birleşir. Güç, başarı ve özgüveni anlatan, sınırlı stoklarla sunulan koleksiyon parçası.', 'aventus-1795708169.png', 1, '2026-11-26 13:59:24', NULL, NULL),
	(8, 21, 1, 'Layton', 'layton', 'Eau de Parfum', '125 ml', 10250.00, 16, 'Elma, Lavanta, Bergamot, Mandalina', 'Sardunya, Menekşe, Yasemin', 'Vanilya, Kakule, Sandal Ağacı, Karabiber, Paçuli, Gayak Ağacı', '[{"name":"Vanilya","level":100},{"name":"Aromatik","level":82},{"name":"Odunsu","level":65},{"name":"Tatlı","level":48},{"name":"Meyvemsi","level":32}]', 'Kadife dokulu vanilya ile aromatik lavantanın zarif buluşması. Elmanın tazeliği menekşe ve sardunya kalbinden geçerek kakule, sandal ağacı ve karabiberle zenginleşen sıcak bir tabana iner. Soğuk mevsimlerin sofistike ve etkileyici imzası.', 'layton-1795708156.png', 1, '2026-11-26 13:59:24', NULL, NULL),
	(9, 5, 2, 'Libre Intense', 'libre-intense', 'Eau de Parfum', '90 ml', 6450.00, 22, 'Mandalina, Lavanta', 'Portakal Çiçeği, Yasemin', 'Vanilya, Tonka Fasulyesi, Amber, Misk', '[{"name":"Vanilya","level":100},{"name":"Çiçeksi","level":82},{"name":"Lavanta","level":65},{"name":"Amber","level":48},{"name":"Misk","level":32}]', 'Özgürlüğün cesur ve tutkulu yorumu. Lavantanın aromatik zarafeti portakal çiçeği ve yasemin ile buluşur; vanilya, tonka fasulyesi ve amberden oluşan sıcak taban kokuya baştan çıkarıcı bir yoğunluk kazandırır. Gece şıklığının güçlü tercihi.', 'libre-intense-1795708147.png', 1, '2026-11-26 13:59:24', NULL, NULL),
	(10, 21, 2, 'Delina Exclusif', 'delina-exclusif', 'Parfum', '75 ml', 12950.00, 14, 'Liçi, Ravent, Bergamot, Küçük Hindistan Cevizi', 'Türk Gülü, Şakayık, Misk', 'Vanilya, Kaşmeran, Sedir, Tütsü', '[{"name":"Çiçeksi","level":100},{"name":"Tatlı","level":82},{"name":"Pudramsı","level":65},{"name":"Vanilya","level":48},{"name":"Misk","level":32}]', 'Delina\'nın daha yoğun, daha kadifemsi ve daha iddialı hali. Liçi ve raventin parlak açılışı Türk gülü ile şakayığın zarif kalbine akar; vanilya, kaşmeran ve tütsüyle sarılan taban, ciltte uzun süre kalan lüks bir iz bırakır.', 'delina-exclusif-1795708138.png', 1, '2026-11-26 13:59:24', NULL, NULL),
	(11, 22, 2, 'La Vie Est Belle', 'la-vie-est-belle', 'Eau de Parfum', '75 ml', 4850.00, 58, 'Siyah Frenk Üzümü, Armut', 'İris, Yasemin, Portakal Çiçeği', 'Pralin, Vanilya, Tonka Fasulyesi, Paçuli', '[{"name":"Tatlı","level":100},{"name":"Pudramsı","level":82},{"name":"Vanilya","level":65},{"name":"Çiçeksi","level":48},{"name":"Meyvemsi","level":32}]', 'Mutluluğu şişeye hapseden iris odaklı gurme bir koku. Armut ve siyah frenk üzümünün neşeli açılışı, iris ve yasemin kalbinden pralin ve vanilyanın şekerli sıcaklığına uzanır. Günlük kullanımda bile ışıldayan, kolay sevilen bir imza.', 'la-vie-est-belle-1795708128.png', 0, '2026-11-26 13:59:24', NULL, NULL),
	(12, 1, 2, 'Hypnotic Poison', 'hypnotic-poison', 'Eau de Parfum', '100 ml', 6150.00, 13, 'Erik, Kayısı, Hindistan Cevizi', 'Sambak Yasemini, Tüberoz, Vadi Zambağı', 'Badem, Vanilya, Sandal Ağacı, Misk', '[{"name":"Vanilya","level":100},{"name":"Tatlı","level":82},{"name":"Çiçeksi","level":65},{"name":"Bademsi","level":48},{"name":"Pudramsı","level":32}]', 'Büyüleyici, sıcak ve unutulmaz. Erik ve kayısının meyvemsi tatlığı sambak yasemini ile tüberozun kremsi çiçeklerine karışır; badem ve vanilya ise kokuyu hipnotize edici, hafif pudramsı bir bitişe taşır. Akşam davetlerinin cesur seçimi.', 'hypnotic-poison-1795708117.png', 0, '2026-11-26 13:59:24', NULL, NULL),
	(13, 7, 2, 'Coco Mademoiselle', 'coco-mademoiselle', 'Eau de Parfum', '100 ml', 7250.00, 35, 'Portakal, Bergamot, Mandalina, Greyfurt', 'Yasemin, Türk Gülü, Mimoza', 'Paçuli, Vetiver, Vanilya, Tonka Fasulyesi, Beyaz Misk', '[{"name":"Narenciye","level":100},{"name":"Çiçeksi","level":82},{"name":"Paçuli","level":65},{"name":"Vanilya","level":48},{"name":"Misk","level":32}]', 'Genç, bağımsız ve zarif bir kadının parfümü. Parlak narenciye açılışı gül ve yasemin kalbinde yumuşar; paçuli, vetiver ve beyaz miskin oluşturduğu sofistike taban kokuya modern bir çekicilik katar. Zamansız bir Chanel klasiği.', 'coco-mademoiselle-1795708095.png', 1, '2026-11-26 13:59:24', NULL, NULL),
	(14, 23, 2, 'Good Girl', 'good-girl', 'Eau de Parfum', '80 ml', 4950.00, 8, 'Badem, Kahve, Bergamot, Limon', 'Tüberoz, Sambak Yasemini, Portakal Çiçeği, İris Kökü', 'Tonka Fasulyesi, Kakao, Vanilya, Pralin, Sandal Ağacı', '[{"name":"Tatlı","level":100},{"name":"Çiçeksi","level":82},{"name":"Vanilya","level":65},{"name":"Kakao","level":48},{"name":"Odunsu","level":32}]', 'İyi ve kötünün cesur dengesi. Badem ve kahvenin sıcak açılışı tüberoz ile yasemin kalbinde çiçeksi bir zarafete bürünür; tonka fasulyesi, kakao ve vanilya ise kokuyu baştan çıkarıcı bir tatlılıkla tamamlar. Stoklar sınırlıdır.', 'good-girl-1795708082.png', 0, '2026-11-26 13:59:24', NULL, NULL),
	(15, 15, 3, 'Angels\' Share', 'angels-share', 'Eau de Parfum', '50 ml', 11450.00, 9, 'Konyak, Tarçın', 'Meşe, Tonka Fasulyesi, Pralin', 'Vanilya, Sandal Ağacı, Benzoin', '[{"name":"Tatlı","level":100},{"name":"Vanilya","level":82},{"name":"Baharatlı","level":65},{"name":"Odunsu","level":48},{"name":"Amber","level":32}]', 'Konyak fıçılarından süzülen "meleklerin payı"ndan ilham alan sıcak, tatlı ve sarhoş edici bir koku. Tarçın ve konyağın ışıltılı açılışı, meşe ve pralinin kremsi kalbinde derinleşir; vanilya ve sandal ağacı kış akşamlarına yakışan yumuşak bir iz bırakır.', 'angels-share-1795708072.png', 1, '2026-11-26 13:59:24', NULL, NULL),
	(16, 16, 3, 'Baccarat Rouge 540 Extrait', 'baccarat-rouge-540-extrait', 'Extrait de Parfum', '70 ml', 14500.00, 18, 'Safran, Yasemin', 'Amberwood, Amber', 'Ladin Reçinesi, Sedir', '[{"name":"Amber","level":100},{"name":"Odunsu","level":82},{"name":"Tatlı","level":65},{"name":"Çiçeksi","level":48},{"name":"Baharatlı","level":32}]', 'Kristal parıltısını andıran, ışık dolu ve zarif bir yoğunluk. Safran ve yasemin amberwood ile birleşerek havadar ama yüksek hacimli bir iz oluşturur; ladin reçinesi ve sedir tabanı ise kokuyu ciltte saatlerce taşır. Parfümeri dünyasının en çok konuşulan Extrait\'lerinden biri.', 'baccarat-rouge-540-extrait-1795708065.png', 1, '2026-11-26 13:59:24', NULL, NULL),
	(17, 18, 3, 'L\'Immensité', 'l-immensit', 'Eau de Parfum', '100 ml', 13250.00, 12, 'Bergamot, Greyfurt, Zencefil', 'Ambroxan, Adaçayı, Sardunya', 'Labdanum, Amber, Paçuli', '[{"name":"Narenciye","level":100},{"name":"Aromatik","level":82},{"name":"Amber","level":65},{"name":"Odunsu","level":48},{"name":"Baharatlı","level":32}]', 'Sonsuz ufukların ferah ve ışıltılı yorumu. Greyfurt ve zencefilin canlı açılışı ambroxan ile adaçayının aromatik kalbine, oradan labdanum ve amberin yumuşak derinliğine geçer. Hem kadına hem erkeğe yakışan, güçlü ve sofistike bir imza.', 'l-immensit-1795708056.png', 0, '2026-11-26 13:59:24', NULL, NULL),
	(18, 6, 3, 'Lost Cherry', 'lost-cherry', 'Eau de Parfum', '50 ml', 11650.00, 16, 'Siyah Kiraz, Kiraz Likörü, Acı Badem', 'Türk Gülü, Sambak Yasemini', 'Kavrulmuş Tonka Fasulyesi, Peru Balsamı, Sandal Ağacı, Sedir, Vetiver', '[{"name":"Meyvemsi","level":100},{"name":"Tatlı","level":82},{"name":"Bademsi","level":65},{"name":"Çiçeksi","level":48},{"name":"Odunsu","level":32}]', 'Cesur, cilveli ve tamamen bağımlılık yaratan bir yorum. Parlak siyah kiraz ve kiraz likörü, acı badem ile gülün kalbinde buluşur; kavrulmuş tonka fasulyesi ve Peru balsamının sıcaklığı kokuyu lüks bir tatlılıkla tamamlar.', 'lost-cherry-1795708046.png', 1, '2026-11-26 13:59:24', NULL, NULL),
	(19, 24, 3, 'Oud for Greatness', 'oud-for-greatness', 'Eau de Parfum', '90 ml', 10850.00, 6, 'Safran, Küçük Hindistan Cevizi, Lavanta', 'Oud, Paçuli', 'Misk, Odunsu Notalar', '[{"name":"Oud","level":100},{"name":"Baharatlı","level":82},{"name":"Odunsu","level":65},{"name":"Misk","level":48},{"name":"Lavanta","level":32}]', 'Büyüklüğü hissettiren güçlü bir oud kompozisyonu. Safran, küçük hindistan cevizi ve lavantanın baharatlı açılışı, oud ve paçulinin derin, koyu dokusuna dönüşür; misk ise kokuyu yumuşatarak ciltte uzun süre kalıcı bir etki bırakır. Stokları sınırlıdır.', 'oud-for-greatness-1795708038.png', 0, '2026-11-26 13:59:24', NULL, NULL),
	(20, 14, 3, 'Naxos', 'naxos', 'Eau de Parfum', '100 ml', 8950.00, 20, 'Lavanta, Bergamot, Limon, Tarçın', 'Bal, Kaşmeran, Yasemin', 'Tütün, Vanilya, Tonka Fasulyesi', '[{"name":"Tütün","level":100},{"name":"Bal","level":82},{"name":"Vanilya","level":65},{"name":"Lavanta","level":48},{"name":"Baharatlı","level":32}]', 'Sicilya\'nın güneşli adalarından esinlenen bal ve tütün şöleni. Narenciye ve lavantanın parlak açılışı, balın altın rengi kalbinde yumuşar; tütün, vanilya ve tonka fasulyesi ise kokuya zengin, kadifemsi ve lüks bir bitiş sağlar.', 'naxos-1795708025.png', 0, '2026-11-26 13:59:24', NULL, NULL),
	(21, 25, 1, 'Stronger With You Intensely', 'stronger-with-you-intensely', 'Eau de Parfum', '100 ml', 4250.00, 40, 'Pembe Biber, Kestane Aksanı, Menekşe Yaprağı', 'Lavanta, Adaçayı, Tarçın, Karamel', 'Vanilya, Tonka Fasulyesi, Amberwood, Süet', '[{"name":"Tatlı","level":100},{"name":"Vanilya","level":82},{"name":"Baharatlı","level":65},{"name":"Amber","level":48},{"name":"Aromatik","level":32}]', 'Armani\'nin sevilen Stronger With You serisinin daha derin ve daha cesur yorumu. Pembe biber ve menekşe yaprağının canlı açılışı lavanta, tarçın ve karamel kalbinde yumuşar; vanilya, tonka fasulyesi ve süetin sıcaklığı ise kokuya kadifemsi, uzun soluklu bir iz bırakır. Serin akşamlar için tatlı ama karakterli bir tercih.', 'stronger-with-you-intensely-1795708017.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(22, 25, 1, 'Stronger With You Absolutely', 'stronger-with-you-absolutely', 'Parfum', '100 ml', 5450.00, 22, 'Rom, Elemi, Bergamot', 'Lavanta, Davana', 'Vanilya, Kestane, Sedir, Paçuli', '[{"name":"Tatlı","level":100},{"name":"Vanilya","level":82},{"name":"Odunsu","level":65},{"name":"Aromatik","level":48},{"name":"Amber","level":32}]', 'Serinin en yoğun ve en şık hali. Rom ve bergamotun parlak açılışı lavantanın aromatik zarafetiyle birleşir; vanilya, kestane ve sedirden oluşan kadifemsi taban kokuyu sıcak, tatlı ve sofistike bir imzaya dönüştürür. Özel akşamların kendinden emin parfümü.', 'stronger-with-you-absolutely-1795708010.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(23, 4, 1, 'Eros', 'eros', 'Eau de Parfum', '100 ml', 4150.00, 51, 'İtalyan Limonu, Mandalina, Nane Yağı, Şekerlenmiş Elma', 'Sardunya, Adaçayı, Ambermax', 'Atlas ve Virginia Sediri, Vetiver, Paçuli, Sandal Ağacı, Vanilya', '[{"name":"Vanilya","level":100},{"name":"Ferah","level":82},{"name":"Tatlı","level":65},{"name":"Odunsu","level":48},{"name":"Narenciye","level":32}]', 'Antik Yunan\'ın aşk tanrısından ilham alan enerjik ve baştan çıkarıcı bir koku. İtalyan limonu, mandalina ve naneden oluşan ferah açılış, sardunya ve adaçayı kalbinden geçerek vanilya, sedir ve paçulinin sıcak tabanına iner. Gündüzden geceye cesur bir iz.', 'eros-1795708002.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(24, 4, 1, 'Dylan Blue', 'dylan-blue', 'Eau de Toilette', '100 ml', 3750.00, 55, 'Bergamot, Greyfurt, İncir Yaprağı, Su Notaları', 'Karabiber, Menekşe, Paçuli, Papirüs', 'Misk, Tonka Fasulyesi, Safran, Tütsü', '[{"name":"Narenciye","level":100},{"name":"Aromatik","level":82},{"name":"Baharatlı","level":65},{"name":"Odunsu","level":48},{"name":"Sucul","level":32}]', 'Akdeniz\'in enerjisini ve Versace\'nin cesur estetiğini bir araya getiren aromatik ve ferah bir klasik. Bergamot ve greyfurtun canlı açılışı karabiber ve paçuli kalbinde derinleşir; misk, tonka fasulyesi ve tütsüyle tamamlanan taban kokuya modern bir maskülenlik katar.', 'dylan-blue-1795707991.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(25, 1, 1, 'Homme Intense', 'homme-intense', 'Eau de Parfum', '100 ml', 6950.00, 8, 'Lavanta, Armut', 'İris, Ambrette', 'Vetiver, Sedir, Deri', '[{"name":"Pudramsı","level":100},{"name":"Odunsu","level":82},{"name":"Aromatik","level":65},{"name":"Deri","level":48},{"name":"Misk","level":32}]', 'Dior\'un zarif ve pudramsı erkek imzası. Lavantanın aromatik açılışı iris ve armut kalbinde kadifeleşir; vetiver ve sedirden oluşan tabanda ise sakin, rafine bir güç hissedilir. Kıyafetin bir parçası gibi duran, sofistike ve zamansız bir koku. Stokları sınırlıdır.', 'homme-intense-1795707983.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(26, 1, 1, 'Sauvage', 'sauvage', 'Eau de Parfum', '100 ml', 6450.00, 44, 'Kalabria Bergamotu, Karabiber', 'Sişuan Biberi, Lavanta, Pembe Biber, Sardunya', 'Ambroksan, Sedir, Labdanum', '[{"name":"Baharatlı","level":100},{"name":"Aromatik","level":82},{"name":"Odunsu","level":65},{"name":"Amber","level":48},{"name":"Ferah","level":32}]', 'Ham gücü ve zarafeti bir arada sunan modern klasik. Kalabria bergamotu ve karabiberin canlı açılışı Sişuan biberi, lavanta ve sardunya kalbinde olgunlaşır; ambroksan, sedir ve labdanum ise ciltte uzun süre kalan güçlü bir iz bırakır.', 'sauvage-1795707977.png', 1, '2026-11-26 14:27:11', NULL, NULL),
	(27, 9, 1, '1 Million Elixir', '1-million-elixir', 'Parfum', '100 ml', 5350.00, 27, 'Elma, Davana', 'Şam Gülü, Osmanthus, Sedir', 'Vanilya, Tonka Fasulyesi, Paçuli', '[{"name":"Tatlı","level":100},{"name":"Vanilya","level":82},{"name":"Meyvemsi","level":65},{"name":"Çiçeksi","level":48},{"name":"Odunsu","level":32}]', 'Altın külçesi şişesiyle ünlü serinin en yoğun, en baştan çıkarıcı yorumu. Elma ve davananın meyvemsi açılışı gül, osmanthus ve sedir kalbinde derinleşir; vanilya, tonka fasulyesi ve paçuli kokuya kadifemsi, lüks bir bitiş verir.', '1-million-elixir-1795707958.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(28, 9, 1, 'Invictus Victory Elixir', 'invictus-victory-elixir', 'Parfum', '100 ml', 5250.00, 8, 'Lavandin, Yeşil Kakule, Karabiber', 'Tütsü, Paçuli', 'Vanilya, Tonka Fasulyesi', '[{"name":"Vanilya","level":100},{"name":"Aromatik","level":82},{"name":"Baharatlı","level":65},{"name":"Dumanlı","level":48},{"name":"Paçuli","level":32}]', 'Zaferin ve cesaretin yoğun hali. Lavandin, yeşil kakule ve karabiberin enerjik açılışı tütsü ve paçulinin dumanlı kalbine akar; vanilya ve tonka fasulyesi ise sıcak, tatlı ve kalıcı bir son bırakır. Güçlü bir akşam parfümü.', 'invictus-victory-elixir-1795707950.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(29, 3, 1, 'Le Beau Le Parfum', 'le-beau-le-parfum', 'Eau de Parfum', '125 ml', 5850.00, 23, 'Hindistan Cevizi Ağacı, Ananas, Zencefil', 'Tonka Fasulyesi', 'Sandal Ağacı, Amber', '[{"name":"Tatlı","level":100},{"name":"Odunsu","level":82},{"name":"Meyvemsi","level":65},{"name":"Vanilya","level":48},{"name":"Amber","level":32}]', 'Cennet adasının sıcaklığını şişeye taşıyan egzotik ve kadifemsi bir koku. Hindistan cevizi ağacı, ananas ve zencefilin tropikal açılışı tonka fasulyesiyle yumuşar; sandal ağacı ve amberin sardığı taban ciltte uzun süre kalan sıcak bir iz bırakır.', 'le-beau-le-parfum-1795707942.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(30, 3, 1, 'Ultra Male', 'ultra-male', 'Eau de Toilette', '125 ml', 4550.00, 49, 'Bergamot, Armut, Siyah Lavanta, Nane', 'Tarçın, Adaçayı', 'Siyah Vanilya, Amber, Sedir, Paçuli', '[{"name":"Tatlı","level":100},{"name":"Vanilya","level":82},{"name":"Aromatik","level":65},{"name":"Baharatlı","level":48},{"name":"Amber","level":32}]', 'Jean Paul Gaultier\'nin cesur ve tatlı baharatlı imzası. Armut ve nanenin ferah açılışı siyah lavanta, tarçın ve adaçayı kalbinde derinleşir; siyah vanilya, amber ve sedir ise kokuyu karizmatik, kalıcı bir izle tamamlar. Geceye çıkanların seçimi.', 'ultra-male-1795707931.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(31, 8, 1, 'Uomo Born in Roma Intense', 'uomo-born-in-roma-intense', 'Eau de Parfum', '100 ml', 5150.00, 25, 'Zencefil, Bourbon Vanilya', 'Küçük Hindistan Cevizi, Lavandin', 'Tütsülenmiş Vetiver, Amber', '[{"name":"Amber","level":100},{"name":"Vanilya","level":82},{"name":"Aromatik","level":65},{"name":"Baharatlı","level":48},{"name":"Odunsu","level":32}]', 'Roma sokaklarının sıcaklığını ve gücünü taşıyan ambersi bir fougère. Zencefil ve bourbon vanilyanın sıcak açılışı küçük hindistan cevizi ve lavandin kalbinde derinleşir; tütsülenmiş vetiver ve amber kokuya sofistike ve karizmatik bir derinlik verir.', 'uomo-born-in-roma-intense-1795707923.png', 1, '2026-11-26 14:27:11', NULL, NULL),
	(32, 10, 1, 'L\'Homme', 'l-homme', 'Eau de Toilette', '100 ml', 4850.00, 37, 'Neroli, Menekşe', 'Sardunya, İris, Karabiber', 'Amber, Sedir, Paçuli', '[{"name":"Pudramsı","level":100},{"name":"Odunsu","level":82},{"name":"Amber","level":65},{"name":"Çiçeksi","level":48},{"name":"Baharatlı","level":32}]', 'Prada\'nın sade, temiz ve zarif erkek klasiği. Neroli ve menekşenin parlak açılışı sardunya, iris ve karabiber kalbinde olgunlaşır; amber, sedir ve paçuli ise kokuya sakin, kendinden emin bir iz kazandırır. Ofisten akşam yemeğine her ortama yakışır.', 'l-homme-1795707914.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(33, 1, 2, 'J\'adore', 'j-adore', 'Eau de Parfum', '100 ml', 6850.00, 41, 'Armut, Şeftali, Mandalina, Manolya', 'Yasemin, Vadi Zambağı, Tüberoz, Gül', 'Misk, Vanilya, Böğürtlen, Sedir', '[{"name":"Çiçeksi","level":100},{"name":"Meyvemsi","level":82},{"name":"Pudramsı","level":65},{"name":"Vanilya","level":48},{"name":"Misk","level":32}]', 'Çiçek buketinin altın çağını anlatan ikonik bir klasik. Armut, şeftali ve manolyanın ışıltılı açılışı yasemin, tüberoz ve gül kalbinde çiçek bahçesine dönüşür; misk, vanilya ve sedirle tamamlanan taban kokuya zarif, zamansız bir kadınsılık katar.', 'j-adore-1795707902.png', 1, '2026-11-26 14:27:11', NULL, NULL),
	(34, 1, 2, 'Miss Dior', 'miss-dior', 'Eau de Parfum', '100 ml', 6950.00, 28, 'İris, Şakayık, Vadi Zambağı', 'Centifolia Gülü, Kayısı, Şeftali', 'Vanilya, Misk, Tonka Fasulyesi, Sandal Ağacı, Benzoin', '[{"name":"Çiçeksi","level":100},{"name":"Pudramsı","level":82},{"name":"Vanilya","level":65},{"name":"Meyvemsi","level":48},{"name":"Misk","level":32}]', 'Aşkın ve çiçeklerin parfümü. İris ve şakayığın ferah açılışı Centifolia gülü, kayısı ve şeftalinin yumuşak kalbine akar; vanilya, misk ve sandal ağacı ise kokuya romantik, pudramsı bir bitiş sağlar.', 'miss-dior-1795707871.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(35, 4, 2, 'Bright Crystal', 'bright-crystal', 'Eau de Toilette', '90 ml', 3650.00, 59, 'Yuzu, Buz Akoru, Nar', 'Şakayık, Manolya, Lotus Çiçeği', 'Mahun, Amber, Misk', '[{"name":"Çiçeksi","level":100},{"name":"Meyvemsi","level":82},{"name":"Ferah","level":65},{"name":"Misk","level":48},{"name":"Odunsu","level":32}]', 'Parlak ve ferah bir çiçeksi meyve kokusu. Yuzu, buz akoru ve narın canlı açılışı şakayık, manolya ve lotus çiçeği kalbinde yumuşar; mahun, amber ve misk ise kokuya zarif bir kadınsılık katar. Yaz günlerinin ışıltılı tercihi.', 'bright-crystal-1795707830.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(36, 4, 2, 'Crystal Noir', 'crystal-noir', 'Eau de Parfum', '90 ml', 4250.00, 5, 'Zencefil, Kakule, Karabiber', 'Portakal Çiçeği, Şakayık, Gardenya, Hindistan Cevizi', 'Sandal Ağacı, Misk, Amber', '[{"name":"Çiçeksi","level":100},{"name":"Baharatlı","level":82},{"name":"Odunsu","level":65},{"name":"Amber","level":48},{"name":"Misk","level":32}]', 'Gizemli ve baştan çıkarıcı bir doğu-çiçeksi imza. Zencefil, kakule ve karabiberin baharatlı açılışı portakal çiçeği, şakayık ve gardenya kalbinde olgunlaşır; sandal ağacı, misk ve amber kokuyu sıcak ve etkileyici bir sonla tamamlar. Stokları sınırlıdır.', 'crystal-noir-1795707819.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(37, 2, 2, 'Sì Passione', 's-passione', 'Eau de Parfum', '100 ml', 5450.00, 36, 'Siyah Frenk Üzümü Likörü, Armut, Pembe Biber', 'Gül, Yasemin, Heliotrop', 'Vanilya, Sedir, Paçuli', '[{"name":"Meyvemsi","level":100},{"name":"Çiçeksi","level":82},{"name":"Tatlı","level":65},{"name":"Vanilya","level":48},{"name":"Odunsu","level":32}]', 'Tutkunun ve özgüvenin parfümü. Siyah frenk üzümü likörü, armut ve pembe biberin parlak açılışı gül, yasemin ve heliotrop kalbinde çiçeksi bir zarafete dönüşür; vanilya, sedir ve paçuli ise kokuyu sıcak ve zarif bir izle tamamlar.', 's-passione-1795707800.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(38, 2, 2, 'My Way', 'my-way', 'Eau de Parfum', '90 ml', 5350.00, 39, 'Kalabria Bergamotu, Mısır Portakal Çiçeği', 'Hint Tüberozu, Yasemin', 'Madagaskar Vanilyası, Virginia Sediri, Beyaz Misk', '[{"name":"Çiçeksi","level":100},{"name":"Vanilya","level":82},{"name":"Misk","level":65},{"name":"Odunsu","level":48},{"name":"Narenciye","level":32}]', 'Özgürlüğün ve yolculuğun parfümü. Kalabria bergamotu ve Mısır portakal çiçeğinin ışıltılı açılışı Hint tüberozu ve yasemin kalbinde zenginleşir; Madagaskar vanilyası, Virginia sediri ve beyaz miskin oluşturduğu taban kokuya şık ve modern bir derinlik verir.', 'my-way-1795707774.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(39, 8, 2, 'Donna Born in Roma', 'donna-born-in-roma', 'Eau de Parfum', '100 ml', 5150.00, 45, 'Siyah Frenk Üzümü, Bergamot', 'Yasemin, Sambak Yasemini, Yasemin Çayı', 'Bourbon Vanilya, Kaşmeran, Gayak Ağacı', '[{"name":"Çiçeksi","level":100},{"name":"Vanilya","level":82},{"name":"Meyvemsi","level":65},{"name":"Odunsu","level":48},{"name":"Tatlı","level":32}]', 'Roma\'nın cesur, romantik ve çağdaş ruhunu anlatan modern bir çiçeksi vanilya. Siyah frenk üzümü ve bergamotun ışıltılı açılışı yasemin kalbinde yumuşar; bourbon vanilya, kaşmeran ve gayak ağacı ise kokuyu sıcak, zarif ve unutulmaz kılar.', 'donna-born-in-roma-1795707748.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(40, 10, 2, 'Paradoxe', 'paradoxe', 'Eau de Parfum', '90 ml', 5650.00, 33, 'Kalabria Bergamotu, Mandalina, Armut', 'Neroli, Portakal Çiçeği, Sambak Yasemini', 'Amber, Laos Benzoini, Madagaskar Vanilyası, Beyaz Misk', '[{"name":"Çiçeksi","level":100},{"name":"Amber","level":82},{"name":"Misk","level":65},{"name":"Vanilya","level":48},{"name":"Narenciye","level":32}]', 'Zıtlıkların zarif dengesi. Bergamot, mandalina ve armutun parlak açılışı neroli, portakal çiçeği ve sambak yasemininde çiçeksi bir derinliğe dönüşür; amber, Laos benzoini, Madagaskar vanilyası ve beyaz misk kokuyu modern ve lüks bir izle tamamlar.', 'paradoxe-1795707723.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(41, 26, 2, 'Alien', 'alien', 'Eau de Parfum', '60 ml', 3950.00, 46, 'Sambak Yasemini', 'Kaşmeran Ağacı', 'Beyaz Amber', '[{"name":"Çiçeksi","level":100},{"name":"Amber","level":82},{"name":"Odunsu","level":65},{"name":"Tatlı","level":48},{"name":"Misk","level":32}]', 'Gizemli ve ışıltılı bir kadınsılık. Sambak yasemini, kaşmeran ağacı ve beyaz ambere dayanan bu kompozisyon, ciltte uzun süre kalan güçlü ve büyüleyici bir iz bırakır. Cesur bir iddia sahibi olmak isteyenlerin imzası.', 'alien-1795707707.png', 0, '2026-11-26 14:27:11', NULL, NULL),
	(42, 5, 2, 'Black Opium', 'black-opium', 'Eau de Parfum', '90 ml', 5350.00, 42, 'Armut, Pembe Biber, Portakal Çiçeği', 'Kahve, Yasemin, Acı Badem, Meyan Kökü', 'Vanilya, Paçuli, Sedir, Kaşmeran', '[{"name":"Tatlı","level":100},{"name":"Vanilya","level":82},{"name":"Çiçeksi","level":65},{"name":"Bademsi","level":48},{"name":"Odunsu","level":32}]', 'Kahvenin enerjisini beyaz çiçeklerin zarafetiyle buluşturan bağımlılık yaratan bir gurme koku. Armut, pembe biber ve portakal çiçeğinin açılışı kahve, yasemin ve acı badem kalbinde derinleşir; vanilya, paçuli ve sedir ise kokuyu sıcak ve baştan çıkarıcı bir sonla tamamlar.', 'black-opium-1795703977.png', 1, '2026-11-26 14:27:11', NULL, NULL);

-- ------------------------------------------------------------
-- Table: product_images
DROP TABLE IF EXISTS `product_images`;
CREATE TABLE IF NOT EXISTS `product_images` (
  `id` int NOT NULL AUTO_INCREMENT,
  `product_id` int NOT NULL,
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` int NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_product_images_product` (`product_id`),
  CONSTRAINT `fk_product_images_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample data: product_images
INSERT INTO `product_images` (`id`, `product_id`, `image_path`, `sort_order`, `created_at`) VALUES
	(2, 1, 'le-male-elixir-gal-1795540730-0-280.jpg', 1, '2026-11-24 17:18:50'),
	(3, 1, 'le-male-elixir-gal-1795540730-1-248.webp', 2, '2026-11-24 17:18:50');

-- ------------------------------------------------------------
-- Table: product_variants
DROP TABLE IF EXISTS `product_variants`;
CREATE TABLE IF NOT EXISTS `product_variants` (
  `id` int NOT NULL AUTO_INCREMENT,
  `product_id` int NOT NULL,
  `volume` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `stock` int NOT NULL DEFAULT '0',
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` int NOT NULL DEFAULT '0',
  `old_price` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_variant_product` (`product_id`),
  CONSTRAINT `fk_variant_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample data: product_variants
INSERT INTO `product_variants` (`id`, `product_id`, `volume`, `price`, `stock`, `is_default`, `sort_order`, `old_price`) VALUES
	(1, 1, '75 ml', 6085.00, 5, 0, 1, NULL),
	(2, 1, '125 ml', 7450.00, 16, 1, 2, NULL),
	(3, 3, '60 ml', 6950.00, 14, 1, 1, NULL),
	(4, 3, '100 ml', 10200.00, 7, 0, 2, NULL),
	(5, 4, '50 ml', 4550.00, 14, 0, 1, NULL),
	(6, 4, '100 ml', 7650.00, 18, 1, 2, NULL),
	(7, 4, '150 ml', 10350.00, 9, 0, 3, NULL),
	(8, 5, '60 ml', 4000.00, 9, 0, 1, NULL),
	(9, 5, '100 ml', 5850.00, 11, 1, 2, NULL),
	(10, 6, '75 ml', 4000.00, 16, 0, 1, NULL),
	(11, 6, '100 ml', 4950.00, 20, 1, 2, NULL),
	(12, 6, '200 ml', 8300.00, 10, 0, 3, NULL),
	(13, 7, '50 ml', 8600.00, 0, 0, 1, NULL),
	(14, 7, '100 ml', 14500.00, 3, 1, 2, NULL),
	(15, 8, '75 ml', 7000.00, 7, 0, 1, NULL),
	(16, 8, '125 ml', 10250.00, 9, 1, 2, NULL),
	(17, 9, '50 ml', 4150.00, 10, 0, 1, NULL),
	(18, 9, '90 ml', 6450.00, 12, 1, 2, NULL),
	(19, 10, '30 ml', 6500.00, 6, 0, 1, NULL),
	(20, 10, '75 ml', 12950.00, 8, 1, 2, NULL),
	(21, 11, '50 ml', 3600.00, 20, 0, 1, NULL),
	(22, 11, '75 ml', 4850.00, 25, 1, 2, NULL),
	(23, 11, '100 ml', 6000.00, 13, 0, 3, NULL),
	(24, 12, '50 ml', 3650.00, 6, 0, 1, NULL),
	(25, 12, '100 ml', 6150.00, 7, 1, 2, NULL),
	(26, 13, '50 ml', 4300.00, 12, 0, 1, NULL),
	(27, 13, '100 ml', 7250.00, 15, 1, 2, NULL),
	(28, 13, '150 ml', 9850.00, 8, 0, 3, NULL),
	(29, 14, '30 ml', 2350.00, 3, 0, 1, NULL),
	(30, 14, '50 ml', 3500.00, 3, 0, 2, NULL),
	(31, 14, '80 ml', 4950.00, 2, 1, 3, NULL),
	(32, 15, '50 ml', 11450.00, 6, 1, 1, NULL),
	(33, 15, '100 ml', 19250.00, 3, 0, 2, NULL),
	(34, 16, '35 ml', 8600.00, 8, 0, 1, NULL),
	(35, 16, '70 ml', 14500.00, 10, 1, 2, NULL),
	(36, 17, '100 ml', 13250.00, 8, 1, 1, NULL),
	(37, 17, '200 ml', 22300.00, 4, 0, 2, NULL),
	(38, 18, '30 ml', 7950.00, 7, 0, 1, NULL),
	(39, 18, '50 ml', 11650.00, 9, 1, 2, NULL),
	(40, 18, '100 ml', 19600.00, 0, 0, 3, NULL),
	(41, 19, '50 ml', 7000.00, 3, 0, 1, NULL),
	(42, 19, '90 ml', 10850.00, 3, 1, 2, NULL),
	(43, 20, '50 ml', 5300.00, 9, 0, 1, NULL),
	(44, 20, '100 ml', 8950.00, 11, 1, 2, NULL),
	(45, 21, '50 ml', 2550.00, 14, 0, 1, NULL),
	(46, 21, '100 ml', 4250.00, 17, 1, 2, NULL),
	(47, 21, '150 ml', 5750.00, 9, 0, 3, NULL),
	(48, 22, '50 ml', 3250.00, 10, 0, 1, NULL),
	(49, 22, '100 ml', 5450.00, 12, 1, 2, NULL),
	(50, 23, '50 ml', 2450.00, 18, 0, 1, NULL),
	(51, 23, '100 ml', 4150.00, 22, 1, 2, NULL),
	(52, 23, '200 ml', 7000.00, 11, 0, 3, NULL),
	(53, 24, '50 ml', 2250.00, 19, 0, 1, NULL),
	(54, 24, '100 ml', 3750.00, 24, 1, 2, NULL),
	(55, 24, '200 ml', 6300.00, 12, 0, 3, NULL),
	(56, 25, '50 ml', 4150.00, 3, 0, 1, NULL),
	(57, 25, '100 ml', 6950.00, 3, 1, 2, NULL),
	(58, 25, '150 ml', 9400.00, 2, 0, 3, NULL),
	(59, 26, '60 ml', 4400.00, 15, 0, 1, NULL),
	(60, 26, '100 ml', 6450.00, 19, 1, 2, NULL),
	(61, 26, '200 ml', 10850.00, 10, 0, 3, NULL),
	(62, 27, '50 ml', 3200.00, 12, 0, 1, NULL),
	(63, 27, '100 ml', 5350.00, 15, 1, 2, NULL),
	(64, 28, '50 ml', 3100.00, 3, 0, 1, NULL),
	(65, 28, '100 ml', 5250.00, 3, 1, 2, NULL),
	(66, 28, '200 ml', 8850.00, 2, 0, 3, NULL),
	(67, 29, '75 ml', 4000.00, 10, 0, 1, NULL),
	(68, 29, '125 ml', 5850.00, 13, 1, 2, NULL),
	(69, 30, '75 ml', 3100.00, 17, 0, 1, NULL),
	(70, 30, '125 ml', 4550.00, 21, 1, 2, NULL),
	(71, 30, '200 ml', 6450.00, 11, 0, 3, NULL),
	(72, 31, '50 ml', 3050.00, 11, 0, 1, NULL),
	(73, 31, '100 ml', 5150.00, 14, 1, 2, NULL),
	(74, 32, '50 ml', 2900.00, 13, 0, 1, NULL),
	(75, 32, '100 ml', 4850.00, 16, 1, 2, NULL),
	(76, 32, '150 ml', 6550.00, 8, 0, 3, NULL),
	(77, 33, '50 ml', 4050.00, 14, 0, 1, NULL),
	(78, 33, '100 ml', 6850.00, 18, 1, 2, NULL),
	(79, 33, '150 ml', 9300.00, 9, 0, 3, NULL),
	(80, 34, '50 ml', 4150.00, 10, 0, 1, NULL),
	(81, 34, '100 ml', 6950.00, 12, 1, 2, NULL),
	(82, 34, '150 ml', 9400.00, 6, 0, 3, NULL),
	(83, 35, '30 ml', 1600.00, 18, 0, 1, NULL),
	(84, 35, '50 ml', 2350.00, 18, 0, 2, NULL),
	(85, 35, '90 ml', 3650.00, 23, 1, 3, NULL),
	(86, 36, '50 ml', 2750.00, 3, 0, 1, NULL),
	(87, 36, '90 ml', 4250.00, 2, 1, 2, NULL),
	(88, 37, '30 ml', 2200.00, 11, 0, 1, NULL),
	(89, 37, '50 ml', 3250.00, 11, 0, 2, NULL),
	(90, 37, '100 ml', 5450.00, 14, 1, 3, NULL),
	(91, 38, '30 ml', 2350.00, 12, 0, 1, NULL),
	(92, 38, '50 ml', 3450.00, 12, 0, 2, NULL),
	(93, 38, '90 ml', 5350.00, 15, 1, 3, NULL),
	(94, 39, '30 ml', 2100.00, 14, 0, 1, NULL),
	(95, 39, '50 ml', 3050.00, 14, 0, 2, NULL),
	(96, 39, '100 ml', 5150.00, 17, 1, 3, NULL),
	(97, 40, '30 ml', 2500.00, 10, 0, 1, NULL),
	(98, 40, '50 ml', 3650.00, 10, 0, 2, NULL),
	(99, 40, '90 ml', 5650.00, 13, 1, 3, NULL),
	(100, 41, '30 ml', 2350.00, 16, 0, 1, NULL),
	(101, 41, '60 ml', 3950.00, 20, 1, 2, NULL),
	(102, 41, '90 ml', 5350.00, 10, 0, 3, NULL),
	(103, 42, '30 ml', 2350.00, 13, 0, 1, NULL),
	(104, 42, '50 ml', 3450.00, 13, 0, 2, NULL),
	(105, 42, '90 ml', 5350.00, 16, 1, 3, NULL);

-- ------------------------------------------------------------
-- Table: promo_cards
DROP TABLE IF EXISTS `promo_cards`;
CREATE TABLE IF NOT EXISTS `promo_cards` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `label` varchar(40) NOT NULL DEFAULT '',
  `title` varchar(90) NOT NULL DEFAULT '',
  `text` varchar(160) NOT NULL DEFAULT '',
  `coupon_code` varchar(40) NOT NULL DEFAULT '',
  `cta_text` varchar(30) NOT NULL DEFAULT '',
  `cta_url` varchar(255) NOT NULL DEFAULT '/koleksiyon',
  `links` text,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Sample data: promo_cards
INSERT INTO `promo_cards` (`id`, `label`, `title`, `text`, `coupon_code`, `cta_text`, `cta_url`, `links`, `is_active`, `created_at`) VALUES
	(1, '', '', '', '', '', '/koleksiyon', '', 1, '2026-11-29 13:16:04');

-- ------------------------------------------------------------
-- Table: reviews
DROP TABLE IF EXISTS `reviews`;
CREATE TABLE IF NOT EXISTS `reviews` (
  `id` int NOT NULL AUTO_INCREMENT,
  `product_id` int NOT NULL,
  `user_id` int NOT NULL,
  `user_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `rating` tinyint(1) NOT NULL,
  `comment` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_approved` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_user_product` (`product_id`,`user_id`),
  KEY `fk_reviews_user` (`user_id`),
  CONSTRAINT `fk_reviews_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: settings
DROP TABLE IF EXISTS `settings`;
CREATE TABLE IF NOT EXISTS `settings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Sample data: settings
INSERT INTO `settings` (`id`, `setting_key`, `setting_value`) VALUES
	(1, 'site_name', 'VARENSA'),
	(2, 'site_title', 'VARENSA | Lüks Designer & Niş Parfüm Butiği'),
	(3, 'hero_title', 'İmzanızı Kokunuzla Bırakın'),
	(4, 'hero_subtitle', 'Dünyanın en seçkin designer ve niş parfüm evlerinin ikonik kokuları tek çatı altında.'),
	(5, 'contact_email', 'info@varensa.com'),
	(6, 'contact_phone', '+90 500 000 00 00'),
	(7, 'contact_address', 'İstanbul, Türkiye'),
	(8, 'footer_text', 'VARENSA Parfümeri. Tüm hakları saklıdır.'),
	(9, 'free_shipping_limit', '5000'),
	(10, 'shipping_fee', '150'),
	(3373, 'hero_image', 'hero-banner-1795991453.png');

-- ------------------------------------------------------------
-- Table: users
DROP TABLE IF EXISTS `users`;
CREATE TABLE IF NOT EXISTS `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('user','admin') DEFAULT 'user',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ------------------------------------------------------------
-- Table: user_tokens
DROP TABLE IF EXISTS `user_tokens`;
CREATE TABLE IF NOT EXISTS `user_tokens` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `token_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `device_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_token_hash` (`token_hash`),
  KEY `idx_token_user` (`user_id`),
  KEY `idx_token_expires` (`expires_at`),
  CONSTRAINT `fk_token_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Demo admin account (password: Admin12345)
INSERT INTO `admins` (`id`, `full_name`, `username`, `password`) VALUES
	(1, 'Demo Admin', 'admin', '$2y$10$iWDHkrBiyY2lYz0tShQm/.4tnZNQRlKr0Eq9A4X1K7Qmeqk5j.RfO');

/*!40103 SET TIME_ZONE=IFNULL(@OLD_TIME_ZONE, 'system') */;
/*!40101 SET SQL_MODE=IFNULL(@OLD_SQL_MODE, '') */;
/*!40014 SET FOREIGN_KEY_CHECKS=IFNULL(@OLD_FOREIGN_KEY_CHECKS, 1) */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40111 SET SQL_NOTES=IFNULL(@OLD_SQL_NOTES, 1) */;