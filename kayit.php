<?php
require_once __DIR__ . '/config/config.php';

if (isset($_SESSION['admin_id'])) {
    header('Location: /admin/');
    exit;
}
if (isset($_SESSION['user_id'])) {
    header('Location: /');
    exit;
}

$error = '';
$fullName = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName        = preg_replace('/\s+/u', ' ', trim((string)($_POST['full_name'] ?? '')));
    $email           = mb_strtolower(trim((string)($_POST['email'] ?? '')), 'UTF-8');
    $password        = (string)($_POST['password'] ?? '');
    $passwordConfirm = (string)($_POST['password_confirm'] ?? '');

    if ($fullName === '' || $email === '' || $password === '') {
        $error = 'Lütfen tüm alanları doldurun.';
    } elseif (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) {
        $error = 'Ad soyad 2 ile 100 karakter arasında olmalıdır.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) {
        $error = 'Lütfen geçerli bir e-posta adresi girin.';
    } elseif (strlen($password) > 72) {
        $error = 'Şifre en fazla 72 karakter olabilir.';
    } elseif (($policyError = password_policy_error($password)) !== null) {
        $error = $policyError;
    } elseif ($password !== $passwordConfirm) {
        $error = 'Girilen şifreler birbiriyle eşleşmiyor.';
    } else {
        $check = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $check->execute([$email]);

        if ($check->fetch()) {
            $error = 'Bu e-posta adresi ile daha önce kayıt olunmuş.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'user')");
            $stmt->execute([$fullName, $email, $hash]);

            session_regenerate_id(true);
            $_SESSION['user_id']    = (int)$db->lastInsertId();
            $_SESSION['user_name']  = $fullName;
            $_SESSION['user_email'] = $email;
            cart_merge_session($db, (int)$_SESSION['user_id']);

            header('Location: /');
            exit;
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="auth">
    <div class="auth__main">
        <div class="auth__card">
            <h1 class="t-heading">Kayıt Ol</h1>
            <p class="text-muted"><?= e(setting('site_name', 'VARENSA')) ?> dünyasına katılın.</p>

            <?php if ($error): ?>
                <div class="alert alert--danger" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" class="stack">
                <div class="field">
                    <label class="field__label" for="full_name">Ad Soyad</label>
                    <input type="text" id="full_name" name="full_name" class="input" value="<?= e($fullName) ?>" placeholder="Adınız Soyadınız" autocomplete="name" required autofocus>
                </div>

                <div class="field">
                    <label class="field__label" for="email">E-Posta Adresi</label>
                    <input type="email" id="email" name="email" class="input" value="<?= e($email) ?>" placeholder="ornek@mail.com" autocomplete="email" required>
                </div>

                <div class="field">
                    <label class="field__label" for="password">Şifre</label>
                    <input type="password" id="password" name="password" class="input" placeholder="••••••••" autocomplete="new-password" required>
                    <span class="field__hint">En az 8 karakter, harf ve rakam içermeli.</span>
                </div>

                <div class="field">
                    <label class="field__label" for="password_confirm">Şifre Tekrar</label>
                    <input type="password" id="password_confirm" name="password_confirm" class="input" placeholder="••••••••" autocomplete="new-password" required>
                </div>

                <button type="submit" class="btn btn--primary btn--lg btn--block">Hesap Oluştur</button>
            </form>

            <p class="auth__footer">Zaten üye misiniz? <a href="/giris" class="link">Giriş Yap</a></p>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
