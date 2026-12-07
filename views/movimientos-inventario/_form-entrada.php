<?php

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;
use app\models\Materiales;

/** @var yii\web\View $this */
/** @var app\models\MovimientosInventario $model */

$materiales = Materiales::find()
    ->where(['estado' => 1])
    ->orderBy(['nombre' => SORT_ASC])
    ->asArray()
    ->all();

$opcionesMateriales = [];
$dataMateriales = [];
foreach ($materiales as $m) {
    $opcionesMateriales[$m['id_material']] = $m['nombre'];
    $dataMateriales[$m['id_material']] = [
        'unidad' => $m['unidad_medida'] ?: 'pieza',
        'costo' => $m['costo_unitario'] !== null ? (float) $m['costo_unitario'] : null,
    ];
}
?>

<div class="admin-form">
    <?php $form = ActiveForm::begin([
        'id' => 'entrada-form',
        'options' => ['enctype' => 'multipart/form-data'],
        'fieldConfig' => [
            'labelOptions' => ['class' => 'form-label'],
            'inputOptions' => ['class' => 'form-control'],
        ],
    ]); ?>

    <input type="hidden" name="tipo" value="entrada">
    <?= $form->field($model, 'tipo_movimiento')->hiddenInput([
        'value' => 'Entrada por compra',
    ])->label(false) ?>
    <?= $form->field($model, 'fecha_hora')->hiddenInput([
        'value' => date('Y-m-d H:i:s'),
    ])->label(false) ?>

    <div class="row g-3">
        <div class="col-md-6">
            <?= $form->field($model, 'id_material')->dropDownList(
                $opcionesMateriales,
                [
                    'prompt' => 'Selecciona un material',
                    'class' => 'form-select',
                    'id' => 'entrada-material',
                ]
            ) ?>
        </div>

        <div class="col-md-3">
            <label class="form-label" for="entrada-cantidad">
                Cantidad <span id="entrada-unidad" class="text-muted small"></span>
            </label>
            <?= $form->field($model, 'cantidad', [
                'template' => '{input}{error}',
                'options' => ['class' => 'mb-0'],
            ])->textInput([
                'type' => 'number',
                'step' => '0.01',
                'min' => '0.01',
                'id' => 'entrada-cantidad',
                'placeholder' => '0',
            ])->label(false) ?>
        </div>

        <div class="col-md-3">
            <label class="form-label" for="entrada-costo">Costo unitario</label>
            <?= $form->field($model, 'costo_unitario', [
                'template' => '{input}{error}',
                'options' => ['class' => 'mb-0'],
            ])->textInput([
                'type' => 'number',
                'step' => '0.01',
                'min' => '0',
                'id' => 'entrada-costo',
                'placeholder' => 'Sin costo',
            ])->label(false) ?>
        </div>

        <div class="col-md-6">
            <?= $form->field($model, 'proveedor')->textInput(['maxlength' => true]) ?>
        </div>
        <div class="col-md-6">
            <?= $form->field($model, 'folio_documento')->textInput(['maxlength' => true]) ?>
        </div>
        <div class="col-12">
            <?= $form->field($model, 'observaciones')->textarea(['rows' => 3]) ?>
        </div>
    </div>

    <div class="admin-form-actions">
        <?= Html::submitButton('Registrar entrada', ['class' => 'btn-primary-admin']) ?>
        <?= Html::a('Cancelar', ['index'], ['class' => 'btn-cancel-admin']) ?>
    </div>

    <?php ActiveForm::end(); ?>
</div>

<?php
$dataJson = json_encode($dataMateriales, JSON_UNESCAPED_UNICODE);
$this->registerJs(<<<JS
(function () {
    var materialSelect = document.getElementById('entrada-material');
    var unidadSpan = document.getElementById('entrada-unidad');
    var costoInput = document.getElementById('entrada-costo');
    if (!materialSelect) return;

    var mapa = {$dataJson};

   function actualizar() {
    var id = materialSelect.value;
    var info = mapa[id];

    if (!info) {
        unidadSpan.textContent = '';
        costoInput.value = '';
        return;
    }

    unidadSpan.textContent = '(' + info.unidad + ')';

    // siempre reemplazar el costo con el del material seleccionado
    costoInput.value = info.costo !== null ? info.costo.toFixed(2) : '';
}   

    materialSelect.addEventListener('change', actualizar);
    actualizar();
})();
JS
);