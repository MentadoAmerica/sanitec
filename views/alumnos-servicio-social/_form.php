<?php

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;

/** @var yii\web\View $this */
/** @var app\models\AlumnosServicioSocial $model */
/** @var yii\bootstrap5\ActiveForm $form */

$tienePin = !$model->isNewRecord && $model->tienePinGuardado();
?>

<div class="admin-form">
    <?php $form = ActiveForm::begin([
        'id' => 'alumnos-servicio-social-form',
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
                    <div class="col-12 col-sm-6">
                        <?= $form->field($model, 'nombre')->textInput([
                            'maxlength' => 100,
                            'autocomplete' => 'off',
                        ]) ?>
                    </div>
                    <div class="col-12 col-sm-6">
                        <?= $form->field($model, 'apellidos')->textInput([
                            'maxlength' => 100,
                            'autocomplete' => 'off',
                        ]) ?>
                    </div>
                    <div class="col-12 col-sm-7">
                        <?= $form->field($model, 'matricula')->textInput([
                            'type' => 'text',
                            'maxlength' => 10,
                            'minlength' => 6,
                            'pattern' => '[0-9]{6,10}',
                            'inputmode' => 'numeric',
                            'placeholder' => 'Ej. 20240001',
                            'autocomplete' => 'off',
                            'id' => 'alumno-matricula',
                        ])->hint('Solo números. Entre 6 y 10 dígitos (típicamente 9).') ?>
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
                            <?php $esAdmin = (int) Yii::$app->user->identity->id_rol === 1; ?>
                            <?php if (!$tienePin): ?>
                                <span class="admin-muted-count">sin PIN</span>
                            <?php elseif ($esAdmin): ?>
                                <code class="admin-code-chip"><?= Html::encode($model->pin) ?></code>
                            <?php else: ?>
                                <code class="admin-code-chip">••••••</code>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="col-12 col-sm-7">
                        <?= $form->field($model, 'pin')->textInput([
                            'type' => 'text',
                            'maxlength' => 6,
                            'minlength' => 6,
                            'pattern' => '[0-9]{6}',
                            'inputmode' => 'numeric',
                            'value' => '',
                            'autocomplete' => 'off',
                            'placeholder' => '••••••',
                            'id' => 'alumno-pin',
                        ])->label($model->isNewRecord ? 'PIN personal' : 'Nuevo PIN')->hint(
                            $model->isNewRecord || !$tienePin
                                ? 'Exactamente 6 dígitos numéricos. Si lo dejas vacío, se genera uno automáticamente.'
                                : 'Exactamente 6 dígitos. Si lo dejas vacío, se conserva el PIN existente.'
                        ) ?>
                    </div>
                    <?php if ($tienePin): ?>
                        <div class="col-12">
                            <?= $form->field($model, 'regenerarPin')->checkbox([
                                'label' => 'Generar un PIN nuevo automáticamente',
                            ]) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="admin-form-actions">
        <?= Html::submitButton(
            $model->isNewRecord ? 'Guardar' : 'Guardar cambios',
            ['class' => 'btn-primary-admin']
        ) ?>
        <?= Html::a('Cancelar', ['index'], ['class' => 'btn-cancel-admin']) ?>
    </div>

    <?php ActiveForm::end(); ?>
</div>

<?php
$this->registerJs(<<<JS
(function () {
    // ===== matrícula: solo números, máximo 10 caracteres =====
    var matricula = document.getElementById('alumno-matricula');
    if (matricula) {
        matricula.addEventListener('input', function () {
            var limpio = this.value.replace(/[^0-9]/g, '').slice(0, 10);
            if (this.value !== limpio) {
                this.value = limpio;
            }
        });

        matricula.addEventListener('keydown', function (e) {
            var permitidas = ['Backspace', 'Delete', 'Tab', 'ArrowLeft', 'ArrowRight',
                'ArrowUp', 'ArrowDown', 'Home', 'End', 'Enter'];
            if (permitidas.indexOf(e.key) !== -1) return;
            if (e.ctrlKey || e.metaKey) return;
            if (!/^[0-9]\$/.test(e.key)) {
                e.preventDefault();
            }
        });

        matricula.addEventListener('paste', function (e) {
            e.preventDefault();
            var texto = (e.clipboardData || window.clipboardData).getData('text');
            this.value = texto.replace(/[^0-9]/g, '').slice(0, 10);
        });
    }

    // ===== PIN: exactamente 6 dígitos =====
    var pin = document.getElementById('alumno-pin');
    if (pin) {
        pin.addEventListener('input', function () {
            var limpio = this.value.replace(/[^0-9]/g, '').slice(0, 6);
            if (this.value !== limpio) {
                this.value = limpio;
            }
        });

        pin.addEventListener('keydown', function (e) {
            var permitidas = ['Backspace', 'Delete', 'Tab', 'ArrowLeft', 'ArrowRight',
                'ArrowUp', 'ArrowDown', 'Home', 'End', 'Enter'];
            if (permitidas.indexOf(e.key) !== -1) return;
            if (e.ctrlKey || e.metaKey) return;
            if (!/^[0-9]\$/.test(e.key)) {
                e.preventDefault();
            }
        });

        pin.addEventListener('paste', function (e) {
            e.preventDefault();
            var texto = (e.clipboardData || window.clipboardData).getData('text');
            this.value = texto.replace(/[^0-9]/g, '').slice(0, 6);
        });
    }
})();
JS
);