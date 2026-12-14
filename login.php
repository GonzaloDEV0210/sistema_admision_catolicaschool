<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($u = currentUser()) {
    header('Location: ' . getHomeUrlForRole($u['rol']));
    exit;
}

$error = '';
$usuarioInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Sesión expirada. Por favor recargue la página e intente nuevamente.';
    } else {
        $usuarioInput = trim((string) ($_POST['usuario'] ?? $_POST['email'] ?? ''));
        $password     = (string) ($_POST['password'] ?? '');

        if ($usuarioInput === '' || $password === '') {
            $error = 'Ingrese su usuario y contraseña.';
        } else {
            try {
                $pdo = getDbConnection();
                $stmt = $pdo->prepare(
                    'SELECT id, nombre_completo, username, email, password_hash, rol, codigo_referido, activo
                     FROM usuarios
                     WHERE username = :ident OR email = :ident2
                     LIMIT 1'
                );
                $stmt->execute([':ident' => $usuarioInput, ':ident2' => $usuarioInput]);
                $user = $stmt->fetch();

                if (!$user || !password_verify($password, $user['password_hash'])) {
                    $error = 'Usuario o contraseña incorrectos.';
                } elseif ((int) $user['activo'] !== 1) {
                    $error = 'Su usuario se encuentra desactivado. Contacte al Super Administrador.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['usuario'] = [
                        'id'              => (int) $user['id'],
                        'nombre_completo' => $user['nombre_completo'],
                        'username'        => $user['username'],
                        'email'           => $user['email'],
                        'rol'             => $user['rol'],
                        'codigo_referido' => $user['codigo_referido'],
                    ];
                    header('Location: ' . getHomeUrlForRole($user['rol']));
                    exit;
                }
            } catch (Throwable $e) {
                $error = 'No se pudo conectar con la base de datos. Verifique que MySQL esté activo y schema.sql importado.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso Interno | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="assets/logo/ICON.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/panel.css?v=3">
</head>
<body class="login-page">
    <div class="brand-ribbon"></div>

    <div class="login-wrap">
        <div class="login-card">
            <img src="assets/logo/LOGO HORIZONTAL AZUL.png" alt="Católica School" class="login-logo">
            <h1 class="login-title">Sistema de Admisión</h1>
            <p class="login-sub">Acceso interno para Asesoras, Jefa de Admisión y Administración</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="login.php" data-loading-title="Verificando acceso..." data-loading-msg="Validando credenciales e iniciando sesión." novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">

                <div class="login-field">
                    <label for="usuario">Usuario</label>
                    <input type="text" id="usuario" name="usuario" class="form-control" value="<?= htmlspecialchars($usuarioInput) ?>" placeholder="Ej. admin, mlopez, coord.primaria" required autofocus>
                </div>

                <div class="login-field">
                    <label for="password">Contraseña</label>
                    <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required>
                </div>

                <button type="submit" class="btn-primary" style="width:100%; justify-content:center; padding:12px;">
                    Ingresar al Sistema
                </button>
            </form>

            <div class="demo-accounts">
                <strong>Usuarios de prueba (clave: <code>Catolica2026!</code>):</strong><br>
                • <strong>Super Admin:</strong> <code>admin</code><br>
                • <strong>Jefa (solo lectura):</strong> <code>jefa.admision</code><br>
                • <strong>Asesoras:</strong> <code>mlopez</code> · <code>valeria.torres</code><br>
                • <strong>Centria:</strong> <code>centria</code> (Nicole) · <code>ana.perez</code> · <code>carlos.ruiz</code><br>
                • <strong>Cobranzas:</strong> <code>cobranzas</code><br>
                • <strong>Pedagógico:</strong> <code>director.pedagogico</code> · <code>coord.inicial</code> · <code>coord.primaria</code> · <code>coord.secundaria</code>
            </div>
        </div>
    </div>
    <script src="assets/js/panel_loader.js"></script>
</body>
</html>
