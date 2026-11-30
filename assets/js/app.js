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

    const confirmDialog = document.getElementById('confirmActionDialog');
    let confirmTrigger;
    const closeConfirmation = function (confirmed) {
        const trigger = confirmTrigger;
        confirmTrigger = null;
        confirmDialog.close();
        document.body.classList.remove('dialog-open');
        if (trigger) {
            trigger.focus();
            if (confirmed) trigger.form.requestSubmit(trigger);
        }
    };
    if (confirmDialog?.showModal) {
        confirmDialog.addEventListener('cancel', function (event) {
            event.preventDefault();
            closeConfirmation(false);
        });
        confirmDialog.querySelector('form').addEventListener('submit', function (event) {
            event.preventDefault();
            closeConfirmation(event.submitter?.value === 'confirm');
        });
    }
    document.querySelectorAll('[data-confirm]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            if (!confirmDialog?.showModal || !button.form) {
                if (!window.confirm(button.dataset.confirm)) event.preventDefault();
                return;
            }
            event.preventDefault();
            if (confirmDialog.open) return;
            confirmTrigger = button;
            confirmDialog.querySelector('[data-confirm-message]').textContent = button.dataset.confirm;
            confirmDialog.showModal();
            document.body.classList.add('dialog-open');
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

    document.querySelectorAll('[data-copy-input]').forEach(function (button) {
        button.addEventListener('click', async function () {
            const input = document.getElementById(button.dataset.copyInput);
            const status = button.parentElement.querySelector('[data-copy-status]');
            try {
                await navigator.clipboard.writeText(input.value);
                status.textContent = 'Copied.';
            } catch {
                input.type = 'text';
                input.focus();
                input.select();
                status.textContent = 'Copy the selected password.';
            }
        });
    });

    const attachmentInput = document.querySelector('[data-attachment-input]');
    const attachmentControls = document.querySelector('[data-attachment-controls]');
    if (attachmentInput && attachmentControls) {
        const filename = attachmentControls.querySelector('[data-attachment-name]');
        const remove = attachmentControls.querySelector('[data-remove-attachment]');
        const preview = document.querySelector('[data-attachment-preview]');
        let previewUrl;
        attachmentControls.hidden = false;
        attachmentInput.addEventListener('dragover', event => event.preventDefault());
        attachmentInput.addEventListener('drop', function (event) {
            event.preventDefault();
            if (event.dataTransfer.files.length !== 1) {
                filename.textContent = 'Drop one file at a time.';
                return;
            }
            attachmentInput.files = event.dataTransfer.files;
            attachmentInput.dispatchEvent(new Event('change'));
        });
        attachmentInput.addEventListener('change', function () {
            const file = attachmentInput.files[0];
            filename.textContent = file ? file.name + ' (' + Math.ceil(file.size / 1024) + ' KB)' : 'Drop a file on the file input or browse.';
            remove.hidden = !file;
            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
                previewUrl = undefined;
            }
            if (preview && file && ['image/jpeg', 'image/png', 'image/gif'].includes(file.type)) {
                previewUrl = URL.createObjectURL(file);
                preview.src = previewUrl;
                preview.hidden = false;
            } else if (preview) {
                preview.removeAttribute('src');
                preview.hidden = true;
            }
        });
        remove.addEventListener('click', function () {
            attachmentInput.value = '';
            attachmentInput.dispatchEvent(new Event('change'));
            attachmentInput.focus();
        });
    }

    document.querySelectorAll('[data-reply-template]').forEach(function (select) {
        select.addEventListener('change', function () {
            const editor = document.getElementById(select.getAttribute('aria-controls'));
            if (select.value && editor) {
                const text = editor.value ? editor.value + '\n\n' + select.value : select.value;
                editor.value = text.slice(0, editor.maxLength);
                editor.focus();
            }
            select.selectedIndex = 0;
        });
    });

    initSlaCountdowns();
    initNotifications();
}

function initSlaCountdowns() {
    const targets = Array.from(document.querySelectorAll('[data-sla-seconds]'), element => ({
        element,
        seconds: Number(element.dataset.slaSeconds),
    }));
    if (!targets.length) return;

    const startedAt = performance.now();
    const render = function () {
        const elapsed = Math.floor((performance.now() - startedAt) / 1000);
        let pending = false;
        targets.forEach(function ({ element, seconds }) {
            const remaining = seconds - elapsed;
            const label = element.dataset.slaLabel;
            if (remaining <= 0) {
                element.textContent = label + ' overdue';
                return;
            }
            pending = true;
            const hours = Math.floor(remaining / 3600);
            const minutes = Math.floor(remaining / 60) % 60;
            const tail = remaining % 60;
            const duration = hours > 0 ? hours + 'h ' + minutes + 'm' : minutes + 'm ' + tail + 's';
            element.textContent = label + ' due in ' + duration;
        });
        if (pending) setTimeout(render, 1000);
    };
    render();
}

function initNotifications() {
    const bellBtn = document.getElementById('notificationBellBtn');
    const dropdown = document.getElementById('notificationDropdown');
    const badge = document.getElementById('notificationBadge');
    const list = document.getElementById('notificationList');
    const markAllBtn = document.getElementById('markAllReadBtn');
    const wrapper = document.getElementById('notifWrapper');

    const endpoint = bellBtn?.dataset.notificationsUrl;
    if (!endpoint || !dropdown) return;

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
            fetch(endpoint, {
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
                    navigator.sendBeacon(endpoint, body);
                } else {
                    fetch(endpoint, {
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
        fetch(endpoint)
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
