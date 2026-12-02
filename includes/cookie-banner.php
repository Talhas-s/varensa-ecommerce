<?php
?>
<div class="cookie-banner" id="cookieBanner" role="dialog" aria-live="polite" aria-label="Çerez Tercihleri" aria-hidden="true">
    <div class="cookie-banner-inner">
        <div class="cookie-banner-content">
            <div class="cookie-eyebrow">GİZLİLİK VE ÇEREZLER</div>
            <p class="cookie-text">
                Alışveriş deneyiminizi iyileştirmek ve koku tercihlerinize uygun öneriler sunmak için çerezler kullanıyoruz.
                <a href="/kvkk-gizlilik">KVKK Politikası</a>
            </p>
        </div>

        <div class="cookie-banner-actions">
            <button type="button" class="cookie-link-btn" id="cookieManageBtn">Tercihleri Yönet</button>
            <div class="cookie-btn-group">
                <button type="button" class="cookie-btn cookie-btn-dark" id="cookieRejectBtn">Reddet</button>
                <button type="button" class="cookie-btn cookie-btn-gold" id="cookieAcceptAllBtn">Kabul Et</button>
            </div>
        </div>
    </div>
</div>

<!-- Çerez Tercihleri Modalı -->
<div class="cookie-modal-overlay" id="cookieModalOverlay" aria-hidden="true">
    <div class="cookie-modal" role="dialog" aria-modal="true" aria-labelledby="cookieModalTitle">
        <div class="cookie-modal-head">
            <div>
                <span class="cookie-eyebrow">GİZLİLİK MERKEZİ</span>
                <h3 id="cookieModalTitle">Çerez Tercihleri</h3>
            </div>
            <button type="button" class="cookie-modal-close" id="cookieModalClose" aria-label="Kapat">&times;</button>
        </div>

        <div class="cookie-modal-body">
            <p class="cookie-modal-desc">
                Hangi çerez kategorilerine izin vereceğinizi aşağıdan seçebilirsiniz. Zorunlu çerezler sepet ve oturum güvenliği için her zaman aktiftir.
            </p>

            <div class="cookie-pref-item">
                <div class="cookie-pref-info">
                    <strong>Zorunlu Çerezler</strong>
                    <span>Sepet, oturum yönetimi ve CSRF güvenliği için gereklidir.</span>
                </div>
                <label class="cookie-switch is-locked" aria-label="Zorunlu çerezler aktif">
                    <input type="checkbox" checked disabled>
                    <span class="cookie-slider"></span>
                </label>
            </div>

            <div class="cookie-pref-item">
                <div class="cookie-pref-info">
                    <strong>Performans ve Analitik</strong>
                    <span>Sayfa hızı ve filtreleme deneyimini iyileştirmek için anonim ölçüm yapar.</span>
                </div>
                <label class="cookie-switch">
                    <input type="checkbox" id="prefAnalytics" checked>
                    <span class="cookie-slider"></span>
                </label>
            </div>

            <div class="cookie-pref-item">
                <div class="cookie-pref-info">
                    <strong>Kişiselleştirilmiş Öneriler</strong>
                    <span>İncelediğiniz notalara göre size en yakın parfümleri öne çıkarır.</span>
                </div>
                <label class="cookie-switch">
                    <input type="checkbox" id="prefPersonalization" checked>
                    <span class="cookie-slider"></span>
                </label>
            </div>
        </div>

        <div class="cookie-modal-foot">
            <button type="button" class="cookie-btn cookie-btn-dark" id="cookieSavePrefsBtn">Seçimi Kaydet</button>
            <button type="button" class="cookie-btn cookie-btn-gold" id="cookieModalAcceptAllBtn">Tümünü Kabul Et</button>
        </div>
    </div>
</div>

<script>
(function () {
    const STORAGE_KEY = 'varensa_cookie_consent_v1';
    const banner      = document.getElementById('cookieBanner');
    const modal       = document.getElementById('cookieModalOverlay');
    const chkAnalytic = document.getElementById('prefAnalytics');
    const chkPersonal = document.getElementById('prefPersonalization');

    if (!banner || !modal) return;

    function getSavedConsent() {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            return raw ? JSON.parse(raw) : null;
        } catch (e) {
            return null;
        }
    }

    function saveConsent(analytics, personalization) {
        const payload = {
            necessary: true,
            analytics: Boolean(analytics),
            personalization: Boolean(personalization),
            updatedAt: new Date().toISOString()
        };
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
        } catch (e) {}

        document.cookie = 'varensa_consent=' + encodeURIComponent(analytics || personalization ? 'all' : 'necessary') +
            '; path=/; max-age=15552000; SameSite=Lax';

        hideBanner();
        closeModal();
    }

    function showBanner() {
        banner.setAttribute('aria-hidden', 'false');
        banner.classList.add('is-visible');
    }

    function hideBanner() {
        banner.classList.remove('is-visible');
        banner.setAttribute('aria-hidden', 'true');
    }

    function openModal() {
        const saved = getSavedConsent();
        if (saved) {
            chkAnalytic.checked = Boolean(saved.analytics);
            chkPersonal.checked = Boolean(saved.personalization);
        }
        modal.setAttribute('aria-hidden', 'false');
        modal.classList.add('is-open');
        document.body.style.overflow = 'hidden';
    }

    function closeModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    // Sayfa tam yüklendikten sonra alttan yumuşakça süzülerek gel
    if (!getSavedConsent()) {
        window.addEventListener('load', () => {
            setTimeout(showBanner, 450);
        });
    }

    document.getElementById('cookieAcceptAllBtn')?.addEventListener('click', () => saveConsent(true, true));
    document.getElementById('cookieModalAcceptAllBtn')?.addEventListener('click', () => saveConsent(true, true));
    document.getElementById('cookieRejectBtn')?.addEventListener('click', () => saveConsent(false, false));
    document.getElementById('cookieSavePrefsBtn')?.addEventListener('click', () => {
        saveConsent(chkAnalytic.checked, chkPersonal.checked);
    });

    document.getElementById('cookieManageBtn')?.addEventListener('click', openModal);
    document.getElementById('cookieModalClose')?.addEventListener('click', closeModal);

    modal.addEventListener('click', (e) => {
        if (e.target === modal) closeModal();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
    });

    document.querySelectorAll('[data-open-cookie-prefs]').forEach(el => {
        el.addEventListener('click', (e) => {
            e.preventDefault();
            openModal();
        });
    });
})();
</script>