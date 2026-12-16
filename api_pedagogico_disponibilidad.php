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

$fecha = trim((string) ($_GET['fecha'] ?? ''));
$nivel = trim((string) ($_GET['nivel'] ?? 'Primaria'));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Fecha inválida.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!in_array($nivel, ['Inicial', 'Primaria', 'Secundaria'], true)) {
    $nivel = 'Primaria';
}

$pdo = getDbConnection();
$holiday = getHolidayInfo($pdo, $fecha);
$tsFecha = strtotime($fecha);
$isDomingo = ($tsFecha !== false && (int) date('N', $tsFecha) === 7);
$slotsInicio = $isDomingo ? [] : getPedagogicoSlots();
$slots = [];

foreach ($slotsInicio as $h) {
    $hFin = substr(defaultEndTime($h . ':00', 15), 0, 5);
    $info = checkPedagogicoSlotAvailability($pdo, $nivel, $fecha, $h, $hFin);
    $slots[] = [
        'hora'      => $h,
        'hora_fin'  => $hFin,
        'status'    => $info['status'],
        'available' => $info['available'],
        'reason'    => $info['reason'],
    ];
}

echo json_encode([
    'ok'      => true,
    'fecha'   => $fecha,
    'nivel'   => $nivel,
    'holiday' => $holiday,
    'slots'   => $slots,
], JSON_UNESCAPED_UNICODE);
