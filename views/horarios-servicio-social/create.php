<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\HorariosServicioSocial $model */

$this->title = 'Nuevo turno';
$this->params['breadcrumbs'][] = ['label' => 'Horarios y asignaciones', 'url' => ['horarios-personal/index']];
$this->params['breadcrumbs'][] = $this->title;
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Administración</span>
            <h1 class="admin-page-title">Nuevo turno de servicio social</h1>
        </div>
    </header>

    <div class="admin-card">
        <?= $this->render('_form', ['model' => $model]) ?>
    </div>
</section>