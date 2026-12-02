<?php

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;
use app\models\Usuarios;
use app\models\AlumnosServicioSocial;

/** @var yii\web\View $this */
/** @var app\models\AlumnosServicioSocial $model */
/** @var yii\bootstrap5\ActiveForm $form */

$idsYaVinculados = AlumnosServicioSocial::find()
    ->select('id_usuario')
    ->where(['IS NOT', 'id_usuario', null])
    ->andWhere(['NOT', ['id_usuario' => $model->id_usuario ?: 0]])
    ->column();

$usuariosDisponibles = Usuarios::find()
    ->where(['estado' => 1, 'id_rol' => 2])
    ->andWhere(['NOT IN', 'id_usuario', $idsYaVinculados])
    ->orderBy(['nombre' => SORT_ASC])
    ->all();

$opcionesUsuarios = [];
foreach ($usuariosDisponibles as $u) {
    $opcionesUsuarios[$u->id_usuario] = $u->getNombreCompleto() . ' · ' . $u->correo;
}

$hayUsuariosSinAsignar = count($usuariosDisponibles) > 0;
$tienePin = !$model->isNewRecord && $model->tienePinGuardado();
?>

<div class="admin-form">
    <?php if (!$hayUsuariosSinAsignar && $model->isNewRecord): ?>
        <div class="admin-alert admin-alert-warning">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <div>
                <strong>No hay cuentas disponibles.</strong>
                Primero crea la cuenta del alumno en
                <?= Html::a('Usuarios', ['/usuarios/index'], ['class' => 'fw-semibold']) ?>
                con rol <em>Servicio Social</em>, luego regresa aquí a vincularla.
            </div>
        </div>
    <?php endif; ?>

    <?php $form = ActiveForm::begin([
        'id' => 'alumnos-servicio-social-form',
        // sin estado verde: solo se marcan los errores
        'successCssClass' => '',
        'fieldConfig' => [
            'labelOptions' => ['class' => 'form-label'],
            'inputOptions' => ['class' => 'form-control'],
            'options' => ['class' => 'mb-0'],
        ],
    ]); ?>

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <div class="admin-card h-100">
                <h3 class="admin-form-section-title mb-3">Datos del alumno</h3>
                <div class="row g-3">
                    <div class="col-12">
                        <?= $form->field($model, 'id_usuario')->dropDownList(
                            $opcionesUsuarios,
                            [
                                'prompt' => 'Selecciona una cuenta',
                                'class' => 'form-select',
                                'disabled' => !$hayUsuariosSinAsignar && $model->isNewRecord,
                            ]
                        )->hint($model->isNewRecord ? false : 'Al cambiar la cuenta se actualiza la vinculación del alumno.') ?>
                    </div>
                    <div class="col-12 col-sm-7">
                        <?= $form->field($model, 'matricula')->textInput([
                            'maxlength' => true,
                            'placeholder' => 'Número de control',
                        ]) ?>
                    </div>
                    <div class="col-12 col-sm-5">
                        <?= $form->field($model, 'estado')->dropDownList(
                            [1 => 'Activo', 0 => 'Inactivo'],
                            ['class' => 'form-select']
                        ) ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="admin-card h-100">
                <h3 class="admin-form-section-title mb-3">PIN personal</h3>
                <div class="row g-3">
                    <?php if (!$model->isNewRecord): ?>
                        <div class="col-12">
                            <div class="form-label">PIN actual</div>
                            <?= $tienePin
                                ? '<code class="admin-code-chip">••••••</code>'
                                : '<span class="admin-muted-count">sin PIN</span>' ?>
                        </div>
                    <?php endif; ?>
                    <div class="col-12 col-sm-7">
                        <?= $form->field($model, 'pin')->textInput([
                            'maxlength' => 10,
                            'value' => '',
                            'autocomplete' => 'off',
                        ])->label($model->isNewRecord ? 'PIN personal' : 'Nuevo PIN')->hint(
                            $model->isNewRecord || !$tienePin
                                ? 'Vacío = se genera uno automáticamente.'
                                : 'Vacío = se conserva el PIN existente.'
                        ) ?>
                    </div>
                    <?php if ($tienePin): ?>
                        <div class="col-12">
                            <?= $form->field($model, 'regenerarPin')->checkbox(['label' => 'Generar un PIN nuevo automáticamente']) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="admin-form-actions">
        <?= Html::submitButton($model->isNewRecord ? 'Guardar' : 'Guardar cambios', ['class' => 'btn-primary-admin']) ?>
        <?= Html::a('Cancelar', ['index'], ['class' => 'btn-cancel-admin']) ?>
    </div>

    <?php ActiveForm::end(); ?>
</div>