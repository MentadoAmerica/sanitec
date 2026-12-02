<?php

use app\models\Esquema;
use app\models\EvidenciasFotograficas;
use app\models\ObservacionesReporte;
use app\models\Reportes;
use app\models\ReportesDanos;
use app\models\ServicioEvidencias;
use yii\helpers\Html;
use yii\widgets\DetailView;

/** @var yii\web\View $this */
/** @var app\models\Reportes $model */
/** @var app\models\HistorialReportes[] $historial */
/** @var app\models\ReportesDanos|null $reporteDano */

$this->title = 'Reporte #' . $model->id_reporte;
$this->params['breadcrumbs'][] = ['label' => 'Reportes', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;

$esAdmin = (int) Yii::$app->user->identity->id_rol === 1;
$puedeEditar = $esAdmin && $model->estado !== 'Cerrado';
$siguientes = $model->getSiguientesEstados();
$puedeDevolver = $esAdmin && $model->estado === 'Atendido';
$conEspecial = Esquema::reportesEspeciales();

// artículos afectados, observaciones posteriores y evidencias (consultas de solo lectura)
$articulos = ReportesDanos::find()->with(['tipoDano'])->where(['id_reporte' => $model->id_reporte])
    ->orderBy(['id_reporte_dano' => SORT_ASC])->all();
$pendientes = $model->contarArticulosPendientes();
if ($pendientes > 0) {
    $siguientes = array_values(array_diff($siguientes, ['Cerrado']));
}
$observacionesPosteriores = [];
$evidenciasPorArticulo = [];
$evidenciasPorObservacion = [];
$evidenciasGenerales = [];
if ($conEspecial) {
    $observacionesPosteriores = ObservacionesReporte::find()->with(['usuario'])
        ->where(['id_reporte' => $model->id_reporte])->orderBy(['fecha_hora' => SORT_ASC])->all();
    $ids = array_map(static fn ($a) => (int) $a->id_reporte_dano, $articulos);
    $idsObs = array_map(static fn ($o) => (int) $o->id_observacion, $observacionesPosteriores);
    $condicion = ['or', ['id_reporte' => $model->id_reporte]];
    if ($ids !== []) {
        $condicion[] = ['id_reporte_dano' => $ids];
    }
    if ($idsObs !== []) {
        $condicion[] = ['id_observacion' => $idsObs];
    }
    foreach (EvidenciasFotograficas::find()->where($condicion)->orderBy(['id_evidencia' => SORT_ASC])->all() as $ev) {
        if ($ev->id_reporte_dano) {
            $evidenciasPorArticulo[(int) $ev->id_reporte_dano][] = $ev->ruta;
        } elseif ($ev->id_observacion) {
            $evidenciasPorObservacion[(int) $ev->id_observacion][] = $ev->ruta;
        } else {
            $evidenciasGenerales[] = $ev->ruta;
        }
    }
}
if (!empty($model->evidencia_foto)) {
    array_unshift($evidenciasGenerales, $model->evidencia_foto);
}
$miniaturas = static function (array $rutas): string {
    $html = '';
    foreach (array_unique($rutas) as $ruta) {
        $src = ServicioEvidencias::url($ruta);
        $html .= Html::a(
            Html::img($src, ['alt' => 'Evidencia', 'loading' => 'lazy',
                'style' => 'width:84px;height:84px;object-fit:cover;border-radius:6px;border:1px solid #e6dcd6;margin:2px;']),
            $src,
            ['target' => '_blank', 'rel' => 'noopener']
        );
    }

    return $html;
};

$antiguedadesTexto = ReportesDanos::ANTIGUEDAD;
$afectaUsoTexto = ReportesDanos::AFECTA_USO;
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Reporte #<?= Html::encode($model->id_reporte) ?></span>
            <h1 class="admin-page-title"><?= Html::encode($model->tipoReporte ? $model->tipoReporte->nombre : 'Reporte') ?></h1>
            <p class="admin-page-subtitle">
                <?= Html::encode($model->sanitario ? $model->sanitario->nombre : '') ?>
                <?php if ($model->sanitario && $model->sanitario->edificio): ?>
                    · <?= Html::encode($model->sanitario->edificio->nombre) ?>
                <?php endif; ?>
                · <?= Html::encode(Yii::$app->formatter->asDatetime($model->fecha_hora_reporte, 'php:d/m/Y H:i')) ?>
            </p>
        </div>
        <div class="admin-page-actions">
            <?php if ($puedeEditar): ?>
                <?= Html::a('Editar', ['update', 'id_reporte' => $model->id_reporte], ['class' => 'btn-secondary-admin']) ?>
            <?php endif; ?>
            <?= Html::a('Volver al listado', ['index'], ['class' => 'btn-cancel-admin']) ?>
        </div>
    </header>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="admin-card">
                <?= DetailView::widget([
                    'model' => $model,
                    'options' => ['class' => 'table admin-table admin-detail-table mb-0'],
                    'attributes' => [
                        [
                            'label' => 'Estado actual',
                            'format' => 'raw',
                            'value' => Html::tag('span', $model->estado, ['class' => 'admin-badge ' . $model->getClaseEstado()]),
                        ],
                        [
                            'label' => 'Área responsable',
                            'format' => 'raw',
                            'value' => $model->area_responsable === 'recursos_materiales'
                                ? '<span class="admin-badge admin-badge-info">Recursos Materiales</span>'
                                : '<span class="admin-badge admin-badge-active">Intendencia</span>',
                        ],
                        [
                            'attribute' => 'prioridad',
                            'label' => 'Prioridad',
                            'format' => 'raw',
                            'value' => Html::tag(
                                'span',
                                ucfirst($model->prioridad ?: 'normal'),
                                ['class' => 'admin-prioridad admin-prioridad-' . ($model->prioridad ?: 'normal')]
                            ),
                        ],
                        [
                            'label' => 'Categoría',
                            'value' => $model->tipoReporte ? ucfirst($model->tipoReporte->categoria) : '—',
                        ],
                        [
                            'label' => 'Reportado por',
                            'value' => $model->usuarioReporta ? $model->usuarioReporta->getNombreCompleto() : '—',
                        ],
                        [
                            'label' => 'Origen',
                            'value' => ($model->hasAttribute('origen') ? (Reportes::ORIGENES[$model->origen] ?? $model->origen) . ' · ' : '')
                                . ($model->id_verificacion ? 'Verificación #' . $model->id_verificacion : 'Reporte directo'),
                        ],
                        [
                            'label' => 'Artículos afectados',
                            'value' => count($articulos) > 0
                                ? count($articulos) . ($conEspecial ? ' (' . $pendientes . ' pendiente(s))' : '')
                                : '—',
                        ],
                        [
                            'attribute' => 'descripcion',
                            'label' => 'Descripción',
                            'value' => $model->descripcion ?: '—',
                        ],
                        [
                            'label' => 'Evidencias',
                            'format' => 'raw',
                            'value' => $evidenciasGenerales !== [] ? $miniaturas($evidenciasGenerales) : '—',
                        ],
                        [
                            'attribute' => 'fecha_cierre',
                            'label' => 'Fecha de cierre',
                            'format' => 'raw',
                            'value' => $model->fecha_cierre
                                ? Yii::$app->formatter->asDatetime($model->fecha_cierre, 'php:d/m/Y H:i')
                                : '<span class="admin-muted-count">Aún abierto</span>',
                        ],
                        [
                            'label' => 'Tiempo transcurrido',
                            'value' => $model->getTiempoTranscurrido(),
                        ],
                    ],
                ]); ?>
            </div>

            <?php if (!empty($articulos)): ?>
                <div class="admin-card mt-3">
                    <h3 class="admin-form-section-title mb-3">
                        <i class="bi bi-tools me-1"></i>Artículos afectados (<?= count($articulos) ?>)
                    </h3>
                    <?php foreach ($articulos as $i => $a): ?>
                        <?php $atendido = !$a->estaPendiente(); ?>
                        <div class="border rounded p-3 mb-2" style="<?= $atendido ? 'background:#f4faf4;' : '' ?>">
                            <div class="d-flex justify-content-between flex-wrap gap-2">
                                <strong>Artículo <?= $i + 1 ?> · <?= Html::encode($a->tipoDano ? $a->tipoDano->nombre : 'Daño') ?></strong>
                                <?php if ($conEspecial): ?>
                                    <span class="admin-badge <?= $atendido ? 'admin-badge-active' : 'admin-badge-warning' ?>">
                                        <?= $atendido ? 'Atendido' : 'Pendiente' ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="small mt-1"><strong>Ubicación:</strong> <?= Html::encode($a->ubicacion_especifica ?: '—') ?></div>
                            <div class="small"><strong>Descripción:</strong> <?= Html::encode($a->descripcion ?: '—') ?></div>
                            <div class="small text-muted">
                                <?= Html::encode($afectaUsoTexto[$a->afecta_uso] ?? '—') ?> ·
                                <?= Html::encode($antiguedadesTexto[$a->antiguedad] ?? '—') ?>
                                <?php if ($conEspecial && $a->id_verificacion): ?>
                                    · Verificación #<?= (int) $a->id_verificacion ?>
                                <?php endif; ?>
                            </div>
                            <?php
                            $fotosArticulo = $evidenciasPorArticulo[(int) $a->id_reporte_dano] ?? [];
                            if (!empty($a->evidencia_foto)) {
                                array_unshift($fotosArticulo, $a->evidencia_foto);
                            }
                            ?>
                            <?php if ($fotosArticulo !== []): ?>
                                <div class="mt-2"><?= $miniaturas($fotosArticulo) ?></div>
                            <?php endif; ?>
                            <?php if ($conEspecial && $atendido && $a->observacion_atencion): ?>
                                <div class="small mt-1"><strong>Atención:</strong> <?= Html::encode($a->observacion_atencion) ?></div>
                            <?php endif; ?>
                            <?php if ($conEspecial && $esAdmin && $model->estado !== 'Cerrado'): ?>
                                <?= Html::beginForm(['/reportes-especiales/atender-articulo', 'id_reporte_dano' => $a->id_reporte_dano], 'post', ['class' => 'd-flex gap-2 mt-2 flex-wrap']) ?>
                                    <?php if (!$atendido): ?>
                                        <input type="hidden" name="accion" value="atender">
                                        <input type="text" name="observacion" class="form-control form-control-sm" style="max-width:320px;" maxlength="2000" placeholder="Nota de atención (opcional)">
                                        <button type="submit" class="btn-secondary-admin btn-sm">Marcar como atendido</button>
                                    <?php else: ?>
                                        <input type="hidden" name="accion" value="reabrir">
                                        <button type="submit" class="btn-cancel-admin btn-sm">Marcar como pendiente</button>
                                    <?php endif; ?>
                                <?= Html::endForm() ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($observacionesPosteriores)): ?>
                <div class="admin-card mt-3">
                    <h3 class="admin-form-section-title mb-3">Observaciones posteriores</h3>
                    <?php foreach ($observacionesPosteriores as $o): ?>
                        <div class="border-start ps-3 mb-3">
                            <div class="small text-muted">
                                <?= Html::encode(Yii::$app->formatter->asDatetime($o->fecha_hora, 'php:d/m/Y H:i')) ?>
                                · <?= Html::encode($o->getTipoTexto()) ?>
                                <?= $o->usuario ? ' · ' . Html::encode($o->usuario->getNombreCompleto()) : '' ?>
                                <?php if ($o->id_reporte_relacionado): ?>
                                    · relacionado con <?= Html::a('#' . (int) $o->id_reporte_relacionado, ['view', 'id_reporte' => $o->id_reporte_relacionado]) ?>
                                <?php endif; ?>
                            </div>
                            <p class="mb-1"><?= nl2br(Html::encode($o->observacion)) ?></p>
                            <?php if (!empty($evidenciasPorObservacion[(int) $o->id_observacion])): ?>
                                <div><?= $miniaturas($evidenciasPorObservacion[(int) $o->id_observacion]) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="col-12 col-lg-4">
            <?php if ($esAdmin && $pendientes > 0 && $model->estado !== 'Cerrado'): ?>
                <div class="admin-alert admin-alert-warning mb-3">
                    <i class="bi bi-info-circle-fill"></i>
                    <div>Hay <?= (int) $pendientes ?> artículo(s) pendiente(s). Márcalos como atendidos antes de cerrar el reporte.</div>
                </div>
            <?php endif; ?>

            <?php if ($esAdmin && $model->estado !== 'Cerrado'): ?>
                <div class="admin-card mb-3">
                    <h3 class="admin-form-section-title">Prioridad</h3>
                    <?= Html::beginForm(['/reportes-especiales/cambiar-prioridad', 'id_reporte' => $model->id_reporte], 'post') ?>
                        <div class="mb-2">
                            <?= Html::dropDownList('prioridad', $model->prioridad ?: 'normal', Reportes::PRIORIDADES, ['class' => 'form-select', 'id' => 'prioridad-cambio']) ?>
                        </div>
                        <div class="mb-2">
                            <input type="text" name="motivo" class="form-control" maxlength="500" placeholder="Motivo del cambio (opcional)">
                        </div>
                        <?= Html::submitButton('Cambiar prioridad', ['class' => 'btn-secondary-admin w-100']) ?>
                    <?= Html::endForm() ?>
                </div>
            <?php endif; ?>
            <?php if ($esAdmin && !empty($siguientes)): ?>
                <div class="admin-card mb-3">
                    <h3 class="admin-form-section-title">Cambiar estado</h3>
                    <p class="admin-form-section-hint">Registra el avance del reporte.</p>

                    <?= Html::beginForm(['cambiar-estado', 'id_reporte' => $model->id_reporte], 'post') ?>
                        <div class="mb-2">
                            <label class="form-label" for="nuevo_estado">Nuevo estado</label>
                            <select name="nuevo_estado" id="nuevo_estado" class="form-select" required>
                                <?php foreach ($siguientes as $s): ?>
                                    <option value="<?= Html::encode($s) ?>"><?= Html::encode($s) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="observacion">Observación (opcional)</label>
                            <textarea name="observacion" id="observacion" class="form-control" rows="3" placeholder="Nota del cambio"></textarea>
                        </div>
                        <?= Html::submitButton('Actualizar estado', ['class' => 'btn-primary-admin w-100']) ?>
                    <?= Html::endForm() ?>
                </div>
            <?php endif; ?>

            <?php if ($puedeDevolver): ?>
                <div class="admin-card mb-3" style="border:1px solid #f0e0b8;background:#fdf8ec;">
                    <h3 class="admin-form-section-title" style="color:#8a6218;">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Devolver a "En atención"
                    </h3>
                    <p class="admin-form-section-hint">
                        Si el problema persiste, el reporte vuelve a estar activo para que el personal lo atienda de nuevo.
                    </p>
                    <?= Html::beginForm(['devolver', 'id_reporte' => $model->id_reporte], 'post') ?>
                        <div class="mb-3">
                            <label class="form-label" for="obs_devolver">Razón de la devolución *</label>
                            <textarea name="observacion" id="obs_devolver" class="form-control" rows="3" required maxlength="500" placeholder="Ej. la fuga persiste después de la reparación"></textarea>
                        </div>
                        <?= Html::submitButton(
                            '<i class="bi bi-arrow-counterclockwise me-1"></i>Devolver reporte',
                            ['class' => 'btn-primary-admin w-100', 'encode' => false, 'style' => 'background:#8a6218;border-color:#8a6218;']
                        ) ?>
                    <?= Html::endForm() ?>
                </div>
            <?php endif; ?>

            <div class="admin-card">
                <h3 class="admin-form-section-title mb-3">Historial de cambios</h3>
                <?php if (empty($historial)): ?>
                    <p class="admin-muted-count mb-0">Aún no hay cambios registrados.</p>
                <?php else: ?>
                    <ul class="admin-timeline">
                        <?php foreach ($historial as $h): ?>
                            <li class="admin-timeline-item">
                                <div class="admin-timeline-marker"></div>
                                <div class="admin-timeline-content">
                                    <div class="admin-timeline-header">
                                        <span class="admin-timeline-from"><?= Html::encode($h->estado_anterior ?? 'nuevo') ?></span>
                                        <i class="bi bi-arrow-right"></i>
                                        <span class="admin-timeline-to"><?= Html::encode($h->estado_nuevo) ?></span>
                                    </div>
                                    <div class="admin-timeline-meta">
                                        <?= Html::encode(Yii::$app->formatter->asDatetime($h->fecha_hora, 'php:d/m/Y H:i')) ?>
                                        <?php if ($h->usuario): ?>
                                            · <?= Html::encode($h->usuario->getNombreCompleto()) ?>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($h->observaciones): ?>
                                        <p class="admin-timeline-note"><?= Html::encode($h->observaciones) ?></p>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>