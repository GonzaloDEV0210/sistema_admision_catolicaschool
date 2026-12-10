<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireLogin();
$pdo  = getDbConnection();

$tipo = (string) ($_GET['tipo'] ?? '');
$id   = (int) ($_GET['id'] ?? 0);

if ($id <= 0 || !in_array($tipo, ['comprobante', 'documento'], true)) {
    http_response_code(400);
    exit('Solicitud inválida.');
}

if ($tipo === 'comprobante') {
    $stmt = $pdo->prepare(
        'SELECT asesora_id, comprobante_path AS path, comprobante_nombre_original AS nombre, comprobante_mime AS mime
         FROM postulaciones
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $file = $stmt->fetch();
} else {
    $stmt = $pdo->prepare(
        'SELECT p.asesora_id, d.archivo_path AS path, d.nombre_original AS nombre, d.mime_type AS mime
         FROM postulacion_documentos d
         INNER JOIN postulaciones p ON p.id = d.postulacion_id
         WHERE d.id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $file = $stmt->fetch();
}

if (!$file) {
    http_response_code(404);
    exit('Archivo no encontrado.');
}

// Una asesora solo puede ver archivos de sus propios postulantes
if (isAsesora($user) && (int) ($file['asesora_id'] ?? 0) !== (int) $user['id']) {
    http_response_code(403);
    exit('No tiene permiso para ver este archivo.');
}

// Si el archivo fue almacenado en Google Drive, redirigir de forma segura
if (preg_match('#^https://(drive|docs)\.google\.com/#i', (string) $file['path'])) {
    header('Location: ' . $file['path']);
    exit;
}

$fullPath = realpath(__DIR__ . '/' . $file['path']);
$uploadsRoot = realpath(__DIR__ . '/uploads');

if (!$fullPath || !$uploadsRoot || strpos($fullPath, $uploadsRoot) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    exit('El archivo físico no existe en el servidor.');
}

$safeName = str_replace(['"', "\r", "\n"], '', (string) $file['nombre']);
header('Content-Type: ' . ($file['mime'] ?: 'application/octet-stream'));
header('Content-Length: ' . filesize($fullPath));
header('Content-Disposition: inline; filename="' . $safeName . '"');
header('X-Content-Type-Options: nosniff');

readfile($fullPath);
exit;
