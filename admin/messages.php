<?php
$adminTitle = 'İletişim Mesajları';
require_once __DIR__ . '/header.php';

$msg    = $_GET['msg'] ?? '';
$err    = $_GET['err'] ?? '';
$filter = $_GET['filter'] ?? 'all';
$search = trim($_GET['q'] ?? '');

if (!in_array($filter, ['all', 'pending', 'replied'], true)) {
    $filter = 'all';
}

// URL parametrelerini koruma yardımcısı
$buildUrl = function (array $overrides = []) use ($filter, $search) {
    $params = array_merge([
        'filter' => $filter,
        'q'      => $search,
    ], $overrides);
    $params = array_filter($params, fn($v) => $v !== '' && $v !== null);
    return '/admin/messages' . (!empty($params) ? '?' . http_build_query($params) : '');
};

// Yanıt Gönder / Güncelle (POST - PRG)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reply_id'])) {
    $replyId   = (int)$_POST['reply_id'];
    $replyText = trim($_POST['admin_reply'] ?? '');
    $postFilt  = $_POST['filter'] ?? 'all';
    $postQ     = trim($_POST['q'] ?? '');

    if ($replyId > 0 && mb_strlen($replyText) >= 2) {
        $stmt = $db->prepare("
            UPDATE contact_messages
            SET admin_reply = ?, replied_at = NOW(), is_read = 1
            WHERE id = ?
        ");
        $stmt->execute([$replyText, $replyId]);
        header('Location: ' . $buildUrl(['id' => $replyId, 'filter' => $postFilt, 'q' => $postQ, 'msg' => 'Yanıtınız müşteriye iletildi.']));
        exit;
    } else {
        header('Location: ' . $buildUrl(['id' => $replyId, 'filter' => $postFilt, 'q' => $postQ, 'err' => 'Yanıt metni boş olamaz.']));
        exit;
    }
}

// Mesaj Sil
if (isset($_GET['sil'])) {
    csrf_require_get();
    $delId = (int)$_GET['sil'];
    if ($delId > 0) {
        $db->prepare("DELETE FROM contact_messages WHERE id = ?")->execute([$delId]);
        header('Location: ' . $buildUrl(['id' => null, 'msg' => 'Talep silindi.']));
        exit;
    }
}

// Sekme Sayaçları
$counts = $db->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN admin_reply IS NULL OR admin_reply = '' THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN admin_reply IS NOT NULL AND admin_reply != '' THEN 1 ELSE 0 END) AS replied
    FROM contact_messages
")->fetch();

// Filtreli ve Aramalı Liste
$where  = [];
$params = [];

if ($filter === 'pending') {
    $where[] = "(admin_reply IS NULL OR admin_reply = '')";
} elseif ($filter === 'replied') {
    $where[] = "(admin_reply IS NOT NULL AND admin_reply != '')";
}

if ($search !== '') {
    $where[]  = "(name LIKE ? OR email LIKE ? OR subject LIKE ? OR message LIKE ?)";
    $like     = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql = "SELECT * FROM contact_messages";
if (!empty($where)) {
    $sql .= " WHERE " . implode(' AND ', $where);
}
$sql .= " ORDER BY (admin_reply IS NOT NULL AND admin_reply != '') ASC, is_read ASC, created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$messages = $stmt->fetchAll();

// Seçili Mesajı Belirle (Seçilmediyse ilk mesajı otomatik aç)
$selectedId  = (int)($_GET['id'] ?? $_GET['yanitla'] ?? 0);
$selectedMsg = null;

if ($selectedId > 0) {
    foreach ($messages as $m) {
        if ((int)$m['id'] === $selectedId) {
            $selectedMsg = $m;
            break;
        }
    }
}
if (!$selectedMsg && !empty($messages)) {
    $selectedMsg = $messages[0];
    $selectedId  = (int)$selectedMsg['id'];
}

// Seçili mesaj okunmamışsa okundu olarak işaretle
if ($selectedMsg && (int)$selectedMsg['is_read'] === 0) {
    $db->prepare("UPDATE contact_messages SET is_read = 1 WHERE id = ?")->execute([$selectedId]);
    $selectedMsg['is_read'] = 1;
    foreach ($messages as &$m) {
        if ((int)$m['id'] === $selectedId) {
            $m['is_read'] = 1;
            break;
        }
    }
    unset($m);
}
?>

<div class="page-head">
    <div>
        <h1>Destek &amp; Mesajlar</h1>
        <p class="page-head__sub"><?= (int)$counts['pending'] ?> mesaj yanıt bekliyor</p>
    </div>
</div>

<?php if ($msg): ?><div class="alert alert--success" role="status"><?= e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert--danger" role="alert"><?= e($err) ?></div><?php endif; ?>

<div class="filter-bar">
    <nav class="filter-tabs" aria-label="Mesaj filtresi">
        <a href="<?= e($buildUrl(['filter' => 'all', 'id' => null])) ?>" class="chip<?= $filter === 'all' ? ' is-active' : '' ?>">Tümü <span class="chip__count"><?= (int)$counts['total'] ?></span></a>
        <a href="<?= e($buildUrl(['filter' => 'pending', 'id' => null])) ?>" class="chip<?= $filter === 'pending' ? ' is-active' : '' ?>">Yanıt bekleyen <span class="chip__count"><?= (int)$counts['pending'] ?></span></a>
        <a href="<?= e($buildUrl(['filter' => 'replied', 'id' => null])) ?>" class="chip<?= $filter === 'replied' ? ' is-active' : '' ?>">Yanıtlanan <span class="chip__count"><?= (int)$counts['replied'] ?></span></a>
    </nav>

    <form method="GET" action="/admin/messages" class="search-form" role="search">
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
        <input type="search" name="q" class="input" value="<?= e($search) ?>" placeholder="Müşteri, konu veya mesaj ara..." aria-label="Mesaj ara">
        <button type="submit" class="btn btn--primary">Ara</button>
        <?php if ($search !== ''): ?><a href="<?= e($buildUrl(['q' => '', 'id' => null])) ?>" class="btn btn--ghost">Temizle</a><?php endif; ?>
    </form>
</div>

<?php if (empty($messages)): ?>
    <section class="panel"><p class="empty-note" style="padding: var(--sp-5)">Bu filtreye uygun destek talebi bulunamadı.</p></section>
<?php else: ?>
    <div class="inbox">
        <div class="inbox-list">
            <?php foreach ($messages as $m):
                $isActive  = ((int)$m['id'] === $selectedId);
                $isReplied = !empty($m['admin_reply']);
            ?>
                <a href="<?= e($buildUrl(['id' => (int)$m['id']])) ?>" class="inbox-item<?= $isActive ? ' active' : '' ?>">
                    <span class="inbox-item__top">
                        <span class="inbox-item__name"><?= e($m['name']) ?></span>
                        <span class="inbox-item__date"><?= date('d.m.Y H:i', strtotime($m['created_at'])) ?></span>
                    </span>
                    <span class="inbox-item__subject"><?= e($m['subject']) ?></span>
                    <span class="inbox-item__preview"><?= e(mb_strimwidth($m['message'], 0, 75, '...')) ?></span>
                    <span class="inbox-item__foot">
                        <span class="muted-line">#<?= (int)$m['id'] ?></span>
                        <?php if ($isReplied): ?>
                            <span class="badge badge--dot badge--success">Yanıtlandı</span>
                        <?php else: ?>
                            <span class="badge badge--dot badge--warning">Yanıt bekliyor</span>
                        <?php endif; ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($selectedMsg): $isSelReplied = !empty($selectedMsg['admin_reply']); ?>
            <section class="panel inbox-detail">
                <div class="inbox-detail__head">
                    <div>
                        <h2>#<?= (int)$selectedMsg['id'] ?> &mdash; <?= e($selectedMsg['subject']) ?></h2>
                        <div class="inbox-detail__meta">
                            <strong class="text-fg"><?= e($selectedMsg['name']) ?></strong>
                            <span><?= e($selectedMsg['email']) ?></span>
                            <?php if (!empty($selectedMsg['phone'])): ?><span><?= e($selectedMsg['phone']) ?></span><?php endif; ?>
                            <span><?= date('d.m.Y H:i', strtotime($selectedMsg['created_at'])) ?></span>
                        </div>
                    </div>

                    <a href="<?= e($buildUrl(['sil' => (int)$selectedMsg['id']])) ?>&amp;<?= csrf_query() ?>" class="btn btn--danger btn--sm" onclick="return confirm('Bu destek talebini kalıcı olarak silmek istediğinize emin misiniz?');">Sil</a>
                </div>

                <div class="inbox-bubble"><?= nl2br(e($selectedMsg['message'])) ?></div>

                <form method="POST" action="/admin/messages" class="stack">
                    <input type="hidden" name="reply_id" value="<?= (int)$selectedMsg['id'] ?>">
                    <input type="hidden" name="filter" value="<?= e($filter) ?>">
                    <input type="hidden" name="q" value="<?= e($search) ?>">

                    <div class="field">
                        <label class="field__label" for="admin_reply">
                            VARENSA müşteri hizmetleri yanıtı
                            <?php if ($isSelReplied && !empty($selectedMsg['replied_at'])): ?>
                                <span class="text-success">&middot; Son yanıt: <?= date('d.m.Y H:i', strtotime($selectedMsg['replied_at'])) ?></span>
                            <?php endif; ?>
                        </label>
                        <textarea id="admin_reply" name="admin_reply" rows="5" class="textarea" required placeholder="Müşteriye iletilecek yanıtınızı yazın..."><?= e($selectedMsg['admin_reply'] ?? '') ?></textarea>
                    </div>

                    <div><button type="submit" class="btn btn--primary"><?= $isSelReplied ? 'Yanıtı Güncelle' : 'Gönder' ?></button></div>
                </form>
            </section>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/footer.php'; ?>
