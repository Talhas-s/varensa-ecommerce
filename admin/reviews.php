<?php
$adminTitle = 'Ürün Yorumları';
require_once __DIR__ . '/header.php';

$msg = $_GET['msg'] ?? '';

// Onayla / Onayı Kaldır
if (isset($_GET['onay'])) {
    csrf_require_get();
    $id = (int)$_GET['onay'];
    if ($id > 0) {
        $db->prepare("UPDATE reviews SET is_approved = IF(is_approved = 1, 0, 1) WHERE id = ?")->execute([$id]);
        header('Location: /admin/reviews?msg=' . urlencode('Yorum durumu güncellendi.'));
        exit;
    }
}

// Sil
if (isset($_GET['sil'])) {
    csrf_require_get();
    $id = (int)$_GET['sil'];
    if ($id > 0) {
        $db->prepare("DELETE FROM reviews WHERE id = ?")->execute([$id]);
        header('Location: /admin/reviews?msg=' . urlencode('Yorum silindi.'));
        exit;
    }
}

$reviews = $db->query("
    SELECT r.*, p.name AS product_name, p.slug AS product_slug
    FROM reviews r
    INNER JOIN products p ON r.product_id = p.id
    ORDER BY r.is_approved ASC, r.created_at DESC
")->fetchAll();
?>

<div class="page-head">
    <div>
        <h1>Ürün Yorumları</h1>
        <p class="page-head__sub"><?= count($reviews) ?> yorum &middot; <?= $pendingReviewsCount ?> onay bekliyor</p>
    </div>
</div>

<?php if ($msg): ?><div class="alert alert--success" role="status"><?= e($msg) ?></div><?php endif; ?>

<section class="panel panel--flush">
    <?php if (empty($reviews)): ?>
        <p class="empty-note">Henüz hiç ürün yorumu yapılmamış.</p>
    <?php else: ?>
        <div class="table-wrap table-responsive" style="border: 0; border-radius: 0; background: none">
            <table class="table table--stack">
                <thead>
                    <tr><th>Ürün</th><th>Müşteri</th><th>Puan</th><th>Yorum</th><th>Tarih</th><th>Durum</th><th class="actions">İşlem</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($reviews as $r): ?>
                        <tr>
                            <td data-label="Ürün"><a href="/urun/<?= e($r['product_slug']) ?>" target="_blank" rel="noopener" class="link"><?= e($r['product_name']) ?></a></td>
                            <td data-label="Müşteri"><?= e($r['user_name']) ?></td>
                            <td data-label="Puan"><span class="rating" aria-label="<?= (int)$r['rating'] ?> / 5"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></span></td>
                            <td data-label="Yorum"><div class="clamp-text"><?= nl2br(e($r['comment'])) ?></div></td>
                            <td data-label="Tarih"><?= date('d.m.Y H:i', strtotime($r['created_at'])) ?></td>
                            <td data-label="Durum">
                                <?php if ((int)$r['is_approved'] === 1): ?>
                                    <span class="badge badge--dot badge--success">Yayında</span>
                                <?php else: ?>
                                    <span class="badge badge--dot badge--warning">Onay bekliyor</span>
                                <?php endif; ?>
                            </td>
                            <td class="actions">
                                <span class="row-actions">
                                    <a href="/admin/reviews?onay=<?= (int)$r['id'] ?>&<?= csrf_query() ?>" class="btn btn--outline btn--sm"><?= (int)$r['is_approved'] === 1 ? 'Gizle' : 'Onayla' ?></a>
                                    <a href="/admin/reviews?sil=<?= (int)$r['id'] ?>&<?= csrf_query() ?>" class="btn btn--danger btn--sm" onclick="return confirm('Bu yorumu silmek istediğinize emin misiniz?');">Sil</a>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/footer.php'; ?>
