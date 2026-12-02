<?php
require_once __DIR__ . '/_bootstrap.php';

$action = (string)($_GET['action'] ?? api_param('action', ''));

if ($action === 'login') {
    api_require_method(['POST']);
    $in       = api_input();
    $email    = mb_strtolower(trim((string)($in['email'] ?? '')), 'UTF-8');
    $password = (string)($in['password'] ?? '');

    if ($email === '' || $password === '') {
        api_error('E-posta ve şifre zorunludur.', 422, ['errors' => ['email' => $email === '' ? 'Zorunlu alan.' : null, 'password' => $password === '' ? 'Zorunlu alan.' : null]]);
    }
    if (throttle_blocked('api_login:' . $email) || throttle_blocked('api_login_ip', 30)) {
        api_error('Çok fazla başarısız giriş denemesi yapıldı. Lütfen 15 dakika sonra tekrar deneyin.', 429);
    }

    $stmt = $db->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password'])) {
        throttle_hit('api_login:' . $email);
        throttle_hit('api_login_ip');
        api_error('E-posta veya şifre hatalı.', 401);
    }

    throttle_clear('api_login:' . $email);
    $token = api_issue_token($db, (int)$user['id'], $in['device_name'] ?? null);
    api_ok('Giriş başarılı.', $token + ['user' => api_user_payload($db, $user)]);
}

if ($action === 'register') {
    api_require_method(['POST']);
    $in       = api_input();
    $fullName = (string)preg_replace('/\s+/u', ' ', trim((string)($in['full_name'] ?? '')));
    $email    = mb_strtolower(trim((string)($in['email'] ?? '')), 'UTF-8');
    $password = (string)($in['password'] ?? '');
    $confirm  = $in['password_confirm'] ?? null;

    $errors = [];
    if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) {
        $errors['full_name'] = 'Ad soyad 2 ile 100 karakter arasında olmalıdır.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) {
        $errors['email'] = 'Lütfen geçerli bir e-posta adresi girin.';
    }
    if (strlen($password) > 72) {
        $errors['password'] = 'Şifre en fazla 72 karakter olabilir.';
    } elseif (($policy = password_policy_error($password)) !== null) {
        $errors['password'] = $policy;
    }
    if ($confirm !== null && (string)$confirm !== $password) {
        $errors['password_confirm'] = 'Girilen şifreler birbiriyle eşleşmiyor.';
    }
    if ($errors) {
        api_error('Lütfen form alanlarını kontrol edin.', 422, ['errors' => $errors]);
    }
    if (throttle_blocked('api_register_ip', 10)) {
        api_error('Çok fazla kayıt denemesi yapıldı. Lütfen daha sonra tekrar deneyin.', 429);
    }

    $chk = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $chk->execute([$email]);
    if ($chk->fetch()) {
        api_error('Bu e-posta adresi ile daha önce kayıt olunmuş.', 422, ['errors' => ['email' => 'Bu e-posta adresi kayıtlı.']]);
    }

    throttle_hit('api_register_ip');
    $db->prepare("INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'user')")
       ->execute([$fullName, $email, password_hash($password, PASSWORD_DEFAULT)]);
    $userId = (int)$db->lastInsertId();
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    $token = api_issue_token($db, $userId, $in['device_name'] ?? null);
    api_ok('Kayıt başarılı.', $token + ['user' => api_user_payload($db, $user)], 201);
}

if ($action === 'logout') {
    api_require_method(['POST']);
    $user = require_auth($db);
    $db->prepare("DELETE FROM user_tokens WHERE id = ?")->execute([$user['token_id']]);
    api_ok('Çıkış yapıldı.');
}

if ($action === 'me') {
    api_require_method(['GET']);
    $user = require_auth($db);
    $cart = $db->prepare("SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE user_id = ?");
    $cart->execute([$user['id']]);
    $fav = $db->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ?");
    $fav->execute([$user['id']]);
    api_ok('Profil getirildi.', [
        'user'           => api_user_payload($db, $user),
        'cart_quantity'  => (int)$cart->fetchColumn(),
        'favorite_count' => (int)$fav->fetchColumn(),
    ]);
}

api_error('Geçersiz işlem. Kullanılabilir: login, register, logout, me.', 404);