<?php

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;

/** @var yii\web\View $this */
/** @var app\models\HorariosServicioSocial $model */
/** @var yii\bootstrap5\ActiveForm $form */

$dias = [
    'Lunes' => 'Lunes',
    'Martes' => 'Martes',
    'Miércoles' => 'Miércoles',
    'Jueves' => 'Jueves',
    'Viernes' => 'Viernes',
    'Sábado' => 'Sábado',
    'Domingo' => 'Domingo',
];

$opcionesTurno = [
    'Matutino' => 'Matutino',
    'Vespertino' => 'Vespertino',
];

// si el modelo ya tiene un turno no contemplado (por datos viejos), agregarlo para no perderlo
if (!empty($model->nombre_turno) && !isset($opcionesTurno[$model->nombre_turno])) {
    $opcionesTurno[$model->nombre_turno] = $model->nombre_turno;
}
?>

<div class="admin-form">
    <?php $form = ActiveForm::begin([
        'id' => 'horarios-servicio-social-form',
        'fieldConfig' => [
            'labelOptions' => ['class' => 'form-label'],
            'inputOptions' => ['class' => 'form-control'],
        ],
    ]); ?>

    <div class="row g-3">
        <div class="col-md-6">
            <?= $form->field($model, 'nombre_turno')->dropDownList(
                $opcionesTurno,
                ['prompt' => 'Selecciona el turno', 'class' => 'form-select']
            ) ?>
        </div>
        <div class="col-md-6">
            <?= $form->field($model, 'dia_semana')->dropDownList(
                $dias,
                ['prompt' => 'Selecciona un día', 'class' => 'form-select']
            ) ?>
        </div>
        <div class="col-md-6">
            <?= $form->field($model, 'hora_inicio')->input('time') ?>
        </div>
        <div class="col-md-6">
            <?= $form->field($model, 'hora_fin')->input('time') ?>
        </div>
        <div class="col-md-6">
            <?= $form->field($model, 'estado')->dropDownList(
                [1 => 'Activo', 0 => 'Inactivo'],
                ['class' => 'form-select']
            ) ?>
        </div>
    </div>

    <div class="admin-alert admin-alert-warning mt-3 mb-0">
        <i class="bi bi-info-circle-fill"></i>
        <div>
            <strong>Reglas del horario:</strong>
            <ul class="mb-0 mt-1" style="padding-left:18px;">
                <li>La hora de término debe ser mayor a la hora de inicio.</li>
                <li>No se permiten dos bloques del mismo turno y día que se crucen.</li>
                <li>Sí se permiten bloques adyacentes (por ejemplo 08:00-09:00 y 09:00-10:00).</li>
            </ul>
        </div>
    </div>

    <div class="admin-form-actions">
        <?= Html::submitButton('Guardar', ['class' => 'btn-primary-admin']) ?>
        <?= Html::a('Cancelar', ['index'], ['class' => 'btn-cancel-admin']) ?>
    </div>

    <?php ActiveForm::end(); ?>
</div>