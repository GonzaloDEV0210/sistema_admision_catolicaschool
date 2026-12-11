<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($u = currentUser()) {
    header('Location: ' . getHomeUrlForRole($u['rol']));
    exit;
}

$error = '';
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Sesión expirada. Por favor recargue la página e intente nuevamente.';
    } else {
        $emailInput = trim((string) ($_POST['email'] ?? ''));
        $password   = (string) ($_POST['password'] ?? '');

        if ($emailInput === '' || $password === '') {
            $error = 'Ingrese su correo institucional y contraseña.';
        } else {
            try {
                $pdo = getDbConnection();
                $stmt = $pdo->prepare(
                    'SELECT id, nombre_completo, email, password_hash, rol, codigo_referido, activo
                     FROM usuarios
                     WHERE email = :email
                     LIMIT 1'
                );
                $stmt->execute([':email' => $emailInput]);
                $user = $stmt->fetch();

                if (!$user || !password_verify($password, $user['password_hash'])) {
                    $error = 'Correo o contraseña incorrectos.';
                } elseif ((int) $user['activo'] !== 1) {
                    $error = 'Su usuario se encuentra desactivado. Contacte al Super Administrador.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['usuario'] = [
                        'id'              => (int) $user['id'],
                        'nombre_completo' => $user['nombre_completo'],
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
                    <label for="email">Correo electrónico</label>
                    <input type="email" id="email" name="email" class="form-control" value="<?= htmlspecialchars($emailInput) ?>" placeholder="usuario@catolicaschool.edu.pe" required autofocus>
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
                • <strong>Super Admin:</strong> admin@catolicaschool.edu.pe<br>
                • <strong>Jefa (solo lectura):</strong> jefa.admision@catolicaschool.edu.pe<br>
                • <strong>Asesora 1 (MLOPEZ):</strong> correoprueba3@colegiolacatolica.edu.pe<br>
                • <strong>Asesora 2 (VTORRES):</strong> valeria.torres@catolicaschool.edu.pe<br>
                • <strong>Gestora Centria (Nicole Ismodes):</strong> centria@catolicaschool.edu.pe<br>
                • <strong>Psicólogo Centria:</strong> ana.perez@centria.pe<br>
                • <strong>Cobranzas:</strong> cobranzas@catolicaschool.edu.pe
            </div>
        </div>
    </div>
    <script src="assets/js/panel_loader.js"></script>
</body>
</html>
