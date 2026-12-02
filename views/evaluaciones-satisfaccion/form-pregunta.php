<?php

use app\models\EncuestaNucleo;
use app\models\PreguntasSatisfaccion;
use yii\helpers\Html;
use yii\web\View;

/** @var yii\web\View $this */
/** @var app\models\PreguntasSatisfaccion $model */
/** @var string[] $errores */
/** @var array $filas */
/** @var app\models\PreguntasSatisfaccion[] $origenes */
/** @var app\models\CategoriasOpcionesSatisfaccion[] $categorias */
/** @var bool $conRespuestas */
/** @var int[] $condicionIds */

$nueva = $model->isNewRecord;
$this->title = $nueva ? 'Nueva pregunta' : 'Editar pregunta';
$this->params['breadcrumbs'][] = ['label' => 'Encuestas', 'url' => ['index']];
$this->params['breadcrumbs'][] = ['label' => 'Preguntas', 'url' => ['preguntas']];
$this->params['breadcrumbs'][] = $this->title;

$tipos = [
    EncuestaNucleo::TIPO_ESCALA => 'Escala numérica',
    EncuestaNucleo::TIPO_UNICA => 'Selección única',
    EncuestaNucleo::TIPO_MULTIPLE => 'Selección múltiple',
];
$operadores = [
    EncuestaNucleo::OP_ALGUNA_DE => 'Se selecciona alguna de estas opciones',
    EncuestaNucleo::OP_ALGUNA_EXCEPTO => 'Se selecciona alguna distinta de estas opciones',
    EncuestaNucleo::OP_NINGUNA_DE => 'No se selecciona ninguna de estas opciones',
];

$renderFila = static function (string $i, array $f) use ($categorias): string {
    $opcionesCat = '<option value="">Sin categoría</option>';
    foreach ($categorias as $c) {
        $opcionesCat .= '<option value="' . (int) $c->id_categoria . '"' . ((int) $f['id_categoria'] === (int) $c->id_categoria ? ' selected' : '') . '>'
            . Html::encode($c->nombre) . '</option>';
    }
    $n = 'opciones[' . $i . ']';

    return '<div class="enc-fila" data-fila>'
        . '<input type="hidden" name="' . $n . '[id]" value="' . (int) $f['id'] . '">'
        . '<div class="enc-fila-texto"><label class="form-label small mb-1">Opción</label>'
        . '<input type="text" class="form-control" name="' . $n . '[texto]" maxlength="255" value="' . Html::encode($f['texto']) . '" placeholder="Texto de la opción"></div>'
        . '<div class="enc-fila-campo" data-solo="escala"><label class="form-label small mb-1">Valor</label>'
        . '<input type="number" class="form-control" name="' . $n . '[valor]" value="' . Html::encode((string) $f['valor']) . '" min="0" max="100"></div>'
        . '<div class="enc-fila-campo" data-solo="multiple"><label class="form-label small mb-1">Categoría</label>'
        . '<select class="form-select" name="' . $n . '[id_categoria]">' . $opcionesCat . '</select></div>'
        . '<div class="enc-fila-marcas" data-solo="multiple">'
        . '<label><input type="checkbox" name="' . $n . '[excluyente]" value="1"' . ($f['excluyente'] ? ' checked' : '') . '> Excluyente</label>'
        . '<label><input type="checkbox" name="' . $n . '[requiere_texto]" value="1"' . ($f['requiere_texto'] ? ' checked' : '') . '> Pide descripción</label></div>'
        . '<div class="enc-fila-campo"><label class="form-label small mb-1">Estado</label>'
        . '<select class="form-select" name="' . $n . '[estado]"><option value="1"' . ($f['estado'] ? ' selected' : '') . '>Activa</option>'
        . '<option value="0"' . ($f['estado'] ? '' : ' selected') . '>Inactiva</option></select></div>'
        . '<button type="button" class="btn-remove-opcion" data-quitar title="Quitar opción"><i class="bi bi-x-lg"></i></button>'
        . ($f['con_respuestas'] ?? false ? '<div class="enc-fila-nota">Tiene respuestas: al quitarla se desactiva y se conserva el histórico.</div>' : '')
        . '</div>';
};
?>
<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Encuestas</span>
            <h1 class="admin-page-title"><?= Html::encode($this->title) ?></h1>
            <p class="admin-page-subtitle">Los cambios aplican a encuestas nuevas. Las respuestas anteriores se conservan.</p>
        </div>
        <div class="admin-page-actions">
            <?= Html::a('Volver al listado', ['preguntas'], ['class' => 'btn-cancel-admin']) ?>
        </div>
    </header>

    <?php if ($errores): ?>
        <div class="admin-alert admin-alert-warning">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <div><ul class="mb-0 ps-3"><?php foreach ($errores as $e): ?><li><?= Html::encode($e) ?></li><?php endforeach; ?></ul></div>
        </div>
    <?php endif; ?>

    <?= Html::beginForm('', 'post', ['id' => 'pregunta-form']) ?>

    <div class="admin-card">
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label" for="p-texto">Pregunta</label>
                <textarea id="p-texto" name="Pregunta[pregunta]" class="form-control" rows="2" maxlength="500" required><?= Html::encode($model->pregunta) ?></textarea>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="p-tipo">Tipo de respuesta</label>
                <select id="p-tipo" name="Pregunta[tipo_respuesta]" class="form-select"<?= $conRespuestas ? ' disabled' : '' ?>>
                    <?php foreach ($tipos as $v => $e): ?>
                        <option value="<?= $v ?>"<?= $model->tipo_respuesta === $v ? ' selected' : '' ?>><?= Html::encode($e) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($conRespuestas): ?><div class="form-text">No editable: la pregunta ya tiene respuestas.</div><?php endif; ?>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label" for="p-orden">Orden</label>
                <input type="number" id="p-orden" name="Pregunta[orden]" class="form-control" min="1" value="<?= (int) $model->orden ?>">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label d-block">Opciones</label>
                <label class="switch-inline"><input type="checkbox" name="Pregunta[obligatoria]" value="1"<?= (int) $model->obligatoria ? ' checked' : '' ?>><span>Obligatoria</span></label>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label d-block">Estado</label>
                <label class="switch-inline"><input type="checkbox" name="Pregunta[estado]" value="1"<?= (int) $model->estado ? ' checked' : '' ?>><span>Activa en la encuesta</span></label>
            </div>
        </div>

        <?php if ($conRespuestas): ?>
            <div class="enc-significado mt-3">
                <div class="form-label">Esta pregunta ya tiene respuestas. Si cambias su texto:</div>
                <label class="d-block"><input type="radio" name="significado" value="correccion" checked> Es una corrección menor (mismo significado).</label>
                <label class="d-block"><input type="radio" name="significado" value="nueva"> Cambia su significado: crear una pregunta nueva y dejar esta inactiva con su histórico.</label>
            </div>
        <?php endif; ?>
    </div>

    <div class="admin-card mt-3">
        <h2 class="h6 fw-bold mb-1">Condición de visibilidad</h2>
        <p class="admin-muted-count mb-3">Opcional. La pregunta solo se muestra y se exige cuando se cumple la condición.</p>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="c-origen">Pregunta de origen</label>
                <select id="c-origen" name="cond_origen" class="form-select">
                    <option value="">Siempre visible</option>
                    <?php foreach ($origenes as $o): ?>
                        <option value="<?= (int) $o->id_pregunta ?>"<?= (int) $model->condicion_origen_id === (int) $o->id_pregunta ? ' selected' : '' ?>>
                            <?= (int) $o->orden ?>. <?= Html::encode(mb_strimwidth($o->pregunta, 0, 70, '…')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6" data-condicion>
                <label class="form-label" for="c-operador">Cuándo se muestra</label>
                <select id="c-operador" name="cond_operador" class="form-select">
                    <?php foreach ($operadores as $v => $e): ?>
                        <option value="<?= $v ?>"<?= $model->condicion_operador === $v ? ' selected' : '' ?>><?= Html::encode($e) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12" data-condicion>
                <?php foreach ($origenes as $o): ?>
                    <div class="enc-cond-opciones" data-origen="<?= (int) $o->id_pregunta ?>" hidden>
                        <?php foreach ($o->opciones as $op): ?>
                            <label class="enc-cond-opcion">
                                <input type="checkbox" name="cond_opciones[]" value="<?= (int) $op->id_opcion ?>" disabled
                                    <?= (int) $model->condicion_origen_id === (int) $o->id_pregunta && in_array((int) $op->id_opcion, $condicionIds, true) ? 'checked' : '' ?>>
                                <?= Html::encode($op->texto) ?><?= (int) $op->estado ? '' : ' (inactiva)' ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="admin-card mt-3">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <div>
                <h2 class="h6 fw-bold mb-1">Opciones de respuesta</h2>
                <p class="admin-muted-count mb-0">Cada opción conserva su identificador aunque cambies su texto. En escalas, el valor es la calificación numérica.</p>
            </div>
            <div class="d-flex gap-2">
                <?php if (!$nueva && $model->tipo_respuesta === EncuestaNucleo::TIPO_MULTIPLE): ?>
                    <?= Html::a('Categorías', ['categorias', 'id' => $model->id_pregunta], ['class' => 'btn-cancel-admin']) ?>
                <?php endif; ?>
                <button type="button" id="btn-add-opcion" class="btn-secondary-admin"><i class="bi bi-plus-lg me-1"></i>Agregar opción</button>
            </div>
        </div>
        <div id="opciones-lista">
            <?php foreach (array_values($filas) as $i => $f): ?>
                <?= $renderFila((string) $i, $f) ?>
            <?php endforeach; ?>
        </div>
        <template id="opcion-plantilla"><?= $renderFila('__I__', ['id' => 0, 'texto' => '', 'id_categoria' => null, 'valor' => null, 'excluyente' => 0, 'requiere_texto' => 0, 'estado' => 1]) ?></template>
        <?php if ($nueva): ?>
            <p class="admin-muted-count mt-3 mb-0">Las categorías de las opciones se configuran después de guardar una pregunta de selección múltiple.</p>
        <?php endif; ?>
    </div>

    <div class="admin-form-actions mt-3">
        <?= Html::a('Cancelar', ['preguntas'], ['class' => 'btn-cancel-admin']) ?>
        <button type="submit" class="btn-primary-admin" id="btn-guardar-pregunta">Guardar</button>
    </div>

    <?= Html::endForm() ?>
</section>

<?php
$this->registerJs(<<<'JS'
(function () {
    var form = document.getElementById('pregunta-form');
    var lista = document.getElementById('opciones-lista');
    var plantilla = document.getElementById('opcion-plantilla');
    var tipo = document.getElementById('p-tipo');
    var origen = document.getElementById('c-origen');
    var siguiente = lista.querySelectorAll('[data-fila]').length;

    function aplicarTipo() {
        var t = tipo.value;
        form.querySelectorAll('[data-solo]').forEach(function (el) {
            el.hidden = el.getAttribute('data-solo') !== t;
        });
    }
    function aplicarOrigen() {
        var v = origen.value;
        form.querySelectorAll('[data-condicion]').forEach(function (el) { el.hidden = v === ''; });
        form.querySelectorAll('.enc-cond-opciones').forEach(function (g) {
            var activo = g.getAttribute('data-origen') === v;
            g.hidden = !activo;
            g.querySelectorAll('input').forEach(function (i) { i.disabled = !activo; });
        });
    }

    document.getElementById('btn-add-opcion').addEventListener('click', function () {
        var cont = document.createElement('div');
        cont.innerHTML = plantilla.innerHTML.split('__I__').join(String(siguiente++));
        lista.appendChild(cont.firstElementChild);
        aplicarTipo();
    });
    lista.addEventListener('click', function (e) {
        var b = e.target.closest('[data-quitar]');
        if (b) b.closest('[data-fila]').remove();
    });
    form.addEventListener('submit', function () {
        var b = document.getElementById('btn-guardar-pregunta');
        b.disabled = true;
        b.textContent = 'Guardando...';
    });
    tipo.addEventListener('change', aplicarTipo);
    origen.addEventListener('change', aplicarOrigen);
    aplicarTipo();
    aplicarOrigen();
})();
JS, View::POS_END);
