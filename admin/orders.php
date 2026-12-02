<?php
$adminTitle = 'Sipariş Yönetimi';
require_once __DIR__ . '/header.php';
require_once dirname(__DIR__) . '/includes/mailer.php';

$allowedStatuses = ['Beklemede', 'Hazırlanıyor', 'Kargoya Verildi', 'Teslim Edildi', 'İptal Edildi'];
$msg = $_GET['msg'] ?? '';
$err = '';

// Durum & Kargo Takip Güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order'])) {
    $orderId      = (int)($_POST['order_id'] ?? 0);
    $newStatus    = $_POST['status'] ?? '';
    $trackingCode = trim($_POST['tracking_code'] ?? '');

    if ($orderId > 0 && in_array($newStatus, $allowedStatuses, true)) {
        try {
            $db->beginTransaction();

            $ordStmt = $db->prepare("SELECT id, order_code, customer_name, customer_email, status FROM orders WHERE id = ? FOR UPDATE");
            $ordStmt->execute([$orderId]);
            $currentOrder = $ordStmt->fetch();

            $shouldSendShippingMail = false;

            if ($currentOrder) {
                $oldStatus = $currentOrder['status'];

                // İptal edildiyse stokları geri yükle
                if ($oldStatus !== 'İptal Edildi' && $newStatus === 'İptal Edildi') {
                    $items = $db->prepare("SELECT product_id, variant_id, quantity FROM order_items WHERE order_id = ?");
                    $items->execute([$orderId]);
                    $restoreVariant = $db->prepare("UPDATE product_variants SET stock = stock + ? WHERE id = ? AND product_id = ?");
                    $restoreProduct = $db->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
                    $touched = [];
                    foreach ($items->fetchAll() as $it) {
                        if (!empty($it['variant_id'])) {
                            $restoreVariant->execute([(int)$it['quantity'], (int)$it['variant_id'], (int)$it['product_id']]);
                            $touched[(int)$it['product_id']] = true;
                        } else {
                            $restoreProduct->execute([(int)$it['quantity'], (int)$it['product_id']]);
                        }
                    }
                    foreach (array_keys($touched) as $pid) {
                        sync_product_from_variants($db, $pid);
                    }
                }

                // İptalden tekrar aktif duruma alındıysa stoktan tekrar düş
                if ($oldStatus === 'İptal Edildi' && $newStatus !== 'İptal Edildi') {
                    $items = $db->prepare("SELECT product_id, variant_id, quantity FROM order_items WHERE order_id = ?");
                    $items->execute([$orderId]);
                    $deductVariant = $db->prepare("UPDATE product_variants SET stock = GREATEST(0, stock - ?) WHERE id = ? AND product_id = ?");
                    $deductProduct = $db->prepare("UPDATE products SET stock = GREATEST(0, stock - ?) WHERE id = ?");
                    $touched = [];
                    foreach ($items->fetchAll() as $it) {
                        if (!empty($it['variant_id'])) {
                            $deductVariant->execute([(int)$it['quantity'], (int)$it['variant_id'], (int)$it['product_id']]);
                            $touched[(int)$it['product_id']] = true;
                        } else {
                            $deductProduct->execute([(int)$it['quantity'], (int)$it['product_id']]);
                        }
                    }
                    foreach (array_keys($touched) as $pid) {
                        sync_product_from_variants($db, $pid);
                    }
                }

                $upd = $db->prepare("UPDATE orders SET status = ?, tracking_code = ? WHERE id = ?");
                $upd->execute([$newStatus, $trackingCode !== '' ? $trackingCode : null, $orderId]);

                // İlk kez "Kargoya Verildi" yapılıyorsa mail bayrağını aç
                if ($oldStatus !== 'Kargoya Verildi' && $newStatus === 'Kargoya Verildi') {
                    $shouldSendShippingMail = true;
                }
            }

            $db->commit();

            $successText = 'Sipariş durumu güncellendi.';
            if ($shouldSendShippingMail && !empty($currentOrder['customer_email'])) {
                $mailSent = sendShippingNotificationMail([
                    'order_code'      => $currentOrder['order_code'],
                    'customer_name'   => $currentOrder['customer_name'],
                    'customer_email'  => $currentOrder['customer_email'],
                    'tracking_number' => $trackingCode,
                ]);
                if ($mailSent) {
                    $successText = 'Sipariş durumu güncellendi ve müşteriye kargo bildirim e-postası gönderildi.';
                }
            }

            header('Location: /admin/orders?detay=' . $orderId . '&msg=' . urlencode($successText));
            exit;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $err = 'Güncelleme sırasında hata oluştu.';
        }
    }
}

/// Sipariş durumu -> rozet sınıfı (core.css .status-*)
function orderStatusClass(string $status): string {
    return match ($status) {
        'Hazırlanıyor'    => 'status-preparing',
        'Kargoya Verildi' => 'status-shipped',
        'Teslim Edildi'   => 'status-delivered',
        'İptal Edildi'    => 'status-cancelled',
        default           => 'status-pending',
    };
}

// Tekil sipariş detay görünümü
$detailId = (int)($_GET['detay'] ?? 0);
if ($detailId > 0) {
    $stmt = $db->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $stmt->execute([$detailId]);
    $order = $stmt->fetch();

    if (!$order) {
        header('Location: /admin/orders');
        exit;
    }

    $itemStmt = $db->prepare("SELECT * FROM order_items WHERE order_id = ?");
    $itemStmt->execute([$detailId]);
    $orderItems = $itemStmt->fetchAll();

    $itemsSum   = array_sum(array_map(fn($i) => (float)$i['line_total'], $orderItems));
    $discount   = (float)($order['discount_amount'] ?? 0);
    $shipAmount = (float)($order['shipping_amount'] ?? 0);
    ?>

    <div class="page-head">
        <div>
            <h1>Sipariş <?= e($order['order_code']) ?></h1>
            <p class="page-head__sub"><?= date('d.m.Y H:i', strtotime($order['created_at'])) ?> &middot; <?= e($order['payment_method']) ?></p>
        </div>
        <div class="cluster">
            <span class="badge badge--dot <?= orderStatusClass($order['status']) ?>"><?= e($order['status']) ?></span>
            <a href="/fatura?kod=<?= urlencode($order['order_code']) ?>" target="_blank" rel="noopener" class="btn btn--outline">Fatura</a>
            <a href="/admin/orders" class="btn btn--ghost">&larr; Tüm Siparişler</a>
        </div>
    </div>

    <?php if ($msg): ?><div class="alert alert--success" role="status"><?= e($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert--danger" role="alert"><?= e($err) ?></div><?php endif; ?>

    <div class="grid-2">
        <section class="panel">
            <h2 class="panel__title">Müşteri &amp; teslimat</h2>
            <dl class="detail-list">
                <div><dt>Ad Soyad</dt><dd><?= e($order['customer_name']) ?></dd></div>
                <div><dt>Telefon</dt><dd><?= e($order['customer_phone']) ?></dd></div>
                <div><dt>E-Posta</dt><dd><?= e($order['customer_email']) ?></dd></div>
                <div><dt>İl / İlçe</dt><dd><?= e($order['city']) ?> / <?= e($order['district']) ?></dd></div>
                <div><dt>Adres</dt><dd><?= nl2br(e($order['address'])) ?></dd></div>
            </dl>
            <?php if (!empty($order['order_note'])): ?>
                <p class="note-box"><strong>Müşteri notu:</strong> <?= e($order['order_note']) ?></p>
            <?php endif; ?>
        </section>

        <section class="panel">
            <h2 class="panel__title">Durum &amp; kargo işlemleri</h2>
            <form method="POST" class="stack">
                <input type="hidden" name="update_order" value="1">
                <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">

                <div class="field">
                    <label class="field__label" for="status">Sipariş durumu</label>
                    <select id="status" name="status" class="select">
                        <?php foreach ($allowedStatuses as $st): ?>
                            <option value="<?= e($st) ?>" <?= $order['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label class="field__label" for="tracking_code">Kargo firması &amp; takip no <span class="text-subtle">(isteğe bağlı)</span></label>
                    <input type="text" id="tracking_code" name="tracking_code" class="input" placeholder="Örn: Yurtiçi Kargo - 9048217491" value="<?= e($order['tracking_code'] ?? '') ?>">
                </div>

                <button type="submit" class="btn btn--primary btn--block">Durumu Kaydet</button>
            </form>
        </section>
    </div>

    <section class="panel">
        <h2 class="panel__title">Sipariş edilen parfümler</h2>
        <div class="table-wrap table-responsive">
            <table class="table table--stack">
                <thead>
                    <tr><th>Marka</th><th>Parfüm</th><th>Hacim</th><th class="num">Birim Fiyat</th><th class="num">Adet</th><th class="num">Toplam</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($orderItems as $item): ?>
                        <tr>
                            <td data-label="Marka" lang="en"><?= e($item['brand_name']) ?></td>
                            <td data-label="Parfüm"><strong><?= e($item['product_name']) ?></strong></td>
                            <td data-label="Hacim"><span class="badge"><?= e($item['volume']) ?></span></td>
                            <td data-label="Birim Fiyat" class="num"><?= e(money_try($item['unit_price'])) ?></td>
                            <td data-label="Adet" class="num"><?= (int)$item['quantity'] ?></td>
                            <td data-label="Toplam" class="num"><strong><?= e(money_try($item['line_total'])) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="totals">
            <div class="totals__row"><span>Ürün toplamı<?= $discount > 0 ? ' (indirim sonrası)' : '' ?></span><span><?= e(money_try($itemsSum)) ?></span></div>
            <?php if ($discount > 0): ?>
                <div class="totals__row totals__row--good"><span>Uygulanan indirim<?= !empty($order['coupon_code']) ? ' (' . e($order['coupon_code']) . ')' : '' ?></span><span>-<?= e(money_try($discount)) ?></span></div>
            <?php endif; ?>
            <div class="totals__row"><span>Kargo</span><span><?= $shipAmount > 0 ? e(money_try($shipAmount)) : 'Ücretsiz' ?></span></div>
            <div class="totals__row totals__row--grand"><span>Genel toplam</span><span><?= e(money_try($order['total_amount'])) ?></span></div>
        </div>
    </section>

    <?php
    require_once __DIR__ . '/footer.php';
    exit;
}

// Liste görünümü & durum filtresi
$filterStatus = $_GET['durum'] ?? '';
if ($filterStatus !== '' && in_array($filterStatus, $allowedStatuses, true)) {
    $stmt = $db->prepare("SELECT * FROM orders WHERE status = ? ORDER BY id DESC");
    $stmt->execute([$filterStatus]);
} else {
    $filterStatus = '';
    $stmt = $db->query("SELECT * FROM orders ORDER BY id DESC");
}
$orders = $stmt->fetchAll();

$statusCounts = $db->query("SELECT status, COUNT(*) FROM orders GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$allCount     = array_sum(array_map('intval', $statusCounts));
?>

<div class="page-head">
    <div>
        <h1>Sipariş Yönetimi</h1>
    </div>
</div>

<?php if ($msg): ?><div class="alert alert--success" role="status"><?= e($msg) ?></div><?php endif; ?>

<div class="filter-bar">
    <nav class="filter-tabs" aria-label="Sipariş durumu">
        <a href="/admin/orders" class="chip<?= $filterStatus === '' ? ' is-active' : '' ?>">Tümü <span class="chip__count"><?= $allCount ?></span></a>
        <?php foreach ($allowedStatuses as $st): ?>
            <a href="/admin/orders?durum=<?= urlencode($st) ?>" class="chip<?= $filterStatus === $st ? ' is-active' : '' ?>">
                <?= e($st) ?> <span class="chip__count"><?= (int)($statusCounts[$st] ?? 0) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
</div>

<section class="panel panel--flush">
    <?php if (empty($orders)): ?>
        <p class="empty-note">Bu kriterde sipariş bulunmuyor.</p>
    <?php else: ?>
        <div class="table-wrap table-responsive" style="border: 0; border-radius: 0; background: none">
            <table class="table table--stack">
                <thead>
                    <tr><th>Sipariş No</th><th>Müşteri</th><th>Şehir</th><th>Ödeme</th><th class="num">Tutar</th><th>Durum</th><th>Tarih</th><th class="actions">İşlem</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $o): ?>
                        <tr>
                            <td data-label="Sipariş No"><strong><?= e($o['order_code']) ?></strong></td>
                            <td data-label="Müşteri">
                                <span class="cell-title"><strong><?= e($o['customer_name']) ?></strong><span class="muted-line"><?= e($o['customer_phone']) ?></span></span>
                            </td>
                            <td data-label="Şehir"><?= e($o['city']) ?></td>
                            <td data-label="Ödeme"><?= e($o['payment_method']) ?></td>
                            <td data-label="Tutar" class="num"><strong><?= e(money_try($o['total_amount'])) ?></strong></td>
                            <td data-label="Durum"><span class="badge badge--dot <?= orderStatusClass($o['status']) ?>"><?= e($o['status']) ?></span></td>
                            <td data-label="Tarih"><?= date('d.m.Y H:i', strtotime($o['created_at'])) ?></td>
                            <td class="actions"><a href="/admin/orders?detay=<?= (int)$o['id'] ?>" class="btn btn--primary btn--sm">Yönet</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/footer.php'; ?>
