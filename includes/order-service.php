<?php
require_once __DIR__ . '/coupon-helper.php';
require_once __DIR__ . '/mailer.php';

function order_validate_delivery(array $in, array $user): array {
    $name  = (string)preg_replace('/\s+/u', ' ', trim((string)($in['customer_name'] ?? $user['full_name'] ?? '')));
    $email = trim((string)($in['customer_email'] ?? $user['email'] ?? ''));
    $phone = trim((string)($in['customer_phone'] ?? ''));
    $city  = trim((string)($in['city'] ?? ''));
    $dist  = trim((string)($in['district'] ?? ''));
    $addr  = trim((string)($in['address'] ?? ''));
    $note  = trim((string)($in['order_note'] ?? ''));
    $pay   = trim((string)($in['payment_method'] ?? 'Kapıda Ödeme'));

    $personRe = '/^[a-zA-ZçÇğĞıİöÖşŞüÜ]{2,}(?:\s+[a-zA-ZçÇğĞıİöÖşŞüÜ]{2,})+$/u';
    $placeRe  = '/^[a-zA-ZçÇğĞıİöÖşŞüÜ]{2,}(?:[\s-][a-zA-ZçÇğĞıİöÖşŞüÜ]{2,})*$/u';
    $digits   = preg_replace('/\D+/', '', $phone);
    $errors   = [];

    if (!preg_match($personRe, $name) || mb_strlen($name) > 120) {
        $errors['customer_name'] = 'Ad Soyad yalnızca harflerden oluşmalı ve en az ad + soyad içermelidir.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
        $errors['customer_email'] = 'Geçerli bir e-posta adresi girin.';
    }
    if (strlen($digits) < 10 || strlen($digits) > 11) {
        $errors['customer_phone'] = 'Geçerli bir telefon numarası girin.';
    }
    if (!preg_match($placeRe, $city) || mb_strlen($city) > 80) {
        $errors['city'] = 'İl yalnızca harflerden oluşmalıdır.';
    }
    if (!preg_match($placeRe, $dist) || mb_strlen($dist) > 80) {
        $errors['district'] = 'İlçe yalnızca harflerden oluşmalıdır.';
    }
    if ($addr === '' || mb_strlen($addr) > 500) {
        $errors['address'] = 'Adres zorunludur (en fazla 500 karakter).';
    }
    if (mb_strlen($note) > 500) {
        $errors['order_note'] = 'Sipariş notu en fazla 500 karakter olabilir.';
    }
    if (!in_array($pay, ['Kapıda Ödeme', 'Havale / EFT'], true)) {
        $errors['payment_method'] = 'Geçerli ödeme yöntemleri: Kapıda Ödeme, Havale / EFT.';
    }

    return [$errors, [
        'customer_name'  => $name,
        'customer_email' => $email,
        'customer_phone' => $phone,
        'city'           => $city,
        'district'       => $dist,
        'address'        => $addr,
        'order_note'     => $note,
        'payment_method' => $pay,
    ]];
}

function order_create(PDO $db, int $userId, array $cartItems, array $form, ?string $couponCode): array {
    try {
        $db->beginTransaction();

        $lockStmt = $db->prepare("
            SELECT v.id, v.product_id, v.volume, v.price, v.stock, p.name, b.name AS brand_name
            FROM product_variants v
            INNER JOIN products p ON p.id = v.product_id
            INNER JOIN brands b ON p.brand_id = b.id
            WHERE v.id = ? AND v.product_id = ?
            FOR UPDATE
        ");

        $verified   = [];
        $finalTotal = 0.0;
        foreach ($cartItems as $ci) {
            $lockStmt->execute([$ci['variant_id'], $ci['id']]);
            $fresh = $lockStmt->fetch();
            if (!$fresh || (int)$fresh['stock'] < $ci['qty']) {
                throw new RuntimeException(($fresh ? $fresh['name'] . ' (' . $fresh['volume'] . ')' : 'Bir ürün') . ' için yeterli stok kalmadı. Lütfen sepetinizi güncelleyin.');
            }
            $line = (float)$fresh['price'] * $ci['qty'];
            $finalTotal += $line;
            $verified[] = [
                'product_id'   => (int)$fresh['product_id'],
                'variant_id'   => (int)$fresh['id'],
                'product_name' => $fresh['name'],
                'brand_name'   => $fresh['brand_name'],
                'volume'       => $fresh['volume'],
                'unit_price'   => (float)$fresh['price'],
                'quantity'     => $ci['qty'],
                'line_total'   => $line,
            ];
        }

        $orderCode = 'VRN-' . date('Ymd') . '-' . random_int(1000, 9999);

        $discount = 0.0;
        $usedCode = null;
        if ($couponCode !== null && trim($couponCode) !== '') {
            $check = validateCoupon($db, $couponCode, $finalTotal);
            if (!$check['valid']) {
                throw new InvalidArgumentException($check['message']);
            }
            $usedCode = $check['code'];
            $discount = (float)$check['discount'];
        }
        $payable  = max(0, $finalTotal - $discount);
        $shipping = shipping_fee_for($payable);

        $db->prepare("
            INSERT INTO orders
                (order_code, user_id, customer_name, customer_email, customer_phone, city, district, address, order_note, payment_method, total_amount, coupon_code, discount_amount, shipping_amount)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $orderCode, $userId, $form['customer_name'], $form['customer_email'], $form['customer_phone'],
            $form['city'], $form['district'], $form['address'],
            $form['order_note'] !== '' ? $form['order_note'] : null,
            $form['payment_method'], $payable + $shipping, $usedCode, $discount, $shipping,
        ]);
        $orderId = (int)$db->lastInsertId();

        $ratio = ($finalTotal > 0 && $payable < $finalTotal) ? ($payable / $finalTotal) : 1.0;

        $insItem  = $db->prepare("INSERT INTO order_items (order_id, product_id, variant_id, product_name, brand_name, volume, unit_price, quantity, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $decStock = $db->prepare("UPDATE product_variants SET stock = stock - ? WHERE id = ? AND stock >= ?");
        foreach ($verified as $vi) {
            $insItem->execute([
                $orderId, $vi['product_id'], $vi['variant_id'], $vi['product_name'], $vi['brand_name'], $vi['volume'],
                round($vi['unit_price'] * $ratio, 2), $vi['quantity'], round($vi['line_total'] * $ratio, 2),
            ]);
            $decStock->execute([$vi['quantity'], $vi['variant_id'], $vi['quantity']]);
            if ($decStock->rowCount() === 0) {
                throw new RuntimeException('"' . $vi['product_name'] . ' (' . $vi['volume'] . ')" için yeterli stok kalmadı.');
            }
        }
        foreach (array_unique(array_column($verified, 'product_id')) as $pid) {
            sync_product_from_variants($db, (int)$pid);
        }

        if ($usedCode !== null) {
            $upd = $db->prepare("
                UPDATE coupons SET used_count = used_count + 1
                WHERE code = ? AND is_active = 1
                  AND (expires_at IS NULL OR expires_at >= CURDATE())
                  AND (max_uses IS NULL OR used_count < max_uses)
            ");
            $upd->execute([$usedCode]);
            if ($upd->rowCount() === 0) {
                throw new InvalidArgumentException('Kuponun limiti dolmuş veya süresi geçmiş.');
            }
        }

        $db->prepare("DELETE FROM cart_items WHERE user_id = ?")->execute([$userId]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    try {
        sendOrderConfirmationMail([
            'order_code'      => $orderCode,
            'customer_name'   => $form['customer_name'],
            'customer_email'  => $form['customer_email'],
            'payment_method'  => $form['payment_method'],
            'address'         => $form['address'],
            'district'        => $form['district'],
            'city'            => $form['city'],
            'total_amount'    => $payable + $shipping,
            'coupon_code'     => $usedCode,
            'discount_amount' => $discount,
        ], $verified);
    } catch (Throwable $e) {
    }

    return ['order_id' => $orderId, 'order_code' => $orderCode, 'subtotal' => $finalTotal, 'discount' => $discount, 'shipping' => $shipping, 'total' => $payable + $shipping, 'coupon_code' => $usedCode];
}