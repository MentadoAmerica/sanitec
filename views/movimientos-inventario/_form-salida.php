<?php

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;
use app\models\Materiales;
use app\models\Personal;
use app\models\Edificios;
use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var app\models\MovimientosInventario $model */

// ---------- Datos ----------
$materialesList = Materiales::find()
    ->where(['estado' => 1])
    ->orderBy(['nombre' => SORT_ASC])
    ->all();

$materiales = [];
foreach ($materialesList as $m) {
    $materiales[$m->id_material] = $m->nombre;
}

$personal = Personal::find()->where(['estado' => 1])->all();

$edificios = Edificios::find()
    ->where(['estado' => 1])
    ->orderBy(['nombre' => SORT_ASC])
    ->select(['nombre', 'id_edificio'])
    ->indexBy('id_edificio')
    ->column();

$observacionesRapidas = [
    'Entrega completa',
    'Entrega parcial',
    'Material dañado',
    'Material pendiente de entregar',
    'Otro',
];

// ---------- Helper: resolver imagen ----------
$getMaterialImage = function ($idMaterial) {
    $rel = 'img/materiales/' . $idMaterial . '.jpg';
    $fs  = Yii::getAlias('@webroot/') . $rel;
    return file_exists($fs) ? Url::to('@web/' . $rel) : Url::to('@web/img/materiales/default.jpg');
};

$this->registerCssFile('@web/css/form-salida.css'); // opcional si lo separas
$this->registerJsFile('@web/js/form-salida.js', ['depends' => [\yii\web\JqueryAsset::class]]);
?>

<div class="admin-form">

    <div class="entrega-header mb-4">
        <span class="admin-eyebrow">Departamento de almacén · SANITEC</span>
        <h1 class="h3 mb-1">Registro de entrega de materiales</h1>
        <p class="admin-muted-label mb-0">
            Toca una tarjeta para elegir el material, ajusta la cantidad con <b>+</b> / <b>−</b> y marca al receptor.
        </p>
    </div>

    <?php $form = ActiveForm::begin([
        'id' => 'salida-form',
        'fieldConfig' => [
            'labelOptions' => ['class' => 'form-label'],
            'inputOptions' => ['class' => 'form-control'],
        ],
    ]); ?>

    <input type="hidden" name="tipo" value="salida">
    <?= $form->field($model, 'tipo_movimiento')->hiddenInput(['value' => 'salida'])->label(false) ?>

    <!-- 1. MATERIAL (tarjetas, selección única vía radio) -->
    <section class="entrega-paso mb-4">
        <h2 class="entrega-paso-titulo"><span class="paso-num">1</span> Seleccionar material</h2>

        <div class="row g-3">
            <?php foreach ($materialesList as $m): ?>
                <div class="col-6 col-md-4 col-lg-3">
                    <label class="material-card" data-material-id="<?= (int)$m->id_material ?>">
                        <?= Html::radio(
                            'MovimientosInventario[material]',
                            false,
                            [
                                'value'   => $m->id_material,
                                'class'   => 'material-radio visually-hidden',
                                'id'      => 'mat-' . $m->id_material,
                                'required'=> true,
                            ]
                        ) ?>
                        <div class="material-card-img-wrap">
                            <img src="<?= Html::encode($getMaterialImage($m->id_material)) ?>"
                                 alt="<?= Html::encode($m->nombre) ?>"
                                 class="material-card-img" loading="lazy">
                        </div>
                        <div class="material-card-body">
                            <span class="material-card-name"><?= Html::encode($m->nombre) ?></span>
                            <span class="material-card-btn">Seleccionar</span>
                        </div>
                    </label>
                </div>
            <?php endforeach; ?>
        </div>
        <?= Html::error($model, 'material', ['class' => 'text-danger small d-block mt-2']) ?>
    </section>

    <!-- 2. CANTIDAD (botones +/-) -->
    <section class="entrega-paso mb-4" id="paso-cantidad" style="display:none;">
        <h2 class="entrega-paso-titulo"><span class="paso-num">2</span> Indicar cantidad</h2>

        <div class="cantidad-card">
            <div>
                <span class="cantidad-material-nombre" id="cantidad-nombre">—</span>
                <span class="text-muted small" id="cantidad-unidad"></span>
            </div>

            <div class="cantidad-control">
                <button type="button" class="btn-cantidad btn-menos" aria-label="Disminuir cantidad">−</button>
                <?= Html::activeTextInput($model, 'cantidad', [
                    'id'         => 'input-cantidad',
                    'class'      => 'form-control cantidad-input',
                    'type'       => 'number',
                    'min'        => '0.01',
                    'step'       => '0.01',
                    'value'      => $model->cantidad ?: 1,
                    'inputmode'  => 'decimal',
                ]) ?>
                <button type="button" class="btn-cantidad btn-mas" aria-label="Aumentar cantidad">+</button>
            </div>
        </div>
        <?= Html::error($model, 'cantidad', ['class' => 'text-danger small d-block mt-2']) ?>
    </section>

    <!-- 3. PERSONAL RECEPTOR (radios visibles) -->
    <section class="entrega-paso mb-4">
        <h2 class="entrega-paso-titulo"><span class="paso-num">3</span> Personal receptor</h2>
        <p class="text-muted small mb-2">Opcional si solo se destina a un edificio.</p>

        <div class="row g-2">
            <?php foreach ($personal as $p):
                $nombre = $p->usuario
                    ? $p->usuario->getNombreCompleto()
                    : ucfirst($p->tipo_personal) . ' · ' . $p->identificador;
            ?>
                <div class="col-12 col-md-6">
                    <label class="receptor-item">
                        <?= Html::radio(
                            'MovimientosInventario[id_personal_receptor]',
                            false,
                            [
                                'value' => $p->id_personal,
                                'class' => 'receptor-radio visually-hidden',
                                'id'    => 'rec-' . $p->id_personal,
                            ]
                        ) ?>
                        <span class="receptor-check" aria-hidden="true"></span>
                        <span class="receptor-nombre"><?= Html::encode($nombre) ?></span>
                    </label>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 4. EDIFICIO -->
    <section class="entrega-paso mb-4">
        <h2 class="entrega-paso-titulo"><span class="paso-num">4</span> Edificio destino</h2>
        <?= $form->field($model, 'id_edificio')->dropDownList(
            $edificios,
            ['prompt' => 'Sin edificio específico', 'class' => 'form-select']
        )->label(false) ?>
    </section>

    <!-- 5. OBSERVACIONES -->
    <section class="entrega-paso mb-4">
        <h2 class="entrega-paso-titulo"><span class="paso-num">5</span> Observaciones</h2>

        <div class="observaciones-rapidas mb-3">
            <?php foreach ($observacionesRapidas as $texto): ?>
                <label class="obs-chip">
                    <input type="checkbox" class="obs-checkbox visually-hidden" value="<?= Html::encode($texto) ?>">
                    <span class="obs-chip-texto"><?= Html::encode($texto) ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <?= $form->field($model, 'observaciones')->textarea([
            'rows'        => 3,
            'id'          => 'input-observaciones',
            'placeholder' => 'Observación adicional (opcional)',
        ])->label('Observación adicional (opcional)') ?>
    </section>

    <div class="admin-form-actions">
        <?= Html::submitButton('Registrar entrega', ['class' => 'btn-primary-admin']) ?>
        <?= Html::a('Cancelar', ['index'], ['class' => 'btn-cancel-admin']) ?>
    </div>

    <?php ActiveForm::end(); ?>
</div>