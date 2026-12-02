<?php

use app\models\EstadoEspecial;
use app\models\ServicioEvidencias;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\Verificaciones $model */
/** @var app\models\RespuestasVerificacion[] $respuestas */
/** @var app\models\PreguntasVerificacion[] $preguntasPorId */
/** @var app\models\Reportes[] $reportes */
/** @var app\models\ReportesDanos[] $articulos */
/** @var app\models\EvidenciasFotograficas[] $evidencias */
/** @var app\models\ObservacionesReporte[] $observaciones */

$this->title = 'Verificación #' . $model->id_verificacion;
$this->params['breadcrumbs'][] = ['label' => 'Rondas del día', 'url' => ['/rondas-programadas/index']];
$this->params['breadcrumbs'][] = $this->title;

$sanitario = $model->sanitario;
$edificio = $sanitario ? $sanitario->edificio : null;
$estadoEspecial = $model->hasAttribute('estado_especial') ? $model->estado_especial : null;
$esAlumno = (int) Yii::$app->user->identity->id_rol === 2;
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Verificación #<?= Html::encode($model->id_verificacion) ?></span>
            <h1 class="admin-page-title">
                <?= Html::encode($sanitario ? $sanitario->nombre : 'Sanitario') ?>
            </h1>
            <p class="admin-page-subtitle">
                <?= Html::encode($edificio ? $edificio->nombre : '') ?>
                · <?= Html::encode(Yii::$app->formatter->asDatetime($model->fecha_hora_inicio, 'php:d/m/Y H:i')) ?>
            </p>
        </div>
        <div class="admin-page-actions">
            <?= Html::a('Rondas del día', ['/rondas-programadas/index'], ['class' => 'btn-cancel-admin']) ?>
        </div>
    </header>

    <?php if ($estadoEspecial === EstadoEspecial::PENDIENTE): ?>
        <div class="admin-alert admin-alert-warning">
            <i class="bi bi-hourglass-split"></i>
            <div>
                <strong>Revisión especial pendiente.</strong> La ronda se completará al registrar los daños especiales.
                <?php if ($esAlumno): ?>
                    <?= Html::a('Continuar revisión especial', ['especial', 'id_verificacion' => $model->id_verificacion], ['class' => 'btn-primary-admin ms-2']) ?>
                <?php endif; ?>
            </div>
        </div>
    <?php elseif ($estadoEspecial !== null): ?>
        <p class="admin-muted-count"><i class="bi bi-info-circle me-1"></i><?= Html::encode(EstadoEspecial::etiqueta($estadoEspecial)) ?></p>
    <?php endif; ?>

    <?php if ($model->resultado_general === 'Cumple'): ?>
        <div class="admin-alert admin-alert-warning" style="background:#f4faf4;border-color:#c5ddb8;color:#2f6b3a;">
            <i class="bi bi-check-circle-fill"></i>
            <div>Sin incidencias detectadas. No se generaron reportes.</div>
        </div>
    <?php else: ?>
        <div class="admin-alert admin-alert-warning">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <div>
                <strong>Se generaron <?= count($reportes) ?> reporte(s)</strong>
                que requieren atención del personal correspondiente.
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="admin-card">
                <h2 class="h6 fw-bold mb-3">Respuestas registradas</h2>
                <table class="table admin-table mb-0">
                    <thead class="admin-table-head">
                        <tr>
                            <th>Pregunta</th>
                            <th>Respuesta</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($respuestas as $r): ?>
                            <?php $p = $preguntasPorId[$r->id_pregunta] ?? null; ?>
                            <tr>
                                <td><?= Html::encode($p ? $p->pregunta : 'Pregunta #' . $r->id_pregunta) ?></td>
                                <td>
                                    <?php if ($r->hasAttribute('respuesta_texto') && $r->respuesta_texto !== null && $r->respuesta_texto !== ''): ?>
                                        <?= Html::encode($r->respuesta_texto) ?>
                                    <?php elseif ($p): ?>
                                        <?php $opciones = $p->getOptions(); ?>
                                        <?= Html::encode($opciones[$r->respuesta] ?? $r->respuesta) ?>
                                    <?php else: ?>
                                        <?= Html::encode($r->respuesta) ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!empty($articulos)): ?>
                <div class="admin-card mt-3">
                    <h2 class="h6 fw-bold mb-3"><i class="bi bi-tools me-1"></i>Artículos afectados registrados</h2>
                    <table class="table admin-table mb-0">
                        <thead class="admin-table-head">
                            <tr><th>Tipo de daño</th><th>Ubicación</th><th>Descripción</th><th>Reporte</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($articulos as $a): ?>
                                <tr>
                                    <td><?= Html::encode($a->tipoDano ? $a->tipoDano->nombre : '—') ?></td>
                                    <td><?= Html::encode($a->ubicacion_especifica ?: '—') ?></td>
                                    <td><?= Html::encode($a->descripcion ?: '—') ?></td>
                                    <td><?= Html::a('#' . $a->id_reporte, ['/reportes/view', 'id_reporte' => $a->id_reporte]) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if (!empty($observaciones)): ?>
                <div class="admin-card mt-3">
                    <h2 class="h6 fw-bold mb-2">Observaciones agregadas a reportes existentes</h2>
                    <?php foreach ($observaciones as $o): ?>
                        <div class="mb-2">
                            <strong><?= Html::encode($o->getTipoTexto()) ?></strong> ·
                            <?= Html::a('Reporte #' . $o->id_reporte, ['/reportes/view', 'id_reporte' => $o->id_reporte]) ?>
                            <p class="mb-0 small"><?= nl2br(Html::encode($o->observacion)) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($model->observaciones)): ?>
                <div class="admin-card mt-3">
                    <h2 class="h6 fw-bold mb-2">Observaciones</h2>
                    <p class="mb-0"><?= nl2br(Html::encode($model->observaciones)) ?></p>
                </div>
            <?php endif; ?>

            <?php
            $fotos = [];
            if (!empty($model->evidencia_foto)) {
                $fotos[$model->evidencia_foto] = 'Evidencia general';
            }
            foreach ($evidencias as $ev) {
                $fotos[$ev->ruta] = $ev->id_reporte_dano ? 'Artículo afectado' : ($ev->id_observacion ? 'Observación' : ($ev->id_reporte ? 'Daño especial' : 'Evidencia general'));
            }
            ?>
            <?php if (!empty($fotos)): ?>
                <div class="admin-card mt-3">
                    <h2 class="h6 fw-bold mb-2"><i class="bi bi-camera me-1"></i>Evidencias fotográficas</h2>
                    <div class="row g-2">
                        <?php foreach ($fotos as $ruta => $etiqueta): ?>
                            <?php $src = ServicioEvidencias::url($ruta); ?>
                            <div class="col-6 col-md-4">
                                <a href="<?= Html::encode($src) ?>" target="_blank" rel="noopener">
                                    <img src="<?= Html::encode($src) ?>" alt="<?= Html::encode($etiqueta) ?>" loading="lazy"
                                         style="width:100%;max-height:200px;object-fit:cover;border-radius:8px;border:1px solid #e6dcd6;">
                                </a>
                                <div class="small text-muted"><?= Html::encode($etiqueta) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="col-12 col-lg-5">
            <div class="admin-card">
                <h2 class="h6 fw-bold mb-3">Reportes generados</h2>
                <?php if (empty($reportes)): ?>
                    <p class="admin-muted-count mb-0">No se generaron reportes.</p>
                <?php else: ?>
                    <ul class="ronda-lista">
                        <?php foreach ($reportes as $rep): ?>
                            <li class="ronda-item">
                                <div class="ronda-item-info">
                                    <strong><?= Html::encode($rep->tipoReporte ? $rep->tipoReporte->nombre : 'Reporte #' . $rep->id_reporte) ?></strong>
                                    <span class="admin-muted-count"><?= Html::encode($rep->estado) ?></span>
                                </div>
                                <?= Html::a('Ver', ['/reportes/view', 'id_reporte' => $rep->id_reporte], ['class' => 'btn-action-view']) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>