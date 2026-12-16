<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireRole(['asesora', 'jefa', 'director_pedagogico', 'super_admin']);
$activePage = 'agenda_general';
$pdo = getDbConnection();

// Semana actual (Lunes a Sábado)
$semanaParam = trim((string) ($_GET['semana'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $semanaParam)) {
    $semanaParam = date('Y-m-d');
}
$tsBase    = strtotime($semanaParam);
$dayOfWeek = (int) date('N', $tsBase);
$mondayTs  = strtotime('-' . ($dayOfWeek - 1) . ' days', $tsBase);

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

$capa = trim((string) ($_GET['capa'] ?? ''));
if (!in_array($capa, ['', 'centria', 'pedagogico'], true)) {
    $capa = '';
}
$nivel = trim((string) ($_GET['nivel'] ?? ''));
if (!in_array($nivel, ['', 'Inicial', 'Primaria', 'Secundaria'], true)) {
    $nivel = '';
}

$weekStart = $dias[0]['fecha'];
$weekEnd   = $dias[count($dias) - 1]['fecha'];

// Citas y bloqueos de Pedagógico agrupados por fecha (sin filas vacías)
$pedCitasPorDia = [];
$pedBloqPorDia  = [];

if ($capa !== 'centria') {
    $sqlPed = "SELECT p.id, p.codigo_seguimiento, p.postulante_nombres, p.postulante_apellidos,
                      p.nivel_postulacion, p.grado_postulacion,
                      p.experiencia_examen_fecha, p.experiencia_examen_hora, p.experiencia_examen_hora_fin
               FROM postulaciones p
               WHERE p.experiencia_examen_fecha BETWEEN :d1 AND :d2
                 AND p.experiencia_examen_estado != 'no_asistio'
               ORDER BY p.experiencia_examen_hora ASC";
    $pParams = [':d1' => $weekStart, ':d2' => $weekEnd];
    if ($nivel !== '') {
        $sqlPed .= ' AND p.nivel_postulacion = :niv';
        $pParams[':niv'] = $nivel;
    }
    $stmtPed = $pdo->prepare($sqlPed);
    $stmtPed->execute($pParams);
    foreach ($stmtPed->fetchAll() as $c) {
        $cIni = $c['experiencia_examen_hora'] ?: '07:30:00';
        $cFin = $c['experiencia_examen_hora_fin'] ?: defaultEndTime($cIni, 15);
        $c['rango_str'] = substr($cIni, 0, 5) . ' - ' . substr($cFin, 0, 5);
        $pedCitasPorDia[$c['experiencia_examen_fecha']][] = $c;
    }

    try {
        $sqlBloq = "SELECT id, nivel, fecha, hora, hora_fin, motivo
                    FROM pedagogico_bloqueos
                    WHERE fecha BETWEEN :d1 AND :d2
                    ORDER BY hora ASC";
        $bParams = [':d1' => $weekStart, ':d2' => $weekEnd];
        if ($nivel !== '') {
            $sqlBloq .= " AND (nivel = 'Todos' OR nivel = :niv)";
            $bParams[':niv'] = $nivel;
        }
        $stmtB = $pdo->prepare($sqlBloq);
        $stmtB->execute($bParams);
        foreach ($stmtB->fetchAll() as $b) {
            if ($b['hora'] === null) {
                $b['rango_str'] = 'Todo el día';
            } else {
                $bIni = $b['hora'];
                $bFin = $b['hora_fin'] ?: defaultEndTime($bIni, 15);
                $b['rango_str'] = substr($bIni, 0, 5) . ' - ' . substr($bFin, 0, 5);
            }
            $pedBloqPorDia[$b['fecha']][] = $b;
        }
    } catch (Throwable $e) {
        // Ignorar si aún no existe tabla
    }
}

$centriaCitasPorSlot = [];
if ($capa !== 'pedagogico' && isSuperAdmin($user)) {
    $stmtC = $pdo->prepare(
        "SELECT p.id, p.codigo_seguimiento, p.postulante_nombres,
                p.entrevista_centria_fecha, p.entrevista_centria_hora, p.entrevista_centria_hora_fin
         FROM postulaciones p
         WHERE p.entrevista_centria_fecha BETWEEN :d1 AND :d2
           AND p.entrevista_centria_estado != 'no_asistio'"
    );
    $stmtC->execute([':d1' => $weekStart, ':d2' => $weekEnd]);
    foreach ($stmtC->fetchAll() as $c) {
        $cIni = $c['entrevista_centria_hora'] ?: '16:20:00';
        $cFin = $c['entrevista_centria_hora_fin'] ?: defaultEndTimeCentria($cIni);
        $c['rango_str'] = substr($cIni, 0, 5) . ' - ' . substr($cFin, 0, 5);
        foreach (getCentriaSlotsForDate((string) $c['entrevista_centria_fecha']) as $cs) {
            if (timeRangesOverlap($cs['hora'] . ':00', $cs['hora_fin'] . ':00', $cIni, $cFin)) {
                $centriaCitasPorSlot[$c['entrevista_centria_fecha']][$cs['hora']][] = $c;
            }
        }
    }
}

$detalleBaseUrl = isDirectorPedagogico($user) ? 'pedagogico_ficha.php?id=' : 'postulacion_detalle.php?id=';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Calendario General | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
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
                <h1>Calendario General (Centria + Pedagógico)</h1>
                <p>Vista cruzada compacta por día: muestra únicamente los horarios reales de atención de Centria y las citas/bloqueos del Área Pedagógica.</p>
            </div>
        </div>

        <section class="card">
            <div class="gcal-toolbar">
                <div class="gcal-nav">
                    <a href="agenda_general.php?semana=<?= urlencode($prevWeek) ?>&capa=<?= urlencode($capa) ?>&nivel=<?= urlencode($nivel) ?>" class="btn-secondary" style="min-height:36px; padding:6px 12px;">&lsaquo;</a>
                    <a href="agenda_general.php?capa=<?= urlencode($capa) ?>&nivel=<?= urlencode($nivel) ?>" class="btn-secondary" style="min-height:36px; padding:6px 14px;">Hoy</a>
                    <a href="agenda_general.php?semana=<?= urlencode($nextWeek) ?>&capa=<?= urlencode($capa) ?>&nivel=<?= urlencode($nivel) ?>" class="btn-secondary" style="min-height:36px; padding:6px 12px;">&rsaquo;</a>
                    <span class="gcal-month-title"><?= htmlspecialchars($monthTitle) ?></span>
                </div>

                <form method="GET" action="agenda_general.php" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                    <input type="hidden" name="semana" value="<?= htmlspecialchars($dias[0]['fecha']) ?>">
                    <select name="capa" class="form-control" style="min-height:36px; padding:5px 10px;" onchange="this.form.submit()">
                        <option value="">Calendarios cruzados (Todos)</option>
                        <option value="centria" <?= $capa === 'centria' ? 'selected' : '' ?>>Solo Centria</option>
                        <option value="pedagogico" <?= $capa === 'pedagogico' ? 'selected' : '' ?>>Solo Pedagógico (Aula/Ex.)</option>
                    </select>
                    <select name="nivel" class="form-control" style="min-height:36px; padding:5px 10px;" onchange="this.form.submit()">
                        <option value="">Pedagógico: Todos los niveles</option>
                        <?php foreach (['Inicial', 'Primaria', 'Secundaria'] as $nv): ?>
                            <option value="<?= $nv ?>" <?= $nivel === $nv ? 'selected' : '' ?>>Nivel: <?= $nv ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>

                <div class="gcal-legend">
                    <span class="gcal-legend-item"><span class="gcal-dot" style="background:#15803d;"></span> Centria Disponible</span>
                    <span class="gcal-legend-item"><span class="gcal-dot" style="background:#dc2626;"></span> Centria No disponible</span>
                    <span class="gcal-legend-item"><span class="gcal-dot" style="background:#1155f0;"></span> Cita Agendada</span>
                    <span class="gcal-legend-item"><span class="gcal-dot" style="background:#f7b519;"></span> Bloqueo</span>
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
                        $colClasses = ['week-day-col'];
                        if ($d['today']) $colClasses[] = 'is-today';
                        if ($hDay !== null) {
                            $colClasses[] = 'is-holiday';
                            if ($hDay['liberado']) $colClasses[] = 'is-holiday-liberated';
                        }
                        $cenDaySlots = getCentriaSlotsForDate($f);
                        $pedCitas = $pedCitasPorDia[$f] ?? [];
                        $pedBloqs = $pedBloqPorDia[$f] ?? [];
                        ?>
                        <div class="<?= implode(' ', $colClasses) ?>">
                            <div class="week-day-head">
                                <div style="font-size:0.75rem; font-weight:700; text-transform:uppercase;"><?= htmlspecialchars($d['label']) ?></div>
                                <div class="gcal-day-num"><?= htmlspecialchars($d['num']) ?></div>
                                <?php if ($hDay !== null): ?>
                                    <div>
                                        <span class="gcal-holiday-badge" title="<?= htmlspecialchars($hDay['nombre']) ?>">
                                            <?= htmlspecialchars($hDay['nombre']) ?><?= $hDay['liberado'] ? ' · Liberado' : '' ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="week-day-body">
                                <?php if ($isHolidayLocked): ?>
                                    <div class="gcal-event ev-feriado" style="justify-content:center; text-align:center; padding:10px 8px;">
                                        <span>Feriado: <?= htmlspecialchars($hDay['nombre']) ?><br><small style="font-weight:500;">Todo el día bloqueado</small></span>
                                    </div>
                                <?php else: ?>
                                    <?php if ($capa !== 'centria'): ?>
                                        <div class="week-layer-box">
                                            <div class="week-layer-title">
                                                <span>Pedagógico</span>
                                                <span>07:30 - 15:00</span>
                                            </div>
                                            <?php if (count($pedCitas) === 0 && count($pedBloqs) === 0): ?>
                                                <div class="gcal-event ev-libre">Disponible (todo el turno)</div>
                                            <?php else: ?>
                                                <?php foreach ($pedCitas as $pc): ?>
                                                    <a href="<?= $detalleBaseUrl . (int) $pc['id'] ?>" class="gcal-event ev-postulante" style="text-decoration:none;" title="<?= htmlspecialchars($pc['codigo_seguimiento']) ?>">
                                                        <span>
                                                            <?= htmlspecialchars($pc['postulante_nombres']) ?> (<?= htmlspecialchars($pc['rango_str']) ?>)
                                                            <br><small style="font-weight:500;"><?= htmlspecialchars($pc['nivel_postulacion'] . ' · ' . $pc['grado_postulacion']) ?></small>
                                                        </span>
                                                    </a>
                                                <?php endforeach; ?>
                                                <?php foreach ($pedBloqs as $pb): ?>
                                                    <div class="gcal-event ev-interno">
                                                        <span>Bloqueo: <?= htmlspecialchars($pb['motivo'] ?: 'Pedagógico') ?> (<?= htmlspecialchars($pb['rango_str']) ?>)</span>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($capa !== 'pedagogico'): ?>
                                        <div class="week-layer-box">
                                            <div class="week-layer-title">
                                                <span>Centria (40 min)</span>
                                                <span><?= $d['label'] === 'Sáb' ? '08:00 - 12:40' : '16:20 - 20:00' ?></span>
                                            </div>
                                            <?php foreach ($cenDaySlots as $cs): ?>
                                                <?php
                                                $slotCentria = checkCentriaSlotAvailability($pdo, $f, $cs['hora'], $cs['hora_fin']);
                                                $cenCitas = $centriaCitasPorSlot[$f][$cs['hora']] ?? [];
                                                ?>
                                                <div class="week-slot-card">
                                                    <div class="week-slot-time">
                                                        <span><?= htmlspecialchars($cs['hora'] . ' - ' . $cs['hora_fin']) ?></span>
                                                    </div>
                                                    <?php if ($slotCentria['status'] === 'disponible'): ?>
                                                        <div class="gcal-event ev-libre">Disponible</div>
                                                    <?php elseif ($slotCentria['status'] === 'copado'): ?>
                                                        <div class="gcal-event ev-copado">No disponible</div>
                                                    <?php else: ?>
                                                        <div class="gcal-event ev-interno" title="<?= htmlspecialchars($slotCentria['reason']) ?>">Bloqueado</div>
                                                    <?php endif; ?>
                                                    <?php foreach ($cenCitas as $cc): ?>
                                                        <a href="postulacion_detalle.php?id=<?= (int) $cc['id'] ?>" class="gcal-event ev-postulante" style="text-decoration:none; background:#e0f2fe; color:#0369a1; border-left-color:#0284c7;">
                                                            <span><?= htmlspecialchars($cc['postulante_nombres']) ?> (<?= htmlspecialchars($cc['rango_str']) ?>)</span>
                                                        </a>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    </main>
</body>
</html>
