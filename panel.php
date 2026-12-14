<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireRole(['asesora', 'jefa', 'super_admin']);
$activePage = 'panel';

$pdo = getDbConnection();

$flashSuccess = '';
$flashError   = '';

// Guardar agenda desde el modal del calendario
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_schedule') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token de seguridad inválido. Recargue la página.';
    } elseif (isJefa($user)) {
        http_response_code(403);
        exit('El perfil de Jefa de Admisión es solo de revisión y verificación.');
    } else {
        $postId = (int) ($_POST['postulacion_id'] ?? 0);
        $stmtTarget = $pdo->prepare('SELECT id, asesora_id, nivel_postulacion, grado_postulacion, estado FROM postulaciones WHERE id = :id LIMIT 1');
        $stmtTarget->execute([':id' => $postId]);
        $targetPost = $stmtTarget->fetch();

        if (!$targetPost) {
            $flashError = 'Postulación no encontrada.';
        } elseif (!canManagePostulacion($user, $targetPost)) {
            http_response_code(403);
            exit('No tiene permisos para agendar en esta postulación.');
        } else {
            $flujoPost = getFlujoPorGrado($targetPost['nivel_postulacion'], $targetPost['grado_postulacion']);
            $validCitaEstados = ['pendiente', 'programada', 'realizada', 'reprogramada', 'no_asistio'];

            $ecFecha   = trim((string) ($_POST['entrevista_centria_fecha'] ?? ''));
            $ecHora    = trim((string) ($_POST['entrevista_centria_hora'] ?? ''));
            $ecHoraFin = trim((string) ($_POST['entrevista_centria_hora_fin'] ?? ''));
            $ecEstado  = (string) ($_POST['entrevista_centria_estado'] ?? 'pendiente');
            $ecNotas   = trim((string) ($_POST['entrevista_centria_notas'] ?? ''));

            $eeFecha   = trim((string) ($_POST['experiencia_examen_fecha'] ?? ''));
            $eeHora    = trim((string) ($_POST['experiencia_examen_hora'] ?? ''));
            $eeHoraFin = trim((string) ($_POST['experiencia_examen_hora_fin'] ?? ''));
            $eeEstado  = (string) ($_POST['experiencia_examen_estado'] ?? 'pendiente');
            $eeNotas   = trim((string) ($_POST['experiencia_examen_notas'] ?? ''));

            if ($flujoPost['requiere_experiencia_examen'] && $ecFecha !== '' && $eeFecha !== '' && $eeFecha <= $ecFecha) {
                $flashError = 'La experiencia en aula y examen de conocimientos debe agendarse en un día posterior y distinto a la Entrevista con Centria.';
            } elseif (($ecHora !== '' && $ecHoraFin !== '' && $ecHoraFin <= $ecHora)
                || ($flujoPost['requiere_experiencia_examen'] && $eeHora !== '' && $eeHoraFin !== '' && $eeHoraFin <= $eeHora)) {
                $flashError = 'La hora de fin debe ser posterior a la hora de inicio.';
            } else {
                $slotCheck = ['available' => true];
                if ($ecFecha !== '') {
                    $slotCheck = checkCentriaSlotAvailability(
                        $pdo,
                        $ecFecha,
                        $ecHora !== '' ? $ecHora : null,
                        $ecHoraFin !== '' ? $ecHoraFin : null,
                        $postId
                    );
                }

                $pedCheck = ['available' => true];
                if ($flujoPost['requiere_experiencia_examen'] && $eeFecha !== '') {
                    $pedCheck = checkPedagogicoSlotAvailability(
                        $pdo,
                        (string) $targetPost['nivel_postulacion'],
                        $eeFecha,
                        $eeHora !== '' ? $eeHora : null,
                        $eeHoraFin !== '' ? $eeHoraFin : null
                    );
                }

                if (!$slotCheck['available']) {
                    $flashError = $slotCheck['reason'] . ' Elija otro horario disponible en Centria.';
                } elseif (!$pedCheck['available']) {
                    $flashError = $pedCheck['reason'] . ' Elija otro horario disponible en Agenda Pedagógica.';
                } else {
                    if (!in_array($ecEstado, $validCitaEstados, true)) $ecEstado = 'pendiente';
                    if (!in_array($eeEstado, $validCitaEstados, true)) $eeEstado = 'pendiente';

                    if ($ecFecha !== '' && $ecEstado === 'pendiente') $ecEstado = 'programada';
                    if ($flujoPost['requiere_experiencia_examen'] && $eeFecha !== '' && $eeEstado === 'pendiente') {
                        $eeEstado = 'programada';
                    }

                    $nuevoEstadoGeneral = calcularEstadoAutomatico([
                        'estado'                     => $targetPost['estado'],
                        'nivel_postulacion'          => $targetPost['nivel_postulacion'],
                        'grado_postulacion'          => $targetPost['grado_postulacion'],
                        'entrevista_centria_fecha'   => $ecFecha !== '' ? $ecFecha : null,
                        'entrevista_centria_estado'  => $ecEstado,
                        'experiencia_examen_fecha'   => ($flujoPost['requiere_experiencia_examen'] && $eeFecha !== '') ? $eeFecha : null,
                        'experiencia_examen_estado'  => $flujoPost['requiere_experiencia_examen'] ? $eeEstado : 'pendiente',
                    ]);

                    $updAgenda = $pdo->prepare(
                        'UPDATE postulaciones SET
                            entrevista_centria_fecha = :ec_fecha,
                            entrevista_centria_hora = :ec_hora,
                            entrevista_centria_hora_fin = :ec_hora_fin,
                            entrevista_centria_estado = :ec_estado,
                            entrevista_centria_notas = :ec_notas,
                            experiencia_examen_fecha = :ee_fecha,
                            experiencia_examen_hora = :ee_hora,
                            experiencia_examen_hora_fin = :ee_hora_fin,
                            experiencia_examen_estado = :ee_estado,
                            experiencia_examen_notas = :ee_notas,
                            estado = :estado_general
                         WHERE id = :id'
                    );
                    $updAgenda->execute([
                        ':ec_fecha'       => $ecFecha !== '' ? $ecFecha : null,
                        ':ec_hora'        => $ecHora !== '' ? $ecHora : null,
                        ':ec_hora_fin'    => ($ecHora !== '' && $ecHoraFin !== '') ? $ecHoraFin : null,
                        ':ec_estado'      => $ecEstado,
                        ':ec_notas'       => $ecNotas !== '' ? $ecNotas : null,
                        ':ee_fecha'       => ($flujoPost['requiere_experiencia_examen'] && $eeFecha !== '') ? $eeFecha : null,
                        ':ee_hora'        => ($flujoPost['requiere_experiencia_examen'] && $eeHora !== '') ? $eeHora : null,
                        ':ee_hora_fin'    => ($flujoPost['requiere_experiencia_examen'] && $eeHora !== '' && $eeHoraFin !== '') ? $eeHoraFin : null,
                        ':ee_estado'      => $flujoPost['requiere_experiencia_examen'] ? $eeEstado : 'pendiente',
                        ':ee_notas'       => ($flujoPost['requiere_experiencia_examen'] && $eeNotas !== '') ? $eeNotas : null,
                        ':estado_general' => $nuevoEstadoGeneral,
                        ':id'             => $postId,
                    ]);

                    $estadoAutoLabel = getEstadoMeta($nuevoEstadoGeneral)['label'];
                    $flashSuccess = "Agenda guardada. Estado actualizado automáticamente a: {$estadoAutoLabel}.";
                }
            }
        }
    }
}

// Filtros
$filtroEstado  = trim((string) ($_GET['estado'] ?? ''));
$filtroNivel   = trim((string) ($_GET['nivel'] ?? ''));
$filtroAsesora = (int) ($_GET['asesora_id'] ?? 0);
$busqueda      = trim((string) ($_GET['q'] ?? ''));

$where = [];
$params = [];

// Cada asesora SOLO ve sus propios postulantes
if (isAsesora($user)) {
    $where[] = 'p.asesora_id = :mi_asesora_id';
    $params[':mi_asesora_id'] = (int) $user['id'];
} elseif ($filtroAsesora > 0) {
    $where[] = 'p.asesora_id = :filtro_asesora';
    $params[':filtro_asesora'] = $filtroAsesora;
}

if ($filtroEstado !== '' && in_array($filtroEstado, ['pendiente_revision', 'en_proceso', 'observado', 'evaluacion_completa', 'aprobado', 'rechazado'], true)) {
    $where[] = 'p.estado = :estado';
    $params[':estado'] = $filtroEstado;
}

if ($filtroNivel !== '' && in_array($filtroNivel, ['Inicial', 'Primaria', 'Secundaria'], true)) {
    $where[] = 'p.nivel_postulacion = :nivel';
    $params[':nivel'] = $filtroNivel;
}

if ($busqueda !== '') {
    $where[] = '(p.codigo_seguimiento LIKE :q1 OR p.postulante_nombres LIKE :q2 OR p.postulante_apellidos LIKE :q3 OR p.postulante_num_doc LIKE :q4 OR p.ppff_nombres LIKE :q5 OR p.ppff_apellidos LIKE :q6)';
    $like = '%' . $busqueda . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
    $params[':q4'] = $like;
    $params[':q5'] = $like;
    $params[':q6'] = $like;
}

$whereSql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "SELECT
            p.id,
            p.codigo_seguimiento,
            p.postulante_nombres,
            p.postulante_apellidos,
            p.postulante_num_doc,
            p.nivel_postulacion,
            p.grado_postulacion,
            p.anio_lectivo,
            p.ppff_parentesco,
            p.ppff_nombres,
            p.ppff_apellidos,
            p.ppff_celular,
            p.estado,
            p.visita_guiada_fecha,
            p.visita_guiada_hora,
            p.visita_guiada_hora_fin,
            p.visita_guiada_estado,
            p.visita_guiada_notas,
            p.entrevista_centria_fecha,
            p.entrevista_centria_hora,
            p.entrevista_centria_hora_fin,
            p.entrevista_centria_estado,
            p.entrevista_centria_notas,
            p.experiencia_examen_fecha,
            p.experiencia_examen_hora,
            p.experiencia_examen_hora_fin,
            p.experiencia_examen_estado,
            p.experiencia_examen_notas,
            p.created_at,
            u.nombre_completo AS asesora_nombre,
            ce.id AS centria_eval_id,
            ce.recomendacion_tipo AS centria_recomendacion,
            cobe.id AS cob_eval_id,
            cobe.recomendacion_tipo AS cob_recomendacion,
            pede.id AS ped_eval_id,
            pede.recomendacion_tipo AS ped_recomendacion,
            (SELECT COUNT(*) FROM postulacion_documentos d WHERE d.postulacion_id = p.id) AS total_docs
        FROM postulaciones p
        LEFT JOIN usuarios u ON u.id = p.asesora_id
        LEFT JOIN centria_evaluaciones ce ON ce.postulacion_id = p.id
        LEFT JOIN cobranzas_evaluaciones cobe ON cobe.postulacion_id = p.id
        LEFT JOIN pedagogico_evaluaciones pede ON pede.postulacion_id = p.id
        {$whereSql}
        ORDER BY p.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$postulaciones = $stmt->fetchAll();

// Estadísticas generales según alcance del rol
$statsWhere = isAsesora($user) ? 'WHERE asesora_id = :asesora_id' : '';
$statsSql = "SELECT
                COUNT(*) AS total,
                SUM(estado = 'pendiente_revision') AS pendientes,
                SUM(estado = 'en_proceso') AS en_proceso,
                SUM(estado = 'observado') AS observados,
                SUM(estado = 'evaluacion_completa') AS eval_completa,
                SUM(estado = 'aprobado') AS aprobados
             FROM postulaciones {$statsWhere}";
$stmtStats = $pdo->prepare($statsSql);
if (isAsesora($user)) {
    $stmtStats->execute([':asesora_id' => (int) $user['id']]);
} else {
    $stmtStats->execute();
}
$stats = $stmtStats->fetch() ?: ['total' => 0, 'pendientes' => 0, 'en_proceso' => 0, 'observados' => 0, 'eval_completa' => 0, 'aprobados' => 0];

// Citas próximas (hoy hasta +2 días) para mostrar recordatorios en el panel
$hoyDate = date('Y-m-d');
$limDate = date('Y-m-d', strtotime('+2 days'));
$remWhere = isAsesora($user) ? 'AND p.asesora_id = :rem_asesora' : '';
$stmtRem = $pdo->prepare(
    "SELECT p.id, p.codigo_seguimiento, p.postulante_nombres, p.postulante_apellidos,
            p.entrevista_centria_fecha, p.entrevista_centria_hora, p.entrevista_centria_estado,
            p.experiencia_examen_fecha, p.experiencia_examen_hora, p.experiencia_examen_estado,
            u.nombre_completo AS asesora_nombre, u.email AS asesora_email
     FROM postulaciones p
     LEFT JOIN usuarios u ON u.id = p.asesora_id
     WHERE p.estado NOT IN ('aprobado', 'rechazado')
       {$remWhere}
       AND (
           (p.entrevista_centria_fecha BETWEEN :h2 AND :l2 AND p.entrevista_centria_estado IN ('programada', 'reprogramada'))
           OR (p.experiencia_examen_fecha BETWEEN :h3 AND :l3 AND p.experiencia_examen_estado IN ('programada', 'reprogramada'))
       )
     ORDER BY COALESCE(p.entrevista_centria_fecha, p.experiencia_examen_fecha) ASC"
);
$remParams = [':h2' => $hoyDate, ':l2' => $limDate, ':h3' => $hoyDate, ':l3' => $limDate];
if (isAsesora($user)) {
    $remParams[':rem_asesora'] = (int) $user['id'];
}
$stmtRem->execute($remParams);
$citasProximas = [];
foreach ($stmtRem->fetchAll() as $r) {
    if (!empty($r['entrevista_centria_fecha']) && $r['entrevista_centria_fecha'] >= $hoyDate && $r['entrevista_centria_fecha'] <= $limDate && in_array($r['entrevista_centria_estado'], ['programada', 'reprogramada'], true)) {
        $citasProximas[] = ['tipo' => 'Entrevista Centria', 'fecha' => $r['entrevista_centria_fecha'], 'hora' => $r['entrevista_centria_hora'], 'row' => $r];
    }
    if (!empty($r['experiencia_examen_fecha']) && $r['experiencia_examen_fecha'] >= $hoyDate && $r['experiencia_examen_fecha'] <= $limDate && in_array($r['experiencia_examen_estado'], ['programada', 'reprogramada'], true)) {
        $citasProximas[] = ['tipo' => 'Experiencia / Examen', 'fecha' => $r['experiencia_examen_fecha'], 'hora' => $r['experiencia_examen_hora'], 'row' => $r];
    }
}

// Lista de asesoras para filtro (solo para Jefa y Super Admin)
$asesorasList = [];
if (!isAsesora($user)) {
    $asesorasList = $pdo->query("SELECT id, nombre_completo, codigo_referido FROM usuarios WHERE rol = 'asesora' ORDER BY nombre_completo ASC")->fetchAll();
}

$miLinkAsesora = '';
if (!empty($user['codigo_referido'])) {
    $miLinkAsesora = getBaseUrl() . '/?ref=' . urlencode($user['codigo_referido']);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Postulaciones | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="assets/logo/ICON.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/panel.css?v=3">
</head>
<body>
    <?php require __DIR__ . '/includes/navbar.php'; ?>

    <main class="panel-container">
        <div class="page-header">
            <div>
                <h1>Panel de Postulaciones</h1>
                <p>Seguimiento de familias postulantes, citas programadas y evaluaciones de admisión</p>
            </div>
        </div>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($flashError) ?></div>
        <?php endif; ?>

        <?php if (isJefa($user)): ?>
            <div class="readonly-notice">
                Modo Supervisión (Jefa de Admisión): Puede revisar y verificar todas las postulaciones, documentos y comprobantes de pago. No se permiten modificaciones ni eliminaciones en este perfil.
            </div>
        <?php endif; ?>

        <?php if ($miLinkAsesora !== ''): ?>
            <section class="referral-banner">
                <div>
                    <h2>Tu enlace personal para compartir con PPFF</h2>
                    <p>Comparte este link con los padres de familia; al llenarlo aparecerán automáticamente en tu lista.</p>
                </div>
                <div class="referral-copy-box">
                    <input type="text" id="myReferralInput" value="<?= htmlspecialchars($miLinkAsesora) ?>" readonly>
                    <button type="button" class="btn-copy" id="copyRefBtn">Copiar link</button>
                </div>
            </section>
        <?php endif; ?>

        <?php if (count($citasProximas) > 0): ?>
            <section class="reminders-banner">
                <div class="reminders-head">
                    <div class="reminders-title">
                        <span>Recordatorios de Citas Próximas (próximos 2 días y en 2 horas)</span>
                    </div>
                </div>
                <div class="reminders-list">
                    <?php foreach ($citasProximas as $cp): ?>
                        <?php
                        $hEf = $cp['hora'] ?: '08:00:00';
                        $diffSec = strtotime($cp['fecha'] . ' ' . $hEf) - time();
                        $es2h = ($diffSec > 0 && $diffSec <= 7200);
                        ?>
                        <div class="reminder-pill-card" style="<?= $es2h ? 'background:#fef2f2;border-color:#fecaca;color:#991b1b;' : '' ?>">
                            <span class="badge <?= $es2h ? 'badge-rejected' : 'badge-pending' ?>" style="margin-bottom:4px;">
                                <?= $es2h ? 'EN MENOS DE 2 HORAS' : 'PRÓXIMOS 2 DÍAS' ?>
                            </span><br>
                            <strong><?= htmlspecialchars($cp['tipo']) ?></strong> — <?= htmlspecialchars(formatFechaHora($cp['fecha'], $cp['hora'])) ?><br>
                            <?= htmlspecialchars($cp['row']['postulante_nombres'] . ' ' . $cp['row']['postulante_apellidos']) ?> (<?= htmlspecialchars($cp['row']['codigo_seguimiento']) ?>)
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- KPIs -->
        <section class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background:#eef4ff; color:#1155f0;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                </div>
                <div>
                    <div class="stat-label">Total</div>
                    <div class="stat-value"><?= (int) ($stats['total'] ?? 0) ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background:#fef3c7; color:#b45309;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </div>
                <div>
                    <div class="stat-label">Pendientes</div>
                    <div class="stat-value" style="color:#b45309;"><?= (int) ($stats['pendientes'] ?? 0) ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background:#dbeafe; color:#1d4ed8;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                </div>
                <div>
                    <div class="stat-label">En proceso</div>
                    <div class="stat-value" style="color:#1d4ed8;"><?= (int) ($stats['en_proceso'] ?? 0) ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background:#ffedd5; color:#c2410c;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                </div>
                <div>
                    <div class="stat-label">Observados</div>
                    <div class="stat-value" style="color:#c2410c;"><?= (int) ($stats['observados'] ?? 0) ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background:#e0e7ff; color:#3730a3;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                </div>
                <div>
                    <div class="stat-label">Eval. completa</div>
                    <div class="stat-value" style="color:#3730a3;"><?= (int) ($stats['eval_completa'] ?? 0) ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background:#dcfce7; color:#15803d;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                </div>
                <div>
                    <div class="stat-label">Aprobados</div>
                    <div class="stat-value" style="color:#15803d;"><?= (int) ($stats['aprobados'] ?? 0) ?></div>
                </div>
            </div>
        </section>

        <!-- Filtros y tabla -->
        <section class="card">
            <form method="GET" action="panel.php" class="filters-bar">
                <div class="filter-group" style="flex: 1.5;">
                    <label for="q">Buscar postulante, apoderado, DNI o código</label>
                    <input type="text" id="q" name="q" class="form-control" value="<?= htmlspecialchars($busqueda) ?>" placeholder="Ej. Mateo, CS-2026, 78451236...">
                </div>

                <div class="filter-group">
                    <label for="estado">Estado</label>
                    <select id="estado" name="estado" class="form-control">
                        <option value="">Todos los estados</option>
                        <option value="pendiente_revision" <?= $filtroEstado === 'pendiente_revision' ? 'selected' : '' ?>>Pendiente de revisión</option>
                        <option value="en_proceso" <?= $filtroEstado === 'en_proceso' ? 'selected' : '' ?>>En proceso</option>
                        <option value="observado" <?= $filtroEstado === 'observado' ? 'selected' : '' ?>>Observado</option>
                        <option value="evaluacion_completa" <?= $filtroEstado === 'evaluacion_completa' ? 'selected' : '' ?>>Evaluación completa</option>
                        <option value="comite_admision" <?= $filtroEstado === 'comite_admision' ? 'selected' : '' ?>>En Comité de Admisión</option>
                        <option value="aprobado" <?= $filtroEstado === 'aprobado' ? 'selected' : '' ?>>Aprobado</option>
                        <option value="rechazado" <?= $filtroEstado === 'rechazado' ? 'selected' : '' ?>>Rechazado</option>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="nivel">Nivel</label>
                    <select id="nivel" name="nivel" class="form-control">
                        <option value="">Todos</option>
                        <option value="Inicial" <?= $filtroNivel === 'Inicial' ? 'selected' : '' ?>>Inicial</option>
                        <option value="Primaria" <?= $filtroNivel === 'Primaria' ? 'selected' : '' ?>>Primaria</option>
                        <option value="Secundaria" <?= $filtroNivel === 'Secundaria' ? 'selected' : '' ?>>Secundaria</option>
                    </select>
                </div>

                <?php if (!isAsesora($user)): ?>
                    <div class="filter-group">
                        <label for="asesora_id">Asesora</label>
                        <select id="asesora_id" name="asesora_id" class="form-control">
                            <option value="0">Todas las asesoras</option>
                            <?php foreach ($asesorasList as $as): ?>
                                <option value="<?= (int) $as['id'] ?>" <?= $filtroAsesora === (int) $as['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($as['nombre_completo']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div style="display:flex; gap:8px;">
                    <button type="submit" class="btn-primary">Filtrar</button>
                    <a href="panel.php" class="btn-secondary">Limpiar</a>
                </div>
            </form>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Postulante</th>
                            <th>Grado</th>
                            <th>Apoderado</th>
                            <?php if (!isAsesora($user)): ?>
                                <th>Asesora</th>
                            <?php endif; ?>
                            <th>Agenda y Áreas</th>
                            <th>Estado</th>
                            <th style="text-align:center;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($postulaciones) === 0): ?>
                            <tr>
                                <td colspan="<?= isAsesora($user) ? 6 : 7 ?>" style="text-align:center; padding:30px; color:var(--cs-text-muted);">
                                    No se encontraron postulaciones con los filtros actuales.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($postulaciones as $row): ?>
                                <?php
                                $estadoMeta = getEstadoMeta($row['estado']);
                                $flujoRow = getFlujoPorGrado($row['nivel_postulacion'], $row['grado_postulacion']);
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($row['postulante_nombres'] . ' ' . $row['postulante_apellidos']) ?></strong><br>
                                        <small class="nowrap" style="color:var(--cs-text-muted);">
                                            <?= htmlspecialchars($row['codigo_seguimiento']) ?> · Doc: <?= htmlspecialchars($row['postulante_num_doc']) ?> · <?= date('d/m/Y', strtotime($row['created_at'])) ?>
                                        </small>
                                    </td>
                                    <td class="nowrap">
                                        <?= htmlspecialchars($row['nivel_postulacion'] . ' · ' . $row['grado_postulacion']) ?><br>
                                        <small style="color:var(--cs-text-muted);">Año <?= (int) $row['anio_lectivo'] ?></small>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($row['ppff_nombres'] . ' ' . $row['ppff_apellidos']) ?><br>
                                        <small style="color:var(--cs-text-muted);"><?= htmlspecialchars($row['ppff_parentesco']) ?></small>
                                    </td>
                                    <?php if (!isAsesora($user)): ?>
                                        <td><?= htmlspecialchars($row['asesora_nombre'] ?? 'Sin asignar') ?></td>
                                    <?php endif; ?>
                                    <td class="nowrap" style="font-size:0.77rem; line-height:1.45;">
                                        <strong>Centria:</strong> <?= htmlspecialchars(formatFechaHora($row['entrevista_centria_fecha'] ?? null, $row['entrevista_centria_hora'] ?? null, $row['entrevista_centria_hora_fin'] ?? null)) ?>
                                        <?php if (!empty($row['centria_eval_id']) || ($row['entrevista_centria_estado'] ?? '') === 'realizada'): ?>
                                            <span class="badge badge-approved" style="padding:1px 6px; font-size:0.67rem; margin-left:3px;">✓ Completada</span>
                                        <?php endif; ?>
                                        <?php if ($flujoRow['requiere_experiencia_examen']): ?>
                                            <br><strong>Aula/Ex.:</strong> <?= htmlspecialchars(formatFechaHora($row['experiencia_examen_fecha'] ?? null, $row['experiencia_examen_hora'] ?? null, $row['experiencia_examen_hora_fin'] ?? null)) ?>
                                            <?php if (!empty($row['ped_eval_id'])): ?>
                                                <span class="badge badge-approved" style="padding:1px 6px; font-size:0.67rem; margin-left:3px;">✓ <?= htmlspecialchars((string) $row['ped_recomendacion']) ?></span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if (!empty($row['cob_eval_id'])): ?>
                                            <br><strong>Cobranzas:</strong> <span class="badge badge-eval-done" style="padding:1px 6px; font-size:0.67rem;">✓ <?= htmlspecialchars((string) $row['cob_recomendacion']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge <?= htmlspecialchars($estadoMeta['class']) ?>"><?= htmlspecialchars($estadoMeta['label']) ?></span></td>
                                    <td style="text-align:center;">
                                        <div class="action-icons">
                                            <a href="postulacion_detalle.php?id=<?= (int) $row['id'] ?>" class="btn-icon-eye" title="Ver detalle completo" aria-label="Ver detalle completo">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                                    <circle cx="12" cy="12" r="3"/>
                                                </svg>
                                            </a>
                                            <button
                                                type="button"
                                                class="btn-icon-calendar"
                                                title="<?= isJefa($user) ? 'Ver agenda (solo lectura)' : 'Agendar visita y evaluación' ?>"
                                                aria-label="Agendar citas"
                                                data-id="<?= (int) $row['id'] ?>"
                                                data-postulante="<?= htmlspecialchars($row['postulante_nombres'] . ' ' . $row['postulante_apellidos']) ?>"
                                                data-grado="<?= htmlspecialchars($row['nivel_postulacion'] . ' - ' . $row['grado_postulacion']) ?>"
                                                data-rango="<?= htmlspecialchars($flujoRow['rango']) ?>"
                                                data-tipo-entrevista="<?= htmlspecialchars($flujoRow['tipo_entrevista']) ?>"
                                                data-requiere-ee="<?= $flujoRow['requiere_experiencia_examen'] ? '1' : '0' ?>"
                                                data-vg-fecha="<?= htmlspecialchars((string) ($row['visita_guiada_fecha'] ?? '')) ?>"
                                                data-vg-hora="<?= htmlspecialchars(substr((string) ($row['visita_guiada_hora'] ?? ''), 0, 5)) ?>"
                                                data-vg-hora-fin="<?= htmlspecialchars(substr((string) ($row['visita_guiada_hora_fin'] ?? ''), 0, 5)) ?>"
                                                data-vg-estado="<?= htmlspecialchars((string) ($row['visita_guiada_estado'] ?? 'pendiente')) ?>"
                                                data-vg-notas="<?= htmlspecialchars((string) ($row['visita_guiada_notas'] ?? '')) ?>"
                                                data-ec-fecha="<?= htmlspecialchars((string) ($row['entrevista_centria_fecha'] ?? '')) ?>"
                                                data-ec-hora="<?= htmlspecialchars(substr((string) ($row['entrevista_centria_hora'] ?? ''), 0, 5)) ?>"
                                                data-ec-hora-fin="<?= htmlspecialchars(substr((string) ($row['entrevista_centria_hora_fin'] ?? ''), 0, 5)) ?>"
                                                data-ec-estado="<?= htmlspecialchars((string) ($row['entrevista_centria_estado'] ?? 'pendiente')) ?>"
                                                data-ec-notas="<?= htmlspecialchars((string) ($row['entrevista_centria_notas'] ?? '')) ?>"
                                                data-ee-fecha="<?= htmlspecialchars((string) ($row['experiencia_examen_fecha'] ?? '')) ?>"
                                                data-ee-hora="<?= htmlspecialchars(substr((string) ($row['experiencia_examen_hora'] ?? ''), 0, 5)) ?>"
                                                data-ee-hora-fin="<?= htmlspecialchars(substr((string) ($row['experiencia_examen_hora_fin'] ?? ''), 0, 5)) ?>"
                                                data-ee-estado="<?= htmlspecialchars((string) ($row['experiencia_examen_estado'] ?? 'pendiente')) ?>"
                                                data-ee-notas="<?= htmlspecialchars((string) ($row['experiencia_examen_notas'] ?? '')) ?>"
                                            >
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                                                    <line x1="16" y1="2" x2="16" y2="6"/>
                                                    <line x1="8" y1="2" x2="8" y2="6"/>
                                                    <line x1="3" y1="10" x2="21" y2="10"/>
                                                </svg>
                                            </button>
                                            <?php if (!isJefa($user)): ?>
                                                <a href="editar_postulacion.php?id=<?= (int) $row['id'] ?>" class="btn-icon-edit" title="Editar datos del postulante / PPFF" aria-label="Editar datos">
                                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M12 20h9"/>
                                                        <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                                                    </svg>
                                                </a>
                                            <?php endif; ?>
                                            <?php if (!empty($row['centria_eval_id'])): ?>
                                                <a href="descargar_centria_pdf.php?id=<?= (int) $row['id'] ?>" class="btn-icon-eye" style="background:#dcfce7; color:#166534; border-color:#bbf7d0;" title="Descargar Informe PDF Centria (<?= htmlspecialchars((string) $row['centria_recomendacion']) ?>)" aria-label="Descargar PDF Centria">
                                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                                        <polyline points="7 10 12 15 17 10"/>
                                                        <line x1="12" y1="15" x2="12" y2="3"/>
                                                    </svg>
                                                </a>
                                            <?php endif; ?>
                                            <?php if (!empty($row['cob_eval_id'])): ?>
                                                <a href="descargar_cobranzas_pdf.php?id=<?= (int) $row['id'] ?>" class="btn-icon-eye" style="background:#e0e7ff; color:#3730a3; border-color:#c7d2fe;" title="Descargar Informe PDF Cobranzas (<?= htmlspecialchars((string) $row['cob_recomendacion']) ?>)" aria-label="Descargar PDF Cobranzas">
                                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                        <polyline points="14 2 14 8 20 8"/>
                                                        <line x1="12" y1="18" x2="12" y2="12"/>
                                                        <polyline points="9 15 12 18 15 15"/>
                                                    </svg>
                                                </a>
                                            <?php endif; ?>
                                            <?php if (!empty($row['ped_eval_id'])): ?>
                                                <a href="descargar_pedagogico_pdf.php?id=<?= (int) $row['id'] ?>" class="btn-icon-eye" style="background:#fef3c7; color:#92400e; border-color:#fde68a;" title="Descargar Informe PDF Pedagógico (<?= htmlspecialchars((string) $row['ped_recomendacion']) ?>)" aria-label="Descargar PDF Pedagógico">
                                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/>
                                                        <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>
                                                    </svg>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <!-- MODAL DE AGENDA (CALENDARIO) -->
    <div class="modal-backdrop" id="scheduleModal" aria-hidden="true">
        <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="scheduleModalTitle">
            <div class="modal-header">
                <h3 id="scheduleModalTitle">Agendar Entrevista y Evaluación</h3>
                <button type="button" class="modal-close" data-close-schedule aria-label="Cerrar">&times;</button>
            </div>
            <form method="POST" action="panel.php" id="scheduleForm">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                    <input type="hidden" name="action" value="update_schedule">
                    <input type="hidden" name="postulacion_id" id="modalPostulacionId" value="">

                    <div class="schedule-flow-banner" id="modalFlowBanner"></div>
                    <div class="alert alert-error" id="scheduleModalAlert" style="display:none;"></div>

                    <!-- Pestañas para separar Entrevista Centria de Experiencia en aula -->
                    <div class="modal-tabs" id="scheduleModalTabs">
                        <button type="button" class="modal-tab-btn active" data-tab-target="tabCentria">
                            <span class="step-num">Día 1</span> <span id="tabCentriaLabel">Entrevista (Centria)</span>
                        </button>
                        <button type="button" class="modal-tab-btn" id="tabEeBtn" data-tab-target="tabEe">
                            <span class="step-num" style="background:var(--cs-teal);">Día 2</span> Experiencia en aula y examen
                        </button>
                    </div>

                    <?php $slotsInicio = getMediaHoraSlots('08:00', '17:30'); $slotsFin = getMediaHoraSlots('08:30', '18:00'); ?>

                    <!-- TAB 1: Entrevista Centria -->
                    <div class="modal-tab-panel active" id="tabCentria">
                        <div class="schedule-step-card">
                            <div class="schedule-step-head">
                                <span class="schedule-step-title"><span class="step-num">Día 1</span> <span id="modalEntrevistaTitle">Entrevista (Centria)</span></span>
                            </div>
                            <div class="schedule-fields">
                                <div>
                                    <label for="m_ec_fecha">Día de entrevista Centria</label>
                                    <input type="date" id="m_ec_fecha" name="entrevista_centria_fecha" class="form-control">
                                </div>
                                <div>
                                    <label for="m_ec_estado">Estado</label>
                                    <select id="m_ec_estado" name="entrevista_centria_estado" class="form-control">
                                        <option value="pendiente">Pendiente de agendar</option>
                                        <option value="programada">Programada</option>
                                        <option value="realizada">Realizada</option>
                                        <option value="reprogramada">Reprogramada</option>
                                        <option value="no_asistio">No asistió</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="m_ec_hora">Hora inicio</label>
                                    <select id="m_ec_hora" name="entrevista_centria_hora" class="form-control">
                                        <option value="">--</option>
                                        <?php foreach ($slotsInicio as $sl): ?>
                                            <option value="<?= $sl ?>"><?= $sl ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label for="m_ec_hora_fin">Hora fin</label>
                                    <select id="m_ec_hora_fin" name="entrevista_centria_hora_fin" class="form-control">
                                        <option value="">--</option>
                                        <?php foreach ($slotsFin as $sl): ?>
                                            <option value="<?= $sl ?>"><?= $sl ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="full">
                                    <label for="m_ec_notas">Observaciones</label>
                                    <input type="text" id="m_ec_notas" name="entrevista_centria_notas" class="form-control" placeholder="Ej. Confirmado con la familia">
                                </div>
                            </div>

                            <!-- Disponibilidad en vivo de Centria para el día elegido -->
                            <div class="centria-slots-box" id="centriaSlotsBox">
                                <div class="centria-slots-title">
                                    <span>Disponibilidad de Centria (clic para elegir)</span>
                                    <a href="agenda_general.php" target="_blank" rel="noopener noreferrer" style="font-size:0.73rem; color:var(--cs-blue); text-decoration:none;">Ver semana ↗</a>
                                </div>
                                <div id="centriaDaySlotsGrid" style="font-size:0.78rem; color:var(--cs-text-muted);">
                                    Seleccione un día para ver los horarios disponibles de Centria.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: Experiencia en aula y examen (2do a 11mo grado) -->
                    <div class="modal-tab-panel" id="tabEe">
                        <div class="schedule-step-card" id="modalEeCard">
                            <div class="schedule-step-head">
                                <span class="schedule-step-title"><span class="step-num" style="background:var(--cs-teal);">Día 2</span> Experiencia en aula y examen de conocimientos</span>
                            </div>
                            <div class="schedule-fields">
                                <div>
                                    <label for="m_ee_fecha">Día (otro día distinto a Centria)</label>
                                    <input type="date" id="m_ee_fecha" name="experiencia_examen_fecha" class="form-control">
                                </div>
                                <div>
                                    <label for="m_ee_estado">Estado</label>
                                    <select id="m_ee_estado" name="experiencia_examen_estado" class="form-control">
                                        <option value="pendiente">Pendiente de agendar</option>
                                        <option value="programada">Programada</option>
                                        <option value="realizada">Realizada</option>
                                        <option value="reprogramada">Reprogramada</option>
                                        <option value="no_asistio">No asistió</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="m_ee_hora">Hora inicio</label>
                                    <select id="m_ee_hora" name="experiencia_examen_hora" class="form-control">
                                        <option value="">--</option>
                                        <?php foreach ($slotsInicio as $sl): ?>
                                            <option value="<?= $sl ?>"><?= $sl ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label for="m_ee_hora_fin">Hora fin</label>
                                    <select id="m_ee_hora_fin" name="experiencia_examen_hora_fin" class="form-control">
                                        <option value="">--</option>
                                        <?php foreach ($slotsFin as $sl): ?>
                                            <option value="<?= $sl ?>"><?= $sl ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="full">
                                    <label for="m_ee_notas">Observaciones</label>
                                    <input type="text" id="m_ee_notas" name="experiencia_examen_notas" class="form-control" placeholder="Ej. Aula asignada o resultado">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn-secondary" data-close-schedule>Cerrar</button>
                    <?php if (!isJefa($user)): ?>
                        <button type="submit" class="btn-primary">Guardar agenda</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <script>
        const IS_READONLY_JEFA = <?= isJefa($user) ? 'true' : 'false' ?>;
        const copyBtn = document.getElementById('copyRefBtn');
        const refInput = document.getElementById('myReferralInput');
        if (copyBtn && refInput) {
            copyBtn.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(refInput.value);
                    const prev = copyBtn.textContent;
                    copyBtn.textContent = '¡Copiado!';
                    setTimeout(() => { copyBtn.textContent = prev; }, 1800);
                } catch {
                    refInput.select();
                    document.execCommand('copy');
                }
            });
        }

        const scheduleModal = document.getElementById('scheduleModal');
        const scheduleForm = document.getElementById('scheduleForm');
        const scheduleAlert = document.getElementById('scheduleModalAlert');
        const ecFecha = document.getElementById('m_ec_fecha');
        const ecHora = document.getElementById('m_ec_hora');
        const ecHoraFin = document.getElementById('m_ec_hora_fin');
        const eeFecha = document.getElementById('m_ee_fecha');
        const eeCard = document.getElementById('modalEeCard');
        const tabEeBtn = document.getElementById('tabEeBtn');
        const slotsGrid = document.getElementById('centriaDaySlotsGrid');
        let currentPostulacionId = '';

        function activateScheduleTab(targetId) {
            document.querySelectorAll('#scheduleModalTabs .modal-tab-btn').forEach((b) => {
                b.classList.toggle('active', b.dataset.tabTarget === targetId);
            });
            document.querySelectorAll('#scheduleModal .modal-tab-panel').forEach((p) => {
                p.classList.toggle('active', p.id === targetId);
            });
        }

        document.querySelectorAll('#scheduleModalTabs .modal-tab-btn').forEach((btn) => {
            btn.addEventListener('click', () => activateScheduleTab(btn.dataset.tabTarget));
        });

        function showModalError(msg) {
            scheduleAlert.textContent = msg;
            scheduleAlert.style.display = 'block';
        }

        function clearModalError() {
            scheduleAlert.textContent = '';
            scheduleAlert.style.display = 'none';
        }

        function syncMinEvalDate() {
            if (!ecFecha.value) {
                eeFecha.removeAttribute('min');
                return;
            }
            const d = new Date(ecFecha.value + 'T00:00:00');
            d.setDate(d.getDate() + 1);
            eeFecha.min = d.toISOString().split('T')[0];
        }

        function add30Min(hhmm) {
            const [h, m] = hhmm.split(':').map(Number);
            const tot = h * 60 + m + 30;
            return `${String(Math.floor(tot / 60)).padStart(2, '0')}:${String(tot % 60).padStart(2, '0')}`;
        }

        async function loadCentriaDayAvailability(fechaStr) {
            clearModalError();
            if (!fechaStr) {
                slotsGrid.innerHTML = '<span style="color:var(--cs-text-muted);">Seleccione un día para ver los horarios disponibles de Centria.</span>';
                return;
            }
            slotsGrid.innerHTML = '<span style="color:var(--cs-text-muted);">Consultando disponibilidad de Centria...</span>';
            try {
                const res = await fetch(`api_centria_disponibilidad.php?fecha=${encodeURIComponent(fechaStr)}&ignore_id=${encodeURIComponent(currentPostulacionId)}`);
                const data = await res.json();
                if (!data.ok || !Array.isArray(data.slots)) {
                    slotsGrid.innerHTML = '<span style="color:var(--cs-danger);">No se pudo cargar la disponibilidad.</span>';
                    return;
                }

                const frag = document.createDocumentFragment();
                if (data.holiday) {
                    const banner = document.createElement('div');
                    if (data.holiday.liberado) {
                        banner.className = 'holiday-banner-inline is-liberated';
                        banner.textContent = `Feriado (${data.holiday.nombre}) — Día liberado por la gestora de Centria.`;
                    } else {
                        banner.className = 'holiday-banner-inline';
                        banner.textContent = `Feriado: ${data.holiday.nombre} — Todo el día bloqueado automáticamente (solo Centria puede liberarlo).`;
                    }
                    frag.appendChild(banner);
                }

                const wrap = document.createElement('div');
                wrap.className = 'slot-pills-grid';
                data.slots.forEach((s) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = `slot-pill-btn is-${s.status}`;
                    if (s.available && ecHora.value === s.hora) {
                        btn.classList.add('is-selected');
                    }
                    if (s.status === 'disponible') {
                        btn.innerHTML = `${s.hora}<br><span style="font-weight:500;font-size:0.66rem;">${s.libres} libre(s)</span>`;
                        if (!IS_READONLY_JEFA) {
                            btn.addEventListener('click', () => {
                                ecHora.value = s.hora;
                                ecHoraFin.value = s.hora_fin;
                                wrap.querySelectorAll('.slot-pill-btn').forEach((b) => b.classList.remove('is-selected'));
                                btn.classList.add('is-selected');
                                clearModalError();
                            });
                        }
                    } else if (s.status === 'copado') {
                        btn.disabled = true;
                        btn.title = s.reason;
                        btn.innerHTML = `${s.hora}<br><span style="font-weight:500;font-size:0.66rem;">Copado</span>`;
                    } else if (s.status === 'feriado') {
                        btn.disabled = true;
                        btn.title = s.reason;
                        btn.innerHTML = `${s.hora}<br><span style="font-weight:500;font-size:0.66rem;">Feriado</span>`;
                    } else {
                        btn.disabled = true;
                        btn.title = s.reason;
                        btn.innerHTML = `${s.hora}<br><span style="font-weight:500;font-size:0.66rem;">Bloqueado</span>`;
                    }
                    wrap.appendChild(btn);
                });
                frag.appendChild(wrap);
                slotsGrid.innerHTML = '';
                slotsGrid.appendChild(frag);
            } catch {
                slotsGrid.innerHTML = '<span style="color:var(--cs-danger);">Error al consultar disponibilidad.</span>';
            }
        }

        ecFecha.addEventListener('change', () => {
            syncMinEvalDate();
            loadCentriaDayAvailability(ecFecha.value);
        });

        document.querySelectorAll('.btn-icon-calendar').forEach((btn) => {
            btn.addEventListener('click', () => {
                const d = btn.dataset;
                currentPostulacionId = d.id;
                document.getElementById('modalPostulacionId').value = d.id;
                document.getElementById('scheduleModalTitle').textContent = `Agenda: ${d.postulante}`;
                document.getElementById('modalEntrevistaTitle').textContent = `${d.tipoEntrevista} (Centria)`;

                const requiereEe = d.requiereEe === '1';
                tabEeBtn.style.display = requiereEe ? 'inline-flex' : 'none';
                eeCard.style.display = requiereEe ? 'block' : 'none';
                document.getElementById('tabCentriaLabel').textContent = `${d.tipoEntrevista} (Centria)`;
                activateScheduleTab('tabCentria');

                document.getElementById('modalFlowBanner').innerHTML =
                    `<strong>Día 1:</strong> ${d.tipoEntrevista} (Centria)` +
                    (requiereEe ? ' &nbsp;|&nbsp; <strong>Día 2 (otro día):</strong> Experiencia en aula y examen de conocimientos' : '') +
                    `<br><small style="font-weight:500;">${d.grado} (${d.rango})</small>`;

                ecFecha.value = d.ecFecha || '';
                ecHora.value = d.ecHora || '';
                ecHoraFin.value = d.ecHoraFin || '';
                document.getElementById('m_ec_estado').value = d.ecEstado || 'pendiente';
                document.getElementById('m_ec_notas').value = d.ecNotas || '';

                eeFecha.value = d.eeFecha || '';
                document.getElementById('m_ee_hora').value = d.eeHora || '';
                document.getElementById('m_ee_hora_fin').value = d.eeHoraFin || '';
                document.getElementById('m_ee_estado').value = d.eeEstado || 'pendiente';
                document.getElementById('m_ee_notas').value = d.eeNotas || '';

                if (IS_READONLY_JEFA) {
                    scheduleModal.querySelectorAll('input, select').forEach((el) => {
                        el.disabled = true;
                    });
                }

                syncMinEvalDate();
                loadCentriaDayAvailability(ecFecha.value);
                scheduleModal.classList.add('open');
            });
        });

        // Validar antes de enviar para NO cerrar el modal si el horario está ocupado
        let scheduleValidatedSubmit = false;
        scheduleForm.addEventListener('submit', async (e) => {
            if (scheduleValidatedSubmit) return;
            e.preventDefault();
            clearModalError();

            if (eeCard.style.display !== 'none' && ecFecha.value && eeFecha.value && eeFecha.value <= ecFecha.value) {
                showModalError('La experiencia en aula y examen debe agendarse en un día posterior y distinto a la Entrevista con Centria.');
                return;
            }

            if (ecFecha.value && ecHora.value) {
                const finVal = ecHoraFin.value || add30Min(ecHora.value);
                if (finVal <= ecHora.value) {
                    showModalError('La hora de fin debe ser posterior a la hora de inicio.');
                    return;
                }
                try {
                    const url = `api_centria_disponibilidad.php?fecha=${encodeURIComponent(ecFecha.value)}&hora=${encodeURIComponent(ecHora.value)}&hora_fin=${encodeURIComponent(finVal)}&ignore_id=${encodeURIComponent(currentPostulacionId)}`;
                    const res = await fetch(url);
                    const data = await res.json();
                    if (data.range_check && !data.range_check.available) {
                        showModalError(data.range_check.reason + ' Por favor elija un horario verde disponible.');
                        loadCentriaDayAvailability(ecFecha.value);
                        return;
                    }
                } catch {
                    // Continuar con validación del servidor si falló red
                }
            }

            scheduleValidatedSubmit = true;
            if (typeof window.showSystemLoader === 'function') {
                window.showSystemLoader('Guardando agenda...', 'Actualizando citas, estado automático y recordatorios.');
            }
            scheduleForm.submit();
        });

        document.querySelectorAll('[data-close-schedule]').forEach((btn) => {
            btn.addEventListener('click', () => scheduleModal.classList.remove('open'));
        });

        scheduleModal.addEventListener('click', (e) => {
            if (e.target === scheduleModal) {
                scheduleModal.classList.remove('open');
            }
        });

        // Auto-sugerir +30 min en hora fin al elegir hora inicio
        [
            ['m_ec_hora', 'm_ec_hora_fin'],
            ['m_ee_hora', 'm_ee_hora_fin'],
        ].forEach(([iniId, finId]) => {
            const iniEl = document.getElementById(iniId);
            const finEl = document.getElementById(finId);
            if (!iniEl || !finEl) return;
            iniEl.addEventListener('change', () => {
                if (!iniEl.value) return;
                if (!finEl.value || finEl.value <= iniEl.value) {
                    finEl.value = add30Min(iniEl.value);
                }
            });
        });
    </script>
</body>
</html>
