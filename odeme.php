<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/coupon-helper.php';
require_once __DIR__ . '/includes/mailer.php';

// 1. Sipariş tamamlandıktan sonraki onay ekranı kontrolü
$successCode = trim($_GET['basarili'] ?? '');
if ($successCode !== '') {
    $allowedSessionCode = $_SESSION['last_order_code'] ?? '';
    $loggedUserId = (int)($_SESSION['user_id'] ?? 0);

    $ordStmt = $db->prepare("SELECT * FROM orders WHERE order_code = ? LIMIT 1");
    $ordStmt->execute([$successCode]);
    $completedOrder = $ordStmt->fetch();

    if (!$completedOrder || ($allowedSessionCode !== $successCode && ($loggedUserId <= 0 || (int)$completedOrder['user_id'] !== $loggedUserId))) {
        header('Location: /');
        exit;
    }

    $itemsStmt = $db->prepare("SELECT * FROM order_items WHERE order_id = ?");
    $itemsStmt->execute([$completedOrder['id']]);
    $completedItems = $itemsStmt->fetchAll();

    require_once __DIR__ . '/includes/header.php';
    $shipPaid = (float)($completedOrder['shipping_amount'] ?? 0);
    ?>
    <section class="section">
        <div class="container container--narrow">
            <div class="card theme-ivory success-card">
                <span class="badge badge--success badge--dot">Siparişiniz alındı</span>
                <h1 class="t-title">Teşekkür ederiz, <?= e($completedOrder['customer_name']) ?></h1>
                <p class="lead">Siparişiniz başarıyla oluşturuldu. Hazırlık sürecine en kısa sürede başlanacaktır.</p>

                <div class="order-code-box">
                    <span class="label">Sipariş numaranız</span>
                    <strong><?= e($completedOrder['order_code']) ?></strong>
                </div>

                <div class="receipt-grid">
                    <div>
                        <h2 class="receipt-grid__title">Teslimat bilgileri</h2>
                        <p><?= e($completedOrder['customer_name']) ?></p>
                        <p><?= e($completedOrder['customer_phone']) ?></p>
                        <p><?= e($completedOrder['address']) ?></p>
                        <p><?= e($completedOrder['district']) ?> / <?= e($completedOrder['city']) ?></p>
                    </div>
                    <div>
                        <h2 class="receipt-grid__title">Sipariş özeti</h2>
                        <p><strong>Ödeme:</strong> <?= e($completedOrder['payment_method']) ?></p>
                        <p><strong>Durum:</strong> <?= e($completedOrder['status']) ?></p>
                        <p><strong>Kargo:</strong> <?= $shipPaid > 0 ? e(money_try($shipPaid)) : 'Ücretsiz' ?></p>
                        <p><strong>Toplam:</strong> <span class="price"><?= e(money_try($completedOrder['total_amount'])) ?></span></p>
                    </div>
                </div>

                <div class="receipt-items">
                    <?php foreach ($completedItems as $ci): ?>
                        <div class="receipt-item-row">
                            <span><span lang="en"><?= e($ci['brand_name']) ?></span> &ndash; <?= e($ci['product_name']) ?> (<?= e($ci['volume']) ?>) &times; <?= (int)$ci['quantity'] ?></span>
                            <strong><?= e(money_try($ci['line_total'])) ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="cluster">
                    <a href="/fatura?kod=<?= urlencode($completedOrder['order_code']) ?>" class="btn btn--primary">Faturayı Görüntüle / PDF</a>
                    <a href="/siparislerim" class="btn btn--outline">Siparişlerim</a>
                    <a href="/koleksiyon" class="btn btn--ghost">Alışverişe Devam Et</a>
                </div>
            </div>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// 2. Sepet boşsa sepet sayfasına yönlendir
$cartItems = cart_items($db);
$subtotal = 0;
foreach ($cartItems as $ci) {
    $subtotal += $ci['line_total'];
}

if (empty($cartItems)) {
    header('Location: /sepet');
    exit;
}

$error = '';

$form = [
    'customer_name'  => $_SESSION['user_name'] ?? '',
    'customer_email' => $_SESSION['user_email'] ?? '',
    'customer_phone' => '',
    'city'           => '',
    'district'       => '',
    'address'        => '',
    'order_note'     => '',
    'payment_method' => 'Kredi / Banka Kartı (Demo)',
    'agree_terms'    => false,
    'agree_kvkk'     => false
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['customer_name']  = trim($_POST['customer_name'] ?? '');
    $form['customer_email'] = trim($_POST['customer_email'] ?? '');
    $form['customer_phone'] = trim($_POST['customer_phone'] ?? '');
    $form['city']           = trim($_POST['city'] ?? '');
    $form['district']       = trim($_POST['district'] ?? '');
    $form['address']        = trim($_POST['address'] ?? '');
    $form['order_note']     = trim($_POST['order_note'] ?? '');
    $form['payment_method'] = $_POST['payment_method'] ?? 'Kredi / Banka Kartı (Demo)';
    $form['agree_terms']    = isset($_POST['agree_terms']);
    $form['agree_kvkk']     = isset($_POST['agree_kvkk']);

    $allowedPayments = ['Kredi / Banka Kartı (Demo)', 'Kapıda Ödeme', 'Havale / EFT'];
    if (!in_array($form['payment_method'], $allowedPayments, true)) {
        $form['payment_method'] = 'Kredi / Banka Kartı (Demo)';
    }

    // Yardımcı doğrulama fonksiyonları
    $isValidPersonName = static function (string $value): bool {
        $normalized = preg_replace('/\s+/u', ' ', trim($value));
        return (bool)preg_match('/^[a-zA-ZçÇğĞıİöÖşŞüÜ]{2,}(?:\s+[a-zA-ZçÇğĞıİöÖşŞüÜ]{2,})+$/u', (string)$normalized);
    };

    $isValidPlaceName = static function (string $value): bool {
        $normalized = preg_replace('/\s+/u', ' ', trim($value));
        return (bool)preg_match('/^[a-zA-ZçÇğĞıİöÖşŞüÜ]{2,}(?:[\s-][a-zA-ZçÇğĞıİöÖşŞüÜ]{2,})*$/u', (string)$normalized);
    };

    $isValidLuhn = static function (string $digits): bool {
        $len = strlen($digits);
        if ($len < 15 || $len > 16 || !ctype_digit($digits)) {
            return false;
        }
        $sum = 0;
        $alt = false;
        for ($i = $len - 1; $i >= 0; $i--) {
            $n = (int)$digits[$i];
            if ($alt) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
            $alt = !$alt;
        }
        return ($sum % 10) === 0;
    };

    $isValidCardExpiry = static function (string $expiry): bool {
        if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $expiry, $m)) {
            return false;
        }
        $expMonth = (int)$m[1];
        $expYear  = 2000 + (int)$m[2];
        $curYear  = (int)date('Y');
        $curMonth = (int)date('n');
        return ($expYear > $curYear) || ($expYear === $curYear && $expMonth >= $curMonth);
    };

    // Ad Soyad boşluklarını normalize et
    $form['customer_name'] = (string)preg_replace('/\s+/u', ' ', $form['customer_name']);
    $phoneDigits           = preg_replace('/\D+/', '', $form['customer_phone']);

    // Demo kart doğrulaması (kart bilgileri veritabanına kesinlikle kaydedilmez)
    $cardHolder = (string)preg_replace('/\s+/u', ' ', trim($_POST['demo_card_holder'] ?? ''));
    $cardNumber = preg_replace('/\D+/', '', (string)($_POST['demo_card_number'] ?? ''));
    $cardExpiry = trim($_POST['demo_card_expiry'] ?? '');
    $cardCvv    = preg_replace('/\D+/', '', (string)($_POST['demo_card_cvv'] ?? ''));
    $isAmexCard = (bool)preg_match('/^3[47]/', $cardNumber);
    $expectedCardLen = $isAmexCard ? 15 : 16;
    $expectedCvvLen  = $isAmexCard ? 4 : 3;

    if (
        $form['customer_name'] === '' ||
        $form['customer_email'] === '' ||
        $form['customer_phone'] === '' ||
        $form['city'] === '' ||
        $form['district'] === '' ||
        $form['address'] === ''
    ) {
        $error = 'Lütfen tüm zorunlu teslimat alanlarını doldurun.';
    } elseif (
        mb_strlen($form['customer_name']) > 120 || mb_strlen($form['customer_email']) > 120 ||
        mb_strlen($form['city']) > 80 || mb_strlen($form['district']) > 80 ||
        mb_strlen($form['address']) > 500 || mb_strlen($form['order_note']) > 500
    ) {
        $error = 'Girilen bilgilerden biri izin verilen uzunluğu aşıyor (adres ve not en fazla 500 karakter).';
    } elseif (!$isValidPersonName($form['customer_name'])) {
        $error = 'Ad Soyad alanı yalnızca harflerden oluşmalı ve en az ad + soyad içermelidir (sayı ve sembol kullanılamaz).';
    } elseif (strlen($phoneDigits) < 10 || strlen($phoneDigits) > 11) {
        $error = 'Lütfen geçerli bir telefon numarası girin (Örn: 05XX XXX XX XX).';
    } elseif (!filter_var($form['customer_email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Lütfen geçerli bir e-posta adresi girin.';
    } elseif (!$isValidPlaceName($form['city']) || !$isValidPlaceName($form['district'])) {
        $error = 'İl ve İlçe alanları yalnızca harflerden oluşmalıdır.';
    } elseif (!$form['agree_terms'] || !$form['agree_kvkk']) {
        $error = 'Siparişi tamamlayabilmek için Mesafeli Satış Sözleşmesi ve KVKK Aydınlatma Metni\'ni onaylamanız gerekmektedir.';
    } elseif ($form['payment_method'] === 'Kredi / Banka Kartı (Demo)' && !$isValidPersonName($cardHolder)) {
        $error = 'Kart üzerindeki isim yalnızca harflerden oluşmalı ve en az ad + soyad içermelidir.';
    } elseif (
        $form['payment_method'] === 'Kredi / Banka Kartı (Demo)' &&
        (strlen($cardNumber) !== $expectedCardLen || !$isValidLuhn($cardNumber))
    ) {
        $error = 'Geçersiz kart numarası girdiniz. Lütfen geçerli bir kart numarası girin veya "Test Kartını Doldur" butonunu kullanın.';
    } elseif ($form['payment_method'] === 'Kredi / Banka Kartı (Demo)' && !$isValidCardExpiry($cardExpiry)) {
        $error = 'Kartın son kullanma tarihi geçersiz veya süresi dolmuş.';
    } elseif ($form['payment_method'] === 'Kredi / Banka Kartı (Demo)' && strlen($cardCvv) !== $expectedCvvLen) {
        $error = 'CVV güvenlik kodu ' . $expectedCvvLen . ' haneli olmalıdır.';
    } else {
        try {
            $db->beginTransaction();

            // Atomik stok kontrolü ve güncel tutar hesabı
            $lockStmt = $db->prepare("
                SELECT v.id, v.product_id, v.volume, v.price, v.stock, p.name, b.name AS brand_name
                FROM product_variants v
                INNER JOIN products p ON p.id = v.product_id
                INNER JOIN brands b ON p.brand_id = b.id
                WHERE v.id = ? AND v.product_id = ?
                FOR UPDATE
            ");

            $verifiedItems = [];
            $finalTotal = 0;

            foreach ($cartItems as $ci) {
                $lockStmt->execute([$ci['variant_id'], $ci['id']]);
                $fresh = $lockStmt->fetch();

                if (!$fresh || (int)$fresh['stock'] < $ci['qty']) {
                    throw new RuntimeException(($fresh ? $fresh['name'] . ' (' . $fresh['volume'] . ')' : 'Bir ürün') . ' için yeterli stok kalmadı. Lütfen sepetinizi güncelleyin.');
                }

                $line = (float)$fresh['price'] * $ci['qty'];
                $finalTotal += $line;

                $verifiedItems[] = [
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
            $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

            $orderCoupon = getActiveSessionCoupon($db, $finalTotal);
            $orderCouponCode = $orderCoupon['code'];
            $orderDiscount   = $orderCoupon['discount'];
            $payableTotal    = max(0, $finalTotal - $orderDiscount);
            $shippingAmount  = shipping_fee_for($payableTotal);

            $insOrder = $db->prepare("
                INSERT INTO orders
                    (order_code, user_id, customer_name, customer_email, customer_phone, city, district, address, order_note, payment_method, total_amount, coupon_code, discount_amount, shipping_amount)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insOrder->execute([
                $orderCode,
                $userId,
                $form['customer_name'],
                $form['customer_email'],
                $form['customer_phone'],
                $form['city'],
                $form['district'],
                $form['address'],
                $form['order_note'] !== '' ? $form['order_note'] : null,
                $form['payment_method'],
                $payableTotal + $shippingAmount,
                $orderCouponCode,
                $orderDiscount,
                $shippingAmount
            ]);

            $orderId = (int)$db->lastInsertId();

            $insItem = $db->prepare("
                INSERT INTO order_items
                    (order_id, product_id, variant_id, product_name, brand_name, volume, unit_price, quantity, line_total)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $decStock = $db->prepare("UPDATE product_variants SET stock = stock - ? WHERE id = ? AND stock >= ?");

            $savedOrderTotal = (float)$payableTotal;

            $itemsRawSum = 0.0;
            foreach ($verifiedItems as $vi) {
                $itemsRawSum += (float)$vi['line_total'];
            }
            $discountRatio = ($itemsRawSum > 0 && $savedOrderTotal >= 0 && $savedOrderTotal < $itemsRawSum)
                ? ($savedOrderTotal / $itemsRawSum)
                : 1.0;

            foreach ($verifiedItems as $vi) {
                $finalUnitPrice = round((float)$vi['unit_price'] * $discountRatio, 2);
                $finalLineTotal = round((float)$vi['line_total'] * $discountRatio, 2);

                $insItem->execute([
                    $orderId,
                    $vi['product_id'],
                    $vi['variant_id'],
                    $vi['product_name'],
                    $vi['brand_name'],
                    $vi['volume'],
                    $finalUnitPrice,
                    $vi['quantity'],
                    $finalLineTotal
                ]);
                $decStock->execute([$vi['quantity'], $vi['variant_id'], $vi['quantity']]);
                if ($decStock->rowCount() === 0) {
                    throw new RuntimeException('"' . $vi['product_name'] . ' (' . $vi['volume'] . ')" için yeterli stok kalmadı.');
                }
            }

            foreach (array_unique(array_column($verifiedItems, 'product_id')) as $syncPid) {
                sync_product_from_variants($db, (int)$syncPid);
            }

            if (!empty($orderCouponCode)) {
                $updCoupon = $db->prepare("
                    UPDATE coupons
                    SET used_count = used_count + 1
                    WHERE code = ?
                      AND is_active = 1
                      AND (expires_at IS NULL OR expires_at >= CURDATE())
                      AND (max_uses IS NULL OR used_count < max_uses)
                ");
                $updCoupon->execute([$orderCouponCode]);
                if ($updCoupon->rowCount() === 0) {
                    unset($_SESSION['coupon_code']);
                    throw new RuntimeException('Kullandığınız indirim kuponunun limiti dolmuş veya süresi geçmiştir. Lütfen tekrar deneyin.');
                }
            }

            if ($userId) {
                $db->prepare("DELETE FROM cart_items WHERE user_id = ?")->execute([$userId]);
            }

            $db->commit();

            $_SESSION['cart'] = [];
            unset($_SESSION['coupon_code']);
            $_SESSION['last_order_code'] = $orderCode;

            // Sipariş onay e-postası: gönderim hatası tamamlanmış siparişi etkilememeli
            try {
                sendOrderConfirmationMail([
                    'order_code'      => $orderCode,
                    'customer_name'   => $form['customer_name'],
                    'customer_email'  => $form['customer_email'],
                    'payment_method'  => $form['payment_method'],
                    'address'         => $form['address'],
                    'district'        => $form['district'],
                    'city'            => $form['city'],
                    'total_amount'    => $payableTotal + $shippingAmount,
                    'coupon_code'     => $orderCouponCode,
                    'discount_amount' => $orderDiscount,
                ], $verifiedItems);
            } catch (Throwable $mailErr) {
                // Bildirim e-postası başarısız olsa da sipariş geçerlidir
            }

            header('Location: /odeme?basarili=' . urlencode($orderCode));
            exit;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $error = $e instanceof RuntimeException ? $e->getMessage() : 'Sipariş oluşturulurken bir hata meydana geldi. Lütfen tekrar deneyin.';
        }
    }
}

require_once __DIR__ . '/includes/header.php';

$odemeCoupon   = getActiveSessionCoupon($db, $subtotal);
$odemeDiscount = (float)($odemeCoupon['discount'] ?? 0);
$odemeMerch    = max(0, $subtotal - $odemeDiscount);
$odemeShip     = shipping_fee_for($odemeMerch);
$odemeToplam   = $odemeMerch + $odemeShip;
$shipLimit     = free_shipping_limit();
$shipRemaining = max(0.0, $shipLimit - $odemeMerch);
?>

<section class="page-hero theme-midnight">
    <div class="container">
        <ol class="steps" aria-label="Sipariş adımları">
            <li class="is-done"><span>1</span> Sepet</li>
            <li class="is-current" aria-current="step"><span>2</span> Teslimat &amp; Ödeme</li>
            <li><span>3</span> Onay</li>
        </ol>
        <h1 class="t-title">Siparişi Tamamla</h1>
    </div>
</section>

<section class="section section--tight">
    <div class="container">
        <?php if ($error): ?>
            <div class="alert alert--danger" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" class="checkout-layout" id="checkoutForm">
            <div class="checkout-main">
                <div class="card checkout-card">
                    <h2 class="checkout-heading"><span class="checkout-heading__num">1</span> Teslimat Bilgileri</h2>

                    <div class="form-grid form-grid--2">
                        <div class="field">
                            <label class="field__label" for="customer_name">Ad Soyad <span class="req">*</span></label>
                            <input type="text" id="customer_name" name="customer_name" class="input" value="<?= e($form['customer_name']) ?>" autocomplete="name" required>
                        </div>
                        <div class="field">
                            <label class="field__label" for="customer_phone">Telefon <span class="req">*</span></label>
                            <input type="tel" id="customer_phone" name="customer_phone" class="input" value="<?= e($form['customer_phone']) ?>" placeholder="05XX XXX XX XX" autocomplete="tel" inputmode="tel" required>
                        </div>
                        <div class="field span-full">
                            <label class="field__label" for="customer_email">E-Posta Adresi <span class="req">*</span></label>
                            <input type="email" id="customer_email" name="customer_email" class="input" value="<?= e($form['customer_email']) ?>" autocomplete="email" required>
                        </div>
                        <div class="field">
                            <label class="field__label" for="city">İl <span class="req">*</span></label>
                            <input type="text" id="city" name="city" class="input" value="<?= e($form['city']) ?>" placeholder="Örn: Bursa" autocomplete="address-level1" required>
                        </div>
                        <div class="field">
                            <label class="field__label" for="district">İlçe <span class="req">*</span></label>
                            <input type="text" id="district" name="district" class="input" value="<?= e($form['district']) ?>" placeholder="Örn: Nilüfer" autocomplete="address-level2" required>
                        </div>
                        <div class="field span-full">
                            <label class="field__label" for="address">Açık Teslimat Adresi <span class="req">*</span></label>
                            <textarea id="address" name="address" rows="3" class="textarea" placeholder="Mahalle, sokak, bina no, daire no..." autocomplete="street-address" required><?= e($form['address']) ?></textarea>
                        </div>
                        <div class="field span-full">
                            <label class="field__label" for="order_note">Sipariş / Paketleme Notu <span class="text-subtle">(isteğe bağlı)</span></label>
                            <input type="text" id="order_note" name="order_note" class="input" value="<?= e($form['order_note']) ?>" placeholder="Hediye paketi veya kurye notu...">
                        </div>
                    </div>
                </div>

                <div class="card checkout-card">
                    <h2 class="checkout-heading"><span class="checkout-heading__num">2</span> Ödeme Yöntemi</h2>

                    <div class="payment-options">
                        <label class="payment-option">
                            <input type="radio" name="payment_method" value="Kredi / Banka Kartı (Demo)" <?= $form['payment_method'] === 'Kredi / Banka Kartı (Demo)' ? 'checked' : '' ?>>
                            <div>
                                <strong>Kredi / Banka Kartı <span class="demo-pill">Demo modu</span></strong>
                                <span>Gerçek tahsilat yapılmaz; simüle edilmiş ödeme akışı.</span>
                            </div>
                        </label>

                        <div class="demo-card-panel" id="demoCardPanel" <?= $form['payment_method'] === 'Kredi / Banka Kartı (Demo)' ? '' : 'hidden' ?>>
                            <div class="demo-card-banner">
                                <div class="demo-card-banner-text">
                                    <strong>Demo ödeme ortamı</strong>
                                    <span>Gerçek kart bilgilerinizi girmeyin. Test için örnek kartı tek tıkla doldurabilirsiniz.</span>
                                </div>
                                <button type="button" class="btn btn--outline btn--sm demo-fill-btn" id="fillDemoCardBtn">Test Kartını Doldur</button>
                            </div>

                            <div class="form-grid form-grid--2">
                                <div class="field span-full">
                                    <label class="field__label" for="demo_card_holder">Kart Üzerindeki İsim <span class="req">*</span></label>
                                    <input type="text" id="demo_card_holder" name="demo_card_holder" class="input" placeholder="AD SOYAD" autocomplete="off">
                                </div>
                                <div class="field span-full">
                                    <label class="field__label" for="demo_card_number">Kart Numarası <span class="req">*</span></label>
                                    <div class="card-input-wrap">
                                        <input type="text" id="demo_card_number" name="demo_card_number" class="input" placeholder="4543 6000 0000 0008" maxlength="19" inputmode="numeric" autocomplete="off">
                                        <span class="card-brand-badge" id="cardBrandBadge">TEST</span>
                                    </div>
                                </div>
                                <div class="field">
                                    <label class="field__label" for="demo_card_expiry">Son Kullanma (AA/YY) <span class="req">*</span></label>
                                    <input type="text" id="demo_card_expiry" name="demo_card_expiry" class="input" placeholder="12/29" maxlength="5" inputmode="numeric" autocomplete="off">
                                </div>
                                <div class="field">
                                    <label class="field__label" for="demo_card_cvv">CVV <span class="req">*</span></label>
                                    <input type="text" id="demo_card_cvv" name="demo_card_cvv" class="input" placeholder="412" maxlength="4" inputmode="numeric" autocomplete="off">
                                </div>
                            </div>

                            <p class="demo-security-note">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 2 4 5v6c0 5.55 3.84 10.74 8 12 4.16-1.26 8-6.45 8-12V5l-8-3z"/><path d="m9 12 2 2 4-4"/></svg>
                                <span>Kart verileri sunucuda saklanmaz.</span>
                            </p>
                        </div>

                        <label class="payment-option">
                            <input type="radio" name="payment_method" value="Kapıda Ödeme" <?= $form['payment_method'] === 'Kapıda Ödeme' ? 'checked' : '' ?>>
                            <div>
                                <strong>Kapıda Ödeme (Nakit / Kart)</strong>
                                <span>Siparişiniz teslim edilirken kuryeye ödeme yapabilirsiniz.</span>
                            </div>
                        </label>

                        <label class="payment-option">
                            <input type="radio" name="payment_method" value="Havale / EFT" <?= $form['payment_method'] === 'Havale / EFT' ? 'checked' : '' ?>>
                            <div>
                                <strong>Havale / EFT ile Sipariş</strong>
                                <span>Sipariş sonrası size iletilen IBAN bilgisine transfer yapabilirsiniz.</span>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            <aside class="summary card theme-ivory" aria-label="Sipariş özeti">
                <h2 class="summary__title">Sipariş Özeti</h2>

                <ul class="mini-items" role="list">
                    <?php foreach ($cartItems as $item): ?>
                        <li class="mini-item">
                            <span class="mini-item__thumb">
                                <?php if (!empty($item['image'])): ?>
                                    <img src="/assets/uploads/<?= e($item['image']) ?>" alt="" loading="lazy" decoding="async">
                                <?php endif; ?>
                            </span>
                            <span class="mini-item__text">
                                <strong><?= e($item['name']) ?></strong>
                                <small><span lang="en"><?= e($item['brand_name']) ?></span> &middot; <?= e($item['volume']) ?> &middot; <?= (int)$item['qty'] ?> adet</small>
                            </span>
                            <span class="price"><?= e(money_try($item['line_total'])) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <?php if ($shipLimit > 0 && $odemeShip > 0): ?>
                    <p class="ship-hint"><strong><?= e(money_try($shipRemaining)) ?></strong> daha ekleyerek ücretsiz kargodan yararlanabilirsiniz. <a href="/sepet" class="link">Sepete dön</a></p>
                <?php endif; ?>

                <dl class="summary__rows">
                    <div class="summary__row"><dt>Ara Toplam</dt><dd><?= e(money_try($subtotal)) ?></dd></div>
                    <?php if ($odemeDiscount > 0): ?>
                        <div class="summary__row summary__row--good"><dt>Kupon (<?= e($odemeCoupon['code']) ?>)</dt><dd>-<?= e(money_try($odemeDiscount)) ?></dd></div>
                    <?php endif; ?>
                    <div class="summary__row"><dt>Sigortalı Kargo</dt><dd><?= $odemeShip > 0 ? e(money_try($odemeShip)) : '<span class="text-success">Ücretsiz</span>' ?></dd></div>
                    <div class="summary__row summary__total"><dt>Ödenecek Tutar</dt><dd><?= e(money_try($odemeToplam)) ?></dd></div>
                </dl>

                <div class="checkout-agreements">
                    <label class="check agreement-check">
                        <input type="checkbox" name="agree_terms" id="agree_terms" value="1" <?= $form['agree_terms'] ? 'checked' : '' ?> required>
                        <span>
                            <button type="button" class="agreement-link" data-legal-modal="mesafeli-satis-sozlesmesi" data-legal-title="Mesafeli Satış Sözleşmesi" data-target-checkbox="agree_terms">Mesafeli Satış Sözleşmesi</button>'ni okudum ve onaylıyorum. *
                        </span>
                    </label>

                    <label class="check agreement-check">
                        <input type="checkbox" name="agree_kvkk" id="agree_kvkk" value="1" <?= $form['agree_kvkk'] ? 'checked' : '' ?> required>
                        <span>
                            <button type="button" class="agreement-link" data-legal-modal="kvkk-gizlilik" data-legal-title="KVKK ve Gizlilik Politikası" data-target-checkbox="agree_kvkk">KVKK Aydınlatma Metni</button>'ni okudum ve kabul ediyorum. *
                        </span>
                    </label>
                </div>

                <button type="submit" class="btn btn--primary btn--lg btn--block" id="checkoutSubmitBtn">Siparişi Onayla</button>
                <a href="/sepet" class="btn btn--ghost btn--block">Sepete Dön</a>
            </aside>
        </form>
    </div>

    <div class="sticky-bar">
        <div>
            <span class="label">Ödenecek Tutar</span>
            <strong class="price"><?= e(money_try($odemeToplam)) ?></strong>
        </div>
        <button type="submit" form="checkoutForm" class="btn btn--primary btn--lg">Siparişi Onayla</button>
    </div>
</section>

<!-- Sözleşme / KVKK okuma modalı -->
<div class="legal-modal-overlay" id="legalModalOverlay" aria-hidden="true">
    <div class="legal-modal" role="dialog" aria-modal="true" aria-labelledby="legalModalTitle">
        <div class="legal-modal-head">
            <div>
                <span class="eyebrow">Yasal bilgilendirme</span>
                <h3 id="legalModalTitle">Sözleşme</h3>
            </div>
            <button type="button" class="modal__close" id="legalModalClose" aria-label="Kapat">&times;</button>
        </div>
        <div class="legal-modal-body" id="legalModalBody">
            <div class="legal-modal-loading">İçerik yükleniyor...</div>
        </div>
        <div class="legal-modal-foot">
            <button type="button" class="btn btn--outline" id="legalModalCancel">Kapat</button>
            <button type="button" class="btn btn--primary" id="legalModalAccept">Okudum, Onaylıyorum</button>
        </div>
    </div>
</div>

<!-- Demo ödeme doğrulama simülasyonu -->
<div class="demo-processing-overlay" id="demoProcessingOverlay" aria-hidden="true">
    <div class="demo-processing-box">
        <div class="demo-spinner"></div>
        <span class="eyebrow">Demo ödeme doğrulama</span>
        <h4>İşleminiz onaylanıyor...</h4>
        <p>Test kartı simülasyonu doğrulanıyor ve siparişiniz oluşturuluyor.</p>
    </div>
</div>

<script>
(function () {
    const form           = document.getElementById('checkoutForm');
    const cardPanel      = document.getElementById('demoCardPanel');
    const paymentRadios  = document.querySelectorAll('input[name="payment_method"]');
    const customerName   = document.getElementById('customer_name');
    const customerPhone  = document.getElementById('customer_phone');
    const cityInput      = document.getElementById('city');
    const districtInput  = document.getElementById('district');
    const cardHolder     = document.getElementById('demo_card_holder');
    const cardNumber     = document.getElementById('demo_card_number');
    const cardExpiry     = document.getElementById('demo_card_expiry');
    const cardCvv        = document.getElementById('demo_card_cvv');
    const cardBrandBadge = document.getElementById('cardBrandBadge');
    const fillBtn        = document.getElementById('fillDemoCardBtn');
    const submitBtn      = document.getElementById('checkoutSubmitBtn');
    const processing     = document.getElementById('demoProcessingOverlay');

    const cardInputs = [cardHolder, cardNumber, cardExpiry, cardCvv];

    // Gerçek SVG Kart Marka Logoları
    const CARD_LOGOS = {
        default: `
            <svg width="34" height="22" viewBox="0 0 34 22" fill="none" aria-label="Kart">
                <rect x="0.75" y="0.75" width="32.5" height="20.5" rx="3.25" stroke="#555" stroke-width="1.5"/>
                <rect x="1" y="5.5" width="32" height="3.5" fill="#444"/>
                <rect x="4.5" y="13.5" width="8" height="2.5" rx="1" fill="#666"/>
            </svg>`,
        visa: `
            <svg width="46" height="22" viewBox="0 0 64 22" fill="none" aria-label="Visa">
                <rect width="64" height="22" rx="3" fill="#1434CB"/>
                <text x="32" y="15.5" text-anchor="middle" fill="#FFFFFF" font-family="Arial, Helvetica, sans-serif" font-size="13.5" font-weight="900" font-style="italic" letter-spacing="0.8">VISA</text>
            </svg>`,
        mastercard: `
            <svg width="42" height="24" viewBox="0 0 42 26" fill="none" aria-label="Mastercard">
                <rect width="42" height="26" rx="3" fill="#181818"/>
                <circle cx="16.5" cy="13" r="8" fill="#EB001B"/>
                <circle cx="25.5" cy="13" r="8" fill="#F79E1B"/>
                <path d="M21 6.72A7.98 7.98 0 0 1 24 13a7.98 7.98 0 0 1-3 6.28A7.98 7.98 0 0 1 18 13a7.98 7.98 0 0 1 3-6.28Z" fill="#FF5F00"/>
            </svg>`,
        troy: `
            <svg width="48" height="22" viewBox="0 0 68 22" fill="none" aria-label="Troy">
                <rect width="68" height="22" rx="3" fill="#00A9CE"/>
                <text x="34" y="15.2" text-anchor="middle" fill="#FFFFFF" font-family="Arial, Helvetica, sans-serif" font-size="12.5" font-weight="800" letter-spacing="1.4">TROY</text>
            </svg>`,
        amex: `
            <svg width="46" height="22" viewBox="0 0 64 22" fill="none" aria-label="American Express">
                <rect width="64" height="22" rx="3" fill="#006FCF"/>
                <text x="32" y="15" text-anchor="middle" fill="#FFFFFF" font-family="Arial, Helvetica, sans-serif" font-size="11.5" font-weight="800" letter-spacing="0.9">AMEX</text>
            </svg>`
    };

    function detectCardBrand(digits) {
        if (/^4/.test(digits)) return 'visa';
        if (/^(5[1-5]|222[1-9]|22[3-9]\d|2[3-6]\d{2}|27[01]\d|2720)/.test(digits)) return 'mastercard';
        if (/^(9792|65)/.test(digits)) return 'troy';
        if (/^3[47]/.test(digits)) return 'amex';
        return 'default';
    }

    function isValidLuhn(digits) {
        if (!/^\d{15,16}$/.test(digits)) return false;
        let sum = 0;
        let alt = false;
        for (let i = digits.length - 1; i >= 0; i--) {
            let n = parseInt(digits[i], 10);
            if (alt) {
                n *= 2;
                if (n > 9) n -= 9;
            }
            sum += n;
            alt = !alt;
        }
        return sum % 10 === 0;
    }

    function isValidPersonName(value) {
        const clean = value.trim().replace(/\s+/g, ' ');
        return /^[a-zA-ZçÇğĞıİöÖşŞüÜ]{2,}(?:\s+[a-zA-ZçÇğĞıİöÖşŞüÜ]{2,})+$/.test(clean);
    }

    function isValidExpiry(value) {
        const match = /^(0[1-9]|1[0-2])\/(\d{2})$/.exec(value.trim());
        if (!match) return false;
        const month = parseInt(match[1], 10);
        const year  = 2000 + parseInt(match[2], 10);
        const now   = new Date();
        return year > now.getFullYear() || (year === now.getFullYear() && month >= (now.getMonth() + 1));
    }

    function enforceLettersOnly(input, toUpper) {
        if (!input) return;
        input.addEventListener('input', function () {
            let val = this.value
                .replace(/[^a-zA-ZçÇğĞıİöÖşŞüÜ\s]/g, '')
                .replace(/\s{2,}/g, ' ')
                .replace(/^\s+/, '');
            if (toUpper) val = val.toLocaleUpperCase('tr-TR');
            this.value = val;
            this.setCustomValidity('');
        });
    }

    enforceLettersOnly(customerName, false);
    enforceLettersOnly(cardHolder, true);
    enforceLettersOnly(cityInput, false);
    enforceLettersOnly(districtInput, false);

    // Telefon sadece rakam ve boşluk
    customerPhone?.addEventListener('input', function () {
        this.value = this.value.replace(/[^\d\s]/g, '').slice(0, 14);
        this.setCustomValidity('');
    });

    function getSelectedPayment() {
        const checked = document.querySelector('input[name="payment_method"]:checked');
        return checked ? checked.value : '';
    }

    function syncCardVisibility() {
        const isCard = getSelectedPayment() === 'Kredi / Banka Kartı (Demo)';
        if (cardPanel) cardPanel.hidden = !isCard;
        cardInputs.forEach(inp => {
            if (inp) inp.required = isCard;
        });
    }

    paymentRadios.forEach(r => r.addEventListener('change', syncCardVisibility));
    syncCardVisibility();

    // Başlangıçta varsayılan kart ikonunu çiz
    if (cardBrandBadge) {
        cardBrandBadge.innerHTML = CARD_LOGOS.default;
    }

    // Kart numarası formatlama + canlı SVG logo değişimi
    cardNumber?.addEventListener('input', function () {
        const rawDigits = this.value.replace(/\D/g, '');
        const brand     = detectCardBrand(rawDigits);
        const isAmex    = brand === 'amex';
        const maxLen    = isAmex ? 15 : 16;
        const digits    = rawDigits.slice(0, maxLen);

        if (isAmex) {
            this.value = digits.replace(/^(\d{4})(\d{0,6})(\d{0,5})$/, (_, a, b, c) =>
                [a, b, c].filter(Boolean).join(' ')
            );
            if (cardCvv) {
                cardCvv.maxLength = 4;
                cardCvv.placeholder = '1234';
            }
        } else {
            this.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
            if (cardCvv) {
                cardCvv.maxLength = 3;
                cardCvv.placeholder = '412';
                if (cardCvv.value.length > 3) cardCvv.value = cardCvv.value.slice(0, 3);
            }
        }

        if (cardBrandBadge) {
            cardBrandBadge.innerHTML = CARD_LOGOS[brand] || CARD_LOGOS.default;
        }
        this.setCustomValidity('');
    });

    // SKT AA/YY formatlama
    cardExpiry?.addEventListener('input', function () {
        let digits = this.value.replace(/\D/g, '').slice(0, 4);
        if (digits.length >= 2 && parseInt(digits.slice(0, 2), 10) > 12) {
            digits = '12' + digits.slice(2);
        }
        if (digits.length >= 3) {
            digits = digits.slice(0, 2) + '/' + digits.slice(2);
        }
        this.value = digits;
        this.setCustomValidity('');
    });

    // CVV sadece rakam
    cardCvv?.addEventListener('input', function () {
        const maxCvv = detectCardBrand((cardNumber?.value || '').replace(/\D/g, '')) === 'amex' ? 4 : 3;
        this.value = this.value.replace(/\D/g, '').slice(0, maxCvv);
        this.setCustomValidity('');
    });

    // Tek tıkla Luhn geçerli test kartı doldurma
    fillBtn?.addEventListener('click', function () {
        const nameVal = (customerName?.value || '').trim();
        if (cardHolder) {
            cardHolder.value = isValidPersonName(nameVal) ? nameVal.toLocaleUpperCase('tr-TR') : 'AD SOYAD';
        }
        if (cardNumber) {
            cardNumber.value = '4543 6000 0000 0003';
            cardNumber.dispatchEvent(new Event('input'));
        }
        if (cardExpiry) cardExpiry.value = '12/29';
        if (cardCvv) cardCvv.value = '412';

        this.textContent = 'Test Kartı Dolduruldu';
        setTimeout(() => { this.textContent = 'Test Kartını Doldur'; }, 1600);
    });

    // Gönderim öncesi sıkı doğrulama + demo kart simülasyonu
    let isSubmitting = false;
    form?.addEventListener('submit', function (e) {
        if (isSubmitting) return;

        if (customerName && !isValidPersonName(customerName.value)) {
            e.preventDefault();
            customerName.setCustomValidity('Lütfen yalnızca harflerden oluşan gerçek Ad ve Soyad girin.');
            customerName.reportValidity();
            return;
        }

        if (getSelectedPayment() === 'Kredi / Banka Kartı (Demo)') {
            const digits = (cardNumber?.value || '').replace(/\D/g, '');
            const isAmex = detectCardBrand(digits) === 'amex';
            const expectedLen = isAmex ? 15 : 16;
            const expectedCvv = isAmex ? 4 : 3;

            if (cardHolder && !isValidPersonName(cardHolder.value)) {
                e.preventDefault();
                cardHolder.setCustomValidity('Kart üzerindeki isim yalnızca harflerden oluşmalı ve Ad Soyad içermelidir.');
                cardHolder.reportValidity();
                return;
            }

            if (cardNumber && (digits.length !== expectedLen || !isValidLuhn(digits))) {
                e.preventDefault();
                cardNumber.setCustomValidity('Geçersiz kart numarası. Lütfen geçerli bir kart numarası girin.');
                cardNumber.reportValidity();
                return;
            }

            if (cardExpiry && !isValidExpiry(cardExpiry.value)) {
                e.preventDefault();
                cardExpiry.setCustomValidity('Son kullanma tarihi geçersiz veya süresi dolmuş (AA/YY).');
                cardExpiry.reportValidity();
                return;
            }

            if (cardCvv && cardCvv.value.replace(/\D/g, '').length !== expectedCvv) {
                e.preventDefault();
                cardCvv.setCustomValidity('CVV kodu ' + expectedCvv + ' haneli olmalıdır.');
                cardCvv.reportValidity();
                return;
            }

            e.preventDefault();
            isSubmitting = true;
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Ödeme Doğrulanıyor...';
            }
            if (processing) {
                processing.classList.add('is-open');
                processing.setAttribute('aria-hidden', 'false');
            }
            setTimeout(() => {
                form.submit();
            }, 950);
        }
    });

    const modalOverlay = document.getElementById('legalModalOverlay');
    const modalTitle   = document.getElementById('legalModalTitle');
    const modalBody    = document.getElementById('legalModalBody');
    const modalClose   = document.getElementById('legalModalClose');
    const modalCancel  = document.getElementById('legalModalCancel');
    const modalAccept  = document.getElementById('legalModalAccept');
    let activeCheckboxId = null;

    function openLegalModal(slug, title, checkboxId) {
        activeCheckboxId = checkboxId;
        if (modalTitle) modalTitle.textContent = title || 'Yasal Bilgilendirme';
        if (modalBody) modalBody.innerHTML = '<div class="legal-modal-loading">Belge yükleniyor...</div>';

        modalOverlay?.classList.add('is-open');
        modalOverlay?.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';

        fetch('/kurumsal.php?sayfa=' + encodeURIComponent(slug) + '&modal=1', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => {
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.text();
        })
        .then(html => {
            if (modalBody) modalBody.innerHTML = html;
        })
        .catch(() => {
            if (modalBody) {
                modalBody.innerHTML = '<p>Belge şu an yüklenemedi. <a href="/' + slug + '" target="_blank" rel="noopener">Yeni sekmede aç</a></p>';
            }
        });
    }

    function closeLegalModal() {
        modalOverlay?.classList.remove('is-open');
        modalOverlay?.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    document.querySelectorAll('[data-legal-modal]').forEach(btn => {
        btn.addEventListener('click', function () {
            openLegalModal(
                this.getAttribute('data-legal-modal'),
                this.getAttribute('data-legal-title'),
                this.getAttribute('data-target-checkbox')
            );
        });
    });

    modalClose?.addEventListener('click', closeLegalModal);
    modalCancel?.addEventListener('click', closeLegalModal);

    modalAccept?.addEventListener('click', function () {
        if (activeCheckboxId) {
            const cb = document.getElementById(activeCheckboxId);
            if (cb) cb.checked = true;
        }
        closeLegalModal();
    });

    modalOverlay?.addEventListener('click', function (e) {
        if (e.target === modalOverlay) closeLegalModal();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modalOverlay?.classList.contains('is-open')) {
            closeLegalModal();
        }
    });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>