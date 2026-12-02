<?php
require_once __DIR__ . '/config/config.php';

if (!isset($_SESSION['user_id'])) {
    toast_flash('warning', 'Favorilere eklemek için lütfen giriş yapın.');
    if (wants_json()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Favorilere eklemek için lütfen giriş yapın.', 'redirect' => '/giris'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Location: /giris');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /favoriler');
    exit;
}

$userId    = (int)$_SESSION['user_id'];
$productId = (int)($_POST['product_id'] ?? 0);
$redirect  = $_POST['redirect'] ?? '';

if ($redirect === '' && !empty($_SERVER['HTTP_REFERER'])) {
    $parsed   = parse_url($_SERVER['HTTP_REFERER']);
    $redirect = ($parsed['path'] ?? '/favoriler') . (isset($parsed['query']) ? '?' . $parsed['query'] : '');
}
$redirect = safe_redirect_path($redirect, '/favoriler');

$prodExists = false;
if ($productId > 0) {
    $pc = $db->prepare("SELECT 1 FROM products WHERE id = ? LIMIT 1");
    $pc->execute([$productId]);
    $prodExists = (bool)$pc->fetchColumn();
}

if ($prodExists) {
    $chk = $db->prepare("SELECT id FROM favorites WHERE user_id = ? AND product_id = ? LIMIT 1");
    $chk->execute([$userId, $productId]);
    $exists = $chk->fetch();

    if ($exists) {
        $del = $db->prepare("DELETE FROM favorites WHERE id = ?");
        $del->execute([$exists['id']]);
        toast_flash('warning', 'Parfüm favorilerinizden çıkarıldı.');
    } else {
        $ins = $db->prepare("INSERT IGNORE INTO favorites (user_id, product_id) VALUES (?, ?)");
        $ins->execute([$userId, $productId]);
        toast_flash('success', 'Parfüm favorilerinize eklendi.', ['label' => 'Favorilerim', 'href' => '/favoriler']);
    }
}

if (wants_json()) {
    $favStmt = $db->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ?");
    $favStmt->execute([$userId]);
    $isNowFav = false;
    if ($prodExists) {
        $nowStmt = $db->prepare("SELECT 1 FROM favorites WHERE user_id = ? AND product_id = ? LIMIT 1");
        $nowStmt->execute([$userId, $productId]);
        $isNowFav = (bool)$nowStmt->fetchColumn();
    }
    header('Content-Type: application/json; charset=utf-8');
    $toasts = toast_collect();
    echo json_encode([
        'success'   => $prodExists,
        'message'   => $toasts[0]['message'] ?? ($prodExists ? '' : 'Ürün bulunamadı.'),
        'fav'       => (int)$favStmt->fetchColumn(),
        'favorited' => $isNowFav,
        'toasts'    => $toasts,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Location: ' . $redirect);
exit;
