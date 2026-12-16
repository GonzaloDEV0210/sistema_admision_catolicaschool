<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/mail.php';

/**
 * Envía un correo HTML usando SMTP directo (sin librerías externas),
 * incrustando el logo institucional como CID (multipart/related) cuando existe.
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
        $logoPath = dirname(__DIR__) . '/assets/logo/LOGO HORIZONTAL AZUL.png';
        $hasLogo = is_file($logoPath) && strpos($htmlBody, 'cid:catolica_logo') !== false;

        if ($hasLogo) {
            $boundary = '=_CS_' . bin2hex(random_bytes(12));
            $headers = [
                'From: ' . SMTP_FROM_NAME . ' <' . SMTP_FROM_EMAIL . '>',
                'To: <' . $toEmail . '>',
                'Subject: ' . $encodedSubject,
                'MIME-Version: 1.0',
                'Content-Type: multipart/related; boundary="' . $boundary . '"',
            ];
            $logoData = chunk_split(base64_encode((string) file_get_contents($logoPath)));
            $bodyParts = [
                "--{$boundary}",
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
                '',
                chunk_split(base64_encode($htmlBody)),
                "--{$boundary}",
                'Content-Type: image/png; name="logo_catolica.png"',
                'Content-Transfer-Encoding: base64',
                'Content-ID: <catolica_logo>',
                'Content-Disposition: inline; filename="logo_catolica.png"',
                '',
                $logoData,
                "--{$boundary}--",
            ];
            $message = implode("\r\n", $headers) . "\r\n\r\n" . implode("\r\n", $bodyParts) . "\r\n.";
        } else {
            $headers = [
                'From: ' . SMTP_FROM_NAME . ' <' . SMTP_FROM_EMAIL . '>',
                'To: <' . $toEmail . '>',
                'Subject: ' . $encodedSubject,
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
            ];
            $message = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($htmlBody)) . "\r\n.";
        }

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
 * Retorna la lista de correos válidos de la familia / apoderado sin duplicados,
 * priorizando el correo del apoderado principal.
 */
function getFamiliaEmails(array $row): array
{
    $candidates = [
        $row['ppff_email'] ?? '',
        $row['padre_email'] ?? '',
        $row['madre_email'] ?? '',
        $row['otro_apoderado_email'] ?? '',
    ];
    $emails = [];
    foreach ($candidates as $em) {
        $clean = strtolower(trim((string) $em));
        if ($clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL) && !in_array($clean, $emails, true)) {
            $emails[] = $clean;
        }
    }
    return $emails;
}

/**
 * Genera el asunto y cuerpo HTML institucional de Católica School
 * para confirmación de agenda y recordatorios (1 día antes / mismo día).
 * $modo: 'confirmacion' | 'reprogramacion' | '1_dia' | 'mismo_dia'
 */
function buildAgendaEmailHtml(
    array $row,
    string $tipoKey,
    string $modo,
    string $fecha,
    ?string $hora,
    ?string $horaFin,
    ?string $notas = null
): array {
    $tipoInfo = $tipoKey === 'entrevista_centria'
        ? [
            'titulo'     => 'Entrevista Familiar y al Postulante (Centria)',
            'lugar'      => 'Área Psicopedagógica Centria — Católica School',
            'indicacion' => 'Se recomienda conectarse o presentarse con 10 minutos de anticipación junto con los padres / apoderado y el postulante.',
        ]
        : [
            'titulo'     => 'Experiencia en Aula y Evaluación Pedagógica',
            'lugar'      => 'Campus Católica School — Área Pedagógica',
            'indicacion' => 'El postulante debe asistir con ropa cómoda, cartuchera básica y acompañado de su apoderado 10 minutos antes de la hora programada.',
        ];

    $diasEs = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
    $mesesEs = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $ts = strtotime($fecha);
    $fechaLarga = $ts
        ? ($diasEs[(int) date('w', $ts)] . ' ' . date('d', $ts) . ' de ' . $mesesEs[(int) date('n', $ts)] . ' de ' . date('Y', $ts))
        : $fecha;

    $horaFmt = $hora
        ? (date('h:i A', strtotime($hora)) . ($horaFin ? ' – ' . date('h:i A', strtotime($horaFin)) : ''))
        : 'Por confirmar';

    $postNom = htmlspecialchars(trim(($row['postulante_nombres'] ?? '') . ' ' . ($row['postulante_apellidos'] ?? '')));
    $ppffNom = htmlspecialchars(trim(($row['ppff_nombres'] ?? '') . ' ' . ($row['ppff_apellidos'] ?? '')));
    $codigo  = htmlspecialchars((string) ($row['codigo_seguimiento'] ?? ''));
    $nivel   = htmlspecialchars((string) ($row['nivel_postulacion'] ?? '') . ' - ' . (string) ($row['grado_postulacion'] ?? ''));

    if ($modo === 'mismo_dia') {
        $badgeText  = 'RECORDATORIO · HOY ES SU CITA';
        $badgeBg    = '#fef3c7';
        $badgeColor = '#92400e';
        $headline   = '¡Hoy es su cita de admisión!';
        $intro      = "Estimado(a) <strong>{$ppffNom}</strong>, le recordamos que <strong>hoy {$fechaLarga}</strong> tiene programada la siguiente actividad del proceso de admisión:";
        $subject    = "Hoy es su cita: {$tipoInfo['titulo']} ({$horaFmt}) — Católica School";
    } elseif ($modo === '1_dia') {
        $badgeText  = 'RECORDATORIO · MAÑANA';
        $badgeBg    = '#dbeafe';
        $badgeColor = '#1e40af';
        $headline   = 'Recordatorio de cita para mañana';
        $intro      = "Estimado(a) <strong>{$ppffNom}</strong>, le recordamos que <strong>mañana {$fechaLarga}</strong> se llevará a cabo su cita programada en Católica School:";
        $subject    = "Recordatorio (Mañana): {$tipoInfo['titulo']} ({$fechaLarga}) — Católica School";
    } elseif ($modo === 'reprogramacion') {
        $badgeText  = 'CITA REPROGRAMADA';
        $badgeBg    = '#fef3c7';
        $badgeColor = '#92400e';
        $headline   = 'Su cita ha sido reprogramada';
        $intro      = "Estimado(a) <strong>{$ppffNom}</strong>, le confirmamos el nuevo horario asignado para la evaluación de admisión de <strong>{$postNom}</strong>:";
        $subject    = "Cita Reprogramada: {$tipoInfo['titulo']} ({$fechaLarga}) — Católica School";
    } else {
        $badgeText  = 'CITA CONFIRMADA';
        $badgeBg    = '#dcfce7';
        $badgeColor = '#166534';
        $headline   = '¡Su cita ha sido agendada!';
        $intro      = "Estimado(a) <strong>{$ppffNom}</strong>, nos complace confirmar los detalles de la cita programada dentro del proceso de admisión de <strong>{$postNom}</strong>:";
        $subject    = "Confirmación de Agenda: {$tipoInfo['titulo']} ({$fechaLarga}) — Católica School";
    }

    $notasHtml = '';
    if ($notas !== null && trim($notas) !== '') {
        $notasHtml = "
            <tr>
                <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:13px;width:36%;'>Indicaciones adicionales</td>
                <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:13px;font-weight:600;'>" . nl2br(htmlspecialchars(trim($notas))) . "</td>
            </tr>";
    }

    $html = "
    <!DOCTYPE html>
    <html lang='es'>
    <head><meta charset='UTF-8'></head>
    <body style='margin:0;padding:0;background-color:#f1f5f9;font-family:\"Segoe UI\",Arial,sans-serif;color:#0f172a;'>
        <table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background-color:#f1f5f9;padding:28px 14px;'>
            <tr>
                <td align='center'>
                    <table role='presentation' width='600' cellspacing='0' cellpadding='0' style='max-width:600px;width:100%;background-color:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 8px 24px rgba(15,23,42,0.06);'>
                        <tr>
                            <td style='background:linear-gradient(135deg,#0f3b8c 0%,#1155f0 100%);background-color:#1155f0;padding:24px 28px;text-align:center;'>
                                <div style='display:inline-block;background:#ffffff;padding:10px 20px;border-radius:12px;'>
                                    <img src='cid:catolica_logo' alt='Católica School' style='max-height:44px;width:auto;display:block;'>
                                </div>
                                <div style='color:#dbeafe;font-size:12px;letter-spacing:0.6px;margin-top:10px;text-transform:uppercase;font-weight:600;'>
                                    Proceso de Admisión Institucional
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td style='padding:28px;'>
                                <div style='margin-bottom:14px;'>
                                    <span style='display:inline-block;background-color:{$badgeBg};color:{$badgeColor};font-size:11px;font-weight:700;padding:5px 12px;border-radius:999px;letter-spacing:0.4px;'>
                                        {$badgeText}
                                    </span>
                                </div>
                                <h1 style='margin:0 0 12px;font-size:21px;line-height:1.3;color:#0f172a;font-weight:800;'>
                                    {$headline}
                                </h1>
                                <p style='margin:0 0 20px;font-size:14px;line-height:1.6;color:#334155;'>
                                    {$intro}
                                </p>

                                <table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;margin-bottom:20px;'>
                                    <tr>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:13px;width:36%;'>Actividad</td>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#1155f0;font-size:14px;font-weight:700;'>{$tipoInfo['titulo']}</td>
                                    </tr>
                                    <tr>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:13px;'>Fecha</td>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;font-weight:700;'>{$fechaLarga}</td>
                                    </tr>
                                    <tr>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:13px;'>Horario</td>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;font-weight:700;'>{$horaFmt}</td>
                                    </tr>
                                    <tr>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:13px;'>Postulante</td>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:13px;font-weight:600;'>{$postNom} ({$codigo})</td>
                                    </tr>
                                    <tr>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:13px;'>Nivel y Grado</td>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:13px;font-weight:600;'>{$nivel}</td>
                                    </tr>
                                    <tr>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:13px;'>Modalidad / Lugar</td>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:13px;font-weight:600;'>{$tipoInfo['lugar']}</td>
                                    </tr>
                                    {$notasHtml}
                                </table>

                                <div style='background-color:#eff6ff;border-left:4px solid #1155f0;border-radius:8px;padding:12px 14px;margin-bottom:20px;'>
                                    <div style='font-size:12px;font-weight:700;color:#1e3a8a;margin-bottom:4px;'>Recomendación importante</div>
                                    <div style='font-size:13px;line-height:1.5;color:#1e40af;'>{$tipoInfo['indicacion']}</div>
                                </div>

                                <p style='margin:0;font-size:13px;line-height:1.5;color:#64748b;'>
                                    Si necesita reprogramar o realizar alguna consulta, por favor comuníquese con su asesora de admisión indicando el código <strong>{$codigo}</strong>.
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <td style='background-color:#f8fafc;border-top:1px solid #e2e8f0;padding:16px 28px;text-align:center;font-size:12px;color:#64748b;'>
                                &copy; " . date('Y') . " <strong>Católica School</strong> · Sistema de Admisión<br>
                                Este es un mensaje automático, por favor no responda directamente a este correo.
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </body>
    </html>";

    return ['subject' => $subject, 'html' => $html];
}

/**
 * Envía el correo inmediato al apoderado/padres cuando se agenda o reprograma una cita.
 */
function enviarCorreoConfirmacionAgenda(PDO $pdo, int $postulacionId, string $tipoKey, string $estadoCita): array
{
    $stmt = $pdo->prepare(
        'SELECT id, codigo_seguimiento, asesora_id,
                postulante_nombres, postulante_apellidos, nivel_postulacion, grado_postulacion,
                ppff_nombres, ppff_apellidos, ppff_email, padre_email, madre_email, otro_apoderado_email,
                entrevista_centria_fecha, entrevista_centria_hora, entrevista_centria_hora_fin, entrevista_centria_notas,
                experiencia_examen_fecha, experiencia_examen_hora, experiencia_examen_hora_fin, experiencia_examen_notas
         FROM postulaciones WHERE id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $postulacionId]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['sent' => 0, 'status' => 'error'];
    }

    $isCentria = ($tipoKey === 'entrevista_centria');
    $fecha   = $row[$isCentria ? 'entrevista_centria_fecha' : 'experiencia_examen_fecha'] ?? null;
    $hora    = $row[$isCentria ? 'entrevista_centria_hora' : 'experiencia_examen_hora'] ?? null;
    $horaFin = $row[$isCentria ? 'entrevista_centria_hora_fin' : 'experiencia_examen_hora_fin'] ?? null;
    $notas   = $row[$isCentria ? 'entrevista_centria_notas' : 'experiencia_examen_notas'] ?? null;

    if (!$fecha) {
        return ['sent' => 0, 'status' => 'omitido'];
    }

    $emails = getFamiliaEmails($row);
    if (empty($emails)) {
        return ['sent' => 0, 'status' => 'sin_correo'];
    }

    $modo = ($estadoCita === 'reprogramada') ? 'reprogramacion' : 'confirmacion';
    $tpl  = buildAgendaEmailHtml($row, $tipoKey, $modo, $fecha, $hora, $horaFin, $notas);

    $insertLog = $pdo->prepare(
        'INSERT INTO recordatorios_log (postulacion_id, asesora_id, tipo_cita, fecha_cita, anticipacion, email_destino, estado_envio, detalle)
         VALUES (:pid, :aid, :tipo, :fecha, :ant, :email, :estado, :detalle)
         ON DUPLICATE KEY UPDATE email_destino = VALUES(email_destino), estado_envio = VALUES(estado_envio), detalle = VALUES(detalle)'
    );

    $lastStatus = 'pendiente_smtp';
    $sentCount = 0;
    foreach ($emails as $toEmail) {
        $res = sendSmtpHtmlEmail($toEmail, $tpl['subject'], $tpl['html']);
        $lastStatus = $res['status'];
        if ($res['status'] === 'enviado') {
            $sentCount++;
        }
    }

    $insertLog->execute([
        ':pid'     => $postulacionId,
        ':aid'     => $row['asesora_id'] ?: null,
        ':tipo'    => $tipoKey,
        ':fecha'   => $fecha,
        ':ant'     => 'confirmacion',
        ':email'   => implode(', ', $emails),
        ':estado'  => $lastStatus,
        ':detalle' => $sentCount > 0 ? "Confirmación enviada a {$sentCount} correo(s)" : 'SMTP pendiente o error',
    ]);

    return ['sent' => $sentCount, 'status' => $lastStatus];
}

/**
 * Busca citas próximas para enviar recordatorios automáticos a los padres/apoderado:
 * - '1_dia': cuando la cita es mañana (1 día antes).
 * - 'mismo_dia': cuando la cita es hoy (el mismo día).
 */
function procesarRecordatoriosProximos(PDO $pdo, ?int $onlyAsesoraId = null): array
{
    $hoyDate    = date('Y-m-d');
    $mananaDate = date('Y-m-d', strtotime('+1 day'));

    $whereAsesora = $onlyAsesoraId ? 'AND p.asesora_id = :only_asesora' : '';
    $sql = "SELECT
                p.id, p.codigo_seguimiento, p.asesora_id,
                p.postulante_nombres, p.postulante_apellidos,
                p.nivel_postulacion, p.grado_postulacion,
                p.ppff_nombres, p.ppff_apellidos, p.ppff_celular,
                p.ppff_email, p.padre_email, p.madre_email, p.otro_apoderado_email,
                p.entrevista_centria_fecha, p.entrevista_centria_hora, p.entrevista_centria_hora_fin, p.entrevista_centria_estado, p.entrevista_centria_notas,
                p.experiencia_examen_fecha, p.experiencia_examen_hora, p.experiencia_examen_hora_fin, p.experiencia_examen_estado, p.experiencia_examen_notas
            FROM postulaciones p
            WHERE p.estado NOT IN ('aprobado', 'rechazado', 'no_continua')
              AND (
                  (p.entrevista_centria_fecha IN ('{$hoyDate}', '{$mananaDate}') AND p.entrevista_centria_estado IN ('programada', 'reprogramada'))
                  OR (p.experiencia_examen_fecha IN ('{$hoyDate}', '{$mananaDate}') AND p.experiencia_examen_estado IN ('programada', 'reprogramada'))
              )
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
         ON DUPLICATE KEY UPDATE email_destino = VALUES(email_destino), estado_envio = VALUES(estado_envio), detalle = VALUES(detalle)'
    );

    $summary = ['enviados' => 0, 'pendientes_smtp' => 0, 'errores' => 0, 'omitidos' => 0];

    $tipos = [
        'entrevista_centria' => ['f' => 'entrevista_centria_fecha', 'h' => 'entrevista_centria_hora', 'hf' => 'entrevista_centria_hora_fin', 'e' => 'entrevista_centria_estado', 'n' => 'entrevista_centria_notas'],
        'experiencia_examen' => ['f' => 'experiencia_examen_fecha', 'h' => 'experiencia_examen_hora', 'hf' => 'experiencia_examen_hora_fin', 'e' => 'experiencia_examen_estado', 'n' => 'experiencia_examen_notas'],
    ];

    foreach ($rows as $row) {
        $emails = getFamiliaEmails($row);
        if (empty($emails)) {
            continue;
        }

        foreach ($tipos as $tipoKey => $meta) {
            $fecha   = $row[$meta['f']] ?? null;
            $hora    = $row[$meta['h']] ?? null;
            $horaFin = $row[$meta['hf']] ?? null;
            $est     = $row[$meta['e']] ?? 'pendiente';
            $notas   = $row[$meta['n']] ?? null;

            if (!$fecha || !in_array($est, ['programada', 'reprogramada'], true)) {
                continue;
            }

            if ($fecha === $hoyDate) {
                $anticipacion = 'mismo_dia';
            } elseif ($fecha === $mananaDate) {
                $anticipacion = '1_dia';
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

            $tpl = buildAgendaEmailHtml($row, $tipoKey, $anticipacion, $fecha, $hora, $horaFin, $notas);
            $lastStatus = 'pendiente_smtp';
            $lastDetail = '';

            foreach ($emails as $toEmail) {
                $res = sendSmtpHtmlEmail($toEmail, $tpl['subject'], $tpl['html']);
                $lastStatus = $res['status'];
                $lastDetail = $res['detail'];
                if ($res['status'] === 'enviado') {
                    $summary['enviados']++;
                } elseif ($res['status'] === 'pendiente_smtp') {
                    $summary['pendientes_smtp']++;
                } else {
                    $summary['errores']++;
                }
            }

            $insertLog->execute([
                ':pid'     => $row['id'],
                ':aid'     => $row['asesora_id'] ?: null,
                ':tipo'    => $tipoKey,
                ':fecha'   => $fecha,
                ':ant'     => $anticipacion,
                ':email'   => substr(implode(', ', $emails), 0, 150),
                ':estado'  => $lastStatus,
                ':detalle' => substr($lastDetail, 0, 250),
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

/**
 * Envía un correo institucional de agradecimiento y confirmación de recepción
 * a los padres/apoderado apenas envían el formulario de postulación.
 */
function enviarCorreoAgradecimientoPostulacion(PDO $pdo, int $postulacionId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, codigo_seguimiento, postulante_nombres, postulante_apellidos,
                nivel_postulacion, grado_postulacion, anio_lectivo,
                ppff_nombres, ppff_apellidos, ppff_email, padre_email, madre_email, otro_apoderado_email
         FROM postulaciones WHERE id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $postulacionId]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['sent' => 0, 'status' => 'error'];
    }

    $emails = getFamiliaEmails($row);
    if (empty($emails)) {
        return ['sent' => 0, 'status' => 'sin_correo'];
    }

    $postNom = htmlspecialchars(trim(($row['postulante_nombres'] ?? '') . ' ' . ($row['postulante_apellidos'] ?? '')));
    $ppffNom = htmlspecialchars(trim(($row['ppff_nombres'] ?? '') . ' ' . ($row['ppff_apellidos'] ?? '')));
    $codigo  = htmlspecialchars((string) ($row['codigo_seguimiento'] ?? ''));
    $nivel   = htmlspecialchars((string) ($row['nivel_postulacion'] ?? '') . ' - ' . (string) ($row['grado_postulacion'] ?? ''));
    $anio    = htmlspecialchars((string) ($row['anio_lectivo'] ?? '2027'));

    $subject = "¡Gracias por postular a Católica School! — Registro {$codigo}";
    $html = "
    <!DOCTYPE html>
    <html lang='es'>
    <head><meta charset='UTF-8'></head>
    <body style='margin:0;padding:0;background-color:#f1f5f9;font-family:\"Segoe UI\",Arial,sans-serif;color:#0f172a;'>
        <table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background-color:#f1f5f9;padding:28px 14px;'>
            <tr>
                <td align='center'>
                    <table role='presentation' width='600' cellspacing='0' cellpadding='0' style='max-width:600px;width:100%;background-color:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 8px 24px rgba(15,23,42,0.06);'>
                        <tr>
                            <td style='background:linear-gradient(135deg,#0f3b8c 0%,#1155f0 100%);background-color:#1155f0;padding:24px 28px;text-align:center;'>
                                <div style='display:inline-block;background:#ffffff;padding:10px 20px;border-radius:12px;'>
                                    <img src='cid:catolica_logo' alt='Católica School' style='max-height:44px;width:auto;display:block;'>
                                </div>
                                <div style='color:#dbeafe;font-size:12px;letter-spacing:0.6px;margin-top:10px;text-transform:uppercase;font-weight:600;'>
                                    Proceso de Admisión {$anio}
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td style='padding:28px;'>
                                <div style='margin-bottom:14px;'>
                                    <span style='display:inline-block;background-color:#dcfce7;color:#166534;font-size:11px;font-weight:700;padding:5px 12px;border-radius:999px;letter-spacing:0.4px;'>
                                        POSTULACIÓN RECIBIDA
                                    </span>
                                </div>
                                <h1 style='margin:0 0 12px;font-size:21px;line-height:1.3;color:#0f172a;font-weight:800;'>
                                    ¡Muchas gracias por elegir Católica School!
                                </h1>
                                <p style='margin:0 0 16px;font-size:14px;line-height:1.6;color:#334155;'>
                                    Estimado(a) <strong>{$ppffNom}</strong>, hemos recibido satisfactoriamente el formulario de postulación y la documentación adjunta de <strong>{$postNom}</strong>.
                                </p>

                                <table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;margin-bottom:20px;'>
                                    <tr>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:13px;width:36%;'>Código de seguimiento</td>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#1155f0;font-size:14px;font-weight:800;'>{$codigo}</td>
                                    </tr>
                                    <tr>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:13px;'>Postulante</td>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:13px;font-weight:600;'>{$postNom}</td>
                                    </tr>
                                    <tr>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:13px;'>Nivel y Grado</td>
                                        <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:13px;font-weight:600;'>{$nivel} ({$anio})</td>
                                    </tr>
                                    <tr>
                                        <td style='padding:10px 14px;color:#64748b;font-size:13px;'>Estado actual</td>
                                        <td style='padding:10px 14px;color:#0f172a;font-size:13px;font-weight:600;'>En revisión por nuestro equipo de admisión</td>
                                    </tr>
                                </table>

                                <div style='background-color:#eff6ff;border-left:4px solid #1155f0;border-radius:8px;padding:12px 14px;margin-bottom:20px;'>
                                    <div style='font-size:12px;font-weight:700;color:#1e3a8a;margin-bottom:4px;'>¿Qué sigue ahora?</div>
                                    <div style='font-size:13px;line-height:1.5;color:#1e40af;'>
                                        Nuestro equipo revisará el expediente enviado y, muy pronto, una asesora de admisión se pondrá en contacto con usted para coordinar y confirmar las fechas de su entrevista familiar y las siguientes etapas del proceso.
                                    </div>
                                </div>

                                <p style='margin:0;font-size:13px;line-height:1.5;color:#64748b;'>
                                    Por favor conserve su código <strong>{$codigo}</strong> para cualquier consulta futura.
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <td style='background-color:#f8fafc;border-top:1px solid #e2e8f0;padding:16px 28px;text-align:center;font-size:12px;color:#64748b;'>
                                &copy; " . date('Y') . " <strong>Católica School</strong> · Sistema de Admisión<br>
                                Este es un mensaje automático, por favor no responda directamente a este correo.
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </body>
    </html>";

    $sentCount = 0;
    $lastStatus = 'pendiente_smtp';
    foreach ($emails as $toEmail) {
        $res = sendSmtpHtmlEmail($toEmail, $subject, $html);
        $lastStatus = $res['status'];
        if ($res['status'] === 'enviado') {
            $sentCount++;
        }
    }

    return ['sent' => $sentCount, 'status' => $lastStatus];
}
