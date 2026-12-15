<?php
/**
 * Navegación lateral (Sidebar) premium + barra móvil responsive.
 * Espera $user (array) y $activePage ('panel' | 'usuarios' | 'centria' | 'cobranzas').
 */
$iniciales = '';
$partesNombre = preg_split('/\s+/', trim((string) ($user['nombre_completo'] ?? 'U')));
if ($partesNombre) {
    $iniciales .= mb_strtoupper(mb_substr($partesNombre[0], 0, 1));
    if (count($partesNombre) > 1) {
        $iniciales .= mb_strtoupper(mb_substr($partesNombre[1], 0, 1));
    }
}
?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<!-- Barra superior solo para móvil/tablet -->
<header class="mobile-topbar">
    <div class="brand-ribbon"></div>
    <div class="mobile-topbar-inner">
        <a href="<?= htmlspecialchars(getHomeUrlForRole($user['rol'])) ?>" class="brand-link">
            <img src="assets/logo/LOGO HORIZONTAL AZUL.png" alt="Católica School" class="brand-logo">
        </a>
        <div style="display:flex; align-items:center; gap:8px;">
            <button type="button" class="notif-bell-btn" data-open-notif aria-label="Ver notificaciones" title="Recordatorios y notificaciones">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                </svg>
                <span class="notif-badge" data-notif-count style="display:none;">0</span>
            </button>
            <button type="button" class="mobile-nav-toggle" id="mobileNavToggle" aria-label="Abrir menú" aria-expanded="false">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <line x1="3" y1="6" x2="21" y2="6"/>
                <line x1="3" y1="12" x2="21" y2="12"/>
                <line x1="3" y1="18" x2="21" y2="18"/>
            </svg>
        </button>
        </div>
    </div>
</header>

<!-- Sidebar principal -->
<aside class="app-sidebar" id="appSidebar" aria-label="Menú principal">
    <div class="brand-ribbon"></div>
    <div class="sidebar-header" style="display:flex; align-items:center; justify-content:space-between; gap:10px;">
        <div>
            <a href="<?= htmlspecialchars(getHomeUrlForRole($user['rol'])) ?>" class="brand-link">
                <img src="assets/logo/LOGO HORIZONTAL AZUL.png" alt="Católica School" class="sidebar-logo">
            </a>
            <span class="sidebar-subtitle">Gestión de Admisión</span>
        </div>
        <button type="button" class="notif-bell-btn" data-open-notif aria-label="Ver notificaciones" title="Recordatorios y notificaciones">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
            </svg>
            <span class="notif-badge" data-notif-count style="display:none;">0</span>
        </button>
    </div>

    <nav class="sidebar-nav">
        <div class="sidebar-section-label">Navegación</div>

        <?php if (isSuperAdmin($user) || isJefa($user) || isAsesora($user)): ?>
            <a href="panel.php" class="sidebar-link <?= ($activePage ?? '') === 'panel' ? 'active' : '' ?>">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
                    <rect x="8" y="2" width="8" height="4" rx="1" ry="1"/>
                    <path d="M9 14l2 2 4-4"/>
                </svg>
                <span>Postulaciones</span>
            </a>
        <?php endif; ?>

        <?php if (isCentria($user) || isPsicologoCentria($user) || isSuperAdmin($user)): ?>
            <a href="centria_panel.php" class="sidebar-link <?= ($activePage ?? '') === 'centria' ? 'active' : '' ?>">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                    <circle cx="9" cy="7" r="4"/>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                </svg>
                <span>Entrevistas Centria</span>
            </a>
        <?php endif; ?>

        <?php if (isCentria($user) || isPsicologoCentria($user) || isSuperAdmin($user)): ?>
            <a href="centria_agenda.php" class="sidebar-link <?= ($activePage ?? '') === 'centria_agenda' ? 'active' : '' ?>">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                </svg>
                <span>Agenda Centria</span>
            </a>
        <?php endif; ?>

        <?php if (isCobranzas($user) || isSuperAdmin($user)): ?>
            <a href="cobranzas_panel.php" class="sidebar-link <?= ($activePage ?? '') === 'cobranzas' ? 'active' : '' ?>">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="2" y="5" width="20" height="14" rx="2"/>
                    <line x1="2" y1="10" x2="22" y2="10"/>
                </svg>
                <span>Cobranzas</span>
            </a>
        <?php endif; ?>

        <?php if (isPedagogico($user) || isSuperAdmin($user)): ?>
            <a href="pedagogico_panel.php" class="sidebar-link <?= ($activePage ?? '') === 'pedagogico' ? 'active' : '' ?>">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/>
                    <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>
                </svg>
                <span>Pedagógico</span>
            </a>
            <a href="pedagogico_agenda.php" class="sidebar-link <?= ($activePage ?? '') === 'pedagogico_agenda' ? 'active' : '' ?>">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                </svg>
                <span>Agenda Pedagógica</span>
            </a>
            <?php if (in_array($user['rol'], ['super_admin', 'director_pedagogico', 'coord_primaria', 'coord_secundaria', 'pedagogico'], true)): ?>
                <a href="pedagogico_examenes.php" class="sidebar-link <?= ($activePage ?? '') === 'pedagogico_examenes' ? 'active' : '' ?>">
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="16" y1="13" x2="8" y2="13"/>
                        <line x1="16" y1="17" x2="8" y2="17"/>
                    </svg>
                    <span>Exámenes por Grado</span>
                </a>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (isAsesora($user) || isJefa($user) || isDirectorPedagogico($user) || isSuperAdmin($user)): ?>
            <a href="agenda_general.php" class="sidebar-link <?= ($activePage ?? '') === 'agenda_general' ? 'active' : '' ?>">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                    <path d="M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/>
                </svg>
                <span>Calendario General</span>
            </a>
        <?php endif; ?>

        <?php if (isComiteMember($user) || isSuperAdmin($user)): ?>
            <a href="comite_admision.php" class="sidebar-link <?= ($activePage ?? '') === 'comite' ? 'active' : '' ?>">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 20h9"/>
                    <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                </svg>
                <span>Comité de Admisión</span>
            </a>
        <?php endif; ?>

        <?php if (isSuperAdmin($user)): ?>
            <div class="sidebar-section-label" style="margin-top:14px;">Administración</div>
            <a href="usuarios.php" class="sidebar-link <?= ($activePage ?? '') === 'usuarios' ? 'active' : '' ?>">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                    <circle cx="12" cy="7" r="4"/>
                </svg>
                <span>Usuarios y Cuentas</span>
            </a>
        <?php endif; ?>

        <?php if (isSuperAdmin($user) || isAsesora($user)): ?>
            <div class="sidebar-section-label" style="margin-top:14px;">Enlace Público</div>
            <a href="index.php<?= !empty($user['codigo_referido']) ? '?ref=' . urlencode($user['codigo_referido']) : '' ?>" target="_blank" rel="noopener noreferrer" class="sidebar-link">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>
                    <polyline points="15 3 21 3 21 9"/>
                    <line x1="10" y1="14" x2="21" y2="3"/>
                </svg>
                <span>Formulario PPFF</span>
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="user-avatar"><?= htmlspecialchars($iniciales) ?></div>
            <div class="user-meta">
                <div class="user-name" title="<?= htmlspecialchars($user['nombre_completo']) ?>">
                    <?= htmlspecialchars($user['nombre_completo']) ?>
                </div>
                <span class="role-pill role-<?= htmlspecialchars($user['rol']) ?>">
                    <?= htmlspecialchars(getRoleLabel($user['rol'])) ?>
                </span>
            </div>
        </div>
        <a href="logout.php" class="btn-logout-sidebar">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                <polyline points="16 17 21 12 16 7"/>
                <line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
            Cerrar sesión
        </a>
    </div>
</aside>

<!-- Panel deslizable de notificaciones y recordatorios -->
<div class="notif-drawer-backdrop" id="notifDrawerBackdrop"></div>
<aside class="notif-drawer" id="notifDrawer" aria-hidden="true">
    <div class="notif-drawer-header">
        <div>
            <strong>Notificaciones y Recordatorios</strong>
            <div style="font-size:0.75rem; color:var(--cs-text-muted);">Citas próximas (2 días y 2 horas antes)</div>
        </div>
        <div style="display:flex; align-items:center; gap:6px;">
            <button type="button" class="btn-secondary" id="markAllReadBtn" style="min-height:30px; padding:4px 9px; font-size:0.73rem; display:none;">
                Marcar todo leído
            </button>
            <button type="button" class="modal-close" id="closeNotifDrawer" aria-label="Cerrar">&times;</button>
        </div>
    </div>
    <div class="notif-drawer-body" id="notifDrawerBody">
        <p style="color:var(--cs-text-muted); font-size:0.86rem;">Cargando notificaciones...</p>
    </div>
</aside>

<script src="assets/js/panel_loader.js?v=4" defer></script>
