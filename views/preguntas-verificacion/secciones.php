<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\SeccionesVerificacion[] $secciones */
/** @var array $conteos */

$this->title = 'Secciones del cuestionario';
$this->params['breadcrumbs'][] = ['label' => 'Preguntas de verificación', 'url' => ['/preguntas-verificacion/index']];
$this->params['breadcrumbs'][] = $this->title;
$letra = 0;
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Cuestionario general</span>
            <h1 class="admin-page-title">Secciones del cuestionario</h1>
        </div>
        <div class="admin-page-actions">
            <?= Html::a('Preguntas', ['/preguntas-verificacion/index'], ['class' => 'btn-cancel-admin']) ?>
            <?= Html::a('<i class="bi bi-plus-lg me-1"></i>Nueva sección', ['create'], ['class' => 'btn-primary-admin', 'encode' => false]) ?>
        </div>
    </header>

    <div class="admin-card">
        <table class="table admin-table align-middle mb-0">
            <thead class="admin-table-head">
                <tr><th style="width:70px;">Orden</th><th style="width:60px;">Letra</th><th>Sección</th><th>Preguntas activas / total</th><th>Estado</th><th class="text-end">Acciones</th></tr>
            </thead>
            <tbody>
                <?php foreach ($secciones as $s): ?>
                    <?php $activa = (int) $s->estado === 1; ?>
                    <tr>
                        <td><?= (int) $s->orden ?></td>
                        <td><?= $activa ? chr(ord('A') + $letra++) : '—' ?></td>
                        <td>
                            <strong><?= Html::encode($s->nombre) ?></strong>
                            <div class="small text-muted">Clave: <?= Html::encode($s->clave) ?></div>
                            <?php if ($s->descripcion): ?><div class="small"><?= Html::encode($s->descripcion) ?></div><?php endif; ?>
                        </td>
                        <td><?= (int) ($conteos[(int) $s->id_seccion]['activas'] ?? 0) ?> / <?= (int) ($conteos[(int) $s->id_seccion]['total'] ?? 0) ?></td>
                        <td><span class="admin-badge <?= $activa ? 'admin-badge-active' : 'admin-badge-inactive' ?>"><?= $activa ? 'Activa' : 'Inactiva' ?></span></td>
                        <td class="text-end">
                            <?= Html::a('Editar', ['update', 'id_seccion' => $s->id_seccion], ['class' => 'btn-action-edit']) ?>
                            <?= Html::a('Agregar pregunta', ['/preguntas-verificacion/create', 'id_seccion' => $s->id_seccion], ['class' => 'btn-action-view']) ?>
                            <?= Html::a($activa ? 'Desactivar' : 'Activar', ['cambiar-estado', 'id_seccion' => $s->id_seccion], [
                                'class' => 'btn-action-delete',
                                'data' => ['method' => 'post', 'confirm' => '¿Cambiar el estado de esta sección?'],
                            ]) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
