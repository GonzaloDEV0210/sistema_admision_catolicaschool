<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireRole(['centria', 'psicologo_centria', 'asesora', 'jefa', 'super_admin']);
$activePage = 'centria_agenda';
$pdo = getDbConnection();

$isManager  = isCentria($user) || isSuperAdmin($user);
$isPsi      = isPsicologoCentria($user);
$canViewOwn = $isManager || $isPsi; // Ven eventos detallados en el calendario
$canEditCal = $isManager;           // Solo Nicole Ismodes (Gestora) o Super Admin agendan/bloquean

$flashSuccess = '';
$flashError   = '';

// Acciones de calendario (solo Nicole Ismodes / Gestora Centria o Super Admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token de seguridad inválido.';
    } elseif (!$isManager) {
        http_response_code(403);
        exit('Solo la gestora de Centria o el Super Admin pueden agendar citas o bloquear horarios.');
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'add_block') {
            $fecha   = trim((string) ($_POST['fecha'] ?? ''));
            $hora    = trim((string) ($_POST['hora'] ?? ''));
            $horaFin = trim((string) ($_POST['hora_fin'] ?? ''));
            $motivo  = trim((string) ($_POST['motivo'] ?? ''));
            $psiIdRaw = trim((string) ($_POST['psicologo_id'] ?? ''));
            $psiId = ($psiIdRaw === '' || $psiIdRaw === '0') ? null : (int) $psiIdRaw;

            if ($fecha === '') {
                $flashError = 'Seleccione la fecha.';
            } elseif ($hora !== '' && $horaFin !== '' && $horaFin <= $hora) {
                $flashError = 'La hora de fin debe ser posterior a la hora de inicio.';
            } else {
                $horaNorm    = normalizeTimeStr($hora);
                $horaFinNorm = $horaNorm !== null ? (normalizeTimeStr($horaFin) ?: defaultEndTime($horaNorm)) : null;

                // Evitar doble reserva simultánea para un mismo psicólogo
                $conflictoMsg = '';
                if ($psiId !== null) {
                    if ($horaNorm !== null) {
                        $dispList = getPsicologosDisponibilidadParaSlot($pdo, $fecha, $horaNorm, $horaFinNorm, 0);
                        foreach ($dispList as $dPsi) {
                            if ((int) $dPsi['id'] === $psiId && !$dPsi['disponible']) {
                                $conflictoMsg = "No se puede agendar: {$dPsi['nombre_completo']} ya tiene otra reunión en ese horario ({$dPsi['motivo_ocupado']}).";
                                break;
                            }
                        }
                    } else {
                        // Bloqueo de todo el día: verificar si ya tiene postulantes o citas ese día
                        $stDay = $pdo->prepare(
                            "SELECT codigo_seguimiento FROM postulaciones
                             WHERE centria_psicologo_id = :pid AND entrevista_centria_fecha = :f AND entrevista_centria_estado != 'no_asistio' LIMIT 1"
                        );
                        $stDay->execute([':pid' => $psiId, ':f' => $fecha]);
                        $rowDay = $stDay->fetch();
                        if ($rowDay) {
                            $conflictoMsg = "No se puede bloquear todo el día porque el psicólogo ya tiene asignado al postulante {$rowDay['codigo_seguimiento']} en esa fecha.";
                        }
                    }
                }

                if ($conflictoMsg !== '') {
                    $flashError = $conflictoMsg;
                } else {
                    $stmtIns = $pdo->prepare(
                        'INSERT INTO centria_bloqueos (psicologo_id, fecha, hora, hora_fin, motivo, creado_por) VALUES (:p, :f, :h, :hf, :m, :u)'
                    );
                    $stmtIns->execute([
                        ':p'  => $psiId,
                        ':f'  => $fecha,
                        ':h'  => $horaNorm,
                        ':hf' => $horaFinNorm,
                        ':m'  => $motivo !== '' ? $motivo : ($psiId ? 'Cliente interno Centria' : 'Bloqueado por Centria'),
                        ':u'  => (int) $user['id'],
                    ]);
                    $flashSuccess = $psiId
                        ? 'Cliente interno / cita asignada en la agenda del psicólogo.'
                        : 'Horario bloqueado en toda la agenda general de Centria.';
                }
            }
        } elseif ($action === 'delete_block') {
            $blockId = (int) ($_POST['block_id'] ?? 0);
            if ($blockId > 0) {
                $pdo->prepare('DELETE FROM centria_bloqueos WHERE id = :id')->execute([':id' => $blockId]);
                $flashSuccess = 'Bloqueo / cita interna eliminada.';
            }
        } elseif ($action === 'liberar_feriado') {
            $fFecha = trim((string) ($_POST['fecha'] ?? ''));
            $hInfo = getHolidayInfo($pdo, $fFecha);
            if ($hInfo === null) {
                $flashError = 'La fecha indicada no corresponde a un feriado registrado.';
            } else {
                $stmtLib = $pdo->prepare(
                    'INSERT IGNORE INTO centria_feriados_liberados (fecha, liberado_por) VALUES (:f, :u)'
                );
                $stmtLib->execute([':f' => $fFecha, ':u' => (int) $user['id']]);
                $flashSuccess = "Feriado ({$hInfo['nombre']}) liberado. El día quedó habilitado para agendar citas.";
            }
        } elseif ($action === 'bloquear_feriado') {
            $fFecha = trim((string) ($_POST['fecha'] ?? ''));
            $hInfo = getHolidayInfo($pdo, $fFecha);
            if ($hInfo === null) {
                $flashError = 'La fecha indicada no corresponde a un feriado registrado.';
            } else {
                $pdo->prepare('DELETE FROM centria_feriados_liberados WHERE fecha = :f')->execute([':f' => $fFecha]);
                $flashSuccess = "Feriado ({$hInfo['nombre']}) bloqueado nuevamente para todo el día.";
            }
        }
    }
}

// Semana actual (Lunes a Sábado)
$semanaParam = trim((string) ($_GET['semana'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $semanaParam)) {
    $semanaParam = date('Y-m-d');
}
$tsBase = strtotime($semanaParam);
$dayOfWeek = (int) date('N', $tsBase); // 1=Lun .. 7=Dom
$mondayTs = strtotime('-' . ($dayOfWeek - 1) . ' days', $tsBase);

$prevWeek = date('Y-m-d', strtotime('-7 days', $mondayTs));
$nextWeek = date('Y-m-d', strtotime('+7 days', $mondayTs));

$dias = [];
$nombresDias = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
for ($i = 0; $i < 6; $i++) {
    $ts = strtotime("+{$i} days", $mondayTs);
    $fechaDia = date('Y-m-d', $ts);
    $dias[] = [
        'fecha'   => $fechaDia,
        'label'   => $nombresDias[$i],
        'num'     => date('d', $ts),
        'today'   => $fechaDia === date('Y-m-d'),
        'holiday' => getHolidayInfo($pdo, $fechaDia),
    ];
}

$mesesEs = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
    7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
];
$monthTitle = $mesesEs[(int) date('n', $mondayTs)] . ' ' . date('Y', $mondayTs);

$gridSlots   = getCentriaGridSlots();
$horarios    = array_column($gridSlots, 'hora');
$slotsInicio = $horarios;
$slotsFin    = array_column($gridSlots, 'hora_fin');

// Filtro de psicólogo para Nicole / Super Admin
$filtroPsi = 0;
if ($isManager) {
    $filtroPsi = (int) ($_GET['psicologo_id'] ?? 0);
} elseif ($isPsi) {
    $filtroPsi = (int) $user['id'];
}

$psicologosList = [];
if ($isManager) {
    $psicologosList = $pdo->query(
        "SELECT id, nombre_completo, rol FROM usuarios WHERE rol IN ('centria', 'psicologo_centria') AND activo = 1 ORDER BY FIELD(rol, 'centria', 'psicologo_centria'), nombre_completo ASC"
    )->fetchAll();
}

// Cargar citas de postulaciones y bloqueos internos de la semana
$weekStart = $dias[0]['fecha'];
$weekEnd   = $dias[count($dias) - 1]['fecha'];

$citasPorSlot = [];
$bloqueosPorSlot = [];

if ($canViewOwn) {
    $sqlCitas = "SELECT p.id, p.codigo_seguimiento, p.postulante_nombres, p.postulante_apellidos,
                        p.entrevista_centria_fecha, p.entrevista_centria_hora, p.entrevista_centria_hora_fin,
                        p.centria_psicologo_id, u.nombre_completo AS psicologo_nombre
                 FROM postulaciones p
                 LEFT JOIN usuarios u ON u.id = p.centria_psicologo_id
                 WHERE p.entrevista_centria_fecha BETWEEN :d1 AND :d2
                   AND p.entrevista_centria_estado != 'no_asistio'";
    $cParams = [':d1' => $weekStart, ':d2' => $weekEnd];
    if ($filtroPsi > 0) {
        $sqlCitas .= ' AND p.centria_psicologo_id = :psi';
        $cParams[':psi'] = $filtroPsi;
    }
    $stmtC = $pdo->prepare($sqlCitas);
    $stmtC->execute($cParams);
    foreach ($stmtC->fetchAll() as $c) {
        $cIni = $c['entrevista_centria_hora'] ?: '16:20:00';
        $cFin = $c['entrevista_centria_hora_fin'] ?: defaultEndTimeCentria($cIni);
        $c['rango_str'] = substr($cIni, 0, 5) . ' - ' . substr($cFin, 0, 5);
        foreach ($gridSlots as $gs) {
            $hItem = $gs['hora'];
            $sIni = $hItem . ':00';
            $sFin = $gs['hora_fin'] . ':00';
            if (timeRangesOverlap($sIni, $sFin, $cIni, $cFin)) {
                $citasPorSlot[$c['entrevista_centria_fecha']][$hItem][] = $c;
            }
        }
    }

    $sqlBloq = "SELECT b.id, b.psicologo_id, b.fecha, b.hora, b.hora_fin, b.motivo, u.nombre_completo AS psicologo_nombre
                FROM centria_bloqueos b
                LEFT JOIN usuarios u ON u.id = b.psicologo_id
                WHERE b.fecha BETWEEN :d1 AND :d2";
    $bParams = [':d1' => $weekStart, ':d2' => $weekEnd];
    if ($filtroPsi > 0) {
        $sqlBloq .= ' AND (b.psicologo_id IS NULL OR b.psicologo_id = :psi)';
        $bParams[':psi'] = $filtroPsi;
    }
    $stmtB = $pdo->prepare($sqlBloq);
    $stmtB->execute($bParams);
    foreach ($stmtB->fetchAll() as $b) {
        if ($b['hora'] === null) {
            $b['rango_str'] = 'Todo el día';
            foreach ($horarios as $hItem) {
                $bloqueosPorSlot[$b['fecha']][$hItem][] = $b;
            }
        } else {
            $bIni = $b['hora'];
            $bFin = $b['hora_fin'] ?: defaultEndTimeCentria($bIni);
            $b['rango_str'] = substr($bIni, 0, 5) . ' - ' . substr($bFin, 0, 5);
            foreach ($gridSlots as $gs) {
                $hItem = $gs['hora'];
                $sIni = $hItem . ':00';
                $sFin = $gs['hora_fin'] . ':00';
                if (timeRangesOverlap($sIni, $sFin, $bIni, $bFin)) {
                    $bloqueosPorSlot[$b['fecha']][$hItem][] = $b;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agenda Centria | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
    <link rel="icon" type="image/png" href="assets/logo/ICON.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/panel.css?v=5">
</head>
<body>
    <?php require __DIR__ . '/includes/navbar.php'; ?>

    <main class="panel-container">
        <div class="page-header">
            <div>
                <h1>Calendario de Centria</h1>
                <p>
                    <?php if ($isManager): ?>
                        Visualice las agendas de todos los psicólogos, registre citas internas de Centria o bloquee horarios. Haga clic en cualquier celda para agregar un bloqueo.
                    <?php elseif ($isPsi): ?>
                        Su calendario semanal de postulantes y clientes internos de Centria asignados por la gestora (solo lectura).
                    <?php else: ?>
                        Agenda general de Centria: consulte qué horarios tienen cupos disponibles para agendar entrevistas.
                    <?php endif; ?>
                </p>
            </div>
            <img src="assets/logo/CENTRIA.png" alt="CENTRIA" style="height:38px; width:auto;">
        </div>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($flashError) ?></div>
        <?php endif; ?>

        <section class="card">
            <div class="gcal-toolbar">
                <div class="gcal-nav">
                    <a href="centria_agenda.php?semana=<?= urlencode($prevWeek) ?><?= $filtroPsi > 0 ? '&psicologo_id=' . $filtroPsi : '' ?>" class="btn-secondary" style="min-height:36px; padding:6px 12px;">&lsaquo;</a>
                    <a href="centria_agenda.php<?= $filtroPsi > 0 ? '?psicologo_id=' . $filtroPsi : '' ?>" class="btn-secondary" style="min-height:36px; padding:6px 14px;">Hoy</a>
                    <a href="centria_agenda.php?semana=<?= urlencode($nextWeek) ?><?= $filtroPsi > 0 ? '&psicologo_id=' . $filtroPsi : '' ?>" class="btn-secondary" style="min-height:36px; padding:6px 12px;">&rsaquo;</a>
                    <span class="gcal-month-title"><?= htmlspecialchars($monthTitle) ?></span>
                </div>

                <?php if ($isManager): ?>
                    <form method="GET" action="centria_agenda.php" style="display:flex; gap:8px; align-items:center;">
                        <input type="hidden" name="semana" value="<?= htmlspecialchars($dias[0]['fecha']) ?>">
                        <select name="psicologo_id" class="form-control" style="min-height:36px; padding:5px 10px; min-width:230px;" onchange="this.form.submit()">
                            <option value="0">Todos los psicólogos (Vista general)</option>
                            <?php foreach ($psicologosList as $psi): ?>
                                <option value="<?= (int) $psi['id'] ?>" <?= $filtroPsi === (int) $psi['id'] ? 'selected' : '' ?>>
                                    Agenda: <?= htmlspecialchars($psi['nombre_completo']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php endif; ?>

                <div class="gcal-legend">
                    <span class="gcal-legend-item"><span class="gcal-dot" style="background:#15803d;"></span> Disponible</span>
                    <?php if ($canViewOwn): ?>
                        <span class="gcal-legend-item"><span class="gcal-dot" style="background:#1155f0;"></span> Postulante</span>
                        <span class="gcal-legend-item"><span class="gcal-dot" style="background:#f7b519;"></span> Cita interna / Bloqueo</span>
                    <?php endif; ?>
                    <span class="gcal-legend-item"><span class="gcal-dot" style="background:#dc2626;"></span> Copado</span>
                    <span class="gcal-legend-item"><span class="gcal-dot" style="background:#7c3aed;"></span> Feriado</span>
                </div>
            </div>

            <div class="week-cols-wrap">
                <div class="week-cols-grid">
                    <?php foreach ($dias as $d): ?>
                        <?php
                        $f = $d['fecha'];
                        $hDay = $d['holiday'];
                        $isHolidayLocked = ($hDay !== null && !$hDay['liberado']);
                        $daySlots = getCentriaSlotsForDate($f);
                        $headClasses = ['week-day-head'];
                        if ($d['today']) $headClasses[] = 'is-today';
                        if ($hDay !== null) {
                            $headClasses[] = 'is-holiday';
                            if ($hDay['liberado']) $headClasses[] = 'is-holiday-liberated';
                        }
                        ?>
                        <div class="week-day-col">
                            <div class="<?= implode(' ', $headClasses) ?>">
                                <div><?= htmlspecialchars($d['label']) ?></div>
                                <div class="gcal-day-num"><?= htmlspecialchars($d['num']) ?></div>
                                <?php if ($hDay !== null): ?>
                                    <div>
                                        <span class="gcal-holiday-badge" title="<?= htmlspecialchars($hDay['nombre']) ?>">
                                            <?= htmlspecialchars($hDay['nombre']) ?><?= $hDay['liberado'] ? ' · Liberado' : '' ?>
                                        </span>
                                    </div>
                                    <?php if ($isManager): ?>
                                        <form method="POST" action="centria_agenda.php?semana=<?= urlencode($dias[0]['fecha']) ?>&psicologo_id=<?= $filtroPsi ?>" style="margin:4px 0 0;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                                            <input type="hidden" name="fecha" value="<?= htmlspecialchars($d['fecha']) ?>">
                                            <?php if ($hDay['liberado']): ?>
                                                <input type="hidden" name="action" value="bloquear_feriado">
                                                <button type="submit" class="gcal-holiday-btn is-relock" title="Volver a bloquear este feriado todo el día">Bloquear feriado</button>
                                            <?php else: ?>
                                                <input type="hidden" name="action" value="liberar_feriado">
                                                <button type="submit" class="gcal-holiday-btn" title="Habilitar atención en este día feriado">Liberar día</button>
                                            <?php endif; ?>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <div class="week-day-body">
                                <?php if ($isHolidayLocked): ?>
                                    <div class="gcal-event ev-feriado" title="Feriado: <?= htmlspecialchars($hDay['nombre']) ?> (Todo el día bloqueado)">
                                        <span>Feriado: <?= htmlspecialchars($hDay['nombre']) ?> (Todo el día bloqueado)</span>
                                    </div>
                                <?php elseif (empty($daySlots)): ?>
                                    <div style="color:#94a3b8; font-size:0.78rem; text-align:center; padding:12px 0;">Sin horario de atención</div>
                                <?php else: ?>
                                    <?php foreach ($daySlots as $ds): ?>
                                        <?php
                                        $h = $ds['hora'];
                                        $hFinSlot = $ds['hora_fin'];
                                        $slot = checkCentriaSlotAvailability($pdo, $f, $h, $hFinSlot);
                                        $citasHere = $citasPorSlot[$f][$h] ?? [];
                                        $bloqsHere = $bloqueosPorSlot[$f][$h] ?? [];
                                        $cellEditable = $canEditCal && !$isHolidayLocked;
                                        ?>
                                        <div
                                            class="week-slot-card gcal-slot-cell <?= $cellEditable ? 'clickable' : '' ?>"
                                            <?php if ($cellEditable): ?>
                                                data-fecha="<?= htmlspecialchars($f) ?>"
                                                data-hora="<?= htmlspecialchars($h) ?>"
                                            <?php endif; ?>
                                        >
                                            <div class="week-slot-time"><?= htmlspecialchars($h . ' - ' . $hFinSlot) ?></div>
                                            <?php if (!$canViewOwn): ?>
                                                <!-- Vista para Asesoras y Jefa: solo disponibilidad general -->
                                                <?php if ($slot['status'] === 'disponible'): ?>
                                                    <div class="gcal-event ev-libre">Disponible</div>
                                                <?php elseif ($slot['status'] === 'copado'): ?>
                                                    <div class="gcal-event ev-copado">No disponible</div>
                                                <?php else: ?>
                                                    <div class="gcal-event ev-interno" title="<?= htmlspecialchars($slot['reason']) ?>">Bloqueado</div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <!-- Vista para Nicole Ismodes, Psicólogos y Super Admin -->
                                                <?php foreach ($citasHere as $c): ?>
                                                    <div class="gcal-event ev-postulante" title="<?= htmlspecialchars($c['codigo_seguimiento'] . ' (' . $c['rango_str'] . ')') ?>">
                                                        <span>
                                                            <?= htmlspecialchars($c['postulante_nombres']) ?> (<?= htmlspecialchars($c['rango_str']) ?>)
                                                            <br><small style="font-weight:500;"><?= htmlspecialchars($c['psicologo_nombre'] ?: 'Sin asignar') ?></small>
                                                        </span>
                                                    </div>
                                                <?php endforeach; ?>

                                                <?php foreach ($bloqsHere as $b): ?>
                                                    <div class="gcal-event ev-interno">
                                                        <span>
                                                            <?= htmlspecialchars($b['motivo'] ?: 'Bloqueado') ?> (<?= htmlspecialchars($b['rango_str']) ?>)
                                                            <?php if (!empty($b['psicologo_nombre'])): ?>
                                                                <br><small style="font-weight:500;"><?= htmlspecialchars($b['psicologo_nombre']) ?></small>
                                                            <?php else: ?>
                                                                <br><small style="font-weight:500;">Todo Centria</small>
                                                            <?php endif; ?>
                                                        </span>
                                                        <?php if ($isManager): ?>
                                                            <form method="POST" action="centria_agenda.php?semana=<?= urlencode($dias[0]['fecha']) ?>&psicologo_id=<?= $filtroPsi ?>" style="margin:0;" onclick="event.stopPropagation();">
                                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                                                                <input type="hidden" name="action" value="delete_block">
                                                                <input type="hidden" name="block_id" value="<?= (int) $b['id'] ?>">
                                                                <button type="submit" class="gcal-del-btn" title="Eliminar bloqueo">&times;</button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endforeach; ?>

                                                <?php if ($filtroPsi === 0): ?>
                                                    <?php if ($slot['status'] === 'disponible'): ?>
                                                        <div class="gcal-event ev-libre">+ <?= (int) $slot['libres'] ?> libre(s)</div>
                                                    <?php elseif ($slot['status'] === 'copado' && count($citasHere) === 0 && count($bloqsHere) === 0): ?>
                                                        <div class="gcal-event ev-copado">Copado</div>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    </main>

    <?php if ($canEditCal): ?>
        <!-- MODAL RÁPIDO ESTILO GOOGLE CALENDAR -->
        <div class="modal-backdrop" id="calModal" aria-hidden="true">
            <div class="modal-dialog" style="max-width:480px;" role="dialog" aria-modal="true" aria-labelledby="calModalTitle">
                <div class="modal-header">
                    <h3 id="calModalTitle">Bloquear / Cita Interna Centria</h3>
                    <button type="button" class="modal-close" data-close-cal aria-label="Cerrar">&times;</button>
                </div>
                <form method="POST" action="centria_agenda.php?semana=<?= urlencode($dias[0]['fecha']) ?>&psicologo_id=<?= $filtroPsi ?>">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                        <input type="hidden" name="action" value="add_block">

                        <div class="schedule-fields">
                            <div class="full">
                                <label for="c_fecha">Fecha *</label>
                                <input type="date" id="c_fecha" name="fecha" class="form-control" required>
                            </div>
                            <div>
                                <label for="c_hora">Hora inicio (vacío = todo el día)</label>
                                <select id="c_hora" name="hora" class="form-control">
                                    <option value="">Todo el día</option>
                                    <?php foreach ($slotsInicio as $sl): ?>
                                        <option value="<?= $sl ?>"><?= $sl ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="c_hora_fin">Hora fin</label>
                                <select id="c_hora_fin" name="hora_fin" class="form-control">
                                    <option value="">--</option>
                                    <?php foreach ($slotsFin as $sl): ?>
                                        <option value="<?= $sl ?>"><?= $sl ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <?php if ($isManager): ?>
                                <div class="full">
                                    <label for="c_psicologo">¿A quién aplica?</label>
                                    <select id="c_psicologo" name="psicologo_id" class="form-control">
                                        <option value="0">Todo Centria (Bloqueo general)</option>
                                        <?php foreach ($psicologosList as $psi): ?>
                                            <option value="<?= (int) $psi['id'] ?>" <?= $filtroPsi === (int) $psi['id'] ? 'selected' : '' ?>>
                                                Solo <?= htmlspecialchars($psi['nombre_completo']) ?> (Cita interna)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>

                            <div class="full">
                                <label for="c_motivo">Motivo / Descripción *</label>
                                <input type="text" id="c_motivo" name="motivo" class="form-control" placeholder="Ej. Cliente interno Centria / Reunión clínica" required>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn-secondary" data-close-cal>Cancelar</button>
                        <button type="submit" class="btn-primary">Guardar en calendario</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            const calModal = document.getElementById('calModal');
            const cFecha = document.getElementById('c_fecha');
            const cHora = document.getElementById('c_hora');
            const cHoraFin = document.getElementById('c_hora_fin');
            const cPsicologo = document.getElementById('c_psicologo');

            function suggestEndSlot(startVal) {
                if (!startVal) {
                    cHoraFin.value = '';
                    return;
                }
                const [h, m] = startVal.split(':').map(Number);
                const tot = h * 60 + m + 40;
                const nh = String(Math.floor(tot / 60)).padStart(2, '0');
                const nm = String(tot % 60).padStart(2, '0');
                cHoraFin.value = `${nh}:${nm}`;
            }

            async function refreshPsicologosDisponibles() {
                if (!cPsicologo || !cFecha.value) return;
                const prevVal = cPsicologo.value;
                try {
                    const url = `api_centria_disponibilidad.php?fecha=${encodeURIComponent(cFecha.value)}&hora=${encodeURIComponent(cHora.value || '')}&hora_fin=${encodeURIComponent(cHoraFin.value || '')}`;
                    const res = await fetch(url);
                    const data = await res.json();
                    if (!data.ok || !Array.isArray(data.psicologos)) return;

                    let prevStillValid = prevVal === '0';
                    cPsicologo.innerHTML = '<option value="0">Todo Centria (Bloqueo general)</option>';
                    data.psicologos.forEach((psi) => {
                        const opt = document.createElement('option');
                        opt.value = String(psi.id);
                        if (psi.disponible) {
                            opt.textContent = `Solo ${psi.nombre_completo} — ✓ Disponible`;
                            if (opt.value === prevVal) prevStillValid = true;
                        } else {
                            opt.textContent = `Solo ${psi.nombre_completo} — Ocupado (${psi.motivo_ocupado})`;
                            opt.disabled = true;
                        }
                        cPsicologo.appendChild(opt);
                    });

                    cPsicologo.value = prevStillValid ? prevVal : '0';
                } catch {
                    // Mantiene lista actual si falla red
                }
            }

            cFecha.addEventListener('change', refreshPsicologosDisponibles);
            cHoraFin.addEventListener('change', refreshPsicologosDisponibles);
            cHora.addEventListener('change', () => {
                if (!cHora.value) {
                    cHoraFin.value = '';
                } else if (!cHoraFin.value || cHoraFin.value <= cHora.value) {
                    suggestEndSlot(cHora.value);
                }
                refreshPsicologosDisponibles();
            });

            document.querySelectorAll('.gcal-slot-cell.clickable').forEach((cell) => {
                cell.addEventListener('click', (e) => {
                    if (e.target.closest('form')) return;
                    cFecha.value = cell.dataset.fecha || '';
                    cHora.value = cell.dataset.hora || '';
                    suggestEndSlot(cHora.value);
                    calModal.classList.add('open');
                    refreshPsicologosDisponibles();
                });
            });

            document.querySelectorAll('[data-close-cal]').forEach((btn) => {
                btn.addEventListener('click', () => calModal.classList.remove('open'));
            });

            calModal.addEventListener('click', (e) => {
                if (e.target === calModal) calModal.classList.remove('open');
            });
        </script>
    <?php endif; ?>
</body>
</html>
