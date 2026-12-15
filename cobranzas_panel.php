<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireRole(['cobranzas', 'super_admin']);
$activePage = 'cobranzas';
$pdo = getDbConnection();

$flashSuccess = '';
if (!empty($_SESSION['flash_success'])) {
    $flashSuccess = (string) $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

$filtro = trim((string) ($_GET['filtro'] ?? ''));

$where = [];
if ($filtro === 'pendiente') {
    $where[] = 'ce.id IS NULL';
} elseif ($filtro === 'evaluado') {
    $where[] = 'ce.id IS NOT NULL';
}
$whereSql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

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
            p.situacion_laboral,
            p.created_at,
            ce.id AS eval_id,
            ce.recomendacion_tipo,
            ce.generado_at
        FROM postulaciones p
        LEFT JOIN cobranzas_evaluaciones ce ON ce.postulacion_id = p.id
        {$whereSql}
        ORDER BY (ce.id IS NULL) DESC, p.created_at DESC";
$postulaciones = $pdo->query($sql)->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Área de Cobranzas | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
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
            <h1 style="margin:0 0 4px; font-size:1.3rem;">Área de Cobranzas — Evaluación Financiera</h1>
            <p style="margin:0; font-size:0.88rem; color:var(--cs-text-muted);">
                Revise los documentos financieros de cada postulante y emita su informe de evaluación en PDF.
            </p>
        </section>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></div>
        <?php endif; ?>

        <section class="card">
            <form method="GET" action="cobranzas_panel.php" class="filters-bar">
                <div class="filter-group" style="max-width:260px;">
                    <label for="filtro">Estado de evaluación</label>
                    <select id="filtro" name="filtro" class="form-control">
                        <option value="">Todos los postulantes</option>
                        <option value="pendiente" <?= $filtro === 'pendiente' ? 'selected' : '' ?>>Pendiente de evaluación</option>
                        <option value="evaluado" <?= $filtro === 'evaluado' ? 'selected' : '' ?>>Evaluado</option>
                    </select>
                </div>
                <div style="display:flex; gap:8px;">
                    <button type="submit" class="btn-primary">Filtrar</button>
                    <a href="cobranzas_panel.php" class="btn-secondary">Limpiar</a>
                </div>
            </form>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Postulante</th>
                            <th>Padre / Apoderado</th>
                            <th>Situación Laboral</th>
                            <th>Evaluación</th>
                            <th>Resultado</th>
                            <th style="text-align:center;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($postulaciones) === 0): ?>
                            <tr>
                                <td colspan="7" style="text-align:center; padding:30px; color:var(--cs-text-muted);">
                                    No se encontraron postulantes con ese filtro.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($postulaciones as $row): ?>
                                <tr>
                                    <td class="nowrap"><strong><?= htmlspecialchars($row['codigo_seguimiento']) ?></strong></td>
                                    <td>
                                        <strong><?= htmlspecialchars($row['postulante_nombres'] . ' ' . $row['postulante_apellidos']) ?></strong><br>
                                        <small style="color:var(--cs-text-muted);"><?= htmlspecialchars($row['nivel_postulacion'] . ' - ' . $row['grado_postulacion']) ?></small>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($row['ppff_nombres'] . ' ' . $row['ppff_apellidos']) ?><br>
                                        <small style="color:var(--cs-text-muted);"><?= htmlspecialchars($row['ppff_parentesco']) ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($row['situacion_laboral']) ?></td>
                                    <td>
                                        <?php if (!empty($row['eval_id'])): ?>
                                            <span class="badge badge-approved">✓ Evaluado</span>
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
                                            <a href="cobranzas_ficha.php?id=<?= (int) $row['id'] ?>" class="btn-primary" style="padding:6px 12px; font-size:0.78rem;">
                                                <?php
                                                if (!empty($row['eval_id'])) {
                                                    echo isSuperAdmin($user) ? 'Ver / Editar Ficha' : 'Ver Ficha (Solo lectura)';
                                                } else {
                                                    echo 'Evaluar Documentos';
                                                }
                                                ?>
                                            </a>
                                            <?php if (!empty($row['eval_id'])): ?>
                                                <a href="descargar_cobranzas_pdf.php?id=<?= (int) $row['id'] ?>" class="btn-icon-eye" style="background:#dcfce7; color:#166534; border-color:#bbf7d0;" title="Descargar Informe PDF Cobranzas" aria-label="Descargar PDF">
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
