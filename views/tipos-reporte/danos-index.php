<?php

use app\models\TiposDano;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var array $grupos */
/** @var string $filtro */
/** @var bool $conCategorias */

$this->title = 'Tipos de daños especiales';
$this->params['breadcrumbs'][] = $this->title;
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Cuestionario especial</span>
            <h1 class="admin-page-title">Tipos de daños especiales</h1>
        </div>
        <div class="admin-page-actions">
            <?php if ($conCategorias): ?>
                <?= Html::a('<i class="bi bi-folder-plus me-1"></i>Nueva categoría', ['categoria-create'], ['class' => 'btn-secondary-admin', 'encode' => false]) ?>
            <?php endif; ?>
            <?= Html::a('<i class="bi bi-plus-lg me-1"></i>Nuevo tipo de daño', ['create'], ['class' => 'btn-primary-admin', 'encode' => false]) ?>
        </div>
    </header>

    <?php if (!$conCategorias): ?>
        <div class="admin-alert admin-alert-warning">
            <i class="bi bi-info-circle-fill"></i>
            <div>Las categorías y el orden de los tipos se habilitan al aplicar la migración <code>m261130_000002_reportes_especiales</code>.</div>
        </div>
    <?php endif; ?>

    <nav class="admin-tabs mb-3">
        <?= Html::a('Todos', ['index'], ['class' => 'btn-tab-admin' . ($filtro === 'todos' ? ' active' : '')]) ?>
        <?= Html::a('Activos', ['index', 'estado' => 'activos'], ['class' => 'btn-tab-admin' . ($filtro === 'activos' ? ' active' : '')]) ?>
        <?= Html::a('Inactivos', ['index', 'estado' => 'inactivos'], ['class' => 'btn-tab-admin' . ($filtro === 'inactivos' ? ' active' : '')]) ?>
    </nav>

    <?php foreach ($grupos as $g): ?>
        <?php $c = $g['categoria']; ?>
        <?php if ($c === null && empty($g['tipos'])) { continue; } ?>
        <div class="admin-card mb-3">
            <div class="admin-panel-heading">
                <div>
                    <span class="admin-eyebrow">Categoría<?= $c ? ' · orden ' . (int) $c->orden : '' ?></span>
                    <h2 class="h5 mb-0">
                        <?= Html::encode($c ? $c->nombre : 'Sin categoría') ?>
                        <?php if ($c && (int) $c->estado !== 1): ?><span class="admin-badge admin-badge-muted">Inactiva</span><?php endif; ?>
                    </h2>
                    <?php if ($c && $c->descripcion): ?><p class="admin-muted-count mb-0"><?= Html::encode($c->descripcion) ?></p><?php endif; ?>
                </div>
                <?php if ($c): ?>
                    <div class="d-flex gap-2">
                        <?= Html::a('Editar', ['categoria-update', 'id_categoria_dano' => $c->id_categoria_dano], ['class' => 'btn-action-edit']) ?>
                        <?= Html::a('Agregar tipo', ['create', 'id_categoria_dano' => $c->id_categoria_dano], ['class' => 'btn-action-view']) ?>
                        <?= Html::a((int) $c->estado === 1 ? 'Desactivar' : 'Activar', ['categoria-estado', 'id_categoria_dano' => $c->id_categoria_dano], [
                            'class' => 'btn-action-delete',
                            'data' => ['method' => 'post', 'confirm' => '¿Cambiar el estado de esta categoría?'],
                        ]) ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php if (empty($g['tipos'])): ?>
                <p class="admin-muted-count mb-0">Sin tipos de daño con este filtro.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table admin-table align-middle mb-0">
                        <thead class="admin-table-head">
                            <tr>
                                <?php if ($conCategorias): ?><th style="width:70px;">Orden</th><?php endif; ?>
                                <th>Tipo de daño</th><th>Prioridad inicial</th><th>Reporte que genera</th><th>Estado</th><th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($g['tipos'] as $t): ?>
                                <tr>
                                    <?php if ($conCategorias): ?><td><?= (int) $t->orden ?></td><?php endif; ?>
                                    <td>
                                        <strong><?= Html::encode($t->nombre) ?></strong>
                                        <?php if ($t->descripcion): ?><div class="small text-muted"><?= Html::encode($t->descripcion) ?></div><?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="admin-prioridad admin-prioridad-<?= Html::encode($t->prioridad_default) ?>">
                                            <?= Html::encode(TiposDano::PRIORIDADES[$t->prioridad_default] ?? $t->prioridad_default) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($t->tipoReporte): ?>
                                            <?= Html::encode($t->tipoReporte->nombre) ?>
                                            <?php if ((int) $t->tipoReporte->estado !== 1): ?><span class="admin-badge admin-badge-warning">tipo inactivo</span><?php endif; ?>
                                        <?php else: ?>
                                            <span class="admin-badge admin-badge-warning">Sin asignar</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="admin-badge <?= (int) $t->estado === 1 ? 'admin-badge-active' : 'admin-badge-inactive' ?>">
                                            <?= (int) $t->estado === 1 ? 'Activo' : 'Inactivo' ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <?= Html::a('Editar', ['update', 'id_tipo_dano' => $t->id_tipo_dano], ['class' => 'btn-action-edit']) ?>
                                        <?= Html::a((int) $t->estado === 1 ? 'Desactivar' : 'Activar', ['cambiar-estado', 'id_tipo_dano' => $t->id_tipo_dano], [
                                            'class' => 'btn-action-delete',
                                            'data' => ['method' => 'post', 'confirm' => '¿Cambiar el estado de este tipo de daño?'],
                                        ]) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</section>
