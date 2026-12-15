<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireRole(['centria', 'psicologo_centria', 'super_admin']);
$activePage = 'centria';
$pdo = getDbConnection();

$flashSuccess = '';
$flashError   = '';
if (!empty($_SESSION['flash_success'])) {
    $flashSuccess = (string) $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

// Asignar psicólogo (solo Nicole Ismodes / Gestora Centria o Super Admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign_psicologo') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token de seguridad inválido.';
    } elseif (!isCentria($user) && !isSuperAdmin($user)) {
        http_response_code(403);
        exit('Solo la gestora de Centria o el Super Admin pueden asignar psicólogos.');
    } else {
        $postId      = (int) ($_POST['postulacion_id'] ?? 0);
        $psicologoId = (int) ($_POST['centria_psicologo_id'] ?? 0);

        $stmtP = $pdo->prepare('SELECT id, entrevista_centria_fecha, entrevista_centria_hora, entrevista_centria_hora_fin FROM postulaciones WHERE id = :id LIMIT 1');
        $stmtP->execute([':id' => $postId]);
        $postRow = $stmtP->fetch();

        if (!$postRow) {
            $flashError = 'Postulación no encontrada.';
        } elseif ($psicologoId <= 0) {
            $pdo->prepare('UPDATE postulaciones SET centria_psicologo_id = NULL WHERE id = :id')->execute([':id' => $postId]);
            $flashSuccess = 'Asignación de psicólogo retirada.';
        } else {
            // Verificar disponibilidad real (otros postulantes + citas internas de Centria)
            $dispList = getPsicologosDisponibilidadParaSlot(
                $pdo,
                $postRow['entrevista_centria_fecha'] ?? null,
                $postRow['entrevista_centria_hora'] ?? null,
                $postRow['entrevista_centria_hora_fin'] ?? null,
                $postId
            );
            $seleccionado = null;
            foreach ($dispList as $dPsi) {
                if ((int) $dPsi['id'] === $psicologoId) {
                    $seleccionado = $dPsi;
                    break;
                }
            }

            if (!$seleccionado) {
                $flashError = 'Psicólogo inválido o inactivo.';
            } elseif (!$seleccionado['disponible']) {
                $flashError = "No se puede asignar a {$seleccionado['nombre_completo']} porque está ocupado en ese horario ({$seleccionado['motivo_ocupado']}).";
            } else {
                $pdo->prepare('UPDATE postulaciones SET centria_psicologo_id = :psi WHERE id = :id')
                    ->execute([':psi' => $psicologoId, ':id' => $postId]);
                $flashSuccess = 'Psicólogo asignado correctamente. Su horario quedó marcado como copado en esa franja.';
            }
        }
    }
}

$filtroEstado = trim((string) ($_GET['estado'] ?? ''));

$where = ['p.entrevista_centria_fecha IS NOT NULL'];
$params = [];

if (isPsicologoCentria($user)) {
    $where[] = 'p.centria_psicologo_id = :mi_psicologo_id';
    $params[':mi_psicologo_id'] = (int) $user['id'];
}

if ($filtroEstado !== '' && in_array($filtroEstado, ['programada', 'realizada', 'reprogramada'], true)) {
    $where[] = 'p.entrevista_centria_estado = :est';
    $params[':est'] = $filtroEstado;
}

$whereSql = implode(' AND ', $where);

// Ordenado cronológicamente desde la entrevista más próxima hasta la más lejana
$sql = "SELECT
            p.id,
            p.codigo_seguimiento,
            p.postulante_nombres,
            p.postulante_apellidos,
            p.nivel_postulacion,
            p.grado_postulacion,
            p.ppff_parentesco,
            p.ppff_nombres,
            p.ppff_apellidos,
            p.ppff_celular,
            p.entrevista_centria_fecha,
            p.entrevista_centria_hora,
            p.entrevista_centria_hora_fin,
            p.entrevista_centria_estado,
            p.centria_psicologo_id,
            psi.nombre_completo AS psicologo_nombre,
            e.id AS evaluacion_id,
            e.recomendacion_tipo
        FROM postulaciones p
        LEFT JOIN usuarios psi ON psi.id = p.centria_psicologo_id
        LEFT JOIN centria_evaluaciones e ON e.postulacion_id = p.id
        WHERE {$whereSql}
        ORDER BY p.entrevista_centria_fecha ASC, COALESCE(p.entrevista_centria_hora, '23:59:59') ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$entrevistas = $stmt->fetchAll();

$psicologosList = [];
if (isCentria($user) || isSuperAdmin($user)) {
    $psicologosList = $pdo->query(
        "SELECT id, nombre_completo, rol FROM usuarios WHERE rol IN ('centria', 'psicologo_centria') AND activo = 1 ORDER BY FIELD(rol, 'centria', 'psicologo_centria'), nombre_completo ASC"
    )->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Entrevistas Centria | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="assets/logo/ICON.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/panel.css?v=3">
</head>
<body>
    <?php require __DIR__ . '/includes/navbar.php'; ?>

    <main class="panel-container">
        <section class="card" style="display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap; border-left:6px solid #f7b519;">
            <div>
                <h1 style="margin:0 0 4px; font-size:1.3rem;">Entrevistas — CENTRIA</h1>
                <p style="margin:0; font-size:0.87rem; color:var(--cs-text-muted);">
                    <?php if (isCentria($user)): ?>
                        Gestora: <strong><?= htmlspecialchars($user['nombre_completo']) ?></strong>. Asigna cada postulante a un psicólogo (o a ti misma para llenar su ficha).
                    <?php elseif (isPsicologoCentria($user)): ?>
                        Mostrando únicamente las entrevistas asignadas a <strong><?= htmlspecialchars($user['nombre_completo']) ?></strong>, de la más próxima a la más lejana.
                    <?php else: ?>
                        Listado cronológico de entrevistas programadas en Centria.
                    <?php endif; ?>
                </p>
            </div>
            <div style="display:flex; align-items:center; gap:12px;">
                <a href="centria_agenda.php" class="btn-secondary">Ver Agenda y Bloqueos</a>
                <img src="assets/logo/CENTRIA.png" alt="CENTRIA - Centro de terapia integral" style="height:40px; width:auto;">
            </div>
        </section>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($flashError) ?></div>
        <?php endif; ?>

        <section class="card">
            <form method="GET" action="centria_panel.php" class="filters-bar">
                <div class="filter-group" style="max-width:280px;">
                    <label for="estado">Filtrar por estado de entrevista</label>
                    <select id="estado" name="estado" class="form-control">
                        <option value="">Todas las entrevistas</option>
                        <option value="programada" <?= $filtroEstado === 'programada' ? 'selected' : '' ?>>Programada</option>
                        <option value="reprogramada" <?= $filtroEstado === 'reprogramada' ? 'selected' : '' ?>>Reprogramada</option>
                        <option value="realizada" <?= $filtroEstado === 'realizada' ? 'selected' : '' ?>>Realizada (Completada)</option>
                    </select>
                </div>
                <div style="display:flex; gap:8px;">
                    <button type="submit" class="btn-primary">Filtrar</button>
                    <a href="centria_panel.php" class="btn-secondary">Limpiar</a>
                </div>
            </form>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Entrevista con la familia</th>
                            <th>Postulante</th>
                            <th>Modalidad</th>
                            <th>Apoderado</th>
                            <?php if (isCentria($user) || isSuperAdmin($user)): ?>
                                <th>Psicólogo Asignado</th>
                            <?php endif; ?>
                            <th>Estado</th>
                            <th style="text-align:center;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($entrevistas) === 0): ?>
                            <tr>
                                <td colspan="<?= (isCentria($user) || isSuperAdmin($user)) ? 7 : 6 ?>" style="text-align:center; padding:30px; color:var(--cs-text-muted);">
                                    No hay entrevistas agendadas con Centria por el momento.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($entrevistas as $row): ?>
                                <?php
                                $ecMeta = getCitaEstadoMeta((string) $row['entrevista_centria_estado']);
                                $flujo  = getFlujoPorGrado($row['nivel_postulacion'], $row['grado_postulacion']);
                                $asignadoAMi = (int) ($row['centria_psicologo_id'] ?? 0) === (int) $user['id'];
                                $puedeLlenar = isSuperAdmin($user) || $asignadoAMi;
                                $horaIniTxt = !empty($row['entrevista_centria_hora']) ? substr((string) $row['entrevista_centria_hora'], 0, 5) : '';
                                $horaFinTxt = !empty($row['entrevista_centria_hora_fin'])
                                    ? substr((string) $row['entrevista_centria_hora_fin'], 0, 5)
                                    : ($horaIniTxt !== '' ? substr(defaultEndTime($horaIniTxt . ':00'), 0, 5) : '');
                                ?>
                                <tr>
                                    <td class="nowrap">
                                        <strong><?= htmlspecialchars(date('d/m/Y', strtotime((string) $row['entrevista_centria_fecha']))) ?></strong><br>
                                        <?php if ($horaIniTxt !== ''): ?>
                                            <small style="color:var(--cs-blue-dark); font-weight:700;">De <?= htmlspecialchars($horaIniTxt) ?> a <?= htmlspecialchars($horaFinTxt) ?></small>
                                        <?php else: ?>
                                            <small style="color:var(--cs-text-muted);">Horario por definir</small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($row['postulante_nombres'] . ' ' . $row['postulante_apellidos']) ?></strong><br>
                                        <small style="color:var(--cs-text-muted);">
                                            <?= htmlspecialchars($row['codigo_seguimiento']) ?> · <?= htmlspecialchars($row['nivel_postulacion'] . ' - ' . $row['grado_postulacion']) ?>
                                        </small>
                                    </td>
                                    <td><?= htmlspecialchars($flujo['tipo_entrevista']) ?></td>
                                    <td>
                                        <?= htmlspecialchars($row['ppff_nombres'] . ' ' . $row['ppff_apellidos']) ?><br>
                                        <small style="color:var(--cs-text-muted);"><?= htmlspecialchars($row['ppff_parentesco'] . ' · ' . $row['ppff_celular']) ?></small>
                                    </td>
                                    <?php if (isCentria($user) || isSuperAdmin($user)): ?>
                                        <?php
                                        $psiDisponibles = getPsicologosDisponibilidadParaSlot(
                                            $pdo,
                                            $row['entrevista_centria_fecha'] ?? null,
                                            $row['entrevista_centria_hora'] ?? null,
                                            $row['entrevista_centria_hora_fin'] ?? null,
                                            (int) $row['id']
                                        );
                                        ?>
                                        <td>
                                            <form method="POST" action="centria_panel.php" style="display:flex; gap:6px; align-items:center;">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                                                <input type="hidden" name="action" value="assign_psicologo">
                                                <input type="hidden" name="postulacion_id" value="<?= (int) $row['id'] ?>">
                                                <select name="centria_psicologo_id" class="form-control" style="min-height:34px; padding:4px 8px; font-size:0.8rem; min-width:195px;">
                                                    <option value="0">-- Sin asignar --</option>
                                                    <?php foreach ($psiDisponibles as $psi): ?>
                                                        <?php
                                                        $esActual = (int) ($row['centria_psicologo_id'] ?? 0) === (int) $psi['id'];
                                                        $habilitado = $psi['disponible'] || $esActual;
                                                        ?>
                                                        <option value="<?= (int) $psi['id'] ?>" <?= $esActual ? 'selected' : '' ?> <?= !$habilitado ? 'disabled' : '' ?>>
                                                            <?= htmlspecialchars($psi['nombre_completo']) ?><?= (int) $psi['id'] === (int) $user['id'] ? ' (Yo)' : '' ?><?= $psi['disponible'] ? ' — ✓ Disponible' : ' — Ocupado (' . htmlspecialchars($psi['motivo_ocupado']) . ')' ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="submit" class="btn-secondary" style="min-height:34px; padding:4px 10px; font-size:0.78rem;">Asignar</button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <span class="badge <?= htmlspecialchars($ecMeta['class']) ?>"><?= htmlspecialchars($ecMeta['label']) ?></span>
                                        <?php if (!empty($row['recomendacion_tipo'])): ?>
                                            <br><small style="color:#166534; font-weight:700;"><?= htmlspecialchars($row['recomendacion_tipo']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="nowrap" style="text-align:center;">
                                        <div class="action-icons">
                                            <?php if ($puedeLlenar): ?>
                                                <a href="centria_ficha.php?id=<?= (int) $row['id'] ?>" class="btn-primary" style="min-height:34px; padding:5px 12px; font-size:0.78rem;">
                                                    <?php
                                                    if (!empty($row['evaluacion_id'])) {
                                                        echo isSuperAdmin($user) ? 'Ver / Editar Ficha' : 'Ver Ficha (Solo lectura)';
                                                    } else {
                                                        echo 'Llenar Ficha';
                                                    }
                                                    ?>
                                                </a>
                                            <?php elseif (!empty($row['evaluacion_id'])): ?>
                                                <a href="centria_ficha.php?id=<?= (int) $row['id'] ?>" class="btn-secondary" style="min-height:34px; padding:5px 12px; font-size:0.78rem;">
                                                    Ver Ficha
                                                </a>
                                            <?php else: ?>
                                                <span style="font-size:0.76rem; color:var(--cs-text-muted);">
                                                    <?= !empty($row['psicologo_nombre']) ? 'Asignado a ' . htmlspecialchars($row['psicologo_nombre']) : 'Asigne un psicólogo' ?>
                                                </span>
                                            <?php endif; ?>

                                            <?php if (!empty($row['evaluacion_id'])): ?>
                                                <a href="descargar_centria_pdf.php?id=<?= (int) $row['id'] ?>" class="btn-icon-eye" title="Descargar PDF de Centria" aria-label="Descargar PDF">
                                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                                        <polyline points="7 10 12 15 17 10"/>
                                                        <line x1="12" y1="15" x2="12" y2="3"/>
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
</body>
</html>
