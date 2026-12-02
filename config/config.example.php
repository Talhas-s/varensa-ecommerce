<?php
/*
 * VARENSA — örnek yapılandırma dosyası
 * Bu dosyayı "config.php" adıyla kopyalayın ve veritabanı bilgilerinizi girin:
 *   cp config/config.example.php config/config.php
 * config.php .gitignore ile repodan hariç tutulur.
 */
date_default_timezone_set('Europe/Istanbul');
if (!defined('API_REQUEST') && session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Veritabanı bağlantı bilgileri (örnek değerler)
$host     = 'localhost';
$dbname   = 'varensa_db';
$username = 'root';
$password = '';   // Laragon/XAMPP varsayılanı boştur

try {
    $db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $db->exec("SET time_zone = '+03:00'");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('VARENSA DB baglanti hatasi: ' . $e->getMessage());
    http_response_code(503);
    die('Site şu anda geçici olarak hizmet veremiyor. Lütfen kısa bir süre sonra tekrar deneyin.');
}

require_once __DIR__ . '/functions.php';
$settings = getSettings($db);

// Tüm POST isteklerinde CSRF doğrulaması
if (!defined('API_REQUEST') && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !csrf_request_valid()) {
    csrf_fail();
}

// Çıktıdaki tüm POST formlarına CSRF alanını otomatik ekle
if (PHP_SAPI !== 'cli' && !defined('API_REQUEST')) {
    ob_start('csrf_inject_forms');
}
