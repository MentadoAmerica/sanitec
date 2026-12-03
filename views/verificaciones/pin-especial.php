<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\Verificaciones $verificacion */

$this->title = 'Revisión especial pendiente';
$sanitario = $verificacion->sanitario;
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Ronda en curso · Revisión especial</span>
            <h1 class="admin-page-title">Identifica al alumno responsable</h1>
            <p class="admin-page-subtitle">
                <?= Html::encode($sanitario ? $sanitario->nombre : '') ?>
                · <?= Html::encode(Yii::$app->formatter->asDate($verificacion->fecha_hora_inicio, 'php:d/m/Y')) ?>
            </p>
        </div>
    </header>

    <div class="admin-card" style="max-width: 460px;">
        <p class="admin-muted-count mb-3">
            El cuestionario general ya fue guardado. Solo el alumno que lo realizó puede continuar con la revisión especial:
            ingresa su PIN.
        </p>
        <?= Html::beginForm(['identificar-especial', 'id_verificacion' => (int) $verificacion->id_verificacion], 'post') ?>
            <input type="password" name="pin" class="form-control verif-pin-input" inputmode="numeric"
                   pattern="[0-9]{4,10}" maxlength="10" placeholder="••••••" autocomplete="off" required autofocus>
            <div class="admin-form-actions">
                <?= Html::a('Volver a las rondas', ['/rondas-programadas/index'], ['class' => 'btn-cancel-admin']) ?>
                <button type="submit" class="btn-primary-admin">Continuar</button>
            </div>
        <?= Html::endForm() ?>
    </div>
</section>
