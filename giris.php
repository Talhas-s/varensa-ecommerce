<?php
require_once __DIR__ . '/config/config.php';

// Zaten giriş yaptıysa yönlendir
if (isset($_SESSION['admin_id'])) {
    header('Location: /admin/');
    exit;
}
if (isset($_SESSION['user_id'])) {
    header('Location: /');
    exit;
}

$error = '';
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = mb_substr(trim((string)($_POST['identifier'] ?? '')), 0, 150);
    $password   = (string)($_POST['password'] ?? '');

    if ($identifier === '' || $password === '') {
        $error = 'Lütfen tüm alanları doldurun.';
    } elseif (throttle_blocked('login:' . mb_strtolower($identifier, 'UTF-8')) || throttle_blocked('login_ip', 30)) {
        $error = 'Çok fazla başarısız giriş denemesi yapıldı. Lütfen 15 dakika sonra tekrar deneyin.';
    } else {
        $adminStmt = $db->prepare("SELECT * FROM admins WHERE username = ? LIMIT 1");
        $adminStmt->execute([$identifier]);
        $admin = $adminStmt->fetch();

        if ($admin && password_verify($password, $admin['password'])) {
            session_regenerate_id(true);
            throttle_clear('login:' . mb_strtolower($identifier, 'UTF-8'));
            unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email']);
            $_SESSION['admin_id']   = $admin['id'];
            $_SESSION['admin_name'] = $admin['full_name'];
            header('Location: /admin/');
            exit;
        }

        // 2. Normal kullanıcılar (users tablosu - e-posta ile)
        $userStmt = $db->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
        $userStmt->execute([$identifier]);
        $user = $userStmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            throttle_clear('login:' . mb_strtolower($identifier, 'UTF-8'));

            unset($_SESSION['admin_id'], $_SESSION['admin_name']);
            $_SESSION['user_id']    = (int)$user['id'];
            $_SESSION['user_name']  = $user['full_name'];
            $_SESSION['user_email'] = $user['email'];
            cart_merge_session($db, (int)$user['id']);
            header('Location: /');
            exit;
        }

        throttle_hit('login:' . mb_strtolower($identifier, 'UTF-8'));
        throttle_hit('login_ip');
        $error = 'E-posta/kullanıcı adı veya şifre hatalı.';
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="auth">
    <div class="auth__main">
        <div class="auth__card">
            <h1 class="t-heading">Giriş Yap</h1>
            <p class="text-muted">Hesabınıza erişmek için bilgilerinizi girin.</p>

            <?php if ($error): ?>
                <div class="alert alert--danger" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" class="stack">
                <div class="field">
                    <label class="field__label" for="identifier">E-Posta veya Kullanıcı Adı</label>
                    <input type="text" id="identifier" name="identifier" class="input" value="<?= e($identifier) ?>" placeholder="ornek@mail.com" autocomplete="username" required autofocus>
                </div>

                <div class="field">
                    <label class="field__label" for="password">Şifre</label>
                    <input type="password" id="password" name="password" class="input" placeholder="••••••••" autocomplete="current-password" required>
                </div>

                <button type="submit" class="btn btn--primary btn--lg btn--block">Giriş Yap</button>
            </form>

            <p class="auth__footer">Henüz hesabınız yok mu? <a href="/kayit" class="link">Kayıt Ol</a></p>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
