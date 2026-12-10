<?php

use app\models\MovimientosInventario;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\grid\ActionColumn;
use yii\grid\GridView;

/** @var yii\web\View $this */
/** @var app\models\MovimientosInventarioSearch $searchModel */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var string|null $tipo */
/** @var string|null $desde */
/** @var string|null $hasta */
/** @var app\models\Materiales|null $material */
/** @var app\models\Materiales[] $materialesFiltro */
/** @var array $materialesSeleccionados */

$this->title = $material ? 'Historial · ' . $material->nombre : 'Historial de movimientos';
$this->params['breadcrumbs'][] = ['label' => 'Inventario', 'url' => ['/materiales/index']];
$this->params['breadcrumbs'][] = $this->title;

$formatear = function ($v) {
    return rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
};

// ===== parámetros comunes para export =====
$paramsExport = [];
if (!empty($tipo))   $paramsExport['tipo'] = $tipo;
if (!empty($desde))  $paramsExport['desde'] = $desde;
if (!empty($hasta))  $paramsExport['hasta'] = $hasta;
if (!empty($materialesSeleccionados)) $paramsExport['materiales'] = $materialesSeleccionados;

$csvUrl = array_merge(['export', 'formato' => 'csv'], $paramsExport);
$pdfUrl = array_merge(['export', 'formato' => 'pdf'], $paramsExport);
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Inventario</span>
            <h1 class="admin-page-title"><?= Html::encode($this->title) ?></h1>
            <p class="admin-page-subtitle">
                <?= number_format($dataProvider->getTotalCount()) ?> movimientos según los filtros aplicados
            </p>
        </div>
        <div class="admin-page-actions">
            <?= Html::a('Volver al catálogo', ['/materiales/index'], ['class' => 'btn-secondary-admin']) ?>
        </div>
    </header>

    <!-- ===== form único con todos los filtros ===== -->
     <form method="get" action="/index.php" id="filtros-form" class="admin-filter-bar">
    <input type="hidden" name="r" value="movimientos-inventario/index">
        <?php if ($material): ?>
            <input type="hidden" name="id_material" value="<?= Html::encode($material->id_material) ?>">
        <?php endif; ?>

        <!-- tipo: radios -->
        <div class="admin-filter-tipo">
            <label class="form-label">Tipo</label>
            <div class="filter-tipo-radios">
                <label class="filter-tipo-item <?= empty($tipo) ? 'active' : '' ?>">
                    <input type="radio" name="tipo" value="" <?= empty($tipo) ? 'checked' : '' ?>>
                    <span>Todos</span>
                </label>
                <label class="filter-tipo-item <?= $tipo === 'entrada' ? 'active' : '' ?>">
                    <input type="radio" name="tipo" value="entrada" <?= $tipo === 'entrada' ? 'checked' : '' ?>>
                    <span>Entradas</span>
                </label>
                <label class="filter-tipo-item <?= $tipo === 'salida' ? 'active' : '' ?>">
                    <input type="radio" name="tipo" value="salida" <?= $tipo === 'salida' ? 'checked' : '' ?>>
                    <span>Salidas</span>
                </label>
            </div>
        </div>

        <!-- fechas -->
        <div class="admin-filter-field">
            <label class="form-label" for="desde">Desde</label>
            <input type="date" id="desde" name="desde" value="<?= Html::encode($desde) ?>" class="form-control">
        </div>
        <div class="admin-filter-field">
            <label class="form-label" for="hasta">Hasta</label>
            <input type="date" id="hasta" name="hasta" value="<?= Html::encode($hasta) ?>" class="form-control">
        </div>

        <!-- materiales -->
        <div class="admin-filter-materiales">
            <label class="form-label">Materiales</label>
            <div class="materiales-checklist">
                <?php foreach ($materialesFiltro as $m): ?>
                    <label class="material-check-item">
                        <input type="checkbox"
                               name="materiales[]"
                               value="<?= (int) $m->id_material ?>"
                               <?= in_array((int) $m->id_material, $materialesSeleccionados, true) ? 'checked' : '' ?>>
                        <span><?= Html::encode($m->nombre) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- botones -->
        <div class="admin-filter-actions">
            <?= Html::submitButton(
                '<i class="bi bi-funnel me-1"></i>Filtrar',
                ['class' => 'btn-primary-admin', 'encode' => false]
            ) ?>
            <?= Html::a('Limpiar', ['index'], ['class' => 'btn-cancel-admin']) ?>
        </div>
        <div class="admin-filter-actions ms-auto">
            <?= Html::a(
                '<i class="bi bi-filetype-csv me-1"></i>Descargar CSV',
                $csvUrl,
                ['class' => 'btn-secondary-admin', 'encode' => false]
            ) ?>
            <?= Html::a(
                '<i class="bi bi-filetype-pdf me-1"></i>Descargar PDF',
                $pdfUrl,
                ['class' => 'btn-secondary-admin', 'encode' => false, 'target' => '_blank']
            ) ?>
        </div>
    </form>

    <!-- ===== tabla resultado ===== -->
    <div class="admin-card">
        <?= GridView::widget([
            'dataProvider' => $dataProvider,
            'filterModel' => $searchModel,
            'tableOptions' => ['class' => 'table admin-table align-middle mb-0'],
            'headerRowOptions' => ['class' => 'admin-table-head'],
            'summary' => 'Mostrando {begin} a {end} de {total} registros',
            'emptyText' => 'No hay movimientos con los filtros seleccionados.',
            'columns' => [
                [
                    'attribute' => 'id_movimiento',
                    'label' => 'ID',
                    'headerOptions' => ['style' => 'width: 70px'],
                    'enableSorting' => false,
                ],
                [
                    'attribute' => 'fecha_hora',
                    'label' => 'Fecha',
                    'format' => ['datetime', 'php:d/m/Y H:i'],
                    'enableSorting' => false,
                    'filter' => false,
                ],
                [
                    'label' => 'Tipo',
                    'format' => 'raw',
                    'value' => function ($m) {
                        $esEntrada = stripos($m->tipo_movimiento, 'entrada') !== false;
                        $clase = $esEntrada ? 'admin-badge-active' : 'admin-badge-info';
                        return '<span class="admin-badge ' . $clase . '">'
                            . Html::encode($m->tipo_movimiento) . '</span>';
                    },
                    'enableSorting' => false,
                    'filter' => false,
                ],
                [
                    'label' => 'Material',
                    'value' => function ($m) {
                        return $m->material ? $m->material->nombre : '—';
                    },
                    'enableSorting' => false,
                    'filter' => false,
                ],
                [
                    'attribute' => 'cantidad',
                    'label' => 'Cantidad',
                    'value' => function ($m) use ($formatear) {
                        $unidad = $m->material ? $m->material->unidad_medida : '';
                        return $formatear($m->cantidad) . ' ' . $unidad;
                    },
                    'enableSorting' => false,
                    'filter' => false,
                ],
                [
                    'label' => 'Destino',
                    'value' => function ($m) {
                        if ($m->edificio) return $m->edificio->nombre;
                        return '—';
                    },
                    'enableSorting' => false,
                    'filter' => false,
                ],
                [
                    'label' => 'Receptor',
                    'value' => function ($m) {
                        return $m->getNombreReceptor() ?: '—';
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
                    'urlCreator' => function ($action, MovimientosInventario $model) {
                        return Url::to([$action, 'id_movimiento' => $model->id_movimiento]);
                    },
                ],
            ],
        ]); ?>
    </div>
</section>

<?php
$this->registerJs(<<<JS
(function () {
    // resaltar visualmente el tipo seleccionado
    var radios = document.querySelectorAll('.filter-tipo-item input[type="radio"]');
    radios.forEach(function (radio) {
        radio.addEventListener('change', function () {
            document.querySelectorAll('.filter-tipo-item').forEach(function (lbl) {
                lbl.classList.remove('active');
            });
            if (radio.checked) {
                radio.closest('.filter-tipo-item').classList.add('active');
            }
        });
    });
})();
JS
);