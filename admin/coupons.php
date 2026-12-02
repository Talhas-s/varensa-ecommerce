<?php
$adminTitle = 'İndirim Kuponları';
require_once __DIR__ . '/header.php';

$msg = $_GET['msg'] ?? '';
$err = '';

// Aktif / Pasif Değiştirme
if (isset($_GET['durum'])) {
    csrf_require_get();
    $id = (int)$_GET['durum'];
    if ($id > 0) {
        $stmt = $db->prepare("UPDATE coupons SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?");
        $stmt->execute([$id]);
        header('Location: /admin/coupons?msg=' . urlencode('Kupon durumu güncellendi.'));
        exit;
    }
}

// Silme
if (isset($_GET['sil'])) {
    csrf_require_get();
    $id = (int)$_GET['sil'];
    if ($id > 0) {
        $stmt = $db->prepare("DELETE FROM coupons WHERE id = ?");
        $stmt->execute([$id]);
        header('Location: /admin/coupons?msg=' . urlencode('Kupon silindi.'));
        exit;
    }
}

// Yeni Kupon Ekleme
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code           = strtoupper(preg_replace('/\s+/', '', trim($_POST['code'] ?? '')));
    $discountType   = ($_POST['discount_type'] ?? '') === 'fixed' ? 'fixed' : 'percent';
    $discountValue  = (float)($_POST['discount_value'] ?? 0);
    $minOrderAmount = max(0, (float)($_POST['min_order_amount'] ?? 0));
    $maxUses        = trim($_POST['max_uses'] ?? '') !== '' ? max(1, (int)$_POST['max_uses']) : null;
    $expiresRaw     = trim($_POST['expires_at'] ?? '');
    $expiresAt      = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiresRaw) && strtotime($expiresRaw) !== false) ? $expiresRaw : null;

    if ($code === '') {
        $err = 'Kupon kodu boş bırakılamaz.';
    } elseif ($discountValue <= 0) {
        $err = 'İndirim değeri 0\'dan büyük olmalıdır.';
    } elseif ($discountType === 'percent' && $discountValue > 100) {
        $err = 'Yüzdelik indirim 100\'den büyük olamaz.';
    } else {
        try {
            $ins = $db->prepare("
                INSERT INTO coupons (code, discount_type, discount_value, min_order_amount, max_uses, expires_at)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([$code, $discountType, $discountValue, $minOrderAmount, $maxUses, $expiresAt]);
            header('Location: /admin/coupons?msg=' . urlencode($code . ' kuponu oluşturuldu.'));
            exit;
        } catch (PDOException $e) {
            $err = 'Bu kupon kodu zaten kayıtlı.';
        }
    }
}

$coupons = $db->query("SELECT * FROM coupons ORDER BY id DESC")->fetchAll();
?>

<div class="page-head">
    <div>
        <h1>İndirim Kuponları</h1>
    </div>
</div>

<?php if ($msg): ?><div class="alert alert--success" role="status"><?= e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert--danger" role="alert"><?= e($err) ?></div><?php endif; ?>

<div class="grid-side">
    <section class="panel">
        <h2 class="panel__title">Yeni kupon oluştur</h2>

        <form method="POST" class="stack">
            <div class="field">
                <label class="field__label" for="code">Kupon kodu</label>
                <input type="text" id="code" name="code" class="input" placeholder="Örn: VARENSA10, HOSGELDIN" style="text-transform: uppercase;" autocomplete="off" required>
            </div>

            <div class="form-grid form-grid--2">
                <div class="field">
                    <label class="field__label" for="discount_type">İndirim türü</label>
                    <select id="discount_type" name="discount_type" class="select">
                        <option value="percent">Yüzde (%)</option>
                        <option value="fixed">Sabit tutar (₺)</option>
                    </select>
                </div>
                <div class="field">
                    <label class="field__label" for="discount_value">İndirim değeri</label>
                    <input type="number" step="0.01" min="1" id="discount_value" name="discount_value" class="input" placeholder="10" required>
                </div>
            </div>

            <div class="field">
                <label class="field__label" for="min_order_amount">Minimum sepet tutarı (₺)</label>
                <input type="number" step="0.01" min="0" id="min_order_amount" name="min_order_amount" class="input" value="0">
            </div>

            <div class="form-grid form-grid--2">
                <div class="field">
                    <label class="field__label" for="max_uses">Kullanım limiti</label>
                    <input type="number" min="1" id="max_uses" name="max_uses" class="input" placeholder="Boş = sınırsız">
                </div>
                <div class="field">
                    <label class="field__label" for="expires_at">Son geçerlilik</label>
                    <input type="date" id="expires_at" name="expires_at" class="input">
                </div>
            </div>

            <button type="submit" class="btn btn--primary btn--block">Kuponu Oluştur</button>
        </form>
    </section>

    <section class="panel panel--flush">
        <div class="panel__head" style="padding: var(--sp-5) var(--sp-5) 0">
            <h2 class="panel__title">Tanımlı kuponlar (<?= count($coupons) ?>)</h2>
        </div>

        <?php if (empty($coupons)): ?>
            <p class="empty-note">Henüz kupon oluşturulmamış.</p>
        <?php else: ?>
            <div class="table-wrap table-responsive" style="border: 0; border-radius: 0; background: none">
                <table class="table table--stack">
                    <thead>
                        <tr><th>Kod</th><th>İndirim</th><th class="num">Min. sepet</th><th>Kullanım</th><th>Bitiş</th><th>Durum</th><th class="actions">İşlem</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($coupons as $c):
                            $expired = !empty($c['expires_at']) && $c['expires_at'] < date('Y-m-d');
                        ?>
                            <tr>
                                <td data-label="Kod"><span class="tag tag--plum"><?= e($c['code']) ?></span></td>
                                <td data-label="İndirim"><strong>
                                    <?= $c['discount_type'] === 'percent'
                                        ? '%' . e(rtrim(rtrim((string)$c['discount_value'], '0'), '.'))
                                        : e(money_try($c['discount_value'])) ?>
                                </strong></td>
                                <td data-label="Min. sepet" class="num"><?= e(money_try($c['min_order_amount'])) ?></td>
                                <td data-label="Kullanım"><?= (int)$c['used_count'] ?> / <?= $c['max_uses'] !== null ? (int)$c['max_uses'] : '∞' ?></td>
                                <td data-label="Bitiş">
                                    <?php if (empty($c['expires_at'])): ?>Süresiz
                                    <?php elseif ($expired): ?><span class="badge badge--danger"><?= date('d.m.Y', strtotime($c['expires_at'])) ?> · doldu</span>
                                    <?php else: ?><?= date('d.m.Y', strtotime($c['expires_at'])) ?><?php endif; ?>
                                </td>
                                <td data-label="Durum">
                                    <?php if ((int)$c['is_active'] === 1): ?>
                                        <span class="badge badge--dot badge--success">Aktif</span>
                                    <?php else: ?>
                                        <span class="badge badge--dot badge--danger">Pasif</span>
                                    <?php endif; ?>
                                </td>
                                <td class="actions">
                                    <span class="row-actions">
                                        <a href="/admin/coupons?durum=<?= (int)$c['id'] ?>&<?= csrf_query() ?>" class="btn btn--outline btn--sm"><?= (int)$c['is_active'] === 1 ? 'Pasif Yap' : 'Aktif Et' ?></a>
                                        <a href="/admin/coupons?sil=<?= (int)$c['id'] ?>&<?= csrf_query() ?>" class="btn btn--danger btn--sm" onclick="return confirm('Bu kuponu silmek istediğinize emin misiniz?');">Sil</a>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
