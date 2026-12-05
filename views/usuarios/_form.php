<?php

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;
use app\models\Roles;

/** @var yii\web\View $this */
/** @var app\models\Usuarios $model */
/** @var yii\bootstrap5\ActiveForm $form */

$roles = Roles::find()
    ->where(['estado' => 1])
    ->orderBy(['nombre' => SORT_ASC])
    ->select(['nombre', 'id_rol'])
    ->indexBy('id_rol')
    ->column();

$esNuevo = $model->isNewRecord;
?>

<div class="admin-form">
    <?php $form = ActiveForm::begin([
        'id' => 'usuarios-form',
        'fieldConfig' => [
            'labelOptions' => ['class' => 'form-label'],
            'inputOptions' => ['class' => 'form-control'],
        ],
    ]); ?>

    <div class="row g-3">
        <div class="col-md-6">
            <?= $form->field($model, 'nombre')->textInput([
                'maxlength' => 100,
                'placeholder' => 'Nombre del usuario',
                'autocomplete' => 'given-name',
                'class' => 'form-control text-uppercase',
            ]) ?>
        </div>
        <div class="col-md-6">
            <?= $form->field($model, 'apellidos')->textInput([
                'maxlength' => 100,
                'placeholder' => 'Apellidos del usuario',
                'autocomplete' => 'family-name',
                'class' => 'form-control text-uppercase',
            ]) ?>
        </div>

        <div class="col-md-6">
            <?= $form->field($model, 'correo')->textInput([
                'type' => 'email',
                'maxlength' => 150,
                'placeholder' => 'usuario@itmatamoros.edu.mx',
                'autocomplete' => 'email',
                'inputmode' => 'email',
            ])->hint('Debe incluir @ y un dominio válido (ej. usuario@itmatamoros.edu.mx).') ?>
        </div>

        <div class="col-md-6">
            <?= $form->field($model, 'telefono')->textInput([
                'type' => 'tel',
                'maxlength' => 10,
                'minlength' => 10,
                'pattern' => '[0-9]{10}',
                'inputmode' => 'numeric',
                'placeholder' => '8681234567',
                'autocomplete' => 'tel-national',
                'id' => 'usuario-telefono',
            ])->hint('Opcional. Exactamente 10 dígitos numéricos, sin espacios ni guiones.') ?>
        </div>

        <div class="col-md-6">
            <?= $form->field($model, 'id_rol')->dropDownList(
                $roles,
                ['prompt' => 'Selecciona un rol', 'class' => 'form-select']
            ) ?>
        </div>
        <div class="col-md-6">
            <?= $form->field($model, 'estado')->dropDownList(
                [1 => 'Activo', 0 => 'Inactivo'],
                ['class' => 'form-select']
            ) ?>
        </div>

        <div class="col-12">
            <?= $form->field($model, 'contrasena', [
                'template' => '{label}<div class="input-group">{input}<button type="button" class="btn btn-outline-secondary" data-password-toggle aria-label="Mostrar contraseña" aria-pressed="false"><i class="bi bi-eye-slash" aria-hidden="true"></i></button></div>{error}{hint}',
            ])->passwordInput([
                'autocomplete' => 'new-password',
                'placeholder' => $esNuevo ? 'Contraseña del usuario' : 'Dejar en blanco para conservar la actual',
                'minlength' => 8,
            ])->hint($esNuevo
                ? 'Mínimo 8 caracteres.'
                : 'Solo escribe una nueva contraseña si deseas cambiarla (mínimo 8 caracteres).'
            ) ?>
        </div>
    </div>

    <div class="admin-form-actions">
        <?= Html::submitButton('Guardar', ['class' => 'btn-primary-admin']) ?>
        <?= Html::a('Cancelar', ['index'], ['class' => 'btn-cancel-admin']) ?>
    </div>

    <?php ActiveForm::end(); ?>
</div>

<?php
$this->registerJs(<<<JS
(function () {
    var tel = document.getElementById('usuario-telefono');
    if (!tel) return;

    // bloquear cualquier carácter que no sea número al teclear
    tel.addEventListener('input', function () {
        var limpio = this.value.replace(/[^0-9]/g, '');
        if (limpio.length > 10) {
            limpio = limpio.slice(0, 10);
        }
        if (this.value !== limpio) {
            this.value = limpio;
        }
    });

    // bloquear teclas no numéricas (letras, signos, espacios, etc.)
    tel.addEventListener('keydown', function (e) {
        // permitir teclas de control (backspace, delete, tab, flechas, home, end)
        var permitidas = [
            'Backspace', 'Delete', 'Tab', 'ArrowLeft', 'ArrowRight',
            'ArrowUp', 'ArrowDown', 'Home', 'End', 'Enter'
        ];
        if (permitidas.indexOf(e.key) !== -1) {
            return;
        }
        // permitir Ctrl+C, Ctrl+V, Ctrl+X, Ctrl+A
        if (e.ctrlKey || e.metaKey) {
            return;
        }
        // bloquear todo lo que no sea dígito 0-9
        if (!/^[0-9]$/.test(e.key)) {
            e.preventDefault();
        }
    });

    // al pegar, limpiar también
    tel.addEventListener('paste', function (e) {
        e.preventDefault();
        var texto = (e.clipboardData || window.clipboardData).getData('text');
        var limpio = texto.replace(/[^0-9]/g, '').slice(0, 10);
        this.value = limpio;
    });
})();
JS
);