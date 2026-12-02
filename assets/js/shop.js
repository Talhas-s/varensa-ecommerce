/* VARENSA vitrin AJAX: sepet, kupon ve favori formları sayfa yenilemeden çalışır.
   Tek submit dinleyicisi. JS kapalıysa veya istek koparsa form normal gönderilir. */
(function () {
    'use strict';

    function toast(type, message) {
        if (message && window.VarensaToast) window.VarensaToast.show({ type: type, message: message });
    }

    function setCount(key, value) {
        if (typeof value !== 'number') return;
        document.querySelectorAll('[data-count="' + key + '"]').forEach(function (el) {
            el.textContent = value;
            el.hidden = value <= 0;
        });
    }

    // data-live bölgelerini sunucudan gelen güncel HTML ile değiştirir (toplamlar, kargo barı, sayaçlar)
    function refreshLive() {
        var regions = document.querySelectorAll('[data-live]');
        if (!regions.length) return Promise.resolve();
        return fetch(window.location.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
            .then(function (r) { return r.text(); })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                regions.forEach(function (el) {
                    var next = doc.querySelector('[data-live="' + el.getAttribute('data-live') + '"]');
                    if (next) el.innerHTML = next.innerHTML;
                });
                var cart = doc.querySelector('[data-count="cart"]');
                if (cart) setCount('cart', parseInt(cart.textContent, 10) || 0);
            });
    }

    document.addEventListener('submit', function (e) {
        var form = e.target.closest ? e.target.closest('form[data-ajax]') : null;
        if (!form || e.defaultPrevented) return;
        e.preventDefault();

        var kind = form.getAttribute('data-ajax');
        var btn = e.submitter || form.querySelector('button[type="submit"]');
        if (btn) btn.setAttribute('aria-busy', 'true');

        var data = new FormData(form);
        var sub = e.submitter;
        // Eski tarayıcılar FormData(form, submitter) ikinci argümanını yok sayar; gönderen butonun adı/değeri elle eklenir
        if (sub && sub.name && !data.has(sub.name)) data.append(sub.name, sub.value);

        // form.action, formda name="action" gizli alanı varsa URL yerine o input'u döndürür; öznitelik okunmalı
        var url = form.getAttribute('action') || window.location.href;

        fetch(url, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
        .then(function (r) {
            return r.json().then(function (d) { return { ok: r.ok, d: d }; });
        })
        .then(function (res) {
            var d = res.d || {};
            if (d.redirect) { window.location.href = d.redirect; return; }

            if (d.toasts && d.toasts.length) {
                d.toasts.forEach(function (t) {
                    if (t.type === 'warning' && kind !== 'fav') t = Object.assign({}, t, { type: 'error' });
                    window.VarensaToast.show(t);
                });
            } else if (d.message) {
                toast(d.success === false || !res.ok ? 'error' : 'success', d.message);
            }
            setCount('cart', d.cart);
            setCount('fav', d.fav);

            if (kind === 'fav' && typeof d.favorited === 'boolean') {
                var src = form.querySelector('[name="product_id"]');
                document.querySelectorAll('form[data-ajax="fav"]').forEach(function (f) {
                    var pid = f.querySelector('[name="product_id"]');
                    if (pid && src && pid.value === src.value) {
                        var b = f.querySelector('.fav-btn');
                        if (b) {
                            b.classList.toggle('is-active', d.favorited);
                            b.setAttribute('aria-pressed', d.favorited ? 'true' : 'false');
                        }
                    }
                });
                if (d.favorited === false && form.closest('[data-fav-list]')) {
                    var card = form.closest('.pcard');
                    if (card) card.remove();
                    if (!document.querySelector('[data-fav-list] .pcard')) window.location.reload();
                }
            }

            // Sepet sayfası ve kupon: toplamları sunucudan tazele (başarısız kuponda gerek yok)
            if ((kind === 'cart-page' || kind === 'coupon') && res.ok) return refreshLive();
        })
        .catch(function () {
            // Yedek: normal gönderim; submit() gönderen butonu taşımadığından adı/değeri gizli alanla ekle
            if (sub && sub.name) {
                var h = document.createElement('input');
                h.type = 'hidden'; h.name = sub.name; h.value = sub.value;
                form.appendChild(h);
            }
            HTMLFormElement.prototype.submit.call(form);
        })
        .then(function () { if (btn) btn.removeAttribute('aria-busy'); });
    });

    // Kampanya bandı: kupon kodunu panoya kopyala
    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('[data-copy]') : null;
        if (!btn) return;
        var code = btn.getAttribute('data-copy');
        function done() { toast('success', 'Kupon kodu kopyalandı!'); }
        function legacy() {
            var t = document.createElement('textarea');
            t.value = code; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0';
            document.body.appendChild(t); t.select();
            try { document.execCommand('copy'); done(); } catch (err) { toast('error', 'Kod kopyalanamadı: ' + code); }
            document.body.removeChild(t);
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(code).then(done, legacy);
        } else {
            legacy();
        }
    });

    // Kupon kodu: yazarken büyük harf
    document.addEventListener('input', function (e) {
        var el = e.target;
        if (el && el.matches && el.matches('input[data-uppercase]')) {
            var pos = el.selectionStart;
            el.value = el.value.toUpperCase();
            try { el.setSelectionRange(pos, pos); } catch (err) { /* sayı alanı vb. */ }
        }
    });
})();
