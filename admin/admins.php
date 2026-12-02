<?php
$adminTitle = 'Yöneticiler';
require_once __DIR__ . '/header.php';

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Kendi bilgilerini ve şifresini güncelleme
    if ($action === 'update_self') {
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $newPass  = $_POST['new_password'] ?? '';

        if ($fullName === '' || $username === '') {
            $error = 'Ad soyad ve kullanıcı adı boş bırakılamaz.';
        } elseif (mb_strlen($fullName) > 100 || !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
            $error = 'Kullanıcı adı 3-50 karakter olmalı ve yalnızca harf, rakam, nokta, tire veya alt çizgi içermelidir.';
        } elseif ($newPass !== '' && (strlen($newPass) > 72 || password_policy_error($newPass) !== null)) {
            $error = 'Yeni şifre en az 8 karakter olmalı, en az bir harf ve bir rakam içermelidir.';
        } else {
            // Kullanıcı adı başka bir admin tarafından kullanılıyor mu?
            $check = $db->prepare("SELECT id FROM admins WHERE username = ? AND id != ?");
            $check->execute([$username, $_SESSION['admin_id']]);

            if ($check->fetch()) {
                $error = 'Bu kullanıcı adı başka bir yönetici tarafından kullanılıyor.';
            } else {
                if ($newPass !== '') {
                    $hash = password_hash($newPass, PASSWORD_DEFAULT);
                    $stmt = $db->prepare("UPDATE admins SET full_name = ?, username = ?, password = ? WHERE id = ?");
                    $stmt->execute([$fullName, $username, $hash, $_SESSION['admin_id']]);
                } else {
                    $stmt = $db->prepare("UPDATE admins SET full_name = ?, username = ? WHERE id = ?");
                    $stmt->execute([$fullName, $username, $_SESSION['admin_id']]);
                }
                $_SESSION['admin_name'] = $fullName;
                $success = 'Hesap bilgilerin başarıyla güncellendi.';
            }
        }
    }

    // 2. Yeni yönetici ekleme
    if ($action === 'add_admin') {
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($fullName === '' || $username === '' || $password === '') {
            $error = 'Yeni yönetici eklemek için tüm alanları doldurun.';
        } elseif (mb_strlen($fullName) > 100 || !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
            $error = 'Kullanıcı adı 3-50 karakter olmalı ve yalnızca harf, rakam, nokta, tire veya alt çizgi içermelidir.';
        } elseif (strlen($password) > 72 || password_policy_error($password) !== null) {
            $error = 'Şifre en az 8 karakter olmalı, en az bir harf ve bir rakam içermelidir.';
        } else {
            $check = $db->prepare("SELECT id FROM admins WHERE username = ?");
            $check->execute([$username]);

            if ($check->fetch()) {
                $error = 'Bu kullanıcı adı zaten kayıtlı.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("INSERT INTO admins (full_name, username, password) VALUES (?, ?, ?)");
                $stmt->execute([$fullName, $username, $hash]);
                $success = 'Yeni yönetici başarıyla eklendi.';
            }
        }
    }

    // 3. Yönetici silme (Kendi hesabını silemez)
    if ($action === 'delete_admin') {
        $deleteId = (int)($_POST['admin_id'] ?? 0);
        $adminTotal = (int)$db->query("SELECT COUNT(*) FROM admins")->fetchColumn();
        if ($deleteId === (int)$_SESSION['admin_id']) {
            $error = 'Aktif olarak giriş yaptığın kendi hesabını silemezsin.';
        } elseif ($adminTotal <= 1) {
            $error = 'Sistemde en az bir yönetici hesabı kalmalıdır.';
        } else {
            $stmt = $db->prepare("DELETE FROM admins WHERE id = ?");
            $stmt->execute([$deleteId]);
            $success = 'Yönetici hesabı silindi.';
        }
    }
}

// Mevcut adminin bilgilerini ve tüm listeyi çek
$meStmt = $db->prepare("SELECT * FROM admins WHERE id = ?");
$meStmt->execute([$_SESSION['admin_id']]);
$me = $meStmt->fetch();

$admins = $db->query("SELECT id, full_name, username, created_at FROM admins ORDER BY id ASC")->fetchAll();
?>

<div class="page-head">
    <div>
        <h1>Yönetici Hesapları</h1>
    </div>
</div>

<?php if ($success): ?><div class="alert alert--success" role="status"><?= e($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert--danger" role="alert"><?= e($error) ?></div><?php endif; ?>

<div class="grid-2">
    <section class="panel">
        <h2 class="panel__title">Bilgilerim &amp; şifrem</h2>
        <form method="POST" class="stack">
            <input type="hidden" name="action" value="update_self">
            <div class="field">
                <label class="field__label" for="self_full_name">Ad soyad</label>
                <input type="text" id="self_full_name" name="full_name" class="input" value="<?= e($me['full_name']) ?>" autocomplete="name" required>
            </div>
            <div class="field">
                <label class="field__label" for="self_username">Kullanıcı adı</label>
                <input type="text" id="self_username" name="username" class="input" value="<?= e($me['username']) ?>" autocomplete="username" required>
            </div>
            <div class="field">
                <label class="field__label" for="self_new_password">Yeni şifre</label>
                <input type="password" id="self_new_password" name="new_password" class="input" placeholder="••••••••" autocomplete="new-password">
                <span class="field__hint">Değiştirmek istemiyorsanız boş bırakın.</span>
            </div>
            <button type="submit" class="btn btn--primary">Bilgilerimi Güncelle</button>
        </form>
    </section>

    <section class="panel">
        <h2 class="panel__title">Yeni yönetici ekle</h2>
        <form method="POST" class="stack">
            <input type="hidden" name="action" value="add_admin">
            <div class="field">
                <label class="field__label" for="new_full_name">Ad soyad</label>
                <input type="text" id="new_full_name" name="full_name" class="input" placeholder="Örn: Ahmet Yılmaz" required>
            </div>
            <div class="field">
                <label class="field__label" for="new_username">Kullanıcı adı</label>
                <input type="text" id="new_username" name="username" class="input" placeholder="Örn: ahmet" autocomplete="off" required>
            </div>
            <div class="field">
                <label class="field__label" for="new_admin_password">Şifre</label>
                <input type="password" id="new_admin_password" name="password" class="input" autocomplete="new-password" required>
                <span class="field__hint">En az 8 karakter, harf ve rakam içermeli.</span>
            </div>
            <button type="submit" class="btn btn--primary">+ Yönetici Ekle</button>
        </form>
    </section>
</div>

<section class="panel panel--flush">
    <div class="panel__head" style="padding: var(--sp-5) var(--sp-5) 0">
        <h2 class="panel__title">Kayıtlı yöneticiler</h2>
    </div>
    <div class="table-wrap table-responsive" style="border: 0; border-radius: 0; background: none">
        <table class="table table--stack">
            <thead>
                <tr><th>ID</th><th>Ad Soyad</th><th>Kullanıcı adı</th><th>Oluşturulma</th><th class="actions">İşlem</th></tr>
            </thead>
            <tbody>
                <?php foreach ($admins as $adm): ?>
                    <tr>
                        <td data-label="ID">#<?= (int)$adm['id'] ?></td>
                        <td data-label="Ad Soyad"><strong><?= e($adm['full_name']) ?></strong></td>
                        <td data-label="Kullanıcı adı"><?= e($adm['username']) ?></td>
                        <td data-label="Oluşturulma"><?= date('d.m.Y H:i', strtotime($adm['created_at'])) ?></td>
                        <td class="actions">
                            <?php if ((int)$adm['id'] === (int)$_SESSION['admin_id']): ?>
                                <span class="badge badge--dot badge--success">Aktif hesap</span>
                            <?php else: ?>
                                <form method="POST" onsubmit="return confirm('Bu yöneticiyi silmek istediğine emin misin?');">
                                    <input type="hidden" name="action" value="delete_admin">
                                    <input type="hidden" name="admin_id" value="<?= (int)$adm['id'] ?>">
                                    <button type="submit" class="btn btn--danger btn--sm">Sil</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . '/footer.php'; ?>
