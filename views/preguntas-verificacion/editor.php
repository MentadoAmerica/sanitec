<?php

use app\models\Esquema;
use app\models\PreguntasVerificacion;
use app\models\SeccionesVerificacion;
use yii\helpers\Html;
use yii\helpers\Json;

/** @var yii\web\View $this */
/** @var app\models\PreguntasVerificacion $model */
/** @var array $tiposReporte id => nombre */
/** @var bool $esNuevo */

$this->title = $esNuevo ? 'Nueva pregunta de verificación' : 'Editar pregunta de verificación';
$this->params['breadcrumbs'][] = ['label' => 'Preguntas de verificación', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;

$configurable = Esquema::cuestionarioConfigurable();
$esControl = $model->esPreguntaControl();

// si hubo error de validación, se reconstruyen las filas desde lo enviado
$enviado = json_decode((string) Yii::$app->request->post('opciones_json', ''), true);
$filas = [];
if (is_array($enviado) && $enviado !== []) {
    $filas = $enviado;
} else {
    $especiales = $model->getRespuestasEspeciales();
    $triggers = $model->getReportTriggers();
    foreach ($model->getOptions() as $clave => $texto) {
        $ids = $model->getIdsTiposReporteParaRespuesta((string) $clave);
        $filas[] = [
            'clave' => (string) $clave,
            'texto' => $texto,
            'accion' => in_array((string) $clave, $especiales, true) ? 'especial' : ($ids !== [] ? 'reporte' : 'ninguna'),
            'tipos' => $ids,
        ];
    }
}
if ($filas === []) {
    $filas = [['clave' => '', 'texto' => '', 'accion' => 'ninguna', 'tipos' => []]];
}
$errores = $model->getFirstErrors();
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Cuestionario general</span>
            <h1 class="admin-page-title"><?= Html::encode($this->title) ?></h1>
        </div>
        <div class="admin-page-actions">
            <?= Html::a('Volver al listado', ['index'], ['class' => 'btn-cancel-admin']) ?>
        </div>
    </header>

    <?php if ($errores): ?>
        <div class="verif-errores-banner">
            <div class="verif-errores-titulo"><i class="bi bi-exclamation-triangle-fill"></i><strong>Revisa los datos</strong></div>
            <ul class="verif-errores-lista">
                <?php foreach ($model->getErrors() as $lista): ?>
                    <?php foreach ($lista as $e): ?><li><?= Html::encode($e) ?></li><?php endforeach; ?>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($esControl): ?>
        <div class="admin-alert admin-alert-warning">
            <i class="bi bi-shield-check"></i>
            <div>
                Esta es la <strong>pregunta final de control</strong>. El sistema la identifica por una clave interna, no por su texto,
                así que puedes redactarla libremente. Siempre está activa y es obligatoria; marca con «Cuestionario especial»
                la opción afirmativa.
            </div>
        </div>
    <?php endif; ?>

    <?= Html::beginForm('', 'post', ['id' => 'pregunta-form']) ?>
    <div class="admin-card">
        <h2 class="h6 fw-bold mb-3">Datos de la pregunta</h2>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label" for="pregunta-texto">Pregunta *</label>
                <textarea id="pregunta-texto" name="PreguntasVerificacion[pregunta]" class="form-control" rows="3"
                          maxlength="1000" required><?= Html::encode($model->pregunta) ?></textarea>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="pregunta-seccion">Sección *</label>
                <?php if ($configurable): ?>
                    <?= Html::dropDownList('PreguntasVerificacion[id_seccion]', $model->id_seccion, SeccionesVerificacion::opciones(),
                        ['class' => 'form-select', 'id' => 'pregunta-seccion', 'prompt' => 'Selecciona una sección', 'required' => true]) ?>
                <?php else: ?>
                    <?= Html::dropDownList('PreguntasVerificacion[categoria]', $model->categoria, PreguntasVerificacion::SECCIONES_BASE,
                        ['class' => 'form-select', 'id' => 'pregunta-seccion']) ?>
                <?php endif; ?>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="pregunta-orden">Orden</label>
                <input type="number" id="pregunta-orden" name="PreguntasVerificacion[orden]" class="form-control"
                       min="0" max="9999" value="<?= (int) $model->orden ?>">
                <div class="form-text">Posición en la sección.</div>
            </div>
            <div class="col-md-3">
                <label class="form-label d-block">Obligatoria</label>
                <label class="switch-inline">
                    <input type="checkbox" name="PreguntasVerificacion[obligatoria]" value="1"
                        <?= $model->obligatoria || $esControl ? 'checked' : '' ?> <?= $esControl ? 'disabled' : '' ?>>
                    <span>El alumno debe responderla</span>
                </label>
            </div>
            <div class="col-md-3">
                <label class="form-label d-block">Estado</label>
                <label class="switch-inline">
                    <input type="checkbox" name="PreguntasVerificacion[estado]" value="1"
                        <?= $model->estado || $esControl ? 'checked' : '' ?> <?= $esControl ? 'disabled' : '' ?>>
                    <span>Activa en el cuestionario</span>
                </label>
            </div>
        </div>
    </div>

    <div class="admin-card mt-3">
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
            <div>
                <h2 class="h6 fw-bold mb-1">Opciones de respuesta y acciones</h2>
                <p class="admin-muted-count mb-0">
                    Cada opción tiene <strong>una</strong> acción: ninguna, generar reporte(s) o enviar al cuestionario especial.
                    Así una misma avería no genera dos reportes.
                </p>
            </div>
            <button type="button" id="btn-add-opcion" class="btn-secondary-admin"><i class="bi bi-plus-lg me-1"></i>Agregar opción</button>
        </div>
        <div class="form-text mb-2">
            Retirar una opción no altera las respuestas ya registradas: conservan el texto con el que se respondieron.
        </div>
        <div id="opciones-container"></div>
        <input type="hidden" name="opciones_json" id="opciones-json" value="">
    </div>

    <div class="admin-form-actions mt-3">
        <?= Html::a('Cancelar', ['index'], ['class' => 'btn-cancel-admin']) ?>
        <?= Html::submitButton('Guardar pregunta', ['class' => 'btn-primary-admin']) ?>
    </div>
    <?= Html::endForm() ?>
</section>

<?php
$config = Json::htmlEncode([
    'filas' => $filas,
    'tipos' => $tiposReporte,
    'permiteEspecial' => $configurable,
]);
$this->registerJs(<<<JS
(function () {
    var cfg = {$config};
    var cont = document.getElementById('opciones-container');
    var oculto = document.getElementById('opciones-json');
    var uid = 0;
    function esc(t) {
        return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }
    function fila(f) {
        uid++;
        var div = document.createElement('div');
        div.className = 'border rounded p-3 mb-2 opcion-fila';
        div.setAttribute('data-clave', f.clave || '');
        var tipos = (f.tipos || []).map(String);
        var checks = Object.keys(cfg.tipos).map(function (id) {
            return '<label class="me-3 small"><input type="checkbox" class="tipo-check" value="' + id + '"' + (tipos.indexOf(String(id)) !== -1 ? ' checked' : '') + '> ' + esc(cfg.tipos[id]) + '</label>';
        }).join('');
        div.innerHTML = '<div class="row g-2 align-items-end">'
            + '<div class="col-md-6"><label class="form-label">Texto de la opción *</label><input type="text" class="form-control opcion-texto" maxlength="255" value="' + esc(f.texto) + '"></div>'
            + '<div class="col-md-4"><label class="form-label">Acción</label><select class="form-select opcion-accion">'
            + '<option value="ninguna">Ninguna</option><option value="reporte">Generar reporte(s)</option>'
            + (cfg.permiteEspecial ? '<option value="especial">Cuestionario especial</option>' : '')
            + '</select></div>'
            + '<div class="col-md-2 text-end"><button type="button" class="btn btn-sm btn-quitar-opcion" style="background:#fbeaee;border:1px solid #e8c5cc;color:#7b1e2f;">Retirar</button></div>'
            + '</div><div class="tipos-bloque mt-2" style="display:none;"><div class="form-text mb-1">Tipos de reporte que se generan:</div>' + checks + '</div>'
            + (f.clave ? '<div class="form-text">Clave interna: ' + esc(f.clave) + '</div>' : '<div class="form-text">Opción nueva</div>');
        cont.appendChild(div);
        div.querySelector('.opcion-accion').value = f.accion === 'especial' && !cfg.permiteEspecial ? 'ninguna' : (f.accion || 'ninguna');
        actualizar(div);
    }
    function actualizar(div) {
        div.querySelector('.tipos-bloque').style.display = div.querySelector('.opcion-accion').value === 'reporte' ? 'block' : 'none';
    }
    cont.addEventListener('change', function (e) {
        if (e.target.classList.contains('opcion-accion')) actualizar(e.target.closest('.opcion-fila'));
    });
    cont.addEventListener('click', function (e) {
        var b = e.target.closest('.btn-quitar-opcion');
        if (!b) return;
        if (cont.querySelectorAll('.opcion-fila').length <= 1) { alert('La pregunta necesita al menos una opción.'); return; }
        if (confirm('¿Retirar esta opción? Las respuestas anteriores conservarán su texto.')) b.closest('.opcion-fila').remove();
    });
    document.getElementById('btn-add-opcion').addEventListener('click', function () { fila({}); });
    cfg.filas.forEach(fila);
    document.getElementById('pregunta-form').addEventListener('submit', function (e) {
        var datos = [];
        var error = null;
        cont.querySelectorAll('.opcion-fila').forEach(function (div) {
            var accion = div.querySelector('.opcion-accion').value;
            var tipos = Array.prototype.map.call(div.querySelectorAll('.tipo-check:checked'), function (c) { return parseInt(c.value, 10); });
            var texto = div.querySelector('.opcion-texto').value.trim();
            if (accion === 'reporte' && !tipos.length && texto) error = 'Selecciona al menos un tipo de reporte para «' + texto + '».';
            datos.push({ clave: div.getAttribute('data-clave'), texto: texto, accion: accion, tipos: accion === 'reporte' ? tipos : [] });
        });
        if (error) { e.preventDefault(); alert(error); return; }
        oculto.value = JSON.stringify(datos);
    });
})();
JS
);
