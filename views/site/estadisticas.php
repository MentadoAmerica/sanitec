<?php

/** @var yii\web\View $this */
/** @var array $filtros */
/** @var array $datos */

use yii\helpers\Html;

$this->title = 'Estadísticas';
$this->params['breadcrumbs'][] = $this->title;
$periodos = [
    'hoy' => 'Hoy',
    'semana' => 'Esta semana',
    'mes' => 'Este mes',
    'todos' => 'Todos los registros',
    'rango' => 'Rango personalizado',
];
$maximos = static function (int $valor, int $total): int {
    return $total > 0 ? (int) min(100, round($valor * 100 / $total)) : 0;
};
$totalAreas = array_sum($datos['reportesPorArea']);
$totalRespuestas = $datos['respuestasSatisfaccion'];
$totalRondas = $datos['rondas']['programadas'];
$maximoSanitarios = 0;
foreach ($datos['sanitariosConMasReportes'] as $fila) {
    $maximoSanitarios = max($maximoSanitarios, (int) $fila['cantidad']);
}
$this->registerCss(<<<'CSS'
.admin-stats-filter,
.admin-stats-chart {
    border: 1px solid rgba(123, 30, 47, .08);
    border-radius: 1rem;
    background: #fff;
    box-shadow: 0 8px 24px rgba(48, 25, 30, .06);
}
.admin-stats-filter { padding: 1rem 1.25rem; }
.admin-stats-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1rem; }
.admin-stats-charts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; }
.admin-stats-chart { padding: 1.25rem; min-width: 0; }
.admin-stats-chart-wide { grid-column: 1 / -1; }
.admin-stats-chart h2 { color: var(--sanitec-vino); font-size: 1.05rem; font-weight: 700; }
.admin-stats-chart-note { color: #6c757d; font-size: .82rem; }
.admin-stats-row { display: grid; grid-template-columns: minmax(95px, 1.2fr) minmax(70px, 3fr) auto; gap: .75rem; align-items: center; margin-top: .9rem; }
.admin-stats-label { overflow-wrap: anywhere; font-size: .9rem; }
.admin-stats-track { height: .65rem; overflow: hidden; border-radius: 99px; background: #f0ecea; }
.admin-stats-bar { height: 100%; border-radius: inherit; background: var(--sanitec-vino); }
.admin-stats-bar-gold { background: var(--sanitec-dorado); }
.admin-stats-bar-green { background: #54856b; }
.admin-stats-bar-gray { background: #88919a; }
.admin-stats-bar-orange { background: #ce8a3c; }
.admin-stats-number { min-width: 2rem; text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; }
.admin-stats-empty { padding: 1.5rem .5rem; color: #6c757d; text-align: center; }
.admin-stats-summary { display: flex; flex-wrap: wrap; gap: .75rem 1.5rem; margin: 1rem 0 0; }
.admin-stats-summary strong { color: var(--sanitec-vino); }
.admin-stats-satisfaction-summary { display: grid; grid-template-columns: 1.4fr 1fr; gap: .75rem; margin: 1rem 0 1.25rem; }
.admin-stats-satisfaction-metric { padding: .9rem 1rem; border-radius: .75rem; background: #fbf6f2; }
.admin-stats-satisfaction-metric:first-child { border-left: 4px solid var(--sanitec-vino); }
.admin-stats-satisfaction-label { display: block; color: #6c757d; font-size: .82rem; }
.admin-stats-satisfaction-value { color: var(--sanitec-vino); font-size: 1.8rem; font-weight: 750; line-height: 1.2; }
.admin-stats-satisfaction-value small { color: #6c757d; font-size: .9rem; font-weight: 600; }
.admin-stats-no-data { display: flex; justify-content: center; align-items: center; gap: .55rem; }
.admin-stats-no-data i { color: #8a7b78; font-size: 1rem; }
.admin-stats-compliance { margin-top: 1rem; padding-top: 1rem; border-top: 1px solid #eee; }
.admin-stats-compliance .progress { height: .75rem; background: #f0ecea; }
.admin-stats-compliance .progress-bar { background: var(--sanitec-vino); }
.admin-stats-sanitario { min-width: 0; }
.admin-stats-sanitario small { display: block; color: #6c757d; }
@media (max-width: 767.98px) {
    .admin-stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .admin-stats-charts { grid-template-columns: 1fr; }
    .admin-stats-chart-wide { grid-column: auto; }
    .admin-stats-row { grid-template-columns: minmax(90px, 1.2fr) minmax(50px, 2fr) auto; gap: .5rem; }
}
@media (max-width: 420px) {
    .admin-stats-grid { grid-template-columns: 1fr; }
    .admin-stats-filter .btn { width: 100%; }
}
CSS);
?>

<section class="admin-dashboard">
    <div class="admin-welcome mb-4">
        <div>
            <span class="admin-eyebrow">SANITEC · ADMINISTRACIÓN</span>
            <h1 class="h2 mb-2">Estadísticas</h1>
            <p class="mb-0">Indicadores operativos y satisfacción de los usuarios.</p>
        </div>
        <span class="admin-date"><i class="bi bi-calendar3 me-2" aria-hidden="true"></i><?= Html::encode($filtros['etiqueta']) ?></span>
    </div>

    <form method="get" action="<?= Html::encode(Yii::$app->urlManager->createUrl(['/site/estadisticas'])) ?>" class="admin-stats-filter mb-4">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-md-4">
                <label for="stats-periodo" class="form-label fw-semibold">Periodo</label>
                <?= Html::dropDownList('periodo', $filtros['periodo'], $periodos, [
                    'id' => 'stats-periodo',
                    'class' => 'form-select',
                ]) ?>
            </div>
            <div class="col-6 col-md-3 stats-fecha">
                <label for="stats-desde" class="form-label fw-semibold">Desde</label>
                <input type="date" id="stats-desde" name="desde" class="form-control"
                       value="<?= Html::encode($filtros['fechaDesde']) ?>">
            </div>
            <div class="col-6 col-md-3 stats-fecha">
                <label for="stats-hasta" class="form-label fw-semibold">Hasta</label>
                <input type="date" id="stats-hasta" name="hasta" class="form-control"
                       value="<?= Html::encode($filtros['fechaHasta']) ?>">
            </div>
            <div class="col-12 col-md-2 d-grid">
                <button type="submit" class="btn btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Aplicar</button>
            </div>
        </div>
    </form>

    <div class="admin-stats-grid mb-4">
        <?php foreach ([
            ['Sanitarios activos', $datos['sanitariosActivos'], 'bi-door-open', 'Total general'],
            ['Rondas realizadas', $datos['rondas']['completadas'], 'bi-check2-circle', 'En el periodo'],
            ['Reportes abiertos', $datos['reportesPendientes'], 'bi-exclamation-triangle', 'Aún no cerrados'],
            ['Reportes cerrados', $datos['reportesCerrados'], 'bi-check-circle', 'En el periodo'],
            ['Encuestas recibidas', $datos['encuestas'], 'bi-chat-square-text', 'Todas las versiones'],
            [
                'Satisfacción promedio',
                $datos['satisfaccionPromedio'] !== null ? number_format($datos['satisfaccionPromedio'], 2) . ' / 5' : '—',
                'bi-emoji-smile',
                $datos['respuestasSatisfaccion'] . ' respuestas válidas',
            ],
        ] as [$etiqueta, $valor, $icono, $nota]): ?>
            <article class="admin-metric-card">
                <div class="admin-metric-icon"><i class="bi <?= Html::encode($icono) ?>" aria-hidden="true"></i></div>
                <div class="admin-metric-label"><?= Html::encode($etiqueta) ?></div>
                <div class="admin-metric-value"><?= Html::encode((string) $valor) ?></div>
                <div class="admin-metric-note"><?= Html::encode($nota) ?></div>
            </article>
        <?php endforeach; ?>
    </div>

    <div class="admin-stats-charts">
        <section class="admin-stats-chart" aria-labelledby="stats-reportes-title">
            <h2 id="stats-reportes-title">Estado de los reportes</h2>
            <p class="admin-stats-chart-note mb-0">Distribución por estado en el periodo.</p>
            <?php if ($datos['totalReportes'] === 0): ?>
                <div class="admin-stats-empty">No hay reportes en este periodo.</div>
            <?php else: ?>
                <?php foreach ([
                    'Pendiente' => 'admin-stats-bar-orange',
                    'En atención' => '',
                    'Atendido' => 'admin-stats-bar-green',
                    'Cerrado' => 'admin-stats-bar-gray',
                ] as $estado => $clase): ?>
                    <?php $cantidad = $datos['reportesPorEstado'][$estado]; ?>
                    <div class="admin-stats-row">
                        <span class="admin-stats-label"><?= Html::encode($estado) ?></span>
                        <div class="admin-stats-track" role="img" aria-label="<?= Html::encode($estado . ': ' . $cantidad) ?>">
                            <div class="admin-stats-bar <?= $clase ?>" style="width: <?= $maximos($cantidad, $datos['totalReportes']) ?>%"></div>
                        </div>
                        <span class="admin-stats-number"><?= number_format($cantidad) ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="admin-stats-chart" aria-labelledby="stats-area-title">
            <h2 id="stats-area-title">Reportes por área responsable</h2>
            <p class="admin-stats-chart-note mb-0">Incidencias asignadas a cada área.</p>
            <?php if ($totalAreas === 0): ?>
                <div class="admin-stats-empty">No hay reportes en este periodo.</div>
            <?php else: ?>
                <?php foreach (['Intendencia', 'Recursos Materiales'] as $area): ?>
                    <?php $cantidad = $datos['reportesPorArea'][$area]; ?>
                    <div class="admin-stats-row">
                        <span class="admin-stats-label"><?= Html::encode($area) ?></span>
                        <div class="admin-stats-track" role="img" aria-label="<?= Html::encode($area . ': ' . $cantidad) ?>">
                            <div class="admin-stats-bar <?= $area === 'Recursos Materiales' ? 'admin-stats-bar-gold' : '' ?>"
                                 style="width: <?= $maximos($cantidad, $totalAreas) ?>%"></div>
                        </div>
                        <span class="admin-stats-number"><?= number_format($cantidad) ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="admin-stats-chart" aria-labelledby="stats-satisfaccion-title">
            <h2 id="stats-satisfaccion-title">Satisfacción de los usuarios</h2>
            <?php if ($totalRespuestas === 0): ?>
                <div class="admin-stats-empty admin-stats-no-data" role="status">
                    <i class="bi bi-emoji-neutral" aria-hidden="true"></i>
                    <span>Sin datos de satisfacción en el periodo seleccionado</span>
                </div>
            <?php else: ?>
                <div class="admin-stats-satisfaction-summary">
                    <div class="admin-stats-satisfaction-metric">
                        <span class="admin-stats-satisfaction-label">Promedio de satisfacción</span>
                        <strong class="admin-stats-satisfaction-value">
                            <?= number_format($datos['satisfaccionPromedio'], 2) ?>
                            <small>/ 5</small>
                        </strong>
                    </div>
                    <div class="admin-stats-satisfaction-metric">
                        <span class="admin-stats-satisfaction-label">Respuestas válidas</span>
                        <strong class="admin-stats-satisfaction-value"><?= number_format($totalRespuestas) ?></strong>
                    </div>
                </div>
                <?php foreach ($datos['distribucionSatisfaccion'] as $respuesta): ?>
                    <div class="admin-stats-row">
                        <span class="admin-stats-label"><?= Html::encode($respuesta['etiqueta']) ?></span>
                        <div class="admin-stats-track" role="img" aria-label="<?= Html::encode($respuesta['etiqueta'] . ': ' . $respuesta['cantidad']) ?>">
                            <div class="admin-stats-bar" style="width: <?= $maximos($respuesta['cantidad'], $totalRespuestas) ?>%"></div>
                        </div>
                        <span class="admin-stats-number"><?= number_format($respuesta['cantidad']) ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="admin-stats-chart" aria-labelledby="stats-rondas-title">
            <h2 id="stats-rondas-title">Cumplimiento de rondas</h2>
            <p class="admin-stats-chart-note mb-0">Las rondas futuras se excluyen de vencidas y del porcentaje.</p>
            <?php if ($totalRondas === 0): ?>
                <div class="admin-stats-empty">No hay rondas programadas en este periodo.</div>
            <?php else: ?>
                <?php foreach ([
                    'Programadas' => [$datos['rondas']['programadas'], ''],
                    'Completadas' => [$datos['rondas']['completadas'], 'admin-stats-bar-green'],
                    'Vencidas' => [$datos['rondas']['vencidas'], 'admin-stats-bar-orange'],
                ] as $etiqueta => [$cantidad, $clase]): ?>
                    <div class="admin-stats-row">
                        <span class="admin-stats-label"><?= Html::encode($etiqueta) ?></span>
                        <div class="admin-stats-track" role="img" aria-label="<?= Html::encode($etiqueta . ': ' . $cantidad) ?>">
                            <div class="admin-stats-bar <?= $clase ?>" style="width: <?= $maximos($cantidad, $totalRondas) ?>%"></div>
                        </div>
                        <span class="admin-stats-number"><?= number_format($cantidad) ?></span>
                    </div>
                <?php endforeach; ?>
                <div class="admin-stats-compliance">
                    <div class="d-flex justify-content-between gap-2 mb-2">
                        <span class="fw-semibold">Cumplimiento</span>
                        <strong><?= $datos['rondas']['cumplimiento'] !== null ? number_format($datos['rondas']['cumplimiento'], 1) . '%' : '—' ?></strong>
                    </div>
                    <?php if ($datos['rondas']['cumplimiento'] !== null): ?>
                        <div class="progress" role="progressbar" aria-label="Porcentaje de cumplimiento"
                             aria-valuenow="<?= Html::encode((string) $datos['rondas']['cumplimiento']) ?>" aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar" style="width: <?= $maximos((int) round($datos['rondas']['cumplimiento']), 100) ?>%"></div>
                        </div>
                    <?php else: ?>
                        <p class="admin-stats-chart-note mb-0">Aún no hay rondas completadas o vencidas para calcularlo.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <p class="admin-stats-chart-note mt-3 mb-0">
                Porcentaje = completadas ÷ (completadas + vencidas). Una ronda vence al terminar su horario sin verificación;
                las que siguen dentro del horario no se consideran vencidas.
            </p>
        </section>

        <section class="admin-stats-chart admin-stats-chart-wide" aria-labelledby="stats-sanitarios-title">
            <h2 id="stats-sanitarios-title">Sanitarios con más reportes</h2>
            <p class="admin-stats-chart-note mb-0">Cinco con mayor número de incidencias en el periodo.</p>
            <?php if ($datos['sanitariosConMasReportes'] === []): ?>
                <div class="admin-stats-empty">No hay reportes asociados a sanitarios en este periodo.</div>
            <?php else: ?>
                <?php foreach ($datos['sanitariosConMasReportes'] as $fila): ?>
                    <div class="admin-stats-row">
                        <span class="admin-stats-label admin-stats-sanitario">
                            <?= Html::encode($fila['sanitario']) ?>
                            <small><?= Html::encode($fila['edificio']) ?></small>
                        </span>
                        <div class="admin-stats-track" role="img" aria-label="<?= Html::encode($fila['sanitario'] . ': ' . $fila['cantidad'] . ' reportes') ?>">
                            <div class="admin-stats-bar admin-stats-bar-gold" style="width: <?= $maximos((int) $fila['cantidad'], $maximoSanitarios) ?>%"></div>
                        </div>
                        <span class="admin-stats-number"><?= number_format((int) $fila['cantidad']) ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </div>
</section>

<?php
$this->registerJs(<<<'JS'
(() => {
    const periodo = document.getElementById('stats-periodo');
    const camposFecha = document.querySelectorAll('.stats-fecha input');
    const actualizarFechas = () => {
        const personalizado = periodo.value === 'rango';
        document.querySelectorAll('.stats-fecha').forEach((campo) => {
            campo.hidden = !personalizado;
        });
        camposFecha.forEach((campo) => {
            campo.required = personalizado;
            campo.disabled = !personalizado;
        });
    };
    periodo.addEventListener('change', actualizarFechas);
    actualizarFechas();
})();
JS);
?>
