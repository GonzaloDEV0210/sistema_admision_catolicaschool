<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireRole(['pedagogico', 'director_pedagogico', 'coord_inicial', 'coord_primaria', 'coord_secundaria', 'super_admin']);
$activePage = 'pedagogico_agenda';
$pdo = getDbConnection();

$nivelAsignado = getPedagogicoNivelForRole($user['rol']);
$esDirector    = isDirectorPedagogico($user);
$canEditCal    = !$esDirector; // Coordinadoras de nivel y Super Admin pueden bloquear horarios; Director solo supervisa

$flashSuccess = '';
$flashError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $flashError = 'Token de seguridad inválido.';
    } elseif (!$canEditCal) {
        http_response_code(403);
        exit('El Director Pedagógico tiene acceso de solo lectura para supervisión.');
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'add_block') {
            $fecha   = trim((string) ($_POST['fecha'] ?? ''));
            $hora    = trim((string) ($_POST['hora'] ?? ''));
            $horaFin = trim((string) ($_POST['hora_fin'] ?? ''));
            $motivo  = trim((string) ($_POST['motivo'] ?? ''));
            $nivelPost = $nivelAsignado ?? trim((string) ($_POST['nivel'] ?? 'Todos'));
            if (!in_array($nivelPost, ['Todos', 'Inicial', 'Primaria', 'Secundaria'], true)) {
                $nivelPost = 'Todos';
            }

            if ($fecha === '') {
                $flashError = 'Seleccione la fecha.';
            } elseif ($hora !== '' && $horaFin !== '' && $horaFin <= $hora) {
                $flashError = 'La hora de fin debe ser posterior a la hora de inicio.';
            } else {
                $horaNorm    = normalizeTimeStr($hora);
                $horaFinNorm = $horaNorm !== null ? (normalizeTimeStr($horaFin) ?: defaultEndTime($horaNorm)) : null;

                $stmtIns = $pdo->prepare(
                    'INSERT INTO pedagogico_bloqueos (nivel, fecha, hora, hora_fin, motivo, creado_por)
                     VALUES (:n, :f, :h, :hf, :m, :u)'
                );
                $stmtIns->execute([
                    ':n'  => $nivelPost,
                    ':f'  => $fecha,
                    ':h'  => $horaNorm,
                    ':hf' => $horaFinNorm,
                    ':m'  => $motivo !== '' ? $motivo : 'Horario bloqueado por Pedagógico',
                    ':u'  => (int) $user['id'],
                ]);
                $flashSuccess = 'Bloqueo guardado en la Agenda Pedagógica (' . ($nivelPost === 'Todos' ? 'Todos los niveles' : "Nivel {$nivelPost}") . ').';
            }
        } elseif ($action === 'delete_block') {
            $blockId = (int) ($_POST['block_id'] ?? 0);
            if ($blockId > 0) {
                if ($nivelAsignado !== null) {
                    $stmtDel = $pdo->prepare('DELETE FROM pedagogico_bloqueos WHERE id = :id AND nivel = :n');
                    $stmtDel->execute([':id' => $blockId, ':n' => $nivelAsignado]);
                } else {
                    $pdo->prepare('DELETE FROM pedagogico_bloqueos WHERE id = :id')->execute([':id' => $blockId]);
                }
                $flashSuccess = 'Bloqueo eliminado de la Agenda Pedagógica.';
            }
        }
    }
}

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

$horarios    = getMediaHoraSlots('08:00', '17:30');
$slotsInicio = getMediaHoraSlots('08:00', '17:30');
$slotsFin    = getMediaHoraSlots('08:30', '18:00');

$filtroNivel = $nivelAsignado ?? trim((string) ($_GET['nivel'] ?? ''));
if ($nivelAsignado === null && !in_array($filtroNivel, ['', 'Inicial', 'Primaria', 'Secundaria'], true)) {
    $filtroNivel = '';
}

$weekStart = $dias[0]['fecha'];
$weekEnd   = $dias[count($dias) - 1]['fecha'];

$citasPorSlot = [];
$bloqueosPorSlot = [];

$sqlCitas = "SELECT p.id, p.codigo_seguimiento, p.postulante_nombres, p.postulante_apellidos,
                    p.nivel_postulacion, p.grado_postulacion,
                    p.experiencia_examen_fecha, p.experiencia_examen_hora, p.experiencia_examen_hora_fin,
                    p.experiencia_examen_estado,
                    pe.id AS eval_id
             FROM postulaciones p
             LEFT JOIN pedagogico_evaluaciones pe ON pe.postulacion_id = p.id
             WHERE p.experiencia_examen_fecha BETWEEN :d1 AND :d2
               AND p.experiencia_examen_estado != 'no_asistio'";
$cParams = [':d1' => $weekStart, ':d2' => $weekEnd];
if ($filtroNivel !== '') {
    $sqlCitas .= ' AND p.nivel_postulacion = :niv';
    $cParams[':niv'] = $filtroNivel;
}
$stmtC = $pdo->prepare($sqlCitas);
$stmtC->execute($cParams);
foreach ($stmtC->fetchAll() as $c) {
    $cIni = $c['experiencia_examen_hora'] ?: '08:00:00';
    $cFin = $c['experiencia_examen_hora_fin'] ?: defaultEndTime($cIni);
    $c['rango_str'] = substr($cIni, 0, 5) . ' - ' . substr($cFin, 0, 5);
    foreach ($horarios as $hItem) {
        $sIni = $hItem . ':00';
        $sFin = defaultEndTime($sIni);
        if (timeRangesOverlap($sIni, $sFin, $cIni, $cFin)) {
            $citasPorSlot[$c['experiencia_examen_fecha']][$hItem][] = $c;
        }
    }
}

$sqlBloq = "SELECT id, nivel, fecha, hora, hora_fin, motivo
            FROM pedagogico_bloqueos
            WHERE fecha BETWEEN :d1 AND :d2";
$bParams = [':d1' => $weekStart, ':d2' => $weekEnd];
if ($filtroNivel !== '') {
    $sqlBloq .= " AND (nivel = 'Todos' OR nivel = :niv)";
    $bParams[':niv'] = $filtroNivel;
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
        $bFin = $b['hora_fin'] ?: defaultEndTime($bIni);
        $b['rango_str'] = substr($bIni, 0, 5) . ' - ' . substr($bFin, 0, 5);
        foreach ($horarios as $hItem) {
            $sIni = $hItem . ':00';
            $sFin = defaultEndTime($sIni);
            if (timeRangesOverlap($sIni, $sFin, $bIni, $bFin)) {
                $bloqueosPorSlot[$b['fecha']][$hItem][] = $b;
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
    <title>Agenda Pedagógica | <?= htmlspecialchars(SCHOOL_NAME) ?></title>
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
                <h1>Agenda Pedagógica <?= $nivelAsignado ? ('— Nivel ' . htmlspecialchars($nivelAsignado)) : '' ?></h1>
                <p>
                    <?php if ($esDirector): ?>
                        Supervisión semanal de experiencias en aula y evaluaciones de conocimientos de todos los niveles (solo lectura).
                    <?php elseif ($nivelAsignado): ?>
                        Citas de experiencia en aula y evaluaciones del nivel <strong><?= htmlspecialchars($nivelAsignado) ?></strong>. Haga clic en cualquier celda para bloquear un horario.
                    <?php else: ?>
                        Calendario semanal de experiencia en aula y evaluación de conocimientos. Haga clic en cualquier celda para bloquear un horario.
                    <?php endif; ?>
                </p>
            </div>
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
                    <a href="pedagogico_agenda.php?semana=<?= urlencode($prevWeek) ?><?= $filtroNivel !== '' ? '&nivel=' . urlencode($filtroNivel) : '' ?>" class="btn-secondary" style="min-height:36px; padding:6px 12px;">&lsaquo;</a>
                    <a href="pedagogico_agenda.php<?= $filtroNivel !== '' ? '?nivel=' . urlencode($filtroNivel) : '' ?>" class="btn-secondary" style="min-height:36px; padding:6px 14px;">Hoy</a>
                    <a href="pedagogico_agenda.php?semana=<?= urlencode($nextWeek) ?><?= $filtroNivel !== '' ? '&nivel=' . urlencode($filtroNivel) : '' ?>" class="btn-secondary" style="min-height:36px; padding:6px 12px;">&rsaquo;</a>
                    <span class="gcal-month-title"><?= htmlspecialchars($monthTitle) ?></span>
                </div>

                <?php if ($nivelAsignado === null): ?>
                    <form method="GET" action="pedagogico_agenda.php" style="display:flex; gap:8px; align-items:center;">
                        <input type="hidden" name="semana" value="<?= htmlspecialchars($dias[0]['fecha']) ?>">
                        <select name="nivel" class="form-control" style="min-height:36px; padding:5px 10px; min-width:210px;" onchange="this.form.submit()">
                            <option value="">Todos los niveles</option>
                            <?php foreach (['Inicial', 'Primaria', 'Secundaria'] as $nv): ?>
                                <option value="<?= $nv ?>" <?= $filtroNivel === $nv ? 'selected' : '' ?>>Nivel: <?= $nv ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php endif; ?>

                <div class="gcal-legend">
                    <span class="gcal-legend-item"><span class="gcal-dot" style="background:#1155f0;"></span> Experiencia en Aula / Examen</span>
                    <span class="gcal-legend-item"><span class="gcal-dot" style="background:#f7b519;"></span> Bloqueo Pedagógico</span>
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
                                    $citasHere = $citasPorSlot[$f][$h] ?? [];
                                    $bloqsHere = $bloqueosPorSlot[$f][$h] ?? [];
                                    $cellEditable = $canEditCal && !$isHolidayLocked;
                                    ?>
                                    <td
                                        class="gcal-slot-cell <?= $cellEditable ? 'clickable' : '' ?> <?= $isHolidayLocked ? 'is-holiday' : '' ?>"
                                        <?php if ($cellEditable): ?>
                                            data-fecha="<?= htmlspecialchars($f) ?>"
                                            data-hora="<?= htmlspecialchars($h) ?>"
                                        <?php endif; ?>
                                    >
                                        <?php if ($isHolidayLocked): ?>
                                            <div class="gcal-event ev-feriado" title="Feriado: <?= htmlspecialchars($hDay['nombre']) ?>">
                                                <span>Feriado: <?= htmlspecialchars($hDay['nombre']) ?></span>
                                            </div>
                                        <?php else: ?>
                                            <?php foreach ($citasHere as $c): ?>
                                                <a href="pedagogico_ficha.php?id=<?= (int) $c['id'] ?>" class="gcal-event ev-postulante" style="text-decoration:none;" title="<?= htmlspecialchars($c['codigo_seguimiento'] . ' · ' . $c['nivel_postulacion'] . ' - ' . $c['grado_postulacion']) ?>" onclick="event.stopPropagation();">
                                                    <span>
                                                        <?= htmlspecialchars($c['postulante_nombres']) ?> (<?= htmlspecialchars($c['rango_str']) ?>)
                                                        <br><small style="font-weight:500;"><?= htmlspecialchars($c['nivel_postulacion'] . ' · ' . $c['grado_postulacion']) ?><?= !empty($c['eval_id']) ? ' · ✓ Informe' : '' ?></small>
                                                    </span>
                                                </a>
                                            <?php endforeach; ?>

                                            <?php foreach ($bloqsHere as $b): ?>
                                                <div class="gcal-event ev-interno">
                                                    <span>
                                                        <?= htmlspecialchars($b['motivo'] ?: 'Bloqueado') ?> (<?= htmlspecialchars($b['rango_str']) ?>)
                                                        <br><small style="font-weight:500;"><?= $b['nivel'] === 'Todos' ? 'Todo Pedagógico' : ('Nivel ' . htmlspecialchars($b['nivel'])) ?></small>
                                                    </span>
                                                    <?php if ($canEditCal && ($nivelAsignado === null || $b['nivel'] === $nivelAsignado)): ?>
                                                        <form method="POST" action="pedagogico_agenda.php?semana=<?= urlencode($dias[0]['fecha']) ?><?= $filtroNivel !== '' ? '&nivel=' . urlencode($filtroNivel) : '' ?>" style="margin:0;" onclick="event.stopPropagation();">
                                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                                                            <input type="hidden" name="action" value="delete_block">
                                                            <input type="hidden" name="block_id" value="<?= (int) $b['id'] ?>">
                                                            <button type="submit" class="gcal-del-btn" title="Eliminar bloqueo">&times;</button>
                                                        </form>
                                                    <?php endif; ?>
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

    <?php if ($canEditCal): ?>
        <div class="modal-backdrop" id="pedCalModal" aria-hidden="true">
            <div class="modal-dialog" style="max-width:480px;" role="dialog" aria-modal="true" aria-labelledby="pedCalModalTitle">
                <div class="modal-header">
                    <h3 id="pedCalModalTitle">Bloquear Horario — Agenda Pedagógica</h3>
                    <button type="button" class="modal-close" data-close-ped-cal aria-label="Cerrar">&times;</button>
                </div>
                <form method="POST" action="pedagogico_agenda.php?semana=<?= urlencode($dias[0]['fecha']) ?><?= $filtroNivel !== '' ? '&nivel=' . urlencode($filtroNivel) : '' ?>">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                        <input type="hidden" name="action" value="add_block">

                        <div class="schedule-fields">
                            <div class="full">
                                <label for="p_fecha">Fecha *</label>
                                <input type="date" id="p_fecha" name="fecha" class="form-control" required>
                            </div>
                            <div>
                                <label for="p_hora">Hora inicio (vacío = todo el día)</label>
                                <select id="p_hora" name="hora" class="form-control">
                                    <option value="">Todo el día</option>
                                    <?php foreach ($slotsInicio as $sl): ?>
                                        <option value="<?= $sl ?>"><?= $sl ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="p_hora_fin">Hora fin</label>
                                <select id="p_hora_fin" name="hora_fin" class="form-control">
                                    <option value="">--</option>
                                    <?php foreach ($slotsFin as $sl): ?>
                                        <option value="<?= $sl ?>"><?= $sl ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <?php if ($nivelAsignado === null): ?>
                                <div class="full">
                                    <label for="p_nivel">¿A qué nivel aplica?</label>
                                    <select id="p_nivel" name="nivel" class="form-control">
                                        <option value="Todos">Todos los niveles</option>
                                        <option value="Inicial">Solo Inicial</option>
                                        <option value="Primaria">Solo Primaria</option>
                                        <option value="Secundaria">Solo Secundaria</option>
                                    </select>
                                </div>
                            <?php endif; ?>

                            <div class="full">
                                <label for="p_motivo">Motivo / Descripción *</label>
                                <input type="text" id="p_motivo" name="motivo" class="form-control" placeholder="Ej. Reunión de nivel / Actividad académica" required>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn-secondary" data-close-ped-cal>Cancelar</button>
                        <button type="submit" class="btn-primary">Guardar bloqueo</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            const pedCalModal = document.getElementById('pedCalModal');
            const pFecha = document.getElementById('p_fecha');
            const pHora = document.getElementById('p_hora');
            const pHoraFin = document.getElementById('p_hora_fin');

            function suggestPedEndSlot(startVal) {
                if (!startVal) {
                    pHoraFin.value = '';
                    return;
                }
                const [h, m] = startVal.split(':').map(Number);
                const tot = h * 60 + m + 30;
                pHoraFin.value = `${String(Math.floor(tot / 60)).padStart(2, '0')}:${String(tot % 60).padStart(2, '0')}`;
            }

            pHora.addEventListener('change', () => {
                if (!pHora.value) {
                    pHoraFin.value = '';
                } else if (!pHoraFin.value || pHoraFin.value <= pHora.value) {
                    suggestPedEndSlot(pHora.value);
                }
            });

            document.querySelectorAll('.gcal-slot-cell.clickable').forEach((cell) => {
                cell.addEventListener('click', (e) => {
                    if (e.target.closest('form') || e.target.closest('a')) return;
                    pFecha.value = cell.dataset.fecha || '';
                    pHora.value = cell.dataset.hora || '';
                    suggestPedEndSlot(pHora.value);
                    pedCalModal.classList.add('open');
                });
            });

            document.querySelectorAll('[data-close-ped-cal]').forEach((btn) => {
                btn.addEventListener('click', () => pedCalModal.classList.remove('open'));
            });

            pedCalModal.addEventListener('click', (e) => {
                if (e.target === pedCalModal) pedCalModal.classList.remove('open');
            });
        </script>
    <?php endif; ?>
</body>
</html>
