<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/drive_client.php';
require_once __DIR__ . '/includes/pdf_generator.php';
require_once __DIR__ . '/includes/centria_ficha_schema.php';

$user = requireRole(['centria', 'psicologo_centria', 'super_admin']);
$activePage = 'centria';
$pdo = getDbConnection();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) {
    header('Location: centria_panel.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM postulaciones WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$postulacion = $stmt->fetch();

if (!$postulacion) {
    http_response_code(404);
    exit('Postulación no encontrada.');
}

$stmtEv = $pdo->prepare('SELECT * FROM centria_evaluaciones WHERE postulacion_id = :pid LIMIT 1');
$stmtEv->execute([':pid' => $id]);
$evaluacion = $stmtEv->fetch() ?: [];
$fichaSaved = !empty($evaluacion['ficha_json']) ? (json_decode((string) $evaluacion['ficha_json'], true) ?: []) : [];

$asignadoAMi = (int) ($postulacion['centria_psicologo_id'] ?? 0) === (int) $user['id'];
if (isPsicologoCentria($user) && !$asignadoAMi) {
    http_response_code(403);
    exit('Este postulante no está asignado a su agenda.');
}

$yaGenerado = !empty($evaluacion['id']) && !empty($evaluacion['generado_at']);
$noAsignadoANicole = isCentria($user) && !$asignadoAMi;
if ($noAsignadoANicole && !$yaGenerado) {
    http_response_code(403);
    exit('Para llenar esta ficha debe asignarse el postulante a usted misma en Entrevistas Centria.');
}
$bloqueadoEdicion = ($yaGenerado || $noAsignadoANicole) && !isSuperAdmin($user);

$flujo = getFlujoPorGrado($postulacion['nivel_postulacion'], $postulacion['grado_postulacion']);
$defaultModalidad = $flujo['requiere_experiencia_examen'] ? '2do_5to' : 'inicial_1ro';
$defs = getCentriaFichaDefinitions();
$edadCalc = calcEdadAniosMeses($postulacion['postulante_fecha_nac'] ?? null);

$flashSuccess = '';
$flashError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'generate_pdf') {
    if ($bloqueadoEdicion) {
        http_response_code(403);
        exit('Esta ficha ya fue emitida en PDF y no puede editarse. Solo el Super Administrador puede modificarla.');
    }
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token de seguridad inválido. Recargue la página.';
    } else {
        $pNombres   = trim((string) ($_POST['postulante_nombres'] ?? ''));
        $pApellidos = trim((string) ($_POST['postulante_apellidos'] ?? ''));
        $pNumDoc    = trim((string) ($_POST['postulante_num_doc'] ?? ''));
        $colegio    = trim((string) ($_POST['colegio_procedencia'] ?? ''));
        $ppffNom    = trim((string) ($_POST['ppff_nombres'] ?? ''));
        $ppffApe    = trim((string) ($_POST['ppff_apellidos'] ?? ''));
        $ppffCel    = trim((string) ($_POST['ppff_celular'] ?? ''));
        $ppffEmail  = trim((string) ($_POST['ppff_email'] ?? ''));
        $distrito   = trim((string) ($_POST['ppff_distrito'] ?? ''));

        $fichaInput = is_array($_POST['ficha'] ?? null) ? $_POST['ficha'] : [];
        $modalidad  = $defaultModalidad;
        $fichaInput['modalidad'] = $modalidad;

        $recTipo    = trim((string) ($_POST['recomendacion_tipo'] ?? ''));
        $recDetalle = trim((string) ($_POST['recomendacion_detalle'] ?? ''));

        if ($pNombres === '' || $pApellidos === '' || $ppffNom === '' || $ppffApe === ''
            || !in_array($recTipo, ['Recomendado', 'Recomendado con observaciones', 'No recomendado'], true)
            || $recDetalle === '') {
            $flashError = 'Complete los datos del postulante/apoderado y la recomendación final de Centria.';
        } else {
            try {
                $pdo->beginTransaction();

                $updPost = $pdo->prepare(
                    'UPDATE postulaciones SET
                        postulante_nombres = :pn,
                        postulante_apellidos = :pa,
                        postulante_num_doc = :pdoc,
                        colegio_procedencia = :col,
                        ppff_nombres = :fn,
                        ppff_apellidos = :fa,
                        ppff_celular = :fcel,
                        ppff_email = :femail,
                        ppff_distrito = :fdist
                     WHERE id = :id'
                );
                $updPost->execute([
                    ':pn'     => $pNombres,
                    ':pa'     => $pApellidos,
                    ':pdoc'   => $pNumDoc !== '' ? $pNumDoc : $postulacion['postulante_num_doc'],
                    ':col'    => $colegio !== '' ? $colegio : null,
                    ':fn'     => $ppffNom,
                    ':fa'     => $ppffApe,
                    ':fcel'   => $ppffCel !== '' ? $ppffCel : $postulacion['ppff_celular'],
                    ':femail' => $ppffEmail !== '' ? $ppffEmail : $postulacion['ppff_email'],
                    ':fdist'  => $distrito !== '' ? $distrito : null,
                    ':id'     => $id,
                ]);

                $stmt->execute([':id' => $id]);
                $postulacion = $stmt->fetch();

                // Resúmenes para compatibilidad con columnas existentes
                $qDinamica = $modalidad === 'inicial_1ro'
                    ? trim((string) ($fichaInput['s2_5_1'] ?? ''))
                    : trim((string) ($fichaInput['s3_7_1'] ?? ''));
                if ($qDinamica === '') {
                    $qDinamica = 'Con quién vive: ' . ($fichaInput['s1_con_quien_vive'] ?? '-') . '. Cuidador: ' . ($fichaInput['s1_cuidador'] ?? '-');
                }
                $qSocio = $modalidad === 'inicial_1ro'
                    ? trim((string) ($fichaInput['s2_4_1'] ?? ''))
                    : trim((string) ($fichaInput['s3_4_1'] ?? ''));
                if ($qSocio === '') {
                    $qSocio = 'Nivel de acompañamiento: ' . ($fichaInput['s4_nivel_acompanamiento'] ?? '-');
                }
                $qHabitos = $modalidad === 'inicial_1ro'
                    ? trim((string) ($fichaInput['s2_2_1'] ?? ''))
                    : trim((string) ($fichaInput['s3_1_1'] ?? ''));
                if ($qHabitos === '') {
                    $qHabitos = 'Rutina / trayectoria registrada en ficha.';
                }
                $qExpect = $modalidad === 'inicial_1ro'
                    ? trim((string) ($fichaInput['s2_6_1'] ?? ''))
                    : trim((string) ($fichaInput['s3_8_1'] ?? ''));
                if ($qExpect === '') {
                    $qExpect = 'Registrado en ficha psicopedagógica.';
                }
                $qObs = trim((string) ($fichaInput['s4_sintesis'] ?? ''));

                $pdfNombre = 'Ficha_Centria_' . $postulacion['codigo_seguimiento'] . '.pdf';
                $ahora = date('Y-m-d H:i:s');
                $fichaJson = json_encode($fichaInput, JSON_UNESCAPED_UNICODE);

                $evDataForPdf = [
                    'pregunta_dinamica_familiar' => $qDinamica,
                    'pregunta_socioemocional'    => $qSocio,
                    'pregunta_habitos_autonomia' => $qHabitos,
                    'pregunta_expectativas'      => $qExpect,
                    'pregunta_observaciones'     => $qObs,
                    'ficha_json'                 => $fichaJson,
                    'recomendacion_tipo'         => $recTipo,
                    'recomendacion_detalle'      => $recDetalle,
                    'generado_at'                => $ahora,
                ];

                $pdfBytes = buildCentriaFichaPdf($postulacion, $evDataForPdf, $user['nombre_completo']);

                $driveUrl = $evaluacion['pdf_drive_url'] ?? null;
                if (isGoogleDriveEnabled()) {
                    $driveFolder = preg_replace(
                        '/[\\\\\\/\\:\\*\\?\\"\\<\\>\\|]/',
                        '',
                        "{$postulacion['codigo_seguimiento']} - {$postulacion['postulante_apellidos']} {$postulacion['postulante_nombres']}"
                    );
                    $driveRes = uploadRawContentToGoogleDrive($pdfBytes, $pdfNombre, 'application/pdf', $driveFolder);
                    $driveUrl = $driveRes['url'];
                }

                $saveEv = $pdo->prepare(
                    'INSERT INTO centria_evaluaciones (
                        postulacion_id, evaluador_id,
                        pregunta_dinamica_familiar, pregunta_socioemocional, pregunta_habitos_autonomia,
                        pregunta_expectativas, pregunta_observaciones, ficha_json,
                        recomendacion_tipo, recomendacion_detalle,
                        pdf_drive_url, pdf_nombre, generado_at
                    ) VALUES (
                        :pid, :eid, :q1, :q2, :q3, :q4, :q5, :fj, :rt, :rd, :url, :pnom, :gen
                    ) ON DUPLICATE KEY UPDATE
                        evaluador_id = VALUES(evaluador_id),
                        pregunta_dinamica_familiar = VALUES(pregunta_dinamica_familiar),
                        pregunta_socioemocional = VALUES(pregunta_socioemocional),
                        pregunta_habitos_autonomia = VALUES(pregunta_habitos_autonomia),
                        pregunta_expectativas = VALUES(pregunta_expectativas),
                        pregunta_observaciones = VALUES(pregunta_observaciones),
                        ficha_json = VALUES(ficha_json),
                        recomendacion_tipo = VALUES(recomendacion_tipo),
                        recomendacion_detalle = VALUES(recomendacion_detalle),
                        pdf_drive_url = VALUES(pdf_drive_url),
                        pdf_nombre = VALUES(pdf_nombre),
                        generado_at = VALUES(generado_at)'
                );
                $saveEv->execute([
                    ':pid'  => $id,
                    ':eid'  => (int) $user['id'],
                    ':q1'   => $qDinamica,
                    ':q2'   => $qSocio,
                    ':q3'   => $qHabitos,
                    ':q4'   => $qExpect,
                    ':q5'   => $qObs !== '' ? $qObs : null,
                    ':fj'   => $fichaJson,
                    ':rt'   => $recTipo,
                    ':rd'   => $recDetalle,
                    ':url'  => $driveUrl,
                    ':pnom' => $pdfNombre,
                    ':gen'  => $ahora,
                ]);

                $simulada = $postulacion;
                $simulada['entrevista_centria_estado'] = 'realizada';
                $nuevoEstado = calcularEstadoAutomatico($simulada);

                $updEstado = $pdo->prepare(
                    "UPDATE postulaciones
                     SET entrevista_centria_estado = 'realizada', estado = :est
                     WHERE id = :id"
                );
                $updEstado->execute([':est' => $nuevoEstado, ':id' => $id]);

                evaluarResultadoFinalPostulacion($pdo, $id);
                $pdo->commit();

                $_SESSION['flash_success'] = 'Informe Centria PDF generado' . ($driveUrl ? ' y guardado en Google Drive' : '') . '. La entrevista quedó marcada como realizada y la ficha bloqueada.';
                header('Location: centria_panel.php');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $flashError = 'Error al generar el documento: ' . $e->getMessage();
            }
        }
    }
}

$fv = static function (string $key, string $default = '') use ($fichaSaved): string {
    return (string) ($fichaSaved[$key] ?? $default);
};
$encuestaPre = !empty($postulacion['encuesta_json']) ? (json_decode((string) $postulacion['encuesta_json'], true) ?: []) : [];
$ep = static function (string $k, string $def = '') use ($encuestaPre): string {
    return trim((string) ($encuestaPre[$k] ?? '')) !== '' ? (string) $encuestaPre[$k] : $def;
};
$fArr = static function (string $group, string $key, string $sub = 'val', string $default = '') use ($fichaSaved): string {
    return (string) ($fichaSaved[$group][$key][$sub] ?? $default);
};
$modalidadActual = $defaultModalidad;
$esInicial1ro = ($modalidadActual === 'inicial_1ro');
$fechaEntrevistaVal = $fv('fecha_entrevista', !empty($postulacion['entrevista_centria_fecha']) ? (string) $postulacion['entrevista_centria_fecha'] : date('Y-m-d'));
$padreNomFull = trim(($postulacion['padre_nombres'] ?? '') . ' ' . ($postulacion['padre_apellidos'] ?? ''));
$madreNomFull = trim(($postulacion['madre_nombres'] ?? '') . ' ' . ($postulacion['madre_apellidos'] ?? ''));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ficha Psicopedagógica Centria <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?> | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="assets/logo/ICON.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/panel.css?v=5">
    <style>
        .ficha-sec-title {
            background: #1155f0; color: #fff; padding: 10px 16px; border-radius: 10px;
            font-size: 0.95rem; font-weight: 700; margin: 0 0 16px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;
        }
        .ficha-sec-title.is-teal { background: #0f766e; }
        .ficha-sec-title.is-navy { background: #0f294a; }
        .ficha-sub-title {
            background: #e0ecff; color: #0f3b8c; padding: 7px 12px; border-radius: 8px;
            font-size: 0.85rem; font-weight: 700; margin: 16px 0 10px;
        }
        .ficha-q-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 0.85rem; }
        .ficha-q-table th { background: #0f294a; color: #fff; text-align: left; padding: 8px 10px; font-weight: 600; }
        .ficha-q-table td { border: 1px solid #e2e8f0; padding: 8px 10px; vertical-align: middle; }
        .ficha-radio-group { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        .ficha-radio-group label { display: inline-flex; align-items: center; gap: 5px; font-weight: 600; cursor: pointer; margin: 0; }
        .nivel-card { display: block; border: 1px solid #cbd5e1; border-radius: 10px; padding: 12px 14px; margin-bottom: 10px; cursor: pointer; background: #f8fafc; }
        .nivel-card:hover { border-color: #1155f0; background: #eff6ff; }
        .nivel-card input { margin-right: 8px; }
    </style>
</head>
<body>
    <?php require __DIR__ . '/includes/navbar.php'; ?>

    <main class="panel-container">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:16px;">
            <div>
                <a href="centria_panel.php" class="btn-secondary" style="margin-bottom:8px;">&larr; Volver a entrevistas Centria</a>
                <h1 style="margin:4px 0 0; font-size:1.35rem;">
                    Ficha Psicopedagógica de Admisión 2027 — <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?>
                </h1>
            </div>
            <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                <?php if (!empty($evaluacion['id'])): ?>
                    <a href="descargar_centria_pdf.php?id=<?= (int) $postulacion['id'] ?>" class="btn-primary">Descargar PDF generado</a>
                    <?php if (!empty($evaluacion['pdf_drive_url'])): ?>
                        <a href="<?= htmlspecialchars($evaluacion['pdf_drive_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn-secondary">Abrir en Drive</a>
                    <?php endif; ?>
                <?php endif; ?>
                <img src="assets/logo/CENTRIA.png" alt="CENTRIA" style="height:38px; width:auto;">
            </div>
        </div>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($flashError) ?></div>
        <?php endif; ?>
        <?php if ($bloqueadoEdicion): ?>
            <div class="readonly-notice">
                Ficha bloqueada: El documento PDF ya fue generado el <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $evaluacion['generado_at']))) ?>. Solo el Super Administrador puede editar esta información.
            </div>
        <?php endif; ?>

        <div class="schedule-flow-banner">
            <strong>Entrevista programada:</strong> <?= htmlspecialchars(formatFechaHora($postulacion['entrevista_centria_fecha'], $postulacion['entrevista_centria_hora'], $postulacion['entrevista_centria_hora_fin'] ?? null)) ?>
            &nbsp;|&nbsp; <strong>Nivel / Grado:</strong> <?= htmlspecialchars($postulacion['nivel_postulacion'] . ' - ' . $postulacion['grado_postulacion']) ?>
        </div>

        <form method="POST" action="centria_ficha.php" id="centriaForm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int) $postulacion['id'] ?>">
            <input type="hidden" name="action" value="generate_pdf">

            <!-- ENCABEZADO GENERAL -->
            <section class="card">
                <input type="hidden" id="f_modalidad" name="ficha[modalidad]" value="<?= htmlspecialchars($modalidadActual) ?>">
                <div class="detail-grid">
                    <div class="filter-group" style="max-width:320px;">
                        <label for="f_fecha_entrevista">Fecha de entrevista</label>
                        <input type="date" id="f_fecha_entrevista" name="ficha[fecha_entrevista]" class="form-control" value="<?= htmlspecialchars($fechaEntrevistaVal) ?>">
                    </div>
                </div>
            </section>

            <!-- SECCIÓN 1: DATOS DE FILIACIÓN Y ENTORNO FAMILIAR -->
            <section class="card">
                <div class="ficha-sec-title">
                    <span>1. DATOS DE FILIACIÓN Y ENTORNO FAMILIAR</span>
                    <small style="font-weight:500;">Aplica a todos los postulantes</small>
                </div>

                <div class="ficha-sub-title">1.1 DATOS DEL POSTULANTE (precargados automáticamente, editables)</div>
                <div class="detail-grid">
                    <div class="filter-group">
                        <label for="postulante_nombres">Nombres del postulante *</label>
                        <input type="text" id="postulante_nombres" name="postulante_nombres" class="form-control" value="<?= htmlspecialchars($postulacion['postulante_nombres']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="postulante_apellidos">Apellidos del postulante *</label>
                        <input type="text" id="postulante_apellidos" name="postulante_apellidos" class="form-control" value="<?= htmlspecialchars($postulacion['postulante_apellidos']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="postulante_num_doc">DNI / Doc. Identidad</label>
                        <input type="text" id="postulante_num_doc" name="postulante_num_doc" class="form-control" value="<?= htmlspecialchars($postulacion['postulante_num_doc']) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Fecha de nacimiento / Edad actual</label>
                        <?php $edadSoloAnios = $ep('postulante_edad', $edadCalc['anios'] !== '' ? ($edadCalc['anios'] . ' años') : '-'); ?>
                        <input type="text" class="form-control" value="<?= htmlspecialchars(($postulacion['postulante_fecha_nac'] ?? '-') . ' (' . $edadSoloAnios . ')') ?>" readonly>
                        <input type="hidden" name="ficha[s1_edad]" value="<?= htmlspecialchars($edadSoloAnios) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Género</label>
                        <input type="text" class="form-control" value="<?= ($postulacion['postulante_genero'] ?? '') === 'F' ? 'Femenino' : 'Masculino' ?>" readonly>
                    </div>
                    <div class="filter-group">
                        <label>Grado al que postula</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($postulacion['nivel_postulacion'] . ' - ' . $postulacion['grado_postulacion']) ?>" readonly>
                    </div>
                    <div class="filter-group">
                        <label for="s1_direccion">Dirección actual</label>
                        <input type="text" id="s1_direccion" name="ficha[s1_direccion]" class="form-control" value="<?= htmlspecialchars($fv('s1_direccion', $ep('postulante_direccion'))) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="ppff_distrito">Distrito</label>
                        <input type="text" id="ppff_distrito" name="ppff_distrito" class="form-control" value="<?= htmlspecialchars((string) ($postulacion['ppff_distrito'] ?? '')) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="colegio_procedencia">I.E. de Procedencia</label>
                        <input type="text" id="colegio_procedencia" name="colegio_procedencia" class="form-control" value="<?= htmlspecialchars((string) ($postulacion['colegio_procedencia'] ?? '')) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="s1_tipo_ie">Tipo de I.E. previa</label>
                        <select id="s1_tipo_ie" name="ficha[s1_tipo_ie]" class="form-control">
                            <?php $tIe = $fv('s1_tipo_ie', ($postulacion['proviene_otro_colegio'] ?? 'Si') === 'No' ? 'Sin escolaridad previa' : 'Privada'); ?>
                            <option value="Privada" <?= $tIe === 'Privada' ? 'selected' : '' ?>>Privada</option>
                            <option value="Pública" <?= $tIe === 'Pública' ? 'selected' : '' ?>>Pública</option>
                            <option value="Sin escolaridad previa" <?= $tIe === 'Sin escolaridad previa' ? 'selected' : '' ?>>Sin escolaridad previa</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="s1_tiene_hermanos">¿Tiene hermanos?</label>
                        <select id="s1_tiene_hermanos" name="ficha[s1_tiene_hermanos]" class="form-control">
                            <?php $tHer = $fv('s1_tiene_hermanos', $postulacion['tiene_hermanos'] ?? 'No'); ?>
                            <option value="No" <?= $tHer === 'No' ? 'selected' : '' ?>>No</option>
                            <option value="Si" <?= $tHer === 'Si' ? 'selected' : '' ?>>Sí</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="s1_num_hermanos">N.° de hermanos</label>
                        <input type="text" id="s1_num_hermanos" name="ficha[s1_num_hermanos]" class="form-control" value="<?= htmlspecialchars($fv('s1_num_hermanos')) ?>" placeholder="Ej. 2">
                    </div>
                    <div class="filter-group">
                        <label for="s1_lugar_ocupa">Lugar que ocupa</label>
                        <input type="text" id="s1_lugar_ocupa" name="ficha[s1_lugar_ocupa]" class="form-control" value="<?= htmlspecialchars($fv('s1_lugar_ocupa', $ep('lugar_hermanos'))) ?>" placeholder="Ej. 1.° de 2">
                    </div>
                </div>

                <div class="ficha-sub-title">1.2 DATOS DEL PADRE (precargados)</div>
                <div class="detail-grid">
                    <div class="filter-group">
                        <label>Nombres y Apellidos</label>
                        <input type="text" name="ficha[p_nombre]" class="form-control" value="<?= htmlspecialchars($fv('p_nombre', $padreNomFull)) ?>">
                    </div>
                    <div class="filter-group">
                        <label>DNI</label>
                        <input type="text" name="ficha[p_dni]" class="form-control" value="<?= htmlspecialchars($fv('p_dni', (string) ($postulacion['padre_num_doc'] ?? ''))) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Edad (años)</label>
                        <input type="text" name="ficha[p_edad]" class="form-control" value="<?= htmlspecialchars($fv('p_edad', $ep('padre_edad'))) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Celular</label>
                        <input type="text" name="ficha[p_celular]" class="form-control" value="<?= htmlspecialchars($fv('p_celular', (string) ($postulacion['padre_celular'] ?? ''))) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Grado de instrucción</label>
                        <input type="text" name="ficha[p_instruccion]" class="form-control" value="<?= htmlspecialchars($fv('p_instruccion', $ep('padre_grado_instruccion'))) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Ocupación</label>
                        <input type="text" name="ficha[p_ocupacion]" class="form-control" value="<?= htmlspecialchars($fv('p_ocupacion', $ep('padre_ocupacion'))) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Estado civil</label>
                        <input type="text" name="ficha[p_estado_civil]" class="form-control" value="<?= htmlspecialchars($fv('p_estado_civil', $ep('padre_estado_civil'))) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Correo electrónico</label>
                        <input type="email" name="ficha[p_email]" class="form-control" value="<?= htmlspecialchars($fv('p_email', (string) ($postulacion['padre_email'] ?? ''))) ?>">
                    </div>
                </div>

                <div class="ficha-sub-title">1.3 DATOS DE LA MADRE (precargados)</div>
                <div class="detail-grid">
                    <div class="filter-group">
                        <label>Nombres y Apellidos</label>
                        <input type="text" name="ficha[m_nombre]" class="form-control" value="<?= htmlspecialchars($fv('m_nombre', $madreNomFull)) ?>">
                    </div>
                    <div class="filter-group">
                        <label>DNI</label>
                        <input type="text" name="ficha[m_dni]" class="form-control" value="<?= htmlspecialchars($fv('m_dni', (string) ($postulacion['madre_num_doc'] ?? ''))) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Edad (años)</label>
                        <input type="text" name="ficha[m_edad]" class="form-control" value="<?= htmlspecialchars($fv('m_edad', $ep('madre_edad'))) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Celular</label>
                        <input type="text" name="ficha[m_celular]" class="form-control" value="<?= htmlspecialchars($fv('m_celular', (string) ($postulacion['madre_celular'] ?? ''))) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Grado de instrucción</label>
                        <input type="text" name="ficha[m_instruccion]" class="form-control" value="<?= htmlspecialchars($fv('m_instruccion', $ep('madre_grado_instruccion'))) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Ocupación</label>
                        <input type="text" name="ficha[m_ocupacion]" class="form-control" value="<?= htmlspecialchars($fv('m_ocupacion', $ep('madre_ocupacion'))) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Estado civil</label>
                        <input type="text" name="ficha[m_estado_civil]" class="form-control" value="<?= htmlspecialchars($fv('m_estado_civil', $ep('madre_estado_civil'))) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Correo electrónico</label>
                        <input type="email" name="ficha[m_email]" class="form-control" value="<?= htmlspecialchars($fv('m_email', (string) ($postulacion['madre_email'] ?? ''))) ?>">
                    </div>
                </div>

                <div class="ficha-sub-title">Apoderado Principal Registrado (precargado)</div>
                <div class="detail-grid">
                    <div class="filter-group">
                        <label for="ppff_nombres">Nombres del Apoderado *</label>
                        <input type="text" id="ppff_nombres" name="ppff_nombres" class="form-control" value="<?= htmlspecialchars($postulacion['ppff_nombres']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="ppff_apellidos">Apellidos del Apoderado *</label>
                        <input type="text" id="ppff_apellidos" name="ppff_apellidos" class="form-control" value="<?= htmlspecialchars($postulacion['ppff_apellidos']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="ppff_celular">Celular Apoderado</label>
                        <input type="text" id="ppff_celular" name="ppff_celular" class="form-control" value="<?= htmlspecialchars($postulacion['ppff_celular']) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="ppff_email">Correo Apoderado</label>
                        <input type="email" id="ppff_email" name="ppff_email" class="form-control" value="<?= htmlspecialchars($postulacion['ppff_email']) ?>">
                    </div>
                </div>

                <div class="ficha-sub-title">1.4 COMPOSICIÓN DEL HOGAR Y CUIDADO DIARIO (Criterio: Necesidades de acompañamiento)</div>
                <div class="detail-grid">
                    <div class="filter-group">
                        <label>Con quién vive el estudiante</label>
                        <select name="ficha[s1_con_quien_vive]" class="form-control">
                            <?php $cqv = $fv('s1_con_quien_vive', 'Ambos padres'); ?>
                            <option value="Ambos padres" <?= $cqv === 'Ambos padres' ? 'selected' : '' ?>>Ambos padres</option>
                            <option value="Solo madre" <?= $cqv === 'Solo madre' ? 'selected' : '' ?>>Solo madre</option>
                            <option value="Solo padre" <?= $cqv === 'Solo padre' ? 'selected' : '' ?>>Solo padre</option>
                            <option value="Otros familiares" <?= $cqv === 'Otros familiares' ? 'selected' : '' ?>>Otros familiares</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Otros familiares (si aplica)</label>
                        <input type="text" name="ficha[s1_otros_fam]" class="form-control" value="<?= htmlspecialchars($fv('s1_otros_fam')) ?>">
                    </div>
                    <div class="filter-group">
                        <label>N.° miembros en el hogar</label>
                        <input type="text" name="ficha[s1_num_miembros]" class="form-control" value="<?= htmlspecialchars($fv('s1_num_miembros', $ep('num_miembros_hogar'))) ?>">
                    </div>
                    <div class="filter-group">
                        <label>Tipo de vivienda</label>
                        <select name="ficha[s1_tipo_vivienda]" class="form-control">
                            <?php $tviv = $fv('s1_tipo_vivienda', $ep('tipo_propiedad', 'Propia')); ?>
                            <option value="Propia" <?= $tviv === 'Propia' ? 'selected' : '' ?>>Propia</option>
                            <option value="Alquilada" <?= $tviv === 'Alquilada' ? 'selected' : '' ?>>Alquilada</option>
                            <option value="Familiar" <?= $tviv === 'Familiar' ? 'selected' : '' ?>>Familiar</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Cuidador(a) principal diario</label>
                        <select name="ficha[s1_cuidador]" class="form-control">
                            <?php $cuid = $fv('s1_cuidador', 'Madre'); ?>
                            <option value="Madre" <?= $cuid === 'Madre' ? 'selected' : '' ?>>Madre</option>
                            <option value="Padre" <?= $cuid === 'Padre' ? 'selected' : '' ?>>Padre</option>
                            <option value="Abuelos/Familiar" <?= $cuid === 'Abuelos/Familiar' ? 'selected' : '' ?>>Abuelos/Familiar</option>
                            <option value="Nana/Cuidador" <?= $cuid === 'Nana/Cuidador' ? 'selected' : '' ?>>Nana/Cuidador</option>
                            <option value="Otro" <?= $cuid === 'Otro' ? 'selected' : '' ?>>Otro</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Otro cuidador (si aplica)</label>
                        <input type="text" name="ficha[s1_cuidador_otro]" class="form-control" value="<?= htmlspecialchars($fv('s1_cuidador_otro')) ?>">
                    </div>
                </div>
                <div class="filter-group" style="margin-top:10px;">
                    <label>Horario y disponibilidad parental (supervisión y acompañamiento)</label>
                    <textarea name="ficha[s1_disponibilidad_parental]" class="form-control" rows="2"><?= htmlspecialchars($fv('s1_disponibilidad_parental')) ?></textarea>
                </div>

                <div style="margin-top:14px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:10px;padding:12px;">
                    <p style="margin:0 0 8px;font-size:0.82rem;color:#334155;">
                        <strong>DECLARACIÓN JURADA DE VERACIDAD Y CONFIDENCIALIDAD:</strong> Al completar el presente formulario, el padre/madre o apoderado declara bajo juramento que toda la información consignada es veraz y completa.
                    </p>
                    <label style="display:inline-flex;align-items:center;gap:8px;font-weight:600;font-size:0.85rem;">
                        <input type="checkbox" name="ficha[dj_acepto]" value="1" <?= $fv('dj_acepto', '1') === '1' ? 'checked' : '' ?>>
                        Sí, acepto — Padre/Madre o Apoderado: <?= htmlspecialchars($postulacion['ppff_nombres'] . ' ' . $postulacion['ppff_apellidos'] . ' (' . $postulacion['ppff_tipo_doc'] . ' ' . $postulacion['ppff_num_doc'] . ')') ?>
                    </label>
                </div>
            </section>

            <?php if ($esInicial1ro): ?>
            <!-- SECCIÓN 2: 3 AÑOS A 1.ER GRADO -->
            <section class="card" id="secModalidadInicial">
                <div class="ficha-sec-title">
                    <span>2. ENTREVISTA FAMILIAR: POSTULANTES DE 3 AÑOS A 1.ER GRADO</span>
                    <small style="font-weight:500;">Inicial (3, 4, 5 años) o 1.er grado de Primaria</small>
                </div>

                <div class="ficha-sub-title">Criterio 1: Antecedentes del estudiante (Trayectoria educativa y experiencias escolares anteriores)</div>
                <table class="ficha-q-table">
                    <thead><tr><th style="width:42%;">Indicador de trayectoria</th><th style="width:16%;">Respuesta</th><th>Observaciones / Detalles relevantes</th></tr></thead>
                    <tbody>
                        <?php foreach ($defs['s2_c1'] as $q): $val = $fArr('s2_c1', $q['key'], 'val'); $obs = $fArr('s2_c1', $q['key'], 'obs'); ?>
                            <tr>
                                <td><?= htmlspecialchars($q['label']) ?></td>
                                <td><div class="ficha-radio-group">
                                    <label><input type="radio" name="ficha[s2_c1][<?= $q['key'] ?>][val]" value="SÍ" <?= $val === 'SÍ' ? 'checked' : '' ?>> SÍ</label>
                                    <label><input type="radio" name="ficha[s2_c1][<?= $q['key'] ?>][val]" value="NO" <?= $val === 'NO' ? 'checked' : '' ?>> NO</label>
                                </div></td>
                                <td><input type="text" name="ficha[s2_c1][<?= $q['key'] ?>][obs]" class="form-control" placeholder="<?= htmlspecialchars($q['obs_hint']) ?>" value="<?= htmlspecialchars($obs) ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="ficha-sub-title">Criterio 2: Desarrollo y autonomía (Rutinas diarias y nivel de autonomía cotidiana)</div>
                <table class="ficha-q-table">
                    <thead><tr><th style="width:42%;">Habilidades de autonomía y desarrollo cotidiano</th><th style="width:16%;">Respuesta</th><th>Observaciones / Nivel de apoyo requerido</th></tr></thead>
                    <tbody>
                        <?php foreach ($defs['s2_c2'] as $q): $val = $fArr('s2_c2', $q['key'], 'val'); $obs = $fArr('s2_c2', $q['key'], 'obs'); ?>
                            <tr>
                                <td><?= htmlspecialchars($q['label']) ?></td>
                                <td><div class="ficha-radio-group">
                                    <label><input type="radio" name="ficha[s2_c2][<?= $q['key'] ?>][val]" value="SÍ" <?= $val === 'SÍ' ? 'checked' : '' ?>> SÍ</label>
                                    <label><input type="radio" name="ficha[s2_c2][<?= $q['key'] ?>][val]" value="NO" <?= $val === 'NO' ? 'checked' : '' ?>> NO</label>
                                </div></td>
                                <td><input type="text" name="ficha[s2_c2][<?= $q['key'] ?>][obs]" class="form-control" placeholder="<?= htmlspecialchars($q['obs_hint']) ?>" value="<?= htmlspecialchars($obs) ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="filter-group" style="margin-bottom:14px;">
                    <label>2.1 Describa brevemente la rutina diaria del niño(a) en casa (mañana, tarde, noche y uso de pantallas)</label>
                    <textarea name="ficha[s2_2_1]" class="form-control" rows="2" placeholder="Indicar horarios aproximados y tiempo frente a TV/tablet/celular"><?= htmlspecialchars($fv('s2_2_1')) ?></textarea>
                </div>

                <div class="ficha-sub-title">Criterio 3: Comunicación e interacción (Cómo se comunica y relaciona con otras personas)</div>
                <table class="ficha-q-table">
                    <thead><tr><th style="width:42%;">Indicadores de comunicación e interacción social</th><th style="width:16%;">Respuesta</th><th>Observaciones de la familia</th></tr></thead>
                    <tbody>
                        <?php foreach ($defs['s2_c3'] as $q): $val = $fArr('s2_c3', $q['key'], 'val'); $obs = $fArr('s2_c3', $q['key'], 'obs'); ?>
                            <tr>
                                <td><?= htmlspecialchars($q['label']) ?></td>
                                <td><div class="ficha-radio-group">
                                    <label><input type="radio" name="ficha[s2_c3][<?= $q['key'] ?>][val]" value="SÍ" <?= $val === 'SÍ' ? 'checked' : '' ?>> SÍ</label>
                                    <label><input type="radio" name="ficha[s2_c3][<?= $q['key'] ?>][val]" value="NO" <?= $val === 'NO' ? 'checked' : '' ?>> NO</label>
                                </div></td>
                                <td><input type="text" name="ficha[s2_c3][<?= $q['key'] ?>][obs]" class="form-control" placeholder="<?= htmlspecialchars($q['obs_hint']) ?>" value="<?= htmlspecialchars($obs) ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="ficha-sub-title">Criterio 4: Adaptación y socialización (Experiencias en nuevos entornos y convivencia con pares)</div>
                <table class="ficha-q-table">
                    <thead><tr><th style="width:42%;">Indicadores de adaptación y convivencia</th><th style="width:16%;">Respuesta</th><th>Observaciones de la familia</th></tr></thead>
                    <tbody>
                        <?php foreach ($defs['s2_c4'] as $q): $val = $fArr('s2_c4', $q['key'], 'val'); $obs = $fArr('s2_c4', $q['key'], 'obs'); ?>
                            <tr>
                                <td><?= htmlspecialchars($q['label']) ?></td>
                                <td><div class="ficha-radio-group">
                                    <label><input type="radio" name="ficha[s2_c4][<?= $q['key'] ?>][val]" value="SÍ" <?= $val === 'SÍ' ? 'checked' : '' ?>> SÍ</label>
                                    <label><input type="radio" name="ficha[s2_c4][<?= $q['key'] ?>][val]" value="NO" <?= $val === 'NO' ? 'checked' : '' ?>> NO</label>
                                </div></td>
                                <td><input type="text" name="ficha[s2_c4][<?= $q['key'] ?>][obs]" class="form-control" placeholder="<?= htmlspecialchars($q['obs_hint']) ?>" value="<?= htmlspecialchars($obs) ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="filter-group" style="margin-bottom:14px;">
                    <label>4.1 ¿Cómo reacciona el niño(a) ante la frustración o un berrinche, y cómo intervienen los padres?</label>
                    <textarea name="ficha[s2_4_1]" class="form-control" rows="2" placeholder="Estrategias de contención y establecimiento de límites en casa"><?= htmlspecialchars($fv('s2_4_1')) ?></textarea>
                </div>

                <div class="ficha-sub-title">Criterio 5: Necesidades de acompañamiento (Cuidado, supervisión y dinámica de involucramiento familiar)</div>
                <div class="filter-group" style="margin-bottom:14px;">
                    <label>5.1 ¿Cómo es la dinámica familiar en casa (normas, comunicación entre padres e hijos y participación en juegos/actividades)?</label>
                    <textarea name="ficha[s2_5_1]" class="form-control" rows="2" placeholder="Precisar quién acompaña sus rutinas diarias y el rol de ambos padres"><?= htmlspecialchars($fv('s2_5_1')) ?></textarea>
                </div>

                <div class="ficha-sub-title">5.2 Organización y dinámica familiar</div>
                <table class="ficha-q-table">
                    <thead><tr><th style="width:22%;">Aspectos por indagar</th><th style="width:36%;">Pregunta</th><th>Respuesta</th></tr></thead>
                    <tbody>
                        <?php foreach ($defs['s2_5_2'] as $q): $resp = (string) ($fichaSaved['s2_5_2'][$q['key']] ?? ''); ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($q['aspecto']) ?></strong></td>
                                <td><?= htmlspecialchars($q['pregunta']) ?></td>
                                <td><input type="text" name="ficha[s2_5_2][<?= $q['key'] ?>]" class="form-control" value="<?= htmlspecialchars($resp) ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="ficha-sub-title">5.3 Respuesta familiar ante las necesidades del niño</div>
                <table class="ficha-q-table">
                    <thead><tr><th style="width:22%;">Aspectos por indagar</th><th style="width:36%;">Pregunta</th><th>Respuesta</th></tr></thead>
                    <tbody>
                        <?php foreach ($defs['s2_5_3'] as $q): $resp = (string) ($fichaSaved['s2_5_3'][$q['key']] ?? ''); ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($q['aspecto']) ?></strong></td>
                                <td><?= htmlspecialchars($q['pregunta']) ?></td>
                                <td><input type="text" name="ficha[s2_5_3][<?= $q['key'] ?>]" class="form-control" value="<?= htmlspecialchars($resp) ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="ficha-sub-title">Criterio 6: Expectativas familiares en común con la propuesta educativa de Católica School</div>
                <div class="filter-group" style="margin-bottom:12px;">
                    <label>6.1 ¿Qué esperan de Católica School y qué buscan para la formación integral de su hijo(a) en esta etapa?</label>
                    <textarea name="ficha[s2_6_1]" class="form-control" rows="2" placeholder="Valores, estilo pedagógico y metas formativas compartidas"><?= htmlspecialchars($fv('s2_6_1')) ?></textarea>
                </div>
                <div class="filter-group" style="margin-bottom:12px;">
                    <label>6.2 Desde su perspectiva, ¿qué características debería tener el entorno educativo ideal para favorecer el aprendizaje y desarrollo de su hijo(a)?</label>
                    <textarea name="ficha[s2_6_2]" class="form-control" rows="2"><?= htmlspecialchars($fv('s2_6_2')) ?></textarea>
                </div>
                <div class="filter-group" style="margin-bottom:14px;">
                    <label>6.3 ¿Cómo esperan que el colegio acompañe a su hijo(a) cuando presente dificultades de adaptación, aprendizaje, comportamiento o necesidades particulares durante su etapa escolar?</label>
                    <textarea name="ficha[s2_6_3]" class="form-control" rows="2"><?= htmlspecialchars($fv('s2_6_3')) ?></textarea>
                </div>

                <div class="ficha-sub-title">Criterio 7: Información relevante para su atención (Rutinas, alimentación, alergias u otras necesidades de cuidado)</div>
                <table class="ficha-q-table">
                    <thead><tr><th style="width:42%;">Aspectos de salud y cuidado preventivo</th><th style="width:16%;">Respuesta</th><th>Detalle específico y protocolos recomendados</th></tr></thead>
                    <tbody>
                        <?php foreach ($defs['s2_c7'] as $q): $val = $fArr('s2_c7', $q['key'], 'val'); $obs = $fArr('s2_c7', $q['key'], 'obs'); ?>
                            <tr>
                                <td><?= htmlspecialchars($q['label']) ?></td>
                                <td><div class="ficha-radio-group">
                                    <label><input type="radio" name="ficha[s2_c7][<?= $q['key'] ?>][val]" value="SÍ" <?= $val === 'SÍ' ? 'checked' : '' ?>> SÍ</label>
                                    <label><input type="radio" name="ficha[s2_c7][<?= $q['key'] ?>][val]" value="NO" <?= $val === 'NO' ? 'checked' : '' ?>> NO</label>
                                </div></td>
                                <td><input type="text" name="ficha[s2_c7][<?= $q['key'] ?>][obs]" class="form-control" placeholder="<?= htmlspecialchars($q['obs_hint']) ?>" value="<?= htmlspecialchars($obs) ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
            <?php else: ?>
            <!-- SECCIÓN 3: 2.° GRADO A 5.° DE SECUNDARIA -->
            <section class="card" id="secModalidad2do">
                <div class="ficha-sec-title is-teal">
                    <span>3. ENTREVISTA FAMILIAR: POSTULANTES DE 2.° GRADO A 5.° DE SECUNDARIA</span>
                    <small style="font-weight:500;">2.° grado de Primaria a 5.° año de Secundaria</small>
                </div>

                <div class="ficha-sub-title">Criterio 1: Trayectoria académica (Historial educativo, experiencias anteriores y aprendizaje)</div>
                <div class="filter-group" style="margin-bottom:14px;">
                    <label>1.1 ¿Cómo ha sido la trayectoria académica del estudiante en sus colegios anteriores (áreas de fortaleza, áreas que requieren refuerzo y motivo del traslado)?</label>
                    <textarea name="ficha[s3_1_1]" class="form-control" rows="2" placeholder="Incluir experiencia en virtualidad/presencialidad o cambios previos de I.E."><?= htmlspecialchars($fv('s3_1_1', $ep('motivo_cambio_escuela') !== '' ? ('Motivo de traslado: ' . $ep('motivo_cambio_escuela')) : '')) ?></textarea>
                </div>

                <div class="ficha-sub-title">Criterio 2: Hábitos de estudio (Organización de actividades académicas y estrategias para estudiar)</div>
                <table class="ficha-q-table">
                    <thead><tr><th style="width:42%;">Indicadores de autonomía y hábitos de estudio</th><th style="width:16%;">Respuesta</th><th>Observaciones</th></tr></thead>
                    <tbody>
                        <?php foreach ($defs['s3_c2'] as $q): $val = $fArr('s3_c2', $q['key'], 'val'); $obs = $fArr('s3_c2', $q['key'], 'obs'); ?>
                            <tr>
                                <td><?= htmlspecialchars($q['label']) ?></td>
                                <td><div class="ficha-radio-group">
                                    <label><input type="radio" name="ficha[s3_c2][<?= $q['key'] ?>][val]" value="SÍ" <?= $val === 'SÍ' ? 'checked' : '' ?>> SÍ</label>
                                    <label><input type="radio" name="ficha[s3_c2][<?= $q['key'] ?>][val]" value="NO" <?= $val === 'NO' ? 'checked' : '' ?>> NO</label>
                                </div></td>
                                <td><input type="text" name="ficha[s3_c2][<?= $q['key'] ?>][obs]" class="form-control" placeholder="<?= htmlspecialchars($q['obs_hint']) ?>" value="<?= htmlspecialchars($obs) ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="ficha-sub-title">Criterio 3: Intereses y motivaciones</div>
                <div class="filter-group" style="margin-bottom:14px;">
                    <label>3.1 ¿Cuáles son los principales intereses, talentos o actividades extracurriculares del estudiante, y qué lo motiva a estudiar en Católica School?</label>
                    <textarea name="ficha[s3_3_1]" class="form-control" rows="2" placeholder="Deportes, arte, lectura, ciencia, liderazgo, etc."><?= htmlspecialchars($fv('s3_3_1', $ep('actividades_extracurriculares') !== '' ? ('Actividades extracurriculares: ' . $ep('actividades_extracurriculares')) : '')) ?></textarea>
                </div>

                <div class="ficha-sub-title">Criterio 4: Adaptación al entorno escolar</div>
                <div class="filter-group" style="margin-bottom:14px;">
                    <label>4.1 ¿Cómo ha sido su proceso de adaptación a las normas, exigencias y cambios en sus colegios anteriores?</label>
                    <textarea name="ficha[s3_4_1]" class="form-control" rows="2" placeholder="Precisar si existieron dificultades de adaptación o situaciones disciplinarias"><?= htmlspecialchars($fv('s3_4_1')) ?></textarea>
                </div>

                <div class="ficha-sub-title">Criterio 5: Relaciones interpersonales (Vínculos con compañeros, docentes y entorno educativo)</div>
                <table class="ficha-q-table">
                    <thead><tr><th style="width:42%;">Indicadores de convivencia y habilidades sociales</th><th style="width:16%;">Respuesta</th><th>Observaciones</th></tr></thead>
                    <tbody>
                        <?php foreach ($defs['s3_c5'] as $q): $val = $fArr('s3_c5', $q['key'], 'val'); $obs = $fArr('s3_c5', $q['key'], 'obs'); ?>
                            <tr>
                                <td><?= htmlspecialchars($q['label']) ?></td>
                                <td><div class="ficha-radio-group">
                                    <label><input type="radio" name="ficha[s3_c5][<?= $q['key'] ?>][val]" value="SÍ" <?= $val === 'SÍ' ? 'checked' : '' ?>> SÍ</label>
                                    <label><input type="radio" name="ficha[s3_c5][<?= $q['key'] ?>][val]" value="NO" <?= $val === 'NO' ? 'checked' : '' ?>> NO</label>
                                </div></td>
                                <td><input type="text" name="ficha[s3_c5][<?= $q['key'] ?>][obs]" class="form-control" placeholder="<?= htmlspecialchars($q['obs_hint']) ?>" value="<?= htmlspecialchars($obs) ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="ficha-sub-title">Criterio 6: Expectativas del estudiante</div>
                <div class="filter-group" style="margin-bottom:12px;">
                    <label>6.1 Desde la voz del propio estudiante: ¿Qué esperas de tu ingreso a Católica School y cuáles son tus metas académicas y personales para este año?</label>
                    <textarea name="ficha[s3_6_1]" class="form-control" rows="2"><?= htmlspecialchars($fv('s3_6_1')) ?></textarea>
                </div>

                <div class="ficha-sub-title">Criterio 7: Necesidades de acompañamiento</div>
                <div class="filter-group" style="margin-bottom:12px;">
                    <label>7.1 ¿Quién está a cargo de su cuidado y supervisión diaria fuera del horario escolar, y cómo participan ambos padres en su desarrollo?</label>
                    <textarea name="ficha[s3_7_1]" class="form-control" rows="2"><?= htmlspecialchars($fv('s3_7_1')) ?></textarea>
                </div>

                <div class="ficha-sub-title">Criterio 8: Expectativas familiares en común con la propuesta educativa</div>
                <div class="filter-group" style="margin-bottom:12px;">
                    <label>8.1 ¿Qué esperan los padres de Católica School y cómo se alinea nuestra propuesta educativa con los valores y metas de su familia?</label>
                    <textarea name="ficha[s3_8_1]" class="form-control" rows="2"><?= htmlspecialchars($fv('s3_8_1')) ?></textarea>
                </div>

                <div class="ficha-sub-title">Criterio 9: Acompañamiento familiar y salud (Enfoque Inclusivo – Leyes N.° 29973 y N.° 30797)</div>
                <div class="filter-group" style="margin-bottom:12px;">
                    <label>9.1 ¿Cómo se organizan en casa para acompañar su desempeño académico/emocional y qué canales de comunicación mantienen con el colegio?</label>
                    <textarea name="ficha[s3_9_1]" class="form-control" rows="2"><?= htmlspecialchars($fv('s3_9_1')) ?></textarea>
                </div>
                <div class="filter-group">
                    <label>9.2 ¿El estudiante presenta alguna condición de salud, alergia o requiere algún apoyo educativo, emocional o terapéutico específico?</label>
                    <?php
                    $preSaludParts = [];
                    if ($ep('problemas_salud_familiar') !== '') $preSaludParts[] = 'Salud familiar: ' . $ep('problemas_salud_familiar');
                    if ($ep('eval_psicologo_previa') === 'Si') $preSaludParts[] = 'Evaluación psicológica previa: ' . $ep('eval_psicologo_obs', 'Sí');
                    if ($ep('dx_clinico_neuro') === 'Si') $preSaludParts[] = 'DX clínico/Neuro: ' . $ep('dx_clinico_obs', 'Sí');
                    if ($ep('lleva_terapias') === 'Si') $preSaludParts[] = 'Terapias (' . $ep('terapia_donde') . '): ' . implode(', ', (array) ($encuestaPre['terapia_tipos'] ?? []));
                    $preSalud = implode(' | ', $preSaludParts);
                    ?>
                    <textarea name="ficha[s3_9_2]" class="form-control" rows="2"><?= htmlspecialchars($fv('s3_9_2', $preSalud)) ?></textarea>
                </div>
            </section>
            <?php endif; ?>

            <!-- SECCIÓN 4: REGISTRO DE OBSERVACIÓN Y VALORACIÓN PSICOPEDAGÓGICA -->
            <section class="card">
                <div class="ficha-sec-title is-navy">
                    <span>4. REGISTRO DE OBSERVACIÓN Y VALORACIÓN PSICOPEDAGÓGICA</span>
                    <small style="font-weight:500;">Uso exclusivo del Departamento Psicopedagógico</small>
                </div>

                <div class="ficha-sub-title">4.1 Indicadores observados durante la entrevista y/o interacción con el postulante (L = Logrado / EP = En proceso)</div>
                <table class="ficha-q-table">
                    <thead><tr><th style="width:70%;">Dimensión / Indicador evaluado</th><th>Logrado / En proceso</th></tr></thead>
                    <tbody>
                        <?php foreach ($defs['s4_1'] as $q): $val = (string) ($fichaSaved['s4_1'][$q['key']] ?? ''); ?>
                            <tr>
                                <td><?= htmlspecialchars($q['label']) ?></td>
                                <td><div class="ficha-radio-group">
                                    <label><input type="radio" name="ficha[s4_1][<?= $q['key'] ?>]" value="L" <?= $val === 'L' ? 'checked' : '' ?>> L (Logrado)</label>
                                    <label><input type="radio" name="ficha[s4_1][<?= $q['key'] ?>]" value="EP" <?= $val === 'EP' ? 'checked' : '' ?>> EP (En proceso)</label>
                                </div></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="ficha-sub-title">4.2 Nivel de acompañamiento psicopedagógico sugerido (Marcar una sola opción)</div>
                <?php $nivSel = $fv('s4_nivel_acompanamiento'); ?>
                <?php foreach ($defs['s4_2_niveles'] as $nKey => $nDesc): ?>
                    <label class="nivel-card">
                        <input type="radio" name="ficha[s4_nivel_acompanamiento]" value="<?= htmlspecialchars($nKey) ?>" <?= $nivSel === $nKey ? 'checked' : '' ?>>
                        <strong><?= htmlspecialchars($nDesc) ?></strong>
                    </label>
                <?php endforeach; ?>

                <div class="ficha-sub-title">4.3 Síntesis de la entrevista familiar y recomendaciones de acompañamiento</div>
                <div class="filter-group" style="margin-bottom:12px;">
                    <label>Síntesis: Fortalezas identificadas en el postulante y su familia, acuerdos de acompañamiento y apoyos pedagógicos sugeridos</label>
                    <textarea name="ficha[s4_sintesis]" class="form-control" rows="3"><?= htmlspecialchars($fv('s4_sintesis')) ?></textarea>
                </div>
                <div class="detail-grid">
                    <div class="filter-group">
                        <label>Documentación complementaria sugerida</label>
                        <select name="ficha[s4_doc_complementaria]" class="form-control">
                            <?php $dComp = $fv('s4_doc_complementaria', 'No requiere'); ?>
                            <option value="No requiere" <?= $dComp === 'No requiere' ? 'selected' : '' ?>>No requiere</option>
                            <option value="Informe Psicopedagógico/Psicológico" <?= $dComp === 'Informe Psicopedagógico/Psicológico' ? 'selected' : '' ?>>Informe Psicopedagógico/Psicológico</option>
                            <option value="Informe de Terapias" <?= $dComp === 'Informe de Terapias' ? 'selected' : '' ?>>Informe de Terapias</option>
                            <option value="Otro" <?= $dComp === 'Otro' ? 'selected' : '' ?>>Otro</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Detalle si seleccionó "Otro"</label>
                        <input type="text" name="ficha[s4_doc_otro]" class="form-control" value="<?= htmlspecialchars($fv('s4_doc_otro')) ?>">
                    </div>
                </div>
            </section>

            <!-- FIRMA Y RECOMENDACIÓN FINAL -->
            <section class="card">
                <div class="ficha-sec-title is-teal">
                    <span>RECOMENDACIÓN FINAL Y REGISTRO DEL ESPECIALISTA</span>
                </div>

                <div class="detail-grid" style="margin-bottom:14px;">
                    <div class="filter-group">
                        <label for="s5_cpsp">C.Ps.P. del Psicólogo(a) / Entrevistador(a) Responsable</label>
                        <input type="text" id="s5_cpsp" name="ficha[s5_cpsp]" class="form-control" value="<?= htmlspecialchars($fv('s5_cpsp')) ?>" placeholder="Ej. 45890">
                    </div>
                    <div class="filter-group">
                        <label for="recomendacion_tipo">Resultado para el Comité de Admisión *</label>
                        <select id="recomendacion_tipo" name="recomendacion_tipo" class="form-control" required>
                            <option value="">Seleccione recomendación...</option>
                            <option value="Recomendado" <?= ($evaluacion['recomendacion_tipo'] ?? '') === 'Recomendado' ? 'selected' : '' ?>>Recomendado</option>
                            <option value="Recomendado con observaciones" <?= ($evaluacion['recomendacion_tipo'] ?? '') === 'Recomendado con observaciones' ? 'selected' : '' ?>>Recomendado con observaciones</option>
                            <option value="No recomendado" <?= ($evaluacion['recomendacion_tipo'] ?? '') === 'No recomendado' ? 'selected' : '' ?>>No recomendado</option>
                        </select>
                    </div>
                </div>

                <div class="filter-group" style="margin-bottom:18px;">
                    <label for="recomendacion_detalle">Sustento y recomendación detallada respecto al postulante *</label>
                    <textarea id="recomendacion_detalle" name="recomendacion_detalle" class="form-control" rows="3" placeholder="Redacte las conclusiones y recomendaciones finales para el comité de admisión..." required><?= htmlspecialchars((string) ($evaluacion['recomendacion_detalle'] ?? '')) ?></textarea>
                </div>

                <?php if (!$bloqueadoEdicion): ?>
                    <button type="button" class="btn-primary" id="previewDocBtn">
                        Generar documento (Previsualizar)
                    </button>
                <?php endif; ?>
            </section>
        </form>
    </main>

    <!-- MODAL DE PREVISUALIZACIÓN -->
    <div class="modal-backdrop" id="previewModal" aria-hidden="true">
        <div class="modal-dialog" style="max-width:760px;" role="dialog" aria-modal="true" aria-labelledby="previewTitle">
            <div class="modal-header">
                <h3 id="previewTitle">Previsualización — Ficha Psicopedagógica de Admisión 2027</h3>
                <button type="button" class="modal-close" data-close-preview aria-label="Cerrar">&times;</button>
            </div>
            <div class="modal-body" style="background:#f8fafd;">
                <div style="background:#ffffff; border:1px solid var(--cs-border); border-radius:12px; padding:24px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #1155f0; padding-bottom:12px; margin-bottom:16px;">
                        <div>
                            <strong style="color:#0a3bb0; font-size:1.05rem;">FICHA PSICOPEDAGÓGICA DE ADMISIÓN 2027</strong><br>
                            <small style="color:var(--cs-text-muted);">Católica School · Código <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?></small>
                        </div>
                        <img src="assets/logo/CENTRIA.png" alt="CENTRIA" style="height:36px;">
                    </div>
                    <div id="previewContent" style="font-size:0.88rem; line-height:1.55;"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-secondary" data-close-preview>Seguir editando</button>
                <button type="button" class="btn-primary" id="acceptGenerateBtn">Aceptar y Generar PDF</button>
            </div>
        </div>
    </div>

    <script>
        const form = document.getElementById('centriaForm');
        const previewBtn = document.getElementById('previewDocBtn');
        const previewModal = document.getElementById('previewModal');
        const previewContent = document.getElementById('previewContent');
        const acceptBtn = document.getElementById('acceptGenerateBtn');
        const modalidadInput = document.getElementById('f_modalidad');
        const isLocked = <?= $bloqueadoEdicion ? 'true' : 'false' ?>;

        if (isLocked && form) {
            form.querySelectorAll('input, textarea, select').forEach((el) => { el.disabled = true; });
        }

        function escHtml(str) {
            return String(str || '').replace(/[&<>"']/g, (m) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[m]));
        }

        if (previewBtn) {
            previewBtn.addEventListener('click', () => {
                if (!form.reportValidity()) return;
                const pNom = document.getElementById('postulante_nombres').value.trim();
                const pApe = document.getElementById('postulante_apellidos').value.trim();
                const pDoc = document.getElementById('postulante_num_doc').value.trim();
                const ppffNom = document.getElementById('ppff_nombres').value.trim();
                const ppffApe = document.getElementById('ppff_apellidos').value.trim();
                const modLabel = modalidadInput && modalidadInput.value === '2do_5to'
                    ? '2.° grado – 5.° de Secundaria'
                    : 'Inicial (3 años) – 1.er grado';
                const rTipo = document.getElementById('recomendacion_tipo').value;
                const rDet = document.getElementById('recomendacion_detalle').value.trim();
                const nivAc = form.querySelector('input[name="ficha[s4_nivel_acompanamiento]"]:checked')?.value || 'No seleccionado';
                const sint = form.querySelector('textarea[name="ficha[s4_sintesis]"]')?.value.trim() || '-';

                previewContent.innerHTML = `
                    <p><strong>Postulante:</strong> ${escHtml(pNom)} ${escHtml(pApe)} (Doc: ${escHtml(pDoc)})<br>
                    <strong>Apoderado:</strong> ${escHtml(ppffNom)} ${escHtml(ppffApe)}<br>
                    <strong>Modalidad aplicada:</strong> ${escHtml(modLabel)}</p>
                    <hr style="border:none;border-top:1px solid #e2e8f0;margin:12px 0;">
                    <p><strong>Nivel de acompañamiento sugerido:</strong> ${escHtml(nivAc)}</p>
                    <p><strong>Síntesis de la entrevista:</strong><br>${escHtml(sint).replace(/\n/g, '<br>')}</p>
                    <hr style="border:none;border-top:1px solid #e2e8f0;margin:12px 0;">
                    <p><strong>Recomendación Final para Comité:</strong> <span style="color:#0a3bb0;font-weight:800;">${escHtml(rTipo)}</span><br>
                    ${escHtml(rDet).replace(/\n/g, '<br>')}</p>
                    <p style="font-size:0.78rem;color:#64748b;margin-top:12px;">El PDF incluirá todas las secciones, tablas y respuestas completas de la Ficha Psicopedagógica de Admisión 2027.</p>
                `;
                previewModal.classList.add('open');
            });
        }

        acceptBtn.addEventListener('click', () => {
            acceptBtn.disabled = true;
            acceptBtn.textContent = 'Generando PDF...';
            previewModal.classList.remove('open');
            if (typeof window.showSystemLoader === 'function') {
                window.showSystemLoader('Generando Informe PDF...', 'Construyendo la ficha psicopedagógica oficial y guardándola en Google Drive.');
            }
            form.submit();
        });

        document.querySelectorAll('[data-close-preview]').forEach((btn) => {
            btn.addEventListener('click', () => previewModal.classList.remove('open'));
        });
        previewModal.addEventListener('click', (e) => {
            if (e.target === previewModal) previewModal.classList.remove('open');
        });
    </script>
</body>
</html>
