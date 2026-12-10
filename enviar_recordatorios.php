<?php
declare(strict_types=1);

/**
 * Script de recordatorios de citas próximas.
 * Se puede ejecutar automáticamente desde el Programador de Tareas de Windows / Cron:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\sistema_admision_catolicaschool\enviar_recordatorios.php
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mailer.php';

$pdo = getDbConnection();

if (PHP_SAPI === 'cli') {
    $res = procesarRecordatoriosProximos($pdo, null);
    echo json_encode($res, JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit(0);
}

http_response_code(403);
exit('Ejecute este script desde el panel o vía CLI.');
