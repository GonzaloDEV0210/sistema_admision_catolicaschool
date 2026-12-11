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
});
