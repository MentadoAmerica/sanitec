<?php

use app\models\Reportes;
use yii\grid\GridView;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var array $filtros */
/** @var array $edificios */
/** @var array $sanitarios */
/** @var array $tiposDano */

$this->title = 'Reportes especiales';
$this->params['breadcrumbs'][] = $this->title;
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Recursos Materiales</span>
            <h1 class="admin-page-title">Reportes especiales</h1>
        </div>
    </header>

    <div class="admin-card mb-3">
        <?= Html::beginForm(['index'], 'get', ['class' => 'row g-2 align-items-end']) ?>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label" for="f-edificio">Edificio</label>
                <?= Html::dropDownList('id_edificio', $filtros['id_edificio'] ?: null, $edificios, ['prompt' => 'Todos', 'class' => 'form-select', 'id' => 'f-edificio']) ?>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label" for="f-sanitario">Sanitario</label>
                <?= Html::dropDownList('id_sanitario', $filtros['id_sanitario'] ?: null, $sanitarios, ['prompt' => 'Todos', 'class' => 'form-select', 'id' => 'f-sanitario']) ?>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label" for="f-tipo">Tipo de daño</label>
                <?= Html::dropDownList('id_tipo_dano', $filtros['id_tipo_dano'] ?: null, $tiposDano, ['prompt' => 'Todos', 'class' => 'form-select', 'id' => 'f-tipo']) ?>
            </div>
            <div class="col-6 col-md-3 col-xl-1">
                <label class="form-label" for="f-prioridad">Prioridad</label>
                <?= Html::dropDownList('prioridad', $filtros['prioridad'] ?: null, Reportes::PRIORIDADES, ['prompt' => 'Todas', 'class' => 'form-select', 'id' => 'f-prioridad']) ?>
            </div>
            <div class="col-6 col-md-3 col-xl-1">
                <label class="form-label" for="f-estado">Estado</label>
                <?= Html::dropDownList('estado', $filtros['estado'] ?: null, array_combine(Reportes::ESTADOS, Reportes::ESTADOS), ['prompt' => 'Todos', 'class' => 'form-select', 'id' => 'f-estado']) ?>
            </div>
            <div class="col-6 col-md-3 col-xl-1">
                <label class="form-label" for="f-desde">Desde</label>
                <input type="date" name="desde" id="f-desde" class="form-control" value="<?= Html::encode($filtros['desde']) ?>">
            </div>
            <div class="col-6 col-md-3 col-xl-1">
                <label class="form-label" for="f-hasta">Hasta</label>
                <input type="date" name="hasta" id="f-hasta" class="form-control" value="<?= Html::encode($filtros['hasta']) ?>">
            </div>
            <div class="col-12 col-md-3 col-xl-2 d-flex gap-2">
                <button type="submit" class="btn-primary-admin">Filtrar</button>
                <?= Html::a('Limpiar', ['index'], ['class' => 'btn-cancel-admin']) ?>
            </div>
        <?= Html::endForm() ?>
    </div>

    <div class="admin-card">
        <?= GridView::widget([
            'dataProvider' => $dataProvider,
            'tableOptions' => ['class' => 'table admin-table align-middle mb-0'],
            'headerRowOptions' => ['class' => 'admin-table-head'],
            'summary' => 'Mostrando {begin} a {end} de {totalCount} reportes',
            'emptyText' => 'No hay reportes especiales con estos filtros.',
            'columns' => [
                [
                    'label' => 'Folio',
                    'value' => static fn ($r) => '#' . $r['id_reporte'],
                ],
                [
                    'label' => 'Tipo de daño',
                    'value' => static fn ($r) => $r['tipos_dano'] ?: $r['tipo_reporte'],
                ],
                [
                    'label' => 'Edificio · Sanitario',
                    'value' => static fn ($r) => $r['edificio'] . ' · ' . $r['sanitario'],
                ],
                [
                    'label' => 'Artículos',
                    'format' => 'raw',
                    'value' => static fn ($r) => '<span class="admin-count-chip">' . (int) $r['articulos'] . '</span>',
                ],
                [
                    'label' => 'Ubicaciones',
                    'value' => static fn ($r) => $r['ubicaciones'] ? mb_strimwidth((string) $r['ubicaciones'], 0, 90, '…') : '—',
                ],
                [
                    'label' => 'Prioridad',
                    'format' => 'raw',
                    'value' => static fn ($r) => Html::tag('span', Html::encode(ucfirst($r['prioridad'] ?: 'normal')),
                        ['class' => 'admin-prioridad admin-prioridad-' . Html::encode($r['prioridad'] ?: 'normal')]),
                ],
                [
                    'label' => 'Estado',
                    'value' => static fn ($r) => $r['estado'],
                ],
                [
                    'label' => 'Fecha',
                    'value' => static fn ($r) => Yii::$app->formatter->asDatetime($r['fecha_hora_reporte'], 'php:d/m/Y H:i'),
                ],
                [
                    'label' => 'Alumno responsable',
                    'value' => static fn ($r) => $r['alumno'] ?: '—',
                ],
                [
                    'label' => 'Evidencias',
                    'format' => 'raw',
                    'value' => static fn ($r) => (int) $r['evidencias'] + (!empty($r['evidencia_foto']) ? 1 : 0) > 0
                        ? '<i class="bi bi-camera"></i> ' . ((int) $r['evidencias'] + (!empty($r['evidencia_foto']) ? 1 : 0))
                        : '<span class="admin-muted-count">—</span>',
                ],
                [
                    'label' => '',
                    'format' => 'raw',
                    'value' => static fn ($r) => Html::a('Ver detalle', ['/reportes/view', 'id_reporte' => $r['id_reporte']], ['class' => 'btn-action-view']),
                    'contentOptions' => ['class' => 'text-end'],
                ],
            ],
        ]) ?>
    </div>
</section>
