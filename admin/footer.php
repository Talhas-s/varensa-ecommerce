        </main>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const openBtn  = document.getElementById('adminMenuToggle');
    const closeBtn = document.getElementById('adminSidebarClose');
    const sidebar  = document.getElementById('adminSidebar');
    const overlay  = document.getElementById('sidebarOverlay');

    function setMenuOpen(isOpen) {
        if (!sidebar || !overlay) return;
        sidebar.classList.toggle('is-open', isOpen);
        overlay.classList.toggle('is-visible', isOpen);
        document.body.classList.toggle('admin-menu-locked', isOpen);
        if (openBtn) openBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    }

    openBtn?.addEventListener('click', () => setMenuOpen(!sidebar.classList.contains('is-open')));
    closeBtn?.addEventListener('click', () => setMenuOpen(false));
    overlay?.addEventListener('click', () => setMenuOpen(false));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') setMenuOpen(false);
    });

    function updateLiveBadges() {
        fetch('/admin/notifications-api.php', { cache: 'no-store' })
            .then(res => res.ok ? res.json() : null)
            .then(data => {
                if (!data) return;
                const orders   = parseInt(data.orders, 10) || 0;
                const reviews  = parseInt(data.reviews, 10) || 0;
                const messages = parseInt(data.messages, 10) || 0;

                const map = {
                    'badge-orders': orders,
                    'badge-reviews': reviews,
                    'badge-messages': messages,
                    'badge-total': orders + reviews + messages
                };

                Object.keys(map).forEach(id => {
                    const el = document.getElementById(id);
                    if (!el) return;
                    el.textContent = map[id];
                    el.hidden = map[id] <= 0;
                });
            })
            .catch(() => {});
    }

    setInterval(updateLiveBadges, 8000);
});
</script>
</body>
</html>
