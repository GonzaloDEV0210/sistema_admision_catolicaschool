<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/drive_client.php';
require_once __DIR__ . '/includes/pdf_generator.php';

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
        // Datos precargados que Centria puede corregir si hace falta
        $pNombres   = trim((string) ($_POST['postulante_nombres'] ?? ''));
        $pApellidos = trim((string) ($_POST['postulante_apellidos'] ?? ''));
        $pNumDoc    = trim((string) ($_POST['postulante_num_doc'] ?? ''));
        $colegio    = trim((string) ($_POST['colegio_procedencia'] ?? ''));
        $ppffNom    = trim((string) ($_POST['ppff_nombres'] ?? ''));
        $ppffApe    = trim((string) ($_POST['ppff_apellidos'] ?? ''));
        $ppffCel    = trim((string) ($_POST['ppff_celular'] ?? ''));
        $ppffEmail  = trim((string) ($_POST['ppff_email'] ?? ''));

        // Preguntas psicológicas y recomendación
        $qDinamica  = trim((string) ($_POST['pregunta_dinamica_familiar'] ?? ''));
        $qSocio     = trim((string) ($_POST['pregunta_socioemocional'] ?? ''));
        $qHabitos   = trim((string) ($_POST['pregunta_habitos_autonomia'] ?? ''));
        $qExpect    = trim((string) ($_POST['pregunta_expectativas'] ?? ''));
        $qObs       = trim((string) ($_POST['pregunta_observaciones'] ?? ''));
        $recTipo    = trim((string) ($_POST['recomendacion_tipo'] ?? ''));
        $recDetalle = trim((string) ($_POST['recomendacion_detalle'] ?? ''));

        if ($pNombres === '' || $pApellidos === '' || $ppffNom === '' || $ppffApe === ''
            || $qDinamica === '' || $qSocio === '' || $qHabitos === '' || $qExpect === ''
            || !in_array($recTipo, ['Recomendado', 'Recomendado con observaciones', 'No recomendado'], true)
            || $recDetalle === '') {
            $flashError = 'Complete todos los campos obligatorios de la ficha psicológica y la recomendación final.';
        } else {
            try {
                $pdo->beginTransaction();

                // 1. Actualizar datos corregidos del postulante / PPFF
                $updPost = $pdo->prepare(
                    'UPDATE postulaciones SET
                        postulante_nombres = :pn,
                        postulante_apellidos = :pa,
                        postulante_num_doc = :pdoc,
                        colegio_procedencia = :col,
                        ppff_nombres = :fn,
                        ppff_apellidos = :fa,
                        ppff_celular = :fcel,
                        ppff_email = :femail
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
                    ':id'     => $id,
                ]);

                // Recargar postulación actualizada para generar PDF
                $stmt->execute([':id' => $id]);
                $postulacion = $stmt->fetch();

                $pdfNombre = 'Ficha_Centria_' . $postulacion['codigo_seguimiento'] . '.pdf';
                $ahora = date('Y-m-d H:i:s');

                $evDataForPdf = [
                    'pregunta_dinamica_familiar' => $qDinamica,
                    'pregunta_socioemocional'    => $qSocio,
                    'pregunta_habitos_autonomia' => $qHabitos,
                    'pregunta_expectativas'      => $qExpect,
                    'pregunta_observaciones'     => $qObs,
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

                // 2. Guardar o actualizar ficha Centria
                $saveEv = $pdo->prepare(
                    'INSERT INTO centria_evaluaciones (
                        postulacion_id, evaluador_id,
                        pregunta_dinamica_familiar, pregunta_socioemocional, pregunta_habitos_autonomia,
                        pregunta_expectativas, pregunta_observaciones,
                        recomendacion_tipo, recomendacion_detalle,
                        pdf_drive_url, pdf_nombre, generado_at
                    ) VALUES (
                        :pid, :eid, :q1, :q2, :q3, :q4, :q5, :rt, :rd, :url, :pnom, :gen
                    ) ON DUPLICATE KEY UPDATE
                        evaluador_id = VALUES(evaluador_id),
                        pregunta_dinamica_familiar = VALUES(pregunta_dinamica_familiar),
                        pregunta_socioemocional = VALUES(pregunta_socioemocional),
                        pregunta_habitos_autonomia = VALUES(pregunta_habitos_autonomia),
                        pregunta_expectativas = VALUES(pregunta_expectativas),
                        pregunta_observaciones = VALUES(pregunta_observaciones),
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
                    ':rt'   => $recTipo,
                    ':rd'   => $recDetalle,
                    ':url'  => $driveUrl,
                    ':pnom' => $pdfNombre,
                    ':gen'  => $ahora,
                ]);

                // 3. Marcar entrevista Centria como REALIZADA y recalcular estado automático para la asesora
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

                $stmt->execute([':id' => $id]);
                $postulacion = $stmt->fetch();
                $stmtEv->execute([':pid' => $id]);
                $evaluacion = $stmtEv->fetch() ?: [];

                $flashSuccess = 'Documento PDF generado' . ($driveUrl ? ' y guardado en Google Drive' : '') . '. La entrevista con Centria quedó marcada como completada para la asesora.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $flashError = 'Error al generar el documento: ' . $e->getMessage();
            }
        }
    }
}

$flujo = getFlujoPorGrado($postulacion['nivel_postulacion'], $postulacion['grado_postulacion']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ficha Centria <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?> | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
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
                <a href="centria_panel.php" class="btn-secondary" style="margin-bottom:8px;">&larr; Volver a entrevistas Centria</a>
                <h1 style="margin:4px 0 0; font-size:1.35rem;">
                    Ficha Psicológica Centria — <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?>
                </h1>
            </div>

            <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                <?php if (!empty($evaluacion['id'])): ?>
                    <a href="descargar_centria_pdf.php?id=<?= (int) $postulacion['id'] ?>" class="btn-primary">
                        Descargar PDF generado
                    </a>
                    <?php if (!empty($evaluacion['pdf_drive_url'])): ?>
                        <a href="<?= htmlspecialchars($evaluacion['pdf_drive_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn-secondary">
                            Abrir en Drive
                        </a>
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
            <strong>Entrevista programada:</strong> <?= htmlspecialchars(formatFechaHora($postulacion['entrevista_centria_fecha'], $postulacion['entrevista_centria_hora'])) ?>
            &nbsp;|&nbsp; <strong>Modalidad:</strong> <?= htmlspecialchars($flujo['tipo_entrevista']) ?>
            &nbsp;|&nbsp; <strong>Grado:</strong> <?= htmlspecialchars($postulacion['nivel_postulacion'] . ' - ' . $postulacion['grado_postulacion']) ?>
        </div>

        <form method="POST" action="centria_ficha.php" id="centriaForm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int) $postulacion['id'] ?>">
            <input type="hidden" name="action" value="generate_pdf">

            <!-- Datos precargados de la familia (editables si hace falta) -->
            <section class="card">
                <h2 style="margin-top:0; font-size:1.05rem;">1. Datos del Postulante y Familia (precargados, editables)</h2>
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
                        <label for="postulante_num_doc">Documento del postulante</label>
                        <input type="text" id="postulante_num_doc" name="postulante_num_doc" class="form-control" value="<?= htmlspecialchars($postulacion['postulante_num_doc']) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="colegio_procedencia">Colegio de procedencia</label>
                        <input type="text" id="colegio_procedencia" name="colegio_procedencia" class="form-control" value="<?= htmlspecialchars((string) ($postulacion['colegio_procedencia'] ?? '')) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="ppff_nombres">Nombres del Padre / Apoderado *</label>
                        <input type="text" id="ppff_nombres" name="ppff_nombres" class="form-control" value="<?= htmlspecialchars($postulacion['ppff_nombres']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="ppff_apellidos">Apellidos del Padre / Apoderado *</label>
                        <input type="text" id="ppff_apellidos" name="ppff_apellidos" class="form-control" value="<?= htmlspecialchars($postulacion['ppff_apellidos']) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="ppff_celular">Celular</label>
                        <input type="text" id="ppff_celular" name="ppff_celular" class="form-control" value="<?= htmlspecialchars($postulacion['ppff_celular']) ?>">
                    </div>
                    <div class="filter-group">
                        <label for="ppff_email">Correo electrónico</label>
                        <input type="email" id="ppff_email" name="ppff_email" class="form-control" value="<?= htmlspecialchars($postulacion['ppff_email']) ?>">
                    </div>
                </div>
            </section>

            <!-- Preguntas psicológicas de ejemplo -->
            <section class="card">
                <h2 style="margin-top:0; font-size:1.05rem;">2. Preguntas Psicológicas de Entrevista</h2>

                <div class="filter-group" style="margin-bottom:14px;">
                    <label for="q_dinamica">1. Dinámica familiar y convivencia en el hogar *</label>
                    <textarea id="q_dinamica" name="pregunta_dinamica_familiar" class="form-control" rows="3" placeholder="Ej. Composición familiar, comunicación entre padres e hijos, manejo de normas y límites en casa..." required><?= htmlspecialchars((string) ($evaluacion['pregunta_dinamica_familiar'] ?? '')) ?></textarea>
                </div>

                <div class="filter-group" style="margin-bottom:14px;">
                    <label for="q_socio">2. Desarrollo socioemocional y adaptación del postulante *</label>
                    <textarea id="q_socio" name="pregunta_socioemocional" class="form-control" rows="3" placeholder="Ej. Regulación emocional, relación con pares, tolerancia a la frustración, adaptación a nuevos entornos..." required><?= htmlspecialchars((string) ($evaluacion['pregunta_socioemocional'] ?? '')) ?></textarea>
                </div>

                <div class="filter-group" style="margin-bottom:14px;">
                    <label for="q_habitos">3. Hábitos de estudio, autonomía y rutinas diarias *</label>
                    <textarea id="q_habitos" name="pregunta_habitos_autonomia" class="form-control" rows="3" placeholder="Ej. Horarios de sueño, uso de pantallas, responsabilidad con tareas escolares, nivel de autonomía según su edad..." required><?= htmlspecialchars((string) ($evaluacion['pregunta_habitos_autonomia'] ?? '')) ?></textarea>
                </div>

                <div class="filter-group" style="margin-bottom:14px;">
                    <label for="q_expectativas">4. Expectativas de la familia respecto a Católica School *</label>
                    <textarea id="q_expectativas" name="pregunta_expectativas" class="form-control" rows="3" placeholder="Ej. Motivos de elección del colegio, alineación con los valores institucionales, compromiso de acompañamiento..." required><?= htmlspecialchars((string) ($evaluacion['pregunta_expectativas'] ?? '')) ?></textarea>
                </div>

                <div class="filter-group">
                    <label for="q_obs">5. Observaciones conductuales durante la entrevista (opcional)</label>
                    <textarea id="q_obs" name="pregunta_observaciones" class="form-control" rows="2" placeholder="Ej. Actitud participativa, contacto visual, lenguaje acorde a la edad..."><?= htmlspecialchars((string) ($evaluacion['pregunta_observaciones'] ?? '')) ?></textarea>
                </div>
            </section>

            <!-- Recomendación final -->
            <section class="card">
                <h2 style="margin-top:0; font-size:1.05rem;">3. Recomendación Final de Centria</h2>

                <div class="filter-group" style="margin-bottom:14px; max-width:360px;">
                    <label for="recomendacion_tipo">Resultado de la evaluación *</label>
                    <select id="recomendacion_tipo" name="recomendacion_tipo" class="form-control" required>
                        <option value="">Seleccione recomendación...</option>
                        <option value="Recomendado" <?= ($evaluacion['recomendacion_tipo'] ?? '') === 'Recomendado' ? 'selected' : '' ?>>Recomendado</option>
                        <option value="Recomendado con observaciones" <?= ($evaluacion['recomendacion_tipo'] ?? '') === 'Recomendado con observaciones' ? 'selected' : '' ?>>Recomendado con observaciones</option>
                        <option value="No recomendado" <?= ($evaluacion['recomendacion_tipo'] ?? '') === 'No recomendado' ? 'selected' : '' ?>>No recomendado</option>
                    </select>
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

    <!-- MODAL DE PREVISUALIZACIÓN DEL DOCUMENTO CENTRIA -->
    <div class="modal-backdrop" id="previewModal" aria-hidden="true">
        <div class="modal-dialog" style="max-width:760px;" role="dialog" aria-modal="true" aria-labelledby="previewTitle">
            <div class="modal-header">
                <h3 id="previewTitle">Previsualización — Ficha Psicológica Centria</h3>
                <button type="button" class="modal-close" data-close-preview aria-label="Cerrar">&times;</button>
            </div>
            <div class="modal-body" style="background:#f8fafd;">
                <div style="background:#ffffff; border:1px solid var(--cs-border); border-radius:12px; padding:24px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #1155f0; padding-bottom:12px; margin-bottom:16px;">
                        <div>
                            <strong style="color:#0a3bb0; font-size:1.05rem;">INFORME DE ENTREVISTA FAMILIAR</strong><br>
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

            const pNom = document.getElementById('postulante_nombres').value.trim();
            const pApe = document.getElementById('postulante_apellidos').value.trim();
            const pDoc = document.getElementById('postulante_num_doc').value.trim();
            const ppffNom = document.getElementById('ppff_nombres').value.trim();
            const ppffApe = document.getElementById('ppff_apellidos').value.trim();
            const q1 = document.getElementById('q_dinamica').value.trim();
            const q2 = document.getElementById('q_socio').value.trim();
            const q3 = document.getElementById('q_habitos').value.trim();
            const q4 = document.getElementById('q_expectativas').value.trim();
            const q5 = document.getElementById('q_obs').value.trim() || 'Sin observaciones adicionales.';
            const rTipo = document.getElementById('recomendacion_tipo').value;
            const rDet = document.getElementById('recomendacion_detalle').value.trim();

            previewContent.innerHTML = `
                <p><strong>Postulante:</strong> ${escHtml(pNom)} ${escHtml(pApe)} (Doc: ${escHtml(pDoc)})<br>
                <strong>Padre / Apoderado:</strong> ${escHtml(ppffNom)} ${escHtml(ppffApe)}</p>
                <hr style="border:none;border-top:1px solid #e2e8f0;margin:12px 0;">
                <p><strong>1. Dinámica familiar y convivencia:</strong><br>${escHtml(q1).replace(/\n/g, '<br>')}</p>
                <p><strong>2. Desarrollo socioemocional y adaptación:</strong><br>${escHtml(q2).replace(/\n/g, '<br>')}</p>
                <p><strong>3. Hábitos de estudio y autonomía:</strong><br>${escHtml(q3).replace(/\n/g, '<br>')}</p>
                <p><strong>4. Expectativas respecto a Católica School:</strong><br>${escHtml(q4).replace(/\n/g, '<br>')}</p>
                <p><strong>5. Observaciones conductuales:</strong><br>${escHtml(q5).replace(/\n/g, '<br>')}</p>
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
                    'Generando Informe PDF...',
                    'Construyendo la ficha psicológica de Centria y guardándola en Google Drive.'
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
