<?php
require_once __DIR__ . '/config/config.php';

$pageTitle       = seo_title('İletişim & Müşteri Hizmetleri', ['Lüks Parfüm Butiği']);
$pageDescription = seo_description('VARENSA müşteri hizmetleri: sipariş, kargo, iade ve parfüm önerisi için bize ulaşın. Destek ekibimiz mesajlarınıza en kısa sürede dönüş yapar.', ['Pazartesi – Cumartesi 09:00 – 19:00 arası yanınızdayız.']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $phone   = trim($_POST['phone'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $userId  = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

    $honeypot      = trim($_POST['website_url'] ?? '');
    $postedToken   = $_POST['human_token'] ?? '';
    $expectedToken = $_SESSION['contact_human_token'] ?? '';
    $isHumanCheck  = (($_POST['human_verify'] ?? '') === '1');
    $formLoadedAt  = (int)($_SESSION['contact_form_time'] ?? 0);
    $lastSentAt    = (int)($_SESSION['last_contact_sent'] ?? 0);

    if ($honeypot !== '') {
        $_SESSION['contact_err'] = 'Güvenlik doğrulaması başarısız oldu.';
    } elseif ($lastSentAt > 0 && (time() - $lastSentAt) < 30) {
        $_SESSION['contact_err'] = 'Çok sık mesaj gönderiyorsunuz. Lütfen 30 saniye bekleyip tekrar deneyin.';
    } elseif ($formLoadedAt > 0 && (time() - $formLoadedAt) < 2) {
        $_SESSION['contact_err'] = 'Form çok hızlı gönderildi. Lütfen tekrar deneyin.';
    } elseif (!$isHumanCheck || $expectedToken === '' || !hash_equals($expectedToken, $postedToken)) {
        $_SESSION['contact_err'] = 'Lütfen "Ben robot değilim" doğrulamasını tamamlayın.';
    }

    elseif (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
        $_SESSION['contact_err'] = 'Lütfen adınızı ve soyadınızı girin (en fazla 120 karakter).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 160) {
        $_SESSION['contact_err'] = 'Lütfen geçerli bir e-posta adresi girin.';
    } elseif ($phone !== '' && (mb_strlen($phone) > 30 || !preg_match('/^[0-9+()\s-]{7,30}$/', $phone))) {
        $_SESSION['contact_err'] = 'Lütfen geçerli bir telefon numarası girin.';
    } elseif (mb_strlen($subject) < 3 || mb_strlen($subject) > 180) {
        $_SESSION['contact_err'] = 'Lütfen bir konu başlığı seçin veya yazın.';
    } elseif (mb_strlen($message) < 10 || mb_strlen($message) > 3000) {
        $_SESSION['contact_err'] = 'Mesajınız 10 ile 3000 karakter arasında olmalıdır.';
    } else {
        try {
            $stmt = $db->prepare("
                INSERT INTO contact_messages (user_id, name, email, phone, subject, message)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $userId,
                $name,
                $email,
                $phone !== '' ? $phone : null,
                $subject,
                $message
            ]);
            $_SESSION['contact_msg'] = 'Mesajınız başarıyla iletildi. En kısa sürede size dönüş yapacağız.';
            $_SESSION['last_contact_sent'] = time();
            unset($_SESSION['contact_human_token']);
        } catch (Throwable $e) {
            $_SESSION['contact_err'] = 'Mesaj gönderilirken bir hata oluştu. Lütfen tekrar deneyin.';
        }
    }

    // PRG deseni: Sayfa yenilenince form tekrar gönderilmesin
    header('Location: /iletisim');
    exit;
}

if (empty($_SESSION['contact_human_token'])) {
    $_SESSION['contact_human_token'] = bin2hex(random_bytes(16));
}
$_SESSION['contact_form_time'] = time();


$defaultName  = $_SESSION['user_name'] ?? '';
$defaultEmail = $_SESSION['user_email'] ?? '';

require_once __DIR__ . '/includes/header.php';
?>

<section class="page-hero theme-midnight">
    <div class="container">
        <span class="eyebrow eyebrow--line">Müşteri hizmetleri</span>
        <h1 class="t-title">İletişim</h1>
    </div>
</section>

<section class="section section--tight">
    <div class="container">
        <div class="contact-grid">
            <aside class="card theme-emerald contact-info">
                <h2 class="t-heading">Müşteri Hizmetleri</h2>
                <p>Koku danışmanlığı ve tüm sipariş süreçlerinizde ekibimiz yanınızda.</p>

                <dl class="contact-info__list">
                    <div>
                        <dt class="label">Çalışma saatleri</dt>
                        <dd>Pazartesi – Cumartesi: 09:00 – 19:00</dd>
                    </div>
                    <div>
                        <dt class="label">E-posta</dt>
                        <dd>destek@varensa.com</dd>
                    </div>
                    <div>
                        <dt class="label">Sipariş &amp; kargo</dt>
                        <dd>Tüm siparişler sigortalı ve özel korumalı kutuda gönderilir.</dd>
                    </div>
                </dl>
            </aside>

            <div class="card checkout-card">
                <h2 class="checkout-heading">Bize Mesaj Gönderin</h2>
                <form action="/iletisim" method="POST" class="stack" style="--stack-gap: var(--sp-5)">
                    <div class="form-grid form-grid--2">
                        <div class="field">
                            <label class="field__label" for="c_name">Ad Soyad <span class="req">*</span></label>
                            <input type="text" id="c_name" name="name" class="input" value="<?= e($defaultName) ?>" placeholder="Adınız Soyadınız" autocomplete="name" required>
                        </div>
                        <div class="field">
                            <label class="field__label" for="c_email">E-Posta <span class="req">*</span></label>
                            <input type="email" id="c_email" name="email" class="input" value="<?= e($defaultEmail) ?>" placeholder="ornek@eposta.com" autocomplete="email" required>
                        </div>
                        <div class="field">
                            <label class="field__label" for="c_phone">Telefon <span class="text-subtle">(isteğe bağlı)</span></label>
                            <input type="text" id="c_phone" name="phone" class="input" placeholder="05XX XXX XX XX" autocomplete="tel" inputmode="tel">
                        </div>
                        <div class="field">
                            <label class="field__label" for="c_subject">Konu <span class="req">*</span></label>
                            <select id="c_subject" name="subject" class="select" required>
                                <option value="">Konu seçiniz...</option>
                                <option value="Sipariş & Kargo Takibi">Sipariş &amp; Kargo Takibi</option>
                                <option value="Parfüm & Koku Danışmanlığı">Parfüm &amp; Koku Danışmanlığı</option>
                                <option value="İade & Değişim Talebi">İade &amp; Değişim Talebi</option>
                                <option value="İş Birliği & Kurumsal">İş Birliği &amp; Kurumsal</option>
                                <option value="Diğer">Diğer</option>
                            </select>
                        </div>
                        <div class="field span-full">
                            <label class="field__label" for="c_message">Mesajınız <span class="req">*</span></label>
                            <textarea id="c_message" name="message" class="textarea" rows="5" placeholder="Size nasıl yardımcı olabiliriz?" required></textarea>
                        </div>
                    </div>

                    <!-- Görünmez bot tuzağı (honeypot) -->
                    <div class="hp-field" aria-hidden="true">
                        <input type="text" name="website_url" tabindex="-1" autocomplete="off">
                    </div>

                    <!-- Güvenlik doğrulaması -->
                    <input type="hidden" name="human_token" id="humanTokenInput" value="">
                    <div class="varensa-captcha" id="varensaCaptcha" data-tk="<?= e($_SESSION['contact_human_token']) ?>">
                        <label class="vc-label">
                            <input type="checkbox" name="human_verify" value="1" id="vcCheckbox">
                            <span class="vc-box" id="vcBox"></span>
                            <span class="vc-text" id="vcText">Ben robot değilim</span>
                        </label>
                        <div class="vc-brand">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M12 2 4 5v6c0 5.55 3.84 10.74 8 12 4.16-1.26 8-6.45 8-12V5l-8-3z"/><path d="m9 12 2 2 4-4"/></svg>
                            <span>Bot koruması &middot; <a href="/kvkk-gizlilik">Gizlilik</a> &middot; <a href="/mesafeli-satis-sozlesmesi">Koşullar</a></span>
                        </div>
                    </div>

                    <script>
                    (function () {
                        const boxWrap  = document.getElementById('varensaCaptcha');
                        const checkbox = document.getElementById('vcCheckbox');
                        const textEl   = document.getElementById('vcText');
                        const tokenEl  = document.getElementById('humanTokenInput');
                        if (!boxWrap || !checkbox) return;

                        checkbox.addEventListener('change', function () {
                            boxWrap.classList.remove('vc-error');
                            if (this.checked) {
                                boxWrap.classList.add('vc-loading');
                                textEl.textContent = 'Doğrulanıyor...';
                                setTimeout(function () {
                                    boxWrap.classList.remove('vc-loading');
                                    boxWrap.classList.add('vc-verified');
                                    textEl.textContent = 'Doğrulandı';
                                    tokenEl.value = boxWrap.getAttribute('data-tk') || '';
                                }, 350);
                            } else {
                                boxWrap.classList.remove('vc-verified', 'vc-loading');
                                textEl.textContent = 'Ben robot değilim';
                                tokenEl.value = '';
                            }
                        });

                        const form = boxWrap.closest('form');
                        if (form) {
                            form.addEventListener('submit', function (e) {
                                if (!checkbox.checked || !tokenEl.value) {
                                    e.preventDefault();
                                    boxWrap.classList.add('vc-error');
                                }
                            });
                        }
                    })();
                    </script>

                    <button type="submit" class="btn btn--primary btn--lg btn--block">Mesajı Gönder</button>
                </form>
            </div>
        </div>
    </div>
</section>

<?php if (isset($_SESSION['user_id'])): ?>
    <?php
    $myTicketsStmt = $db->prepare("
        SELECT id, subject, message, admin_reply, replied_at, created_at
        FROM contact_messages
        WHERE user_id = ? OR email = ?
        ORDER BY created_at DESC
    ");
    $myTicketsStmt->execute([(int)$_SESSION['user_id'], $_SESSION['user_email'] ?? '']);
    $myTickets = $myTicketsStmt->fetchAll();
    ?>

    <?php if (!empty($myTickets)): ?>
        <section class="section section--tight">
            <div class="container container--narrow">
                <div class="section-head">
                    <div class="section-head__text">
                        <span class="eyebrow eyebrow--line">Destek</span>
                        <h2>Destek Taleplerim (<?= count($myTickets) ?>)</h2>
                    </div>
                </div>
                <div class="ticket-list">
                    <?php foreach ($myTickets as $t): ?>
                        <article class="card ticket-card">
                            <header class="ticket-card__top">
                                <div class="cluster">
                                    <span class="badge">#<?= (int)$t['id'] ?></span>
                                    <strong><?= e($t['subject']) ?></strong>
                                </div>
                                <?php if (!empty($t['admin_reply'])): ?>
                                    <span class="badge badge--success badge--dot">Yanıtlandı</span>
                                <?php else: ?>
                                    <span class="badge badge--warning badge--dot">Yanıt bekliyor</span>
                                <?php endif; ?>
                            </header>

                            <p><?= nl2br(e($t['message'])) ?></p>
                            <time class="ticket-card__date">Gönderim: <?= date('d.m.Y H:i', strtotime($t['created_at'])) ?></time>

                            <?php if (!empty($t['admin_reply'])): ?>
                                <div class="ticket-card__reply theme-emerald">
                                    <div class="ticket-card__reply-head">
                                        <span class="label">VARENSA Müşteri Hizmetleri</span>
                                        <time><?= date('d.m.Y H:i', strtotime($t['replied_at'])) ?></time>
                                    </div>
                                    <p><?= nl2br(e($t['admin_reply'])) ?></p>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
