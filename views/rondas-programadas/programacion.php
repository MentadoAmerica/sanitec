<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var string $semanaInicio */
/** @var string $semanaFin */
/** @var string $semanaAnterior */
/** @var string $semanaSiguiente */
/** @var array $dias */
/** @var array $sanitariosPorEdificio */

$this->title = 'Rondas programadas';
$this->params['breadcrumbs'][] = $this->title;

$meses = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$nomMes = function ($fecha) use ($meses) {
    return $meses[(int) date('n', strtotime($fecha)) - 1];
};
$rangoLabel = date('d', strtotime($semanaInicio)) . ' de ' . $nomMes($semanaInicio)
    . ' – ' . date('d', strtotime($semanaFin)) . ' de ' . $nomMes($semanaFin)
    . ' de ' . date('Y', strtotime($semanaFin));

$semanaActualLunes = date('Y-m-d', strtotime('-' . ((int) date('N') - 1) . ' days'));
$esSemanaActual = $semanaInicio === $semanaActualLunes;
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Servicio Social</span>
            <h1 class="admin-page-title">Rondas programadas</h1>
            <p class="admin-page-subtitle">
                Calendario semanal de rondas. Los alumnos las verán automáticamente el día que correspondan.
            </p>
        </div>
        <div class="admin-page-actions">
            <?= Html::a('Historial', ['historial'], ['class' => 'btn-secondary-admin']) ?>
            <?= Html::a(
                '<i class="bi bi-plus-lg me-2"></i>Nueva ronda',
                ['create'],
                ['class' => 'btn-primary-admin', 'encode' => false]
            ) ?>
        </div>
    </header>

    <div class="calendario-nav">
        <a href="<?= Html::encode(Yii::$app->urlManager->createUrl(['rondas-programadas/index', 'semana' => $semanaAnterior])) ?>"
           class="btn-cancel-admin">
            <i class="bi bi-chevron-left"></i> Semana anterior
        </a>

        <div class="calendario-titulo">
            <strong><?= Html::encode($rangoLabel) ?></strong>
            <?php if (!$esSemanaActual): ?>
                <a href="<?= Html::encode(Yii::$app->urlManager->createUrl(['rondas-programadas/index', 'semana' => $semanaActualLunes])) ?>"
                   class="btn-secondary-admin ms-2" style="font-size:.85rem;padding:6px 12px;">
                    Ir a esta semana
                </a>
            <?php else: ?>
                <span class="admin-badge admin-badge-active ms-2">Semana actual</span>
            <?php endif; ?>
        </div>

        <a href="<?= Html::encode(Yii::$app->urlManager->createUrl(['rondas-programadas/index', 'semana' => $semanaSiguiente])) ?>"
           class="btn-cancel-admin">
            Semana siguiente <i class="bi bi-chevron-right"></i>
        </a>
    </div>

    <div class="calendario-semana">
        <?php foreach ($dias as $dia): ?>
            <?php
            $clases = ['calendario-dia'];
            if ($dia['esHoy']) $clases[] = 'calendario-dia-hoy';
            if ($dia['pasado']) $clases[] = 'calendario-dia-pasado';
            ?>
            <div class="<?= implode(' ', $clases) ?>">
                <div class="calendario-dia-header">
                    <div class="calendario-dia-nombre"><?= Html::encode($dia['nombre']) ?></div>
                    <div class="calendario-dia-num">
                        <?= (int) $dia['dia'] ?>
                        <?php if ($dia['esHoy']): ?>
                            <span class="calendario-hoy-badge">HOY</span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (empty($dia['turnos'])): ?>
                    <div class="calendario-vacio">
                        <span class="admin-muted-count">Sin rondas</span>
                        <?php if (!$dia['pasado']): ?>
                            <?= Html::a(
                                '<i class="bi bi-plus"></i>',
                                ['create'],
                                [
                                    'class' => 'calendario-add-mini',
                                    'title' => 'Programar ronda para este día',
                                    'encode' => false,
                                ]
                            ) ?>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <?php foreach ($dia['turnos'] as $turno): ?>
                        <div class="calendario-turno">
                            <div class="calendario-turno-titulo">
                                <i class="bi bi-clock"></i>
                                <?= Html::encode($turno['nombre']) ?>
                            </div>

                            <?php foreach ($turno['bloques'] as $bloque): ?>
                                <div class="calendario-bloque">
                                    <div class="calendario-bloque-header">
                                        <div>
                                            <strong><?= Html::encode($bloque['edificio']) ?></strong>
                                            <div class="admin-muted-count" style="font-size:.72rem;">
                                                <?= Html::encode($bloque['horario']) ?>
                                            </div>
                                        </div>
                                        <?php if (!$dia['pasado']): ?>
                                            <button type="button"
                                                    class="calendario-add-btn"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modal-agregar-sanitarios"
                                                    data-fecha="<?= Html::encode($dia['fecha']) ?>"
                                                    data-id-horario="<?= (int) $bloque['id_horario_ss'] ?>"
                                                    data-id-edificio="<?= (int) $bloque['id_edificio'] ?>"
                                                    data-edificio="<?= Html::encode($bloque['edificio']) ?>"
                                                    data-horario="<?= Html::encode($bloque['horario']) ?>"
                                                    data-semana="<?= Html::encode($semanaInicio) ?>"
                                                    data-existentes="<?= Html::encode(json_encode(array_column($bloque['sanitarios'], 'id_sanitario'))) ?>"
                                                    title="Agregar sanitarios a este bloque">
                                                <i class="bi bi-plus-lg"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>

                                    <div class="calendario-sanitarios">
                                       <?php foreach ($bloque['sanitarios'] as $s): ?>
    <div class="calendario-sanitario-chip">
        <span class="calendario-sanitario-nombre">
            <?= Html::encode($s['nombre']) ?>
            <?php if ($s['tipo']): ?>
                <span class="admin-muted-count">· <?= Html::encode($s['tipo']) ?></span>
            <?php endif; ?>
        </span>
        <?php if (!$dia['pasado']): ?>
            <?= Html::a(
                '<i class="bi bi-x-lg"></i>',
                ['delete', 'id_ronda' => $s['id_ronda']],
                [
                    'class' => 'calendario-chip-remove',
                    'title' => 'Quitar sanitario',
                    'encode' => false,
                    'data' => [
                        'confirm' => '¿Quitar el sanitario ' . $s['nombre'] . ' de esta ronda? Esta acción no se puede deshacer.',
                        'method' => 'post',
                        'params' => ['semana' => $semanaInicio],
                    ],
                ]
            ) ?>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- modal agregar sanitarios -->
<div class="modal fade" id="modal-agregar-sanitarios" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius:12px;">
            <form method="post" action="<?= Html::encode(Yii::$app->urlManager->createUrl(['rondas-programadas/agregar-sanitarios'])) ?>">
                <input type="hidden" name="<?= Yii::$app->request->csrfParam ?>" value="<?= Yii::$app->request->csrfToken ?>">
                <input type="hidden" name="fecha" id="modal-fecha">
                <input type="hidden" name="id_horario_ss" id="modal-id-horario">
                <input type="hidden" name="id_edificio" id="modal-id-edificio">
                <input type="hidden" name="semana" id="modal-semana">

                <div class="modal-header" style="border-bottom:1px solid #e6dcd6;">
                    <h5 class="modal-title" style="color:#2c1e22;">
                        Agregar sanitarios a <span id="modal-edificio-label"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="modal-body">
                    <p class="admin-muted-count mb-3" style="font-size:.85rem;">
                        Fecha: <strong id="modal-fecha-label"></strong>
                        · Horario: <strong id="modal-horario-label"></strong>
                    </p>
                    <div id="modal-sanitarios-lista" class="modal-lista-sanitarios"></div>
                </div>

                <div class="modal-footer" style="border-top:1px solid #e6dcd6;">
                    <button type="button" class="btn-cancel-admin" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-primary-admin">Agregar seleccionados</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$sanitariosJson = json_encode($sanitariosPorEdificio, JSON_UNESCAPED_UNICODE);
$this->registerJs(<<<JS
(function () {
    var sanitariosPorEdificio = {$sanitariosJson};
    var modal = document.getElementById('modal-agregar-sanitarios');
    if (!modal) return;

    modal.addEventListener('show.bs.modal', function (event) {
        var btn = event.relatedTarget;
        if (!btn) return;

        var fecha = btn.getAttribute('data-fecha');
        var idHorario = btn.getAttribute('data-id-horario');
        var idEdificio = btn.getAttribute('data-id-edificio');
        var edificio = btn.getAttribute('data-edificio');
        var horario = btn.getAttribute('data-horario');
        var semana = btn.getAttribute('data-semana');
        var existentes = JSON.parse(btn.getAttribute('data-existentes') || '[]');

        document.getElementById('modal-fecha').value = fecha;
        document.getElementById('modal-id-horario').value = idHorario;
        document.getElementById('modal-id-edificio').value = idEdificio;
        document.getElementById('modal-semana').value = semana;
        document.getElementById('modal-edificio-label').textContent = edificio;
        document.getElementById('modal-horario-label').textContent = horario;
        document.getElementById('modal-fecha-label').textContent = fecha;

        var lista = sanitariosPorEdificio[idEdificio] || [];
        var contenedor = document.getElementById('modal-sanitarios-lista');
        contenedor.innerHTML = '';

        var disponibles = lista.filter(function (s) {
            return existentes.indexOf(s.id_sanitario) === -1;
        });

        if (disponibles.length === 0) {
            contenedor.innerHTML = '<div class="admin-muted-count">Todos los sanitarios de este edificio ya están en la ronda.</div>';
            return;
        }

        disponibles.forEach(function (s) {
            var label = document.createElement('label');
            label.className = 'modal-sanitario-item';
            label.innerHTML = '<input type="checkbox" name="sanitarios[]" value="' + s.id_sanitario + '">'
                + '<span>' + s.nombre + (s.tipo ? ' · ' + s.tipo : '') + '</span>';
            contenedor.appendChild(label);
        });
    });
})();
JS
);