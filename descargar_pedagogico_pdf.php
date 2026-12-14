<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/pdf_generator.php';

$user = requireLogin();
$pdo  = getDbConnection();

$postulacionId = (int) ($_GET['id'] ?? 0);
if ($postulacionId <= 0) {
    http_response_code(400);
    exit('ID inválido.');
}

$stmt = $pdo->prepare('SELECT * FROM postulaciones WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $postulacionId]);
$postulacion = $stmt->fetch();

if (!$postulacion) {
    http_response_code(404);
    exit('Postulación no encontrada.');
}

if (isAsesora($user) && (int) ($postulacion['asesora_id'] ?? 0) !== (int) $user['id']) {
    http_response_code(403);
    exit('No tiene permiso para descargar este documento.');
}

$stmtEv = $pdo->prepare(
    'SELECT e.*, u.nombre_completo AS evaluador_nombre
     FROM pedagogico_evaluaciones e
     LEFT JOIN usuarios u ON u.id = e.evaluador_id
     WHERE e.postulacion_id = :pid
     LIMIT 1'
);
$stmtEv->execute([':pid' => $postulacionId]);
$ev = $stmtEv->fetch();

if (!$ev) {
    http_response_code(404);
    exit('El Área Pedagógica aún no ha generado el informe para esta postulación.');
}

$pdfBytes = buildPedagogicoFichaPdf(
    $postulacion,
    $ev,
    (string) ($ev['evaluador_nombre'] ?: 'Área Pedagógica')
);

$filename = $ev['pdf_nombre'] ?: ('Informe_Pedagogico_' . $postulacion['codigo_seguimiento'] . '.pdf');
$safeName = str_replace(['"', "\r", "\n"], '', $filename);

header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($pdfBytes));
header('Content-Disposition: attachment; filename="' . $safeName . '"');
header('X-Content-Type-Options: nosniff');

echo $pdfBytes;
exit;
