<?php

use yii\helpers\Html;
use app\models\Materiales;

/** @var yii\web\View $this */
/** @var app\models\Materiales[] $materiales */
/** @var array $opcionesPersonal */
/** @var array $obsFrecuentes */

$this->title = 'Registro de entrega de materiales';
$this->params['breadcrumbs'][] = ['label' => 'Historial', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;

$slug = function (string $texto): string {
    $texto = strtolower(trim($texto));
    $texto = strtr($texto, [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
        'ñ' => 'n', 'ü' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i',
        'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n',
    ]);
    $texto = preg_replace('/[^a-z0-9]+/', '-', $texto);
    return trim($texto, '-');
};

$formatear = function ($v) {
    return rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
};
?>

<section class="entrega-page">
    <header class="entrega-header">
        <div>
            <span class="admin-eyebrow">Almacén</span>
            <h1 class="admin-page-title">Registro de entrega de materiales</h1>
            <p class="admin-page-subtitle">
                Toca un material para seleccionarlo. Después indica la cantidad y quién lo recibe.
            </p>
        </div>
        <div class="admin-page-actions">
            <?= Html::a('Cancelar', ['index'], ['class' => 'btn-cancel-admin']) ?>
        </div>
    </header>

    <?php if (empty($materiales)): ?>
        <div class="admin-card">
            <div class="admin-empty-state">
                <i class="bi bi-box" aria-hidden="true"></i>
                <span>No hay materiales activos en el catálogo.</span>
                <?= Html::a('Ir a materiales', ['/materiales/index'], ['class' => 'btn-secondary-admin mt-3']) ?>
            </div>
        </div>
    <?php else: ?>

        <?= Html::beginForm(['store-salida'], 'post', ['id' => 'entrega-form']) ?>

        <!-- ============ paso 1: materiales ============ -->
        <div class="entrega-paso">
            <div class="entrega-paso-titulo">
                <span class="entrega-paso-num">1</span>
                <span>Selecciona los materiales</span>
            </div>

            <div class="materiales-grid">
                <?php foreach ($materiales as $m): ?>
                    <?php
                    $urlImg = null;

                    // 1. si hay imagen subida por el admin, usarla
                    if (!empty($m->imagen)) {
                        $urlImg = (bool) preg_match('#^https?://#i', $m->imagen)
                            ? $m->imagen
                            : Yii::getAlias('@web/' . $m->imagen);
                    } else {
                        // 2. si no, intentar el fallback por slug (imágenes fijas en web/images/materiales/)
                        $slugNombre = $slug($m->nombre);
                        $rutaImg = Yii::getAlias('@webroot/images/materiales/' . $slugNombre . '.png');
                        if (is_file($rutaImg)) {
                            $urlImg = Yii::getAlias('@web/images/materiales/' . $slugNombre . '.png');
                        }
                    }
                    $sinStock = (float) $m->stock_actual <= 0;
                    ?>
                    <label class="material-card<?= $sinStock ? ' material-card-agotado' : '' ?>"
                           data-id="<?= (int) $m->id_material ?>"
                           data-stock="<?= Html::encode((string) $m->stock_actual) ?>"
                           data-nombre="<?= Html::encode($m->nombre) ?>"
                           data-unidad="<?= Html::encode($m->unidad_medida ?: '') ?>">
                        <input type="checkbox"
                               class="material-check"
                               data-id="<?= (int) $m->id_material ?>"
                               <?= $sinStock ? 'disabled' : '' ?>>
                        <div class="material-img-wrap">
                            <?php if ($urlImg): ?>
                                <img src="<?= Html::encode($urlImg) ?>" alt="<?= Html::encode($m->nombre) ?>">
                            <?php else: ?>
                                <i class="bi bi-box-seam material-icon-fallback"></i>
                            <?php endif; ?>
                        </div>
                        <div class="material-nombre"><?= Html::encode($m->nombre) ?></div>
                        <div class="material-stock">
                            <?= Html::encode($formatear($m->stock_actual)) ?>
                            <?= Html::encode($m->unidad_medida ?: '') ?>
                        </div>
                        <?php if ($sinStock): ?>
                            <div class="material-badge-agotado">Sin stock</div>
                        <?php endif; ?>
                        <div class="material-checkmark">
                            <i class="bi bi-check-lg"></i>
                        </div>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- ============ paso 2: cantidades ============ -->
        <div class="entrega-paso" id="paso-cantidades" style="display:none;">
            <div class="entrega-paso-titulo">
                <span class="entrega-paso-num">2</span>
                <span>Indica las cantidades</span>
            </div>

            <div class="cantidades-grid" id="cantidades-container">
                <!-- se llena con JS al seleccionar materiales -->
            </div>
        </div>

        <!-- ============ paso 3: personal receptor ============ -->
        <div class="entrega-paso">
            <div class="entrega-paso-titulo">
                <span class="entrega-paso-num">3</span>
                <span>¿Quién recibe el material?</span>
            </div>

            <!-- ============ paso 3: personal receptor ============ -->
<div class="entrega-paso">
    <div class="entrega-paso-titulo">
        <span class="entrega-paso-num">3</span>
        <span>¿Quién recibe el material?</span>
    </div>

    <?php if (empty($opcionesPersonal)): ?>
        <div class="admin-alert admin-alert-warning">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <div>
                No hay usuarios con rol <strong>Personal Operativo</strong> activos.
                <?= Html::a('Registrar personal operativo', ['/usuarios/create'], ['class' => 'fw-semibold']) ?>
            </div>
        </div>
    <?php else: ?>
        <div class="personal-grid">
            <?php foreach ($opcionesPersonal as $p): ?>
                <label class="personal-card" data-id="<?= (int) $p['id'] ?>">
                    <input type="radio"
                           name="id_usuario_receptor"
                           value="<?= (int) $p['id'] ?>"
                           class="personal-radio">
                    <div class="personal-icon">
                        <i class="bi bi-person-fill"></i>
                    </div>
                    <div class="personal-nombre"><?= Html::encode($p['nombre']) ?></div>
                    <div class="admin-muted-count small"><?= Html::encode($p['correo'] ?? '') ?></div>
                    <div class="personal-checkmark">
                        <i class="bi bi-check-lg"></i>
                    </div>
                </label>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

        <!-- ============ paso 4: observaciones ============ -->
        <div class="entrega-paso">
            <div class="entrega-paso-titulo">
                <span class="entrega-paso-num">4</span>
                <span>Observaciones (opcional)</span>
            </div>

            <div class="obs-chips">
                <?php foreach ($obsFrecuentes as $clave => $etiqueta): ?>
                    <label class="obs-chip">
                        <input type="checkbox"
                               name="observaciones_rapidas[]"
                               value="<?= Html::encode($clave) ?>">
                        <span><?= Html::encode($etiqueta) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <textarea name="observaciones_texto"
                      class="form-control mt-3"
                      rows="3"
                      maxlength="500"
                      placeholder="Si necesitas agregar un detalle adicional, escríbelo aquí"></textarea>
        </div>

        <!-- ============ acciones ============ -->
        <div class="entrega-actions">
            <?= Html::a('Cancelar', ['index'], ['class' => 'btn-cancel-admin']) ?>
            <button type="button" class="btn-primary-admin btn-lg" id="btn-revisar">
                Revisar y guardar
            </button>
        </div>

        <?= Html::endForm() ?>
    <?php endif; ?>
</section>

<!-- ============ modal de confirmación ============ -->
<div class="entrega-modal" id="entrega-modal" style="display:none;">
    <div class="entrega-modal-backdrop"></div>
    <div class="entrega-modal-card">
        <h2 class="entrega-modal-title">Confirma la entrega</h2>
        <p class="entrega-modal-subtitle">
            Verifica los datos antes de guardar. Después ya no podrás editarlos.
        </p>

        <div class="entrega-modal-section">
            <strong>Materiales a entregar:</strong>
            <ul class="entrega-modal-list" id="modal-materiales"></ul>
        </div>

        <div class="entrega-modal-section">
            <strong>Recibe:</strong>
            <div id="modal-receptor" class="entrega-modal-receptor">—</div>
        </div>

        <div class="entrega-modal-section" id="modal-obs-wrap" style="display:none;">
            <strong>Observaciones:</strong>
            <div id="modal-obs" class="entrega-modal-obs"></div>
        </div>

        <div class="entrega-modal-actions">
            <button type="button" class="btn-cancel-admin" id="btn-modal-cancelar">
                Volver a editar
            </button>
            <button type="button" class="btn-primary-admin" id="btn-modal-confirmar">
                Confirmar y guardar
            </button>
        </div>
    </div>
</div>

<?php
$this->registerJs(<<<JS
(function () {
    var form = document.getElementById('entrega-form');
    if (!form) return;

    var cantidadesContainer = document.getElementById('cantidades-container');
    var pasoCantidades = document.getElementById('paso-cantidades');
    var modal = document.getElementById('entrega-modal');
    var btnRevisar = document.getElementById('btn-revisar');
    var btnModalCancelar = document.getElementById('btn-modal-cancelar');
    var btnModalConfirmar = document.getElementById('btn-modal-confirmar');

    // ===== lógica de cantidades por material =====

    function crearItemCantidad(card) {
        var id = card.dataset.id;
        var nombre = card.dataset.nombre;
        var unidad = card.dataset.unidad || 'pieza';
        var stock = parseFloat(card.dataset.stock) || 0;

        var div = document.createElement('div');
        div.className = 'cantidad-item';
        div.dataset.id = id;
        div.dataset.stock = stock;

        div.innerHTML =
            '<div class="cantidad-item-info">' +
                '<strong>' + nombre + '</strong>' +
                '<span class="cantidad-item-stock">Disponible: ' + stock + ' ' + unidad + '</span>' +
            '</div>' +
            '<div class="cantidad-controles">' +
                '<button type="button" class="btn-cantidad btn-menos" data-accion="menos">' +
                    '<i class="bi bi-dash-lg"></i>' +
                '</button>' +
                '<input type="number" ' +
                       'name="materiales[' + id + '][cantidad]" ' +
                       'class="cantidad-input" ' +
                       'value="1" min="1" max="' + Math.floor(stock) + '" ' +
                       'step="1" ' +
                       'inputmode="numeric">' +
                '<button type="button" class="btn-cantidad btn-mas" data-accion="mas">' +
                    '<i class="bi bi-plus-lg"></i>' +
                '</button>' +
                '<span class="cantidad-unidad">' + unidad + '</span>' +
            '</div>';

        return div;
    }

    // ===== selección de material =====

    document.querySelectorAll('.material-card').forEach(function (card) {
        var checkbox = card.querySelector('.material-check');
        if (checkbox.disabled) return;

        checkbox.addEventListener('change', function () {
            var id = card.dataset.id;

            if (checkbox.checked) {
                // agregar item de cantidad si no existe
                if (!cantidadesContainer.querySelector('[data-id="' + id + '"]')) {
                    cantidadesContainer.appendChild(crearItemCantidad(card));
                }
            } else {
                // quitar item de cantidad
                var item = cantidadesContainer.querySelector('[data-id="' + id + '"]');
                if (item) item.remove();
            }

            actualizarVisibilidadCantidades();
        });
    });

    function actualizarVisibilidadCantidades() {
        var total = cantidadesContainer.children.length;
        pasoCantidades.style.display = total > 0 ? 'block' : 'none';
    }

    // ===== botones + / − y edición directa del input =====

    cantidadesContainer.addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-cantidad');
        if (!btn) return;

        var item = btn.closest('.cantidad-item');
        var input = item.querySelector('.cantidad-input');
        var valor = parseInt(input.value, 10) || 1;
        var max = parseInt(input.max, 10) || 1;

        if (btn.dataset.accion === 'menos') {
            valor = Math.max(1, valor - 1);
        } else {
            valor = Math.min(max, valor + 1);
        }

        input.value = valor;
    });

    cantidadesContainer.addEventListener('input', function (e) {
        if (!e.target.classList.contains('cantidad-input')) return;
        var item = e.target.closest('.cantidad-item');
        var max = parseInt(e.target.max, 10) || 1;
        var valor = parseInt(e.target.value, 10) || 0;
        if (valor < 1) e.target.value = 1;
        if (valor > max) e.target.value = max;
    });

    // ===== selección de receptor (radio) =====

    document.querySelectorAll('.personal-card').forEach(function (card) {
        var radio = card.querySelector('.personal-radio');
        radio.addEventListener('change', function () {
            document.querySelectorAll('.personal-card').forEach(function (c) {
                c.classList.remove('personal-card-activa');
            });
            if (radio.checked) {
                card.classList.add('personal-card-activa');
            }
        });
    });

    // ===== chips de observaciones =====

    document.querySelectorAll('.obs-chip').forEach(function (chip) {
        var check = chip.querySelector('input[type="checkbox"]');
        check.addEventListener('change', function () {
            chip.classList.toggle('obs-chip-activa', check.checked);
        });
    });

    // ===== botón "Revisar y guardar" =====

    btnRevisar.addEventListener('click', function () {
        var errores = [];

        // validar materiales
        var items = cantidadesContainer.querySelectorAll('.cantidad-item');
        if (items.length === 0) {
            errores.push('Selecciona al menos un material.');
        }

        // validar cantidades
        items.forEach(function (item) {
            var input = item.querySelector('.cantidad-input');
            var cantidad = parseInt(input.value, 10) || 0;
            var max = parseInt(input.max, 10) || 1;
            if (cantidad < 1) {
                var nombre = item.querySelector('strong').textContent;
                errores.push('Indica una cantidad para: ' + nombre);
            }
            if (cantidad > max) {
                var nombre2 = item.querySelector('strong').textContent;
                errores.push('Cantidad mayor al stock disponible en: ' + nombre2);
            }
        });

        // validar receptor
        var receptorSeleccionado = form.querySelector('.personal-radio:checked');
        if (!receptorSeleccionado) {
            errores.push('Selecciona quién recibe el material.');
        }

        if (errores.length > 0) {
            alert(errores.join('\\n'));
            return;
        }

        // armar modal
        armarModal();
        modal.style.display = 'flex';
    });

    function armarModal() {
        var lista = document.getElementById('modal-materiales');
        lista.innerHTML = '';
        cantidadesContainer.querySelectorAll('.cantidad-item').forEach(function (item) {
            var nombre = item.querySelector('strong').textContent;
            var cantidad = item.querySelector('.cantidad-input').value;
            var unidad = item.querySelector('.cantidad-unidad').textContent;
            var li = document.createElement('li');
            li.textContent = cantidad + ' ' + unidad + ' — ' + nombre;
            lista.appendChild(li);
        });

        var receptor = form.querySelector('.personal-radio:checked');
        var nombreReceptor = '—';
        if (receptor) {
            var card = receptor.closest('.personal-card');
            nombreReceptor = card.querySelector('.personal-nombre').textContent;
        }
        document.getElementById('modal-receptor').textContent = nombreReceptor;

        // observaciones
        var obsSeleccionadas = [];
        form.querySelectorAll('.obs-chip input:checked').forEach(function (c) {
            obsSeleccionadas.push(c.parentElement.querySelector('span').textContent);
        });
        var obsTexto = form.querySelector('textarea[name="observaciones_texto"]').value.trim();
        if (obsTexto !== '') obsSeleccionadas.push(obsTexto);

        var modalObsWrap = document.getElementById('modal-obs-wrap');
        if (obsSeleccionadas.length > 0) {
            document.getElementById('modal-obs').textContent = obsSeleccionadas.join(' · ');
            modalObsWrap.style.display = 'block';
        } else {
            modalObsWrap.style.display = 'none';
        }
    }

    // ===== modal: cancelar y confirmar =====

    btnModalCancelar.addEventListener('click', function () {
        modal.style.display = 'none';
    });

    btnModalConfirmar.addEventListener('click', function () {
        modal.style.display = 'none';
        btnRevisar.disabled = true;
        btnRevisar.textContent = 'Guardando...';
        form.submit();
    });

    modal.querySelector('.entrega-modal-backdrop').addEventListener('click', function () {
        modal.style.display = 'none';
    });
})();
JS
);