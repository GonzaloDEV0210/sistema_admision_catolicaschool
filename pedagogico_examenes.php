<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/drive_client.php';

$user = requireRole(['super_admin', 'director_pedagogico', 'coord_primaria', 'coord_secundaria', 'pedagogico']);
$activePage = 'pedagogico_examenes';
$pdo = getDbConnection();

$nivelAsignado = getPedagogicoNivelForRole($user['rol']);

$gradosPorNivel = [
    'Primaria'   => ['2° Primaria', '3° Primaria', '4° Primaria', '5° Primaria', '6° Primaria'],
    'Secundaria' => ['1° Secundaria', '2° Secundaria', '3° Secundaria', '4° Secundaria', '5° Secundaria'],
];

$nivelesVisibles = $nivelAsignado !== null
    ? (isset($gradosPorNivel[$nivelAsignado]) ? [$nivelAsignado => $gradosPorNivel[$nivelAsignado]] : [])
    : $gradosPorNivel;

$gradoToNivel = [];
foreach ($nivelesVisibles as $nv => $grs) {
    foreach ($grs as $g) {
        $gradoToNivel[$g] = $nv;
    }
}

$flashSuccess = '';
$flashError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token de seguridad inválido. Recargue la página.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'upload_exam') {
            $grado   = trim((string) ($_POST['grado'] ?? ''));
            $slotNum = (int) ($_POST['slot_num'] ?? 0);
            $titulo  = trim((string) ($_POST['titulo'] ?? ''));

            if (!isset($gradoToNivel[$grado])) {
                http_response_code(403);
                exit('No tiene permisos para subir exámenes en este grado.');
            }
            if (!in_array($slotNum, [1, 2], true)) {
                $flashError = 'Número de examen inválido (solo Examen 1 o Examen 2 por grado).';
            } elseif ($titulo === '') {
                $flashError = 'Ingrese el título o área del examen (ej. Matemática, Comunicación).';
            } elseif (empty($_FILES['archivo']) || ($_FILES['archivo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $flashError = 'Seleccione un archivo válido para el examen.';
            } elseif (!isGoogleDriveEnabled()) {
                $flashError = 'Google Drive no está habilitado en config/drive.php. No se guardan archivos en el proyecto.';
            } else {
                $file = $_FILES['archivo'];
                $origName = (string) $file['name'];
                $tmpPath  = (string) $file['tmp_name'];
                $size     = (int) $file['size'];
                $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $allowedExts = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];

                if (!in_array($ext, $allowedExts, true)) {
                    $flashError = 'Formato no permitido. Suba PDF, Word (.doc/.docx), JPG o PNG.';
                } elseif ($size <= 0 || $size > 15 * 1024 * 1024) {
                    $flashError = 'El archivo debe pesar máximo 15 MB.';
                } else {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime  = (string) ($finfo->file($tmpPath) ?: ($file['type'] ?: 'application/octet-stream'));

                    try {
                        $folderName = preg_replace('/[\\\\\\/\\:\\*\\?\\"\\<\\>\\|]/', '', "Exámenes de Conocimientos - {$grado}");
                        $driveName  = "Examen_{$slotNum}_" . preg_replace('/[^A-Za-z0-9._-]/', '_', $origName);
                        $driveRes   = uploadFileToGoogleDrive($tmpPath, $driveName, $mime, $folderName);

                        $stmtUp = $pdo->prepare(
                            'INSERT INTO pedagogico_examenes (nivel, grado, slot_num, titulo, archivo_url, archivo_nombre, mime_type, subido_por)
                             VALUES (:niv, :gr, :sl, :tit, :url, :nom, :mime, :uid)
                             ON DUPLICATE KEY UPDATE
                                nivel = VALUES(nivel),
                                titulo = VALUES(titulo),
                                archivo_url = VALUES(archivo_url),
                                archivo_nombre = VALUES(archivo_nombre),
                                mime_type = VALUES(mime_type),
                                subido_por = VALUES(subido_por)'
                        );
                        $stmtUp->execute([
                            ':niv'  => $gradoToNivel[$grado],
                            ':gr'   => $grado,
                            ':sl'   => $slotNum,
                            ':tit'  => $titulo,
                            ':url'  => $driveRes['url'],
                            ':nom'  => $origName,
                            ':mime' => $mime,
                            ':uid'  => (int) $user['id'],
                        ]);

                        $flashSuccess = "Examen {$slotNum} ({$titulo}) para {$grado} guardado correctamente en Google Drive.";
                    } catch (Throwable $e) {
                        $flashError = 'Error al subir el examen: ' . $e->getMessage();
                    }
                }
            }
        } elseif ($action === 'delete_exam') {
            $examId = (int) ($_POST['exam_id'] ?? 0);
            if ($examId > 0) {
                $stEx = $pdo->prepare('SELECT id, nivel, grado, slot_num, titulo FROM pedagogico_examenes WHERE id = :id LIMIT 1');
                $stEx->execute([':id' => $examId]);
                $exRow = $stEx->fetch();
                if ($exRow) {
                    if ($nivelAsignado !== null && $exRow['nivel'] !== $nivelAsignado) {
                        http_response_code(403);
                        exit('No tiene permisos para eliminar exámenes de otro nivel.');
                    }
                    $pdo->prepare('DELETE FROM pedagogico_examenes WHERE id = :id')->execute([':id' => $examId]);
                    $flashSuccess = "Examen {$exRow['slot_num']} ({$exRow['titulo']}) de {$exRow['grado']} eliminado. Ya puede volver a subir otro archivo.";
                }
            }
        }
    }
}

// Cargar todos los exámenes registrados
$examenesMap = [];
$stmtAll = $pdo->query(
    'SELECT e.*, u.nombre_completo AS autor_nombre
     FROM pedagogico_examenes e
     LEFT JOIN usuarios u ON u.id = e.subido_por
     ORDER BY e.grado ASC, e.slot_num ASC'
);
foreach ($stmtAll->fetchAll() as $ex) {
    $examenesMap[$ex['grado']][(int) $ex['slot_num']] = $ex;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exámenes de Conocimiento | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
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
            <h1 style="margin:0 0 4px; font-size:1.3rem;">Exámenes de Conocimientos (2° Primaria a 5° Secundaria)</h1>
            <p style="margin:0; font-size:0.88rem; color:var(--cs-text-muted);">
                Suba hasta <strong>2 exámenes por grado</strong> (se almacenan de forma permanente en Google Drive). Pueden ser eliminados y reemplazados en cualquier momento por el Super Admin, Director Pedagógico o la Coordinadora del nivel correspondiente.
            </p>
        </section>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($flashError) ?></div>
        <?php endif; ?>

        <?php foreach ($nivelesVisibles as $nivelNombre => $gradosLista): ?>
            <section class="card">
                <h2 style="margin-top:0; font-size:1.12rem; color:var(--cs-blue-dark); border-bottom:1px solid var(--cs-border); padding-bottom:10px;">
                    Nivel <?= htmlspecialchars($nivelNombre) ?>
                </h2>

                <div style="display:flex; flex-direction:column; gap:16px;">
                    <?php foreach ($gradosLista as $gradoNombre): ?>
                        <div style="border:1px solid var(--cs-border); border-radius:12px; padding:14px; background:#fcfdff;">
                            <div style="font-weight:800; font-size:0.98rem; margin-bottom:10px; color:var(--cs-text);">
                                <?= htmlspecialchars($gradoNombre) ?>
                            </div>

                            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:12px;">
                                <?php foreach ([1, 2] as $slot): ?>
                                    <?php $ex = $examenesMap[$gradoNombre][$slot] ?? null; ?>
                                    <div style="border:1px solid var(--cs-border); border-radius:10px; padding:12px; background:#ffffff;">
                                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                                            <strong style="font-size:0.88rem;">Examen <?= $slot ?></strong>
                                            <?php if ($ex): ?>
                                                <span class="badge badge-approved">✓ Cargado</span>
                                            <?php else: ?>
                                                <span class="badge badge-pending">Sin subir</span>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ($ex): ?>
                                            <div style="margin-bottom:10px; font-size:0.84rem;">
                                                <div><strong><?= htmlspecialchars($ex['titulo']) ?></strong></div>
                                                <small style="color:var(--cs-text-muted); display:block;">
                                                    Archivo: <?= htmlspecialchars($ex['archivo_nombre']) ?>
                                                </small>
                                                <small style="color:var(--cs-text-muted); display:block;">
                                                    Subido por <?= htmlspecialchars($ex['autor_nombre'] ?: 'Usuario') ?> · <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $ex['updated_at']))) ?>
                                                </small>
                                            </div>

                                            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
                                                <a href="<?= htmlspecialchars($ex['archivo_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn-secondary" style="padding:6px 12px; font-size:0.78rem;">
                                                    Ver examen
                                                </a>
                                                <a href="<?= htmlspecialchars(getDriveDownloadUrl((string) $ex['archivo_url'])) ?>" target="_blank" rel="noopener noreferrer" class="btn-primary" style="padding:6px 12px; font-size:0.78rem; background:#15803d;">
                                                    Descargar
                                                </a>
                                                <form method="POST" action="pedagogico_examenes.php" style="margin:0;" onsubmit="return confirm('¿Eliminar este examen de <?= htmlspecialchars($gradoNombre) ?>?');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="delete_exam">
                                                    <input type="hidden" name="exam_id" value="<?= (int) $ex['id'] ?>">
                                                    <button type="submit" class="btn-secondary" style="padding:6px 12px; font-size:0.78rem; color:#dc2626; border-color:#fecaca;">
                                                        Eliminar
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endif; ?>

                                        <form method="POST" action="pedagogico_examenes.php" enctype="multipart/form-data" data-loading-title="Subiendo examen a Google Drive..." data-loading-msg="Guardando el archivo de evaluación para <?= htmlspecialchars($gradoNombre) ?>." style="display:flex; flex-direction:column; gap:8px; padding-top:8px; border-top:1px dashed var(--cs-border);">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="upload_exam">
                                            <input type="hidden" name="grado" value="<?= htmlspecialchars($gradoNombre) ?>">
                                            <input type="hidden" name="slot_num" value="<?= $slot ?>">

                                            <input type="text" name="titulo" class="form-control" style="padding:6px 10px; font-size:0.82rem;" value="<?= htmlspecialchars($ex['titulo'] ?? '') ?>" placeholder="Ej. <?= $slot === 1 ? 'Examen de Matemática' : 'Examen de Comunicación' ?>" required>
                                            <input type="file" name="archivo" class="form-control" style="padding:5px 8px; font-size:0.78rem;" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" required>
                                            <button type="submit" class="btn-secondary" style="padding:6px 12px; font-size:0.78rem; justify-content:center;">
                                                <?= $ex ? 'Reemplazar Examen ' . $slot : 'Subir Examen ' . $slot ?>
                                            </button>
                                        </form>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </main>
</body>
</html>
