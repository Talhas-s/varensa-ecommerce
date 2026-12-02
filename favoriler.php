<?php
require_once __DIR__ . '/config/config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: /giris');
    exit;
}

$userId = (int)$_SESSION['user_id'];

$stmt = $db->prepare("
    SELECT p.*, b.name AS brand_name, c.name AS category_name
    FROM favorites f
    INNER JOIN products p ON p.id = f.product_id
    INNER JOIN brands b ON b.id = p.brand_id
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE f.user_id = ?
    ORDER BY f.id DESC
");
$stmt->execute([$userId]);
$favorites = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/product-card.php';
?>

<section class="page-hero theme-bordo">
    <div class="container">
        <span class="eyebrow eyebrow--line">Hesabım</span>
        <h1 class="t-title">Favorilerim</h1>
    </div>
</section>

<section class="section section--tight">
    <div class="container">
        <?php if (empty($favorites)): ?>
            <div class="empty">
                <svg class="empty__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"/></svg>
                <span class="empty__title">Henüz favorinize eklediğiniz bir parfüm yok</span>
                <p>Kalbe dokunarak beğendiğiniz kokuları buraya ekleyebilirsiniz.</p>
                <a href="/koleksiyon" class="btn btn--primary">Koleksiyonu Keşfet</a>
            </div>
        <?php else: ?>
            <div class="pgrid" data-fav-list>
                <?php foreach ($favorites as $p): ?>
                    <?= render_product_card($db, $p, '/favoriler') ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
