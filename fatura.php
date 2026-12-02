<?php
require_once __DIR__ . '/config/config.php';

$isAdmin = isset($_SESSION['admin_id']);
$userId  = (int)($_SESSION['user_id'] ?? 0);

if (!$isAdmin && $userId <= 0) {
    header('Location: /giris');
    exit;
}

$orderCode = trim($_GET['kod'] ?? '');
if ($orderCode === '') {
    header('Location: /siparislerim');
    exit;
}

if ($isAdmin) {
    $stmt = $db->prepare("SELECT * FROM orders WHERE order_code = ? LIMIT 1");
    $stmt->execute([$orderCode]);
} else {
    $stmt = $db->prepare("SELECT * FROM orders WHERE order_code = ? AND user_id = ? LIMIT 1");
    $stmt->execute([$orderCode, $userId]);
}
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    echo 'Sipariş bulunamadı veya bu faturayı görüntüleme yetkiniz yok.';
    exit;
}

// Sipariş kalemlerini çek
$itemStmt = $db->prepare("
    SELECT oi.*,
           COALESCE(oi.product_name, p.name) AS item_name,
           COALESCE(oi.volume, p.volume) AS item_volume,
           COALESCE(oi.brand_name, b.name) AS item_brand
    FROM order_items oi
    LEFT JOIN products p ON p.id = oi.product_id
    LEFT JOIN brands b ON b.id = p.brand_id
    WHERE oi.order_id = ?
");
$itemStmt->execute([(int)$order['id']]);
$items = $itemStmt->fetchAll();

// Ara toplam ve indirim hesapla
$calcSubtotal = 0.0;
foreach ($items as $it) {
    $line = isset($it['line_total'])
        ? (float)$it['line_total']
        : ((float)($it['price'] ?? $it['unit_price'] ?? 0) * (int)($it['quantity'] ?? 1));
    $calcSubtotal += $line;
}

$totalAmount    = (float)($order['total_amount'] ?? $calcSubtotal);
$discountAmount = (float)($order['discount_amount'] ?? max(0, $calcSubtotal - $totalAmount));
$customerName   = $order['customer_name'] ?? $order['full_name'] ?? ($_SESSION['user_name'] ?? 'Değerli Müşterimiz');
$customerPhone  = $order['phone'] ?? $order['customer_phone'] ?? '';
$customerEmail  = $order['email'] ?? $order['customer_email'] ?? '';
$addressLine    = trim(($order['address'] ?? '') . ' ' . ($order['district'] ?? '') . ' / ' . ($order['city'] ?? ''), ' /');
$siteName       = function_exists('setting') ? setting('site_name', 'VARENSA') : 'VARENSA';
$sitePhone      = function_exists('setting') ? setting('phone', '+90 500 000 00 00') : '+90 500 000 00 00';
$siteEmail      = function_exists('setting') ? setting('email', 'info@varensa.com') : 'info@varensa.com';
$orderDate      = !empty($order['created_at']) ? date('d.m.Y H:i', strtotime($order['created_at'])) : date('d.m.Y H:i');
?>
<?php
// Kargo ve indirim satırları: kalem tutarları kupon sonrası kaydedildiği için liste ara toplamı indirimle geri toplanır
$shippingAmount = (float)($order['shipping_amount'] ?? 0);
$listSubtotal   = $calcSubtotal + max(0, $discountAmount);
$statusClass    = match ((string)($order['status'] ?? '')) {
    'Hazırlanıyor'    => 'status-preparing',
    'Kargoya Verildi' => 'status-shipped',
    'Teslim Edildi'   => 'status-delivered',
    'İptal Edildi'    => 'status-cancelled',
    default           => 'status-pending',
};
$cssV = static fn(string $f): int => (int)@filemtime(__DIR__ . '/assets/css/' . $f);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sipariş Fişi #<?= e($order['order_code']) ?> | <?= e($siteName) ?></title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/svg+xml" href="/assets/images/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;500;600&family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@400;500&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap">
    <link rel="stylesheet" href="/assets/css/core.css?v=<?= $cssV('core.css') ?>">
    <link rel="stylesheet" href="/assets/css/invoice.css?v=<?= $cssV('invoice.css') ?>">
</head>
<body class="invoice-body">
    <div class="invoice-actions">
        <a href="/siparislerim" class="btn btn--outline">&larr; Siparişlerime Dön</a>
        <div class="cluster">
            <button type="button" class="btn btn--outline" onclick="window.print()">Yazdır</button>
            <button type="button" class="btn btn--primary" id="downloadPdfBtn">PDF İndir</button>
        </div>
    </div>

    <div class="invoice-paper theme-paper" id="invoicePaper">
        <div class="inv-head">
            <div>
                <div class="inv-brand"><?= e($siteName) ?></div>
                <div class="inv-brand-sub">Seçkin Designer &amp; Niş Parfüm Koleksiyonları</div>
                <div class="inv-brand-sub"><?= e($sitePhone) ?> &bull; <?= e($siteEmail) ?></div>
            </div>
            <div class="inv-meta">
                <div class="inv-title">Sipariş bilgi fişi</div>
                <div>Sipariş No: <strong>#<?= e($order['order_code']) ?></strong></div>
                <div>Tarih: <strong><?= e($orderDate) ?></strong></div>
                <?php if (!empty($order['tracking_code'])): ?>
                    <div>Kargo Takip: <strong><?= e($order['tracking_code']) ?></strong></div>
                <?php endif; ?>
                <span class="badge badge--dot <?= $statusClass ?>"><?= e($order['status'] ?? 'Beklemede') ?></span>
            </div>
        </div>

        <div class="inv-info-grid">
            <div class="inv-box">
                <h2>Alıcı bilgileri</h2>
                <p><strong><?= e($customerName) ?></strong></p>
                <?php if ($customerPhone !== ''): ?><p><?= e($customerPhone) ?></p><?php endif; ?>
                <?php if ($customerEmail !== ''): ?><p><?= e($customerEmail) ?></p><?php endif; ?>
            </div>
            <div class="inv-box">
                <h2>Teslimat adresi</h2>
                <p><?= e($addressLine !== '' ? $addressLine : 'Belirtilmedi') ?></p>
            </div>
        </div>

        <table class="inv-table">
            <thead>
                <tr>
                    <th>Ürün</th>
                    <th class="num">Adet</th>
                    <th class="num">Birim Fiyat</th>
                    <th class="num">Tutar</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                    <?php
                        $qty = max(1, (int)($it['quantity'] ?? 1));
                        $lineTotal = isset($it['line_total'])
                            ? (float)$it['line_total']
                            : ((float)($it['price'] ?? $it['unit_price'] ?? 0) * $qty);
                        $unitPrice = $lineTotal / $qty;
                    ?>
                    <tr>
                        <td>
                            <span class="inv-item-brand" lang="en"><?= e($it['item_brand'] ?? 'VARENSA') ?></span>
                            <strong><?= e($it['item_name'] ?? 'Parfüm') ?></strong>
                            <?php if (!empty($it['item_volume'])): ?>
                                <span class="badge"><?= e($it['item_volume']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="num" data-label="Adet"><?= $qty ?></td>
                        <td class="num" data-label="Birim"><?= e(money_try($unitPrice)) ?></td>
                        <td class="num" data-label="Tutar"><strong><?= e(money_try($lineTotal)) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="inv-totals">
            <div class="inv-total-row">
                <span>Ara Toplam</span>
                <span><?= e(money_try($listSubtotal)) ?></span>
            </div>
            <?php if ($discountAmount > 0.01): ?>
                <div class="inv-total-row discount">
                    <span>İndirim<?= !empty($order['coupon_code']) ? ' (' . e($order['coupon_code']) . ')' : '' ?></span>
                    <span>-<?= e(money_try($discountAmount)) ?></span>
                </div>
            <?php endif; ?>
            <div class="inv-total-row">
                <span>Kargo</span>
                <span><?= $shippingAmount > 0 ? e(money_try($shippingAmount)) : 'Ücretsiz' ?></span>
            </div>
            <div class="inv-total-row grand">
                <span>Genel Toplam</span>
                <span><?= e(money_try($totalAmount)) ?></span>
            </div>
        </div>

        <div class="inv-footer">
            <span><?= e($siteName) ?>'yı tercih ettiğiniz için teşekkür ederiz.</span>
            <span>Bu belge elektronik ortamda oluşturulmuştur.</span>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
    document.getElementById('downloadPdfBtn').addEventListener('click', function () {
        const btn = this;
        const paper = document.getElementById('invoicePaper');
        const originalText = btn.textContent;

        btn.disabled = true;
        btn.textContent = 'PDF Hazırlanıyor...';

        paper.classList.add('pdf-export-mode');

        const opt = {
            margin:       [10, 10, 10, 10],
            filename:     'VARENSA-Fatura-<?= e($order['order_code']) ?>.pdf',
            image:        { type: 'jpeg', quality: 0.98 },
            html2canvas:  { scale: 2, useCORS: true, backgroundColor: '#ffffff' },
            jsPDF:        { unit: 'mm', format: 'a4', orientation: 'portrait' }
        };

        html2pdf().set(opt).from(paper).save().then(() => {
            paper.classList.remove('pdf-export-mode');
            btn.disabled = false;
            btn.textContent = originalText;
        }).catch(() => {
            paper.classList.remove('pdf-export-mode');
            btn.disabled = false;
            btn.textContent = originalText;
            window.print();
        });
    });
    </script>
</body>
</html>
