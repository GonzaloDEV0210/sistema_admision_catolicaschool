<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/database.php';

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function currentUser(): ?array
{
    startSecureSession();
    return $_SESSION['usuario'] ?? null;
}

function requireLogin(): array
{
    $user = currentUser();
    if (!$user) {
        header('Location: login.php');
        exit;
    }
    return $user;
}

function requireRole(array $allowedRoles): array
{
    $user = requireLogin();
    if (!in_array($user['rol'], $allowedRoles, true)) {
        http_response_code(403);
        $rolActual = htmlspecialchars(getRoleLabel($user['rol']));
        $nombreActual = htmlspecialchars($user['nombre_completo']);
        $home = htmlspecialchars(getHomeUrlForRole($user['rol']));
        echo "<!DOCTYPE html><html lang='es'><head><meta charset='UTF-8'><title>Acceso restringido</title></head>"
            . "<body style='font-family:Arial,sans-serif;background:#f4f7fc;padding:40px;'>"
            . "<div style='max-width:520px;margin:0 auto;background:#fff;border:1px solid #dce4f0;border-radius:14px;padding:24px;'>"
            . "<h2 style='margin-top:0;color:#dc2626;'>No tiene permisos para esta sección</h2>"
            . "<p>Actualmente tu navegador tiene la sesión iniciada como: <strong>{$nombreActual} ({$rolActual})</strong>.</p>"
            . "<p style='color:#5a677d;font-size:14px;'>Si probaste otro usuario en otra pestaña, la sesión del navegador cambió a ese usuario.</p>"
            . "<p style='margin-top:18px;'><a href='{$home}' style='margin-right:12px;'>Ir a mi panel</a> | <a href='logout.php' style='margin-left:12px;'>Cerrar sesión y cambiar de cuenta</a></p>"
            . "</div></body></html>";
        exit;
    }
    return $user;
}

function isSuperAdmin(array $user): bool
{
    return ($user['rol'] ?? '') === 'super_admin';
}

function isJefa(array $user): bool
{
    return ($user['rol'] ?? '') === 'jefa';
}

function isAsesora(array $user): bool
{
    return ($user['rol'] ?? '') === 'asesora';
}

function isCentria(array $user): bool
{
    return ($user['rol'] ?? '') === 'centria';
}

function isPsicologoCentria(array $user): bool
{
    return ($user['rol'] ?? '') === 'psicologo_centria';
}

function isCobranzas(array $user): bool
{
    return ($user['rol'] ?? '') === 'cobranzas';
}

function getHomeUrlForRole(string $rol): string
{
    return match ($rol) {
        'centria', 'psicologo_centria' => 'centria_panel.php',
        'cobranzas'                    => 'cobranzas_panel.php',
        default                        => 'panel.php',
    };
}

/**
 * La Jefa de Admisión solo puede revisar y verificar (solo lectura).
 * La Asesora puede gestionar el estado de sus propios postulantes.
 * El Super Admin tiene permiso para todo.
 */
function canManagePostulacion(array $user, array $postulacion): bool
{
    if (isSuperAdmin($user)) {
        return true;
    }
    if (isAsesora($user)) {
        return (int) ($postulacion['asesora_id'] ?? 0) === (int) $user['id'];
    }
    return false;
}

function csrfToken(): string
{
    startSecureSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(?string $token): bool
{
    startSecureSession();
    if (empty($_SESSION['csrf_token']) || !$token) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function getBaseUrl(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $scriptDir = rtrim($scriptDir, '/');
    return "{$scheme}://{$host}{$scriptDir}";
}

function getRoleLabel(string $rol): string
{
    return match ($rol) {
        'super_admin'       => 'Super Administrador',
        'jefa'              => 'Jefa de Admisión',
        'asesora'           => 'Asesora de Admisión',
        'centria'           => 'Gestora Centria',
        'psicologo_centria' => 'Psicólogo Centria',
        'cobranzas'         => 'Cobranzas',
        default             => $rol,
    };
}

function getEstadoMeta(string $estado): array
{
    return match ($estado) {
        'pendiente_revision'  => ['label' => 'Pendiente de revisión', 'class' => 'badge-pending'],
        'en_proceso'          => ['label' => 'En proceso',            'class' => 'badge-process'],
        'observado'           => ['label' => 'Observado',             'class' => 'badge-observed'],
        'evaluacion_completa' => ['label' => 'Evaluación completa',   'class' => 'badge-eval-done'],
        'aprobado'            => ['label' => 'Aprobado',              'class' => 'badge-approved'],
        'rechazado'           => ['label' => 'Rechazado',             'class' => 'badge-rejected'],
        default               => ['label' => $estado,                 'class' => 'badge-pending'],
    };
}

/**
 * Calcula automáticamente el estado general según el avance de las citas.
 * No sobreescribe decisiones finales ('aprobado' o 'rechazado').
 */
function calcularEstadoAutomatico(array $p): string
{
    $actual = (string) ($p['estado'] ?? 'pendiente_revision');
    if (in_array($actual, ['aprobado', 'rechazado'], true)) {
        return $actual;
    }

    $flujo = getFlujoPorGrado((string) $p['nivel_postulacion'], (string) $p['grado_postulacion']);

    $ecEst = (string) ($p['entrevista_centria_estado'] ?? 'pendiente');
    $eeEst = (string) ($p['experiencia_examen_estado'] ?? 'pendiente');

    $estadosRelevantes = [$ecEst];
    if ($flujo['requiere_experiencia_examen']) {
        $estadosRelevantes[] = $eeEst;
    }

    // 1. Si alguna etapa tiene incidencia -> Observado
    foreach ($estadosRelevantes as $est) {
        if (in_array($est, ['no_asistio', 'reprogramada'], true)) {
            return 'observado';
        }
    }

    // 2. Si todas las etapas según el grado están realizadas -> Evaluación completa
    $todasRealizadas = ($ecEst === 'realizada');
    if ($flujo['requiere_experiencia_examen']) {
        $todasRealizadas = $todasRealizadas && ($eeEst === 'realizada');
    }
    if ($todasRealizadas) {
        return 'evaluacion_completa';
    }

    // 3. Si al menos hay una fecha o cita programada/realizada -> En proceso
    $tieneAvance = !empty($p['entrevista_centria_fecha'])
        || ($flujo['requiere_experiencia_examen'] && !empty($p['experiencia_examen_fecha']));

    foreach ($estadosRelevantes as $est) {
        if (in_array($est, ['programada', 'realizada'], true)) {
            $tieneAvance = true;
            break;
        }
    }

    return $tieneAvance ? 'en_proceso' : 'pendiente_revision';
}

function getDocTypeLabel(string $tipo): string
{
    return match ($tipo) {
        'doc_dni_ppff'             => 'Copia del DNI de los padres o apoderados',
        'doc_dni_postulante'       => 'Copia del DNI del postulante',
        'doc_historial_crediticio' => 'Reporte de historial crediticio',
        'doc_libreta_notas'        => 'Libreta de notas',
        'doc_informe_conducta'     => 'Informe de conducta',
        'doc_constancia_siagie'    => 'Constancia de matrícula SIAGIE',
        'doc_no_adeudo'            => 'Carta o constancia de no adeudo',
        'doc_boletas_pago'         => 'Últimas tres boletas de pago (Planilla)',
        'doc_rxh'                  => 'Recibos por honorarios (RXH)',
        'doc_sustento_economico'   => 'Sustento económico adicional',
        default                    => $tipo,
    };
}

/**
 * Determina el flujo de entrevista y evaluación según el grado del postulante:
 * - 3 años a 1er grado: Entrevista solo a la familia (Centria)
 * - 2do grado a 11mo grado: Entrevista a la familia y al postulante (Centria) + Experiencia en aula y examen de conocimientos
 */
function getFlujoPorGrado(string $nivel, string $grado): array
{
    $esInicialA1ro = ($nivel === 'Inicial') || ($nivel === 'Primaria' && $grado === '1° Primaria');

    if ($esInicialA1ro) {
        return [
            'rango'                       => '3 años a 1er grado',
            'tipo_entrevista'             => 'Entrevista solo a la familia',
            'requiere_experiencia_examen' => false,
        ];
    }

    return [
        'rango'                       => '2do grado a 11mo grado',
        'tipo_entrevista'             => 'Entrevista a la familia y al postulante',
        'requiere_experiencia_examen' => true,
    ];
}

function getCitaEstadoMeta(string $estado): array
{
    return match ($estado) {
        'pendiente'    => ['label' => 'Pendiente de agendar', 'class' => 'badge-pending'],
        'programada'   => ['label' => 'Programada',           'class' => 'badge-process'],
        'realizada'    => ['label' => 'Realizada',            'class' => 'badge-approved'],
        'reprogramada' => ['label' => 'Reprogramada',         'class' => 'badge-observed'],
        'no_asistio'   => ['label' => 'No asistió',           'class' => 'badge-rejected'],
        default        => ['label' => $estado,                'class' => 'badge-pending'],
    };
}

function formatFechaHora(?string $fecha, ?string $hora, ?string $horaFin = null): string
{
    if (!$fecha) {
        return 'Sin agendar';
    }
    $f = date('d/m/Y', strtotime($fecha));
    if ($hora) {
        $ini = date('H:i', strtotime($hora));
        if ($horaFin) {
            return $f . ' ' . $ini . ' - ' . date('H:i', strtotime($horaFin));
        }
        return $f . ' ' . $ini;
    }
    return $f;
}

/**
 * Devuelve lista de horarios cada 30 minutos (ej. 08:00, 08:30, ..., 18:00).
 */
function getMediaHoraSlots(string $inicio = '08:00', string $fin = '18:00'): array
{
    $slots = [];
    $cur = strtotime("2000-01-01 {$inicio}");
    $end = strtotime("2000-01-01 {$fin}");
    while ($cur <= $end) {
        $slots[] = date('H:i', $cur);
        $cur = strtotime('+30 minutes', $cur);
    }
    return $slots;
}

function normalizeTimeStr(?string $t): ?string
{
    if ($t === null || trim($t) === '') {
        return null;
    }
    $t = trim($t);
    return strlen($t) === 5 ? $t . ':00' : $t;
}

function defaultEndTime(string $startNorm): string
{
    return date('H:i:s', strtotime("2000-01-01 {$startNorm} +30 minutes"));
}

function timeRangesOverlap(string $s1, string $e1, string $s2, string $e2): bool
{
    return $s1 < $e2 && $e1 > $s2;
}

/**
 * Cifra una contraseña con AES-256-CBC para que el Super Admin pueda consultarla.
 */
function encryptVisiblePassword(string $plain): string
{
    $key = hash('sha256', defined('APP_CIPHER_KEY') ? APP_CIPHER_KEY : 'catolica_default_key', true);
    $iv  = random_bytes(16);
    $enc = openssl_encrypt($plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv . ($enc !== false ? $enc : ''));
}

/**
 * Descifra una contraseña almacenada para mostrarla al Super Admin.
 */
function decryptVisiblePassword(?string $stored): ?string
{
    if (!$stored) {
        return null;
    }
    $raw = base64_decode($stored, true);
    if ($raw === false || strlen($raw) < 17) {
        return null;
    }
    $key = hash('sha256', defined('APP_CIPHER_KEY') ? APP_CIPHER_KEY : 'catolica_default_key', true);
    $iv  = substr($raw, 0, 16);
    $enc = substr($raw, 16);
    $dec = openssl_decrypt($enc, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    return $dec !== false ? $dec : null;
}

/**
 * Devuelve la lista de psicólogos activos (Nicole Ismodes + psicólogos Centria)
 * indicando para cada uno si está disponible u ocupado por traslape de horario en [hora, horaFin).
 */
function getPsicologosDisponibilidadParaSlot(PDO $pdo, ?string $fecha, ?string $hora, ?string $horaFin = null, int $ignorePostulacionId = 0): array
{
    $psicologos = $pdo->query(
        "SELECT id, nombre_completo, rol
         FROM usuarios
         WHERE rol IN ('centria', 'psicologo_centria') AND activo = 1
         ORDER BY FIELD(rol, 'centria', 'psicologo_centria'), nombre_completo ASC"
    )->fetchAll();

    if (!$fecha) {
        foreach ($psicologos as &$psi) {
            $psi['disponible'] = true;
            $psi['motivo_ocupado'] = '';
        }
        return $psicologos;
    }

    $horaIniNorm = normalizeTimeStr($hora);
    $horaFinNorm = normalizeTimeStr($horaFin);
    if ($horaIniNorm !== null && ($horaFinNorm === null || $horaFinNorm <= $horaIniNorm)) {
        $horaFinNorm = defaultEndTime($horaIniNorm);
    }

    // Bloqueos generales o por psicólogo en esa fecha
    $stmtBloq = $pdo->prepare('SELECT psicologo_id, hora, hora_fin, motivo FROM centria_bloqueos WHERE fecha = :fecha');
    $stmtBloq->execute([':fecha' => $fecha]);
    $bloqueos = $stmtBloq->fetchAll();

    $bloqueoGeneral = null;
    $bloqueosPorPsi = [];
    foreach ($bloqueos as $b) {
        $bIni = $b['hora'];
        $bFin = $b['hora_fin'] ?: ($bIni ? defaultEndTime($bIni) : null);

        $aplica = false;
        if ($bIni === null) {
            $aplica = true; // Todo el día
        } elseif ($horaIniNorm !== null && timeRangesOverlap($horaIniNorm, $horaFinNorm, $bIni, $bFin)) {
            $aplica = true;
        }

        if (!$aplica) {
            continue;
        }

        if ($b['psicologo_id'] === null) {
            $bloqueoGeneral = $b['motivo'] ?: 'Bloqueado por Centria';
        } else {
            $bloqueosPorPsi[(int) $b['psicologo_id']] = $b['motivo'] ?: 'Cliente interno Centria';
        }
    }

    // Citas de postulantes ya asignadas en esa fecha con traslape de horario
    $ocupadosPost = [];
    if ($horaIniNorm !== null) {
        $stmtOc = $pdo->prepare(
            "SELECT centria_psicologo_id, codigo_seguimiento, entrevista_centria_hora, entrevista_centria_hora_fin
             FROM postulaciones
             WHERE entrevista_centria_fecha = :fecha
               AND entrevista_centria_hora IS NOT NULL
               AND entrevista_centria_estado != 'no_asistio'
               AND centria_psicologo_id IS NOT NULL
               AND id != :ignore_id"
        );
        $stmtOc->execute([':fecha' => $fecha, ':ignore_id' => $ignorePostulacionId]);
        foreach ($stmtOc->fetchAll() as $oc) {
            $cIni = $oc['entrevista_centria_hora'];
            $cFin = $oc['entrevista_centria_hora_fin'] ?: defaultEndTime($cIni);
            if (timeRangesOverlap($horaIniNorm, $horaFinNorm, $cIni, $cFin)) {
                $ocupadosPost[(int) $oc['centria_psicologo_id']] = 'Postulante ' . $oc['codigo_seguimiento'];
            }
        }
    }

    foreach ($psicologos as &$psi) {
        $pid = (int) $psi['id'];
        if ($bloqueoGeneral !== null) {
            $psi['disponible'] = false;
            $psi['motivo_ocupado'] = $bloqueoGeneral;
        } elseif (isset($bloqueosPorPsi[$pid])) {
            $psi['disponible'] = false;
            $psi['motivo_ocupado'] = $bloqueosPorPsi[$pid];
        } elseif (isset($ocupadosPost[$pid])) {
            $psi['disponible'] = false;
            $psi['motivo_ocupado'] = $ocupadosPost[$pid];
        } else {
            $psi['disponible'] = true;
            $psi['motivo_ocupado'] = '';
        }
    }

    return $psicologos;
}

/**
 * Verifica si un rango horario [hora, horaFin) en Centria está disponible, copado o bloqueado.
 */
function checkCentriaSlotAvailability(PDO $pdo, string $fecha, ?string $hora, ?string $horaFin = null, ?int $ignorePostulacionId = null): array
{
    $horaIniNorm = normalizeTimeStr($hora);
    $horaFinNorm = normalizeTimeStr($horaFin);
    if ($horaIniNorm !== null && ($horaFinNorm === null || $horaFinNorm <= $horaIniNorm)) {
        $horaFinNorm = defaultEndTime($horaIniNorm);
    }

    // 1. Verificar bloqueos generales (psicologo_id IS NULL)
    $stmtBloq = $pdo->prepare(
        'SELECT hora, hora_fin, motivo FROM centria_bloqueos WHERE psicologo_id IS NULL AND fecha = :fecha'
    );
    $stmtBloq->execute([':fecha' => $fecha]);
    foreach ($stmtBloq->fetchAll() as $b) {
        $bIni = $b['hora'];
        $bFin = $b['hora_fin'] ?: ($bIni ? defaultEndTime($bIni) : null);
        if ($bIni === null || ($horaIniNorm !== null && timeRangesOverlap($horaIniNorm, $horaFinNorm, $bIni, $bFin))) {
            $motivo = trim((string) ($b['motivo'] ?? ''));
            return [
                'available'        => false,
                'status'           => 'bloqueado',
                'reason'           => 'Horario bloqueado por Centria' . ($motivo !== '' ? " ({$motivo})" : '.'),
                'total_psicologos' => 0,
                'ocupados'         => 0,
                'libres'           => 0,
            ];
        }
    }

    // 2. Evaluar disponibilidad real contando psicólogos ocupados por postulantes O clientes internos
    $lista = getPsicologosDisponibilidadParaSlot($pdo, $fecha, $horaIniNorm, $horaFinNorm, (int) ($ignorePostulacionId ?? 0));
    $totalPsicologos = count($lista);
    $libres = 0;
    foreach ($lista as $psi) {
        if ($psi['disponible']) {
            $libres++;
        }
    }

    // Además, considerar entrevistas sin psicólogo aún asignado con traslape
    $sinAsignar = 0;
    if ($horaIniNorm !== null) {
        $sqlSin = "SELECT entrevista_centria_hora, entrevista_centria_hora_fin
                   FROM postulaciones
                   WHERE entrevista_centria_fecha = :fecha
                     AND entrevista_centria_hora IS NOT NULL
                     AND entrevista_centria_estado != 'no_asistio'
                     AND centria_psicologo_id IS NULL";
        $pSin = [':fecha' => $fecha];
        if ($ignorePostulacionId !== null && $ignorePostulacionId > 0) {
            $sqlSin .= ' AND id != :ignore_id';
            $pSin[':ignore_id'] = $ignorePostulacionId;
        }
        $stmtSin = $pdo->prepare($sqlSin);
        $stmtSin->execute($pSin);
        foreach ($stmtSin->fetchAll() as $sRow) {
            $sIni = $sRow['entrevista_centria_hora'];
            $sFin = $sRow['entrevista_centria_hora_fin'] ?: defaultEndTime($sIni);
            if (timeRangesOverlap($horaIniNorm, $horaFinNorm, $sIni, $sFin)) {
                $sinAsignar++;
            }
        }
    }

    $libresReales = max(0, $libres - $sinAsignar);
    $ocupados = max(0, $totalPsicologos - $libresReales);

    if ($horaIniNorm !== null && $libresReales <= 0) {
        return [
            'available'        => false,
            'status'           => 'copado',
            'reason'           => 'Todos los psicólogos de Centria están copados en ese horario.',
            'total_psicologos' => $totalPsicologos,
            'ocupados'         => $ocupados,
            'libres'           => 0,
        ];
    }

    return [
        'available'        => true,
        'status'           => 'disponible',
        'reason'           => "{$libresReales} de {$totalPsicologos} cupo(s) disponible(s).",
        'total_psicologos' => $totalPsicologos,
        'ocupados'         => $ocupados,
        'libres'           => $libresReales,
    ];
}
