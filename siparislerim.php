<?php
require_once __DIR__ . '/config/config.php';

// Giriş yapmamış ziyaretçiyi giriş sayfasına yönlendir
if (!isset($_SESSION['user_id'])) {
    header('Location: /giris');
    exit;
}

$userId = (int)$_SESSION['user_id'];

// Müşterinin tüm siparişlerini çek
$stmt = $db->prepare("
    SELECT *
    FROM orders
    WHERE user_id = ?
    ORDER BY id DESC
");
$stmt->execute([$userId]);
$orders = $stmt->fetchAll();

// Siparişlerin içindeki parfümleri tek sorguda çekip grupla
$itemsByOrder = [];
if (!empty($orders)) {
    $orderIds = array_column($orders, 'id');
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

    $itemStmt = $db->prepare("
        SELECT *
        FROM order_items
        WHERE order_id IN ($placeholders)
        ORDER BY id ASC
    ");
    $itemStmt->execute($orderIds);

    foreach ($itemStmt->fetchAll() as $item) {
        $itemsByOrder[(int)$item['order_id']][] = $item;
    }
}

function customerOrderStatusClass(string $status): string {
    return match ($status) {
        'Beklemede'       => 'status-pending',
        'Hazırlanıyor'    => 'status-preparing',
        'Kargoya Verildi' => 'status-shipped',
        'Teslim Edildi'   => 'status-delivered',
        'İptal Edildi'    => 'status-cancelled',
        default           => 'status-pending'
    };
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="page-hero theme-emerald">
    <div class="container">
        <span class="eyebrow eyebrow--line">Hesabım</span>
        <h1 class="t-title">Siparişlerim</h1>
    </div>
</section>

<section class="section section--tight">
    <div class="container container--narrow">
        <?php if (empty($orders)): ?>
            <div class="empty">
                <svg class="empty__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                <span class="empty__title">Henüz bir siparişiniz yok</span>
                <a href="/koleksiyon" class="btn btn--primary">Koleksiyonu Keşfet</a>
            </div>
        <?php else: ?>
            <div class="order-list">
                <?php foreach ($orders as $order):
                    $oid         = (int)$order['id'];
                    $orderItems  = $itemsByOrder[$oid] ?? [];
                    $shipPaid    = (float)($order['shipping_amount'] ?? 0);
                    $stLower     = mb_strtolower(trim($order['status'] ?? ''), 'UTF-8');
                    $isCancelled = ($order['status'] === 'İptal Edildi') || str_contains($stLower, 'ptal');
                    $stepIndex   = 1;
                    if (strpos($stLower, 'teslim') !== false) {
                        $stepIndex = 4;
                    } elseif (strpos($stLower, 'kargo') !== false) {
                        $stepIndex = 3;
                    } elseif (strpos($stLower, 'hazır') !== false || strpos($stLower, 'onay') !== false) {
                        $stepIndex = 2;
                    }
                    $steps = [1 => 'Sipariş Alındı', 2 => 'Hazırlanıyor', 3 => 'Kargoya Verildi', 4 => 'Teslim Edildi'];
                ?>
                    <article class="card order-card">
                        <header class="order-card__head">
                            <dl class="order-card__meta">
                                <div><dt>Sipariş No</dt><dd class="order-card__code"><?= e($order['order_code']) ?></dd></div>
                                <div><dt>Tarih</dt><dd><?= date('d.m.Y H:i', strtotime($order['created_at'])) ?></dd></div>
                                <div><dt>Ödeme</dt><dd><?= e($order['payment_method']) ?></dd></div>
                                <div><dt>Toplam</dt><dd><span class="price"><?= e(money_try($order['total_amount'])) ?></span></dd></div>
                            </dl>
                            <span class="badge badge--dot <?= customerOrderStatusClass($order['status']) ?>"><?= e($order['status']) ?></span>
                        </header>

                        <?php if (!empty($order['tracking_code'])): ?>
                            <div class="alert alert--info"><span>Kargo takip: <strong><?= e($order['tracking_code']) ?></strong></span></div>
                        <?php endif; ?>

                        <?php if ($isCancelled): ?>
                            <div class="alert alert--danger">Bu sipariş iptal edilmiştir.</div>
                        <?php else: ?>
                            <ol class="order-stepper" aria-label="Sipariş durumu: <?= e($steps[$stepIndex]) ?>">
                                <?php foreach ($steps as $num => $label): ?>
                                    <li class="order-step<?= $stepIndex >= $num ? ' done' : '' ?><?= $stepIndex === $num ? ' current' : '' ?>"<?= $stepIndex === $num ? ' aria-current="step"' : '' ?>>
                                        <span class="order-step__dot"><?= $stepIndex > $num ? '✓' : $num ?></span>
                                        <span class="order-step__label"><?= e($label) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        <?php endif; ?>

                        <ul class="order-items" role="list">
                            <?php foreach ($orderItems as $item): ?>
                                <li class="order-item">
                                    <span class="order-item__text">
                                        <span class="pcard__brand" lang="en"><?= e($item['brand_name']) ?></span>
                                        <strong><?= e($item['product_name']) ?></strong>
                                        <small><?= e($item['volume']) ?> &middot; <?= (int)$item['quantity'] ?> adet</small>
                                    </span>
                                    <span class="price"><?= e(money_try($item['line_total'])) ?></span>
                                </li>
                            <?php endforeach; ?>
                            <?php if ($shipPaid > 0): ?>
                                <li class="order-item order-item--note"><span class="order-item__text"><strong>Kargo</strong></span><span class="price"><?= e(money_try($shipPaid)) ?></span></li>
                            <?php endif; ?>
                        </ul>

                        <footer class="order-card__foot">
                            <p><strong>Teslimat:</strong> <?= e($order['district']) ?> / <?= e($order['city']) ?> &mdash; <?= e($order['address']) ?></p>
                            <div class="cluster">
                                <a href="/odeme?basarili=<?= urlencode($order['order_code']) ?>" class="btn btn--outline btn--sm">Sipariş Fişi</a>
                                <a href="/fatura?kod=<?= urlencode($order['order_code']) ?>" target="_blank" rel="noopener" class="btn btn--primary btn--sm">Fatura</a>
                            </div>
                        </footer>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
