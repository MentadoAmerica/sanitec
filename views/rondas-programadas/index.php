<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var array $grupos */
/** @var string $fecha */
/** @var bool $esAdmin */
/** @var DateTimeImmutable $ahora */
/** @var array $especialesPendientes */

$this->title = 'Rondas del día';
$this->params['breadcrumbs'][] = $this->title;



$especialesPendientes = $especialesPendientes ?? [];
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow"><?= $esAdmin ? 'Servicio Social' : 'Rondas' ?></span>
            <h1 class="admin-page-title">Rondas del día</h1>
            <p class="admin-page-subtitle">
                <?= Html::encode(\app\models\FechaEs::larga((string) $fecha)) ?>
                · <?= Html::encode($ahora->format('H:i')) ?>
            </p>
        </div>
        <?php if ($esAdmin): ?>
            <div class="admin-page-actions">
                <?= Html::a(
                    '<i class="bi bi-plus-lg me-2"></i>Programar ronda',
                    ['create'],
                    ['class' => 'btn-primary-admin', 'encode' => false]
                ) ?>
            </div>
        <?php endif; ?>
    </header>

    <?php if ($esAdmin && !empty($especialesPendientes)): ?>
        <div class="admin-card mb-3">
            <h2 class="h6 fw-bold mb-2">Revisiones especiales pendientes</h2>
            <ul class="enc-textos">
                <?php foreach ($especialesPendientes as $p): ?>
                    <?php $min = max(0, (int) floor(($ahora->getTimestamp() - strtotime((string) $p['fecha_hora_inicio'])) / 60)); ?>
                    <li>
                        <?= Html::a('Verificación #' . (int) $p['id_verificacion'], ['/verificaciones/view', 'id_verificacion' => $p['id_verificacion']]) ?>
                        · <?= Html::encode($p['sanitario_nombre']) ?>
                        · responsable: <strong><?= Html::encode($p['alumno']) ?></strong>
                        · hace <?= $min >= 120 ? intdiv($min, 60) . ' h' : $min . ' min' ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (empty($grupos)): ?>
        <div class="admin-card">
            <div class="admin-empty-state">
                <i class="bi bi-calendar-x" aria-hidden="true"></i>
                <span>No hay rondas programadas para hoy.</span>
                <?php if ($esAdmin): ?>
                    <?= Html::a('Programar la primera ronda', ['create'], ['class' => 'btn-secondary-admin mt-3']) ?>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($grupos as $grupo): ?>
            <div class="admin-card mb-3">
                <div class="admin-panel-heading">
                    <div>
                        <span class="admin-eyebrow">
                            <?= Html::encode($grupo['turno']) ?>
                            · <?= Html::encode($grupo['horario']) ?>
                        </span>
                        <h2 class="h5 mb-0">Edificio <?= Html::encode($grupo['edificio']) ?></h2>
                    </div>
                    <span class="admin-badge admin-badge-info">
                        <?php $nSan = count($grupo['sanitarios']); ?>
                        <?= $nSan ?> <?= $nSan === 1 ? 'sanitario' : 'sanitarios' ?>
                    </span>
                </div>

                <div class="ronda-lista">
                    <?php foreach ($grupo['sanitarios'] as $s): ?>
                        <?php
                        $revisado = !empty($s['id_verificacion']);
                        $est = $s['estado_calc'] ?? ['clase' => 'admin-badge-info', 'etiqueta' => '—', 'motivo' => '', 'iniciar' => false];
                        $puedeVer = $s['puede_ver'] ?? false;
                        $estadoEspecial = $s['estado_especial'] ?? null;
                        $especialPendiente = ($estadoEspecial === 'pendiente');
                        ?>
                        <div class="ronda-item <?= $revisado ? 'ronda-item-ok' : '' ?>">
                            <div class="ronda-item-info">
                                <strong><?= Html::encode($s['sanitario_nombre']) ?></strong>
                                <div>
                                    <span class="admin-badge <?= Html::encode($est['clase']) ?>"><?= Html::encode($est['etiqueta']) ?></span>
                                    <small class="text-muted ms-1"><?= Html::encode($est['motivo']) ?></small>
                                </div>
                            </div>
                            <div class="ronda-item-actions">
                                <?php if ($especialPendiente): ?>
                                    <?php if (!$esAdmin): ?>
                                        <?= Html::a(
                                            'Continuar revisión especial <i class="bi bi-arrow-right ms-1"></i>',
                                            ['/verificaciones/especial', 'id_verificacion' => $s['id_verificacion']],
                                            ['class' => 'btn-primary-admin', 'encode' => false]
                                        ) ?>
                                    <?php else: ?>
                                        <span class="admin-badge admin-badge-warning">
                                            <i class="bi bi-hourglass-split"></i> Revisión especial pendiente
                                        </span>
                                    <?php endif; ?>
                                <?php elseif ($revisado): ?>
                                    <span class="admin-badge admin-badge-active">
                                        <i class="bi bi-check2"></i> Revisado
                                    </span>
                                    <?php if ($puedeVer): ?>
                                        <?= Html::a('Ver', ['/verificaciones/view', 'id_verificacion' => $s['id_verificacion']], ['class' => 'btn-action-view']) ?>
                                    <?php endif; ?>
                                <?php elseif (!$esAdmin && ($est['iniciar'] ?? false)): ?>
                                    <?= Html::a(
                                        'Revisar <i class="bi bi-arrow-right ms-1"></i>',
                                        ['/verificaciones/create', 'id_ronda' => $s['id_ronda']],
                                        ['class' => 'btn-primary-admin', 'encode' => false]
                                    ) ?>
                                <?php endif; ?>

                                <?php if ($esAdmin): ?>
                                    <?= Html::a(
                                        '<i class="bi bi-pencil"></i>',
                                        ['update', 'id_ronda' => $s['id_ronda']],
                                        ['class' => 'btn-action-edit', 'title' => 'Editar ronda']
                                    ) ?>
                                    <?= Html::a(
                                        '<i class="bi bi-trash"></i>',
                                        ['delete', 'id_ronda' => $s['id_ronda']],
                                        [
                                            'class' => 'btn-action-delete',
                                            'title' => 'Eliminar ronda',
                                            'data' => [
                                                'confirm' => '¿Eliminar esta ronda?',
                                                'method' => 'post',
                                            ],
                                        ]
                                    ) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>