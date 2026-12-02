<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\AlumnosServicioSocial $model */

$this->title = 'Editar alumno de servicio social';

$nombre = $model->usuario ? $model->usuario->getNombreCompleto() : 'alumno';
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Servicio Social</span>
            <h1 class="admin-page-title">Editar alumno</h1>
            <p class="admin-page-subtitle"><?= Html::encode($nombre) ?></p>
        </div>
        <div class="admin-page-actions">
            <?= Html::a('Volver al detalle', ['view', 'id_alumno' => $model->id_alumno], ['class' => 'btn-cancel-admin']) ?>
        </div>
    </header>

    <?= $this->render('_form', ['model' => $model]) ?>
</section>