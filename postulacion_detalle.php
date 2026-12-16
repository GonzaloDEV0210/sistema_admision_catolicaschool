<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireLogin();
$activePage = 'panel';
$pdo = getDbConnection();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) {
    header('Location: panel.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT p.*, u.nombre_completo AS asesora_nombre
     FROM postulaciones p
     LEFT JOIN usuarios u ON u.id = p.asesora_id
     WHERE p.id = :id
     LIMIT 1'
);
$stmt->execute([':id' => $id]);
$postulacion = $stmt->fetch();

if (!$postulacion) {
    http_response_code(404);
    exit('Postulación no encontrada.');
}

// Asesora solo puede ver sus propios clientes
if (isAsesora($user) && (int) ($postulacion['asesora_id'] ?? 0) !== (int) $user['id']) {
    http_response_code(403);
    exit('No tiene permisos para ver esta postulación.');
}

$flashSuccess = '';
$flashError   = '';

// Procesar acciones POST (bloqueado estrictamente para Jefa)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token de seguridad inválido. Recargue la página.';
    } elseif (isJefa($user)) {
        http_response_code(403);
        exit('El perfil de Jefa de Admisión es solo de revisión y verificación.');
    } elseif (!canManagePostulacion($user, $postulacion)) {
        http_response_code(403);
        exit('No tiene permisos para modificar esta postulación.');
    } else {
        $action = (string) ($_POST['action'] ?? 'update_status');

        if ($action === 'delete' && isSuperAdmin($user)) {
            // Eliminar archivos físicos y registro
            $docsStmt = $pdo->prepare('SELECT archivo_path FROM postulacion_documentos WHERE postulacion_id = :pid');
            $docsStmt->execute([':pid' => $id]);
            $docPaths = $docsStmt->fetchAll(PDO::FETCH_COLUMN);

            $delStmt = $pdo->prepare('DELETE FROM postulaciones WHERE id = :id');
            $delStmt->execute([':id' => $id]);

            $compPath = (string) $postulacion['comprobante_path'];
            if (strpos($compPath, 'uploads/') === 0 && is_file(__DIR__ . '/' . $compPath)) {
                @unlink(__DIR__ . '/' . $compPath);
            }
            foreach ($docPaths as $dp) {
                $dpStr = (string) $dp;
                if (strpos($dpStr, 'uploads/') === 0 && is_file(__DIR__ . '/' . $dpStr)) {
                    @unlink(__DIR__ . '/' . $dpStr);
                }
            }

            header('Location: panel.php');
            exit;
        }

        if ($action === 'update_status') {
            $nuevoEstado   = (string) ($_POST['estado'] ?? $postulacion['estado']);
            $notasInternas = trim((string) ($_POST['notas_internas'] ?? ''));
            $nuevaAsesora  = $postulacion['asesora_id'];

            if (isSuperAdmin($user) && array_key_exists('asesora_id', $_POST)) {
                $rawAs = (int) $_POST['asesora_id'];
                $nuevaAsesora = $rawAs > 0 ? $rawAs : null;
            }

            if (!in_array($nuevoEstado, ['pendiente_revision', 'en_proceso', 'observado', 'aprobado', 'rechazado'], true)) {
                $flashError = 'Estado inválido.';
            } else {
                $upd = $pdo->prepare(
                    'UPDATE postulaciones
                     SET estado = :estado, notas_internas = :notas, asesora_id = :asesora_id
                     WHERE id = :id'
                );
                $upd->execute([
                    ':estado'     => $nuevoEstado,
                    ':notas'      => $notasInternas !== '' ? $notasInternas : null,
                    ':asesora_id' => $nuevaAsesora,
                    ':id'         => $id,
                ]);
                $flashSuccess = 'Seguimiento actualizado correctamente.';

                // Recargar datos actualizados
                $stmt->execute([':id' => $id]);
                $postulacion = $stmt->fetch();
            }
        }
    }
}

$stmtDocs = $pdo->prepare(
    'SELECT id, tipo_documento, nombre_original, mime_type, tamano_bytes, created_at
     FROM postulacion_documentos
     WHERE postulacion_id = :pid
     ORDER BY id ASC'
);
$stmtDocs->execute([':pid' => $id]);
$documentos = $stmtDocs->fetchAll();

$stmtCentria = $pdo->prepare('SELECT * FROM centria_evaluaciones WHERE postulacion_id = :pid LIMIT 1');
$stmtCentria->execute([':pid' => $id]);
$centriaEval = $stmtCentria->fetch();

$stmtCobranzas = $pdo->prepare('SELECT * FROM cobranzas_evaluaciones WHERE postulacion_id = :pid LIMIT 1');
$stmtCobranzas->execute([':pid' => $id]);
$cobranzasEval = $stmtCobranzas->fetch();

$stmtPedagogico = $pdo->prepare('SELECT * FROM pedagogico_evaluaciones WHERE postulacion_id = :pid LIMIT 1');
$stmtPedagogico->execute([':pid' => $id]);
$pedagogicoEval = $stmtPedagogico->fetch();

$stmtComite = $pdo->prepare(
    'SELECT cv.*, u.nombre_completo AS votante_nombre
     FROM comite_votos cv
     LEFT JOIN usuarios u ON u.id = cv.usuario_id
     WHERE cv.postulacion_id = :pid
     ORDER BY cv.created_at ASC'
);
$stmtComite->execute([':pid' => $id]);
$comiteVotos = $stmtComite->fetchAll();

$asesorasList = [];
if (isSuperAdmin($user)) {
    $asesorasList = $pdo->query("SELECT id, nombre_completo FROM usuarios WHERE rol = 'asesora' AND activo = 1 ORDER BY nombre_completo ASC")->fetchAll();
}

$estadoMeta = getEstadoMeta($postulacion['estado']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalle <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?> | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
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
                    Postulación <?= htmlspecialchars($postulacion['codigo_seguimiento']) ?>
                    <span class="badge <?= htmlspecialchars($estadoMeta['class']) ?>" style="vertical-align:middle; margin-left:6px;">
                        <?= htmlspecialchars($estadoMeta['label']) ?>
                    </span>
                </h1>
            </div>

            <?php if (isSuperAdmin($user)): ?>
                <form method="POST" action="postulacion_detalle.php" onsubmit="return confirm('¿Está seguro de eliminar esta postulación y sus archivos adjuntos? Esta acción no se puede deshacer.');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                    <input type="hidden" name="id" value="<?= (int) $postulacion['id'] ?>">
                    <input type="hidden" name="action" value="delete">
                    <button type="submit" class="btn-danger">Eliminar postulación</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (isJefa($user)): ?>
            <div class="readonly-notice">
                Modo Supervisión (solo lectura): Está revisando y verificando esta postulación.
            </div>
        <?php endif; ?>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($flashError) ?></div>
        <?php endif; ?>

        <div class="detail-grid">
            <!-- Datos del postulante -->
            <section class="card">
                <h2 style="margin-top:0; font-size:1.05rem;">Datos del Postulante</h2>
                <div class="info-list">
                    <div class="info-item">
                        <span>Nombre completo</span>
                        <strong><?= htmlspecialchars($postulacion['postulante_nombres'] . ' ' . $postulacion['postulante_apellidos']) ?></strong>
                    </div>
                    <div class="info-item">
                        <span>Documento</span>
                        <strong><?= htmlspecialchars($postulacion['postulante_tipo_doc'] . ' ' . $postulacion['postulante_num_doc']) ?></strong>
                    </div>
                    <div class="info-item">
                        <span>Fecha de nacimiento</span>
                        <strong><?= htmlspecialchars($postulacion['postulante_fecha_nac']) ?></strong>
                    </div>
                    <div class="info-item">
                        <span>Nivel / Grado / Año</span>
                        <strong><?= htmlspecialchars($postulacion['nivel_postulacion'] . ' - ' . $postulacion['grado_postulacion'] . ' (' . $postulacion['anio_lectivo'] . ')') ?></strong>
                    </div>
                    <div class="info-item">
                        <span>¿Proviene de otro colegio?</span>
                        <strong><?= htmlspecialchars($postulacion['proviene_otro_colegio']) ?></strong>
                    </div>
                    <div class="info-item">
                        <span>Colegio de procedencia</span>
                        <strong><?= htmlspecialchars($postulacion['colegio_procedencia'] ?: 'No aplica / No indicado') ?></strong>
                    </div>
                </div>
            </section>

            <!-- Datos del PPFF -->
            <section class="card">
                <h2 style="margin-top:0; font-size:1.05rem;">Datos del Apoderado Principal, Padre y Madre</h2>
                <div class="info-list">
                    <div class="info-item">
                        <span>Apoderado Principal (<?= htmlspecialchars($postulacion['ppff_parentesco']) ?>)</span>
                        <strong><?= htmlspecialchars($postulacion['ppff_nombres'] . ' ' . $postulacion['ppff_apellidos']) ?></strong>
                    </div>
                    <div class="info-item">
                        <span>Documento del Apoderado</span>
                        <strong><?= htmlspecialchars($postulacion['ppff_tipo_doc'] . ' ' . $postulacion['ppff_num_doc']) ?></strong>
                    </div>
                    <div class="info-item">
                        <span>Celular / WhatsApp</span>
                        <strong><?= htmlspecialchars($postulacion['ppff_celular']) ?></strong>
                    </div>
                    <div class="info-item">
                        <span>Correo electrónico</span>
                        <strong><?= htmlspecialchars($postulacion['ppff_email']) ?></strong>
                    </div>
                    <?php if (!empty($postulacion['padre_nombres']) || !empty($postulacion['padre_apellidos'])): ?>
                        <div class="info-item">
                            <span>Padre<?= ($postulacion['apoderado_principal'] ?? '') === 'Padre' ? ' (Apoderado)' : '' ?></span>
                            <strong><?= htmlspecialchars(trim(($postulacion['padre_nombres'] ?? '') . ' ' . ($postulacion['padre_apellidos'] ?? ''))) ?> · <?= htmlspecialchars(($postulacion['padre_tipo_doc'] ?? 'DNI') . ' ' . ($postulacion['padre_num_doc'] ?? '')) ?></strong>
                            <small style="color:#64748b;display:block;"><?= htmlspecialchars(($postulacion['padre_celular'] ?? '-') . ' · ' . ($postulacion['padre_email'] ?? '-')) ?></small>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($postulacion['madre_nombres']) || !empty($postulacion['madre_apellidos'])): ?>
                        <div class="info-item">
                            <span>Madre<?= ($postulacion['apoderado_principal'] ?? '') === 'Madre' ? ' (Apoderado)' : '' ?></span>
                            <strong><?= htmlspecialchars(trim(($postulacion['madre_nombres'] ?? '') . ' ' . ($postulacion['madre_apellidos'] ?? ''))) ?> · <?= htmlspecialchars(($postulacion['madre_tipo_doc'] ?? 'DNI') . ' ' . ($postulacion['madre_num_doc'] ?? '')) ?></strong>
                            <small style="color:#64748b;display:block;"><?= htmlspecialchars(($postulacion['madre_celular'] ?? '-') . ' · ' . ($postulacion['madre_email'] ?? '-')) ?></small>
                        </div>
                    <?php endif; ?>
                    <?php if (($postulacion['tiene_otro_apoderado'] ?? 'No') === 'Si' && !empty($postulacion['otro_apoderado_nombres'])): ?>
                        <div class="info-item">
                            <span>Otro Apoderado Legal (<?= htmlspecialchars($postulacion['otro_apoderado_parentesco'] ?: 'Apoderado') ?>)</span>
                            <strong><?= htmlspecialchars(trim(($postulacion['otro_apoderado_nombres'] ?? '') . ' ' . ($postulacion['otro_apoderado_apellidos'] ?? ''))) ?> · <?= htmlspecialchars(($postulacion['otro_apoderado_tipo_doc'] ?? 'DNI') . ' ' . ($postulacion['otro_apoderado_num_doc'] ?? '')) ?></strong>
                            <small style="color:#64748b;display:block;"><?= htmlspecialchars(($postulacion['otro_apoderado_celular'] ?? '-') . ' · ' . ($postulacion['otro_apoderado_email'] ?? '-')) ?></small>
                        </div>
                    <?php endif; ?>
                    <div class="info-item">
                        <span>Distrito</span>
                        <strong><?= htmlspecialchars($postulacion['ppff_distrito'] ?: '-') ?></strong>
                    </div>
                    <div class="info-item">
                        <span>Situación laboral</span>
                        <strong><?= htmlspecialchars($postulacion['situacion_laboral']) ?></strong>
                    </div>
                    <div class="info-item">
                        <span>¿Tiene hermanos en el colegio?</span>
                        <strong><?= htmlspecialchars($postulacion['tiene_hermanos']) ?></strong>
                    </div>
                    <div class="info-item">
                        <span>Brochure aceptado</span>
                        <strong><?= (int) $postulacion['acepto_brochure'] === 1 ? 'Sí (' . htmlspecialchars((string) $postulacion['brochure_aceptado_at']) . ')' : 'No' ?></strong>
                    </div>
                </div>
                <?php if (!empty($postulacion['observaciones'])): ?>
                    <div style="margin-top:14px; padding:10px 12px; background:#f8fafd; border-radius:8px; font-size:0.85rem;">
                        <strong>Observaciones del PPFF:</strong><br>
                        <?= nl2br(htmlspecialchars($postulacion['observaciones'])) ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <!-- Comprobante de pago y documentos -->
        <section class="card">
            <h2 style="margin-top:0; font-size:1.05rem;">Comprobante de Pago y Documentos Adjuntos</h2>

            <div class="doc-row" style="background: var(--cs-gold-soft); border-color: rgba(247,181,25,0.45);">
                <div>
                    <strong>Comprobante de pago — Derecho de Postulación</strong><br>
                    <small style="color:#6b4700;"><?= htmlspecialchars($postulacion['comprobante_nombre_original']) ?></small>
                </div>
                <a href="ver_archivo.php?tipo=comprobante&id=<?= (int) $postulacion['id'] ?>" target="_blank" rel="noopener noreferrer" class="btn-primary" style="padding:7px 14px; font-size:0.82rem;">
                    Ver comprobante
                </a>
            </div>

            <?php if ($centriaEval): ?>
                <div class="doc-row" style="background: #f0fdf4; border-color: #bbf7d0;">
                    <div>
                        <strong>Informe Psicológico CENTRIA (Completado)</strong><br>
                        <small style="color:#166534;">
                            Resultado: <strong><?= htmlspecialchars($centriaEval['recomendacion_tipo']) ?></strong>
                            · Emitido el <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $centriaEval['generado_at']))) ?>
                        </small>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <a href="descargar_centria_pdf.php?id=<?= (int) $postulacion['id'] ?>" class="btn-primary" style="padding:7px 14px; font-size:0.82rem; background:#15803d;">
                            Descargar PDF
                        </a>
                        <?php if (!empty($centriaEval['pdf_drive_url'])): ?>
                            <a href="<?= htmlspecialchars($centriaEval['pdf_drive_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn-secondary" style="padding:7px 14px; font-size:0.82rem;">
                                Ver en Drive
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($cobranzasEval): ?>
                <div class="doc-row" style="background: #eef2ff; border-color: #c7d2fe;">
                    <div>
                        <strong>Informe Financiero COBRANZAS (Evaluado)</strong><br>
                        <small style="color:#3730a3;">
                            Resultado: <strong><?= htmlspecialchars($cobranzasEval['recomendacion_tipo']) ?></strong>
                            · Emitido el <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $cobranzasEval['generado_at']))) ?>
                        </small><br>
                        <small style="color:var(--cs-text-muted);"><?= htmlspecialchars($cobranzasEval['recomendacion_detalle']) ?></small>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <a href="descargar_cobranzas_pdf.php?id=<?= (int) $postulacion['id'] ?>" class="btn-primary" style="padding:7px 14px; font-size:0.82rem; background:#3730a3;">
                            Descargar PDF
                        </a>
                        <?php if (!empty($cobranzasEval['pdf_drive_url'])): ?>
                            <a href="<?= htmlspecialchars($cobranzasEval['pdf_drive_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn-secondary" style="padding:7px 14px; font-size:0.82rem;">
                                Ver en Drive
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($pedagogicoEval): ?>
                <div class="doc-row" style="background: #fffbeb; border-color: #fde68a;">
                    <div>
                        <strong>Informe Pedagógico — Experiencia en Aula y Conocimientos (Evaluado)</strong><br>
                        <small style="color:#92400e;">
                            Resultado: <strong><?= htmlspecialchars($pedagogicoEval['recomendacion_tipo']) ?></strong>
                            · Emitido el <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $pedagogicoEval['generado_at']))) ?>
                        </small><br>
                        <small style="color:var(--cs-text-muted);"><?= htmlspecialchars($pedagogicoEval['recomendacion_detalle']) ?></small>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <a href="descargar_pedagogico_pdf.php?id=<?= (int) $postulacion['id'] ?>" class="btn-primary" style="padding:7px 14px; font-size:0.82rem; background:#b45309;">
                            Descargar PDF
                        </a>
                        <?php if (!empty($pedagogicoEval['pdf_drive_url'])): ?>
                            <a href="<?= htmlspecialchars($pedagogicoEval['pdf_drive_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn-secondary" style="padding:7px 14px; font-size:0.82rem;">
                                Ver en Drive
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($postulacion['estado'] === 'comite_admision' || count($comiteVotos) > 0): ?>
                <div class="doc-row" style="background:#f8fafc; border-color:#cbd5e1; flex-direction:column; align-items:stretch;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
                        <strong>Decisión del Comité de Admisión</strong>
                        <?php if (isComiteMember($user) || isSuperAdmin($user)): ?>
                            <a href="comite_admision.php" class="btn-secondary" style="padding:5px 12px; font-size:0.78rem;">Ir a Comité de Admisión</a>
                        <?php endif; ?>
                    </div>
                    <?php if (count($comiteVotos) === 0): ?>
                        <small style="color:var(--cs-text-muted);">Pendiente de votación por el Director Pedagógico, Coordinadora de Nivel y Jefa de Admisión.</small>
                    <?php else: ?>
                        <div style="display:flex; gap:10px; flex-wrap:wrap;">
                            <?php foreach ($comiteVotos as $cv): ?>
                                <span class="badge <?= $cv['decision'] === 'aprobar' ? 'badge-approved' : 'badge-rejected' ?>">
                                    <?= htmlspecialchars($cv['votante_nombre'] ?: $cv['miembro_rol']) ?>: <?= $cv['decision'] === 'aprobar' ? '✓ Aprobar' : '✗ Desaprobar' ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (count($documentos) === 0): ?>
                <p style="color:var(--cs-text-muted); font-size:0.88rem;">No hay documentos adicionales adjuntos.</p>
            <?php else: ?>
                <?php foreach ($documentos as $doc): ?>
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

        <!-- Seguimiento y Estado -->
        <section class="card">
            <h2 style="margin-top:0; font-size:1.05rem;">Estado y Seguimiento Interno</h2>

            <?php if (isJefa($user)): ?>
                <div class="info-list">
                    <div class="info-item">
                        <span>Asesora asignada</span>
                        <strong><?= htmlspecialchars($postulacion['asesora_nombre'] ?? 'Sin asignar') ?></strong>
                    </div>
                    <div class="info-item">
                        <span>Estado actual</span>
                        <strong><?= htmlspecialchars($estadoMeta['label']) ?></strong>
                    </div>
                </div>
                <div style="margin-top:12px; padding:12px; background:#f8fafd; border-radius:8px; font-size:0.88rem;">
                    <strong>Notas internas:</strong><br>
                    <?= $postulacion['notas_internas'] ? nl2br(htmlspecialchars($postulacion['notas_internas'])) : '<span style="color:var(--cs-text-muted);">Sin notas registradas.</span>' ?>
                </div>
            <?php else: ?>
                <form method="POST" action="postulacion_detalle.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                    <input type="hidden" name="id" value="<?= (int) $postulacion['id'] ?>">
                    <input type="hidden" name="action" value="update_status">

                    <div class="detail-grid" style="margin-bottom:14px;">
                        <div class="filter-group">
                            <label for="estado">Estado de la postulación</label>
                            <select id="estado" name="estado" class="form-control">
                                <option value="pendiente_revision" <?= $postulacion['estado'] === 'pendiente_revision' ? 'selected' : '' ?>>Pendiente de revisión</option>
                                <option value="en_proceso" <?= $postulacion['estado'] === 'en_proceso' ? 'selected' : '' ?>>En proceso</option>
                                <option value="observado" <?= $postulacion['estado'] === 'observado' ? 'selected' : '' ?>>Observado</option>
                                <option value="evaluacion_completa" <?= $postulacion['estado'] === 'evaluacion_completa' ? 'selected' : '' ?>>Evaluación completa</option>
                                <option value="aprobado" <?= $postulacion['estado'] === 'aprobado' ? 'selected' : '' ?>>Aprobado</option>
                                <option value="rechazado" <?= $postulacion['estado'] === 'rechazado' ? 'selected' : '' ?>>Rechazado</option>
                            </select>
                        </div>

                        <?php if (isSuperAdmin($user)): ?>
                            <div class="filter-group">
                                <label for="asesora_id">Asesora asignada</label>
                                <select id="asesora_id" name="asesora_id" class="form-control">
                                    <option value="0">Sin asignar</option>
                                    <?php foreach ($asesorasList as $as): ?>
                                        <option value="<?= (int) $as['id'] ?>" <?= (int) $postulacion['asesora_id'] === (int) $as['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($as['nombre_completo']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="filter-group" style="margin-bottom:16px;">
                        <label for="notas_internas">Notas internas de seguimiento</label>
                        <textarea id="notas_internas" name="notas_internas" class="form-control" rows="3" placeholder="Ej. Se verificó comprobante, entrevista programada para el viernes..."><?= htmlspecialchars((string) ($postulacion['notas_internas'] ?? '')) ?></textarea>
                    </div>

                    <button type="submit" class="btn-primary">Guardar cambios</button>
                </form>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
