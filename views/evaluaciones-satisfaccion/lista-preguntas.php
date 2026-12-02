<?php

use app\models\PreguntasSatisfaccion;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\PreguntasSatisfaccion[] $vigentes */

$this->title = 'Administrar encuesta';
$this->params['breadcrumbs'][] = ['label' => 'Encuestas', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;

$ultimo = count($vigentes) - 1;
?>
<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Administración</span>
            <h1 class="admin-page-title">Administrar encuesta</h1>
            <p class="admin-page-subtitle">Los cambios aplican a encuestas nuevas. Las respuestas anteriores se conservan.</p>
        </div>
        <div class="admin-page-actions">
            <?= Html::a('Vista previa', ['vista-previa'], ['class' => 'btn-cancel-admin']) ?>
            <?= Html::a('Ver respuestas', ['index'], ['class' => 'btn-cancel-admin']) ?>
            <?= Html::a('<i class="bi bi-plus-lg me-2"></i>Nueva pregunta', ['crear-pregunta'], ['class' => 'btn-primary-admin', 'encode' => false]) ?>
        </div>
    </header>

    <div class="admin-card mb-3">
        <div class="table-responsive">
            <table class="table admin-table align-middle mb-0">
                <thead class="admin-table-head">
                    <tr>
                        <th style="width:90px;">Orden</th>
                        <th>Pregunta</th>
                        <th>Tipo</th>
                        <th>Condición</th>
                        <th>Estado</th>
                        <th style="text-align:right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($vigentes as $i => $p): ?>
                        <tr>
                            <td class="text-nowrap">
                                <?= (int) $p->orden ?>
                                <?php if ($i > 0): ?>
                                    <?= Html::a('<i class="bi bi-arrow-up"></i>', ['mover-pregunta', 'id' => $p->id_pregunta], [
                                        'class' => 'btn-action-view', 'title' => 'Subir', 'encode' => false,
                                        'data' => ['method' => 'post', 'params' => ['direccion' => 'subir']],
                                    ]) ?>
                                <?php endif; ?>
                                <?php if ($i < $ultimo): ?>
                                    <?= Html::a('<i class="bi bi-arrow-down"></i>', ['mover-pregunta', 'id' => $p->id_pregunta], [
                                        'class' => 'btn-action-view', 'title' => 'Bajar', 'encode' => false,
                                        'data' => ['method' => 'post', 'params' => ['direccion' => 'bajar']],
                                    ]) ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= Html::encode($p->pregunta) ?>
                                <?php if (!(int) $p->obligatoria): ?><span class="admin-muted-count"> · opcional</span><?php endif; ?>
                            </td>
                            <td><?= Html::encode(PreguntasSatisfaccion::tipoEtiqueta($p->tipo_respuesta)) ?></td>
                            <td>
                                <?php if ($p->condicion_origen_id !== null && $p->preguntaOrigen): ?>
                                    <small>
                                        <?= Html::encode(PreguntasSatisfaccion::operadorEtiqueta($p->condicion_operador)) ?>
                                        <?= count($p->getCondicionOpcionesIds()) ?> opción(es) de «<?= Html::encode(mb_strimwidth($p->preguntaOrigen->pregunta, 0, 40, '…')) ?>»
                                    </small>
                                <?php else: ?>
                                    <span class="admin-muted-count">Siempre visible</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= (int) $p->estado
                                    ? '<span class="admin-badge admin-badge-active">Activa</span>'
                                    : '<span class="admin-badge admin-badge-inactive">Inactiva</span>' ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?= Html::a('Editar', ['editar-pregunta', 'id' => $p->id_pregunta], ['class' => 'btn-action-edit']) ?>
                                <?php if ($p->tipo_respuesta === 'multiple'): ?>
                                    <?= Html::a('Categorías', ['categorias', 'id' => $p->id_pregunta], ['class' => 'btn-action-view']) ?>
                                <?php endif; ?>
                                <?= Html::a((int) $p->estado ? 'Desactivar' : 'Activar', ['alternar-pregunta', 'id' => $p->id_pregunta], [
                                    'class' => 'btn-action-delete',
                                    'data' => (int) $p->estado ? [
                                        'method' => 'post',
                                        'confirm' => 'La pregunta dejará de mostrarse en las encuestas nuevas. Sus respuestas anteriores se conservan.',
                                        'confirm-title' => 'Desactivar pregunta',
                                        'confirm-ok' => 'Desactivar',
                                        'confirm-icon' => 'bi-toggle-off',
                                        'confirm-tone' => 'warning',
                                    ] : ['method' => 'post'],
                                ]) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
