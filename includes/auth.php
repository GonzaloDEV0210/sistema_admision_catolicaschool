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

function isCobranzas(array $user): bool
{
    return ($user['rol'] ?? '') === 'cobranzas';
}

function getHomeUrlForRole(string $rol): string
{
    return match ($rol) {
        'centria'   => 'centria_panel.php',
        'cobranzas' => 'cobranzas_panel.php',
        default     => 'panel.php',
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
        'super_admin' => 'Super Administrador',
        'jefa'        => 'Jefa de Admisión',
        'asesora'     => 'Asesora de Admisión',
        'centria'     => 'Centria',
        'cobranzas'   => 'Cobranzas',
        default       => $rol,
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

    $vgEst = (string) ($p['visita_guiada_estado'] ?? 'pendiente');
    $ecEst = (string) ($p['entrevista_centria_estado'] ?? 'pendiente');
    $eeEst = (string) ($p['experiencia_examen_estado'] ?? 'pendiente');

    $estadosRelevantes = [$vgEst, $ecEst];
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
    $todasRealizadas = ($vgEst === 'realizada' && $ecEst === 'realizada');
    if ($flujo['requiere_experiencia_examen']) {
        $todasRealizadas = $todasRealizadas && ($eeEst === 'realizada');
    }
    if ($todasRealizadas) {
        return 'evaluacion_completa';
    }

    // 3. Si al menos hay una fecha o cita programada/realizada -> En proceso
    $tieneAvance = !empty($p['visita_guiada_fecha'])
        || !empty($p['entrevista_centria_fecha'])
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

function formatFechaHora(?string $fecha, ?string $hora): string
{
    if (!$fecha) {
        return 'Sin agendar';
    }
    $f = date('d/m/Y', strtotime($fecha));
    if ($hora) {
        return $f . ' ' . date('H:i', strtotime($hora));
    }
    return $f;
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
