<?php
$adminTitle = 'Genel Bakış';
require_once __DIR__ . '/header.php';

$trMonths = [1 => 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];

// Ciro iki şekilde izlenir: net ürün cirosu (kargo hariç) ve kargo dahil toplam tahsilat.
$notCancelled = "LOWER(COALESCE(status, '')) NOT LIKE '%iptal%'";

$dailyStmt = $db->query("
    SELECT DATE(created_at) AS d,
           COALESCE(SUM(total_amount - shipping_amount), 0) AS net,
           COALESCE(SUM(total_amount), 0) AS gross,
           COUNT(*) AS order_cnt
    FROM orders
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
      AND $notCancelled
    GROUP BY DATE(created_at)
");
$dailyMap = [];
foreach ($dailyStmt->fetchAll() as $row) {
    $dailyMap[$row['d']] = [
        'net'   => (float)$row['net'],
        'gross' => (float)$row['gross'],
        'cnt'   => (int)$row['order_cnt'],
    ];
}

$buildDaysRange = function (int $days) use ($dailyMap, $trMonths): array {
    $labels = $nets = $grosses = $counts = [];
    $totalNet = $totalGross = 0.0;
    $totalCnt = 0;

    for ($i = $days - 1; $i >= 0; $i--) {
        $ts  = strtotime("-{$i} days");
        $key = date('Y-m-d', $ts);
        $net = $dailyMap[$key]['net'] ?? 0.0;
        $gro = $dailyMap[$key]['gross'] ?? 0.0;
        $cnt = $dailyMap[$key]['cnt'] ?? 0;

        $labels[]  = date('j', $ts) . ' ' . $trMonths[(int)date('n', $ts)];
        $nets[]    = round($net, 2);
        $grosses[] = round($gro, 2);
        $counts[]  = $cnt;
        $totalNet   += $net;
        $totalGross += $gro;
        $totalCnt   += $cnt;
    }

    return ['labels' => $labels, 'net' => $nets, 'gross' => $grosses, 'orders' => $counts,
            'totalNet' => round($totalNet, 2), 'totalGross' => round($totalGross, 2), 'totalCnt' => $totalCnt];
};

$monthlyStmt = $db->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym,
           COALESCE(SUM(total_amount - shipping_amount), 0) AS net,
           COALESCE(SUM(total_amount), 0) AS gross,
           COUNT(*) AS order_cnt
    FROM orders
    WHERE created_at >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 11 MONTH), '%Y-%m-01')
      AND $notCancelled
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
");
$monthlyMap = [];
foreach ($monthlyStmt->fetchAll() as $row) {
    $monthlyMap[$row['ym']] = ['net' => (float)$row['net'], 'gross' => (float)$row['gross'], 'cnt' => (int)$row['order_cnt']];
}

$mLabels = $mNets = $mGross = $mCounts = [];
$mTotNet = $mTotGross = 0.0;
$mTotCnt = 0;
for ($i = 11; $i >= 0; $i--) {
    $ts  = strtotime(date('Y-m-01') . " -{$i} months");
    $key = date('Y-m', $ts);
    $net = $monthlyMap[$key]['net'] ?? 0.0;
    $gro = $monthlyMap[$key]['gross'] ?? 0.0;
    $cnt = $monthlyMap[$key]['cnt'] ?? 0;

    $mLabels[] = $trMonths[(int)date('n', $ts)] . ' ' . date('y', $ts);
    $mNets[]   = round($net, 2);
    $mGross[]  = round($gro, 2);
    $mCounts[] = $cnt;
    $mTotNet  += $net;
    $mTotGross += $gro;
    $mTotCnt  += $cnt;
}

$dashChartData = [
    '7d'  => $buildDaysRange(7),
    '30d' => $buildDaysRange(30),
    '12m' => ['labels' => $mLabels, 'net' => $mNets, 'gross' => $mGross, 'orders' => $mCounts,
              'totalNet' => round($mTotNet, 2), 'totalGross' => round($mTotGross, 2), 'totalCnt' => $mTotCnt],
];

// KPI: bugün ve bu ay
$todayRow = $db->query("
    SELECT COALESCE(SUM(total_amount - shipping_amount), 0) AS net, COALESCE(SUM(total_amount), 0) AS gross, COUNT(*) AS cnt
    FROM orders WHERE DATE(created_at) = CURDATE() AND $notCancelled
")->fetch();
$monthRow = $db->query("
    SELECT COALESCE(SUM(total_amount - shipping_amount), 0) AS net, COALESCE(SUM(total_amount), 0) AS gross, COUNT(*) AS cnt
    FROM orders WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND $notCancelled
")->fetch();

$lowStockLimit = 5;
$lowStockStmt  = $db->prepare("
    SELECT p.id, p.name, p.volume, p.stock, b.name AS brand_name
    FROM products p
    LEFT JOIN brands b ON b.id = p.brand_id
    WHERE p.stock <= ?
    ORDER BY p.stock ASC, p.name ASC
    LIMIT 8
");
$lowStockStmt->execute([$lowStockLimit]);
$dashLowStock = $lowStockStmt->fetchAll();
$lowStockTotal = (int)$db->query("SELECT COUNT(*) FROM products WHERE stock <= $lowStockLimit")->fetchColumn();

$totalProducts = (int)$db->query("SELECT COUNT(*) FROM products")->fetchColumn();
$totalBrands   = (int)$db->query("SELECT COUNT(*) FROM brands")->fetchColumn();
$totalOrders   = (int)$db->query("SELECT COUNT(*) FROM orders")->fetchColumn();

$statusCounts = $db->query("SELECT status, COUNT(*) AS c FROM orders GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$statusMeta = [
    'Beklemede'       => 'status-pending',
    'Hazırlanıyor'    => 'status-preparing',
    'Kargoya Verildi' => 'status-shipped',
    'Teslim Edildi'   => 'status-delivered',
    'İptal Edildi'    => 'status-cancelled',
];

$recentOrders = $db->query("SELECT * FROM orders ORDER BY id DESC LIMIT 6")->fetchAll();

$icon = static fn(string $p): string => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
?>

<div class="page-head">
    <div>
        <h1>Hoş geldin, <?= e($_SESSION['admin_name'] ?? 'Yönetici') ?></h1>
        <p class="page-head__sub"><?= $totalOrders ?> sipariş · <?= $totalProducts ?> parfüm · <?= $totalBrands ?> marka</p>
    </div>
    <a href="/admin/product-form" class="btn btn--primary">+ Yeni Parfüm Ekle</a>
</div>

<div class="kpi-grid">
    <div class="stat stat--emerald">
        <div class="stat-top"><span class="stat__label">Bugünkü net ciro</span><span class="stat__icon"><?= $icon('<polyline points="3 17 9 11 13 15 21 7"/><polyline points="15 7 21 7 21 13"/>') ?></span></div>
        <span class="stat__value"><?= e(money_try($todayRow['net'])) ?></span>
        <span class="stat__sub">Kargo dahil toplam tahsilat: <strong><?= e(money_try($todayRow['gross'])) ?></strong> · <?= (int)$todayRow['cnt'] ?> sipariş</span>
    </div>

    <div class="stat stat--midnight">
        <div class="stat-top"><span class="stat__label">Bu ayki net ciro</span><span class="stat__icon"><?= $icon('<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>') ?></span></div>
        <span class="stat__value"><?= e(money_try($monthRow['net'])) ?></span>
        <span class="stat__sub">Kargo dahil toplam tahsilat: <strong><?= e(money_try($monthRow['gross'])) ?></strong> · <?= (int)$monthRow['cnt'] ?> sipariş</span>
    </div>

    <a href="/admin/orders?durum=Beklemede" class="stat stat--amber">
        <div class="stat-top"><span class="stat__label">Bekleyen sipariş</span><span class="stat__icon"><?= $icon('<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/>') ?></span></div>
        <span class="stat__value"><?= $pendingOrdersCount ?></span>
        <span class="stat__sub">Hazırlanmayı bekleyen siparişler</span>
    </a>

    <a href="/admin/messages?filter=pending" class="stat stat--plum">
        <div class="stat-top"><span class="stat__label">Yanıt bekleyen mesaj</span><span class="stat__icon"><?= $icon('<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>') ?></span></div>
        <span class="stat__value"><?= $pendingMessagesCount ?></span>
        <span class="stat__sub"><?= $pendingReviewsCount ?> yorum da onay bekliyor</span>
    </a>

    <a href="/admin/products?stok=az" class="stat stat--bordo">
        <div class="stat-top"><span class="stat__label">Kritik stok</span><span class="stat__icon"><?= $icon('<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>') ?></span></div>
        <span class="stat__value"><?= $lowStockTotal ?></span>
        <span class="stat__sub"><?= $lowStockLimit ?> adet ve altındaki parfümler</span>
    </a>
</div>

<div class="dash-grid">
    <section class="panel">
        <div class="panel__head">
            <div>
                <h2 class="panel__title">Gelir analizi</h2>
                <div class="dash-meta">
                    <strong id="chartPeriodRevenue">0,00 ₺</strong>
                    <span>net ürün cirosu</span>
                    <span aria-hidden="true">&bull;</span>
                    <span id="chartPeriodOrders">0 sipariş</span>
                </div>
                <div class="dash-meta">Kargo dahil toplam tahsilat: <span id="chartPeriodGross">0,00 ₺</span></div>
            </div>
            <div class="segmented" id="chartRangeTabs" role="group" aria-label="Dönem">
                <button type="button" class="range-tab active" data-range="7d">7 Gün</button>
                <button type="button" class="range-tab" data-range="30d">30 Gün</button>
                <button type="button" class="range-tab" data-range="12m">12 Ay</button>
            </div>
        </div>
        <div class="dash-chart">
            <canvas id="varensaRevenueChart" aria-label="Net ciro grafiği" role="img"></canvas>
        </div>
    </section>

    <div class="stack" style="--stack-gap: var(--sp-5)">
        <section class="panel">
            <div class="panel__head">
                <h2 class="panel__title">Sipariş durumları</h2>
                <span class="panel__hint"><?= $totalOrders ?> sipariş</span>
            </div>
            <?php if ($totalOrders > 0): ?>
                <div class="status-bar" role="img" aria-label="Sipariş durum dağılımı">
                    <?php foreach ($statusMeta as $st => $cls): $n = (int)($statusCounts[$st] ?? 0); if ($n <= 0) continue; ?>
                        <span class="<?= $cls ?>" style="flex: <?= $n ?>"></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <ul class="status-list">
                <?php foreach ($statusMeta as $st => $cls): ?>
                    <li>
                        <a href="/admin/orders?durum=<?= urlencode($st) ?>" class="status-item">
                            <span class="badge badge--dot <?= $cls ?>"><?= e($st) ?></span>
                            <b><?= (int)($statusCounts[$st] ?? 0) ?></b>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="panel">
            <div class="panel__head">
                <h2 class="panel__title">Stok uyarıları</h2>
                <?php if (!empty($dashLowStock)): ?><span class="count-badge"><?= count($dashLowStock) ?></span><?php endif; ?>
            </div>

            <?php if (empty($dashLowStock)): ?>
                <div class="alert alert--success" style="margin-bottom: 0">Tüm parfümlerin stoğu yeterli seviyede.</div>
            <?php else: ?>
                <ul class="stock-list">
                    <?php foreach ($dashLowStock as $lp): $isZero = ((int)$lp['stock'] <= 0); ?>
                        <li class="stock-item">
                            <span class="stock-item__info">
                                <span class="cell-eyebrow" lang="en"><?= e($lp['brand_name'] ?? 'VARENSA') ?></span>
                                <strong><?= e($lp['name']) ?></strong>
                            </span>
                            <span class="cluster">
                                <span class="badge badge--dot <?= $isZero ? 'badge--danger' : 'badge--warning' ?>"><?= $isZero ? 'Tükendi' : 'Son ' . (int)$lp['stock'] ?></span>
                                <a href="/admin/product-form?id=<?= (int)$lp['id'] ?>" class="btn btn--outline btn--sm">Düzenle</a>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</div>

<section class="panel panel--flush">
    <div class="panel__head" style="padding: var(--sp-5) var(--sp-5) 0">
        <h2 class="panel__title">Son siparişler</h2>
        <a href="/admin/orders" class="link-arrow">Tümünü gör</a>
    </div>

    <?php if (empty($recentOrders)): ?>
        <p class="empty-note">Henüz hiç sipariş oluşturulmamış.</p>
    <?php else: ?>
        <div class="table-wrap table-responsive" style="border: 0; border-radius: 0; background: none">
            <table class="table table--stack">
                <thead>
                    <tr><th>Sipariş No</th><th>Müşteri</th><th class="num">Tutar</th><th>Durum</th><th>Tarih</th><th class="actions">İşlem</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recentOrders as $ro): ?>
                        <tr>
                            <td data-label="Sipariş No"><strong><?= e($ro['order_code']) ?></strong></td>
                            <td data-label="Müşteri"><?= e($ro['customer_name']) ?></td>
                            <td data-label="Tutar" class="num"><strong><?= e(money_try($ro['total_amount'])) ?></strong></td>
                            <td data-label="Durum"><span class="badge badge--dot <?= e($statusMeta[$ro['status']] ?? 'status-pending') ?>"><?= e($ro['status']) ?></span></td>
                            <td data-label="Tarih"><?= date('d.m.Y H:i', strtotime($ro['created_at'])) ?></td>
                            <td class="actions"><a href="/admin/orders?detay=<?= (int)$ro['id'] ?>" class="btn btn--outline btn--sm">Yönet</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
(function () {
    const chartData = <?= json_encode($dashChartData, JSON_UNESCAPED_UNICODE) ?>;
    const canvas    = document.getElementById('varensaRevenueChart');
    const revEl     = document.getElementById('chartPeriodRevenue');
    const grossEl   = document.getElementById('chartPeriodGross');
    const ordEl     = document.getElementById('chartPeriodOrders');
    if (!canvas || typeof Chart === 'undefined') return;

    const ctx = canvas.getContext('2d');
    const fmtTL = (val) => new Intl.NumberFormat('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(val) + ' ₺';

    const gradient = ctx.createLinearGradient(0, 0, 0, 300);
    gradient.addColorStop(0, 'rgba(200, 169, 106, 0.32)');
    gradient.addColorStop(1, 'rgba(200, 169, 106, 0)');

    let currentRange = '7d';

    const chart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: chartData['7d'].labels,
            datasets: [{
                label: 'Net ciro',
                data: chartData['7d'].net,
                borderColor: '#C8A96A',
                borderWidth: 2.5,
                backgroundColor: gradient,
                fill: true,
                tension: 0.35,
                pointBackgroundColor: '#C8A96A',
                pointBorderColor: '#111317',
                pointBorderWidth: 2,
                pointRadius: 3.5,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#171A20',
                    borderColor: 'rgba(246, 241, 233, 0.18)',
                    borderWidth: 1,
                    titleColor: '#F6F1E9',
                    bodyColor: '#DDD5C9',
                    padding: 12,
                    displayColors: false,
                    callbacks: {
                        label: (c) => {
                            const i = c.dataIndex;
                            return [
                                'Net ciro: ' + fmtTL(c.parsed.y),
                                'Kargo dahil: ' + fmtTL(chartData[currentRange].gross[i] || 0),
                                'Sipariş: ' + (chartData[currentRange].orders[i] || 0) + ' adet'
                            ];
                        }
                    }
                }
            },
            scales: {
                x: { grid: { color: 'rgba(246, 241, 233, 0.06)' }, ticks: { color: '#968D82', font: { size: 12 }, maxRotation: 0, autoSkipPadding: 14 } },
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(246, 241, 233, 0.08)' },
                    ticks: { color: '#968D82', font: { size: 12 }, callback: (v) => v >= 1000 ? (v / 1000).toLocaleString('tr-TR') + ' bin ₺' : v + ' ₺' }
                }
            }
        }
    });

    function switchRange(key) {
        const d = chartData[key];
        if (!d) return;
        currentRange = key;
        chart.data.labels = d.labels;
        chart.data.datasets[0].data = d.net;
        chart.update();
        revEl.textContent = fmtTL(d.totalNet);
        grossEl.textContent = fmtTL(d.totalGross);
        ordEl.textContent = d.totalCnt + ' sipariş';
    }

    document.querySelectorAll('#chartRangeTabs .range-tab').forEach(btn => {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#chartRangeTabs .range-tab').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            switchRange(this.getAttribute('data-range'));
        });
    });

    switchRange('7d');
})();
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
