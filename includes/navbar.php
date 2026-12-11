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
        <button type="button" class="mobile-nav-toggle" id="mobileNavToggle" aria-label="Abrir menú" aria-expanded="false">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <line x1="3" y1="6" x2="21" y2="6"/>
                <line x1="3" y1="12" x2="21" y2="12"/>
                <line x1="3" y1="18" x2="21" y2="18"/>
            </svg>
        </button>
    </div>
</header>

<!-- Sidebar principal -->
<aside class="app-sidebar" id="appSidebar" aria-label="Menú principal">
    <div class="brand-ribbon"></div>
    <div class="sidebar-header">
        <a href="<?= htmlspecialchars(getHomeUrlForRole($user['rol'])) ?>" class="brand-link">
            <img src="assets/logo/LOGO HORIZONTAL AZUL.png" alt="Católica School" class="sidebar-logo">
        </a>
        <span class="sidebar-subtitle">Gestión de Admisión</span>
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

        <a href="centria_agenda.php" class="sidebar-link <?= ($activePage ?? '') === 'centria_agenda' ? 'active' : '' ?>">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                <line x1="16" y1="2" x2="16" y2="6"/>
                <line x1="8" y1="2" x2="8" y2="6"/>
                <line x1="3" y1="10" x2="21" y2="10"/>
            </svg>
            <span>Agenda Centria</span>
        </a>

        <?php if (isCobranzas($user) || isSuperAdmin($user)): ?>
            <a href="cobranzas_panel.php" class="sidebar-link <?= ($activePage ?? '') === 'cobranzas' ? 'active' : '' ?>">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="2" y="5" width="20" height="14" rx="2"/>
                    <line x1="2" y1="10" x2="22" y2="10"/>
                </svg>
                <span>Cobranzas</span>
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
<script src="assets/js/panel_loader.js?v=3" defer></script>
