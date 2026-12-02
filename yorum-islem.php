<?php
require_once __DIR__ . '/config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /');
    exit;
}

$redirect = safe_redirect_path($_POST['redirect'] ?? '/', '/');

if (!isset($_SESSION['user_id'])) {
    $_SESSION['review_err'] = 'Yorum yapabilmek için giriş yapmalısınız.';
    header('Location: /giris');
    exit;
}

$productId = (int)($_POST['product_id'] ?? 0);
$rating    = (int)($_POST['rating'] ?? 0);
$comment   = trim($_POST['comment'] ?? '');
$userId    = (int)$_SESSION['user_id'];
$userName  = trim($_SESSION['user_name'] ?? 'Müşteri');

if ($productId <= 0 || $rating < 1 || $rating > 5) {
    $_SESSION['review_err'] = 'Lütfen 1 ile 5 arasında bir puan seçin.';
    header('Location: ' . $redirect . '#yorumlar');
    exit;
}

if (mb_strlen($comment) < 5 || mb_strlen($comment) > 1500) {
    $_SESSION['review_err'] = 'Yorumunuz 5 ile 1500 karakter arasında olmalıdır.';
    header('Location: ' . $redirect . '#yorumlar');
    exit;
}

// 1. Ürün var mı?
$chkProd = $db->prepare("SELECT id FROM products WHERE id = ? LIMIT 1");
$chkProd->execute([$productId]);
if (!$chkProd->fetch()) {
    header('Location: /');
    exit;
}

// 2. Kullanıcı bu parfümü gerçekten satın almış mı?
$chkBuy = $db->prepare("
    SELECT o.id
    FROM orders o
    INNER JOIN order_items oi ON oi.order_id = o.id
    WHERE o.user_id = ?
      AND oi.product_id = ?
      AND LOWER(COALESCE(o.status, '')) NOT LIKE '%iptal%'
    LIMIT 1
");
$chkBuy->execute([$userId, $productId]);
if (!$chkBuy->fetch()) {
    $_SESSION['review_err'] = 'Sadece bu parfümü satın almış müşterilerimiz değerlendirme yapabilir.';
    header('Location: ' . $redirect . '#yorumlar');
    exit;
}

$chkRev = $db->prepare("SELECT id FROM reviews WHERE product_id = ? AND user_id = ? LIMIT 1");
$chkRev->execute([$productId, $userId]);
if ($chkRev->fetch()) {
    $_SESSION['review_err'] = 'Bu parfüm için zaten bir değerlendirme yaptınız.';
    header('Location: ' . $redirect . '#yorumlar');
    exit;
}

// 4. Yeni yorumu kaydet
try {
    $stmt = $db->prepare("
        INSERT INTO reviews (product_id, user_id, user_name, rating, comment, is_approved)
        VALUES (?, ?, ?, ?, ?, 0)
    ");
    $stmt->execute([$productId, $userId, $userName, $rating, $comment]);
    $_SESSION['review_msg'] = 'Değerlendirmeniz alındı. Yönetici onayından sonra yayınlanacaktır.';
} catch (Throwable $e) {
    $_SESSION['review_err'] = 'Yorum kaydedilirken bir hata oluştu.';
}

header('Location: ' . $redirect . '#yorumlar');
exit;