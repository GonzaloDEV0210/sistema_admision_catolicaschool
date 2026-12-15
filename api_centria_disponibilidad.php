<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/includes/auth.php';

$user = currentUser();
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Sesión expirada.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$fecha    = trim((string) ($_GET['fecha'] ?? ''));
$hora     = trim((string) ($_GET['hora'] ?? ''));
$horaFin  = trim((string) ($_GET['hora_fin'] ?? ''));
$ignoreId = (int) ($_GET['ignore_id'] ?? 0);

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Fecha inválida.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = getDbConnection();
$holiday = getHolidayInfo($pdo, $fecha);
$slotsInicio = getMediaHoraSlots('08:00', '17:45');
$slots = [];

foreach ($slotsInicio as $h) {
    $hFin = substr(defaultEndTime($h . ':00'), 0, 5);
    $info = checkCentriaSlotAvailability($pdo, $fecha, $h, $hFin, $ignoreId > 0 ? $ignoreId : null);
    $slots[] = [
        'hora'             => $h,
        'hora_fin'         => $hFin,
        'status'           => $info['status'],
        'available'        => $info['available'],
        'libres'           => $info['libres'],
        'total_psicologos' => $info['total_psicologos'],
        'reason'           => $info['reason'],
    ];
}

$rangeCheck = null;
if ($hora !== '') {
    $rangeCheck = checkCentriaSlotAvailability(
        $pdo,
        $fecha,
        $hora,
        $horaFin !== '' ? $horaFin : null,
        $ignoreId > 0 ? $ignoreId : null
    );
}

$psicologos = null;
if (isCentria($user) || isSuperAdmin($user)) {
    $psicologos = getPsicologosDisponibilidadParaSlot(
        $pdo,
        $fecha,
        $hora !== '' ? $hora : null,
        $horaFin !== '' ? $horaFin : null,
        $ignoreId
    );
}

$payload = [
    'ok'          => true,
    'fecha'       => $fecha,
    'holiday'     => $holiday,
    'slots'       => $slots,
    'range_check' => $rangeCheck,
];
if ($psicologos !== null) {
    $payload['psicologos'] = $psicologos;
}

echo json_encode($payload, JSON_UNESCAPED_UNICODE);
