<?php
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/coupon-helper.php';

$cartItems = cart_items($db);
$subtotal  = 0.0;
$savings   = 0.0; // üstü çizili eski fiyatlardan gelen toplam tasarruf
foreach ($cartItems as $ci) {
    $subtotal += $ci['line_total'];
    if (price_discount($ci['price'], $ci['old_price'] ?? null)) {
        $savings += ((float)$ci['old_price'] - (float)$ci['price']) * (int)$ci['qty'];
    }
}

$couponInfo  = getActiveSessionCoupon($db, $subtotal);
$discountAmt = $couponInfo['discount'];
$finalTotal  = max(0, $subtotal - $discountAmt);

$shippingCost = shipping_fee_for($finalTotal);
$grandTotal   = $finalTotal + $shippingCost;

$shipLimit     = free_shipping_limit();
$shipRemaining = max(0.0, $shipLimit - $finalTotal);
$shipPct       = $shipLimit > 0 ? (int)min(100, round($finalTotal / $shipLimit * 100)) : 100;
?>

<section class="page-hero theme-midnight">
    <div class="container">
        <span class="eyebrow eyebrow--line">Adım 1 / 2</span>
        <h1 class="t-title">Alışveriş Sepeti</h1>
    </div>
</section>

<section class="section section--tight">
    <div class="container" data-live="cart">
        <?php if (empty($cartItems)): ?>
            <div class="empty">
                <svg class="empty__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                <span class="empty__title">Sepetinizde henüz parfüm yok</span>
                <p>Koleksiyonu gezerek size yakışan kokuyu bulabilirsiniz.</p>
                <a href="/koleksiyon" class="btn btn--primary">Koleksiyonu Keşfet</a>
            </div>
        <?php else: ?>
            <div class="cart-layout">
                <div class="cart-list">
                    <?php foreach ($cartItems as $item):
                        $disc = price_discount($item['price'], $item['old_price'] ?? null);
                    ?>
                        <article class="cart-item">
                            <a href="/urun/<?= e($item['slug']) ?>" class="cart-item__thumb">
                                <?php if (!empty($item['image'])): ?>
                                    <img src="/assets/uploads/<?= e($item['image']) ?>" alt="<?= e(product_img_alt($item)) ?>" loading="lazy" decoding="async">
                                <?php endif; ?>
                            </a>

                            <div class="cart-item__info">
                                <span class="pcard__brand" lang="en"><?= e($item['brand_name']) ?></span>
                                <a href="/urun/<?= e($item['slug']) ?>" class="cart-item__title"><?= e($item['name']) ?></a>
                                <div class="cluster">
                                    <span class="badge"><?= e($item['volume']) ?></span>
                                    <span class="text-muted cart-item__conc"><?= e($item['concentration']) ?></span>
                                </div>
                                <div class="cart-item__unit">
                                    <span class="price"><?= e(money_try($item['price'])) ?></span>
                                    <?php if ($disc): ?>
                                        <s class="price price--old"><?= e(money_try($item['old_price'])) ?></s>
                                        <span class="tag tag--amber">-%<?= $disc ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if ((int)$item['stock'] <= 3): ?>
                                    <span class="pcard__urgency">Son <?= (int)$item['stock'] ?> adet</span>
                                <?php endif; ?>
                            </div>

                            <div class="cart-item__side">
                                <span class="price cart-item__total"><?= e(money_try($item['line_total'])) ?></span>

                                <form method="POST" action="/sepet-islem" class="qty-stepper" data-ajax="cart-page">
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="product_id" value="<?= (int)$item['id'] ?>">
                                    <input type="hidden" name="variant_id" value="<?= (int)$item['variant_id'] ?>">
                                    <input type="hidden" name="redirect" value="/sepet">
                                    <button type="submit" name="quantity" value="<?= (int)$item['qty'] - 1 ?>" class="qty-step-btn" aria-label="Adeti azalt">&minus;</button>
                                    <span class="qty-step-value" aria-label="Adet"><?= (int)$item['qty'] ?></span>
                                    <button type="submit" name="quantity" value="<?= (int)$item['qty'] + 1 ?>" class="qty-step-btn" aria-label="Adeti artır" <?= $item['qty'] >= (int)$item['stock'] ? 'disabled' : '' ?>>+</button>
                                </form>

                                <form method="POST" action="/sepet-islem" data-ajax="cart-page">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="product_id" value="<?= (int)$item['id'] ?>">
                                    <input type="hidden" name="variant_id" value="<?= (int)$item['variant_id'] ?>">
                                    <input type="hidden" name="redirect" value="/sepet">
                                    <button type="submit" class="btn btn--ghost btn--sm cart-item__remove">Kaldır</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>

                    <div class="cluster cart-list__actions">
                        <a href="/koleksiyon" class="btn btn--outline">&larr; Alışverişe Devam Et</a>
                        <form method="POST" action="/sepet-islem" data-ajax="cart-page" onsubmit="return confirm('Sepetteki tüm ürünleri temizlemek istiyor musunuz?');">
                            <input type="hidden" name="action" value="clear">
                            <input type="hidden" name="redirect" value="/sepet">
                            <button type="submit" class="btn btn--ghost">Sepeti Temizle</button>
                        </form>
                    </div>
                </div>

                <aside class="summary card theme-ivory" aria-label="Sipariş özeti">
                    <h2 class="summary__title">Sipariş Özeti</h2>

                    <?php if ($shipLimit > 0): ?>
                        <div class="ship-bar<?= $shipRemaining <= 0 ? ' is-won' : '' ?>" role="status">
                            <p>
                                <?php if ($shipRemaining <= 0): ?>
                                    <strong>Ücretsiz kargo kazandınız!</strong>
                                <?php else: ?>
                                    Ücretsiz kargo için <strong><?= e(money_try($shipRemaining)) ?></strong> daha ekleyin.
                                <?php endif; ?>
                            </p>
                            <div class="ship-bar__track"><span style="--p: <?= $shipPct ?>%; --pn: <?= $shipPct ?>"></span></div>
                        </div>
                    <?php endif; ?>

                    <dl class="summary__rows">
                        <div class="summary__row"><dt>Ara Toplam</dt><dd><?= e(money_try($subtotal)) ?></dd></div>
                        <?php if ($savings > 0): ?>
                            <div class="summary__row summary__row--note"><dt>Ürün indirimlerinden tasarruf</dt><dd><?= e(money_try($savings)) ?></dd></div>
                        <?php endif; ?>
                        <?php if ($discountAmt > 0): ?>
                            <div class="summary__row summary__row--good"><dt>Kupon (<?= e($couponInfo['code']) ?>)</dt><dd>-<?= e(money_try($discountAmt)) ?></dd></div>
                        <?php endif; ?>
                        <div class="summary__row"><dt>Kargo</dt><dd><?= $shippingCost > 0 ? e(money_try($shippingCost)) : '<span class="text-success">Ücretsiz</span>' ?></dd></div>
                        <div class="summary__row summary__total"><dt>Genel Toplam</dt><dd><?= e(money_try($grandTotal)) ?></dd></div>
                    </dl>

                    <div class="coupon-box">
                        <?php if ($couponInfo['active']): ?>
                            <div class="coupon-applied">
                                <span>Kupon <strong><?= e($couponInfo['code']) ?></strong> uygulandı</span>
                                <form action="/kupon-islem" method="POST" data-ajax="coupon">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="redirect" value="/sepet">
                                    <button type="submit" class="btn btn--ghost btn--sm">Kaldır</button>
                                </form>
                            </div>
                        <?php else: ?>
                            <form action="/kupon-islem" method="POST" class="field" data-ajax="coupon">
                                <input type="hidden" name="action" value="apply">
                                <input type="hidden" name="redirect" value="/sepet">
                                <label class="field__label" for="coupon_code">İndirim kuponu</label>
                                <span class="input-group">
                                    <input type="text" id="coupon_code" name="coupon_code" class="input input--code" placeholder="Kupon kodunuz" autocomplete="off" autocapitalize="characters" spellcheck="false" data-uppercase required>
                                    <button type="submit" class="btn btn--primary">Uygula</button>
                                </span>
                            </form>
                        <?php endif; ?>
                    </div>

                    <a href="/odeme" class="btn btn--primary btn--lg btn--block">Siparişi Tamamla</a>
                    <p class="summary__note">Siparişiniz özel korumalı paketleme ile hazırlanır.</p>
                </aside>
            </div>

            <div class="sticky-bar" aria-hidden="false">
                <div>
                    <span class="label">Genel Toplam</span>
                    <strong class="price"><?= e(money_try($grandTotal)) ?></strong>
                </div>
                <a href="/odeme" class="btn btn--primary btn--lg">Siparişi Tamamla</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
