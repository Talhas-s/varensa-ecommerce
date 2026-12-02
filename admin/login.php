<?php
require_once __DIR__ . '/../config/config.php';

if (isset($_SESSION['admin_id'])) {
    header('Location: /admin/');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = mb_substr(trim((string)($_POST['username'] ?? '')), 0, 60);
    $password = (string)($_POST['password'] ?? '');

    if (throttle_blocked('admin_login:' . mb_strtolower($username, 'UTF-8')) || throttle_blocked('admin_login_ip', 30)) {
        $error = 'Çok fazla başarısız giriş denemesi yapıldı. Lütfen 15 dakika sonra tekrar deneyin.';
    } else {
        $stmt = $db->prepare("SELECT * FROM admins WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password'])) {
            session_regenerate_id(true);
            throttle_clear('admin_login:' . mb_strtolower($username, 'UTF-8'));
            unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email']);
            $_SESSION['admin_id'] = (int)$admin['id'];
            $_SESSION['admin_name'] = $admin['full_name'];
            header('Location: /admin/');
            exit;
        }

        throttle_hit('admin_login:' . mb_strtolower($username, 'UTF-8'));
        throttle_hit('admin_login_ip');
        $error = 'Kullanıcı adı veya şifre hatalı.';
    }
}
?>
<?php $cssV = static fn(string $f): int => (int)@filemtime(__DIR__ . '/../assets/css/' . $f); ?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Yönetim Paneli Girişi | <?= e(setting('site_name', 'VARENSA')) ?></title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/svg+xml" href="/assets/images/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;500;600&family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@400;500&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap">
    <link rel="stylesheet" href="/assets/css/core.css?v=<?= $cssV('core.css') ?>">
    <link rel="stylesheet" href="/assets/css/admin.css?v=<?= $cssV('admin.css') ?>">
</head>
<body class="ui-admin">

<main class="admin-login">
    <div class="admin-login__card">
        <div class="admin-login__brand"><?= e(setting('site_name', 'VARENSA')) ?></div>
        <p class="admin-login__sub">Yönetim Paneli Girişi</p>

        <?php if ($error): ?>
            <div class="alert alert--danger" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" class="stack">
            <div class="field">
                <label class="field__label" for="username">Kullanıcı Adı</label>
                <input type="text" id="username" name="username" class="input" autocomplete="username" required autofocus>
            </div>
            <div class="field">
                <label class="field__label" for="password">Şifre</label>
                <input type="password" id="password" name="password" class="input" autocomplete="current-password" required>
            </div>
            <button type="submit" class="btn btn--primary btn--lg btn--block">Giriş Yap</button>
        </form>
    </div>
</main>

</body>
</html>
