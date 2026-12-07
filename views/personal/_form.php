<?php

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;

/** @var yii\web\View $this */
/** @var app\models\Personal $model */
/** @var array $cuentas */

$cuentas = $cuentas ?? ['' => 'Sin cuenta (solo tarjeta)'];
?>

<div class="admin-form">
    <?php $form = ActiveForm::begin([
        'id' => 'personal-form',
        'fieldConfig' => [
            'labelOptions' => ['class' => 'form-label'],
            'inputOptions' => ['class' => 'form-control'],
        ],
    ]); ?>

    <div class="row g-3">
        <div class="col-12">
            <?= $form->field($model, 'id_usuario')->dropDownList(
                $cuentas,
                ['class' => 'form-select']
            )->hint('Cuenta del personal. Cada cuenta solo puede tener un registro de personal.') ?>
        </div>

        <div class="col-md-6">
            <?= $form->field($model, 'tipo_personal')->textInput([
                'maxlength' => 50,
                'placeholder' => 'intendente, supervisor, encargado',
            ]) ?>
        </div>

        <div class="col-md-6">
            <?= $form->field($model, 'estado')->dropDownList(
                [1 => 'Activo', 0 => 'Inactivo'],
                ['class' => 'form-select']
            ) ?>
        </div>

        <div class="col-12">
            <?= $form->field($model, 'identificador')->textInput([
                'maxlength' => 100,
                'placeholder' => 'Número de tarjeta institucional',
            ])->hint('Es único por persona. Es el que se lee al registrar entrada/salida del servicio.') ?>
        </div>
    </div>

    <div class="admin-form-actions">
        <?= Html::submitButton('Guardar', ['class' => 'btn-primary-admin']) ?>
        <?= Html::a('Cancelar', ['index'], ['class' => 'btn-cancel-admin']) ?>
    </div>

    <?php ActiveForm::end(); ?>
</div>