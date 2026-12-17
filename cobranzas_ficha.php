<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/drive_client.php';
require_once __DIR__ . '/includes/pdf_generator.php';

$user = requireRole(['cobranzas', 'super_admin']);
$activePage = 'cobranzas';
$pdo = getDbConnection();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) {
    header('Location: cobranzas_panel.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM postulaciones WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$postulacion = $stmt->fetch();

if (!$postulacion) {
    http_response_code(404);
    exit('Postulación no encontrada.');
}

// Solo documentos financieros del postulante
$stmtDocs = $pdo->prepare(
    "SELECT id, tipo_documento, nombre_original, tamano_bytes
     FROM postulacion_documentos
     WHERE postulacion_id = :pid
       AND tipo_documento IN ('doc_historial_crediticio', 'doc_boletas_pago', 'doc_rxh', 'doc_sustento_economico', 'doc_no_adeudo', 'comprobante_diferencia')
     ORDER BY id ASC"
);
$stmtDocs->execute([':pid' => $id]);
$finDocs = $stmtDocs->fetchAll();

$stmtEv = $pdo->prepare('SELECT * FROM cobranzas_evaluaciones WHERE postulacion_id = :pid LIMIT 1');
$stmtEv->execute([':pid' => $id]);
$evaluacion = $stmtEv->fetch() ?: [];

$yaGenerado = !empty($evaluacion['id']) && !empty($evaluacion['generado_at']);
$bloqueadoEdicion = $yaGenerado && !isSuperAdmin($user);

$flashSuccess = '';
$flashError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'generar_link_subsanacion') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token de seguridad inválido. Recargue la página.';
    } else {
        $mPagado = max(0.0, (float) ($_POST['monto_pagado'] ?? 0));
        $mFalta  = max(0.01, (float) ($_POST['monto_faltante'] ?? max(0, 100 - $mPagado)));
        $obsSub  = trim((string) ($_POST['observacion'] ?? ''));
        $tokenSub = bin2hex(random_bytes(24));
        $pdo->prepare(
            'INSERT INTO pago_subsanaciones (postulacion_id, token, monto_pagado, monto_faltante, observacion, creado_por)
             VALUES (:pid, :tok, :mp, :mf, :obs, :uid)'
        )->execute([
            ':pid' => $id,
            ':tok' => $tokenSub,
            ':mp'  => $mPagado,
            ':mf'  => $mFalta,
            ':obs' => $obsSub !== '' ? $obsSub : null,
            ':uid' => (int) $user['id'],
        ]);
        $flashSuccess = 'Enlace de subsanación generado correctamente. Copie el enlace para compartirlo.';
    }
}

$stmtSub = $pdo->prepare('SELECT * FROM pago_subsanaciones WHERE postulacion_id = :pid ORDER BY id DESC');
$stmtSub->execute([':pid' => $id]);
$subsanaciones = $stmtSub->fetchAll();
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$baseDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$subsanarBaseUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . $baseDir . '/subsanar_pago.php?token=';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'generate_pdf') {
    if ($bloqueadoEdicion) {
        http_response_code(403);
        exit('Este informe ya fue emitido en PDF y no puede editarse. Solo el Super Administrador puede modificarlo.');
    }
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token de seguridad inválido. Recargue la página.';
    } else {
        $verifComp   = trim((string) ($_POST['verificacion_comprobante'] ?? 'Conforme'));
        $evalHist    = trim((string) ($_POST['evaluacion_historial_crediticio'] ?? ''));
        $evalSust    = trim((string) ($_POST['evaluacion_sustento_ingresos'] ?? ''));
        $evalAdeudo  = trim((string) ($_POST['evaluacion_no_adeudo'] ?? ''));
        $obsFin      = trim((string) ($_POST['observaciones_financieras'] ?? ''));
        $recTipo     = trim((string) ($_POST['recomendacion_tipo'] ?? ''));
        $recDetalle  = trim((string) ($_POST['recomendacion_detalle'] ?? ''));

        if (!in_array($verifComp, ['Conforme', 'Observado'], true)) {
            $verifComp = 'Conforme';
        }

        if ($evalHist === '' || $evalSust === ''
            || !in_array($recTipo, ['Aprobado financieramente', 'Aprobado con observaciones', 'No recomendado'], true)
            || $recDetalle === '') {
            $flashError = 'Complete la evaluación del historial crediticio, sustento económico y la recomendación final.';
        } else {
            try {
                $pdfNombre = 'Ficha_Cobranzas_' . $postulacion['codigo_seguimiento'] . '.pdf';
                $ahora = date('Y-m-d H:i:s');

                $evDataForPdf = [
                    'verificacion_comprobante'        => $verifComp,
                    'evaluacion_historial_crediticio' => $evalHist,
                    'evaluacion_sustento_ingresos'    => $evalSust,
                    'evaluacion_no_adeudo'            => $evalAdeudo,
                    'observaciones_financieras'       => $obsFin,
                    'recomendacion_tipo'              => $recTipo,
                    'recomendacion_detalle'           => $recDetalle,
                    'generado_at'                     => $ahora,
                ];

                $pdfBytes = buildCobranzasFichaPdf($postulacion, $evDataForPdf, $user['nombre_completo']);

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
                    'INSERT INTO cobranzas_evaluaciones (
                        postulacion_id, evaluador_id,
                        verificacion_comprobante, evaluacion_historial_crediticio, evaluacion_sustento_ingresos,
                        evaluacion_no_adeudo, observaciones_financieras,
                        recomendacion_tipo, recomendacion_detalle,
                        pdf_drive_url, pdf_nombre, generado_at
                    ) VALUES (
                        :pid, :eid, :vc, :eh, :es, :ea, :obs, :rt, :rd, :url, :pnom, :gen
                    ) ON DUPLICATE KEY UPDATE
                        evaluador_id = VALUES(evaluador_id),
                        verificacion_comprobante = VALUES(verificacion_comprobante),
                        evaluacion_historial_crediticio = VALUES(evaluacion_historial_crediticio),
                        evaluacion_sustento_ingresos = VALUES(evaluacion_sustento_ingresos),
                        evaluacion_no_adeudo = VALUES(evaluacion_no_adeudo),
                        observaciones_financieras = VALUES(observaciones_financieras),
                        recomendacion_tipo = VALUES(recomendacion_tipo),
                        recomendacion_detalle = VALUES(recomendacion_detalle),
                        pdf_drive_url = VALUES(pdf_drive_url),
                        pdf_nombre = VALUES(pdf_nombre),
                        generado_at = VALUES(generado_at)'
                );
                $saveEv->execute([
                    ':pid'  => $id,
                    ':eid'  => (int) $user['id'],
                    ':vc'   => $verifComp,
                    ':eh'   => $evalHist,
                    ':es'   => $evalSust,
                    ':ea'   => $evalAdeudo !== '' ? $evalAdeudo : null,
                    ':obs'  => $obsFin !== '' ? $obsFin : null,
                    ':rt'   => $recTipo,
                    ':rd'   => $recDetalle,
                    ':url'  => $driveUrl,
                    ':pnom' => $pdfNombre,
                    ':gen'  => $ahora,
                ]);

                evaluarResultadoFinalPostulacion($pdo, $id);

                $_SESSION['flash_success'] = 'Informe financiero PDF generado' . ($driveUrl ? ' y guardado en Google Drive' : '') . '. La evaluación quedó bloqueada y registrada.';
                header('Location: cobranzas_panel.php');
                exit;
            } catch (Throwable $e) {
                $flashError = 'Error al generar el informe financiero: ' . $e->getMessage();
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
    <title>Evaluación Cobranzas <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?> | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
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
                <a href="cobranzas_panel.php" class="btn-secondary" style="margin-bottom:8px;">&larr; Volver a Cobranzas</a>
                <h1 style="margin:4px 0 0; font-size:1.35rem;">
                    Evaluación Financiera — <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?>
                </h1>
            </div>

            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <?php if (!empty($evaluacion['id'])): ?>
                    <a href="descargar_cobranzas_pdf.php?id=<?= (int) $postulacion['id'] ?>" class="btn-primary">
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

        <?php if ($bloqueadoEdicion): ?>
            <div class="readonly-notice">
                Evaluación bloqueada: El informe PDF ya fue generado el <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $evaluacion['generado_at']))) ?>. Solo el Super Administrador puede editar esta información.
            </div>
        <?php endif; ?>

        <!-- Resumen rápido del postulante y documentos financieros -->
        <section class="card">
            <h2 style="margin-top:0; font-size:1.05rem;">1. Documentos Financieros del Postulante</h2>
            <div class="info-list" style="margin-bottom:16px;">
                <div class="info-item">
                    <span>Postulante</span>
                    <strong><?= htmlspecialchars($postulacion['postulante_nombres'] . ' ' . $postulacion['postulante_apellidos']) ?> (<?= htmlspecialchars($postulacion['nivel_postulacion'] . ' - ' . $postulacion['grado_postulacion']) ?>)</strong>
                </div>
                <div class="info-item">
                    <span>Padre / Apoderado</span>
                    <strong><?= htmlspecialchars($postulacion['ppff_nombres'] . ' ' . $postulacion['ppff_apellidos']) ?> (<?= htmlspecialchars($postulacion['ppff_tipo_doc'] . ' ' . $postulacion['ppff_num_doc']) ?>)</strong>
                </div>
                <div class="info-item">
                    <span>Situación laboral declarada</span>
                    <strong><?= htmlspecialchars($postulacion['situacion_laboral']) ?></strong>
                </div>
            </div>

            <div class="doc-row" style="background: var(--cs-gold-soft); border-color: rgba(247,181,25,0.45);">
                <div>
                    <strong>Comprobante de pago — Derecho de Postulación</strong><br>
                    <small style="color:#6b4700;"><?= htmlspecialchars($postulacion['comprobante_nombre_original']) ?></small>
                </div>
                <a href="ver_archivo.php?tipo=comprobante&id=<?= (int) $postulacion['id'] ?>" target="_blank" rel="noopener noreferrer" class="btn-primary" style="padding:7px 14px; font-size:0.82rem;">
                    Ver comprobante
                </a>
            </div>

            <div style="margin:10px 0 14px;padding:12px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:10px;">
                <strong style="font-size:0.86rem;color:#0f172a;display:block;margin-bottom:8px;">Generar link de diferencia de pago (Derecho: S/ 100.00)</strong>
                <form method="POST" action="cobranzas_ficha.php?id=<?= (int) $postulacion['id'] ?>" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:8px;align-items:end;margin-bottom:8px;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                    <input type="hidden" name="id" value="<?= (int) $postulacion['id'] ?>">
                    <input type="hidden" name="action" value="generar_link_subsanacion">
                    <div class="filter-group" style="margin:0;">
                        <label style="font-size:0.76rem;">Pagado (S/)</label>
                        <input type="number" step="0.01" min="0" max="99.99" name="monto_pagado" class="form-control" value="70.00" required>
                    </div>
                    <div class="filter-group" style="margin:0;">
                        <label style="font-size:0.76rem;">Falta (S/)</label>
                        <input type="number" step="0.01" min="0.01" max="100" name="monto_faltante" class="form-control" value="30.00" required>
                    </div>
                    <div class="filter-group" style="margin:0;">
                        <label style="font-size:0.76rem;">Observación</label>
                        <input type="text" name="observacion" class="form-control" placeholder="Ej. Falta cancelar S/ 30">
                    </div>
                    <button type="submit" class="btn-secondary" style="padding:8px 12px;font-size:0.8rem;">Generar link</button>
                </form>
                <?php foreach ($subsanaciones as $sub): $fullSubUrl = $subsanarBaseUrl . $sub['token']; ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;padding:6px 8px;background:#fff;border:1px solid #e2e8f0;border-radius:8px;margin-top:6px;font-size:0.78rem;">
                        <div>
                            <strong style="color:<?= $sub['estado'] === 'completado' ? '#166534' : '#b45309' ?>;">[<?= $sub['estado'] === 'completado' ? 'Completado' : 'Pendiente' ?>]</strong>
                            Pagado: S/ <?= number_format((float) $sub['monto_pagado'], 2) ?> · Falta: S/ <?= number_format((float) $sub['monto_faltante'], 2) ?>
                            <?php if ($sub['estado'] === 'pendiente'): ?><br><code><?= htmlspecialchars($fullSubUrl) ?></code><?php endif; ?>
                        </div>
                        <?php if ($sub['estado'] === 'pendiente'): ?>
                            <button type="button" class="btn-secondary" style="padding:4px 10px;font-size:0.76rem;" onclick="navigator.clipboard.writeText('<?= htmlspecialchars($fullSubUrl, ENT_QUOTES) ?>'); this.textContent='¡Copiado!'; setTimeout(()=>this.textContent='Copiar enlace',1500);">Copiar enlace</button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (count($finDocs) === 0): ?>
                <p style="color:var(--cs-text-muted); font-size:0.88rem;">No hay documentos financieros adicionales adjuntos.</p>
            <?php else: ?>
                <?php foreach ($finDocs as $doc): ?>
                    <div class="doc-row">
                        <div>
                            <strong><?= htmlspecialchars(getDocTypeLabel($doc['tipo_documento'])) ?></strong><br>
                            <small style="color:var(--cs-text-muted);">
                                <?= htmlspecialchars($doc['nombre_original']) ?> · <?= number_format(((int) $doc['tamano_bytes']) / 1024, 1) ?> KB
                            </small>
                        </div>
                        <a href="ver_archivo.php?tipo=documento&id=<?= (int) $doc['id'] ?>" target="_blank" rel="noopener noreferrer" class="btn-secondary" style="padding:7px 14px; font-size:0.82rem;">
                            Abrir archivo
                        </a>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <!-- Ficha de evaluación financiera -->
        <form method="POST" action="cobranzas_ficha.php" id="cobranzasForm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int) $postulacion['id'] ?>">
            <input type="hidden" name="action" value="generate_pdf">

            <section class="card">
                <h2 style="margin-top:0; font-size:1.05rem;">2. Ficha de Evaluación de Cobranzas</h2>

                <div class="filter-group" style="margin-bottom:14px; max-width:340px;">
                    <label for="verificacion_comprobante">Verificación de comprobante de pago *</label>
                    <select id="verificacion_comprobante" name="verificacion_comprobante" class="form-control" required>
                        <option value="Conforme" <?= ($evaluacion['verificacion_comprobante'] ?? 'Conforme') === 'Conforme' ? 'selected' : '' ?>>Conforme</option>
                        <option value="Observado" <?= ($evaluacion['verificacion_comprobante'] ?? '') === 'Observado' ? 'selected' : '' ?>>Observado</option>
                    </select>
                </div>

                <div class="filter-group" style="margin-bottom:14px;">
                    <label for="eval_hist">Evaluación del reporte de historial crediticio (Sentinel / Infocorp / SBS) *</label>
                    <textarea id="eval_hist" name="evaluacion_historial_crediticio" class="form-control" rows="3" placeholder="Ej. Calificación normal en el sistema financiero, sin deudas vencidas ni protestos..." required><?= htmlspecialchars((string) ($evaluacion['evaluacion_historial_crediticio'] ?? '')) ?></textarea>
                </div>

                <div class="filter-group" style="margin-bottom:14px;">
                    <label for="eval_sust">Evaluación del sustento económico (Boletas de pago / RXH / Otros) *</label>
                    <textarea id="eval_sust" name="evaluacion_sustento_ingresos" class="form-control" rows="3" placeholder="Ej. Ingresos estables verificados en las 3 últimas boletas / RXH, capacidad de pago acorde a la pensión..." required><?= htmlspecialchars((string) ($evaluacion['evaluacion_sustento_ingresos'] ?? '')) ?></textarea>
                </div>

                <div class="filter-group" style="margin-bottom:14px;">
                    <label for="eval_adeudo">Verificación de carta o constancia de no adeudo (si corresponde)</label>
                    <textarea id="eval_adeudo" name="evaluacion_no_adeudo" class="form-control" rows="2" placeholder="Ej. Constancia emitida por colegio de procedencia sin deuda pendiente / No aplica por primera matrícula..."><?= htmlspecialchars((string) ($evaluacion['evaluacion_no_adeudo'] ?? '')) ?></textarea>
                </div>

                <div class="filter-group">
                    <label for="obs_fin">Observaciones financieras adicionales (opcional)</label>
                    <textarea id="obs_fin" name="observaciones_financieras" class="form-control" rows="2" placeholder="Comentarios internos adicionales para admisión..."><?= htmlspecialchars((string) ($evaluacion['observaciones_financieras'] ?? '')) ?></textarea>
                </div>
            </section>

            <section class="card">
                <h2 style="margin-top:0; font-size:1.05rem;">3. Recomendación Final de Cobranzas</h2>

                <div class="filter-group" style="margin-bottom:14px; max-width:360px;">
                    <label for="recomendacion_tipo">Resultado financiero *</label>
                    <select id="recomendacion_tipo" name="recomendacion_tipo" class="form-control" required>
                        <option value="">Seleccione recomendación...</option>
                        <option value="Aprobado financieramente" <?= ($evaluacion['recomendacion_tipo'] ?? '') === 'Aprobado financieramente' ? 'selected' : '' ?>>Aprobado financieramente</option>
                        <option value="Aprobado con observaciones" <?= ($evaluacion['recomendacion_tipo'] ?? '') === 'Aprobado con observaciones' ? 'selected' : '' ?>>Aprobado con observaciones</option>
                        <option value="No recomendado" <?= ($evaluacion['recomendacion_tipo'] ?? '') === 'No recomendado' ? 'selected' : '' ?>>No recomendado</option>
                    </select>
                </div>

                <div class="filter-group" style="margin-bottom:18px;">
                    <label for="recomendacion_detalle">Sustento y recomendación detallada *</label>
                    <textarea id="recomendacion_detalle" name="recomendacion_detalle" class="form-control" rows="3" placeholder="Conclusión financiera para el área de admisión..." required><?= htmlspecialchars((string) ($evaluacion['recomendacion_detalle'] ?? '')) ?></textarea>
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
                <h3 id="previewTitle">Previsualización — Informe Financiero Cobranzas</h3>
                <button type="button" class="modal-close" data-close-preview aria-label="Cerrar">&times;</button>
            </div>
            <div class="modal-body" style="background:#f8fafd;">
                <div style="background:#ffffff; border:1px solid var(--cs-border); border-radius:12px; padding:24px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #1155f0; padding-bottom:12px; margin-bottom:16px;">
                        <div>
                            <strong style="color:#0a3bb0; font-size:1.05rem;">INFORME DE EVALUACIÓN FINANCIERA - COBRANZAS</strong><br>
                            <small style="color:var(--cs-text-muted);">Católica School · Código <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?></small>
                        </div>
                        <img src="assets/logo/LOGO HORIZONTAL AZUL.png" alt="Católica School" style="height:36px;">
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
        const form = document.getElementById('cobranzasForm');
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

            const vc = document.getElementById('verificacion_comprobante').value;
            const eh = document.getElementById('eval_hist').value.trim();
            const es = document.getElementById('eval_sust').value.trim();
            const ea = document.getElementById('eval_adeudo').value.trim() || 'No aplica / Conforme';
            const obs = document.getElementById('obs_fin').value.trim() || 'Sin observaciones adicionales.';
            const rTipo = document.getElementById('recomendacion_tipo').value;
            const rDet = document.getElementById('recomendacion_detalle').value.trim();

            previewContent.innerHTML = `
                <p><strong>Postulante:</strong> <?= htmlspecialchars($postulacion['postulante_nombres'] . ' ' . $postulacion['postulante_apellidos']) ?><br>
                <strong>Padre / Apoderado:</strong> <?= htmlspecialchars($postulacion['ppff_nombres'] . ' ' . $postulacion['ppff_apellidos']) ?> (<?= htmlspecialchars($postulacion['situacion_laboral']) ?>)</p>
                <hr style="border:none;border-top:1px solid #e2e8f0;margin:12px 0;">
                <p><strong>Comprobante de pago:</strong> ${escHtml(vc)}</p>
                <p><strong>Historial crediticio:</strong><br>${escHtml(eh).replace(/\n/g, '<br>')}</p>
                <p><strong>Sustento de ingresos (Boletas / RXH / Otros):</strong><br>${escHtml(es).replace(/\n/g, '<br>')}</p>
                <p><strong>Carta de no adeudo:</strong><br>${escHtml(ea).replace(/\n/g, '<br>')}</p>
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
                    'Generando Informe Financiero PDF...',
                    'Construyendo el documento de Cobranzas y guardándolo en Google Drive.'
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
