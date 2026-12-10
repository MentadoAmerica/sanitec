<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\AlumnosServicioSocial|null $alumnoFiltrado */
/** @var array $verificacionesPorFecha */
/** @var array $noRealizadasPorFecha */
/** @var string $pinFilter */
/** @var bool $pinInvalido */
/** @var int $totalRealizadas */
/** @var int $totalNoRealizadas */
/** @var int $totalReportes */

$this->title = 'Mis verificaciones';
$this->params['breadcrumbs'][] = $this->title;

$meses = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$dias  = ['Domingo','Lunes','Martes','Miércoles','Jueves','Viernes','Sábado'];
$formatoFecha = function ($fecha) use ($meses, $dias) {
    $ts = strtotime($fecha);
    return $dias[(int) date('w', $ts)] . ' ' . date('d', $ts) . ' de '
        . $meses[(int) date('n', $ts) - 1] . ' de ' . date('Y', $ts);
};
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Servicio Social</span>
            <h1 class="admin-page-title">Mis verificaciones</h1>
            <p class="admin-page-subtitle">
                Verificaciones realizadas por la cuenta y rondas vencidas sin completar.
            </p>
        </div>
        <div class="admin-page-actions">
            <?= Html::a(
                '<i class="bi bi-signpost-split me-1"></i>Rondas del día',
                ['/rondas-programadas/index'],
                ['class' => 'btn-secondary-admin', 'encode' => false]
            ) ?>
        </div>
    </header>

    <!-- filtro PIN -->
        <form method="get" action="/index.php" id="verif-filter-form" class="verif-filter-form">
        <input type="hidden" name="r" value="verificaciones/index">
          
        <div class="verif-filter-campo">
            <label class="form-label" for="verif-pin">Filtrar por PIN de alumno</label>
            <!--input type="text"
                   name="pin"
                   id="verif-pin"
                   value="<?= Html::encode($pinFilter) ?>"
                   maxlength="6"
                   inputmode="numeric"
                   pattern="[0-9]{4,6}"
                   placeholder="Ingresa el PIN"
                   class="form-control">-->

                   <input type="password"
                    name="pin"
                    id="verif-pin"
                    value="<?= Html::encode($pinFilter) ?>"
                    maxlength="6"
                    inputmode="numeric"
                    pattern="[0-9]{4,6}"
                    placeholder="Ingresa el PIN"
                    autocomplete="off"
                    class="form-control">
        </div>
        <div class="verif-filter-botones">
            <?= Html::submitButton(
                '<i class="bi bi-funnel me-1"></i>Filtrar',
                ['class' => 'btn-primary-admin', 'encode' => false]
            ) ?>
            <?php if ($pinFilter !== ''): ?>
                <?= Html::a('Ver todas', ['index'], ['class' => 'btn-cancel-admin']) ?>
            <?php endif; ?>
        </div>
    </form>

    <?php if ($pinInvalido): ?>
        <div class="admin-alert admin-alert-warning">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <div>
                <strong>PIN no reconocido.</strong>
                Verifícalo con tu coordinador. Se muestran todas las verificaciones.
            </div>
        </div>
    <?php endif; ?>

    <?php if ($alumnoFiltrado !== null): ?>
        <div class="verif-alumno-activo">
            <div>
                <span class="admin-muted-count small">Filtrando por:</span>
                <strong>
                    <?= Html::encode($alumnoFiltrado->usuario
                        ? $alumnoFiltrado->usuario->getNombreCompleto()
                        : 'Alumno #' . $alumnoFiltrado->id_alumno) ?>
                </strong>
                <?php if ($alumnoFiltrado->matricula): ?>
                    <code class="admin-code-chip"><?= Html::encode($alumnoFiltrado->matricula) ?></code>
                <?php endif; ?>
                <!--code class="admin-code-chip">PIN <?= Html::encode($alumnoFiltrado->pin) ?></code>-->
            </div>
            <?= Html::a('Quitar filtro', ['index'], ['class' => 'btn-action-view']) ?>
        </div>
    <?php endif; ?>

    <div class="admin-stat-grid">
        <div class="admin-stat-card">
            <div class="admin-stat-label">Realizadas</div>
            <div class="admin-stat-value"><?= number_format($totalRealizadas) ?></div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-label">Reportes generados</div>
            <div class="admin-stat-value"><?= number_format($totalReportes) ?></div>
        </div>
        <div class="admin-stat-card<?= $totalNoRealizadas > 0 ? ' admin-stat-warning' : '' ?>">
            <div class="admin-stat-label">Rondas vencidas</div>
            <div class="admin-stat-value"><?= number_format($totalNoRealizadas) ?></div>
        </div>
    </div>

    <div class="admin-card mb-3">
        <div class="admin-panel-heading">
            <div>
                <span class="admin-eyebrow">Realizadas</span>
                <h2 class="h5 mb-0">Verificaciones por fecha</h2>
            </div>
        </div>

        <?php if (empty($verificacionesPorFecha)): ?>
            <div class="admin-empty-state">
                <i class="bi bi-clipboard" aria-hidden="true"></i>
                <span>No hay verificaciones registradas<?= $alumnoFiltrado ? ' para este PIN' : '' ?>.</span>
                <?= Html::a(
                    'Ir a rondas del día',
                    ['/rondas-programadas/index'],
                    ['class' => 'btn-secondary-admin mt-3']
                ) ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table admin-table align-middle mb-0">
                    <thead class="admin-table-head">
                        <tr>
                            <th style="width:150px;">Hora</th>
                            <th>Sanitario · Edificio</th>
                            <th style="width:180px;">Alumno</th>
                            <!--th style="width:80px;">PIN</th-->
                            <th style="width:90px;">Reportes</th>
                            <th style="width:80px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($verificacionesPorFecha as $fecha => $items): ?>
                            <tr class="historial-fecha-row">
                                <td colspan="6">
                                    <div class="historial-fecha-contenido">
                                        <span class="historial-fecha-texto">
                                            <i class="bi bi-calendar3 me-2"></i>
                                            <?= Html::encode($formatoFecha($fecha)) ?>
                                        </span>
                                        <span class="historial-fecha-stats">
                                            <span class="admin-badge admin-badge-info">
                                                <?= number_format(count($items)) ?> verificación(es)
                                            </span>
                                        </span>
                                    </div>
                                </td>
                            </tr>
                            <?php foreach ($items as $it): ?>
                                <tr>
                                    <td>
                                        <span class="admin-code-chip">
                                            <?= Html::encode(Yii::$app->formatter->asDatetime($it['hora_inicio'], 'php:H:i')) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-semibold"><?= Html::encode($it['sanitario']) ?></div>
                                        <div class="admin-muted-count small"><?= Html::encode($it['edificio']) ?></div>
                                    </td>
                                    <td>
                                        <?php if ($it['alumno_nombre']): ?>
                                            <div class="small fw-semibold"><?= Html::encode($it['alumno_nombre']) ?></div>
                                            <?php if ($it['matricula']): ?>
                                                <code class="admin-code-chip"><?= Html::encode($it['matricula']) ?></code>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="admin-muted-count">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <!--td>
                                        < <?php if ($it['pin']): ?>
                                            <code class="admin-code-chip"><?= Html::encode($it['pin']) ?></code>
                                        <?php else: ?>
                                            <span class="admin-muted-count">—</span>
                                        <?php endif; ?> 
                                    </td>-->
                                    <td>
                                        <?php if ($it['reportes'] > 0): ?>
                                            <span class="admin-count-chip"><?= $it['reportes'] ?></span>
                                        <?php else: ?>
                                            <span class="admin-muted-count">0</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <?= Html::a(
                                            'Ver',
                                            ['view', 'id_verificacion' => $it['modelo']->id_verificacion],
                                            ['class' => 'btn-action-view']
                                        ) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="admin-card">
        <div class="admin-panel-heading">
            <div>
                <span class="admin-eyebrow">No realizadas</span>
                <h2 class="h5 mb-0">Rondas vencidas sin verificación</h2>
                <p class="admin-muted-count small mb-0 mt-1">
                    Rondas de los últimos 30 días que nadie completó.
                </p>
            </div>
        </div>

        <?php if (empty($noRealizadasPorFecha)): ?>
            <div class="admin-empty-state">
                <i class="bi bi-check2-circle" aria-hidden="true"></i>
                <span>No hay rondas vencidas sin verificación.</span>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table admin-table align-middle mb-0">
                    <thead class="admin-table-head">
                        <tr>
                            <th style="width:170px;">Turno · Horario</th>
                            <th>Sanitario · Edificio</th>
                            <th style="width:120px;">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($noRealizadasPorFecha as $fecha => $items): ?>
                            <tr class="historial-fecha-row">
                                <td colspan="3">
                                    <div class="historial-fecha-contenido">
                                        <span class="historial-fecha-texto">
                                            <i class="bi bi-calendar-x me-2"></i>
                                            <?= Html::encode($formatoFecha($fecha)) ?>
                                        </span>
                                        <span class="historial-fecha-stats">
                                            <span class="admin-badge admin-badge-inactive">
                                                <?= number_format(count($items)) ?> sin atender
                                            </span>
                                        </span>
                                    </div>
                                </td>
                            </tr>
                            <?php foreach ($items as $r): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold small"><?= Html::encode($r['nombre_turno']) ?></div>
                                        <div class="admin-muted-count small">
                                            <?= Html::encode(substr($r['hora_inicio'], 0, 5)) ?>-<?= Html::encode(substr($r['hora_fin'], 0, 5)) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold small"><?= Html::encode($r['sanitario_nombre']) ?></div>
                                        <div class="admin-muted-count small"><?= Html::encode($r['edificio_nombre']) ?></div>
                                    </td>
                                    <td>
                                        <span class="admin-badge admin-badge-inactive">No realizada</span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php
$this->registerJs(<<<JS
(function () {
    var pin = document.getElementById('verif-pin');
    if (!pin) return;
    pin.addEventListener('input', function () {
        var v = this.value.replace(/[^0-9]/g, '').slice(0, 6);
        if (this.value !== v) this.value = v;
    });
})();
JS
);