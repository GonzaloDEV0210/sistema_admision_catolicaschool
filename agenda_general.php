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

$horarios = getMediaHoraSlots('08:00', '17:30');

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

// Citas de Experiencia en aula / Evaluación (Pedagógico)
$pedCitasPorSlot = [];
$pedBloqPorSlot  = [];

if ($capa !== 'centria') {
    $sqlPed = "SELECT p.id, p.codigo_seguimiento, p.postulante_nombres, p.postulante_apellidos,
                      p.nivel_postulacion, p.grado_postulacion,
                      p.experiencia_examen_fecha, p.experiencia_examen_hora, p.experiencia_examen_hora_fin
               FROM postulaciones p
               WHERE p.experiencia_examen_fecha BETWEEN :d1 AND :d2
                 AND p.experiencia_examen_estado != 'no_asistio'";
    $pParams = [':d1' => $weekStart, ':d2' => $weekEnd];
    if ($nivel !== '') {
        $sqlPed .= ' AND p.nivel_postulacion = :niv';
        $pParams[':niv'] = $nivel;
    }
    $stmtPed = $pdo->prepare($sqlPed);
    $stmtPed->execute($pParams);
    foreach ($stmtPed->fetchAll() as $c) {
        $cIni = $c['experiencia_examen_hora'] ?: '08:00:00';
        $cFin = $c['experiencia_examen_hora_fin'] ?: defaultEndTime($cIni);
        $c['rango_str'] = substr($cIni, 0, 5) . ' - ' . substr($cFin, 0, 5);
        foreach ($horarios as $hItem) {
            $sIni = $hItem . ':00';
            $sFin = defaultEndTime($sIni);
            if (timeRangesOverlap($sIni, $sFin, $cIni, $cFin)) {
                $pedCitasPorSlot[$c['experiencia_examen_fecha']][$hItem][] = $c;
            }
        }
    }

    try {
        $sqlBloq = "SELECT id, nivel, fecha, hora, hora_fin, motivo
                    FROM pedagogico_bloqueos
                    WHERE fecha BETWEEN :d1 AND :d2";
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
                foreach ($horarios as $hItem) {
                    $pedBloqPorSlot[$b['fecha']][$hItem][] = $b;
                }
            } else {
                $bIni = $b['hora'];
                $bFin = $b['hora_fin'] ?: defaultEndTime($bIni);
                $b['rango_str'] = substr($bIni, 0, 5) . ' - ' . substr($bFin, 0, 5);
                foreach ($horarios as $hItem) {
                    $sIni = $hItem . ':00';
                    $sFin = defaultEndTime($sIni);
                    if (timeRangesOverlap($sIni, $sFin, $bIni, $bFin)) {
                        $pedBloqPorSlot[$b['fecha']][$hItem][] = $b;
                    }
                }
            }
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
        $cIni = $c['entrevista_centria_hora'] ?: '08:00:00';
        $cFin = $c['entrevista_centria_hora_fin'] ?: defaultEndTime($cIni);
        $c['rango_str'] = substr($cIni, 0, 5) . ' - ' . substr($cFin, 0, 5);
        foreach ($horarios as $hItem) {
            $sIni = $hItem . ':00';
            $sFin = defaultEndTime($sIni);
            if (timeRangesOverlap($sIni, $sFin, $cIni, $cFin)) {
                $centriaCitasPorSlot[$c['entrevista_centria_fecha']][$hItem][] = $c;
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
    <link rel="stylesheet" href="assets/css/panel.css?v=3">
</head>
<body>
    <?php require __DIR__ . '/includes/navbar.php'; ?>

    <main class="panel-container">
        <div class="page-header">
            <div>
                <h1>Calendario General (Centria + Pedagógico)</h1>
                <p>Vista cruzada en un solo calendario: consulte la disponibilidad de Centria junto con las citas y bloqueos del Área Pedagógica.</p>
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
                    <span class="gcal-legend-item"><span class="gcal-dot" style="background:#dc2626;"></span> Centria Copado</span>
                    <span class="gcal-legend-item"><span class="gcal-dot" style="background:#1155f0;"></span> Aula/Ex. (Pedagógico)</span>
                    <span class="gcal-legend-item"><span class="gcal-dot" style="background:#f7b519;"></span> Bloqueo</span>
                    <span class="gcal-legend-item"><span class="gcal-dot" style="background:#7c3aed;"></span> Feriado</span>
                </div>
            </div>

            <div class="gcal-grid-wrap">
                <table class="gcal-table">
                    <thead>
                        <tr>
                            <th>Hora</th>
                            <?php foreach ($dias as $d): ?>
                                <?php
                                $hDay = $d['holiday'];
                                $thClasses = [];
                                if ($d['today']) $thClasses[] = 'is-today';
                                if ($hDay !== null) {
                                    $thClasses[] = 'is-holiday';
                                    if ($hDay['liberado']) $thClasses[] = 'is-holiday-liberated';
                                }
                                ?>
                                <th class="<?= implode(' ', $thClasses) ?>">
                                    <div><?= htmlspecialchars($d['label']) ?></div>
                                    <div class="gcal-day-num"><?= htmlspecialchars($d['num']) ?></div>
                                    <?php if ($hDay !== null): ?>
                                        <div>
                                            <span class="gcal-holiday-badge" title="<?= htmlspecialchars($hDay['nombre']) ?>">
                                                <?= htmlspecialchars($hDay['nombre']) ?><?= $hDay['liberado'] ? ' · Liberado' : '' ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($horarios as $h): ?>
                            <tr>
                                <td class="gcal-time-cell"><?= htmlspecialchars($h) ?></td>
                                <?php foreach ($dias as $d): ?>
                                    <?php
                                    $f = $d['fecha'];
                                    $hDay = $d['holiday'];
                                    $isHolidayLocked = ($hDay !== null && !$hDay['liberado']);
                                    $hFinSlot = substr(defaultEndTime($h . ':00'), 0, 5);
                                    $slotCentria = ($capa !== 'pedagogico' && !$isHolidayLocked)
                                        ? checkCentriaSlotAvailability($pdo, $f, $h, $hFinSlot)
                                        : null;
                                    $pedCitas = $pedCitasPorSlot[$f][$h] ?? [];
                                    $pedBloqs = $pedBloqPorSlot[$f][$h] ?? [];
                                    $cenCitas = $centriaCitasPorSlot[$f][$h] ?? [];
                                    ?>
                                    <td class="gcal-slot-cell <?= $isHolidayLocked ? 'is-holiday' : '' ?>">
                                        <?php if ($isHolidayLocked): ?>
                                            <div class="gcal-event ev-feriado">
                                                <span>Feriado: <?= htmlspecialchars($hDay['nombre']) ?></span>
                                            </div>
                                        <?php else: ?>
                                            <?php if ($slotCentria !== null): ?>
                                                <?php if ($slotCentria['status'] === 'disponible'): ?>
                                                    <div class="gcal-event ev-libre">Centria: <?= (int) $slotCentria['libres'] ?>/<?= (int) $slotCentria['total_psicologos'] ?> libre(s)</div>
                                                <?php elseif ($slotCentria['status'] === 'copado'): ?>
                                                    <div class="gcal-event ev-copado">Centria: Copado</div>
                                                <?php else: ?>
                                                    <div class="gcal-event ev-interno" title="<?= htmlspecialchars($slotCentria['reason']) ?>">Centria: Bloqueado</div>
                                                <?php endif; ?>
                                            <?php endif; ?>

                                            <?php foreach ($cenCitas as $cc): ?>
                                                <a href="postulacion_detalle.php?id=<?= (int) $cc['id'] ?>" class="gcal-event ev-postulante" style="text-decoration:none; background:#e0f2fe; color:#0369a1; border-left-color:#0284c7;">
                                                    <span>Centria: <?= htmlspecialchars($cc['postulante_nombres']) ?> (<?= htmlspecialchars($cc['rango_str']) ?>)</span>
                                                </a>
                                            <?php endforeach; ?>

                                            <?php foreach ($pedCitas as $pc): ?>
                                                <a href="<?= $detalleBaseUrl . (int) $pc['id'] ?>" class="gcal-event ev-postulante" style="text-decoration:none;" title="<?= htmlspecialchars($pc['codigo_seguimiento'] . ' · ' . $pc['nivel_postulacion'] . ' - ' . $pc['grado_postulacion']) ?>">
                                                    <span>
                                                        Aula/Ex.: <?= htmlspecialchars($pc['postulante_nombres']) ?> (<?= htmlspecialchars($pc['rango_str']) ?>)
                                                        <br><small style="font-weight:500;"><?= htmlspecialchars($pc['nivel_postulacion'] . ' · ' . $pc['grado_postulacion']) ?></small>
                                                    </span>
                                                </a>
                                            <?php endforeach; ?>

                                            <?php foreach ($pedBloqs as $pb): ?>
                                                <div class="gcal-event ev-interno">
                                                    <span>Pedagógico: <?= htmlspecialchars($pb['motivo'] ?: 'Bloqueado') ?> (<?= htmlspecialchars($pb['rango_str']) ?>)</span>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>
