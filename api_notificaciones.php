<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/includes/auth.php';

$user = currentUser();
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'No autenticado.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = getDbConnection();
$userId = (int) $user['id'];

// Marcar una o todas las notificaciones como leídas
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $body = json_decode($raw ?: '[]', true);
    if (!is_array($body)) {
        $body = $_POST;
    }

    $action = (string) ($body['action'] ?? '');
    $ins = $pdo->prepare('INSERT IGNORE INTO notificaciones_leidas (usuario_id, notif_key) VALUES (:uid, :k)');

    if ($action === 'mark_read' && !empty($body['notif_key'])) {
        $key = substr(trim((string) $body['notif_key']), 0, 120);
        if ($key !== '') {
            $ins->execute([':uid' => $userId, ':k' => $key]);
        }
    } elseif ($action === 'mark_all_read' && !empty($body['keys']) && is_array($body['keys'])) {
        foreach ($body['keys'] as $kRaw) {
            $key = substr(trim((string) $kRaw), 0, 120);
            if ($key !== '') {
                $ins->execute([':uid' => $userId, ':k' => $key]);
            }
        }
    }
}

$nowTs = time();
$items = [];

$addCitaNotif = static function (array $row, string $tipoKey, string $tipoLabel, ?string $fecha, ?string $hora, ?string $horaFin, string $estado, string $url) use ($nowTs, &$items): void {
    if (!$fecha || !in_array($estado, ['programada', 'reprogramada'], true)) {
        return;
    }
    $horaEf = $hora ?: '08:00:00';
    $citaTs = strtotime("{$fecha} {$horaEf}");
    if ($citaTs === false) {
        return;
    }
    $diff = $citaTs - $nowTs;
    if ($diff <= 0 || $diff > 172800) {
        return;
    }

    $esUrgente = $diff <= 7200;
    $antKey = $esUrgente ? '2h' : '2d';
    $tag = $esUrgente ? 'EN 2 HORAS' : 'PRÓXIMOS 2 DÍAS';
    $level = $esUrgente ? 'urgent' : 'warning';

    $fechaFmt = date('d/m/Y', strtotime($fecha));
    $horaFmt = $hora
        ? ('De ' . date('H:i', strtotime($hora)) . ($horaFin ? ' a ' . date('H:i', strtotime($horaFin)) : ''))
        : 'Hora por definir';

    $items[] = [
        'key'       => "cita_{$row['id']}_{$tipoKey}_{$fecha}_{$antKey}",
        'level'     => $level,
        'tag'       => $tag,
        'title'     => "{$tipoLabel}: {$row['postulante_nombres']} {$row['postulante_apellidos']}",
        'desc'      => "{$fechaFmt} · {$horaFmt} ({$row['codigo_seguimiento']})",
        'fecha_fmt' => "{$fechaFmt} " . ($hora ? substr($hora, 0, 5) : ''),
        'url'       => $url,
        'sort_ts'   => $citaTs,
    ];
};

if (isAsesora($user) || isJefa($user) || isSuperAdmin($user)) {
    $where = isAsesora($user) ? 'AND p.asesora_id = :aid' : '';
    $stmt = $pdo->prepare(
        "SELECT p.id, p.codigo_seguimiento, p.postulante_nombres, p.postulante_apellidos,
                p.entrevista_centria_fecha, p.entrevista_centria_hora, p.entrevista_centria_hora_fin, p.entrevista_centria_estado,
                p.experiencia_examen_fecha, p.experiencia_examen_hora, p.experiencia_examen_hora_fin, p.experiencia_examen_estado
         FROM postulaciones p
         WHERE p.estado NOT IN ('aprobado', 'rechazado') {$where}"
    );
    if (isAsesora($user)) {
        $stmt->execute([':aid' => $userId]);
    } else {
        $stmt->execute();
    }
    foreach ($stmt->fetchAll() as $r) {
        $url = 'postulacion_detalle.php?id=' . (int) $r['id'];
        $addCitaNotif($r, 'ec', 'Entrevista Centria', $r['entrevista_centria_fecha'], $r['entrevista_centria_hora'], $r['entrevista_centria_hora_fin'], (string) $r['entrevista_centria_estado'], $url);
        $addCitaNotif($r, 'ee', 'Experiencia / Examen', $r['experiencia_examen_fecha'], $r['experiencia_examen_hora'], $r['experiencia_examen_hora_fin'], (string) $r['experiencia_examen_estado'], $url);
    }
}

if (isCentria($user) || isPsicologoCentria($user)) {
    $wherePsi = isPsicologoCentria($user) ? 'AND p.centria_psicologo_id = :pid' : '';
    $stmtC = $pdo->prepare(
        "SELECT p.id, p.codigo_seguimiento, p.postulante_nombres, p.postulante_apellidos,
                p.entrevista_centria_fecha, p.entrevista_centria_hora, p.entrevista_centria_hora_fin,
                p.entrevista_centria_estado, p.centria_psicologo_id
         FROM postulaciones p
         WHERE p.entrevista_centria_fecha IS NOT NULL {$wherePsi}"
    );
    if (isPsicologoCentria($user)) {
        $stmtC->execute([':pid' => $userId]);
    } else {
        $stmtC->execute();
    }
    foreach ($stmtC->fetchAll() as $r) {
        $addCitaNotif($r, 'ec', 'Entrevista Centria', $r['entrevista_centria_fecha'], $r['entrevista_centria_hora'], $r['entrevista_centria_hora_fin'], (string) $r['entrevista_centria_estado'], 'centria_panel.php');

        if (isCentria($user) && empty($r['centria_psicologo_id']) && $r['entrevista_centria_estado'] !== 'realizada') {
            $fFmt = date('d/m/Y', strtotime((string) $r['entrevista_centria_fecha']));
            $hFmt = $r['entrevista_centria_hora'] ? substr((string) $r['entrevista_centria_hora'], 0, 5) : '';
            $items[] = [
                'key'       => "unassigned_{$r['id']}",
                'level'     => 'info',
                'tag'       => 'POR ASIGNAR',
                'title'     => "Sin psicólogo: {$r['postulante_nombres']} {$r['postulante_apellidos']}",
                'desc'      => "{$fFmt}" . ($hFmt !== '' ? " · {$hFmt}" : '') . " ({$r['codigo_seguimiento']})",
                'fecha_fmt' => trim("{$fFmt} {$hFmt}"),
                'url'       => 'centria_panel.php',
                'sort_ts'   => strtotime((string) $r['entrevista_centria_fecha']),
            ];
        }
    }
}

if (isCobranzas($user)) {
    $stmtCob = $pdo->query(
        "SELECT p.id, p.codigo_seguimiento, p.postulante_nombres, p.postulante_apellidos, p.created_at
         FROM postulaciones p
         LEFT JOIN cobranzas_evaluaciones ce ON ce.postulacion_id = p.id
         WHERE ce.id IS NULL
         ORDER BY p.created_at DESC
         LIMIT 15"
    );
    foreach ($stmtCob->fetchAll() as $r) {
        $fFmt = date('d/m/Y H:i', strtotime((string) $r['created_at']));
        $items[] = [
            'key'       => "cob_{$r['id']}",
            'level'     => 'info',
            'tag'       => 'POR EVALUAR',
            'title'     => "Evaluación financiera: {$r['postulante_nombres']} {$r['postulante_apellidos']}",
            'desc'      => "Código {$r['codigo_seguimiento']} · Registrado el {$fFmt}",
            'fecha_fmt' => $fFmt,
            'url'       => 'cobranzas_ficha.php?id=' . (int) $r['id'],
            'sort_ts'   => strtotime((string) $r['created_at']),
        ];
    }
}

if (isPedagogico($user)) {
    $nivelPed = getPedagogicoNivelForRole($user['rol']);
    $sqlPed = "SELECT p.id, p.codigo_seguimiento, p.postulante_nombres, p.postulante_apellidos,
                      p.experiencia_examen_fecha, p.experiencia_examen_hora, p.experiencia_examen_hora_fin,
                      p.experiencia_examen_estado, p.created_at
               FROM postulaciones p
               LEFT JOIN pedagogico_evaluaciones pe ON pe.postulacion_id = p.id
               WHERE pe.id IS NULL
                 AND p.experiencia_examen_fecha IS NOT NULL";
    $pedParams = [];
    if ($nivelPed !== null) {
        $sqlPed .= ' AND p.nivel_postulacion = :nivel_ped';
        $pedParams[':nivel_ped'] = $nivelPed;
    }
    $sqlPed .= ' ORDER BY p.experiencia_examen_fecha ASC, p.created_at DESC LIMIT 20';
    $stmtPed = $pdo->prepare($sqlPed);
    $stmtPed->execute($pedParams);
    foreach ($stmtPed->fetchAll() as $r) {
        $addCitaNotif(
            $r,
            'ee',
            'Experiencia / Examen',
            $r['experiencia_examen_fecha'],
            $r['experiencia_examen_hora'],
            $r['experiencia_examen_hora_fin'],
            (string) $r['experiencia_examen_estado'],
            'pedagogico_ficha.php?id=' . (int) $r['id']
        );
    }
}

if (isComiteMember($user)) {
    $mRol = isDirectorPedagogico($user) ? 'director_pedagogico' : (isJefa($user) ? 'jefa' : 'coordinadora_nivel');
    $nivelCom = getPedagogicoNivelForRole($user['rol']);
    $sqlCom = "SELECT p.id, p.codigo_seguimiento, p.postulante_nombres, p.postulante_apellidos, p.nivel_postulacion, p.updated_at
               FROM postulaciones p
               WHERE p.estado = 'comite_admision'
                 AND NOT EXISTS (
                     SELECT 1 FROM comite_votos cv WHERE cv.postulacion_id = p.id AND cv.miembro_rol = :mrol
                 )";
    $comParams = [':mrol' => $mRol];
    if ($nivelCom !== null) {
        $sqlCom .= ' AND p.nivel_postulacion = :niv';
        $comParams[':niv'] = $nivelCom;
    }
    $sqlCom .= ' ORDER BY p.updated_at DESC LIMIT 20';
    $stmtCom = $pdo->prepare($sqlCom);
    $stmtCom->execute($comParams);
    foreach ($stmtCom->fetchAll() as $r) {
        $fFmt = date('d/m/Y H:i', strtotime((string) $r['updated_at']));
        $items[] = [
            'key'       => "comite_{$r['id']}_{$mRol}",
            'level'     => 'warning',
            'tag'       => 'COMITÉ DE ADMISIÓN',
            'title'     => "Voto pendiente: {$r['postulante_nombres']} {$r['postulante_apellidos']}",
            'desc'      => "{$r['nivel_postulacion']} · {$r['codigo_seguimiento']}",
            'fecha_fmt' => $fFmt,
            'url'       => 'comite_admision.php',
            'sort_ts'   => strtotime((string) $r['updated_at']),
        ];
    }
}

// Cruzar con notificaciones ya leídas por este usuario
$stmtRead = $pdo->prepare('SELECT notif_key, leida_at FROM notificaciones_leidas WHERE usuario_id = :uid');
$stmtRead->execute([':uid' => $userId]);
$readMap = [];
foreach ($stmtRead->fetchAll() as $rr) {
    $readMap[$rr['notif_key']] = $rr['leida_at'];
}

$unreadCount = 0;
foreach ($items as &$it) {
    $k = $it['key'];
    $it['leida'] = isset($readMap[$k]);
    $it['leida_at'] = isset($readMap[$k]) ? date('d/m/Y H:i', strtotime($readMap[$k])) : null;
    $it['leida_ts'] = isset($readMap[$k]) ? strtotime($readMap[$k]) : 0;
    if (!$it['leida']) {
        $unreadCount++;
    }
}
unset($it);

// Ordenar: 1) Nuevas (sin leer) arriba por fecha más próxima, 2) Leídas abajo por más reciente
usort($items, static function (array $a, array $b): int {
    if ($a['leida'] !== $b['leida']) {
        return $a['leida'] ? 1 : -1;
    }
    if (!$a['leida']) {
        return ($a['sort_ts'] ?? 0) <=> ($b['sort_ts'] ?? 0);
    }
    return ($b['leida_ts'] ?? 0) <=> ($a['leida_ts'] ?? 0);
});

echo json_encode([
    'ok'           => true,
    'unread_count' => $unreadCount,
    'total_count'  => count($items),
    'items'        => $items,
], JSON_UNESCAPED_UNICODE);
