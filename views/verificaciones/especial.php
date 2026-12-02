<?php

use app\models\ProcesoDanosEspeciales;
use app\models\ReportesDanos;
use app\models\ServicioEvidencias;
use yii\helpers\Html;
use yii\helpers\Json;

/** @var yii\web\View $this */
/** @var app\models\Verificaciones $verificacion */
/** @var app\models\TiposDano[] $tipos */
/** @var app\models\CategoriasDano[] $categorias */
/** @var array $activos id_tipo_reporte => reportes activos */
/** @var string[] $errores */
/** @var array $datos */
/** @var string $token */

$this->title = 'Cuestionario de daños especiales';
$this->params['breadcrumbs'][] = ['label' => 'Rondas del día', 'url' => ['/rondas-programadas/index']];
$this->params['breadcrumbs'][] = $this->title;

$ronda = $verificacion->ronda;
$sanitario = $verificacion->sanitario;
$edificio = $sanitario ? $sanitario->edificio : null;
$turno = $ronda ? $ronda->horarioSs : null;
$alumno = $verificacion->alumno;
$usuarioAlumno = $alumno ? $alumno->usuario : null;

// agrupación configurable por categoría; los tipos sin categoría se muestran al final
$grupos = [];
foreach ($categorias as $c) {
    $grupos['c' . $c->id_categoria_dano] = ['nombre' => $c->nombre, 'descripcion' => $c->descripcion, 'tipos' => []];
}
$sinCategoria = [];
$tiposJs = [];
foreach ($tipos as $t) {
    $clave = 'c' . (int) $t->id_categoria_dano;
    if ($t->id_categoria_dano && isset($grupos[$clave])) {
        $grupos[$clave]['tipos'][] = $t;
    } else {
        $sinCategoria[] = $t;
    }
    $tiposJs[(int) $t->id_tipo_dano] = [
        'id' => (int) $t->id_tipo_dano,
        'nombre' => $t->nombre,
        'descripcion' => (string) $t->descripcion,
        'prioridad' => $t->prioridad_default,
        'idTipoReporte' => (int) $t->id_tipo_reporte,
        'configurado' => $t->tipoReporte !== null && (int) $t->tipoReporte->estado === 1,
    ];
}
if ($sinCategoria !== []) {
    $grupos['sin'] = ['nombre' => $grupos === [] ? 'Tipos de daño' : 'Otros tipos de daño', 'descripcion' => null, 'tipos' => $sinCategoria];
}
$grupos = array_filter($grupos, static fn ($g) => $g['tipos'] !== []);
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Ronda en curso · Paso 2 de 2</span>
            <h1 class="admin-page-title">Cuestionario de daños especiales</h1>
        </div>
    </header>

    <div class="admin-alert admin-alert-warning" style="background:#f4faf4;border-color:#c5ddb8;color:#2f6b3a;">
        <i class="bi bi-check-circle-fill"></i>
        <div>
            <strong>El cuestionario general ya fue guardado</strong> (verificación #<?= (int) $verificacion->id_verificacion ?>).
            Si sales de esta pantalla podrás retomarla desde «Rondas del día» sin repetir el primer cuestionario.
            La ronda se marcará como completada al guardar esta revisión.
        </div>
    </div>

    <?php if (!empty($errores)): ?>
        <div class="verif-errores-banner" id="verif-errores-banner">
            <div class="verif-errores-titulo"><i class="bi bi-exclamation-triangle-fill"></i><strong>Revisa los siguientes datos</strong></div>
            <ul class="verif-errores-lista">
                <?php foreach ($errores as $e): ?>
                    <li><?= Html::encode($e) ?></li>
                <?php endforeach; ?>
            </ul>
            <div class="verif-errores-hint">Tus datos se conservaron. Por seguridad, vuelve a adjuntar las fotografías.</div>
        </div>
    <?php endif; ?>

    <div class="verif-preview">
        <div class="verif-preview-item"><span class="verif-preview-label">Edificio</span><strong><?= Html::encode($edificio ? $edificio->nombre : '—') ?></strong></div>
        <div class="verif-preview-item"><span class="verif-preview-label">Sanitario</span><strong><?= Html::encode($sanitario ? $sanitario->nombre : '—') ?></strong></div>
        <div class="verif-preview-item">
            <span class="verif-preview-label">Ronda programada</span>
            <strong>
                <?= $ronda ? Html::encode(Yii::$app->formatter->asDate($ronda->fecha_programada, 'php:d/m/Y') . ' · ' . substr((string) $ronda->hora_programada, 0, 5)) : '—' ?>
                <?= $turno ? Html::encode(' · ' . $turno->nombre_turno) : '' ?>
            </strong>
        </div>
        <div class="verif-preview-item"><span class="verif-preview-label">Alumno responsable</span><strong><?= Html::encode($usuarioAlumno ? $usuarioAlumno->getNombreCompleto() : '—') ?></strong></div>
    </div>

    <?= Html::beginForm(['guardar-especial', 'id_verificacion' => (int) $verificacion->id_verificacion], 'post', [
        'id' => 'especial-form',
        'enctype' => 'multipart/form-data',
    ]) ?>
    <input type="hidden" name="token_envio" value="<?= Html::encode($token) ?>">

    <div class="admin-card">
        <h2 class="h6 fw-bold mb-1">1. Selecciona los tipos de daño encontrados</h2>
        <p class="admin-muted-count mb-3">Puedes seleccionar varios tipos. Cada tipo genera un solo reporte con todos sus artículos afectados.</p>
        <?php if ($grupos === []): ?>
            <p class="admin-muted-count mb-0">No hay tipos de daño activos. Avisa al administrador.</p>
        <?php endif; ?>
        <?php foreach ($grupos as $g): ?>
            <div class="mb-3">
                <h3 class="admin-form-section-title mb-1"><?= Html::encode($g['nombre']) ?></h3>
                <?php if (!empty($g['descripcion'])): ?>
                    <p class="admin-muted-count mb-2"><?= Html::encode($g['descripcion']) ?></p>
                <?php endif; ?>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ($g['tipos'] as $t): ?>
                        <label class="verif-opcion especial-tipo-opcion">
                            <input type="checkbox" class="especial-tipo-check" value="<?= (int) $t->id_tipo_dano ?>">
                            <span>
                                <?= Html::encode($t->nombre) ?>
                                <?php if (!empty($activos[(int) $t->id_tipo_reporte])): ?>
                                    <i class="bi bi-exclamation-circle-fill text-warning" title="Ya existe un reporte activo de este tipo en el sanitario"></i>
                                <?php endif; ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div id="especial-grupos"></div>

    <div class="admin-card mt-3" id="especial-resumen">
        <h2 class="h6 fw-bold mb-2">Resumen</h2>
        <div class="d-flex flex-wrap gap-4">
            <div><span class="admin-muted-count">Tipos de daño</span><div class="h5 mb-0" id="resumen-tipos">0</div></div>
            <div><span class="admin-muted-count">Artículos afectados</span><div class="h5 mb-0" id="resumen-articulos">0</div></div>
            <div><span class="admin-muted-count">Reportes nuevos que se generarán</span><div class="h5 mb-0" id="resumen-reportes">0</div></div>
            <div><span class="admin-muted-count">Reportes existentes que se actualizarán</span><div class="h5 mb-0" id="resumen-actualizados">0</div></div>
        </div>
    </div>

    <div class="admin-card mt-3">
        <h2 class="h6 fw-bold mb-2">Evidencias fotográficas (opcional)</h2>
        <div class="admin-alert admin-alert-warning mb-3">
            <i class="bi bi-person-x-fill"></i>
            <div><strong>No fotografíes a personas</strong> dentro de los sanitarios. Captura solo el daño, el mobiliario o la instalación.</div>
        </div>
        <label class="btn-evidencia-upload" for="fotos-selector">
            <i class="bi bi-camera"></i><span>Agregar fotografías</span>
            <input type="file" id="fotos-selector" accept="image/jpeg,image/png,image/webp" multiple style="display:none;">
        </label>
        <div class="form-text mt-2">
            JPG, PNG o WEBP · máximo 5 MB por foto · hasta <?= ServicioEvidencias::maxArchivosPeticion() ?> fotografías y
            <?= (int) round(ServicioEvidencias::limitePeticionBytes() / 1048576) ?> MB en total. Asocia cada foto al daño o artículo correspondiente.
        </div>
        <div id="fotos-lista" class="row g-3 mt-1"></div>
    </div>

    <div class="admin-form-actions mt-3">
        <?= Html::a('Salir y continuar después', ['/rondas-programadas/index'], ['class' => 'btn-cancel-admin']) ?>
        <button type="submit" class="btn-primary-admin" id="btn-guardar-especial">Guardar revisión especial</button>
    </div>
    <?= Html::endForm() ?>
</section>

<?php
$config = Json::htmlEncode([
    'tipos' => $tiposJs,
    'activos' => $activos,
    'datos' => $datos,
    'afecta' => ReportesDanos::AFECTA_USO,
    'antiguedad' => ReportesDanos::ANTIGUEDAD,
    'decisiones' => ProcesoDanosEspeciales::DECISIONES,
    'maxFotos' => ServicioEvidencias::maxArchivosPeticion(),
    'maxBytes' => ServicioEvidencias::MAX_BYTES,
    'maxTotal' => ServicioEvidencias::limitePeticionBytes(),
    'maxArticulos' => ProcesoDanosEspeciales::MAX_ARTICULOS_GRUPO,
]);
$this->registerJs(<<<JS
(function () {
    var cfg = {$config};
    var form = document.getElementById('especial-form');
    var cont = document.getElementById('especial-grupos');
    var listaFotos = document.getElementById('fotos-lista');
    var selector = document.getElementById('fotos-selector');
    var contadorArticulos = 0, contadorFotos = 0;

    function esc(t) {
        return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }
    function opciones(mapa, sel) {
        return Object.keys(mapa).map(function (k) {
            return '<option value="' + esc(k) + '"' + (k === sel ? ' selected' : '') + '>' + esc(mapa[k]) + '</option>';
        }).join('');
    }

    function articuloHtml(claveG, claveA, a) {
        return '<div class="especial-articulo border rounded p-2 mb-2" data-articulo="' + claveA + '">'
            + '<div class="d-flex align-items-center mb-2"><strong class="flex-grow-1">Artículo <span class="num-articulo"></span></strong>'
            + '<button type="button" class="btn btn-sm btn-quitar-articulo" style="background:#fbeaee;border:1px solid #e8c5cc;color:#7b1e2f;" title="Quitar artículo"><i class="bi bi-x-lg"></i></button></div>'
            + '<div class="row g-2"><div class="col-md-5"><label class="form-label">Ubicación exacta *</label>'
            + '<input type="text" class="form-control campo-ubicacion" maxlength="255" required placeholder="Ej. cubículo 3, lavabo izquierdo" name="grupos[' + claveG + '][articulos][' + claveA + '][ubicacion]" value="' + esc(a.ubicacion) + '"></div>'
            + '<div class="col-md-7"><label class="form-label">Descripción detallada *</label>'
            + '<textarea class="form-control campo-descripcion" rows="2" maxlength="1000" required name="grupos[' + claveG + '][articulos][' + claveA + '][descripcion]">' + esc(a.descripcion) + '</textarea></div></div></div>';
    }

    function avisoDuplicado(claveG, tipo, d) {
        var lista = cfg.activos[tipo.idTipoReporte] || [];
        if (!lista.length) return '';
        var html = '<div class="admin-alert admin-alert-warning mt-3 especial-duplicado"><i class="bi bi-exclamation-triangle-fill"></i><div class="w-100">'
            + '<strong>Ya existe un reporte activo de este tipo en este sanitario.</strong>'
            + '<div class="table-responsive mt-2"><table class="table table-sm mb-2"><thead><tr><th>Folio</th><th>Tipo de daño</th><th>Ubicación</th><th>Descripción</th><th>Fecha</th><th>Estado</th></tr></thead><tbody>';
        lista.forEach(function (r) {
            html += '<tr><td>#' + r.id_reporte + '</td><td>' + esc(r.tipo) + '</td><td>' + esc((r.ubicaciones || []).join('; ') || '—')
                + '</td><td>' + esc(r.descripcion) + '</td><td>' + esc(r.fecha) + '</td><td>' + esc(r.estado) + '</td></tr>';
        });
        html += '</tbody></table></div><div class="mb-2">¿Qué corresponde a lo que encontraste? *</div>';
        Object.keys(cfg.decisiones).forEach(function (k, i) {
            html += '<label class="verif-opcion me-2 mb-2"><input type="radio" class="campo-decision" name="grupos[' + claveG + '][decision]" value="' + k + '"'
                + (d.decision === k ? ' checked' : '') + '><span>' + String.fromCharCode(65 + i) + '. ' + esc(cfg.decisiones[k]) + '</span></label>';
        });
        html += '<div class="mt-2 bloque-existente"><label class="form-label">Reporte existente</label><select class="form-select campo-existente" name="grupos[' + claveG + '][id_reporte_existente]">';
        lista.forEach(function (r) {
            html += '<option value="' + r.id_reporte + '"' + (String(d.id_reporte_existente) === String(r.id_reporte) ? ' selected' : '') + '>#' + r.id_reporte + ' · ' + esc(r.estado) + ' · ' + esc(r.fecha) + '</option>';
        });
        html += '</select></div><div class="mt-2 bloque-justificacion" style="display:none;"><label class="form-label">¿Por qué es un problema diferente? *</label>'
            + '<textarea class="form-control campo-justificacion" rows="2" maxlength="1000" name="grupos[' + claveG + '][justificacion]">' + esc(d.justificacion) + '</textarea></div>'
            + '<div class="form-text">«Mismo daño» agrega una observación sin aumentar artículos; «otro artículo» lo incorpora al reporte existente; «problema diferente» crea un reporte nuevo.</div>'
            + '</div></div>';
        return html;
    }

    function crearGrupo(idTipo, d) {
        var tipo = cfg.tipos[idTipo];
        if (!tipo || document.querySelector('[data-grupo="g' + idTipo + '"]')) return;
        d = d || {};
        var claveG = 'g' + idTipo;
        var div = document.createElement('div');
        div.className = 'admin-card mt-3 especial-grupo';
        div.setAttribute('data-grupo', claveG);
        div.setAttribute('data-tipo', idTipo);
        div.innerHTML = '<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2"><div>'
            + '<h2 class="h6 fw-bold mb-0"><i class="bi bi-tools me-1"></i>' + esc(tipo.nombre) + '</h2>'
            + (tipo.descripcion ? '<p class="admin-muted-count mb-0">' + esc(tipo.descripcion) + '</p>' : '')
            + (!tipo.configurado ? '<p class="text-danger small mb-0">Este tipo no tiene un tipo de reporte activo; el administrador debe configurarlo.</p>' : '')
            + '</div><span class="admin-badge admin-badge-info"><span class="cuenta-articulos">0</span> artículo(s)</span></div>'
            + '<input type="hidden" name="grupos[' + claveG + '][id_tipo_dano]" value="' + idTipo + '">'
            + '<div class="row g-2 mb-2"><div class="col-md-6"><label class="form-label">Impacto sobre el funcionamiento *</label>'
            + '<select class="form-select" required name="grupos[' + claveG + '][afecta_uso]"><option value="">Selecciona</option>' + opciones(cfg.afecta, d.afecta_uso) + '</select></div>'
            + '<div class="col-md-6"><label class="form-label">Antigüedad o frecuencia observada *</label>'
            + '<select class="form-select" required name="grupos[' + claveG + '][antiguedad]"><option value="">Selecciona</option>' + opciones(cfg.antiguedad, d.antiguedad) + '</select></div></div>'
            + '<div class="mb-1 fw-semibold">Artículos afectados</div><div class="lista-articulos"></div>'
            + '<button type="button" class="btn-secondary-admin btn-agregar-articulo"><i class="bi bi-plus-lg me-1"></i>Agregar otro artículo afectado</button>'
            + avisoDuplicado(claveG, tipo, d);
        cont.appendChild(div);
        var articulos = (d.articulos && d.articulos.length) ? d.articulos : [{}];
        articulos.forEach(function (a) { agregarArticulo(div, a); });
        actualizarDecision(div);
    }

    function agregarArticulo(grupo, a) {
        var lista = grupo.querySelector('.lista-articulos');
        if (lista.children.length >= cfg.maxArticulos) {
            alert('Máximo ' + cfg.maxArticulos + ' artículos por tipo de daño.');
            return;
        }
        contadorArticulos++;
        var claveA = (a && a.clave && /^[a-z0-9]{1,16}$/.test(a.clave))
            ? a.clave
            : 'n' + contadorArticulos + Math.random().toString(36).slice(2, 6).replace(/[^a-z0-9]/g, '');
        lista.insertAdjacentHTML('beforeend', articuloHtml(grupo.getAttribute('data-grupo'), claveA, a || {}));
        refrescar();
    }

    function actualizarDecision(grupo) {
        var marcada = grupo.querySelector('.campo-decision:checked');
        var just = grupo.querySelector('.bloque-justificacion');
        var exist = grupo.querySelector('.bloque-existente');
        if (just) just.style.display = marcada && marcada.value === 'diferente' ? 'block' : 'none';
        if (exist) exist.style.display = marcada && marcada.value === 'diferente' ? 'none' : 'block';
        refrescar();
    }

    function refrescar() {
        var grupos = cont.querySelectorAll('.especial-grupo');
        var totalArt = 0, nuevos = 0, actualizados = 0;
        grupos.forEach(function (g) {
            var arts = g.querySelectorAll('.especial-articulo');
            arts.forEach(function (a, i) { a.querySelector('.num-articulo').textContent = i + 1; });
            g.querySelector('.cuenta-articulos').textContent = arts.length;
            var dec = g.querySelector('.campo-decision:checked');
            if (dec && dec.value === 'mismo') {
                actualizados++;
            } else if (dec && dec.value === 'otro_articulo') {
                actualizados++;
                totalArt += arts.length;
            } else {
                nuevos++;
                totalArt += arts.length;
            }
        });
        document.getElementById('resumen-tipos').textContent = grupos.length;
        document.getElementById('resumen-articulos').textContent = totalArt;
        document.getElementById('resumen-reportes').textContent = nuevos;
        document.getElementById('resumen-actualizados').textContent = actualizados;
        refrescarDestinosFotos();
    }

    function destinos() {
        var lista = [];
        cont.querySelectorAll('.especial-grupo').forEach(function (g) {
            var tipo = cfg.tipos[g.getAttribute('data-tipo')];
            var claveG = g.getAttribute('data-grupo');
            lista.push({ valor: claveG + '|', texto: tipo.nombre + ' (general)' });
            g.querySelectorAll('.especial-articulo').forEach(function (a, i) {
                var ub = a.querySelector('.campo-ubicacion').value.trim();
                lista.push({ valor: claveG + '|' + a.getAttribute('data-articulo'), texto: tipo.nombre + ' · artículo ' + (i + 1) + (ub ? ' (' + ub + ')' : '') });
            });
        });
        return lista;
    }

    function refrescarDestinosFotos() {
        var lista = destinos();
        listaFotos.querySelectorAll('select.foto-destino').forEach(function (sel) {
            var actual = sel.value;
            sel.innerHTML = '<option value="">Selecciona a qué daño corresponde</option>' + lista.map(function (d) {
                return '<option value="' + esc(d.valor) + '"' + (d.valor === actual ? ' selected' : '') + '>' + esc(d.texto) + '</option>';
            }).join('');
        });
    }

    function totalFotosBytes() {
        var total = 0;
        listaFotos.querySelectorAll('input[type=file]').forEach(function (i) { if (i.files[0]) total += i.files[0].size; });
        return total;
    }

    selector.addEventListener('change', function () {
        Array.prototype.forEach.call(this.files, function (file) {
            if (listaFotos.children.length >= cfg.maxFotos) { alert('Máximo ' + cfg.maxFotos + ' fotografías.'); return; }
            if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) === -1) { alert('«' + file.name + '» no es JPG, PNG o WEBP.'); return; }
            if (file.size > cfg.maxBytes) { alert('«' + file.name + '» supera 5 MB.'); return; }
            if (totalFotosBytes() + file.size > cfg.maxTotal) { alert('Se superaría el tamaño total permitido.'); return; }
            contadorFotos++;
            var clave = 'f' + contadorFotos;
            var col = document.createElement('div');
            col.className = 'col-12 col-md-6 col-lg-4';
            col.innerHTML = '<div class="border rounded p-2 h-100"><img class="w-100 mb-2" style="max-height:180px;object-fit:contain;background:#faf5ee;border-radius:6px;" alt="Vista previa">'
                + '<div class="small text-muted text-truncate mb-1">' + esc(file.name) + '</div>'
                + '<select class="form-select form-select-sm foto-destino mb-2" name="fotos_destino[' + clave + ']" required></select>'
                + '<input type="file" name="fotos[' + clave + ']" style="display:none;">'
                + '<button type="button" class="btn btn-sm w-100 btn-quitar-foto" style="background:#fbeaee;color:#7b1e2f;border:1px solid #e8c5cc;"><i class="bi bi-x-lg me-1"></i>Quitar foto</button></div>';
            var dt = new DataTransfer();
            dt.items.add(file);
            col.querySelector('input[type=file]').files = dt.files;
            col.querySelector('img').src = URL.createObjectURL(file);
            listaFotos.appendChild(col);
        });
        this.value = '';
        refrescarDestinosFotos();
    });

    listaFotos.addEventListener('click', function (e) {
        var b = e.target.closest('.btn-quitar-foto');
        if (!b) return;
        var col = b.closest('.col-12');
        var img = col.querySelector('img');
        if (img && img.src) URL.revokeObjectURL(img.src);
        col.remove();
    });

    document.querySelectorAll('.especial-tipo-check').forEach(function (chk) {
        chk.addEventListener('change', function () {
            var g = document.querySelector('[data-grupo="g' + chk.value + '"]');
            if (chk.checked) {
                crearGrupo(chk.value, null);
            } else if (g) {
                if (!confirm('¿Quitar este tipo de daño y sus artículos?')) { chk.checked = true; return; }
                g.remove();
                refrescar();
            }
        });
    });

    cont.addEventListener('click', function (e) {
        var g = e.target.closest('.especial-grupo');
        if (!g) return;
        if (e.target.closest('.btn-agregar-articulo')) {
            agregarArticulo(g, {});
        } else if (e.target.closest('.btn-quitar-articulo')) {
            if (g.querySelectorAll('.especial-articulo').length <= 1) { alert('Cada tipo de daño necesita al menos un artículo afectado.'); return; }
            e.target.closest('.especial-articulo').remove();
            refrescar();
        }
    });
    cont.addEventListener('change', function (e) {
        if (e.target.classList.contains('campo-decision')) actualizarDecision(e.target.closest('.especial-grupo'));
    });
    cont.addEventListener('input', function (e) {
        if (e.target.classList.contains('campo-ubicacion')) refrescarDestinosFotos();
    });

    form.addEventListener('submit', function (e) {
        var errores = [];
        var grupos = cont.querySelectorAll('.especial-grupo');
        if (!grupos.length) errores.push('Selecciona al menos un tipo de daño.');
        grupos.forEach(function (g) {
            var nombre = cfg.tipos[g.getAttribute('data-tipo')].nombre;
            g.querySelectorAll('select[required], input[required], textarea[required]').forEach(function (c) {
                if (!c.value.trim()) { c.classList.add('is-invalid'); errores.push(nombre + ': completa los campos obligatorios.'); }
                else c.classList.remove('is-invalid');
            });
            if (g.querySelector('.especial-duplicado')) {
                var dec = g.querySelector('.campo-decision:checked');
                if (!dec) errores.push(nombre + ': indica si es el mismo daño, otro artículo o un problema diferente.');
                else if (dec.value === 'diferente' && g.querySelector('.campo-justificacion').value.trim().length < 10) errores.push(nombre + ': escribe la justificación (mínimo 10 caracteres).');
            }
        });
        listaFotos.querySelectorAll('select.foto-destino').forEach(function (s) {
            if (!s.value) { s.classList.add('is-invalid'); errores.push('Asocia cada fotografía a un daño o artículo.'); }
        });
        if (errores.length) {
            e.preventDefault();
            alert(errores.filter(function (v, i, a) { return a.indexOf(v) === i; }).join('\\n'));
            return;
        }
        var btn = document.getElementById('btn-guardar-especial');
        btn.disabled = true;
        btn.textContent = 'Guardando...';
    });

    (cfg.datos || []).forEach(function (d) {
        var chk = document.querySelector('.especial-tipo-check[value="' + d.id_tipo_dano + '"]');
        if (chk) { chk.checked = true; crearGrupo(String(d.id_tipo_dano), d); }
    });
    refrescar();
})();
JS
);
