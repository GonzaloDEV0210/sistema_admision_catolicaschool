<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireRole(['centria', 'super_admin']);
$activePage = 'centria';
$pdo = getDbConnection();

$filtroEstado = trim((string) ($_GET['estado'] ?? ''));

$where = ['p.entrevista_centria_fecha IS NOT NULL'];
$params = [];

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
            p.entrevista_centria_estado,
            u.nombre_completo AS asesora_nombre,
            e.id AS evaluacion_id,
            e.recomendacion_tipo,
            e.pdf_drive_url,
            e.generado_at
        FROM postulaciones p
        LEFT JOIN usuarios u ON u.id = p.asesora_id
        LEFT JOIN centria_evaluaciones e ON e.postulacion_id = p.id
        WHERE {$whereSql}
        ORDER BY p.entrevista_centria_fecha ASC, COALESCE(p.entrevista_centria_hora, '23:59:59') ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$entrevistas = $stmt->fetchAll();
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
    <link rel="stylesheet" href="assets/css/panel.css">
</head>
<body>
    <?php require __DIR__ . '/includes/navbar.php'; ?>

    <main class="panel-container">
        <section class="card" style="display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap; border-left:6px solid #f7b519;">
            <div>
                <h1 style="margin:0 0 4px; font-size:1.3rem;">Agenda de Entrevistas — CENTRIA</h1>
                <p style="margin:0; font-size:0.88rem; color:var(--cs-text-muted);">
                    Listado ordenado desde la entrevista más próxima hasta la más lejana.
                </p>
            </div>
            <img src="assets/logo/CENTRIA.png" alt="CENTRIA - Centro de terapia integral" style="height:44px; width:auto;">
        </section>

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
                            <th>Fecha y Hora</th>
                            <th>Código</th>
                            <th>Postulante</th>
                            <th>Modalidad según grado</th>
                            <th>Padre / Apoderado</th>
                            <th>Estado Entrevista</th>
                            <th>Resultado</th>
                            <th style="text-align:center;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($entrevistas) === 0): ?>
                            <tr>
                                <td colspan="8" style="text-align:center; padding:30px; color:var(--cs-text-muted);">
                                    No hay entrevistas agendadas con Centria por el momento.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($entrevistas as $row): ?>
                                <?php
                                $ecMeta = getCitaEstadoMeta((string) $row['entrevista_centria_estado']);
                                $flujo  = getFlujoPorGrado($row['nivel_postulacion'], $row['grado_postulacion']);
                                ?>
                                <tr>
                                    <td class="nowrap">
                                        <strong><?= htmlspecialchars(formatFechaHora($row['entrevista_centria_fecha'], $row['entrevista_centria_hora'])) ?></strong>
                                    </td>
                                    <td class="nowrap"><strong><?= htmlspecialchars($row['codigo_seguimiento']) ?></strong></td>
                                    <td>
                                        <strong><?= htmlspecialchars($row['postulante_nombres'] . ' ' . $row['postulante_apellidos']) ?></strong><br>
                                        <small style="color:var(--cs-text-muted);"><?= htmlspecialchars($row['nivel_postulacion'] . ' - ' . $row['grado_postulacion']) ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($flujo['tipo_entrevista']) ?></td>
                                    <td>
                                        <?= htmlspecialchars($row['ppff_nombres'] . ' ' . $row['ppff_apellidos']) ?><br>
                                        <small style="color:var(--cs-text-muted);"><?= htmlspecialchars($row['ppff_parentesco'] . ' · ' . $row['ppff_celular']) ?></small>
                                    </td>
                                    <td><span class="badge <?= htmlspecialchars($ecMeta['class']) ?>"><?= htmlspecialchars($ecMeta['label']) ?></span></td>
                                    <td>
                                        <?php if (!empty($row['recomendacion_tipo'])): ?>
                                            <strong><?= htmlspecialchars($row['recomendacion_tipo']) ?></strong>
                                        <?php else: ?>
                                            <span style="color:var(--cs-text-muted);">Pendiente</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="nowrap" style="text-align:center;">
                                        <div class="action-icons">
                                            <a href="centria_ficha.php?id=<?= (int) $row['id'] ?>" class="btn-primary" style="padding:6px 12px; font-size:0.78rem;">
                                                <?php
                                                if (!empty($row['evaluacion_id'])) {
                                                    echo isSuperAdmin($user) ? 'Ver / Editar Ficha' : 'Ver Ficha (Solo lectura)';
                                                } else {
                                                    echo 'Llenar Ficha';
                                                }
                                                ?>
                                            </a>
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
