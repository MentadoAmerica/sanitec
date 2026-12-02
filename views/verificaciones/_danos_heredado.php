<?php

use app\models\ReportesDanos;
use yii\helpers\Html;
use yii\helpers\Json;

/**
 * Bloque de daños integrado al cuestionario general.
 * Solo se usa mientras la base no tenga aplicadas las migraciones m261130_*; después
 * los daños se registran en la pantalla independiente del cuestionario especial.
 *
 * @var yii\web\View $this
 * @var app\models\TiposDano[] $tiposDano
 * @var array $danosHeredado ['id' => id_pregunta, 'valor_si' => clave]
 * @var string $danosJson
 */
?>
<div class="admin-card mt-3" id="danos-inmobiliario-block" style="display:none;border:2px solid #f0e0b8;background:#fdf8ec;">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h2 class="h6 fw-bold mb-1"><i class="bi bi-tools me-1"></i>Reporte de daños a mobiliario o inmobiliario</h2>
            <p class="admin-muted-count mb-0">
                Estos daños los atiende <strong>Recursos Materiales</strong>. Agrega cada daño con su descripción y, si es posible, una foto.
            </p>
        </div>
        <button type="button" id="btn-add-dano" class="btn-secondary-admin"><i class="bi bi-plus-lg me-1"></i>Agregar daño</button>
    </div>
    <div id="danos-container"></div>
    <input type="hidden" name="danos_json" id="danos_json" value="[]">
</div>

<template id="dano-template">
    <div class="dano-item" style="background:#fff;border:1px solid #e6dcd6;border-radius:10px;padding:16px;margin-bottom:12px;">
        <div class="d-flex align-items-center gap-2 mb-2">
            <strong class="flex-grow-1">Daño <span class="dano-item-num">1</span></strong>
            <button type="button" class="btn-remove-dano btn btn-sm" style="background:#fbeaee;border:1px solid #e8c5cc;color:#7b1e2f;" title="Quitar este daño"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Tipo de daño *</label>
                <select class="form-select dano-tipo">
                    <option value="">Selecciona el tipo</option>
                    <?php foreach ($tiposDano as $td): ?>
                        <option value="<?= (int) $td->id_tipo_dano ?>"><?= Html::encode($td->nombre) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Ubicación específica *</label>
                <input type="text" class="form-control dano-ubicacion" maxlength="255" placeholder="Ej. cubículo 2, lavabo izquierdo">
            </div>
            <div class="col-12">
                <label class="form-label">Descripción del problema *</label>
                <textarea class="form-control dano-descripcion" rows="2" maxlength="1000"></textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label">¿Afecta el uso? *</label>
                <select class="form-select dano-afecta">
                    <?php foreach (ReportesDanos::AFECTA_USO as $k => $v): ?>
                        <option value="<?= Html::encode($k) ?>"><?= Html::encode($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Antigüedad o frecuencia *</label>
                <select class="form-select dano-antiguedad">
                    <?php foreach (ReportesDanos::ANTIGUEDAD as $k => $v): ?>
                        <option value="<?= Html::encode($k) ?>"><?= Html::encode($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <label class="form-label">Fotografía (opcional · JPG, PNG o WEBP · máx. 5 MB)</label>
                <input type="file" class="form-control dano-foto" accept="image/jpeg,image/png,image/webp">
            </div>
        </div>
    </div>
</template>

<?php
$config = Json::htmlEncode([
    'idPregunta' => (int) $danosHeredado['id'],
    'valorSi' => (string) $danosHeredado['valor_si'],
    'previos' => json_decode($danosJson, true) ?: [],
]);
$this->registerJs(<<<JS
(function () {
    var cfg = {$config};
    var bloque = document.getElementById('danos-inmobiliario-block');
    var cont = document.getElementById('danos-container');
    var tpl = document.getElementById('dano-template');
    var oculto = document.getElementById('danos_json');
    function renumerar() {
        cont.querySelectorAll('.dano-item').forEach(function (it, i) { it.querySelector('.dano-item-num').textContent = i + 1; });
    }
    function crear(dato) {
        cont.appendChild(tpl.content.cloneNode(true));
        var it = cont.lastElementChild;
        if (dato) {
            it.querySelector('.dano-tipo').value = dato.id_tipo_dano || '';
            it.querySelector('.dano-ubicacion').value = dato.ubicacion || '';
            it.querySelector('.dano-descripcion').value = dato.descripcion || '';
            if (dato.afecta_uso) it.querySelector('.dano-afecta').value = dato.afecta_uso;
            if (dato.antiguedad) it.querySelector('.dano-antiguedad').value = dato.antiguedad;
        }
        renumerar();
    }
    document.getElementById('btn-add-dano').addEventListener('click', function () { crear(null); });
    cont.addEventListener('click', function (e) {
        var b = e.target.closest('.btn-remove-dano');
        if (b) { b.closest('.dano-item').remove(); renumerar(); }
    });
    function actualizar() {
        var r = document.querySelector('input[name="checklist[' + cfg.idPregunta + ']"]:checked');
        var si = r && r.value === cfg.valorSi;
        bloque.style.display = si ? 'block' : 'none';
        if (si && !cont.children.length) crear(null);
        if (!si) cont.innerHTML = '';
    }
    document.querySelectorAll('input[name="checklist[' + cfg.idPregunta + ']"]').forEach(function (r) {
        r.addEventListener('change', actualizar);
    });
    (cfg.previos || []).forEach(crear);
    actualizar();

    window.sanitecSerializarDanos = function () {
        if (bloque.style.display === 'none') { oculto.value = '[]'; return true; }
        var items = [], ok = true;
        cont.querySelectorAll('.dano-item').forEach(function (it, i) {
            var d = {
                id_tipo_dano: parseInt(it.querySelector('.dano-tipo').value || '0', 10),
                ubicacion: it.querySelector('.dano-ubicacion').value.trim(),
                descripcion: it.querySelector('.dano-descripcion').value.trim(),
                afecta_uso: it.querySelector('.dano-afecta').value,
                antiguedad: it.querySelector('.dano-antiguedad').value
            };
            var valido = d.id_tipo_dano > 0 && d.ubicacion !== '' && d.descripcion !== '';
            it.style.borderColor = valido ? '#e6dcd6' : '#e85d75';
            ok = ok && valido;
            items.push(d);
            var foto = it.querySelector('.dano-foto');
            if (foto && foto.files.length) foto.name = 'dano_foto_' + i;
        });
        oculto.value = JSON.stringify(items);
        if (!ok) bloque.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return ok;
    };
})();
JS
);
