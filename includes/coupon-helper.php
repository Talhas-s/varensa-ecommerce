<?php
/**
 * Kupon kodunu doğrular ve indirim tutarını hesaplar.
 */
function validateCoupon(PDO $db, string $code, float $subtotal): array
{
    $code = strtoupper(trim($code));
    if ($code === '') {
        return ['valid' => false, 'message' => 'Lütfen bir kupon kodu girin.'];
    }

    $stmt = $db->prepare("SELECT * FROM coupons WHERE code = ? LIMIT 1");
    $stmt->execute([$code]);
    $coupon = $stmt->fetch();

    if (!$coupon) {
        return ['valid' => false, 'message' => 'Geçersiz kupon kodu.'];
    }

    if ((int)$coupon['is_active'] !== 1) {
        return ['valid' => false, 'message' => 'Bu kupon kodu şu an aktif değil.'];
    }

    if (!empty($coupon['expires_at']) && $coupon['expires_at'] < date('Y-m-d')) {
        return ['valid' => false, 'message' => 'Bu kupon kodunun süresi dolmuş.'];
    }

    if ($coupon['max_uses'] !== null && (int)$coupon['used_count'] >= (int)$coupon['max_uses']) {
        return ['valid' => false, 'message' => 'Bu kupon kodunun kullanım limiti dolmuştur.'];
    }

    $minAmount = (float)$coupon['min_order_amount'];
    if ($subtotal < $minAmount) {
        return [
            'valid'   => false,
            'message' => 'Bu kupon en az ' . number_format($minAmount, 2, ',', '.') . ' ₺ tutarındaki sepetlerde geçerlidir.'
        ];
    }

    if ($coupon['discount_type'] === 'percent') {
        $discount = round($subtotal * ((float)$coupon['discount_value'] / 100), 2);
    } else {
        $discount = (float)$coupon['discount_value'];
    }

    // İndirim sepet tutarını aşamaz
    if ($discount > $subtotal) {
        $discount = $subtotal;
    }

    return [
        'valid'    => true,
        'coupon'   => $coupon,
        'code'     => $coupon['code'],
        'discount' => $discount,
        'message'  => $coupon['code'] . ' kuponu uygulandı.'
    ];
}

/**
 * Oturumdaki aktif kuponu kontrol eder; geçersizleştiyse oturumdan temizler.
 */
function getActiveSessionCoupon(PDO $db, float $subtotal): array
{
    if (empty($_SESSION['coupon_code'])) {
        return ['active' => false, 'code' => null, 'discount' => 0.0, 'coupon' => null];
    }

    $check = validateCoupon($db, $_SESSION['coupon_code'], $subtotal);
    if (!$check['valid']) {
        unset($_SESSION['coupon_code']);
        return ['active' => false, 'code' => null, 'discount' => 0.0, 'coupon' => null];
    }

    return [
        'active'   => true,
        'code'     => $check['code'],
        'discount' => $check['discount'],
        'coupon'   => $check['coupon']
    ];
}