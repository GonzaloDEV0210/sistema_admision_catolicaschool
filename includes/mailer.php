<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/mail.php';

/**
 * Envía un correo HTML usando SMTP directo (sin librerías externas).
 * Retorna ['ok' => bool, 'status' => 'enviado'|'pendiente_smtp'|'error', 'detail' => string].
 */
function sendSmtpHtmlEmail(string $toEmail, string $subject, string $htmlBody): array
{
    if (!defined('MAIL_ENABLED') || MAIL_ENABLED !== true || SMTP_USER === '' || SMTP_PASS === '') {
        return [
            'ok'     => false,
            'status' => 'pendiente_smtp',
            'detail' => 'SMTP no configurado aún en config/mail.php',
        ];
    }

    $host = (SMTP_ENCRYPTION === 'ssl' ? 'ssl://' : '') . SMTP_HOST;
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client("{$host}:" . SMTP_PORT, $errno, $errstr, 15);
    if (!$socket) {
        return ['ok' => false, 'status' => 'error', 'detail' => "No se pudo conectar a SMTP: {$errstr}"];
    }

    $read = static function ($sock): string {
        $data = '';
        while ($line = fgets($sock, 515)) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };

    $cmd = static function ($sock, string $command) use ($read): string {
        fwrite($sock, $command . "\r\n");
        return $read($sock);
    };

    try {
        $read($socket);
        $cmd($socket, 'EHLO localhost');

        if (SMTP_ENCRYPTION === 'tls') {
            $tlsResp = $cmd($socket, 'STARTTLS');
            if (strpos($tlsResp, '220') !== 0) {
                throw new RuntimeException('STARTTLS falló: ' . trim($tlsResp));
            }
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('No se pudo iniciar cifrado TLS.');
            }
            $cmd($socket, 'EHLO localhost');
        }

        $authResp = $cmd($socket, 'AUTH LOGIN');
        if (strpos($authResp, '334') !== 0) {
            throw new RuntimeException('AUTH LOGIN rechazado: ' . trim($authResp));
        }
        $cmd($socket, base64_encode(SMTP_USER));
        $passResp = $cmd($socket, base64_encode(SMTP_PASS));
        if (strpos($passResp, '235') !== 0) {
            throw new RuntimeException('Credenciales SMTP inválidas: ' . trim($passResp));
        }

        $cmd($socket, 'MAIL FROM:<' . SMTP_FROM_EMAIL . '>');
        $rcptResp = $cmd($socket, 'RCPT TO:<' . $toEmail . '>');
        if (strpos($rcptResp, '250') !== 0 && strpos($rcptResp, '251') !== 0) {
            throw new RuntimeException('Destinatario rechazado: ' . trim($rcptResp));
        }

        $cmd($socket, 'DATA');
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $headers = [
            'From: ' . SMTP_FROM_NAME . ' <' . SMTP_FROM_EMAIL . '>',
            'To: <' . $toEmail . '>',
            'Subject: ' . $encodedSubject,
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $message = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($htmlBody)) . "\r\n.";
        $dataResp = $cmd($socket, $message);
        $cmd($socket, 'QUIT');
        fclose($socket);

        if (strpos($dataResp, '250') !== 0) {
            return ['ok' => false, 'status' => 'error', 'detail' => 'SMTP error al enviar: ' . trim($dataResp)];
        }

        return ['ok' => true, 'status' => 'enviado', 'detail' => 'Enviado correctamente'];
    } catch (Throwable $e) {
        @fclose($socket);
        return ['ok' => false, 'status' => 'error', 'detail' => $e->getMessage()];
    }
}

/**
 * Busca citas próximas para enviar recordatorios automáticos:
 * - '2_dias': cuando faltan entre 2 horas y 48 horas (2 días antes).
 * - '2_horas': cuando faltan 2 horas o menos para la cita.
 */
function procesarRecordatoriosProximos(PDO $pdo, ?int $onlyAsesoraId = null): array
{
    $nowTs = time();
    $whereAsesora = $onlyAsesoraId ? 'AND p.asesora_id = :only_asesora' : '';
    $sql = "SELECT
                p.id, p.codigo_seguimiento,
                p.postulante_nombres, p.postulante_apellidos,
                p.nivel_postulacion, p.grado_postulacion,
                p.ppff_nombres, p.ppff_apellidos, p.ppff_celular,
                p.entrevista_centria_fecha, p.entrevista_centria_hora, p.entrevista_centria_hora_fin, p.entrevista_centria_estado,
                p.experiencia_examen_fecha, p.experiencia_examen_hora, p.experiencia_examen_hora_fin, p.experiencia_examen_estado,
                u.id AS asesora_id, u.nombre_completo AS asesora_nombre, u.email AS asesora_email
            FROM postulaciones p
            INNER JOIN usuarios u ON u.id = p.asesora_id AND u.activo = 1
            WHERE p.estado NOT IN ('aprobado', 'rechazado')
              {$whereAsesora}";

    $stmt = $pdo->prepare($sql);
    if ($onlyAsesoraId) {
        $stmt->execute([':only_asesora' => $onlyAsesoraId]);
    } else {
        $stmt->execute();
    }
    $rows = $stmt->fetchAll();

    $checkLog = $pdo->prepare(
        "SELECT id FROM recordatorios_log
         WHERE postulacion_id = :pid AND tipo_cita = :tipo AND fecha_cita = :fecha AND anticipacion = :ant AND estado_envio = 'enviado'
         LIMIT 1"
    );
    $insertLog = $pdo->prepare(
        'INSERT INTO recordatorios_log (postulacion_id, asesora_id, tipo_cita, fecha_cita, anticipacion, email_destino, estado_envio, detalle)
         VALUES (:pid, :aid, :tipo, :fecha, :ant, :email, :estado, :detalle)
         ON DUPLICATE KEY UPDATE estado_envio = VALUES(estado_envio), detalle = VALUES(detalle)'
    );

    $summary = ['enviados' => 0, 'pendientes_smtp' => 0, 'errores' => 0, 'omitidos' => 0];

    $tipos = [
        'entrevista_centria' => ['label' => 'Entrevista con Centria',       'f' => 'entrevista_centria_fecha', 'h' => 'entrevista_centria_hora', 'hf' => 'entrevista_centria_hora_fin', 'e' => 'entrevista_centria_estado'],
        'experiencia_examen' => ['label' => 'Experiencia en aula y examen', 'f' => 'experiencia_examen_fecha', 'h' => 'experiencia_examen_hora', 'hf' => 'experiencia_examen_hora_fin', 'e' => 'experiencia_examen_estado'],
    ];

    foreach ($rows as $row) {
        foreach ($tipos as $tipoKey => $meta) {
            $fecha   = $row[$meta['f']] ?? null;
            $hora    = $row[$meta['h']] ?? null;
            $horaFin = $row[$meta['hf']] ?? null;
            $est     = $row[$meta['e']] ?? 'pendiente';

            if (!$fecha || !in_array($est, ['programada', 'reprogramada'], true)) {
                continue;
            }

            $horaEfectiva = $hora ?: '08:00:00';
            $citaTs = strtotime("{$fecha} {$horaEfectiva}");
            if ($citaTs === false) {
                continue;
            }

            $diffSeconds = $citaTs - $nowTs;
            if ($diffSeconds <= 0) {
                continue; // La cita ya pasó
            }

            // Determinar si corresponde recordatorio de 2 horas antes o 2 días antes
            $anticipacion = null;
            $anticipoTexto = '';
            if ($diffSeconds <= 7200) {
                $anticipacion  = '2_horas';
                $anticipoTexto = 'en menos de 2 horas';
            } elseif ($diffSeconds <= 172800) {
                $anticipacion  = '2_dias';
                $anticipoTexto = 'en los próximos 2 días';
            } else {
                continue;
            }

            $checkLog->execute([
                ':pid'   => $row['id'],
                ':tipo'  => $tipoKey,
                ':fecha' => $fecha,
                ':ant'   => $anticipacion,
            ]);
            if ($checkLog->fetch()) {
                $summary['omitidos']++;
                continue;
            }

            $fechaFmt = date('d/m/Y', strtotime($fecha));
            $horaFmt  = $hora
                ? ('De ' . date('H:i', strtotime($hora)) . ($horaFin ? ' a ' . date('H:i', strtotime($horaFin)) : ''))
                : 'Por confirmar';
            $postNom  = htmlspecialchars($row['postulante_nombres'] . ' ' . $row['postulante_apellidos']);
            $ppffNom  = htmlspecialchars($row['ppff_nombres'] . ' ' . $row['ppff_apellidos']);

            $tagUrgente = $anticipacion === '2_horas' ? '[EN 2 HORAS] ' : '[EN 2 DÍAS] ';
            $subject = "{$tagUrgente}Recordatorio de Admisión: {$meta['label']} - {$row['codigo_seguimiento']} ({$fechaFmt})";
            $html = "
                <div style='font-family:Arial,sans-serif;max-width:560px;margin:0 auto;border:1px solid #dce4f0;border-radius:10px;padding:20px;'>
                    <h2 style='color:#1155f0;margin-top:0;'>Recordatorio de Cita ({$anticipoTexto}) - Católica School</h2>
                    <p>Hola <strong>" . htmlspecialchars($row['asesora_nombre']) . "</strong>,</p>
                    <p>Te recordamos que tienes una cita programada <strong>{$anticipoTexto}</strong>:</p>
                    <ul>
                        <li><strong>Actividad:</strong> {$meta['label']}</li>
                        <li><strong>Fecha y horario:</strong> {$fechaFmt} — {$horaFmt}</li>
                        <li><strong>Postulante:</strong> {$postNom} ({$row['codigo_seguimiento']})</li>
                        <li><strong>Nivel / Grado:</strong> " . htmlspecialchars($row['nivel_postulacion'] . ' - ' . $row['grado_postulacion']) . "</li>
                        <li><strong>Padre / Apoderado:</strong> {$ppffNom} (Cel: " . htmlspecialchars($row['ppff_celular']) . ")</li>
                    </ul>
                    <p style='color:#5a677d;font-size:12px;'>Sistema de Admisión - Católica School</p>
                </div>
            ";

            $res = sendSmtpHtmlEmail($row['asesora_email'], $subject, $html);

            if ($res['status'] === 'enviado') {
                $summary['enviados']++;
            } elseif ($res['status'] === 'pendiente_smtp') {
                $summary['pendientes_smtp']++;
            } else {
                $summary['errores']++;
            }

            $insertLog->execute([
                ':pid'     => $row['id'],
                ':aid'     => $row['asesora_id'],
                ':tipo'    => $tipoKey,
                ':fecha'   => $fecha,
                ':ant'     => $anticipacion,
                ':email'   => $row['asesora_email'],
                ':estado'  => $res['status'],
                ':detalle' => substr($res['detail'], 0, 250),
            ]);
        }
    }

    return $summary;
}

/**
 * Ejecuta automáticamente la revisión de recordatorios cada 5 minutos cuando alguien usa el sistema.
 */
function procesarRecordatoriosAutomaticosSiToca(PDO $pdo): void
{
    if (!defined('MAIL_ENABLED') || MAIL_ENABLED !== true) {
        return;
    }
    $lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cs_admision_rem_last_run.txt';
    $lastRun = is_file($lockFile) ? (int) @file_get_contents($lockFile) : 0;
    if (time() - $lastRun < 300) {
        return;
    }
    @file_put_contents($lockFile, (string) time());
    procesarRecordatoriosProximos($pdo, null);
}
