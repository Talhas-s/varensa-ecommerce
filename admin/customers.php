<?php
$adminTitle = 'Müşteriler';
require_once __DIR__ . '/header.php';

$msg = $_GET['msg'] ?? '';
$search = trim($_GET['q'] ?? '');

// Müşteri Silme (Sadece 'user' rolündekiler silinebilir)
if (isset($_GET['sil'])) {
    csrf_require_get();
    $delId = (int)$_GET['sil'];
    if ($delId > 0) {
        $del = $db->prepare("DELETE FROM users WHERE id = ? AND role = 'user'");
        $del->execute([$delId]);
        header('Location: /admin/customers?msg=' . urlencode('Müşteri hesabı silindi.'));
        exit;
    }
}

$sql = "
    SELECT u.id, u.full_name, u.email, u.role, u.created_at,
           COUNT(o.id) AS order_count,
           COALESCE(SUM(CASE WHEN o.status != 'İptal Edildi' THEN o.total_amount ELSE 0 END), 0) AS total_spent
    FROM users u
    LEFT JOIN orders o ON o.user_id = u.id
    WHERE u.role = 'user'
";
$params = [];

if ($search !== '') {
    $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

$sql .= " GROUP BY u.id ORDER BY u.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();
?>

<div class="page-head">
    <div>
        <h1>Kayıtlı Müşteriler</h1>
    </div>

    <form method="GET" class="search-form" role="search">
        <input type="search" name="q" class="input" value="<?= e($search) ?>" placeholder="Ad veya e-posta ara..." aria-label="Müşteri ara">
        <button type="submit" class="btn btn--primary">Ara</button>
        <?php if ($search !== ''): ?><a href="/admin/customers" class="btn btn--ghost">Sıfırla</a><?php endif; ?>
    </form>
</div>

<?php if ($msg): ?><div class="alert alert--success" role="status"><?= e($msg) ?></div><?php endif; ?>

<section class="panel panel--flush">
    <?php if (empty($customers)): ?>
        <p class="empty-note"><?= $search !== '' ? 'Aramanızla eşleşen müşteri bulunamadı.' : 'Henüz kayıtlı müşteri bulunmuyor.' ?></p>
    <?php else: ?>
        <div class="table-wrap table-responsive" style="border: 0; border-radius: 0; background: none">
            <table class="table table--stack">
                <thead>
                    <tr><th>ID</th><th>Ad Soyad</th><th>E-Posta</th><th>Sipariş</th><th class="num">Toplam harcama</th><th>Kayıt tarihi</th><th class="actions">İşlem</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($customers as $c): ?>
                        <tr>
                            <td data-label="ID">#<?= (int)$c['id'] ?></td>
                            <td data-label="Ad Soyad"><strong><?= e($c['full_name']) ?></strong></td>
                            <td data-label="E-Posta"><?= e($c['email']) ?></td>
                            <td data-label="Sipariş"><span class="badge <?= (int)$c['order_count'] > 0 ? 'badge--plum' : '' ?>"><?= (int)$c['order_count'] ?> sipariş</span></td>
                            <td data-label="Toplam harcama" class="num"><strong><?= e(money_try($c['total_spent'])) ?></strong></td>
                            <td data-label="Kayıt tarihi"><?= date('d.m.Y H:i', strtotime($c['created_at'])) ?></td>
                            <td class="actions">
                                <a href="/admin/customers?sil=<?= (int)$c['id'] ?>&<?= csrf_query() ?>" class="btn btn--danger btn--sm" onclick="return confirm('Bu müşteri hesabını silmek istediğinize emin misiniz?');">Sil</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/footer.php'; ?>
