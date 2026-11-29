function initializeApp() {
    const toggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');

    if (toggle && sidebar) {
        toggle.addEventListener('click', function () {
            const isOpen = sidebar.classList.toggle('open');
            if (backdrop) {
                backdrop.classList.toggle('open', isOpen);
            }
        });
    }

    if (backdrop && sidebar) {
        backdrop.addEventListener('click', function () {
            sidebar.classList.remove('open');
            backdrop.classList.remove('open');
        });
    }

    document.querySelectorAll('[data-confirm]').forEach(function (element) {
        element.addEventListener('click', function (event) {
            if (!window.confirm(element.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        const password = document.getElementById(btn.getAttribute('aria-controls'));
        if (!password) return;

        btn.addEventListener('click', function () {
            const isVisible = password.type === 'text';
            password.type = isVisible ? 'password' : 'text';
            btn.textContent = isVisible ? 'Show' : 'Hide';
            btn.setAttribute('aria-label', isVisible ? 'Show password' : 'Hide password');
            btn.setAttribute('aria-pressed', String(!isVisible));
        });
    });

    initNotifications();
}

function initNotifications() {
    const bellBtn = document.getElementById('notificationBellBtn');
    const dropdown = document.getElementById('notificationDropdown');
    const badge = document.getElementById('notificationBadge');
    const list = document.getElementById('notificationList');
    const markAllBtn = document.getElementById('markAllReadBtn');
    const wrapper = document.getElementById('notifWrapper');

    if (!bellBtn || !dropdown) return;

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    bellBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        const willOpen = dropdown.hidden;
        dropdown.hidden = !willOpen;
        bellBtn.setAttribute('aria-expanded', String(willOpen));
        if (willOpen) {
            fetchNotifications();
        }
    });

    document.addEventListener('click', function (e) {
        if (wrapper && !wrapper.contains(e.target)) {
            dropdown.hidden = true;
            bellBtn.setAttribute('aria-expanded', 'false');
        }
    });

    if (markAllBtn) {
        markAllBtn.addEventListener('click', function () {
            const body = new URLSearchParams({
                action: 'mark_all_read',
                csrf_token: csrfToken
            });
            fetch('/erp-helpdesk/api/notifications.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
            })
                .then(function (r) { return r.json(); })
                .then(renderNotifications)
                .catch(function () {});
        });
    }

    if (list) {
        list.addEventListener('click', function (e) {
            const item = e.target.closest('.notif-item[data-notif-id]');
            if (!item) return;
            const id = item.getAttribute('data-notif-id');
            if (item.classList.contains('unread') && id) {
                const body = new URLSearchParams({
                    action: 'mark_read',
                    id: id,
                    csrf_token: csrfToken
                });
                if (navigator.sendBeacon) {
                    navigator.sendBeacon('/erp-helpdesk/api/notifications.php', body);
                } else {
                    fetch('/erp-helpdesk/api/notifications.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: body.toString(),
                        keepalive: true
                    }).catch(function () {});
                }
            }
        });
    }

    function fetchNotifications() {
        fetch('/erp-helpdesk/api/notifications.php')
            .then(function (r) {
                if (!r.ok) throw new Error('Network error');
                return r.json();
            })
            .then(renderNotifications)
            .catch(function () {});
    }

    function renderNotifications(data) {
        if (!data || typeof data.unread_count === 'undefined') return;

        const count = Number(data.unread_count) || 0;
        if (badge) {
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.hidden = count === 0;
        }

        if (list && Array.isArray(data.notifications)) {
            if (data.notifications.length === 0) {
                list.innerHTML = '<div class="notif-empty">No notifications yet.</div>';
                return;
            }
            list.innerHTML = data.notifications.map(function (n) {
                const unreadClass = n.is_read ? '' : ' unread';
                const dot = n.is_read ? '' : '<span class="notif-dot"></span>';
                return '<a href="' + escapeHtml(n.url) + '" class="notif-item' + unreadClass + '" data-notif-id="' + Number(n.id) + '">'
                    + '<div class="notif-item-top"><strong>' + escapeHtml(n.title) + '</strong>' + dot + '</div>'
                    + '<p>' + escapeHtml(n.message) + '</p>'
                    + '<small>' + escapeHtml(n.created_at) + '</small>'
                    + '</a>';
            }).join('');
        }
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // Poll every 25 seconds for live notification badge updates
    setInterval(fetchNotifications, 25000);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeApp);
} else {
    initializeApp();
}
