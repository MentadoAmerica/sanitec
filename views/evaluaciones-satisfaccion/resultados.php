<?php

use yii\grid\GridView;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var array $filtros */
/** @var int $total */
/** @var array $secciones */
/** @var array $otras */
/** @var array $porEdificio */
/** @var array $porSanitario */
/** @var array $porPeriodo */
/** @var array $textosOtro */
/** @var app\models\Edificios[] $edificios */
/** @var app\models\Sanitarios[] $sanitarios */
/** @var bool $hayHistorico */
/** @var yii\data\ActiveDataProvider $dataProvider */

use app\models\EstadisticasSatisfaccion as Est;

$this->title = 'Encuestas de satisfacción';
$this->params['breadcrumbs'][] = $this->title;

$s = $secciones;
$prom = static fn ($x) => $x === null ? '—' : number_format($x, 2);
$limpieza = $s[Est::CLAVE_LIMPIEZA];
$satisf = $s[Est::CLAVE_SATISFACCION];
$problemas = $s[Est::CLAVE_PROBLEMAS];
$conProblemas = null;
if ($problemas !== null && $total > 0) {
    $ninguno = 0;
    foreach ($problemas['pregunta']->opciones as $o) {
        if ($o->clave === 'ninguno') {
            $ninguno = (int) $o->id_opcion;
        }
    }
    $sinProblema = 0;
    foreach ($problemas['dist']['filas'] as $f) {
        if ($f['id'] === $ninguno) {
            $sinProblema = $f['n'];
        }
    }
    $conProblemas = $total - $sinProblema;
}

$tablaGrupo = static function (array $filas, string $titulo): string {
    if (!$filas) {
        return '<p class="admin-muted-count mb-0">Sin encuestas en el periodo.</p>';
    }
    $html = '<div class="table-responsive"><table class="table admin-table align-middle mb-0"><thead class="admin-table-head"><tr>'
        . '<th>' . Html::encode($titulo) . '</th><th class="text-end">Encuestas</th><th class="text-end">Limpieza</th>'
        . '<th class="text-end">Satisfacción</th><th class="text-end">Con problemas</th></tr></thead><tbody>';
    foreach ($filas as $f) {
        $html .= '<tr><td>' . Html::encode($f['etiqueta']) . '</td><td class="text-end">' . $f['n'] . '</td>'
            . '<td class="text-end">' . ($f['limpieza'] === null ? '—' : number_format($f['limpieza'], 2)) . '</td>'
            . '<td class="text-end">' . ($f['satisfaccion'] === null ? '—' : number_format($f['satisfaccion'], 2)) . '</td>'
            . '<td class="text-end">' . $f['con_problemas'] . ' · ' . number_format($f['pct_problemas'], 1) . '%</td></tr>';
    }

    return $html . '</tbody></table></div>';
};
?>
<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Administración</span>
            <h1 class="admin-page-title">Encuestas de satisfacción</h1>
        </div>
        <div class="admin-page-actions">
            <?php if ($hayHistorico): ?>
                <?= Html::a('Encuesta anterior', ['index', 'historico' => 1], ['class' => 'btn-cancel-admin']) ?>
            <?php endif; ?>
            <?= Html::a('Vista previa', ['vista-previa'], ['class' => 'btn-cancel-admin']) ?>
            <?= Html::a('Administrar preguntas', ['preguntas'], ['class' => 'btn-primary-admin']) ?>
        </div>
    </header>

    <div class="admin-card mb-3">
        <?= Html::beginForm(['index'], 'get', ['class' => 'row g-2 align-items-end']) ?>
            <div class="col-6 col-md-2">
                <label class="form-label" for="f-desde">Desde</label>
                <input type="date" id="f-desde" name="desde" class="form-control" value="<?= Html::encode($filtros['desde']) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label" for="f-hasta">Hasta</label>
                <input type="date" id="f-hasta" name="hasta" class="form-control" value="<?= Html::encode($filtros['hasta']) ?>">
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label" for="f-edificio">Edificio</label>
                <select id="f-edificio" name="id_edificio" class="form-select">
                    <option value="">Todos</option>
                    <?php foreach ($edificios as $e): ?>
                        <option value="<?= (int) $e->id_edificio ?>"<?= (int) $filtros['id_edificio'] === (int) $e->id_edificio ? ' selected' : '' ?>><?= Html::encode($e->nombre) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label" for="f-sanitario">Sanitario</label>
                <select id="f-sanitario" name="id_sanitario" class="form-select">
                    <option value="">Todos</option>
                    <?php foreach ($sanitarios as $sa): ?>
                        <option value="<?= (int) $sa->id_sanitario ?>"<?= (int) $filtros['id_sanitario'] === (int) $sa->id_sanitario ? ' selected' : '' ?>><?= Html::encode($sa->nombre) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-2 d-flex gap-2">
                <button type="submit" class="btn-primary-admin flex-fill">Filtrar</button>
                <?= Html::a('Limpiar', ['index'], ['class' => 'btn-cancel-admin']) ?>
            </div>
        <?= Html::endForm() ?>
    </div>

    <div class="admin-stat-grid mb-3">
        <div class="admin-stat-card">
            <div class="admin-stat-label">Encuestas recibidas</div>
            <div class="admin-stat-value"><?= number_format($total) ?></div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-label">Limpieza (promedio de 5)</div>
            <div class="admin-stat-value"><?= $prom($limpieza['promedio'] ?? null) ?></div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-label">Satisfacción (promedio de 5)</div>
            <div class="admin-stat-value"><?= $prom($satisf['promedio'] ?? null) ?></div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-label">Reportaron problemas</div>
            <div class="admin-stat-value">
                <?= $conProblemas === null ? '—' : number_format($conProblemas) . ' <small>(' . number_format($conProblemas * 100 / max(1, $total), 1) . '%)</small>' ?>
            </div>
        </div>
    </div>

    <?php if ($total === 0): ?>
        <div class="admin-card mb-3">
            <div class="admin-empty-state">
                <i class="bi bi-chat-square-text" aria-hidden="true"></i>
                <span>No hay encuestas de la versión actual en el periodo seleccionado.</span>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-3 mb-3">
            <?php if ($problemas !== null): ?>
                <div class="col-12 col-lg-6">
                    <div class="admin-card h-100">
                        <h2 class="h6 fw-bold mb-3">Problemas más frecuentes</h2>
                        <?= $this->render('_distribucion', ['dist' => $problemas['dist'], 'ordenar' => true, 'multiple' => true]) ?>
                        <?php if ($textosOtro): ?>
                            <h3 class="h6 fw-bold mt-4 mb-2">Descripciones de «Otro problema»</h3>
                            <ul class="enc-textos">
                                <?php foreach ($textosOtro as $t): ?>
                                    <li>
                                        <?= Html::encode($t['texto_libre']) ?>
                                        <small class="text-muted">· <?= Html::encode($t['sanitario']) ?> · <?= Html::encode(substr($t['fecha_hora'], 0, 10)) ?></small>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
            <div class="col-12 col-lg-6">
                <?php foreach ([Est::CLAVE_FRECUENCIA => 'Frecuencia de los problemas', Est::CLAVE_IMPACTO => 'Impacto en el uso'] as $clave => $titulo): ?>
                    <?php if ($s[$clave] !== null): ?>
                        <div class="admin-card mb-3">
                            <h2 class="h6 fw-bold mb-3"><?= Html::encode($titulo) ?></h2>
                            <?= $this->render('_distribucion', ['dist' => $s[$clave]['dist'], 'ordenar' => false, 'multiple' => false]) ?>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <?php foreach ([Est::CLAVE_LIMPIEZA => 'Calificación de limpieza', Est::CLAVE_SATISFACCION => 'Satisfacción general'] as $clave => $titulo): ?>
                <?php if ($s[$clave] !== null): ?>
                    <div class="col-12 col-lg-6">
                        <div class="admin-card h-100">
                            <h2 class="h6 fw-bold mb-3"><?= Html::encode($titulo) ?> · promedio <?= $prom($s[$clave]['promedio']) ?></h2>
                            <?= $this->render('_distribucion', ['dist' => $s[$clave]['dist'], 'ordenar' => false, 'multiple' => false]) ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <?php foreach ($otras as $o): ?>
            <div class="admin-card mb-3">
                <h2 class="h6 fw-bold mb-3">
                    <?= Html::encode($o['pregunta']->pregunta) ?>
                    <?= $o['promedio'] !== null ? ' · promedio ' . $prom($o['promedio']) : '' ?>
                    <?= (int) $o['pregunta']->estado ? '' : '<span class="admin-badge admin-badge-inactive ms-2">Inactiva</span>' ?>
                </h2>
                <?= $this->render('_distribucion', [
                    'dist' => $o['dist'],
                    'ordenar' => $o['pregunta']->tipo_respuesta === 'multiple',
                    'multiple' => $o['pregunta']->tipo_respuesta === 'multiple',
                ]) ?>
            </div>
        <?php endforeach; ?>

        <div class="admin-card mb-3">
            <h2 class="h6 fw-bold mb-3">Por edificio</h2>
            <?= $tablaGrupo($porEdificio, 'Edificio') ?>
        </div>
        <div class="admin-card mb-3">
            <h2 class="h6 fw-bold mb-3">Por sanitario</h2>
            <?= $tablaGrupo($porSanitario, 'Sanitario') ?>
        </div>
        <div class="admin-card mb-3">
            <h2 class="h6 fw-bold mb-3">Por periodo</h2>
            <?= $tablaGrupo($porPeriodo, 'Periodo') ?>
        </div>
    <?php endif; ?>

    <div class="admin-card">
        <h2 class="h6 fw-bold mb-3">Encuestas recibidas</h2>
        <?= GridView::widget([
            'dataProvider' => $dataProvider,
            'tableOptions' => ['class' => 'table admin-table align-middle mb-0'],
            'headerRowOptions' => ['class' => 'admin-table-head'],
            'summary' => 'Mostrando {begin} a {end} de {totalCount} registros',
            'emptyText' => 'No hay encuestas registradas.',
            'layout' => "<div class=\"table-responsive\">{items}</div>\n{summary}\n{pager}",
            'columns' => [
                ['attribute' => 'id_evaluacion', 'label' => 'ID'],
                ['attribute' => 'edificio_nombre', 'label' => 'Edificio'],
                ['attribute' => 'sanitario_nombre', 'label' => 'Sanitario'],
                ['attribute' => 'turno', 'label' => 'Turno'],
                ['attribute' => 'fecha_hora', 'label' => 'Fecha y hora'],
                [
                    'label' => '',
                    'format' => 'raw',
                    'value' => static fn ($m) => Html::a('Ver', ['ver', 'id' => $m['id_evaluacion']], ['class' => 'btn-action-view']),
                ],
            ],
        ]); ?>
    </div>
</section>
