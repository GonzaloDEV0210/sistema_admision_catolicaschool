<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/drive_client.php';
require_once __DIR__ . '/includes/pdf_generator.php';

$user = requireRole(['pedagogico', 'director_pedagogico', 'coord_inicial', 'coord_primaria', 'coord_secundaria', 'super_admin']);
$activePage = 'pedagogico';
$pdo = getDbConnection();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) {
    header('Location: pedagogico_panel.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM postulaciones WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$postulacion = $stmt->fetch();

if (!$postulacion) {
    http_response_code(404);
    exit('Postulación no encontrada.');
}

$nivelAsignado = getPedagogicoNivelForRole($user['rol']);
if ($nivelAsignado !== null && $postulacion['nivel_postulacion'] !== $nivelAsignado) {
    http_response_code(403);
    exit("Acceso restringido: esta postulación pertenece al nivel {$postulacion['nivel_postulacion']} y su perfil corresponde al nivel {$nivelAsignado}.");
}

$flujo = getFlujoPorGrado((string) $postulacion['nivel_postulacion'], (string) $postulacion['grado_postulacion']);

// Documentos académicos de referencia para el área pedagógica
$stmtDocs = $pdo->prepare(
    "SELECT id, tipo_documento, nombre_original, tamano_bytes
     FROM postulacion_documentos
     WHERE postulacion_id = :pid
       AND tipo_documento IN ('doc_libreta_notas', 'doc_informe_conducta', 'doc_constancia_siagie')
     ORDER BY id ASC"
);
$stmtDocs->execute([':pid' => $id]);
$acadDocs = $stmtDocs->fetchAll();

$stmtEv = $pdo->prepare('SELECT * FROM pedagogico_evaluaciones WHERE postulacion_id = :pid LIMIT 1');
$stmtEv->execute([':pid' => $id]);
$evaluacion = $stmtEv->fetch() ?: [];

$examenesGrado = [];
if ($flujo['requiere_experiencia_examen']) {
    $stEx = $pdo->prepare('SELECT * FROM pedagogico_examenes WHERE grado = :g ORDER BY slot_num ASC');
    $stEx->execute([':g' => (string) $postulacion['grado_postulacion']]);
    foreach ($stEx->fetchAll() as $exRow) {
        $examenesGrado[(int) $exRow['slot_num']] = $exRow;
    }
}
$ex1Titulo = (string) (($evaluacion['examen_1_titulo'] ?? '') ?: ($examenesGrado[1]['titulo'] ?? 'Examen de Conocimientos 1'));
$ex2Titulo = (string) (($evaluacion['examen_2_titulo'] ?? '') ?: ($examenesGrado[2]['titulo'] ?? 'Examen de Conocimientos 2'));
$selectedExamSlot = !empty($evaluacion['examen_2_resultado']) ? '2' : (!empty($evaluacion['examen_1_resultado']) ? '1' : '');
$selectedExamRes  = $selectedExamSlot === '2'
    ? (string) $evaluacion['examen_2_resultado']
    : ($selectedExamSlot === '1' ? (string) $evaluacion['examen_1_resultado'] : '');

$yaGenerado = !empty($evaluacion['id']) && !empty($evaluacion['generado_at']);
$esSoloLecturaDirector = isDirectorPedagogico($user);
$bloqueadoEdicion = $esSoloLecturaDirector || ($yaGenerado && !isSuperAdmin($user));

$flashSuccess = '';
$flashError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'generate_pdf') {
    if ($bloqueadoEdicion) {
        http_response_code(403);
        exit('Este informe ya fue emitido en PDF y no puede editarse. Solo el Super Administrador puede modificarlo.');
    }
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token de seguridad inválido. Recargue la página.';
    } else {
        $evalAula  = trim((string) ($_POST['evaluacion_experiencia_aula'] ?? ''));
        $exElegido = trim((string) ($_POST['examen_elegido'] ?? ''));
        $exRes     = trim((string) ($_POST['examen_resultado'] ?? ''));
        $ex1Tit    = trim((string) ($_POST['examen_1_titulo'] ?? $ex1Titulo));
        $ex2Tit    = trim((string) ($_POST['examen_2_titulo'] ?? $ex2Titulo));
        $ex1Res    = ($exElegido === '1') ? $exRes : '';
        $ex2Res    = ($exElegido === '2') ? $exRes : '';
        $evalConoc = trim((string) ($_POST['evaluacion_conocimientos'] ?? ''));
        $evalComun = trim((string) ($_POST['evaluacion_habilidades_comunicativas'] ?? ''));
        $obsPed    = trim((string) ($_POST['observaciones_pedagogicas'] ?? ''));
        $recTipo   = trim((string) ($_POST['recomendacion_tipo'] ?? ''));
        $recDetalle = trim((string) ($_POST['recomendacion_detalle'] ?? ''));

        if ($evalAula === '' || $evalConoc === '' || $evalComun === ''
            || ($flujo['requiere_experiencia_examen'] && (!in_array($exElegido, ['1', '2'], true) || $exRes === ''))
            || !in_array($recTipo, ['Recomendado', 'Recomendado con observaciones', 'No recomendado'], true)
            || $recDetalle === '') {
            $flashError = 'Complete todos los campos obligatorios, seleccione cuál examen rindió el postulante con su resultado y elija la recomendación final.';
        } else {
            try {
                $pdfNombre = 'Informe_Pedagogico_' . $postulacion['codigo_seguimiento'] . '.pdf';
                $ahora = date('Y-m-d H:i:s');

                $evDataForPdf = [
                    'evaluacion_experiencia_aula'        => $evalAula,
                    'examen_1_titulo'                    => $ex1Tit,
                    'examen_1_resultado'                 => $ex1Res,
                    'examen_2_titulo'                    => $ex2Tit,
                    'examen_2_resultado'                 => $ex2Res,
                    'evaluacion_conocimientos'           => $evalConoc,
                    'evaluacion_habilidades_comunicativas' => $evalComun,
                    'observaciones_pedagogicas'          => $obsPed,
                    'recomendacion_tipo'                 => $recTipo,
                    'recomendacion_detalle'              => $recDetalle,
                    'generado_at'                        => $ahora,
                ];

                $pdfBytes = buildPedagogicoFichaPdf($postulacion, $evDataForPdf, $user['nombre_completo']);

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
                    'INSERT INTO pedagogico_evaluaciones (
                        postulacion_id, evaluador_id,
                        evaluacion_experiencia_aula,
                        examen_1_titulo, examen_1_resultado, examen_2_titulo, examen_2_resultado,
                        evaluacion_conocimientos, evaluacion_habilidades_comunicativas,
                        observaciones_pedagogicas, recomendacion_tipo, recomendacion_detalle,
                        pdf_drive_url, pdf_nombre, generado_at
                    ) VALUES (
                        :pid, :eid, :ea, :e1t, :e1r, :e2t, :e2r, :ec, :eh, :obs, :rt, :rd, :url, :pnom, :gen
                    ) ON DUPLICATE KEY UPDATE
                        evaluador_id = VALUES(evaluador_id),
                        evaluacion_experiencia_aula = VALUES(evaluacion_experiencia_aula),
                        examen_1_titulo = VALUES(examen_1_titulo),
                        examen_1_resultado = VALUES(examen_1_resultado),
                        examen_2_titulo = VALUES(examen_2_titulo),
                        examen_2_resultado = VALUES(examen_2_resultado),
                        evaluacion_conocimientos = VALUES(evaluacion_conocimientos),
                        evaluacion_habilidades_comunicativas = VALUES(evaluacion_habilidades_comunicativas),
                        observaciones_pedagogicas = VALUES(observaciones_pedagogicas),
                        recomendacion_tipo = VALUES(recomendacion_tipo),
                        recomendacion_detalle = VALUES(recomendacion_detalle),
                        pdf_drive_url = VALUES(pdf_drive_url),
                        pdf_nombre = VALUES(pdf_nombre),
                        generado_at = VALUES(generado_at)'
                );
                $saveEv->execute([
                    ':pid'  => $id,
                    ':eid'  => (int) $user['id'],
                    ':ea'   => $evalAula,
                    ':e1t'  => $ex1Tit !== '' ? $ex1Tit : null,
                    ':e1r'  => $ex1Res !== '' ? $ex1Res : null,
                    ':e2t'  => $ex2Tit !== '' ? $ex2Tit : null,
                    ':e2r'  => $ex2Res !== '' ? $ex2Res : null,
                    ':ec'   => $evalConoc,
                    ':eh'   => $evalComun,
                    ':obs'  => $obsPed !== '' ? $obsPed : null,
                    ':rt'   => $recTipo,
                    ':rd'   => $recDetalle,
                    ':url'  => $driveUrl,
                    ':pnom' => $pdfNombre,
                    ':gen'  => $ahora,
                ]);

                // Marcar automáticamente la experiencia en aula/examen como realizada y recalcular estado general
                $nuevoEstado = calcularEstadoAutomatico([
                    'estado'                     => $postulacion['estado'],
                    'nivel_postulacion'          => $postulacion['nivel_postulacion'],
                    'grado_postulacion'          => $postulacion['grado_postulacion'],
                    'entrevista_centria_fecha'   => $postulacion['entrevista_centria_fecha'],
                    'entrevista_centria_estado'  => $postulacion['entrevista_centria_estado'],
                    'experiencia_examen_fecha'   => $postulacion['experiencia_examen_fecha'],
                    'experiencia_examen_estado'  => 'realizada',
                ]);

                $pdo->prepare(
                    "UPDATE postulaciones SET experiencia_examen_estado = 'realizada', estado = :est WHERE id = :id"
                )->execute([':est' => $nuevoEstado, ':id' => $id]);

                evaluarResultadoFinalPostulacion($pdo, $id);

                $_SESSION['flash_success'] = 'Informe Pedagógico PDF generado' . ($driveUrl ? ' y guardado en Google Drive' : '') . '. La evaluación quedó bloqueada y registrada.';
                header('Location: pedagogico_panel.php');
                exit;
            } catch (Throwable $e) {
                $flashError = 'Error al generar el informe pedagógico: ' . $e->getMessage();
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
    <title>Informe Pedagógico <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?> | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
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
                <a href="pedagogico_panel.php" class="btn-secondary" style="margin-bottom:8px;">&larr; Volver a Pedagógico</a>
                <h1 style="margin:4px 0 0; font-size:1.35rem;">
                    Informe Pedagógico — <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?>
                </h1>
            </div>

            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <?php if (!empty($evaluacion['id'])): ?>
                    <a href="descargar_pedagogico_pdf.php?id=<?= (int) $postulacion['id'] ?>" class="btn-primary">
                        Descargar PDF generado
                    </a>
                    <?php if (!empty($evaluacion['pdf_drive_url'])): ?>
                        <a href="<?= htmlspecialchars($evaluacion['pdf_drive_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn-secondary">
                            Abrir en Drive
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($flashError) ?></div>
        <?php endif; ?>

        <?php if (!$flujo['requiere_experiencia_examen']): ?>
            <div class="readonly-notice">
                Nota: Según el grado del postulante (<?= htmlspecialchars($postulacion['nivel_postulacion'] . ' - ' . $postulacion['grado_postulacion']) ?>), normalmente no requiere experiencia en aula ni examen de conocimientos.
            </div>
        <?php endif; ?>

        <?php if ($esSoloLecturaDirector): ?>
            <div class="readonly-notice">
                Modo supervisión (Director Pedagógico): solo lectura. Las coordinadoras de nivel o el Super Administrador emiten y generan el informe PDF.
            </div>
        <?php elseif ($bloqueadoEdicion): ?>
            <div class="readonly-notice">
                Evaluación bloqueada: El informe PDF ya fue generado el <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $evaluacion['generado_at']))) ?>. Solo el Super Administrador puede editar esta información.
            </div>
        <?php endif; ?>

        <section class="card">
            <h2 style="margin-top:0; font-size:1.05rem;">1. Datos del Postulante y Documentos Académicos</h2>
            <div class="info-list" style="margin-bottom:16px;">
                <div class="info-item">
                    <span>Postulante</span>
                    <strong><?= htmlspecialchars($postulacion['postulante_nombres'] . ' ' . $postulacion['postulante_apellidos']) ?></strong>
                </div>
                <div class="info-item">
                    <span>Nivel y Grado</span>
                    <strong><?= htmlspecialchars($postulacion['nivel_postulacion'] . ' - ' . $postulacion['grado_postulacion']) ?></strong>
                </div>
                <div class="info-item">
                    <span>Colegio de procedencia</span>
                    <strong><?= htmlspecialchars($postulacion['colegio_procedencia'] ?: 'No aplica / Primer ingreso') ?></strong>
                </div>
                <div class="info-item">
                    <span>Fecha de Experiencia / Examen</span>
                    <strong><?= htmlspecialchars(formatFechaHora($postulacion['experiencia_examen_fecha'], $postulacion['experiencia_examen_hora'], $postulacion['experiencia_examen_hora_fin'])) ?></strong>
                </div>
            </div>

            <?php if (count($acadDocs) === 0): ?>
                <p style="color:var(--cs-text-muted); font-size:0.88rem; margin:0;">No hay documentos académicos adjuntos (libreta, conducta o SIAGIE).</p>
            <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:10px;">
                    <?php foreach ($acadDocs as $doc): ?>
                        <div class="doc-row">
                            <div>
                                <strong><?= htmlspecialchars(getDocTypeLabel($doc['tipo_documento'])) ?></strong><br>
                                <small style="color:var(--cs-text-muted);">
                                    <?= htmlspecialchars($doc['nombre_original']) ?> (<?= number_format(((int) $doc['tamano_bytes']) / 1024, 1) ?> KB)
                                </small>
                            </div>
                            <a href="ver_archivo.php?tipo=documento&id=<?= (int) $doc['id'] ?>" target="_blank" rel="noopener noreferrer" class="btn-secondary" style="padding:7px 14px; font-size:0.82rem;">
                                Ver documento
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($flujo['requiere_experiencia_examen']): ?>
            <section class="card">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
                    <h2 style="margin:0; font-size:1.05rem;">Exámenes de Conocimientos del Grado (<?= htmlspecialchars($postulacion['grado_postulacion']) ?>)</h2>
                    <a href="pedagogico_examenes.php" class="btn-secondary" style="padding:5px 12px; font-size:0.78rem;">Gestionar exámenes del grado</a>
                </div>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:10px;">
                    <?php foreach ([1, 2] as $sl): ?>
                        <?php $exItem = $examenesGrado[$sl] ?? null; ?>
                        <div class="doc-row" style="margin:0;">
                            <div>
                                <strong>Examen <?= $sl ?>: <?= htmlspecialchars($exItem ? $exItem['titulo'] : 'Sin subir') ?></strong><br>
                                <small style="color:var(--cs-text-muted);">
                                    <?= $exItem ? htmlspecialchars($exItem['archivo_nombre']) : 'Aún no se ha cargado archivo para este grado' ?>
                                </small>
                            </div>
                            <?php if ($exItem): ?>
                                <div style="display:flex; gap:6px; flex-shrink:0;">
                                    <a href="<?= htmlspecialchars($exItem['archivo_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn-secondary" style="padding:6px 10px; font-size:0.78rem;">
                                        Ver
                                    </a>
                                    <a href="<?= htmlspecialchars(getDriveDownloadUrl((string) $exItem['archivo_url'])) ?>" target="_blank" rel="noopener noreferrer" class="btn-primary" style="padding:6px 10px; font-size:0.78rem; background:#15803d;">
                                        Descargar
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <form method="POST" id="pedagogicoForm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
            <input type="hidden" name="action" value="generate_pdf">
            <input type="hidden" name="id" value="<?= (int) $postulacion['id'] ?>">
            <input type="hidden" name="examen_1_titulo" value="<?= htmlspecialchars($ex1Titulo) ?>">
            <input type="hidden" name="examen_2_titulo" value="<?= htmlspecialchars($ex2Titulo) ?>">

            <section class="card">
                <h2 style="margin-top:0; font-size:1.05rem;">2. Evaluación de Experiencia en Aula y Conocimientos</h2>
                <div style="display:flex; flex-direction:column; gap:14px;">
                    <div class="filter-group">
                        <label for="eval_aula">Desempeño en Experiencia en Aula (integración, conducta, trabajo en equipo) *</label>
                        <textarea id="eval_aula" name="evaluacion_experiencia_aula" class="form-control" rows="3" required placeholder="Describa la adaptación en aula, respeto de normas, interacción con pares y docentes..."><?= htmlspecialchars($evaluacion['evaluacion_experiencia_aula'] ?? '') ?></textarea>
                    </div>
                    <?php if ($flujo['requiere_experiencia_examen']): ?>
                        <div class="detail-grid">
                            <div class="filter-group">
                                <label for="examen_elegido">Examen rendido por el postulante (escoja 1) *</label>
                                <select id="examen_elegido" name="examen_elegido" class="form-control" required>
                                    <option value="">Seleccione el examen aplicado...</option>
                                    <option value="1" <?= $selectedExamSlot === '1' ? 'selected' : '' ?>>Examen 1: <?= htmlspecialchars($ex1Titulo) ?></option>
                                    <option value="2" <?= $selectedExamSlot === '2' ? 'selected' : '' ?>>Examen 2: <?= htmlspecialchars($ex2Titulo) ?></option>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label for="examen_resultado">Resultado del examen elegido *</label>
                                <textarea id="examen_resultado" name="examen_resultado" class="form-control" rows="2" required placeholder="Nota / nivel alcanzado y desempeño en el examen aplicado..."><?= htmlspecialchars($selectedExamRes) ?></textarea>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="filter-group">
                        <label for="eval_conoc">Síntesis de Evaluación de Conocimientos *</label>
                        <textarea id="eval_conoc" name="evaluacion_conocimientos" class="form-control" rows="3" required placeholder="Indique nivel de dominio académico respecto al grado al que postula, fortalezas y brechas..."><?= htmlspecialchars($evaluacion['evaluacion_conocimientos'] ?? '') ?></textarea>
                    </div>
                    <div class="filter-group">
                        <label for="eval_comun">Habilidades Comunicativas, Comprensión y Participación *</label>
                        <textarea id="eval_comun" name="evaluacion_habilidades_comunicativas" class="form-control" rows="2" required placeholder="Expresión oral, comprensión lectora, atención y seguimiento de indicaciones..."><?= htmlspecialchars($evaluacion['evaluacion_habilidades_comunicativas'] ?? '') ?></textarea>
                    </div>
                    <div class="filter-group">
                        <label for="obs_ped">Observaciones Pedagógicas Adicionales (opcional)</label>
                        <textarea id="obs_ped" name="observaciones_pedagogicas" class="form-control" rows="2" placeholder="Necesidades de reforzamiento, nivelación sugerida u observaciones relevantes..."><?= htmlspecialchars($evaluacion['observaciones_pedagogicas'] ?? '') ?></textarea>
                    </div>
                </div>
            </section>

            <section class="card">
                <h2 style="margin-top:0; font-size:1.05rem;">3. Recomendación Final Pedagógica</h2>
                <div style="display:grid; grid-template-columns:1fr 2fr; gap:14px;">
                    <div class="filter-group">
                        <label for="recomendacion_tipo">Resultado *</label>
                        <select id="recomendacion_tipo" name="recomendacion_tipo" class="form-control" required>
                            <option value="">Seleccione...</option>
                            <?php foreach (['Recomendado', 'Recomendado con observaciones', 'No recomendado'] as $opt): ?>
                                <option value="<?= $opt ?>" <?= ($evaluacion['recomendacion_tipo'] ?? '') === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="recomendacion_detalle">Sustento y Recomendación Pedagógica *</label>
                        <textarea id="recomendacion_detalle" name="recomendacion_detalle" class="form-control" rows="3" required placeholder="Conclusión pedagógica y recomendaciones para el ingreso o acompañamiento..."><?= htmlspecialchars($evaluacion['recomendacion_detalle'] ?? '') ?></textarea>
                    </div>
                </div>

                <?php if (!$bloqueadoEdicion): ?>
                    <div style="margin-top:18px; display:flex; justify-content:flex-end;">
                        <button type="button" id="previewDocBtn" class="btn-primary">
                            <?= $yaGenerado ? 'Previsualizar y Actualizar PDF (Admin)' : 'Previsualizar y Generar Informe PDF' ?>
                        </button>
                    </div>
                <?php endif; ?>
            </section>
        </form>
    </main>

    <!-- MODAL PREVISUALIZACIÓN -->
    <div class="modal-backdrop" id="previewModal" aria-hidden="true">
        <div class="modal-dialog" style="max-width:700px;" role="dialog" aria-modal="true" aria-labelledby="previewTitle">
            <div class="modal-header">
                <h3 id="previewTitle">Previsualización del Informe Pedagógico PDF</h3>
                <button type="button" class="modal-close" data-close-preview aria-label="Cerrar">&times;</button>
            </div>
            <div class="modal-body">
                <div id="previewContent" style="background:#f8fbff; border:1px solid #dbe4f0; border-radius:12px; padding:18px; font-size:0.9rem; line-height:1.55;">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-secondary" data-close-preview>Seguir editando</button>
                <button type="button" class="btn-primary" id="acceptGenerateBtn">Aceptar y Generar PDF</button>
            </div>
        </div>
    </div>

    <script>
        const form = document.getElementById('pedagogicoForm');
        const previewBtn = document.getElementById('previewDocBtn');
        const previewModal = document.getElementById('previewModal');
        const previewContent = document.getElementById('previewContent');
        const acceptBtn = document.getElementById('acceptGenerateBtn');
        const isLocked = <?= $bloqueadoEdicion ? 'true' : 'false' ?>;

        if (isLocked && form) {
            form.querySelectorAll('input, textarea, select').forEach((el) => {
                el.disabled = true;
            });
        }

        function escHtml(str) {
            return String(str || '').replace(/[&<>"']/g, (m) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[m]));
        }

        if (previewBtn) {
            previewBtn.addEventListener('click', () => {
                if (!form.reportValidity()) {
                    return;
                }

                const ea = document.getElementById('eval_aula').value.trim();
                const exSelEl = document.getElementById('examen_elegido');
                const exResEl = document.getElementById('examen_resultado');
                const exHtml = (exSelEl && exResEl)
                    ? `<p><strong>${escHtml(exSelEl.options[exSelEl.selectedIndex]?.text || 'Examen aplicado')}:</strong><br>${escHtml(exResEl.value.trim()).replace(/\n/g, '<br>')}</p>`
                    : '';
                const ec = document.getElementById('eval_conoc').value.trim();
                const eh = document.getElementById('eval_comun').value.trim();
                const obs = document.getElementById('obs_ped').value.trim() || 'Sin observaciones adicionales.';
                const rTipo = document.getElementById('recomendacion_tipo').value;
                const rDet = document.getElementById('recomendacion_detalle').value.trim();

                previewContent.innerHTML = `
                    <p><strong>Postulante:</strong> <?= htmlspecialchars($postulacion['postulante_nombres'] . ' ' . $postulacion['postulante_apellidos']) ?><br>
                    <strong>Nivel / Grado:</strong> <?= htmlspecialchars($postulacion['nivel_postulacion'] . ' - ' . $postulacion['grado_postulacion']) ?></p>
                    <hr style="border:none;border-top:1px solid #e2e8f0;margin:12px 0;">
                    <p><strong>Experiencia en aula:</strong><br>${escHtml(ea).replace(/\n/g, '<br>')}</p>
                    ${exHtml}
                    <p><strong>Síntesis de conocimientos:</strong><br>${escHtml(ec).replace(/\n/g, '<br>')}</p>
                    <p><strong>Habilidades comunicativas:</strong><br>${escHtml(eh).replace(/\n/g, '<br>')}</p>
                    <p><strong>Observaciones adicionales:</strong><br>${escHtml(obs).replace(/\n/g, '<br>')}</p>
                    <hr style="border:none;border-top:1px solid #e2e8f0;margin:12px 0;">
                    <p><strong>Recomendación Final:</strong> <span style="color:#0a3bb0;font-weight:800;">${escHtml(rTipo)}</span><br>
                    ${escHtml(rDet).replace(/\n/g, '<br>')}</p>
                `;

                previewModal.classList.add('open');
            });
        }

        acceptBtn.addEventListener('click', () => {
            acceptBtn.disabled = true;
            acceptBtn.textContent = 'Generando PDF...';
            previewModal.classList.remove('open');
            if (typeof window.showSystemLoader === 'function') {
                window.showSystemLoader(
                    'Generando Informe Pedagógico PDF...',
                    'Construyendo el informe de experiencia en aula y conocimientos y guardándolo en Google Drive.'
                );
            }
            form.submit();
        });

        document.querySelectorAll('[data-close-preview]').forEach((btn) => {
            btn.addEventListener('click', () => previewModal.classList.remove('open'));
        });

        previewModal.addEventListener('click', (e) => {
            if (e.target === previewModal) {
                previewModal.classList.remove('open');
            }
        });
    </script>
</body>
</html>
