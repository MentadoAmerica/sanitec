<?php

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;
use app\models\Edificios;

/** @var yii\web\View $this */
/** @var app\models\Sanitarios $model */
/** @var yii\bootstrap5\ActiveForm $form */

$edificios = Edificios::find()
    ->where(['estado' => 1])
    ->orderBy(['nombre' => SORT_ASC])
    ->select(['nombre', 'id_edificio'])
    ->indexBy('id_edificio')
    ->column();

// valores internos del tipo (se guardan tal cual); si el registro tiene otro valor heredado, se conserva como opción
$tipos = ['Hombres' => 'Hombres', 'Mujeres' => 'Mujeres', 'Mixto' => 'Mixto'];
if ($model->tipo !== null && $model->tipo !== '' && !isset($tipos[$model->tipo])) {
    $tipos[$model->tipo] = $model->tipo;
}
?>

<div class="admin-form">
    <?php $form = ActiveForm::begin([
        'id' => 'sanitarios-form',
        'fieldConfig' => [
            'labelOptions' => ['class' => 'form-label'],
            'inputOptions' => ['class' => 'form-control'],
        ],
    ]); ?>

    <div class="row g-3">
        <div class="col-md-4">
            <?= $form->field($model, 'id_edificio')->dropDownList(
                $edificios,
                ['prompt' => 'Selecciona un edificio', 'class' => 'form-select']
            ) ?>
        </div>
        <div class="col-md-4">
            <?= $form->field($model, 'nombre')->textInput([
                'maxlength' => true,
                'placeholder' => 'Por ejemplo R1-01',
                'class' => 'form-control text-uppercase',
            ]) ?>
        </div>
        <div class="col-md-4">
            <?= $form->field($model, 'tipo')->dropDownList(
                $tipos,
                ['prompt' => 'Selecciona un tipo', 'class' => 'form-select']
            ) ?>
        </div>
        <div class="col-md-8">
            <?= $form->field($model, 'ubicacion')->textInput([
                'maxlength' => true,
                'placeholder' => 'Ubicación específica dentro del edificio',
                'class' => 'form-control text-uppercase',
            ]) ?>
        </div>
        <div class="col-md-4">
            <?= $form->field($model, 'estado')->dropDownList(
                [1 => 'Activo', 0 => 'Inactivo'],
                ['class' => 'form-select']
            ) ?>
        </div>
        <div class="col-12">
            <div class="form-label"><?= Html::encode($model->getAttributeLabel('codigo_qr')) ?></div>
            <?php if ($model->isNewRecord || trim((string) $model->codigo_qr) === ''): ?>
                <p class="form-text mb-0">Se genera automáticamente al guardar el sanitario.</p>
            <?php else: ?>
                <code class="admin-code-chip"><?= Html::encode($model->codigo_qr) ?></code>
                <p class="form-text mb-0">Se genera automáticamente y se conserva al editar.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="admin-form-actions">
        <?= Html::submitButton('Guardar', ['class' => 'btn-primary-admin']) ?>
        <?= Html::a('Cancelar', ['index'], ['class' => 'btn-cancel-admin']) ?>
    </div>

    <?php ActiveForm::end(); ?>
</div>