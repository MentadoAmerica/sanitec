<?php

use yii\bootstrap5\ActiveForm;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\SeccionesVerificacion $model */

$this->title = $model->isNewRecord ? 'Nueva sección' : 'Editar sección';
$this->params['breadcrumbs'][] = ['label' => 'Secciones del cuestionario', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Cuestionario general</span>
            <h1 class="admin-page-title"><?= Html::encode($this->title) ?></h1>
        </div>
    </header>

    <div class="admin-card admin-form">
        <?php $form = ActiveForm::begin(['id' => 'seccion-form']); ?>
        <div class="row g-3">
            <div class="col-md-6">
                <?= $form->field($model, 'nombre')->textInput(['maxlength' => 150]) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($model, 'clave')->textInput([
                    'maxlength' => 50,
                    'readonly' => !$model->isNewRecord,
                    'placeholder' => 'ej. accesibilidad',
                ])->hint('Identificador interno estable (minúsculas y guion bajo). No cambia después de crearse.') ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($model, 'orden')->input('number', ['min' => 0, 'max' => 9999]) ?>
            </div>
            <div class="col-12">
                <?= $form->field($model, 'descripcion')->textarea(['rows' => 2, 'maxlength' => 1000]) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($model, 'estado')->dropDownList([1 => 'Activa', 0 => 'Inactiva'], ['class' => 'form-select']) ?>
            </div>
        </div>
        <div class="admin-form-actions">
            <?= Html::a('Cancelar', ['index'], ['class' => 'btn-cancel-admin']) ?>
            <?= Html::submitButton('Guardar', ['class' => 'btn-primary-admin']) ?>
        </div>
        <?php ActiveForm::end(); ?>
    </div>
</section>
