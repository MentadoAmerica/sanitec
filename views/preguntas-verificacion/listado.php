<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var array $secciones */
/** @var app\models\PreguntasVerificacion[] $sinSeccion */
/** @var string $filtro */
/** @var bool $configurable */
/** @var array $tiposReporte id => nombre */

$this->title = 'Preguntas de verificación';
$this->params['breadcrumbs'][] = $this->title;

$resumenAcciones = static function ($p) use ($tiposReporte): string {
    $partes = [];
    $especiales = $p->getRespuestasEspeciales();
    $triggers = $p->getReportTriggers();
    foreach ($p->getOptions() as $clave => $texto) {
        if (in_array((string) $clave, $especiales, true)) {
            $partes[] = '<li><strong>' . Html::encode($texto) . '</strong> → <span class="admin-badge admin-badge-warning">cuestionario especial</span></li>';
        } elseif (!empty($triggers[$clave])) {
            $nombres = array_map(static fn ($ref) => is_int($ref) || ctype_digit((string) $ref)
                ? ($tiposReporte[(int) $ref] ?? 'Tipo #' . $ref)
                : (string) $ref, $triggers[$clave]);
            $partes[] = '<li><strong>' . Html::encode($texto) . '</strong> → reporte: ' . Html::encode(implode(', ', $nombres)) . '</li>';
        } else {
            $partes[] = '<li>' . Html::encode($texto) . '</li>';
        }
    }

    return '<ul class="small mb-0 ps-3">' . implode('', $partes) . '</ul>';
};
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Cuestionario general</span>
            <h1 class="admin-page-title">Preguntas de verificación</h1>
        </div>
        <div class="admin-page-actions">
            <?php if ($configurable): ?>
                <?= Html::a('<i class="bi bi-layout-three-columns me-1"></i>Secciones', ['/secciones-verificacion/index'], ['class' => 'btn-secondary-admin', 'encode' => false]) ?>
            <?php endif; ?>
            <?= Html::a('<i class="bi bi-plus-lg me-1"></i>Nueva pregunta', ['create'], ['class' => 'btn-primary-admin', 'encode' => false]) ?>
        </div>
    </header>

    <?php if (!$configurable): ?>
        <div class="admin-alert admin-alert-warning">
            <i class="bi bi-info-circle-fill"></i>
            <div>
                Las secciones configurables, la pregunta de control y el cuestionario especial independiente se habilitan
                al aplicar las migraciones <code>m261130_000001</code> y <code>m261130_000002</code>.
                Mientras tanto se usan las tres secciones originales.
            </div>
        </div>
    <?php endif; ?>

    <nav class="admin-tabs mb-3" aria-label="Filtrar por estado">
        <?= Html::a('Todas', ['index'], ['class' => 'btn-tab-admin' . ($filtro === 'todas' ? ' active' : '')]) ?>
        <?= Html::a('Activas', ['index', 'estado' => 'activas'], ['class' => 'btn-tab-admin' . ($filtro === 'activas' ? ' active' : '')]) ?>
        <?= Html::a('Inactivas', ['index', 'estado' => 'inactivas'], ['class' => 'btn-tab-admin' . ($filtro === 'inactivas' ? ' active' : '')]) ?>
    </nav>

    <?php $letra = 0; ?>
    <?php foreach ($secciones as $s): ?>
        <div class="admin-card mb-3">
            <div class="admin-panel-heading">
                <div>
                    <span class="admin-eyebrow">Sección <?= $s['activa'] ? chr(ord('A') + $letra++) : '' ?></span>
                    <h2 class="h5 mb-0">
                        <?= Html::encode($s['nombre']) ?>
                        <?php if (!$s['activa']): ?>
                            <span class="admin-badge admin-badge-muted">Inactiva</span>
                        <?php endif; ?>
                    </h2>
                </div>
                <span class="admin-badge admin-badge-info"><?= count($s['preguntas']) ?> pregunta(s)</span>
            </div>
            <?php if (empty($s['preguntas'])): ?>
                <p class="admin-muted-count mb-0">Sin preguntas con este filtro.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table admin-table align-middle mb-0">
                        <thead class="admin-table-head">
                            <tr><th style="width:60px;">Orden</th><th>Pregunta</th><th>Opciones y acciones</th><th style="width:110px;">Estado</th><th style="width:220px;" class="text-end">Acciones</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($s['preguntas'] as $p): ?>
                                <tr>
                                    <td><?= (int) $p->orden ?></td>
                                    <td>
                                        <?= Html::encode($p->pregunta) ?>
                                        <?php if ((int) $p->obligatoria === 1): ?><span class="verif-required">*</span><?php endif; ?>
                                        <?php if ($p->esPreguntaControl()): ?>
                                            <div><span class="admin-badge admin-badge-warning">Pregunta final de control</span></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= $resumenAcciones($p) ?></td>
                                    <td>
                                        <span class="admin-badge <?= (int) $p->estado === 1 ? 'admin-badge-active' : 'admin-badge-inactive' ?>">
                                            <?= (int) $p->estado === 1 ? 'Activa' : 'Inactiva' ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <?= Html::a('Editar', ['update', 'id_pregunta' => $p->id_pregunta], ['class' => 'btn-action-edit']) ?>
                                        <?php if (!$p->esPreguntaControl() || (int) $p->estado === 0): ?>
                                            <?= Html::a((int) $p->estado === 1 ? 'Desactivar' : 'Activar', ['cambiar-estado', 'id_pregunta' => $p->id_pregunta], [
                                                'class' => 'btn-action-view',
                                                'data' => ['method' => 'post', 'confirm' => '¿Cambiar el estado de esta pregunta?'],
                                            ]) ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <?php if (!empty($sinSeccion)): ?>
        <div class="admin-card mb-3">
            <h2 class="h6 fw-bold">Preguntas sin sección válida</h2>
            <ul class="mb-0">
                <?php foreach ($sinSeccion as $p): ?>
                    <li><?= Html::a(Html::encode($p->pregunta), ['update', 'id_pregunta' => $p->id_pregunta]) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</section>
