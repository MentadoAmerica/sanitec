<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\EvaluacionesSatisfaccion $evaluacion */
/** @var app\models\Sanitarios|null $sanitario */
/** @var app\models\PreguntasSatisfaccion[] $preguntas */
/** @var array<int, app\models\RespuestasSatisfaccion[]> $respuestas */

$this->title = 'Encuesta #' . $evaluacion->id_evaluacion;
$esActual = Yii::$app->db->getTableSchema('{{%evaluaciones_satisfaccion}}')->getColumn('version_encuesta') !== null
    && (int) $evaluacion->version_encuesta === \app\models\PreguntasSatisfaccion::VERSION_ACTUAL;
?>
<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Encuesta de satisfacción</span>
            <h1 class="admin-page-title">Encuesta #<?= (int) $evaluacion->id_evaluacion ?></h1>
            <p class="admin-page-subtitle">
                <?= Html::encode($sanitario ? $sanitario->nombre : '—') ?>
                · <?= Html::encode($evaluacion->fecha_hora) ?>
                · <?= Html::encode($evaluacion->turno) ?>
                <?= $esActual ? '' : '· encuesta anterior' ?>
            </p>
        </div>
        <div class="admin-page-actions">
            <?= Html::a('Volver a resultados', ['index'], ['class' => 'btn-cancel-admin']) ?>
        </div>
    </header>

    <div class="admin-card">
        <?php if (!$respuestas): ?>
            <p class="admin-muted-count mb-0">Esta encuesta no tiene respuestas registradas.</p>
        <?php endif; ?>
        <?php foreach ($preguntas as $id => $p): ?>
            <div class="enc-detalle">
                <div class="enc-detalle-pregunta"><?= Html::encode($p->pregunta) ?></div>
                <?php foreach ($respuestas[$id] ?? [] as $r): ?>
                    <?php if (isset($r->aplica) && !(int) $r->aplica): ?>
                        <div class="admin-muted-count">No aplica (pregunta condicional no mostrada)</div>
                    <?php elseif ($r->respuesta === null || $r->respuesta === ''): ?>
                        <div class="admin-muted-count">Sin respuesta</div>
                    <?php else: ?>
                        <div>
                            <?= Html::encode($r->respuesta) ?>
                            <?php if (!empty($r->texto_libre)): ?>
                                <span class="text-muted">— «<?= Html::encode($r->texto_libre) ?>»</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <?php if (!empty($evaluacion->comentario)): ?>
            <div class="enc-detalle">
                <div class="enc-detalle-pregunta">Comentario</div>
                <div><?= Html::encode($evaluacion->comentario) ?></div>
            </div>
        <?php endif; ?>
    </div>
</section>
