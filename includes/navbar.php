<?php
/**
 * Barra de navegación compartida del panel interno.
 * Espera $user (array) y $activePage ('panel' | 'usuarios').
 */
?>
<div class="brand-ribbon"></div>
<header class="topbar">
    <div class="topbar-inner">
        <div class="topbar-left">
            <a href="<?= htmlspecialchars(getHomeUrlForRole($user['rol'])) ?>">
                <img src="assets/logo/LOGO HORIZONTAL AZUL.png" alt="Católica School" class="brand-logo">
            </a>
            <nav class="nav-links">
                <?php if (isSuperAdmin($user) || isJefa($user) || isAsesora($user)): ?>
                    <a href="panel.php" class="nav-link <?= ($activePage ?? '') === 'panel' ? 'active' : '' ?>">
                        Postulaciones
                    </a>
                <?php endif; ?>
                <?php if (isCentria($user) || isSuperAdmin($user)): ?>
                    <a href="centria_panel.php" class="nav-link <?= ($activePage ?? '') === 'centria' ? 'active' : '' ?>">
                        Entrevistas Centria
                    </a>
                <?php endif; ?>
                <?php if (isCobranzas($user) || isSuperAdmin($user)): ?>
                    <a href="cobranzas_panel.php" class="nav-link <?= ($activePage ?? '') === 'cobranzas' ? 'active' : '' ?>">
                        Cobranzas
                    </a>
                <?php endif; ?>
                <?php if (isSuperAdmin($user)): ?>
                    <a href="usuarios.php" class="nav-link <?= ($activePage ?? '') === 'usuarios' ? 'active' : '' ?>">
                        Usuarios y Asesoras
                    </a>
                <?php endif; ?>
                <?php if (isSuperAdmin($user) || isAsesora($user)): ?>
                    <a href="index.php<?= !empty($user['codigo_referido']) ? '?ref=' . urlencode($user['codigo_referido']) : '' ?>" target="_blank" rel="noopener noreferrer" class="nav-link">
                        Ver Formulario PPFF
                    </a>
                <?php endif; ?>
            </nav>
        </div>

        <div class="topbar-right">
            <div class="user-chip">
                <strong><?= htmlspecialchars($user['nombre_completo']) ?></strong>
                <span class="role-pill role-<?= htmlspecialchars($user['rol']) ?>">
                    <?= htmlspecialchars(getRoleLabel($user['rol'])) ?>
                </span>
            </div>
            <a href="logout.php" class="btn-logout">Cerrar sesión</a>
        </div>
    </div>
</header>
<script src="assets/js/panel_loader.js" defer></script>
