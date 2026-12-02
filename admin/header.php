<?php
ob_start();
require_once __DIR__ . '/../config/config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: /giris');
    exit;
}

$currentPage          = basename($_SERVER['PHP_SELF']);
$pendingOrdersCount   = (int)$db->query("SELECT COUNT(*) FROM orders WHERE status = 'Beklemede'")->fetchColumn();
$pendingReviewsCount  = (int)$db->query("SELECT COUNT(*) FROM reviews WHERE is_approved = 0")->fetchColumn();
$pendingMessagesCount = (int)$db->query("SELECT COUNT(*) FROM contact_messages WHERE admin_reply IS NULL OR admin_reply = ''")->fetchColumn();
$totalPendingCount    = $pendingOrdersCount + $pendingReviewsCount + $pendingMessagesCount;

$adminDisplayName = (string)($_SESSION['admin_name'] ?? $_SESSION['user_name'] ?? 'Yönetici');
$adminInitial     = mb_strtoupper(mb_substr(trim($adminDisplayName), 0, 1, 'UTF-8'), 'UTF-8') ?: 'Y';
$siteName         = setting('site_name', 'VARENSA');
$cssV             = static fn(string $f): int => (int)@filemtime(__DIR__ . '/../assets/css/' . $f);

// Menü tanımı: [dosyalar, adres, etiket, ikon, ton, rozet id, rozet sayısı]
$navGroups = [
    'Mağaza' => [
        [['index.php'], '/admin/', 'Genel Bakış', '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>', '', null, 0],
        [['orders.php'], '/admin/orders', 'Siparişler', '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/>', '', 'badge-orders', $pendingOrdersCount],
        [['products.php', 'product-form.php'], '/admin/products', 'Parfümler', '<path d="M9 3h6v3H9z"/><path d="M10 6v2l-4 3v9a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-9l-4-3V6"/>', '', null, 0],
        [['categories.php'], '/admin/categories', 'Kategoriler', '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>', '', null, 0],
        [['brands.php'], '/admin/brands', 'Markalar', '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>', '', null, 0],
    ],
    'Müşteri & Pazarlama' => [
        [['customers.php'], '/admin/customers', 'Müşteriler', '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>', 'plum', null, 0],
        [['coupons.php'], '/admin/coupons', 'Kuponlar', '<path d="M21 5H3v5a2 2 0 0 1 0 4v5h18v-5a2 2 0 0 1 0-4V5z"/><line x1="9" y1="5" x2="9" y2="19" stroke-dasharray="2 2"/>', 'plum', null, 0],
        [['campaigns.php'], '/admin/campaigns', 'Özel Kampanyalar', '<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.5 5.5a9 9 0 0 1 0 13"/>', 'plum', null, 0],
        [['reviews.php'], '/admin/reviews', 'Yorumlar', '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>', 'plum', 'badge-reviews', $pendingReviewsCount],
        [['messages.php'], '/admin/messages', 'Mesajlar', '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>', 'plum', 'badge-messages', $pendingMessagesCount],
    ],
    'Sistem' => [
        [['settings.php'], '/admin/settings', 'Site Ayarları', '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>', 'amber', null, 0],
        [['admins.php'], '/admin/admins', 'Yöneticiler', '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>', 'amber', null, 0],
    ],
];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($adminTitle ?? 'Yönetim Paneli') ?> | <?= e($siteName) ?></title>
    <link rel="icon" type="image/svg+xml" href="/assets/images/favicon.svg">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0A0B0D">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;500;600&family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@400;500&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap">
    <link rel="stylesheet" href="/assets/css/core.css?v=<?= $cssV('core.css') ?>">
    <link rel="stylesheet" href="/assets/css/admin.css?v=<?= $cssV('admin.css') ?>">
</head>
<body class="ui-admin">
<a class="skip-link" href="#adminMain">Ana içeriğe geç</a>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<div class="admin-shell">
    <aside class="sidebar" id="adminSidebar" aria-label="Yönetim menüsü">
        <div class="sidebar__head">
            <a href="/admin/" class="sidebar__logo">
                <span class="sidebar__logo-title"><?= e($siteName) ?></span>
                <span class="sidebar__logo-sub">YÖNETİM PANELİ</span>
            </a>
            <button type="button" class="icon-btn sidebar__close" id="adminSidebarClose" aria-label="Menüyü kapat">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"/><line x1="18" y1="6" x2="6" y2="18"/></svg>
            </button>
        </div>

        <nav class="sidebar__nav">
            <?php foreach ($navGroups as $groupLabel => $items): ?>
                <div class="nav-group"><?= e($groupLabel) ?></div>
                <?php foreach ($items as [$files, $href, $label, $icon, $tone, $badgeId, $badgeCount]): ?>
                    <a href="<?= e($href) ?>" class="nav-item<?= $tone !== '' ? ' nav-item--' . $tone : '' ?><?= in_array($currentPage, $files, true) ? ' active' : '' ?>"<?= in_array($currentPage, $files, true) ? ' aria-current="page"' : '' ?>>
                        <span class="nav-item__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icon ?></svg></span>
                        <span class="nav-item__label"><?= e($label) ?></span>
                        <?php if ($badgeId !== null): ?>
                            <span class="count-badge" id="<?= e($badgeId) ?>"<?= $badgeCount > 0 ? '' : ' hidden' ?>><?= (int)$badgeCount ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar__foot">
            <a href="/" target="_blank" rel="noopener" class="nav-item">
                <span class="nav-item__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg></span>
                <span class="nav-item__label">Siteyi Görüntüle</span>
            </a>
            <a href="/cikis" class="nav-item">
                <span class="nav-item__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg></span>
                <span class="nav-item__label">Çıkış Yap</span>
            </a>
        </div>
    </aside>

    <div class="admin-workspace">
        <header class="admin-topbar">
            <div class="topbar-left">
                <button type="button" class="icon-btn topbar-menu-btn" id="adminMenuToggle" aria-label="Menüyü aç" aria-controls="adminSidebar">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="7" x2="20" y2="7"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="17" x2="14" y2="17"/></svg>
                </button>
                <div class="topbar-crumb">
                    <span><?= e($siteName) ?></span>
                    <span aria-hidden="true">/</span>
                    <strong><?= e($adminTitle ?? 'Genel Bakış') ?></strong>
                </div>
            </div>

            <div class="topbar-right">
                <a href="/admin/orders" class="icon-btn" aria-label="Bekleyen bildirimler" title="Bekleyen bildirimler">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                    <span class="count-badge icon-btn__count" id="badge-total"<?= $totalPendingCount > 0 ? '' : ' hidden' ?>><?= $totalPendingCount ?></span>
                </a>

                <div class="topbar-user">
                    <span class="avatar"><?= e($adminInitial) ?></span>
                    <span><?= e($adminDisplayName) ?></span>
                </div>
            </div>
        </header>

        <main class="admin-main" id="adminMain">
