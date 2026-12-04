<?php

use yii\helpers\Html;
use yii\widgets\DetailView;

/** @var yii\web\View $this */
/** @var app\models\Usuarios $model */

$this->title = 'Usuario #' . $model->id_usuario;
$this->params['breadcrumbs'][] = ['label' => 'Usuarios', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;

\yii\web\YiiAsset::register($this); // requerido por el confirm de "Eliminar"

// Nombre completo (método del modelo o concatenación defensiva)
$nombreCompleto = method_exists($model, 'getNombreCompleto')
    ? $model->getNombreCompleto()
    : trim(($model->nombre ?? '') . ' ' . ($model->apellidos ?? ''));
if ($nombreCompleto === '') {
    $nombreCompleto = 'Usuario #' . $model->id_usuario;
}

// Etiqueta del rol (relation "rol" si existe, si no "#id_rol")
$rolLabel = 'Rol #' . $model->id_rol;
if (method_exists($model, 'getRol') && ($rol = $model->rol) !== null) {
    $rolLabel = $rol->nombre ?? $rol->descripcion ?? $rolLabel;
}

// Alumno de servicio social vinculado (relación inversa, si existe)
$alumno = method_exists($model, 'getAlumnoServicioSocial')
    ? $model->alumnoServicioSocial
    : null;

// Valor formateado para las columnas del DetailView
$valorEstado = $model->estado
    ? '<span class="admin-badge admin-badge-active">Activo</span>'
    : '<span class="admin-badge admin-badge-inactive">Inactivo</span>';

$valorRol = '<span class="admin-badge admin-badge-active">' . Html::encode($rolLabel) . '</span>';
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Usuario #<?= Html::encode($model->id_usuario) ?></span>
            <h1 class="admin-page-title"><?= Html::encode($nombreCompleto) ?></h1>
            <p class="admin-page-subtitle">
                <?= Html::encode($model->correo ?: 'sin correo') ?>
                · <?= $model->estado ? 'activo' : 'inactivo' ?>
            </p>
        </div>
        <div class="admin-page-actions">
            <?= Html::a('Editar', ['update', 'id_usuario' => $model->id_usuario], ['class' => 'btn-primary-admin']) ?>
            <?= Html::a('Volver al listado', ['index'], ['class' => 'btn-cancel-admin']) ?>
        </div>
    </header>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="admin-card">
                <h3 class="admin-form-section-title mb-3">Datos del usuario</h3>

                <?= DetailView::widget([
                    'model' => $model,
                    'options' => ['class' => 'table admin-table admin-detail-table mb-0'],
                    'attributes' => [
                        [
                            'label' => 'Nombre completo',
                            'value' => $nombreCompleto,
                        ],
                        [
                            'attribute' => 'correo',
                            'label' => 'Correo',
                            'value' => $model->correo ?: '—',
                        ],
                        [
                            'attribute' => 'telefono',
                            'label' => 'Teléfono',
                            'value' => $model->telefono ?: '—',
                        ],
                        [
                            'attribute' => 'id_rol',
                            'label' => 'Rol',
                            'format' => 'raw',
                            'value' => $valorRol,
                        ],
                        [
                            'attribute' => 'estado',
                            'label' => 'Estado',
                            'format' => 'raw',
                            'value' => $valorEstado,
                        ],
                        [
                            'label' => 'Cuenta',
                            'value' => 'usuario #' . $model->id_usuario,
                        ],
                    ],
                ]); ?>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <?php if ($alumno !== null): ?>
                <div class="admin-card mb-3">
                    <h3 class="admin-form-section-title">Alumno de servicio social vinculado</h3>
                    <p class="mb-2">
                        <strong><?= Html::encode(method_exists($alumno, 'getNombreCompleto')
                            ? $alumno->getNombreCompleto()
                            : trim(($alumno->nombre ?? '') . ' ' . ($alumno->apellidos ?? ''))) ?></strong>
                        <?php if (!empty($alumno->matricula)): ?>
                            · <code class="admin-code-chip"><?= Html::encode($alumno->matricula) ?></code>
                        <?php endif; ?>
                    </p>
                    <p class="mb-2 admin-page-subtitle">
                        Alumno #<?= Html::encode($alumno->id_alumno) ?>
                        · <?= !empty($alumno->estado) ? 'activo' : 'inactivo' ?>
                    </p>
                    <?= Html::a('Ver alumno', ['alumnos-servicio-social/view', 'id_alumno' => $alumno->id_alumno], ['class' => 'btn-secondary-admin btn-sm']) ?>
                </div>
            <?php endif; ?>

            <div class="admin-card">
                <h3 class="admin-form-section-title">Acciones</h3>
                <p class="admin-page-subtitle mb-2">
                    Eliminar la cuenta del usuario es irreversible.
                </p>
                <?= Html::a('Eliminar usuario', ['delete', 'id_usuario' => $model->id_usuario], [
                    'class' => 'btn btn-danger btn-sm',
                    'data' => [
                        'confirm' => '¿Seguro que deseas eliminar este usuario? Esta acción no se puede deshacer.',
                        'method' => 'post',
                    ],
                ]) ?>
            </div>
        </div>
    </div>
</section>