<?php
require_once __DIR__ . '/config/config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: /giris');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$success = '';
$error = '';

$userStmt = $db->prepare("SELECT id, full_name, email, password, created_at FROM users WHERE id = ? LIMIT 1");
$userStmt->execute([$userId]);
$user = $userStmt->fetch();

if (!$user) {
    header('Location: /cikis');
    exit;
}

// Form İşlemleri
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $fullName = preg_replace('/\s+/u', ' ', trim((string)($_POST['full_name'] ?? '')));
        $email    = mb_strtolower(trim((string)($_POST['email'] ?? '')), 'UTF-8');

        if ($fullName === '' || $email === '') {
            $error = 'Ad soyad ve e-posta alanları boş bırakılamaz.';
        } elseif (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) {
            $error = 'Ad soyad 2 ile 100 karakter arasında olmalıdır.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) {
            $error = 'Geçerli bir e-posta adresi girin.';
        } else {
            $chk = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
            $chk->execute([$email, $userId]);
            if ($chk->fetch()) {
                $error = 'Bu e-posta adresi başka bir hesap tarafından kullanılıyor.';
            } else {
                $upd = $db->prepare("UPDATE users SET full_name = ?, email = ? WHERE id = ?");
                $upd->execute([$fullName, $email, $userId]);

                $_SESSION['user_name']  = $fullName;
                $_SESSION['user_email'] = $email;
                $user['full_name'] = $fullName;
                $user['email']     = $email;
                $success = 'Profil bilgileriniz güncellendi.';
            }
        }
    } elseif ($action === 'update_password') {
        $currentPass = (string)($_POST['current_password'] ?? '');
        $newPass     = (string)($_POST['new_password'] ?? '');
        $confirmPass = (string)($_POST['confirm_password'] ?? '');

        if (throttle_blocked('pw_change', 5, 900)) {
            $error = 'Çok fazla hatalı deneme yapıldı. Lütfen 15 dakika sonra tekrar deneyin.';
        } elseif (!password_verify($currentPass, $user['password'])) {
            throttle_hit('pw_change');
            $error = 'Mevcut şifreniz hatalı.';
        } elseif (strlen($newPass) > 72) {
            $error = 'Yeni şifre en fazla 72 karakter olabilir.';
        } elseif (($policyError = password_policy_error($newPass)) !== null) {
            $error = $policyError;
        } elseif ($newPass !== $confirmPass) {
            $error = 'Yeni şifreler birbiriyle eşleşmiyor.';
        } else {
            $newHash = password_hash($newPass, PASSWORD_DEFAULT);
            $upd = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
            $upd->execute([$newHash, $userId]);
            $user['password'] = $newHash;
            $success = 'Şifreniz başarıyla değiştirildi.';
        }
    }
}

// Hesap Özet İstatistikleri
$ordCountStmt = $db->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ?");
$ordCountStmt->execute([$userId]);
$totalOrders = (int)$ordCountStmt->fetchColumn();

$favCountStmt = $db->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ?");
$favCountStmt->execute([$userId]);
$totalFavorites = (int)$favCountStmt->fetchColumn();

require_once __DIR__ . '/includes/header.php';
?>

<section class="page-hero theme-plum">
    <div class="container">
        <span class="eyebrow eyebrow--line">Üyelik</span>
        <h1 class="t-title">Hesabım</h1>
    </div>
</section>

<section class="section section--tight">
    <div class="container">
        <?php if ($success): ?>
            <div class="alert alert--success" role="status"><?= e($success) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert--danger" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <div class="account-stats">
            <a href="/siparislerim" class="stat stat--amber">
                <span class="stat__label">Toplam Sipariş</span>
                <span class="stat__value"><?= $totalOrders ?></span>
                <span class="stat__meta">Siparişlerimi görüntüle</span>
            </a>
            <a href="/favoriler" class="stat stat--bordo">
                <span class="stat__label">Favori Parfümler</span>
                <span class="stat__value"><?= $totalFavorites ?></span>
                <span class="stat__meta">Favorilerimi görüntüle</span>
            </a>
            <div class="stat stat--emerald">
                <span class="stat__label">Üyelik Tarihi</span>
                <span class="stat__value"><?= date('d.m.Y', strtotime($user['created_at'])) ?></span>
                <span class="stat__meta">Hoş geldiniz</span>
            </div>
        </div>

        <div class="account-grid">
            <div class="card checkout-card">
                <h2 class="checkout-heading">Profil Bilgilerim</h2>
                <form method="POST" class="stack">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="field">
                        <label class="field__label" for="full_name">Ad Soyad</label>
                        <input type="text" id="full_name" name="full_name" class="input" value="<?= e($user['full_name']) ?>" autocomplete="name" required>
                    </div>

                    <div class="field">
                        <label class="field__label" for="email">E-Posta Adresi</label>
                        <input type="email" id="email" name="email" class="input" value="<?= e($user['email']) ?>" autocomplete="email" required>
                    </div>

                    <button type="submit" class="btn btn--primary">Bilgileri Güncelle</button>
                </form>
            </div>

            <div class="card checkout-card">
                <h2 class="checkout-heading">Şifre Değiştir</h2>
                <form method="POST" class="stack">
                    <input type="hidden" name="action" value="update_password">

                    <div class="field">
                        <label class="field__label" for="current_password">Mevcut Şifre</label>
                        <input type="password" id="current_password" name="current_password" class="input" autocomplete="current-password" required>
                    </div>

                    <div class="field">
                        <label class="field__label" for="new_password">Yeni Şifre</label>
                        <input type="password" id="new_password" name="new_password" class="input" minlength="8" autocomplete="new-password" required>
                        <span class="field__hint">En az 8 karakter, harf ve rakam içermeli.</span>
                    </div>

                    <div class="field">
                        <label class="field__label" for="confirm_password">Yeni Şifre (Tekrar)</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="input" minlength="8" autocomplete="new-password" required>
                    </div>

                    <button type="submit" class="btn btn--outline">Şifreyi Güncelle</button>
                </form>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
