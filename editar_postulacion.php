<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireLogin();
if (isJefa($user)) {
    http_response_code(403);
    exit('El perfil de Jefa de Admisión es solo de revisión y verificación.');
}

$activePage = 'panel';
$pdo = getDbConnection();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) {
    header('Location: panel.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM postulaciones WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$postulacion = $stmt->fetch();

if (!$postulacion) {
    http_response_code(404);
    exit('Postulación no encontrada.');
}

if (!canManagePostulacion($user, $postulacion)) {
    http_response_code(403);
    exit('No tiene permisos para editar esta postulación.');
}

$flashSuccess = '';
$flashError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token de seguridad inválido. Recargue la página.';
    } else {
        $pNombres   = trim((string) ($_POST['postulante_nombres'] ?? ''));
        $pApellidos = trim((string) ($_POST['postulante_apellidos'] ?? ''));
        $pTipoDoc   = trim((string) ($_POST['postulante_tipo_doc'] ?? 'DNI'));
        $pNumDoc    = trim((string) ($_POST['postulante_num_doc'] ?? ''));
        $pFechaNac  = trim((string) ($_POST['postulante_fecha_nac'] ?? ''));
        $pGenero    = ($_POST['postulante_genero'] ?? 'M') === 'F' ? 'F' : 'M';
        $nivel      = trim((string) ($_POST['nivel_postulacion'] ?? ''));
        $grado      = trim((string) ($_POST['grado_postulacion'] ?? ''));
        $anio       = (int) ($_POST['anio_lectivo'] ?? 2027);
        $proviene   = ($_POST['proviene_otro_colegio'] ?? 'Si') === 'No' ? 'No' : 'Si';
        $colegio    = trim((string) ($_POST['colegio_procedencia'] ?? ''));

        $ppffPar    = trim((string) ($_POST['ppff_parentesco'] ?? 'Apoderado'));
        $ppffNom    = trim((string) ($_POST['ppff_nombres'] ?? ''));
        $ppffApe    = trim((string) ($_POST['ppff_apellidos'] ?? ''));
        $ppffTDoc   = trim((string) ($_POST['ppff_tipo_doc'] ?? 'DNI'));
        $ppffNDoc   = trim((string) ($_POST['ppff_num_doc'] ?? ''));
        $ppffCel    = trim((string) ($_POST['ppff_celular'] ?? ''));
        $ppffEmail  = trim((string) ($_POST['ppff_email'] ?? ''));
        $ppffDist   = trim((string) ($_POST['ppff_distrito'] ?? ''));
        $padreNom   = trim((string) ($_POST['padre_nombres'] ?? ''));
        $padreApe   = trim((string) ($_POST['padre_apellidos'] ?? ''));
        $padreCel   = trim((string) ($_POST['padre_celular'] ?? ''));
        $padreEmail = trim((string) ($_POST['padre_email'] ?? ''));
        $madreNom   = trim((string) ($_POST['madre_nombres'] ?? ''));
        $madreApe   = trim((string) ($_POST['madre_apellidos'] ?? ''));
        $madreCel   = trim((string) ($_POST['madre_celular'] ?? ''));
        $madreEmail = trim((string) ($_POST['madre_email'] ?? ''));
        $sitLab     = trim((string) ($_POST['situacion_laboral'] ?? 'Planilla'));
        $hermanos   = ($_POST['tiene_hermanos'] ?? 'No') === 'Si' ? 'Si' : 'No';
        $obs        = trim((string) ($_POST['observaciones'] ?? ''));

        if ($pNombres === '' || $pApellidos === '' || $pNumDoc === '' || $pFechaNac === '' || $nivel === '' || $grado === ''
            || $ppffNom === '' || $ppffApe === '' || $ppffNDoc === '' || $ppffCel === '' || $ppffEmail === '') {
            $flashError = 'Por favor complete todos los campos obligatorios.';
        } elseif (!filter_var($ppffEmail, FILTER_VALIDATE_EMAIL)) {
            $flashError = 'El correo electrónico del padre o apoderado no es válido.';
        } else {
            // Recalcular estado automático por si cambió el nivel/grado
            $simulada = array_merge($postulacion, [
                'nivel_postulacion' => $nivel,
                'grado_postulacion' => $grado,
            ]);
            $nuevoEstado = calcularEstadoAutomatico($simulada);

            $upd = $pdo->prepare(
                'UPDATE postulaciones SET
                    postulante_nombres = :p_nom,
                    postulante_apellidos = :p_ape,
                    postulante_tipo_doc = :p_tdoc,
                    postulante_num_doc = :p_ndoc,
                    postulante_fecha_nac = :p_fnac,
                    postulante_genero = :p_gen,
                    nivel_postulacion = :nivel,
                    grado_postulacion = :grado,
                    anio_lectivo = :anio,
                    proviene_otro_colegio = :proviene,
                    colegio_procedencia = :colegio,
                    ppff_parentesco = :ppff_par,
                    ppff_nombres = :ppff_nom,
                    ppff_apellidos = :ppff_ape,
                    ppff_tipo_doc = :ppff_tdoc,
                    ppff_num_doc = :ppff_ndoc,
                    ppff_celular = :ppff_cel,
                    ppff_email = :ppff_email,
                    ppff_distrito = :ppff_dist,
                    padre_nombres = :padre_nom,
                    padre_apellidos = :padre_ape,
                    padre_celular = :padre_cel,
                    padre_email = :padre_email,
                    madre_nombres = :madre_nom,
                    madre_apellidos = :madre_ape,
                    madre_celular = :madre_cel,
                    madre_email = :madre_email,
                    situacion_laboral = :sit_lab,
                    tiene_hermanos = :hermanos,
                    observaciones = :obs,
                    estado = :estado
                 WHERE id = :id'
            );
            $upd->execute([
                ':p_nom'     => $pNombres,
                ':p_ape'     => $pApellidos,
                ':p_tdoc'    => in_array($pTipoDoc, ['DNI', 'CE', 'PASAPORTE'], true) ? $pTipoDoc : 'DNI',
                ':p_ndoc'    => $pNumDoc,
                ':p_fnac'    => $pFechaNac,
                ':p_gen'     => $pGenero,
                ':nivel'     => in_array($nivel, ['Inicial', 'Primaria', 'Secundaria'], true) ? $nivel : 'Primaria',
                ':grado'     => $grado,
                ':anio'      => $anio > 2020 ? $anio : 2027,
                ':proviene'  => $proviene,
                ':colegio'   => ($proviene === 'Si' && $colegio !== '') ? $colegio : null,
                ':ppff_par'  => in_array($ppffPar, ['Padre', 'Madre', 'Apoderado'], true) ? $ppffPar : 'Apoderado',
                ':ppff_nom'  => $ppffNom,
                ':ppff_ape'  => $ppffApe,
                ':ppff_tdoc' => in_array($ppffTDoc, ['DNI', 'CE', 'PASAPORTE'], true) ? $ppffTDoc : 'DNI',
                ':ppff_ndoc' => $ppffNDoc,
                ':ppff_cel'  => $ppffCel,
                ':ppff_email'=> $ppffEmail,
                ':ppff_dist' => $ppffDist !== '' ? $ppffDist : null,
                ':padre_nom' => $padreNom !== '' ? $padreNom : null,
                ':padre_ape' => $padreApe !== '' ? $padreApe : null,
                ':padre_cel' => $padreCel !== '' ? $padreCel : null,
                ':padre_email' => $padreEmail !== '' ? $padreEmail : null,
                ':madre_nom' => $madreNom !== '' ? $madreNom : null,
                ':madre_ape' => $madreApe !== '' ? $madreApe : null,
                ':madre_cel' => $madreCel !== '' ? $madreCel : null,
                ':madre_email' => $madreEmail !== '' ? $madreEmail : null,
                ':sit_lab'   => in_array($sitLab, ['Planilla', 'RXH', 'Ambos', 'Otro'], true) ? $sitLab : 'Planilla',
                ':hermanos'  => $hermanos,
                ':obs'       => $obs !== '' ? $obs : null,
                ':estado'    => $nuevoEstado,
                ':id'        => $id,
            ]);

            $flashSuccess = 'Datos del postulante y del padre/apoderado actualizados correctamente.';
            $stmt->execute([':id' => $id]);
            $postulacion = $stmt->fetch();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?> | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="assets/logo/ICON.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/panel.css?v=3">
</head>
<body>
    <?php require __DIR__ . '/includes/navbar.php'; ?>

    <main class="panel-container">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:16px;">
            <div>
                <a href="panel.php" class="btn-secondary" style="margin-bottom:8px;">&larr; Volver al listado</a>
                <h1 style="margin:4px 0 0; font-size:1.35rem;">
                    Editar Datos — <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?>
                </h1>
            </div>
            <a href="postulacion_detalle.php?id=<?= (int) $postulacion['id'] ?>" class="btn-secondary">Ver ficha completa</a>
        </div>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($flashError) ?></div>
        <?php endif; ?>

        <form method="POST" action="editar_postulacion.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int) $postulacion['id'] ?>">

            <section class="card">
                <h2 style="margin-top:0; font-size:1.05rem;">Datos del Postulante (Estudiante)</h2>
                <div class="detail-grid">
                    <div class="filter-group">
                        <label for="postulante_nombres">Nombres completos *</label>
                        <input type="text" id="postulante_nombres" name="postulante_nombres" class="form-control" value="<?= htmlspecialchars($postulacion['postulante_nombres']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="postulante_apellidos">Apellidos completos *</label>
                        <input type="text" id="postulante_apellidos" name="postulante_apellidos" class="form-control" value="<?= htmlspecialchars($postulacion['postulante_apellidos']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="postulante_tipo_doc">Tipo de documento *</label>
                        <select id="postulante_tipo_doc" name="postulante_tipo_doc" class="form-control">
                            <option value="DNI" <?= $postulacion['postulante_tipo_doc'] === 'DNI' ? 'selected' : '' ?>>DNI</option>
                            <option value="CE" <?= $postulacion['postulante_tipo_doc'] === 'CE' ? 'selected' : '' ?>>Carné de Extranjería</option>
                            <option value="PASAPORTE" <?= $postulacion['postulante_tipo_doc'] === 'PASAPORTE' ? 'selected' : '' ?>>Pasaporte</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="postulante_num_doc">Número de documento *</label>
                        <input type="text" id="postulante_num_doc" name="postulante_num_doc" class="form-control" value="<?= htmlspecialchars($postulacion['postulante_num_doc']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="postulante_fecha_nac">Fecha de nacimiento *</label>
                        <input type="date" id="postulante_fecha_nac" name="postulante_fecha_nac" class="form-control" value="<?= htmlspecialchars($postulacion['postulante_fecha_nac']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="postulante_genero">Género *</label>
                        <select id="postulante_genero" name="postulante_genero" class="form-control">
                            <option value="M" <?= $postulacion['postulante_genero'] === 'M' ? 'selected' : '' ?>>Masculino</option>
                            <option value="F" <?= $postulacion['postulante_genero'] === 'F' ? 'selected' : '' ?>>Femenino</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="nivel_postulacion">Nivel *</label>
                        <select id="nivel_postulacion" name="nivel_postulacion" class="form-control" required>
                            <option value="Inicial" <?= $postulacion['nivel_postulacion'] === 'Inicial' ? 'selected' : '' ?>>Inicial</option>
                            <option value="Primaria" <?= $postulacion['nivel_postulacion'] === 'Primaria' ? 'selected' : '' ?>>Primaria</option>
                            <option value="Secundaria" <?= $postulacion['nivel_postulacion'] === 'Secundaria' ? 'selected' : '' ?>>Secundaria</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="grado_postulacion">Grado *</label>
                        <select id="grado_postulacion" name="grado_postulacion" class="form-control" required></select>
                    </div>
                    <div class="filter-group">
                        <label for="anio_lectivo">Año lectivo *</label>
                        <select id="anio_lectivo" name="anio_lectivo" class="form-control">
                            <option value="2026" <?= (int) $postulacion['anio_lectivo'] === 2026 ? 'selected' : '' ?>>2026</option>
                            <option value="2027" <?= (int) $postulacion['anio_lectivo'] === 2027 ? 'selected' : '' ?>>2027</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="proviene_otro_colegio">¿Proviene de otro colegio?</label>
                        <select id="proviene_otro_colegio" name="proviene_otro_colegio" class="form-control">
                            <option value="Si" <?= $postulacion['proviene_otro_colegio'] === 'Si' ? 'selected' : '' ?>>Sí</option>
                            <option value="No" <?= $postulacion['proviene_otro_colegio'] === 'No' ? 'selected' : '' ?>>No</option>
                        </select>
                    </div>
                    <div class="filter-group" style="grid-column: 1 / -1;">
                        <label for="colegio_procedencia">Colegio o nido de procedencia</label>
                        <input type="text" id="colegio_procedencia" name="colegio_procedencia" class="form-control" value="<?= htmlspecialchars((string) ($postulacion['colegio_procedencia'] ?? '')) ?>">
                    </div>
                </div>
            </section>

            <section class="card">
                <h2 style="margin-top:0; font-size:1.05rem;">Datos del Padre, Madre o Apoderado (PPFF)</h2>
                <div class="detail-grid">
                    <div class="filter-group">
                        <label for="ppff_parentesco">Parentesco *</label>
                        <select id="ppff_parentesco" name="ppff_parentesco" class="form-control">
                            <option value="Madre" <?= $postulacion['ppff_parentesco'] === 'Madre' ? 'selected' : '' ?>>Madre</option>
                            <option value="Padre" <?= $postulacion['ppff_parentesco'] === 'Padre' ? 'selected' : '' ?>>Padre</option>
                            <option value="Apoderado" <?= $postulacion['ppff_parentesco'] === 'Apoderado' ? 'selected' : '' ?>>Apoderado</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="ppff_distrito">Distrito</label>
                        <input type="text" id="ppff_distrito" name="ppff_distrito" class="form-control" value="<?= htmlspecialchars((string) ($postulacion['ppff_distrito'] ?? '')) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="ppff_nombres">Nombres completos *</label>
                        <input type="text" id="ppff_nombres" name="ppff_nombres" class="form-control" value="<?= htmlspecialchars($postulacion['ppff_nombres']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="ppff_apellidos">Apellidos completos *</label>
                        <input type="text" id="ppff_apellidos" name="ppff_apellidos" class="form-control" value="<?= htmlspecialchars($postulacion['ppff_apellidos']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="ppff_tipo_doc">Tipo de documento *</label>
                        <select id="ppff_tipo_doc" name="ppff_tipo_doc" class="form-control">
                            <option value="DNI" <?= $postulacion['ppff_tipo_doc'] === 'DNI' ? 'selected' : '' ?>>DNI</option>
                            <option value="CE" <?= $postulacion['ppff_tipo_doc'] === 'CE' ? 'selected' : '' ?>>Carné de Extranjería</option>
                            <option value="PASAPORTE" <?= $postulacion['ppff_tipo_doc'] === 'PASAPORTE' ? 'selected' : '' ?>>Pasaporte</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="ppff_num_doc">Número de documento *</label>
                        <input type="text" id="ppff_num_doc" name="ppff_num_doc" class="form-control" value="<?= htmlspecialchars($postulacion['ppff_num_doc']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="ppff_celular">Celular / WhatsApp *</label>
                        <input type="text" id="ppff_celular" name="ppff_celular" class="form-control" value="<?= htmlspecialchars($postulacion['ppff_celular']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="ppff_email">Correo electrónico *</label>
                        <input type="email" id="ppff_email" name="ppff_email" class="form-control" value="<?= htmlspecialchars($postulacion['ppff_email']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="padre_nombres">Nombres del Padre</label>
                        <input type="text" id="padre_nombres" name="padre_nombres" class="form-control" value="<?= htmlspecialchars((string) ($postulacion['padre_nombres'] ?? '')) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="padre_apellidos">Apellidos del Padre</label>
                        <input type="text" id="padre_apellidos" name="padre_apellidos" class="form-control" value="<?= htmlspecialchars((string) ($postulacion['padre_apellidos'] ?? '')) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="padre_celular">Celular del Padre</label>
                        <input type="text" id="padre_celular" name="padre_celular" class="form-control" value="<?= htmlspecialchars((string) ($postulacion['padre_celular'] ?? '')) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="padre_email">Correo del Padre</label>
                        <input type="email" id="padre_email" name="padre_email" class="form-control" value="<?= htmlspecialchars((string) ($postulacion['padre_email'] ?? '')) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="madre_nombres">Nombres de la Madre</label>
                        <input type="text" id="madre_nombres" name="madre_nombres" class="form-control" value="<?= htmlspecialchars((string) ($postulacion['madre_nombres'] ?? '')) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="madre_apellidos">Apellidos de la Madre</label>
                        <input type="text" id="madre_apellidos" name="madre_apellidos" class="form-control" value="<?= htmlspecialchars((string) ($postulacion['madre_apellidos'] ?? '')) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="madre_celular">Celular de la Madre</label>
                        <input type="text" id="madre_celular" name="madre_celular" class="form-control" value="<?= htmlspecialchars((string) ($postulacion['madre_celular'] ?? '')) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="madre_email">Correo de la Madre</label>
                        <input type="email" id="madre_email" name="madre_email" class="form-control" value="<?= htmlspecialchars((string) ($postulacion['madre_email'] ?? '')) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="situacion_laboral">Situación laboral</label>
                        <select id="situacion_laboral" name="situacion_laboral" class="form-control">
                            <option value="Planilla" <?= $postulacion['situacion_laboral'] === 'Planilla' ? 'selected' : '' ?>>Planilla</option>
                            <option value="RXH" <?= $postulacion['situacion_laboral'] === 'RXH' ? 'selected' : '' ?>>RXH</option>
                            <option value="Ambos" <?= $postulacion['situacion_laboral'] === 'Ambos' ? 'selected' : '' ?>>Ambos</option>
                            <option value="Otro" <?= $postulacion['situacion_laboral'] === 'Otro' ? 'selected' : '' ?>>Otro</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="tiene_hermanos">¿Tiene hermanos en el colegio?</label>
                        <select id="tiene_hermanos" name="tiene_hermanos" class="form-control">
                            <option value="No" <?= $postulacion['tiene_hermanos'] === 'No' ? 'selected' : '' ?>>No</option>
                            <option value="Si" <?= $postulacion['tiene_hermanos'] === 'Si' ? 'selected' : '' ?>>Sí</option>
                        </select>
                    </div>
                    <div class="filter-group" style="grid-column: 1 / -1;">
                        <label for="observaciones">Observaciones del PPFF</label>
                        <textarea id="observaciones" name="observaciones" class="form-control" rows="2"><?= htmlspecialchars((string) ($postulacion['observaciones'] ?? '')) ?></textarea>
                    </div>
                </div>

                <div style="margin-top:18px; display:flex; gap:10px;">
                    <button type="submit" class="btn-primary">Guardar correcciones</button>
                    <a href="panel.php" class="btn-secondary">Cancelar</a>
                </div>
            </section>
        </form>
    </main>

    <script>
        const GRADOS = {
            Inicial: ['3 años', '4 años', '5 años'],
            Primaria: ['1° Primaria', '2° Primaria', '3° Primaria', '4° Primaria', '5° Primaria', '6° Primaria'],
            Secundaria: ['1° Secundaria', '2° Secundaria', '3° Secundaria', '4° Secundaria', '5° Secundaria']
        };
        const nivelSel = document.getElementById('nivel_postulacion');
        const gradoSel = document.getElementById('grado_postulacion');
        const initialGrado = <?= json_encode($postulacion['grado_postulacion']) ?>;

        function populateGrados(nivel, selected = '') {
            gradoSel.innerHTML = '';
            (GRADOS[nivel] || []).forEach((g) => {
                const opt = document.createElement('option');
                opt.value = g;
                opt.textContent = g;
                if (g === selected) opt.selected = true;
                gradoSel.appendChild(opt);
            });
        }

        populateGrados(nivelSel.value, initialGrado);
        nivelSel.addEventListener('change', () => populateGrados(nivelSel.value));
    </script>
</body>
</html>
