<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireRole(['pedagogico', 'director_pedagogico', 'coord_inicial', 'coord_primaria', 'coord_secundaria', 'super_admin']);
$activePage = 'pedagogico';
$pdo = getDbConnection();

$flashSuccess = '';
if (!empty($_SESSION['flash_success'])) {
    $flashSuccess = (string) $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

$filtro = trim((string) ($_GET['filtro'] ?? ''));
$nivelFiltro = trim((string) ($_GET['nivel'] ?? ''));
$nivelAsignado = getPedagogicoNivelForRole($user['rol']);
$esDirector = isDirectorPedagogico($user);

// Solo aparecen postulantes cuya Experiencia en aula / Evaluación ya fue agendada por la asesora
$where = ['p.experiencia_examen_fecha IS NOT NULL'];
$params = [];

if ($nivelAsignado !== null) {
    $where[] = 'p.nivel_postulacion = :nivel_asignado';
    $params[':nivel_asignado'] = $nivelAsignado;
} elseif (in_array($nivelFiltro, ['Inicial', 'Primaria', 'Secundaria'], true)) {
    $where[] = 'p.nivel_postulacion = :nivel_filtro';
    $params[':nivel_filtro'] = $nivelFiltro;
}

if ($filtro === 'pendiente') {
    $where[] = 'pe.id IS NULL';
} elseif ($filtro === 'evaluado') {
    $where[] = 'pe.id IS NOT NULL';
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$sql = "SELECT
            p.id,
            p.codigo_seguimiento,
            p.postulante_nombres,
            p.postulante_apellidos,
            p.nivel_postulacion,
            p.grado_postulacion,
            p.colegio_procedencia,
            p.experiencia_examen_fecha,
            p.experiencia_examen_hora,
            p.experiencia_examen_hora_fin,
            p.experiencia_examen_estado,
            p.created_at,
            pe.id AS eval_id,
            pe.recomendacion_tipo,
            pe.generado_at
        FROM postulaciones p
        LEFT JOIN pedagogico_evaluaciones pe ON pe.postulacion_id = p.id
        {$whereSql}
        ORDER BY
            (pe.id IS NULL) DESC,
            p.experiencia_examen_fecha ASC,
            p.experiencia_examen_hora ASC,
            p.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$postulaciones = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Área Pedagógica | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="assets/logo/ICON.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/panel.css?v=3">
</head>
<body>
    <?php require __DIR__ . '/includes/navbar.php'; ?>

    <main class="panel-container">
        <section class="card" style="border-left:6px solid #1155f0;">
            <h1 style="margin:0 0 4px; font-size:1.3rem;">
                Área Pedagógica — <?= $nivelAsignado ? ('Nivel ' . htmlspecialchars($nivelAsignado)) : ($esDirector ? 'Supervisión General (Director)' : 'Experiencia en Aula y Conocimientos') ?>
            </h1>
            <p style="margin:0; font-size:0.88rem; color:var(--cs-text-muted);">
                <?php if ($esDirector): ?>
                    Vista de supervisión de todos los niveles (Inicial, Primaria y Secundaria). Solo aparecen postulantes con cita agendada.
                <?php elseif ($nivelAsignado): ?>
                    Postulantes del nivel <strong><?= htmlspecialchars($nivelAsignado) ?></strong> con experiencia en aula / evaluación agendada.
                <?php else: ?>
                    Postulantes con experiencia en aula y evaluación de conocimientos agendada.
                <?php endif; ?>
            </p>
        </section>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></div>
        <?php endif; ?>

        <section class="card">
            <form method="GET" action="pedagogico_panel.php" class="filters-bar">
                <div class="filter-group" style="max-width:260px;">
                    <label for="filtro">Estado de evaluación</label>
                    <select id="filtro" name="filtro" class="form-control">
                        <option value="">Todos los postulantes</option>
                        <option value="pendiente" <?= $filtro === 'pendiente' ? 'selected' : '' ?>>Pendiente de informe</option>
                        <option value="evaluado" <?= $filtro === 'evaluado' ? 'selected' : '' ?>>Informe emitido</option>
                    </select>
                </div>
                <?php if ($nivelAsignado === null): ?>
                    <div class="filter-group" style="max-width:220px;">
                        <label for="nivel">Nivel</label>
                        <select id="nivel" name="nivel" class="form-control">
                            <option value="">Todos los niveles</option>
                            <?php foreach (['Inicial', 'Primaria', 'Secundaria'] as $nv): ?>
                                <option value="<?= $nv ?>" <?= $nivelFiltro === $nv ? 'selected' : '' ?>><?= $nv ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div style="display:flex; gap:8px;">
                    <button type="submit" class="btn-primary">Filtrar</button>
                    <a href="pedagogico_panel.php" class="btn-secondary">Limpiar</a>
                </div>
            </form>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Postulante</th>
                            <th>Experiencia / Examen</th>
                            <th>Estado Cita</th>
                            <th>Informe Pedagógico</th>
                            <th>Recomendación</th>
                            <th style="text-align:center;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($postulaciones) === 0): ?>
                            <tr>
                                <td colspan="7" style="text-align:center; padding:30px; color:var(--cs-text-muted);">
                                    No se encontraron postulantes para evaluación pedagógica con ese filtro.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($postulaciones as $row): ?>
                                <?php $citaMeta = getCitaEstadoMeta((string) $row['experiencia_examen_estado']); ?>
                                <tr>
                                    <td class="nowrap"><strong><?= htmlspecialchars($row['codigo_seguimiento']) ?></strong></td>
                                    <td>
                                        <strong><?= htmlspecialchars($row['postulante_nombres'] . ' ' . $row['postulante_apellidos']) ?></strong><br>
                                        <small style="color:var(--cs-text-muted);"><?= htmlspecialchars($row['nivel_postulacion'] . ' - ' . $row['grado_postulacion']) ?></small>
                                    </td>
                                    <td class="nowrap">
                                        <?= htmlspecialchars(formatFechaHora($row['experiencia_examen_fecha'], $row['experiencia_examen_hora'], $row['experiencia_examen_hora_fin'])) ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= htmlspecialchars($citaMeta['class']) ?>">
                                            <?= htmlspecialchars($citaMeta['label']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['eval_id'])): ?>
                                            <span class="badge badge-approved">✓ Emitido</span>
                                        <?php else: ?>
                                            <span class="badge badge-pending">Pendiente</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['recomendacion_tipo'])): ?>
                                            <strong><?= htmlspecialchars($row['recomendacion_tipo']) ?></strong>
                                        <?php else: ?>
                                            <span style="color:var(--cs-text-muted);">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="nowrap" style="text-align:center;">
                                        <div class="action-icons">
                                            <a href="pedagogico_ficha.php?id=<?= (int) $row['id'] ?>" class="btn-primary" style="padding:6px 12px; font-size:0.78rem;">
                                                <?php
                                                if ($esDirector) {
                                                    echo !empty($row['eval_id']) ? 'Ver Informe (Solo lectura)' : 'Supervisar (Solo lectura)';
                                                } elseif (!empty($row['eval_id'])) {
                                                    echo isSuperAdmin($user) ? 'Ver / Editar Informe' : 'Ver Informe (Solo lectura)';
                                                } else {
                                                    echo 'Evaluar / Llenar Informe';
                                                }
                                                ?>
                                            </a>
                                            <?php if (!empty($row['eval_id'])): ?>
                                                <a href="descargar_pedagogico_pdf.php?id=<?= (int) $row['id'] ?>" class="btn-icon-eye" style="background:#dcfce7; color:#166534; border-color:#bbf7d0;" title="Descargar Informe PDF Pedagógico" aria-label="Descargar PDF">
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
