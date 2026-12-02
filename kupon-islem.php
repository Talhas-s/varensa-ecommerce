<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/coupon-helper.php';

$action   = $_POST['action'] ?? '';
$redirect = safe_redirect_path($_POST['redirect'] ?? '/sepet', '/sepet');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /sepet');
    exit;
}

// JSON modu: kupon durumunu ve güncel sepet toplamlarını döndürür
$jsonReply = static function (bool $ok, string $message, int $status = 200) use ($db): void {
    $subtotal = 0.0;
    foreach (cart_items($db) as $item) {
        $subtotal += $item['line_total'];
    }
    $coupon   = getActiveSessionCoupon($db, $subtotal);
    $merch    = max(0.0, $subtotal - $coupon['discount']);
    $shipping = shipping_fee_for($merch);

    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success'  => $ok,
        'message'  => $message,
        'coupon'   => ['active' => $coupon['active'], 'code' => $coupon['code'], 'discount' => round($coupon['discount'], 2)],
        'subtotal' => round($subtotal, 2),
        'shipping' => round($shipping, 2),
        'total'    => round($merch + $shipping, 2),
        'currency' => 'TRY',
    ], JSON_UNESCAPED_UNICODE);
    exit;
};

if ($action === 'remove') {
    unset($_SESSION['coupon_code'], $_SESSION['coupon_err']);
    if (wants_json()) {
        $jsonReply(true, 'İndirim kuponu kaldırıldı.');
    }
    $_SESSION['coupon_msg'] = 'İndirim kuponu kaldırıldı.';
    header('Location: ' . $redirect);
    exit;
}

if ($action === 'apply') {
    $code = strtoupper(trim($_POST['coupon_code'] ?? ''));

    // Sepet ara toplamını veritabanından güvenli şekilde hesapla
    $subtotal = 0.0;
    foreach (cart_items($db) as $item) {
        $subtotal += $item['line_total'];
    }

    $result = validateCoupon($db, $code, $subtotal);

    if ($result['valid']) {
        $_SESSION['coupon_code'] = $result['code'];
        unset($_SESSION['coupon_err']);
        if (wants_json()) {
            $jsonReply(true, $result['message']);
        }
        $_SESSION['coupon_msg'] = $result['message'];
    } else {
        unset($_SESSION['coupon_code'], $_SESSION['coupon_msg']);
        if (wants_json()) {
            $jsonReply(false, $result['message'], 422);
        }
        $_SESSION['coupon_err'] = $result['message'];
    }
}

header('Location: ' . $redirect);
exit;