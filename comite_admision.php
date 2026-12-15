<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireRole(['director_pedagogico', 'coord_inicial', 'coord_primaria', 'coord_secundaria', 'jefa', 'super_admin']);
$activePage = 'comite';
$pdo = getDbConnection();

$flashSuccess = '';
$flashError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token de seguridad inválido.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $postId = (int) ($_POST['postulacion_id'] ?? 0);

        if ($action === 'votar' && $postId > 0) {
            $decision = (string) ($_POST['decision'] ?? '');
            $obs      = trim((string) ($_POST['observacion'] ?? ''));

            $stP = $pdo->prepare('SELECT id, nivel_postulacion, estado FROM postulaciones WHERE id = :id LIMIT 1');
            $stP->execute([':id' => $postId]);
            $pRow = $stP->fetch();

            if (!$pRow) {
                $flashError = 'Postulación no encontrada.';
            } else {
                $miembroRol = getComiteMiembroRol($user, (string) $pRow['nivel_postulacion']);
                if ($miembroRol === null) {
                    http_response_code(403);
                    exit('No tiene permisos para votar en el Comité de Admisión para este nivel.');
                }
                if (!in_array($decision, ['aprobar', 'desaprobar'], true)) {
                    $flashError = 'Decisión inválida.';
                } else {
                    $stDup = $pdo->prepare('SELECT id FROM comite_votos WHERE postulacion_id = :pid AND miembro_rol = :mr LIMIT 1');
                    $stDup->execute([':pid' => $postId, ':mr' => $miembroRol]);
                    if ($stDup->fetch()) {
                        $flashError = 'Su voto ya fue registrado y no puede editarse. Solo el Super Administrador puede resetear la votación.';
                    } else {
                        $ins = $pdo->prepare(
                            'INSERT INTO comite_votos (postulacion_id, miembro_rol, usuario_id, decision, observacion)
                             VALUES (:pid, :mr, :uid, :dec, :obs)'
                        );
                        $ins->execute([
                            ':pid' => $postId,
                            ':mr'  => $miembroRol,
                            ':uid' => (int) $user['id'],
                            ':dec' => $decision,
                            ':obs' => $obs !== '' ? $obs : null,
                        ]);

                        $finalEstado = resolverVotosComite($pdo, $postId);
                        if ($finalEstado !== null) {
                            $flashSuccess = 'Voto registrado. Con los 3 votos del Comité completos, el postulante quedó: ' . strtoupper($finalEstado) . '.';
                        } else {
                            $flashSuccess = 'Su voto fue registrado y bloqueado correctamente. Se espera el voto de los demás integrantes del Comité.';
                        }
                    }
                }
            }
        } elseif ($action === 'reset_votos' && $postId > 0) {
            if (!isSuperAdmin($user)) {
                http_response_code(403);
                exit('Solo el Super Administrador puede resetear los votos del Comité de Admisión.');
            }
            $pdo->prepare('DELETE FROM comite_votos WHERE postulacion_id = :pid')->execute([':pid' => $postId]);
            $pdo->prepare("UPDATE postulaciones SET estado = 'comite_admision' WHERE id = :pid")->execute([':pid' => $postId]);
            $flashSuccess = 'Votos del Comité reseteados. Los integrantes pueden volver a emitir su decisión.';
        }
    }
}

$nivelAsignado = getPedagogicoNivelForRole($user['rol']);
$filtro = trim((string) ($_GET['filtro'] ?? ''));

$where = ["(p.estado = 'comite_admision' OR EXISTS (SELECT 1 FROM comite_votos cv2 WHERE cv2.postulacion_id = p.id))"];
$params = [];
if ($nivelAsignado !== null) {
    $where[] = 'p.nivel_postulacion = :niv';
    $params[':niv'] = $nivelAsignado;
}
if ($filtro === 'pendiente') {
    $where[] = "p.estado = 'comite_admision'";
} elseif ($filtro === 'resuelto') {
    $where[] = "p.estado IN ('aprobado', 'rechazado')";
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$sql = "SELECT
            p.id,
            p.codigo_seguimiento,
            p.postulante_nombres,
            p.postulante_apellidos,
            p.nivel_postulacion,
            p.grado_postulacion,
            p.estado,
            ce.id AS centria_eval_id,
            ce.recomendacion_tipo AS centria_rec,
            ce.recomendacion_detalle AS centria_det,
            cobe.id AS cob_eval_id,
            cobe.recomendacion_tipo AS cob_rec,
            cobe.recomendacion_detalle AS cob_det,
            pede.id AS ped_eval_id,
            pede.recomendacion_tipo AS ped_rec,
            pede.recomendacion_detalle AS ped_det
        FROM postulaciones p
        LEFT JOIN centria_evaluaciones ce ON ce.postulacion_id = p.id
        LEFT JOIN cobranzas_evaluaciones cobe ON cobe.postulacion_id = p.id
        LEFT JOIN pedagogico_evaluaciones pede ON pede.postulacion_id = p.id
        {$whereSql}
        ORDER BY (p.estado = 'comite_admision') DESC, p.updated_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$casos = $stmt->fetchAll();

// Cargar votos por postulación
$votosPorPost = [];
if (count($casos) > 0) {
    $ids = array_map(static fn($r) => (int) $r['id'], $casos);
    $inPlaceholders = implode(',', array_fill(0, count($ids), '?'));
    $stV = $pdo->prepare(
        "SELECT cv.*, u.nombre_completo AS votante_nombre
         FROM comite_votos cv
         LEFT JOIN usuarios u ON u.id = cv.usuario_id
         WHERE cv.postulacion_id IN ({$inPlaceholders})
         ORDER BY cv.created_at ASC"
    );
    $stV->execute($ids);
    foreach ($stV->fetchAll() as $v) {
        $votosPorPost[(int) $v['postulacion_id']][$v['miembro_rol']] = $v;
    }
}

$miembrosLabels = [
    'director_pedagogico' => 'Director Pedagógico',
    'coordinadora_nivel'  => 'Coordinadora de Nivel',
    'jefa'                => 'Jefa de Admisión',
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comité de Admisión | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="assets/logo/ICON.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/panel.css?v=3">
</head>
<body>
    <?php require __DIR__ . '/includes/navbar.php'; ?>

    <main class="panel-container">
        <section class="card" style="border-left:6px solid #f7b519;">
            <h1 style="margin:0 0 4px; font-size:1.3rem;">Comité de Admisión — Toma de Decisión</h1>
            <p style="margin:0; font-size:0.88rem; color:var(--cs-text-muted);">
                Casos con al menos una observación o no recomendación. Conformado por el <strong>Director Pedagógico</strong>, la <strong>Coordinadora del Nivel</strong> y la <strong>Jefa de Admisión</strong>. Una vez emitido el voto, no se puede editar (solo el Super Admin puede resetearlo).
            </p>
        </section>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($flashError) ?></div>
        <?php endif; ?>

        <section class="card">
            <form method="GET" action="comite_admision.php" class="filters-bar">
                <div class="filter-group" style="max-width:250px;">
                    <label for="filtro">Estado del caso</label>
                    <select id="filtro" name="filtro" class="form-control">
                        <option value="">Todos</option>
                        <option value="pendiente" <?= $filtro === 'pendiente' ? 'selected' : '' ?>>Pendiente de decisión</option>
                        <option value="resuelto" <?= $filtro === 'resuelto' ? 'selected' : '' ?>>Ya resuelto</option>
                    </select>
                </div>
                <div style="display:flex; gap:8px;">
                    <button type="submit" class="btn-primary">Filtrar</button>
                    <a href="comite_admision.php" class="btn-secondary">Limpiar</a>
                </div>
            </form>

            <?php if (count($casos) === 0): ?>
                <p style="text-align:center; padding:28px; color:var(--cs-text-muted);">
                    No hay postulantes pendientes en el Comité de Admisión en este momento.
                </p>
            <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:18px;">
                    <?php foreach ($casos as $row): ?>
                        <?php
                        $pid = (int) $row['id'];
                        $estadoMeta = getEstadoMeta((string) $row['estado']);
                        $flujoRow = getFlujoPorGrado((string) $row['nivel_postulacion'], (string) $row['grado_postulacion']);
                        $votosHere = $votosPorPost[$pid] ?? [];
                        $miRolComite = getComiteMiembroRol($user, (string) $row['nivel_postulacion']);
                        $yaVote = $miRolComite !== null && isset($votosHere[$miRolComite]);
                        ?>
                        <div class="card" style="margin:0; border:1px solid var(--cs-border); background:#fcfdff;">
                            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
                                <div>
                                    <span style="font-size:0.78rem; color:var(--cs-text-muted); font-weight:700;"><?= htmlspecialchars($row['codigo_seguimiento']) ?></span>
                                    <h3 style="margin:2px 0; font-size:1.08rem;">
                                        <?= htmlspecialchars($row['postulante_nombres'] . ' ' . $row['postulante_apellidos']) ?>
                                    </h3>
                                    <span style="font-size:0.84rem; color:var(--cs-text-muted);">
                                        <?= htmlspecialchars($row['nivel_postulacion'] . ' - ' . $row['grado_postulacion']) ?>
                                    </span>
                                </div>
                                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                    <span class="badge <?= htmlspecialchars($estadoMeta['class']) ?>">
                                        <?= htmlspecialchars($estadoMeta['label']) ?>
                                    </span>
                                    <?php if (isSuperAdmin($user) && count($votosHere) > 0): ?>
                                        <form method="POST" action="comite_admision.php" style="margin:0;" class="comite-reset-form" data-postulante="<?= htmlspecialchars($row['postulante_nombres'] . ' ' . $row['postulante_apellidos']) ?>">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="reset_votos">
                                            <input type="hidden" name="postulacion_id" value="<?= $pid ?>">
                                            <button type="button" class="btn-secondary comite-reset-trigger" style="padding:5px 10px; font-size:0.76rem; color:#dc2626; border-color:#fecaca;">
                                                Resetear votos (Admin)
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Resumen de informes de las áreas -->
                            <div class="detail-grid" style="margin-bottom:14px;">
                                <div class="info-item">
                                    <span>Centria</span>
                                    <strong><?= htmlspecialchars((string) ($row['centria_rec'] ?: 'Sin informe')) ?></strong>
                                    <?php if (!empty($row['centria_eval_id'])): ?>
                                        <small style="display:block; color:var(--cs-text-muted); margin-top:2px;"><?= htmlspecialchars((string) $row['centria_det']) ?></small>
                                        <a href="descargar_centria_pdf.php?id=<?= $pid ?>" style="font-size:0.76rem;">Descargar PDF Centria</a>
                                    <?php endif; ?>
                                </div>
                                <div class="info-item">
                                    <span>Cobranzas</span>
                                    <strong><?= htmlspecialchars((string) ($row['cob_rec'] ?: 'Sin informe')) ?></strong>
                                    <?php if (!empty($row['cob_eval_id'])): ?>
                                        <small style="display:block; color:var(--cs-text-muted); margin-top:2px;"><?= htmlspecialchars((string) $row['cob_det']) ?></small>
                                        <a href="descargar_cobranzas_pdf.php?id=<?= $pid ?>" style="font-size:0.76rem;">Descargar PDF Cobranzas</a>
                                    <?php endif; ?>
                                </div>
                                <?php if ($flujoRow['requiere_experiencia_examen']): ?>
                                    <div class="info-item">
                                        <span>Pedagógico</span>
                                        <strong><?= htmlspecialchars((string) ($row['ped_rec'] ?: 'Sin informe')) ?></strong>
                                        <?php if (!empty($row['ped_eval_id'])): ?>
                                            <small style="display:block; color:var(--cs-text-muted); margin-top:2px;"><?= htmlspecialchars((string) $row['ped_det']) ?></small>
                                            <a href="descargar_pedagogico_pdf.php?id=<?= $pid ?>" style="font-size:0.76rem;">Descargar PDF Pedagógico</a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Estado de los 3 votos del Comité -->
                            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:10px; margin-bottom:12px;">
                                <?php foreach ($miembrosLabels as $mKey => $mLabel): ?>
                                    <?php $v = $votosHere[$mKey] ?? null; ?>
                                    <div style="padding:10px 12px; border-radius:10px; border:1px solid var(--cs-border); background:#ffffff;">
                                        <div style="font-size:0.76rem; color:var(--cs-text-muted); font-weight:700;"><?= htmlspecialchars($mLabel) ?></div>
                                        <?php if ($v): ?>
                                            <div style="margin-top:4px;">
                                                <span class="badge <?= $v['decision'] === 'aprobar' ? 'badge-approved' : 'badge-rejected' ?>">
                                                    <?= $v['decision'] === 'aprobar' ? '✓ Aprobar' : '✗ Desaprobar' ?>
                                                </span>
                                            </div>
                                            <small style="display:block; color:var(--cs-text-muted); margin-top:4px;">
                                                <?= htmlspecialchars($v['votante_nombre'] ?: '') ?> · <?= htmlspecialchars(date('d/m H:i', strtotime((string) $v['created_at']))) ?>
                                            </small>
                                            <?php if (!empty($v['observacion'])): ?>
                                                <small style="display:block; margin-top:3px;"><?= htmlspecialchars($v['observacion']) ?></small>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <div style="margin-top:4px;">
                                                <span class="badge badge-pending">Pendiente de voto</span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Formulario de voto para el miembro actual -->
                            <?php if ($miRolComite !== null && !$yaVote && $row['estado'] === 'comite_admision'): ?>
                                <form method="POST" action="comite_admision.php" class="comite-vote-form" data-postulante="<?= htmlspecialchars($row['postulante_nombres'] . ' ' . $row['postulante_apellidos']) ?>" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap; padding-top:10px; border-top:1px dashed var(--cs-border);">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="votar">
                                    <input type="hidden" name="postulacion_id" value="<?= $pid ?>">
                                    <input type="hidden" name="decision" value="">
                                    <input type="text" name="observacion" class="form-control" style="flex:1; min-width:220px;" placeholder="Comentario breve del comité (opcional)">
                                    <button type="button" class="btn-primary comite-vote-btn" data-decision="aprobar" style="background:#15803d;">
                                        ✓ Aprobar
                                    </button>
                                    <button type="button" class="btn-primary comite-vote-btn" data-decision="desaprobar" style="background:#dc2626;">
                                        ✗ Desaprobar
                                    </button>
                                </form>
                            <?php elseif ($yaVote): ?>
                                <div style="font-size:0.8rem; color:var(--cs-text-muted); padding-top:6px;">
                                    ✓ Su voto ya quedó registrado y bloqueado.
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <!-- MODAL MODERNO DE CONFIRMACIÓN DE VOTO / RESET -->
    <div class="modal-backdrop" id="comiteConfirmModal" aria-hidden="true">
        <div class="modal-dialog" style="max-width:460px;" role="dialog" aria-modal="true" aria-labelledby="comiteModalTitle">
            <div class="modal-header">
                <h3 id="comiteModalTitle">Confirmar Decisión</h3>
                <button type="button" class="modal-close" data-close-comite-modal aria-label="Cerrar">&times;</button>
            </div>
            <div class="modal-body" style="text-align:center; padding-top:10px;">
                <div id="comiteModalIcon" style="width:54px; height:54px; border-radius:50%; margin:0 auto 12px; display:flex; align-items:center; justify-content:center; font-size:1.5rem; font-weight:800;"></div>
                <p id="comiteModalPostulante" style="margin:0 0 6px; font-weight:800; font-size:1.05rem; color:var(--cs-text);"></p>
                <p id="comiteModalDesc" style="margin:0 0 10px; font-size:0.88rem; color:var(--cs-text-muted); line-height:1.5;"></p>
                <div id="comiteModalObsBox" style="display:none; background:#f8fafc; border:1px solid var(--cs-border); border-radius:10px; padding:8px 12px; font-size:0.82rem; color:var(--cs-text); text-align:left;"></div>
            </div>
            <div class="modal-footer" style="justify-content:center; gap:10px;">
                <button type="button" class="btn-secondary" data-close-comite-modal>Cancelar</button>
                <button type="button" class="btn-primary" id="comiteModalConfirmBtn">Confirmar</button>
            </div>
        </div>
    </div>

    <script>
        const comiteModal = document.getElementById('comiteConfirmModal');
        const comiteIcon  = document.getElementById('comiteModalIcon');
        const comiteTitle = document.getElementById('comiteModalTitle');
        const comitePost  = document.getElementById('comiteModalPostulante');
        const comiteDesc  = document.getElementById('comiteModalDesc');
        const comiteObs   = document.getElementById('comiteModalObsBox');
        const comiteOkBtn = document.getElementById('comiteModalConfirmBtn');
        let pendingComiteForm = null;

        document.querySelectorAll('.comite-vote-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const form = btn.closest('.comite-vote-form');
                if (!form) return;
                const decision = btn.dataset.decision;
                const obsVal = (form.querySelector('input[name="observacion"]')?.value || '').trim();
                form.querySelector('input[name="decision"]').value = decision;
                pendingComiteForm = form;

                const esAprobar = decision === 'aprobar';
                comiteTitle.textContent = esAprobar ? 'Confirmar Voto: APROBAR' : 'Confirmar Voto: DESAPROBAR';
                comitePost.textContent = form.dataset.postulante || 'Postulante';
                comiteIcon.textContent = esAprobar ? '✓' : '✗';
                comiteIcon.style.background = esAprobar ? '#dcfce7' : '#fee2e2';
                comiteIcon.style.color = esAprobar ? '#15803d' : '#dc2626';
                comiteDesc.textContent = esAprobar
                    ? 'Está por emitir su voto para APROBAR al postulante. Una vez registrado, no podrá editarlo.'
                    : 'Está por emitir su voto para DESAPROBAR al postulante. Una vez registrado, no podrá editarlo.';

                if (obsVal !== '') {
                    comiteObs.style.display = 'block';
                    comiteObs.innerHTML = '<strong>Comentario:</strong> ' + obsVal.replace(/[&<>"']/g, (m) => ({
                        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
                    }[m]));
                } else {
                    comiteObs.style.display = 'none';
                }

                comiteOkBtn.textContent = esAprobar ? 'Sí, Aprobar' : 'Sí, Desaprobar';
                comiteOkBtn.style.background = esAprobar ? '#15803d' : '#dc2626';
                comiteModal.classList.add('open');
            });
        });

        document.querySelectorAll('.comite-reset-trigger').forEach((btn) => {
            btn.addEventListener('click', () => {
                const form = btn.closest('.comite-reset-form');
                if (!form) return;
                pendingComiteForm = form;
                comiteTitle.textContent = 'Resetear Votación del Comité';
                comitePost.textContent = form.dataset.postulante || 'Postulante';
                comiteIcon.textContent = '↺';
                comiteIcon.style.background = '#fef3c7';
                comiteIcon.style.color = '#b45309';
                comiteDesc.textContent = 'Se eliminarán todos los votos emitidos para este postulante y los integrantes del Comité podrán volver a votar.';
                comiteObs.style.display = 'none';
                comiteOkBtn.textContent = 'Sí, Resetear Votos';
                comiteOkBtn.style.background = '#dc2626';
                comiteModal.classList.add('open');
            });
        });

        comiteOkBtn.addEventListener('click', () => {
            if (!pendingComiteForm) return;
            comiteOkBtn.disabled = true;
            comiteModal.classList.remove('open');
            if (typeof window.showSystemLoader === 'function') {
                window.showSystemLoader('Registrando decisión...', 'Guardando votación del Comité de Admisión.');
            }
            pendingComiteForm.submit();
        });

        document.querySelectorAll('[data-close-comite-modal]').forEach((b) => {
            b.addEventListener('click', () => comiteModal.classList.remove('open'));
        });
        comiteModal.addEventListener('click', (e) => {
            if (e.target === comiteModal) comiteModal.classList.remove('open');
        });
    </script>
</body>
</html>
