<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

// Solo el Super Admin tiene permiso para gestionar usuarios
$user = requireRole(['super_admin']);
$activePage = 'usuarios';
$pdo = getDbConnection();

$flashSuccess = '';
$flashError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token de seguridad inválido.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        $allowedRoles = [
            'asesora', 'jefa', 'centria', 'psicologo_centria', 'cobranzas',
            'director_pedagogico', 'coord_inicial', 'coord_primaria', 'coord_secundaria',
            'pedagogico', 'super_admin'
        ];

        if ($action === 'create_user') {
            $nombre   = trim((string) ($_POST['nombre_completo'] ?? ''));
            $username = strtolower(trim((string) ($_POST['username'] ?? '')));
            $email    = trim((string) ($_POST['email'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $rol      = (string) ($_POST['rol'] ?? 'asesora');
            $ref      = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim((string) ($_POST['codigo_referido'] ?? ''))));

            if ($nombre === '' || $username === '' || $password === '') {
                $flashError = 'Complete nombre, usuario y contraseña.';
            } elseif (!preg_match('/^[a-z0-9._-]{3,80}$/', $username)) {
                $flashError = 'El usuario debe tener entre 3 y 80 caracteres (letras, números, punto, guion o guion bajo, sin espacios).';
            } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $flashError = 'Si ingresa un correo electrónico, debe tener un formato válido.';
            } elseif (!in_array($rol, $allowedRoles, true)) {
                $flashError = 'Rol inválido.';
            } elseif ($rol === 'asesora' && $ref === '') {
                $flashError = 'Las asesoras deben tener un código de referido (ej. JPEREZ) para su enlace.';
            } else {
                try {
                    $stmtIns = $pdo->prepare(
                        'INSERT INTO usuarios (nombre_completo, username, email, password_hash, password_encrypted, rol, codigo_referido, activo)
                         VALUES (:nombre, :username, :email, :hash, :enc, :rol, :ref, 1)'
                    );
                    $stmtIns->execute([
                        ':nombre'   => $nombre,
                        ':username' => $username,
                        ':email'    => $email !== '' ? $email : null,
                        ':hash'     => password_hash($password, PASSWORD_BCRYPT),
                        ':enc'      => encryptVisiblePassword($password),
                        ':rol'      => $rol,
                        ':ref'      => $rol === 'asesora' ? $ref : null,
                    ]);
                    $flashSuccess = "Usuario {$username} creado correctamente. Contraseña asignada: {$password}";
                } catch (PDOException $e) {
                    $flashError = 'No se pudo crear el usuario (verifique que el usuario, correo o código no estén repetidos).';
                }
            }
        } elseif ($action === 'edit_user') {
            $targetId = (int) ($_POST['target_id'] ?? 0);
            $nombre   = trim((string) ($_POST['nombre_completo'] ?? ''));
            $username = strtolower(trim((string) ($_POST['username'] ?? '')));
            $email    = trim((string) ($_POST['email'] ?? ''));
            $rol      = (string) ($_POST['rol'] ?? 'asesora');
            $ref      = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim((string) ($_POST['codigo_referido'] ?? ''))));
            $newPass  = (string) ($_POST['new_password'] ?? '');

            if ($targetId <= 0 || $nombre === '' || $username === '') {
                $flashError = 'Complete nombre y usuario.';
            } elseif (!preg_match('/^[a-z0-9._-]{3,80}$/', $username)) {
                $flashError = 'El usuario debe tener entre 3 y 80 caracteres (letras, números, punto, guion o guion bajo, sin espacios).';
            } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $flashError = 'Si ingresa un correo electrónico, debe tener un formato válido.';
            } elseif (!in_array($rol, $allowedRoles, true)) {
                $flashError = 'Rol inválido.';
            } elseif ($targetId === (int) $user['id'] && $rol !== 'super_admin') {
                $flashError = 'No puede cambiar su propio rol de Super Administrador.';
            } elseif ($rol === 'asesora' && $ref === '') {
                $flashError = 'Las asesoras deben tener un código de referido para su enlace.';
            } else {
                try {
                    $emailVal = $email !== '' ? $email : null;
                    if ($newPass !== '') {
                        $stmtUpd = $pdo->prepare(
                            'UPDATE usuarios
                             SET nombre_completo = :nombre, username = :username, email = :email, rol = :rol, codigo_referido = :ref,
                                 password_hash = :hash, password_encrypted = :enc
                             WHERE id = :id'
                        );
                        $stmtUpd->execute([
                            ':nombre'   => $nombre,
                            ':username' => $username,
                            ':email'    => $emailVal,
                            ':rol'      => $rol,
                            ':ref'      => $rol === 'asesora' ? $ref : null,
                            ':hash'     => password_hash($newPass, PASSWORD_BCRYPT),
                            ':enc'      => encryptVisiblePassword($newPass),
                            ':id'       => $targetId,
                        ]);
                        $flashSuccess = "Usuario actualizado. Nueva contraseña: {$newPass}";
                    } else {
                        $stmtUpd = $pdo->prepare(
                            'UPDATE usuarios
                             SET nombre_completo = :nombre, username = :username, email = :email, rol = :rol, codigo_referido = :ref
                             WHERE id = :id'
                        );
                        $stmtUpd->execute([
                            ':nombre'   => $nombre,
                            ':username' => $username,
                            ':email'    => $emailVal,
                            ':rol'      => $rol,
                            ':ref'      => $rol === 'asesora' ? $ref : null,
                            ':id'       => $targetId,
                        ]);
                        $flashSuccess = 'Datos del usuario actualizados correctamente.';
                    }

                    // Si editó su propio nombre/usuario/correo, refrescar sesión
                    if ($targetId === (int) $user['id']) {
                        $_SESSION['usuario']['nombre_completo'] = $nombre;
                        $_SESSION['usuario']['username'] = $username;
                        $_SESSION['usuario']['email'] = $emailVal;
                        $user = $_SESSION['usuario'];
                    }
                } catch (PDOException $e) {
                    $flashError = 'No se pudo actualizar (verifique que el usuario, correo o código no estén repetidos).';
                }
            }
        } elseif ($action === 'reset_password') {
            $targetId = (int) ($_POST['target_id'] ?? 0);
            $newPass  = (string) ($_POST['reset_password_value'] ?? '');

            if ($targetId <= 0 || $newPass === '') {
                $flashError = 'Ingrese o genere una nueva contraseña para restablecerla.';
            } elseif (strlen($newPass) < 6) {
                $flashError = 'La nueva contraseña debe tener al menos 6 caracteres.';
            } else {
                $stmtReset = $pdo->prepare(
                    'UPDATE usuarios SET password_hash = :hash, password_encrypted = :enc WHERE id = :id'
                );
                $stmtReset->execute([
                    ':hash' => password_hash($newPass, PASSWORD_BCRYPT),
                    ':enc'  => encryptVisiblePassword($newPass),
                    ':id'   => $targetId,
                ]);
                $flashSuccess = "Contraseña restablecida correctamente. Nueva contraseña: {$newPass}";
            }
        } elseif ($action === 'toggle_active') {
            $targetId = (int) ($_POST['target_id'] ?? 0);
            if ($targetId === (int) $user['id']) {
                $flashError = 'No puede desactivar su propia cuenta de Super Admin.';
            } elseif ($targetId > 0) {
                $stmtToggle = $pdo->prepare('UPDATE usuarios SET activo = IF(activo = 1, 0, 1) WHERE id = :id');
                $stmtToggle->execute([':id' => $targetId]);
                $flashSuccess = 'Estado del usuario actualizado.';
            }
        }
    }
}

$usuarios = $pdo->query(
    'SELECT id, nombre_completo, username, email, password_encrypted, rol, codigo_referido, activo, created_at
     FROM usuarios
     ORDER BY FIELD(rol, "super_admin", "jefa", "asesora", "centria", "psicologo_centria", "cobranzas", "director_pedagogico", "coord_inicial", "coord_primaria", "coord_secundaria", "pedagogico"), nombre_completo ASC'
)->fetchAll();
$baseUrl = getBaseUrl();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Usuarios | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="assets/logo/ICON.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/panel.css?v=3">
</head>
<body>
    <?php require __DIR__ . '/includes/navbar.php'; ?>

    <main class="panel-container">
        <h1 style="margin:0 0 16px; font-size:1.35rem;">Gestión de Usuarios y Asesoras</h1>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($flashError) ?></div>
        <?php endif; ?>

        <section class="card">
            <h2 style="margin-top:0; font-size:1.05rem;">Registrar nuevo usuario</h2>
            <form method="POST" action="usuarios.php" class="filters-bar" style="margin-bottom:0;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                <input type="hidden" name="action" value="create_user">

                <div class="filter-group">
                    <label for="nombre_completo">Nombre completo</label>
                    <input type="text" id="nombre_completo" name="nombre_completo" class="form-control" placeholder="Ej. Lucía Paredes" required>
                </div>

                <div class="filter-group">
                    <label for="username">Usuario (para iniciar sesión) *</label>
                    <input type="text" id="username" name="username" class="form-control" placeholder="Ej. lparedes o coord.primaria" required>
                </div>

                <div class="filter-group">
                    <label for="email">Correo electrónico (opcional)</label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="lucia@catolicaschool.edu.pe">
                </div>

                <div class="filter-group" style="min-width:220px;">
                    <label for="create_password">Contraseña</label>
                    <div style="display:flex; gap:6px;">
                        <input type="text" id="create_password" name="password" class="form-control" placeholder="Escriba o genere" required>
                        <button type="button" class="btn-secondary" data-gen-pass="create_password" title="Generar contraseña aleatoria" style="white-space:nowrap;">
                            Generar
                        </button>
                    </div>
                </div>

                <div class="filter-group">
                    <label for="rol">Rol</label>
                    <select id="rol" name="rol" class="form-control">
                        <option value="asesora">Asesora de Admisión</option>
                        <option value="jefa">Jefa de Admisión (solo revisión)</option>
                        <option value="centria">Gestora Centria</option>
                        <option value="psicologo_centria">Psicólogo Centria</option>
                        <option value="cobranzas">Cobranzas</option>
                        <option value="director_pedagogico">Director Pedagógico (supervisión)</option>
                        <option value="coord_inicial">Coord. Pedagógica Inicial</option>
                        <option value="coord_primaria">Coord. Pedagógica Primaria</option>
                        <option value="coord_secundaria">Coord. Pedagógica Secundaria</option>
                        <option value="super_admin">Super Administrador</option>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="codigo_referido">Código de link (solo Asesora)</label>
                    <input type="text" id="codigo_referido" name="codigo_referido" class="form-control" placeholder="Ej. LPAREDES">
                </div>

                <div>
                    <button type="submit" class="btn-primary">Crear usuario</button>
                </div>
            </form>
        </section>

        <section class="card">
            <h2 style="margin-top:0; font-size:1.05rem;">Usuarios registrados</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>Usuario</th>
                            <th>Rol</th>
                            <th>Estado</th>
                            <th style="text-align:center;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usuarios as $u): ?>
                            <?php
                            $plainPass = decryptVisiblePassword($u['password_encrypted'] ?? null);
                            $userLink  = !empty($u['codigo_referido']) ? ($baseUrl . '/?ref=' . $u['codigo_referido']) : '';
                            ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($u['nombre_completo']) ?></strong></td>
                                <td><code><?= htmlspecialchars((string) ($u['username'] ?? '')) ?></code></td>
                                <td>
                                    <span class="role-pill role-<?= htmlspecialchars($u['rol']) ?>">
                                        <?= htmlspecialchars(getRoleLabel($u['rol'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?= (int) $u['activo'] === 1 ? 'badge-approved' : 'badge-rejected' ?>">
                                        <?= (int) $u['activo'] === 1 ? 'Activo' : 'Inactivo' ?>
                                    </span>
                                </td>
                                <td class="nowrap" style="text-align:center;">
                                    <div class="action-icons">
                                        <button
                                            type="button"
                                            class="btn-icon-eye view-user-btn"
                                            title="Ver detalle completo y contraseña"
                                            aria-label="Ver detalle del usuario"
                                            data-nombre="<?= htmlspecialchars($u['nombre_completo']) ?>"
                                            data-username="<?= htmlspecialchars((string) ($u['username'] ?? '')) ?>"
                                            data-email="<?= htmlspecialchars((string) ($u['email'] ?? '')) ?>"
                                            data-rol="<?= htmlspecialchars(getRoleLabel($u['rol'])) ?>"
                                            data-estado="<?= (int) $u['activo'] === 1 ? 'Activo' : 'Inactivo' ?>"
                                            data-link="<?= htmlspecialchars($userLink) ?>"
                                            data-pass="<?= htmlspecialchars((string) ($plainPass ?? '')) ?>"
                                            data-fecha="<?= htmlspecialchars(date('d/m/Y H:i', strtotime($u['created_at']))) ?>"
                                        >
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                                <circle cx="12" cy="12" r="3"/>
                                            </svg>
                                        </button>

                                        <button
                                            type="button"
                                            class="btn-icon-edit edit-user-btn"
                                            title="Editar información y contraseña"
                                            aria-label="Editar usuario"
                                            data-id="<?= (int) $u['id'] ?>"
                                            data-nombre="<?= htmlspecialchars($u['nombre_completo']) ?>"
                                            data-username="<?= htmlspecialchars((string) ($u['username'] ?? '')) ?>"
                                            data-email="<?= htmlspecialchars((string) ($u['email'] ?? '')) ?>"
                                            data-rol="<?= htmlspecialchars($u['rol']) ?>"
                                            data-ref="<?= htmlspecialchars((string) ($u['codigo_referido'] ?? '')) ?>"
                                            data-is-self="<?= (int) $u['id'] === (int) $user['id'] ? '1' : '0' ?>"
                                        >
                                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M12 20h9"/>
                                                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                                            </svg>
                                        </button>

                                        <button
                                            type="button"
                                            class="btn-secondary reset-pass-btn"
                                            title="Restablecer contraseña"
                                            aria-label="Restablecer contraseña"
                                            style="width:36px; height:36px; padding:0; justify-content:center;"
                                            data-id="<?= (int) $u['id'] ?>"
                                            data-nombre="<?= htmlspecialchars($u['nombre_completo']) ?>"
                                            data-email="<?= htmlspecialchars((string) ($u['username'] ?? $u['email'] ?? '')) ?>"
                                        >
                                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/>
                                            </svg>
                                        </button>

                                        <?php if ((int) $u['id'] !== (int) $user['id']): ?>
                                            <form method="POST" action="usuarios.php" style="display:inline;">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                                                <input type="hidden" name="action" value="toggle_active">
                                                <input type="hidden" name="target_id" value="<?= (int) $u['id'] ?>">
                                                <button type="submit" class="btn-secondary" style="padding:6px 10px; font-size:0.76rem; height:36px;">
                                                    <?= (int) $u['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <!-- MODAL VER DETALLE DE USUARIO -->
    <div class="modal-backdrop" id="viewUserModal" aria-hidden="true">
        <div class="modal-dialog" style="max-width:540px;" role="dialog" aria-modal="true" aria-labelledby="viewUserTitle">
            <div class="modal-header">
                <h3 id="viewUserTitle">Detalle del Usuario</h3>
                <button type="button" class="modal-close" data-close-view-user aria-label="Cerrar">&times;</button>
            </div>
            <div class="modal-body">
                <div class="info-list" style="grid-template-columns:1fr 1fr; gap:14px;">
                    <div class="info-item">
                        <span>Nombre completo</span>
                        <strong id="v_nombre">-</strong>
                    </div>
                    <div class="info-item">
                        <span>Rol / Estado</span>
                        <strong id="v_rol_estado">-</strong>
                    </div>
                    <div class="info-item">
                        <span>Usuario</span>
                        <strong id="v_username">-</strong>
                    </div>
                    <div class="info-item">
                        <span>Correo electrónico</span>
                        <strong id="v_email">-</strong>
                    </div>
                    <div class="info-item" style="grid-column:1 / -1;">
                        <span>Contraseña</span>
                        <div style="display:flex; align-items:center; gap:8px; margin-top:3px;">
                            <strong id="v_pass_text" style="font-family:monospace; font-size:0.95rem;">••••••••</strong>
                            <button type="button" class="btn-secondary" id="v_toggle_pass" style="padding:4px 10px; font-size:0.76rem;">Ver</button>
                            <button type="button" class="btn-secondary" id="v_copy_pass" style="padding:4px 10px; font-size:0.76rem;">Copiar</button>
                        </div>
                    </div>
                    <div class="info-item" style="grid-column:1 / -1;" id="v_link_wrap">
                        <span>Enlace personalizado para PPFF</span>
                        <div style="display:flex; align-items:center; gap:8px; margin-top:3px;">
                            <code id="v_link_text" style="font-size:0.8rem; word-break:break-all;">-</code>
                            <button type="button" class="btn-secondary" id="v_copy_link" style="padding:4px 10px; font-size:0.76rem; flex-shrink:0;">Copiar</button>
                        </div>
                    </div>
                    <div class="info-item">
                        <span>Fecha de creación</span>
                        <strong id="v_fecha">-</strong>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-secondary" data-close-view-user>Cerrar</button>
            </div>
        </div>
    </div>

    <!-- MODAL EDITAR USUARIO -->
    <div class="modal-backdrop" id="editUserModal" aria-hidden="true">
        <div class="modal-dialog" style="max-width:540px;" role="dialog" aria-modal="true" aria-labelledby="editUserTitle">
            <div class="modal-header">
                <h3 id="editUserTitle">Editar Usuario</h3>
                <button type="button" class="modal-close" data-close-edit-user aria-label="Cerrar">&times;</button>
            </div>
            <form method="POST" action="usuarios.php">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                    <input type="hidden" name="action" value="edit_user">
                    <input type="hidden" name="target_id" id="edit_target_id" value="">

                    <div class="filter-group" style="margin-bottom:12px;">
                        <label for="edit_nombre">Nombre completo</label>
                        <input type="text" id="edit_nombre" name="nombre_completo" class="form-control" required>
                    </div>

                    <div class="detail-grid" style="margin-bottom:12px;">
                        <div class="filter-group">
                            <label for="edit_username">Usuario *</label>
                            <input type="text" id="edit_username" name="username" class="form-control" required>
                        </div>
                        <div class="filter-group">
                            <label for="edit_email">Correo electrónico (opcional)</label>
                            <input type="email" id="edit_email" name="email" class="form-control">
                        </div>
                    </div>

                    <div class="detail-grid" style="margin-bottom:12px;">
                        <div class="filter-group">
                            <label for="edit_rol">Rol</label>
                            <select id="edit_rol" name="rol" class="form-control">
                                <option value="asesora">Asesora de Admisión</option>
                                <option value="jefa">Jefa de Admisión</option>
                                <option value="centria">Gestora Centria</option>
                                <option value="psicologo_centria">Psicólogo Centria</option>
                                <option value="cobranzas">Cobranzas</option>
                                <option value="director_pedagogico">Director Pedagógico (supervisión)</option>
                                <option value="coord_inicial">Coord. Pedagógica Inicial</option>
                                <option value="coord_primaria">Coord. Pedagógica Primaria</option>
                                <option value="coord_secundaria">Coord. Pedagógica Secundaria</option>
                                <option value="super_admin">Super Administrador</option>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label for="edit_ref">Código de link (Asesora)</label>
                            <input type="text" id="edit_ref" name="codigo_referido" class="form-control" placeholder="Ej. MLOPEZ">
                        </div>
                    </div>

                    <div class="filter-group">
                        <label for="edit_new_password">Nueva contraseña (dejar vacío para mantener la actual)</label>
                        <div style="display:flex; gap:6px;">
                            <input type="text" id="edit_new_password" name="new_password" class="form-control" placeholder="Opcional: escriba o genere una nueva">
                            <button type="button" class="btn-secondary" data-gen-pass="edit_new_password" style="white-space:nowrap;">
                                Generar nueva
                            </button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" data-close-edit-user>Cancelar</button>
                    <button type="submit" class="btn-primary">Guardar cambios</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL RESTABLECER CONTRASEÑA -->
    <div class="modal-backdrop" id="resetPassModal" aria-hidden="true">
        <div class="modal-dialog" style="max-width:460px;" role="dialog" aria-modal="true" aria-labelledby="resetPassTitle">
            <div class="modal-header">
                <h3 id="resetPassTitle">Restablecer Contraseña</h3>
                <button type="button" class="modal-close" data-close-reset-pass aria-label="Cerrar">&times;</button>
            </div>
            <form method="POST" action="usuarios.php">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="target_id" id="reset_target_id" value="">

                    <p style="margin-top:0; font-size:0.88rem; color:var(--cs-text-muted);">
                        Usuario: <strong id="reset_user_label" style="color:var(--cs-text);">-</strong>
                    </p>

                    <div class="filter-group">
                        <label for="reset_password_value">Nueva contraseña</label>
                        <div style="display:flex; gap:6px;">
                            <input type="text" id="reset_password_value" name="reset_password_value" class="form-control" placeholder="Mínimo 6 caracteres" required>
                            <button type="button" class="btn-secondary" data-gen-pass="reset_password_value" style="white-space:nowrap;">
                                Generar
                            </button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" data-close-reset-pass>Cancelar</button>
                    <button type="submit" class="btn-primary">Restablecer contraseña</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function generatePassword(len = 10) {
            const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$';
            let out = '';
            for (let i = 0; i < len; i++) {
                out += chars.charAt(Math.floor(Math.random() * chars.length));
            }
            return out;
        }

        document.querySelectorAll('[data-gen-pass]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const target = document.getElementById(btn.dataset.genPass);
                if (target) {
                    target.value = generatePassword(10);
                    target.focus();
                }
            });
        });

        // Modal Ver Detalle de Usuario
        const viewUserModal = document.getElementById('viewUserModal');
        const vPassText = document.getElementById('v_pass_text');
        const vTogglePass = document.getElementById('v_toggle_pass');
        const vCopyPass = document.getElementById('v_copy_pass');
        const vLinkWrap = document.getElementById('v_link_wrap');
        const vLinkText = document.getElementById('v_link_text');
        const vCopyLink = document.getElementById('v_copy_link');
        let currentModalPass = '';

        document.querySelectorAll('.view-user-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const d = btn.dataset;
                document.getElementById('v_nombre').textContent = d.nombre;
                document.getElementById('v_rol_estado').textContent = `${d.rol} · ${d.estado}`;
                document.getElementById('v_username').textContent = d.username || '-';
                document.getElementById('v_email').textContent = d.email || 'No registrado';
                document.getElementById('v_fecha').textContent = d.fecha;

                currentModalPass = d.pass || '';
                if (currentModalPass !== '') {
                    vPassText.textContent = '••••••••';
                    vPassText.dataset.visible = '0';
                    vTogglePass.textContent = 'Ver';
                    vTogglePass.style.display = 'inline-flex';
                    vCopyPass.style.display = 'inline-flex';
                } else {
                    vPassText.textContent = 'No registrada (edite para generar)';
                    vTogglePass.style.display = 'none';
                    vCopyPass.style.display = 'none';
                }

                if (d.link) {
                    vLinkWrap.style.display = 'block';
                    vLinkText.textContent = d.link;
                } else {
                    vLinkWrap.style.display = 'none';
                }

                viewUserModal.classList.add('open');
            });
        });

        vTogglePass.addEventListener('click', () => {
            const isVis = vPassText.dataset.visible === '1';
            vPassText.textContent = isVis ? '••••••••' : currentModalPass;
            vPassText.dataset.visible = isVis ? '0' : '1';
            vTogglePass.textContent = isVis ? 'Ver' : 'Ocultar';
        });

        vCopyPass.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(currentModalPass);
                vCopyPass.textContent = '¡Copiado!';
                setTimeout(() => { vCopyPass.textContent = 'Copiar'; }, 1400);
            } catch {
                alert('Contraseña: ' + currentModalPass);
            }
        });

        vCopyLink.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(vLinkText.textContent);
                vCopyLink.textContent = '¡Copiado!';
                setTimeout(() => { vCopyLink.textContent = 'Copiar'; }, 1400);
            } catch {
                alert('Enlace: ' + vLinkText.textContent);
            }
        });

        document.querySelectorAll('[data-close-view-user]').forEach((btn) => {
            btn.addEventListener('click', () => viewUserModal.classList.remove('open'));
        });

        viewUserModal.addEventListener('click', (e) => {
            if (e.target === viewUserModal) {
                viewUserModal.classList.remove('open');
            }
        });

        const editUserModal = document.getElementById('editUserModal');
        const editRolSelect = document.getElementById('edit_rol');
        document.querySelectorAll('.edit-user-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const d = btn.dataset;
                document.getElementById('edit_target_id').value = d.id;
                document.getElementById('edit_nombre').value = d.nombre;
                document.getElementById('edit_username').value = d.username || '';
                document.getElementById('edit_email').value = d.email || '';
                editRolSelect.value = d.rol;
                document.getElementById('edit_ref').value = d.ref || '';
                document.getElementById('edit_new_password').value = '';
                editRolSelect.style.pointerEvents = d.isSelf === '1' ? 'none' : 'auto';
                editRolSelect.style.opacity = d.isSelf === '1' ? '0.65' : '1';
                editUserModal.classList.add('open');
            });
        });

        document.querySelectorAll('[data-close-edit-user]').forEach((btn) => {
            btn.addEventListener('click', () => editUserModal.classList.remove('open'));
        });

        editUserModal.addEventListener('click', (e) => {
            if (e.target === editUserModal) {
                editUserModal.classList.remove('open');
            }
        });

        // Modal Restablecer Contraseña
        const resetPassModal = document.getElementById('resetPassModal');
        document.querySelectorAll('.reset-pass-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const d = btn.dataset;
                document.getElementById('reset_target_id').value = d.id;
                document.getElementById('reset_user_label').textContent = `${d.nombre} (${d.email})`;
                document.getElementById('reset_password_value').value = generatePassword(10);
                resetPassModal.classList.add('open');
            });
        });

        document.querySelectorAll('[data-close-reset-pass]').forEach((btn) => {
            btn.addEventListener('click', () => resetPassModal.classList.remove('open'));
        });

        resetPassModal.addEventListener('click', (e) => {
            if (e.target === resetPassModal) {
                resetPassModal.classList.remove('open');
            }
        });
    </script>
</body>
</html>
