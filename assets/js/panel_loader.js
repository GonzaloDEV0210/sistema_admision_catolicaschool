document.addEventListener('DOMContentLoaded', () => {
    // Toggle menú lateral (sidebar) en móvil/tablet
    const mobileNavToggle = document.getElementById('mobileNavToggle');
    const appSidebar = document.getElementById('appSidebar');
    const sidebarBackdrop = document.getElementById('sidebarBackdrop');
    if (mobileNavToggle && appSidebar) {
        const closeSidebar = () => {
            appSidebar.classList.remove('open');
            if (sidebarBackdrop) sidebarBackdrop.classList.remove('open');
            mobileNavToggle.setAttribute('aria-expanded', 'false');
        };
        mobileNavToggle.addEventListener('click', () => {
            const isOpen = appSidebar.classList.toggle('open');
            if (sidebarBackdrop) sidebarBackdrop.classList.toggle('open', isOpen);
            mobileNavToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
        if (sidebarBackdrop) {
            sidebarBackdrop.addEventListener('click', closeSidebar);
        }
    }

    // Crear overlay global si no existe
    let overlay = document.getElementById('globalLoadingOverlay');
    if (!overlay) {
        overlay = document.createElement('div');
        overlay.id = 'globalLoadingOverlay';
        overlay.className = 'global-loader-backdrop';
        overlay.innerHTML = `
            <div class="global-loader-card" role="alertdialog" aria-modal="true">
                <div class="cs-loader-ring"></div>
                <h3 id="globalLoaderTitle" style="margin:0 0 6px; font-size:1.1rem; font-weight:800;">
                    Procesando...
                </h3>
                <p id="globalLoaderMsg" style="margin:0; font-size:0.86rem; color:#5a677d;">
                    Por favor espere un momento mientras completamos la operación.
                </p>
                <div class="global-loader-bar">
                    <div class="global-loader-bar-fill"></div>
                </div>
            </div>
        `;
        document.body.appendChild(overlay);
    }

    const titleEl = document.getElementById('globalLoaderTitle');
    const msgEl = document.getElementById('globalLoaderMsg');

    window.showSystemLoader = (title = 'Procesando...', msg = 'Por favor espere un momento...') => {
        if (titleEl) titleEl.textContent = title;
        if (msgEl) msgEl.textContent = msg;
        overlay.classList.add('open');
    };

    window.hideSystemLoader = () => {
        overlay.classList.remove('open');
    };

    function inferLoaderCopy(form) {
        if (form.dataset.loadingTitle || form.dataset.loadingMsg) {
            return {
                title: form.dataset.loadingTitle || 'Procesando...',
                msg: form.dataset.loadingMsg || 'Por favor espere un momento...',
            };
        }

        const actionInput = form.querySelector('input[name="action"]');
        const actionVal = actionInput ? actionInput.value : '';

        switch (actionVal) {
            case 'update_schedule':
                return {
                    title: 'Guardando agenda...',
                    msg: 'Actualizando citas, estado automático y recordatorios.',
                };
            case 'send_reminders':
                return {
                    title: 'Enviando recordatorios...',
                    msg: 'Verificando citas próximas y enviando notificaciones por correo.',
                };
            case 'generate_pdf':
                return {
                    title: 'Generando Informe PDF...',
                    msg: 'Construyendo el documento de Centria y guardándolo en Drive.',
                };
            case 'reset_password':
                return {
                    title: 'Restableciendo contraseña...',
                    msg: 'Actualizando las credenciales de acceso de forma segura.',
                };
            case 'create_user':
                return {
                    title: 'Creando usuario...',
                    msg: 'Registrando la cuenta y su enlace personalizado.',
                };
            case 'edit_user':
                return {
                    title: 'Actualizando usuario...',
                    msg: 'Guardando los cambios en la cuenta seleccionada.',
                };
            case 'toggle_active':
                return {
                    title: 'Actualizando estado...',
                    msg: 'Cambiando la disponibilidad de la cuenta.',
                };
            case 'delete':
                return {
                    title: 'Eliminando registro...',
                    msg: 'Limpiando los datos del sistema.',
                };
            default:
                return {
                    title: 'Procesando solicitud...',
                    msg: 'Por favor espere un momento mientras guardamos la información.',
                };
        }
    }

    // Interceptar todos los formularios del sistema interno
    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (e.defaultPrevented) return;
            if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                return;
            }

            const copy = inferLoaderCopy(form);
            window.showSystemLoader(copy.title, copy.msg);

            const submitBtns = form.querySelectorAll('button[type="submit"]');
            submitBtns.forEach((btn) => {
                btn.disabled = true;
            });
        });
    });

    // Mostrar toast automático si hay alerta de éxito o error tras la carga
    const alertSuccess = document.querySelector('.alert.alert-success');
    const alertError = document.querySelector('.alert.alert-error');
    const activeAlert = alertSuccess || alertError;

    if (activeAlert && activeAlert.textContent.trim() !== '') {
        const toast = document.createElement('div');
        toast.className = `cs-toast ${alertSuccess ? 'success' : 'error'}`;
        toast.textContent = activeAlert.textContent.trim();
        document.body.appendChild(toast);

        setTimeout(() => {
            toast.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
            toast.style.opacity = '0';
            toast.style.transform = 'translateY(10px)';
            setTimeout(() => toast.remove(), 320);
        }, 4500);
    }

    // ================= NOTIFICACIONES Y RECORDATORIOS IN-APP =================
    const notifDrawer = document.getElementById('notifDrawer');
    const notifBackdrop = document.getElementById('notifDrawerBackdrop');
    const notifBody = document.getElementById('notifDrawerBody');
    const closeNotifBtn = document.getElementById('closeNotifDrawer');
    const markAllReadBtn = document.getElementById('markAllReadBtn');
    const notifBadges = document.querySelectorAll('[data-notif-count]');
    let currentUnreadKeys = [];

    function escNotif(s) {
        return String(s || '').replace(/[&<>"']/g, (m) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[m]));
    }

    function renderNotifList(data) {
        const unread = Number(data.unread_count || 0);
        const items = Array.isArray(data.items) ? data.items : [];
        currentUnreadKeys = items.filter((i) => !i.leida).map((i) => i.key);

        notifBadges.forEach((b) => {
            b.textContent = unread > 99 ? '99+' : String(unread);
            b.style.display = unread > 0 ? 'inline-flex' : 'none';
        });

        if (markAllReadBtn) {
            markAllReadBtn.style.display = unread > 0 ? 'inline-flex' : 'none';
        }

        if (items.length === 0) {
            notifBody.innerHTML = '<div style="text-align:center; padding:32px 12px; color:#64748b; font-size:0.86rem;">No tienes recordatorios ni pendientes próximos.</div>';
            return;
        }

        const unreadItems = items.filter((i) => !i.leida);
        const readItems = items.filter((i) => i.leida);

        const buildItemHtml = (it) => `
            <div class="notif-item level-${escNotif(it.level)} ${it.leida ? 'is-read' : ''}" data-notif-key="${escNotif(it.key)}" data-notif-url="${escNotif(it.url)}" style="cursor:pointer;">
                <div class="notif-item-top">
                    <span class="notif-tag">${escNotif(it.tag)}</span>
                    ${!it.leida
                        ? `<button type="button" class="notif-mark-btn" data-mark-one="${escNotif(it.key)}">Marcar leída</button>`
                        : `<span style="font-size:0.69rem;color:#64748b;font-weight:700;">✓ Leída</span>`}
                </div>
                <div class="notif-item-title">${escNotif(it.title)}</div>
                <div class="notif-item-desc">${escNotif(it.desc)}</div>
                ${it.leida && it.leida_at ? `<div class="notif-read-meta">Leída el ${escNotif(it.leida_at)}</div>` : ''}
            </div>
        `;

        let html = '';
        if (unreadItems.length > 0) {
            html += `<div class="notif-section-title">Nuevas (${unreadItems.length})</div>`;
            html += unreadItems.map(buildItemHtml).join('');
        }
        if (readItems.length > 0) {
            html += `<div class="notif-section-title" style="margin-top:14px;">Leídas (${readItems.length})</div>`;
            html += readItems.map(buildItemHtml).join('');
        }

        notifBody.innerHTML = html;

        // Botón individual "Marcar leída"
        notifBody.querySelectorAll('[data-mark-one]').forEach((btn) => {
            btn.addEventListener('click', async (e) => {
                e.stopPropagation();
                await postNotifAction({ action: 'mark_read', notif_key: btn.dataset.markOne });
            });
        });

        // Clic en la notificación -> marca como leída y navega
        notifBody.querySelectorAll('.notif-item').forEach((card) => {
            card.addEventListener('click', async () => {
                const key = card.dataset.notifKey;
                const url = card.dataset.notifUrl;
                if (key && !card.classList.contains('is-read')) {
                    await postNotifAction({ action: 'mark_read', notif_key: key }, false);
                }
                if (url) {
                    window.location.href = url;
                }
            });
        });
    }

    async function postNotifAction(payload, refresh = true) {
        try {
            const res = await fetch('api_notificaciones.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            if (!res.ok) return;
            const data = await res.json();
            if (refresh && data.ok) {
                renderNotifList(data);
            }
        } catch {
            // Silencioso
        }
    }

    async function loadInAppNotifications() {
        if (!notifDrawer || !notifBody) return;
        try {
            const res = await fetch('api_notificaciones.php');
            if (!res.ok) return;
            const data = await res.json();
            if (data.ok) {
                renderNotifList(data);
            }
        } catch {
            // Silencioso si no hay conexión
        }
    }

    if (notifDrawer) {
        loadInAppNotifications();
        setInterval(loadInAppNotifications, 120000); // Refresca cada 2 min

        const closeDrawer = () => {
            notifDrawer.classList.remove('open');
            if (notifBackdrop) notifBackdrop.classList.remove('open');
        };

        document.querySelectorAll('[data-open-notif]').forEach((btn) => {
            btn.addEventListener('click', () => {
                loadInAppNotifications();
                notifDrawer.classList.add('open');
                if (notifBackdrop) notifBackdrop.classList.add('open');
            });
        });

        if (markAllReadBtn) {
            markAllReadBtn.addEventListener('click', async () => {
                if (currentUnreadKeys.length === 0) return;
                await postNotifAction({ action: 'mark_all_read', keys: currentUnreadKeys });
            });
        }

        if (closeNotifBtn) closeNotifBtn.addEventListener('click', closeDrawer);
        if (notifBackdrop) notifBackdrop.addEventListener('click', closeDrawer);
    }
});
