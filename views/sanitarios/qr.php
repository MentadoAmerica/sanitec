<?php

use yii\helpers\Html;
use yii\helpers\Url;

/** @var app\models\Sanitarios $model */
/** @var string|null $surveyUrl */
/** @var string|null $qrSvg */
/** @var bool $pngDisponible */
$this->title = 'Código QR - ' . $model->nombre;
$this->params['breadcrumbs'][] = ['label' => 'Sanitarios', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Administración</span>
            <h1 class="admin-page-title">Código QR del sanitario</h1>
            <p class="admin-page-subtitle"><?= Html::encode($model->edificio ? $model->edificio->nombre : 'Edificio no asignado') ?> / <?= Html::encode($model->nombre) ?></p>
        </div>
        <div class="admin-page-actions">
            <?php if ($surveyUrl !== null): ?>
                <?php if ($pngDisponible): ?>
                    <?= Html::a('Descargar PNG', ['download-qr', 'id_sanitario' => $model->id_sanitario], ['class' => 'btn-primary-admin', 'target' => '_blank']) ?>
                <?php endif; ?>
                <?= Html::a('Descargar SVG', ['download-qr', 'id_sanitario' => $model->id_sanitario, 'formato' => 'svg'], ['class' => $pngDisponible ? 'btn-secondary-admin' : 'btn-primary-admin', 'target' => '_blank']) ?>
            <?php endif; ?>
            <?= Html::a('Volver', ['index'], ['class' => 'btn-cancel-admin']) ?>
        </div>
    </header>

    <div class="admin-card text-center p-4">
        <?php if ($surveyUrl !== null): ?>
            <div class="d-inline-block bg-white p-4 border rounded shadow-sm">
                <img src="data:image/svg+xml;base64,<?= base64_encode($qrSvg) ?>" alt="Código QR para <?= Html::encode($model->nombre) ?>" style="max-width: 320px; width: 100%;" />
            </div>

            <div class="mt-4">
                <p class="mb-2"><strong>Token:</strong> <code><?= Html::encode($model->codigo_qr) ?></code></p>
                <p class="mb-2"><strong>El QR codifica:</strong> <code><?= Html::encode($surveyUrl) ?></code></p>
                <p class="mb-0"><strong>Encuesta pública:</strong> <?= Html::a('Abrir encuesta', $surveyUrl, ['target' => '_blank', 'rel' => 'noopener']) ?></p>
                <?php if (!$pngDisponible): ?>
                    <p class="small text-muted mt-2 mb-0">La descarga en PNG requiere habilitar la extensión GD de PHP; mientras tanto puedes descargar el SVG.</p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="mb-0">Configura la variable de entorno <code>SANITEC_PUBLIC_BASE_URL</code> para generar el QR.</p>
        <?php endif; ?>
    </div>
</div>
