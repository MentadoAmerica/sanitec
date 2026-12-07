<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var array $porFecha */
/** @var string $desde */
/** @var string $hasta */
/** @var string $hoy */
/** @var int $totalRondas */
/** @var int $totalAtendidas */
/** @var int $totalNoAtendidas */
/** @var int $totalReportes */

$this->title = 'Historial de rondas';
$this->params['breadcrumbs'][] = $this->title;

$meses = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$dias  = ['Domingo','Lunes','Martes','Miércoles','Jueves','Viernes','Sábado'];

$formatoFecha = function ($fecha) use ($meses, $dias) {
    $ts = strtotime($fecha);
    return $dias[(int) date('w', $ts)] . ' ' . date('d', $ts) . ' de '
        . $meses[(int) date('n', $ts) - 1] . ' de ' . date('Y', $ts);
};

// helpers de rango rápido
$urlRango = function ($d, $h) {
    return ['historial', 'desde' => $d, 'hasta' => $h];
};
$esUltimaSemana = ($desde === date('Y-m-d', strtotime('-7 days')) && $hasta === $hoy);
$esUltimoMes    = ($desde === date('Y-m-d', strtotime('-30 days')) && $hasta === $hoy);
$esTodo         = ($desde === '2000-01-01');
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Servicio Social</span>
            <h1 class="admin-page-title">Historial de rondas</h1>
            <p class="admin-page-subtitle">
                Rondas cuya fecha ya pasó, con el alumno que las realizó y los reportes generados.
            </p>
        </div>
        <div class="admin-page-actions">
            <?= Html::a('Rondas programadas', ['index'], ['class' => 'btn-secondary-admin']) ?>
        </div>
    </header>

    <!-- filtro de rango -->
    <form method="get" action="<?= Html::encode(Yii::$app->urlManager->createUrl(['rondas-programadas/historial'])) ?>"
          class="historial-filtros">
        <div class="historial-filtros-fechas">
            <div>
                <label class="form-label" for="hist-desde">Desde</label>
                <input type="date" name="desde" id="hist-desde" value="<?= Html::encode($desde) ?>"
                       max="<?= Html::encode($hoy) ?>" class="form-control">
            </div>
            <div>
                <label class="form-label" for="hist-hasta">Hasta</label>
                <input type="date" name="hasta" id="hist-hasta" value="<?= Html::encode($hasta) ?>"
                       max="<?= Html::encode($hoy) ?>" class="form-control">
            </div>
            <?= Html::submitButton(
                '<i class="bi bi-funnel me-1"></i>Filtrar',
                ['class' => 'btn-primary-admin', 'encode' => false]
            ) ?>
        </div>

        <div class="historial-filtros-atajos">
            <span class="admin-muted-count" style="font-size:.8rem;">Atajos:</span>
            <?= Html::a('Últimos 7 días', $urlRango(date('Y-m-d', strtotime('-7 days')), $hoy),
                ['class' => 'btn-tab-admin' . ($esUltimaSemana ? ' active' : '')]) ?>
            <?= Html::a('Último mes', $urlRango(date('Y-m-d', strtotime('-30 days')), $hoy),
                ['class' => 'btn-tab-admin' . ($esUltimoMes ? ' active' : '')]) ?>
            <?= Html::a('Todo el historial', $urlRango('2000-01-01', $hoy),
                ['class' => 'btn-tab-admin' . ($esTodo ? ' active' : '')]) ?>
        </div>
    </form>

    <div class="admin-stat-grid">
        <div class="admin-stat-card">
            <div class="admin-stat-label">Rondas en el periodo</div>
            <div class="admin-stat-value"><?= number_format($totalRondas) ?></div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-label">Atendidas</div>
            <div class="admin-stat-value"><?= number_format($totalAtendidas) ?></div>
        </div>
        <div class="admin-stat-card<?= $totalNoAtendidas > 0 ? ' admin-stat-warning' : '' ?>">
            <div class="admin-stat-label">No atendidas</div>
            <div class="admin-stat-value"><?= number_format($totalNoAtendidas) ?></div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-label">Reportes generados</div>
            <div class="admin-stat-value"><?= number_format($totalReportes) ?></div>
        </div>
    </div>

    <?php if (empty($porFecha)): ?>
        <div class="admin-card">
            <div class="admin-empty-state">
                <i class="bi bi-clock-history" aria-hidden="true"></i>
                <span>No hay rondas registradas en el periodo seleccionado.</span>
                <div class="admin-muted-count mt-2" style="font-size:.85rem;">
                    Del <?= Html::encode($desde) ?> al <?= Html::encode($hasta) ?>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="admin-card">
            <div class="table-responsive">
                <table class="table admin-table historial-tabla align-middle mb-0">
                    <thead class="admin-table-head">
                        <tr>
                            <th style="width: 180px;">Turno · Horario</th>
                            <th style="width: 160px;">Edificio · Sanitario</th>
                            <th>Alumno responsable</th>
                            <th style="width: 110px;">Hora realización</th>
                            <th style="width: 120px;">Estado</th>
                            <th style="width: 100px;">Reportes</th>
                            <th style="width: 90px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($porFecha as $fecha => $rondasFecha): ?>
                            <?php
                            $atendidasFecha = 0;
                            foreach ($rondasFecha as $r) {
                                if ($r['atendida']) $atendidasFecha++;
                            }
                            $totalFecha = count($rondasFecha);
                            $noAtendidasFecha = $totalFecha - $atendidasFecha;
                            ?>
                            <tr class="historial-fecha-row">
                                <td colspan="7">
                                    <div class="historial-fecha-contenido">
                                        <span class="historial-fecha-texto">
                                            <i class="bi bi-calendar3 me-2"></i>
                                            <?= Html::encode($formatoFecha($fecha)) ?>
                                        </span>
                                        <span class="historial-fecha-stats">
                                            <span class="admin-badge admin-badge-info">
                                                <?= number_format($totalFecha) ?> ronda(s)
                                            </span>
                                            <span class="admin-badge admin-badge-active">
                                                <?= number_format($atendidasFecha) ?> atendida(s)
                                            </span>
                                            <?php if ($noAtendidasFecha > 0): ?>
                                                <span class="admin-badge admin-badge-inactive">
                                                    <?= number_format($noAtendidasFecha) ?> sin atender
                                                </span>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                </td>
                            </tr>

                            <?php foreach ($rondasFecha as $r): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= Html::encode($r['turno']) ?></div>
                                        <div class="admin-muted-count small"><?= Html::encode($r['horario']) ?></div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold"><?= Html::encode($r['edificio']) ?></div>
                                        <div class="admin-muted-count small"><?= Html::encode($r['sanitario']) ?></div>
                                    </td>
                                    <td>
                                        <?php if ($r['atendida'] && $r['alumno_nombre']): ?>
                                            <div class="fw-semibold"><?= Html::encode($r['alumno_nombre']) ?></div>
                                            <?php if ($r['matricula']): ?>
                                                <code class="admin-code-chip"><?= Html::encode($r['matricula']) ?></code>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="admin-muted-count">sin registro</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($r['hora_realizacion']): ?>
                                            <span class="admin-code-chip">
                                                <?= Html::encode(Yii::$app->formatter->asDatetime($r['hora_realizacion'], 'php:H:i')) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="admin-muted-count">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($r['atendida']): ?>
                                            <span class="admin-badge admin-badge-active">Atendida</span>
                                        <?php else: ?>
                                            <span class="admin-badge admin-badge-inactive">No atendida</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($r['atendida'] && $r['total_reportes'] > 0): ?>
                                            <span class="admin-count-chip"><?= (int) $r['total_reportes'] ?></span>
                                        <?php elseif ($r['atendida']): ?>
                                            <span class="admin-muted-count">0</span>
                                        <?php else: ?>
                                            <span class="admin-muted-count">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($r['id_verificacion']): ?>
                                            <?= Html::a(
                                                'Ver',
                                                ['/verificaciones/view', 'id_verificacion' => $r['id_verificacion']],
                                                ['class' => 'btn-action-view']
                                            ) ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</section>