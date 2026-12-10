<?php

use app\models\Reportes;
use app\models\TiposReporte;
use app\models\Sanitarios;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\grid\ActionColumn;
use yii\grid\GridView;

/** @var yii\web\View $this */
/** @var app\models\ReportesSearch $searchModel */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var string|null $estado */
/** @var string|null $area */
/** @var array $conteos */
/** @var string $pinFilter */
/** @var app\models\AlumnosServicioSocial|null $alumnoFiltrado */
/** @var bool $pinInvalido */
/** @var array $infoAlumnos */
/** @var bool $esServicioSocial */

$this->title = 'Reportes e incidencias';
$this->params['breadcrumbs'][] = $this->title;

$tipos = TiposReporte::find()
    ->where(['estado' => 1])
    ->orderBy(['nombre' => SORT_ASC])
    ->select(['nombre', 'id_tipo_reporte'])
    ->indexBy('id_tipo_reporte')
    ->column();

$sanitarios = Sanitarios::find()
    ->orderBy(['nombre' => SORT_ASC])
    ->select(['nombre', 'id_sanitario'])
    ->indexBy('id_sanitario')
    ->column();

$esAdmin = (int) Yii::$app->user->identity->id_rol === 1;

$paramsBase = [];
if ($estado !== null) $paramsBase['estado'] = $estado;
if (!empty($pinFilter)) $paramsBase['pin'] = $pinFilter;
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Operación</span>
            <h1 class="admin-page-title">Reportes e incidencias</h1>
            <p class="admin-page-subtitle">
                <?= number_format($conteos['todos']) ?> reportes registrados
            </p>
        </div>
        <?php if ($esAdmin): ?>
            <div class="admin-page-actions">
                <?= Html::a(
                    '<i class="bi bi-plus-lg me-2"></i>Crear reporte',
                    ['create'],
                    ['class' => 'btn-primary-admin', 'encode' => false]
                ) ?>
            </div>
        <?php endif; ?>
    </header>

    <!-- ===== filtro PIN (solo servicio social) ===== -->
    <?php if (!empty($esServicioSocial)): ?>
       <form method="get" action="/index.php" id="reportes-filter-form">
    <input type="hidden" name="r" value="reportes/index">
              
            <?php if (!empty($area)): ?>
                <input type="hidden" name="area" value="<?= Html::encode($area) ?>">
            <?php endif; ?>
            <?php if (!empty($estado)): ?>
                <input type="hidden" name="estado" value="<?= Html::encode($estado) ?>">
            <?php endif; ?>
            <div class="verif-filter-campo">
                <label class="form-label" for="reportes-pin">Filtrar por PIN de alumno</label>
                <!--input type="text"
                       name="pin"
                       id="reportes-pin"
                       value="<?= Html::encode($pinFilter ?? '') ?>"
                       maxlength="6"
                       inputmode="numeric"
                       pattern="[0-9]{4,6}"
                       placeholder="Ingresa el PIN"
                       class="form-control">-->

                       <input type="password"
                        name="pin"
                        id="reportes-pin"
                        value="<?= Html::encode($pinFilter ?? '') ?>"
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
                <?php if (!empty($pinFilter)): ?>
                    <?= Html::a('Ver todos', ['index'], ['class' => 'btn-cancel-admin']) ?>
                <?php endif; ?>
            </div>
        </form>

        <?php if (!empty($pinInvalido)): ?>
            <div class="admin-alert admin-alert-warning">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <div><strong>PIN no reconocido.</strong> Se muestran todos los reportes.</div>
            </div>
        <?php elseif (!empty($alumnoFiltrado)): ?>
            <div class="verif-alumno-activo">
                <div>
                    <span class="admin-muted-count small">Filtrando por:</span>
                    <strong><?= Html::encode($alumnoFiltrado->usuario ? $alumnoFiltrado->usuario->getNombreCompleto() : 'Alumno #' . $alumnoFiltrado->id_alumno) ?></strong>
                    <?php if ($alumnoFiltrado->matricula): ?>
                        <code class="admin-code-chip"><?= Html::encode($alumnoFiltrado->matricula) ?></code>
                    <?php endif; ?>
                    <code class="admin-code-chip">PIN <?= Html::encode($alumnoFiltrado->pin) ?></code>
                </div>
                <?= Html::a('Quitar filtro', ['index'], ['class' => 'btn-action-view']) ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <!-- tabs por área -->
    <nav class="admin-tabs mb-2" aria-label="Área responsable">
        <?php
        $urlTodos = array_merge(['index'], $paramsBase);
        $urlIntendencia = array_merge(['index', 'area' => 'intendencia'], $paramsBase);
        $urlRM = array_merge(['index', 'area' => 'recursos_materiales'], $paramsBase);
        ?>
        <?= Html::a('Todos', $urlTodos, ['class' => 'btn-tab-admin' . ($area === null ? ' active' : '')]) ?>
        <?= Html::a('Intendencia', $urlIntendencia, ['class' => 'btn-tab-admin' . ($area === 'intendencia' ? ' active' : '')]) ?>
        <?= Html::a('Recursos Materiales', $urlRM, ['class' => 'btn-tab-admin' . ($area === 'recursos_materiales' ? ' active' : '')]) ?>
    </nav>

    <div class="admin-stat-grid">
        <div class="admin-stat-card">
            <div class="admin-stat-label">Pendientes</div>
            <div class="admin-stat-value"><?= number_format($conteos['pendiente'] ?? 0) ?></div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-label">En atención</div>
            <div class="admin-stat-value"><?= number_format($conteos['en_atencion'] ?? 0) ?></div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-label">Atendidos</div>
            <div class="admin-stat-value"><?= number_format($conteos['atendido'] ?? 0) ?></div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-label">Cerrados</div>
            <div class="admin-stat-value"><?= number_format($conteos['cerrado'] ?? 0) ?></div>
        </div>
    </div>

    <nav class="admin-tabs" aria-label="Filtrar por estado">
        <?php
        $urlEst = function ($e) use ($area, $paramsBase) {
            $p = array_merge(['index'], $paramsBase);
            if ($e !== null) $p['estado'] = $e;
            if ($area !== null) $p['area'] = $area;
            return $p;
        };
        ?>
        <?= Html::a('Todos', $urlEst(null), ['class' => 'btn-tab-admin' . ($estado === null ? ' active' : '')]) ?>
        <?= Html::a('Pendientes', $urlEst('Pendiente'), ['class' => 'btn-tab-admin' . ($estado === 'Pendiente' ? ' active' : '')]) ?>
        <?= Html::a('En atención', $urlEst('En atención'), ['class' => 'btn-tab-admin' . ($estado === 'En atención' ? ' active' : '')]) ?>
        <?= Html::a('Atendidos', $urlEst('Atendido'), ['class' => 'btn-tab-admin' . ($estado === 'Atendido' ? ' active' : '')]) ?>
        <?= Html::a('Cerrados', $urlEst('Cerrado'), ['class' => 'btn-tab-admin' . ($estado === 'Cerrado' ? ' active' : '')]) ?>
    </nav>

    <div class="admin-card">
        <?= GridView::widget([
            'dataProvider' => $dataProvider,
            'filterModel' => $searchModel,
            'tableOptions' => ['class' => 'table admin-table align-middle mb-0'],
            'headerRowOptions' => ['class' => 'admin-table-head'],
            'summary' => 'Mostrando {begin} a {end} de {total} registros',
            'emptyText' => 'No hay reportes registrados.',
            'columns' => [
                [
                    'attribute' => 'id_reporte',
                    'label' => 'ID',
                    'headerOptions' => ['style' => 'width: 70px'],
                    'enableSorting' => false,
                ],
                [
                    'attribute' => 'fecha_hora_reporte',
                    'label' => 'Fecha',
                    'format' => ['datetime', 'php:d/m/Y H:i'],
                    'enableSorting' => false,
                    'filter' => false,
                ],
                [
                    'attribute' => 'id_sanitario',
                    'label' => 'Sanitario',
                    'format' => 'raw',
                    'value' => function ($m) {
                        if (!$m->sanitario) {
                            return '—';
                        }
                        $edificio = $m->sanitario->edificio ? $m->sanitario->edificio->nombre : '';
                        return Html::encode($m->sanitario->nombre)
                            . ($edificio ? '<br><small class="text-muted">' . Html::encode($edificio) . '</small>' : '');
                    },
                    'filter' => $sanitarios,
                    'enableSorting' => false,
                ],
                [
                    'attribute' => 'id_tipo_reporte',
                    'label' => 'Tipo',
                    'value' => function ($m) {
                        return $m->tipoReporte ? $m->tipoReporte->nombre : '—';
                    },
                    'filter' => $tipos,
                    'enableSorting' => false,
                ],
                [
                    'attribute' => 'area_responsable',
                    'label' => 'Área',
                    'format' => 'raw',
                    'value' => function ($m) {
                        if ($m->area_responsable === 'recursos_materiales') {
                            return '<span class="admin-badge admin-badge-info">Recursos Materiales</span>';
                        }
                        return '<span class="admin-badge admin-badge-active">Intendencia</span>';
                    },
                    'filter' => [
                        'intendencia' => 'Intendencia',
                        'recursos_materiales' => 'Recursos Materiales',
                    ],
                    'enableSorting' => false,
                ],
                [
                    'attribute' => 'prioridad',
                    'label' => 'Prioridad',
                    'format' => 'raw',
                    'value' => function ($m) {
                        return Html::tag(
                            'span',
                            ucfirst($m->prioridad ?: 'normal'),
                            ['class' => 'admin-prioridad admin-prioridad-' . ($m->prioridad ?: 'normal')]
                        );
                    },
                    'filter' => ['baja' => 'Baja', 'normal' => 'Normal', 'alta' => 'Alta', 'urgente' => 'Urgente'],
                    'enableSorting' => false,
                ],
                [
                    'attribute' => 'estado',
                    'label' => 'Estado',
                    'format' => 'raw',
                    'value' => function ($m) {
                        return Html::tag('span', $m->estado, ['class' => 'admin-badge ' . $m->getClaseEstado()]);
                    },
                    'enableSorting' => false,
                    'filter' => false,
                ],
                [
                    'label' => 'Alumno',
                    'format' => 'raw',
                    'value' => function ($m) use ($infoAlumnos) {
                        $info = $infoAlumnos[(int) $m->id_reporte] ?? null;

                        if ($info === null || $info['nombre'] === '') {
                            // reporte creado manualmente (sin verificación)
                            return $m->usuarioReporta
                                ? '<span class="admin-muted-count">' . Html::encode($m->usuarioReporta->getNombreCompleto()) . '</span>'
                                : '<span class="admin-muted-count">—</span>';
                        }

                        return '<div class="small fw-semibold">' . Html::encode($info['nombre']) . '</div>';
                    },
                    'enableSorting' => false,
                    'filter' => false,
                ],
                [
                    'class' => ActionColumn::class,
                    'template' => '{view}',
                    'header' => 'Acciones',
                    'headerOptions' => ['style' => 'width: 100px'],
                    'buttons' => [
                        'view' => function ($url) {
                            return Html::a('Ver', $url, ['class' => 'btn-action-view']);
                        },
                    ],
                    'urlCreator' => function ($action, Reportes $model) {
                        return Url::to([$action, 'id_reporte' => $model->id_reporte]);
                    },
                ],
            ],
        ]); ?>
    </div>
</section>