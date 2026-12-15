<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/drive.php';

function isGoogleDriveEnabled(): bool
{
    return defined('GOOGLE_DRIVE_ENABLED')
        && GOOGLE_DRIVE_ENABLED === true
        && defined('GOOGLE_DRIVE_WEBHOOK_URL')
        && GOOGLE_DRIVE_WEBHOOK_URL !== '';
}

/**
 * Sube un archivo temporal directamente a Google Drive mediante el puente de Apps Script.
 * Retorna ['file_id' => string, 'url' => string].
 *
 * @throws RuntimeException si falla la conexión o la respuesta de Drive.
 */
function uploadFileToGoogleDrive(string $tmpFilePath, string $fileName, string $mimeType, string $folderName): array
{
    $rawContent = file_get_contents($tmpFilePath);
    if ($rawContent === false) {
        throw new RuntimeException('No se pudo leer el archivo temporal para enviarlo a Drive.');
    }

    return uploadRawContentToGoogleDrive($rawContent, $fileName, $mimeType, $folderName);
}

/**
 * Sube contenido binario en memoria directamente a Google Drive mediante Apps Script.
 * No guarda ningún archivo en el proyecto local.
 */
function uploadRawContentToGoogleDrive(string $rawContent, string $fileName, string $mimeType, string $folderName): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('La extensión PHP cURL no está habilitada.');
    }

    $payload = json_encode([
        'secret'     => GOOGLE_DRIVE_SECRET,
        'folderName' => $folderName,
        'fileName'   => $fileName,
        'mimeType'   => $mimeType,
        'base64Data' => base64_encode($rawContent),
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init(GOOGLE_DRIVE_WEBHOOK_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => 60,
    ]);

    $responseBody = curl_exec($ch);
    $curlErr      = curl_error($ch);
    $httpCode     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($responseBody === false || $curlErr !== '') {
        throw new RuntimeException('Error de conexión con Google Drive: ' . $curlErr);
    }

    if ($httpCode < 200 || $httpCode >= 400) {
        throw new RuntimeException('Google Drive respondió con código HTTP ' . $httpCode);
    }

    $decoded = json_decode($responseBody, true);
    if (!is_array($decoded) || empty($decoded['ok']) || empty($decoded['url'])) {
        $msg = is_array($decoded) && !empty($decoded['message']) ? $decoded['message'] : 'Respuesta inválida de Drive.';
        throw new RuntimeException('No se pudo subir a Google Drive: ' . $msg);
    }

    return [
        'file_id' => (string) ($decoded['fileId'] ?? ''),
        'url'     => (string) $decoded['url'],
    ];
}

/**
 * Convierte una URL de Google Drive (/file/d/<ID>/view o ?id=<ID>) en enlace de descarga directa.
 */
function getDriveDownloadUrl(string $url): string
{
    if (preg_match('#/file/d/([A-Za-z0-9_-]+)#', $url, $m)) {
        return 'https://drive.google.com/uc?export=download&id=' . $m[1];
    }
    if (preg_match('/[?&]id=([A-Za-z0-9_-]+)/', $url, $m)) {
        return 'https://drive.google.com/uc?export=download&id=' . $m[1];
    }
    return $url;
}
