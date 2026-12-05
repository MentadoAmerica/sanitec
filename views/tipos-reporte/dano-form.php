<?php

use app\models\TiposDano;
use yii\bootstrap5\ActiveForm;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\TiposDano $model */
/** @var array $tiposReporte */
/** @var array $categorias */

$this->title = $model->isNewRecord ? 'Nuevo tipo de daño' : 'Editar tipo de daño';
$this->params['breadcrumbs'][] = ['label' => 'Tipos de daños especiales', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Cuestionario especial</span>
            <h1 class="admin-page-title"><?= Html::encode($this->title) ?></h1>
        </div>
    </header>

    <div class="admin-card admin-form">
        <?php $form = ActiveForm::begin(['id' => 'tipo-dano-form']); ?>
        <div class="row g-3">
            <div class="col-md-6">
                <?= $form->field($model, 'nombre')->textInput(['maxlength' => 100, 'class' => 'form-control text-uppercase']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($model, 'prioridad_default')->dropDownList(TiposDano::PRIORIDADES, ['class' => 'form-select']) ?>
            </div>
            <div class="col-md-3">
                <?= $form->field($model, 'estado')->dropDownList([1 => 'Activo', 0 => 'Inactivo'], ['class' => 'form-select']) ?>
            </div>
            <div class="col-md-6">
                <?= $form->field($model, 'id_tipo_reporte')->dropDownList($tiposReporte, ['class' => 'form-select', 'prompt' => 'Selecciona el tipo de reporte'])
                    ->hint('El reporte se agrupa por este tipo y llega al área configurada en él.') ?>
            </div>
            <?php if ($model->hasAttribute('id_categoria_dano')): ?>
                <div class="col-md-4">
                    <?= $form->field($model, 'id_categoria_dano')->dropDownList($categorias, ['class' => 'form-select', 'prompt' => 'Sin categoría']) ?>
                </div>
                <div class="col-md-2">
                    <?= $form->field($model, 'orden')->input('number', ['min' => 0, 'max' => 9999]) ?>
                </div>
            <?php endif; ?>
            <div class="col-12">
                <?= $form->field($model, 'descripcion')->textarea(['rows' => 2, 'maxlength' => 1000])
                    ->hint('Se muestra al alumno como orientación.') ?>
            </div>
        </div>
        <div class="admin-form-actions">
            <?= Html::a('Cancelar', ['index'], ['class' => 'btn-cancel-admin']) ?>
            <?= Html::submitButton('Guardar', ['class' => 'btn-primary-admin']) ?>
        </div>
        <?php ActiveForm::end(); ?>
    </div>
</section>
