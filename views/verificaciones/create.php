<?php

use yii\helpers\Html;
use app\models\TiposDano;

/** @var yii\web\View $this */
/** @var app\models\RondasProgramadas $ronda */
/** @var array $agrupadas */
/** @var array $checklist */
/** @var string $observaciones */
/** @var array $errores */

$this->title = 'Verificar sanitario';
$this->params['breadcrumbs'][] = ['label' => 'Rondas del día', 'url' => ['/rondas-programadas/index']];
$this->params['breadcrumbs'][] = $this->title;

$sanitario = $ronda->sanitario;
$edificio = $sanitario ? $sanitario->edificio : null;
$turno = $ronda->horarioSs;

$errores = $errores ?? [];
$checklist = $checklist ?? [];
$observaciones = $observaciones ?? '';

$mapaTabs = [
    'limpieza' => 'tab-limpieza',
    'abastecimiento' => 'tab-abastecimiento',
    'mantenimiento' => 'tab-mantenimiento',
];

// buscar el id de la pregunta "¿Existe otro daño?"
$idPreguntaOtroDano = 0;
$valorSiOtroDano = null;
if (!empty($agrupadas['mantenimiento'])) {
    foreach ($agrupadas['mantenimiento'] as $p) {
        if (mb_stripos($p->pregunta, 'otro daño') !== false) {
            $idPreguntaOtroDano = (int) $p->id_pregunta;
            $opciones = $p->getOptions();
            foreach ($opciones as $valor => $texto) {
                if (mb_strtolower(trim($texto)) === 'sí' || mb_strtolower(trim($texto)) === 'si') {
                    $valorSiOtroDano = (string) $valor;
                    break;
                }
            }
            break;
        }
    }
}

$tiposDano = [];
if ($idPreguntaOtroDano > 0) {
    $tiposDano = TiposDano::find()
        ->where(['estado' => 1])
        ->orderBy(['nombre' => SORT_ASC])
        ->all();
}

$antiguedades = [
    'primera_vez' => 'Es la primera vez que lo noto hoy',
    'varios_dias' => 'Lleva varios días sin atenderse',
    'recurrente' => 'Ocurre de forma recurrente',
];
$opcionesAfectaUso = [
    'no_determinado' => 'No se pudo determinar',
    'si' => 'Sí, afecta el uso',
    'no' => 'No afecta el uso',
];
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Ronda en curso</span>
            <h1 class="admin-page-title">Verificar sanitario</h1>
            <p class="admin-page-subtitle">
                <?= Html::encode($turno ? $turno->nombre_turno : '') ?>
                <?php if ($turno): ?>
                    · <?= Html::encode($turno->dia_semana) ?>
                    · <?= Html::encode(substr($turno->hora_inicio, 0, 5)) ?>-<?= Html::encode(substr($turno->hora_fin, 0, 5)) ?>
                <?php endif; ?>
            </p>
        </div>
    </header>

    <?php if (!empty($errores)): ?>
        <div class="verif-errores-banner" id="verif-errores-banner">
            <div class="verif-errores-titulo">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <strong>Faltan datos por completar</strong>
            </div>
            <ul class="verif-errores-lista">
                <?php foreach ($errores as $err): ?>
                    <li><?= Html::encode($err['mensaje']) ?></li>
                <?php endforeach; ?>
            </ul>
            <div class="verif-errores-hint">Corrige los campos marcados en rojo.</div>
        </div>
    <?php endif; ?>

    <div class="verif-preview">
        <div class="verif-preview-item">
            <span class="verif-preview-label">Edificio</span>
            <strong><?= Html::encode($edificio ? $edificio->nombre : '—') ?></strong>
        </div>
        <div class="verif-preview-item">
            <span class="verif-preview-label">Sanitario</span>
            <strong><?= Html::encode($sanitario ? $sanitario->nombre : '—') ?></strong>
        </div>
        <div class="verif-preview-item">
            <span class="verif-preview-label">Tipo</span>
            <strong><?= Html::encode($sanitario && $sanitario->tipo ? $sanitario->tipo : '—') ?></strong>
        </div>
        <div class="verif-preview-item">
            <span class="verif-preview-label">Fecha</span>
            <strong><?= Html::encode(Yii::$app->formatter->asDate($ronda->fecha_programada, 'php:d/m/Y')) ?></strong>
        </div>
    </div>

    <?= Html::beginForm(['store'], 'post', [
        'id' => 'verificacion-form',
        'enctype' => 'multipart/form-data',
    ]) ?>
    <input type="hidden" name="id_ronda" value="<?= (int) $ronda->id_ronda ?>">
    <input type="hidden" name="<?= Yii::$app->request->csrfParam ?>" value="<?= Yii::$app->request->csrfToken ?>">

    <ul class="nav nav-tabs verif-tabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="tabbtn-limpieza" data-bs-toggle="tab" data-bs-target="#tab-limpieza" type="button" role="tab">
                A. Limpieza y condiciones
                <span class="tab-error-badge" id="badge-limpieza" style="display:none;"></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tabbtn-abastecimiento" data-bs-toggle="tab" data-bs-target="#tab-abastecimiento" type="button" role="tab">
                B. Abastecimiento
                <span class="tab-error-badge" id="badge-abastecimiento" style="display:none;"></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tabbtn-mantenimiento" data-bs-toggle="tab" data-bs-target="#tab-mantenimiento" type="button" role="tab">
                C. Funcionamiento y mantenimiento
                <span class="tab-error-badge" id="badge-mantenimiento" style="display:none;"></span>
            </button>
        </li>
    </ul>

    <div class="tab-content verif-tab-content">
        <?php foreach (['limpieza', 'abastecimiento', 'mantenimiento'] as $indice => $grupo): ?>
            <div class="tab-pane fade <?= $indice === 0 ? 'show active' : '' ?>"
                 id="tab-<?= Html::encode($grupo) ?>"
                 role="tabpanel"
                 data-grupo="<?= Html::encode($grupo) ?>">
                <?php if (empty($agrupadas[$grupo])): ?>
                    <p class="admin-muted-count">Sin preguntas en esta sección.</p>
                <?php else: ?>
                    <?php foreach ($agrupadas[$grupo] as $p): ?>
                        <?php $valorActual = $checklist[$p->id_pregunta] ?? null; ?>
                        <fieldset class="verif-pregunta"
                                  data-pregunta-id="<?= (int) $p->id_pregunta ?>"
                                  data-grupo="<?= Html::encode($grupo) ?>">
                            <legend class="verif-pregunta-titulo">
                                <?= Html::encode($p->pregunta) ?>
                                <?php if ((int) $p->obligatoria === 1): ?>
                                    <span class="verif-required">*</span>
                                <?php endif; ?>
                            </legend>
                            <div class="verif-opciones">
                                <?php foreach ($p->getOptions() as $valor => $etiqueta): ?>
                                    <label class="verif-opcion">
                                        <input type="radio"
                                               name="checklist[<?= (int) $p->id_pregunta ?>]"
                                               value="<?= Html::encode((string) $valor) ?>"
                                               <?= (string) $valorActual === (string) $valor ? 'checked' : '' ?>
                                               <?= (int) $p->obligatoria === 1 ? 'data-required="1"' : '' ?>>
                                        <span><?= Html::encode($etiqueta) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="verif-pregunta-error" style="display:none;">
                                <i class="bi bi-exclamation-circle-fill"></i>
                                <span>Selecciona una opción.</span>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- ============ formulario de daños inmobiliarios ============ -->
    <?php if ($idPreguntaOtroDano > 0 && $valorSiOtroDano !== null && !empty($tiposDano)): ?>
        <div class="admin-card mt-3" id="danos-inmobiliario-block" style="display:none;border:2px solid #f0e0b8;background:#fdf8ec;">
            <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
                <div>
                    <h2 class="h6 fw-bold mb-1">
                        <i class="bi bi-tools me-1"></i>Reporte de daños a mobiliario o inmobiliario
                    </h2>
                    <p class="admin-muted-count mb-0">
                        Estos daños los atiende <strong>Recursos Materiales</strong>, no la intendencia.
                        Agrega cada daño que encontraste con su propia descripción y foto si es posible.
                    </p>
                </div>
                <button type="button" id="btn-add-dano" class="btn-secondary-admin">
                    <i class="bi bi-plus-lg me-1"></i>Agregar daño
                </button>
            </div>

            <div id="danos-container" class="danos-container">
                <!-- se llena con JS -->
            </div>

            <input type="hidden" name="danos_json" id="danos_json" value="[]">

            <div id="danos-vacio" class="admin-muted-count text-center py-3">
                <i class="bi bi-info-circle me-1"></i>
                Presiona "Agregar daño" para registrar el primero.
            </div>
        </div>
    <?php endif; ?>

    <div class="admin-card mt-3">
        <h2 class="h6 fw-bold mb-2">Observaciones adicionales (opcional)</h2>
        <textarea name="observaciones" class="form-control" rows="3"
                  placeholder="Describe cualquier detalle relevante"><?= Html::encode($observaciones) ?></textarea>
    </div>

    <div class="admin-card mt-3">
        <h2 class="h6 fw-bold mb-2">Evidencia fotográfica general (opcional)</h2>
        <p class="admin-muted-count mb-3">
            Esta foto se vincula a los reportes de limpieza/abastecimiento. Los daños inmobiliarios tienen su propia foto.
        </p>

        <label for="evidencia" class="btn-evidencia-upload">
            <i class="bi bi-upload"></i>
            <span id="evidencia-label">Seleccionar imagen o tomar foto</span>
            <input type="file"
                   name="evidencia"
                   id="evidencia"
                   accept="image/jpeg,image/png,image/webp"
                   capture="environment"
                   style="display:none;">
        </label>

        <div class="form-text mt-2">
            Formatos: JPG, PNG o WEBP · Tamaño máximo: 5 MB
        </div>

        <div id="evidencia-preview-wrap" style="display:none;margin-top:14px;">
            <img id="evidencia-preview-img"
                 alt="Vista previa"
                 style="max-width:100%;max-height:320px;border-radius:8px;border:1px solid #e6dcd6;">
            <button type="button" id="evidencia-remove"
                    class="btn btn-sm mt-2"
                    style="background:#fbeaee;color:#7b1e2f;border:1px solid #e8c5cc;">
                <i class="bi bi-x-lg me-1"></i>Quitar foto
            </button>
        </div>
    </div>

    <div class="admin-card mt-3" id="pin-card">
        <h2 class="h6 fw-bold mb-2">PIN personal</h2>
        <p class="admin-muted-count mb-2">
            Ingresa tu PIN de alumno para que la verificación quede registrada a tu nombre.
        </p>
        <input type="text"
               name="pin"
               id="verif-pin"
               class="form-control verif-pin-input"
               inputmode="numeric"
               pattern="[0-9]{4,10}"
               maxlength="10"
               placeholder="••••••"
               autocomplete="off">
        <div class="verif-pin-error" id="verif-pin-error" style="display:none;">
            <i class="bi bi-exclamation-circle-fill"></i>
            <span>Debes ingresar tu PIN de 6 dígitos.</span>
        </div>
    </div>

    <div class="admin-form-actions mt-3">
        <?= Html::a('Cancelar', ['/rondas-programadas/index'], ['class' => 'btn-cancel-admin']) ?>
        <button type="submit" class="btn-primary-admin" id="btn-guardar-verif">
            Guardar verificación
        </button>
    </div>

    <?= Html::endForm() ?>
</section>

<!-- ============ template de daño (oculto) ============ -->
<?php if ($idPreguntaOtroDano > 0 && !empty($tiposDano)): ?>
<template id="dano-template">
    <div class="dano-item" style="background:#fff;border:1px solid #e6dcd6;border-radius:10px;padding:16px;margin-bottom:12px;">
        <div class="dano-item-header" style="display:flex;align-items:center;gap:10px;margin-bottom:12px;padding-bottom:10px;border-bottom:1px solid #f0e8e2;">
            <span class="dano-item-num" style="display:inline-flex;width:26px;height:26px;border-radius:50%;background:#7b1e2f;color:#fff;align-items:center;justify-content:center;font-size:.75rem;font-weight:700;flex-shrink:0;">1</span>
            <strong class="dano-item-titulo" style="flex:1;color:#2c1e22;">Daño</strong>
            <button type="button" class="btn-remove-dano" style="width:30px;height:30px;border-radius:6px;background:#fbeaee;border:1px solid #e8c5cc;color:#7b1e2f;cursor:pointer;" title="Quitar este daño">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Tipo de daño *</label>
                <select class="form-select dano-tipo" required>
                    <option value="">Selecciona el tipo</option>
                    <?php foreach ($tiposDano as $td): ?>
                        <option value="<?= (int) $td->id_tipo_dano ?>">
                            <?= Html::encode($td->nombre) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label">Ubicación específica *</label>
                <input type="text" class="form-control dano-ubicacion"
                       placeholder="Ej. cubículo 2, lavabo izquierdo" maxlength="255" required>
            </div>

            <div class="col-12">
                <label class="form-label">Descripción del problema *</label>
                <textarea class="form-control dano-descripcion" rows="2"
                          maxlength="500" placeholder="Describe el daño" required></textarea>
            </div>

            <div class="col-md-6">
                <label class="form-label">¿Afecta el uso del sanitario o equipo?</label>
                <select class="form-select dano-afecta">
                    <?php foreach ($opcionesAfectaUso as $k => $v): ?>
                        <option value="<?= Html::encode($k) ?>"><?= Html::encode($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label">Antigüedad o frecuencia</label>
                <select class="form-select dano-antiguedad">
                    <?php foreach ($antiguedades as $k => $v): ?>
                        <option value="<?= Html::encode($k) ?>"><?= Html::encode($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12">
                <label class="form-label">Fotografía (opcional)</label>
                <input type="file" class="form-control dano-foto"
                       accept="image/jpeg,image/png,image/webp">
            </div>
        </div>
    </div>
</template>
<?php endif; ?>

<?php
$erroresJson = json_encode($errores, JSON_UNESCAPED_UNICODE);
$mapaTabsJson = json_encode($mapaTabs, JSON_UNESCAPED_UNICODE);
$idPreguntaOtroDanoJson = json_encode($idPreguntaOtroDano);
$valorSiOtroDanoJson = json_encode($valorSiOtroDano);
$this->registerJs(<<<JS
(function () {
    var form = document.getElementById('verificacion-form');
    var pinInput = document.getElementById('verif-pin');
    var pinError = document.getElementById('verif-pin-error');
    var pinCard = document.getElementById('pin-card');
    var btnGuardar = document.getElementById('btn-guardar-verif');
    var mapaTabs = {$mapaTabsJson};
    var erroresServidor = {$erroresJson};
    var idPreguntaOtroDano = {$idPreguntaOtroDanoJson};
    var valorSiOtroDano = {$valorSiOtroDanoJson};

    // ===== utilidades =====
    function activarTab(grupo) {
        var id = mapaTabs[grupo];
        if (!id) return;
        var btn = document.querySelector('button[data-bs-target="#' + id + '"]');
        if (!btn) return;
        var tab = new bootstrap.Tab(btn);
        tab.show();
    }

    function scrollYFoco(el) {
        if (!el) return;
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var focusable = el.querySelector('input:not([type=hidden]), textarea, select');
        if (focusable) {
            setTimeout(function () { focusable.focus({ preventScroll: true }); }, 350);
        }
    }

    function marcarPreguntaInvalida(fieldset) {
        fieldset.classList.add('verif-pregunta-invalida');
        var err = fieldset.querySelector('.verif-pregunta-error');
        if (err) err.style.display = 'flex';
    }

    function limpiarPreguntaInvalida(fieldset) {
        fieldset.classList.remove('verif-pregunta-invalida');
        var err = fieldset.querySelector('.verif-pregunta-error');
        if (err) err.style.display = 'none';
    }

    function marcarPinInvalido(mensaje) {
        pinInput.classList.add('is-invalid');
        pinCard.classList.add('verif-pin-card-invalida');
        pinError.querySelector('span').textContent = mensaje || 'Debes ingresar tu PIN.';
        pinError.style.display = 'flex';
    }

    function limpiarPinInvalido() {
        pinInput.classList.remove('is-invalid');
        pinCard.classList.remove('verif-pin-card-invalida');
        pinError.style.display = 'none';
    }

    function actualizarBadges() {
        var grupos = ['limpieza', 'abastecimiento', 'mantenimiento'];
        grupos.forEach(function (grupo) {
            var tab = document.getElementById('tab-' + grupo);
            if (!tab) return;
            var faltantes = tab.querySelectorAll('.verif-pregunta-invalida').length;
            var badge = document.getElementById('badge-' + grupo);
            if (!badge) return;
            if (faltantes > 0) {
                badge.textContent = faltantes;
                badge.style.display = 'inline-flex';
            } else {
                badge.style.display = 'none';
            }
        });
    }

    // ===== daños inmobiliarios =====
    var danosBlock = document.getElementById('danos-inmobiliario-block');
    var danosContainer = document.getElementById('danos-container');
    var btnAddDano = document.getElementById('btn-add-dano');
    var template = document.getElementById('dano-template');
    var danosJsonInput = document.getElementById('danos_json');
    var danosVacio = document.getElementById('danos-vacio');

    function renumerarDanos() {
        if (!danosContainer) return;
        danosContainer.querySelectorAll('.dano-item').forEach(function (item, i) {
            item.querySelector('.dano-item-num').textContent = i + 1;
        });
        if (danosVacio) {
            danosVacio.style.display = danosContainer.children.length === 0 ? 'block' : 'none';
        }
    }

    function crearDano() {
        if (!template || !danosContainer) return;
        var clon = template.content.cloneNode(true);
        danosContainer.appendChild(clon);
        renumerarDanos();
    }

    if (btnAddDano) {
        btnAddDano.addEventListener('click', function () { crearDano(); });
    }

    if (danosContainer) {
        danosContainer.addEventListener('click', function (e) {
            var btn = e.target.closest('.btn-remove-dano');
            if (!btn) return;
            btn.closest('.dano-item').remove();
            renumerarDanos();
        });
    }

    // mostrar/ocultar el bloque de daños según la respuesta a "¿otro daño?"
    if (idPreguntaOtroDano > 0 && valorSiOtroDano !== null && danosBlock) {
        document.querySelectorAll('input[name="checklist[' + idPreguntaOtroDano + ']"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                if (radio.checked && radio.value === valorSiOtroDano) {
                    danosBlock.style.display = 'block';
                    if (danosContainer && danosContainer.children.length === 0) {
                        crearDano();
                    }
                } else if (radio.checked) {
                    danosBlock.style.display = 'none';
                    if (danosContainer) danosContainer.innerHTML = '';
                    renumerarDanos();
                }
            });
        });

        // si al cargar ya estaba marcado "Sí", mostrar el bloque
        var radioMarcado = document.querySelector('input[name="checklist[' + idPreguntaOtroDano + ']"]:checked');
        if (radioMarcado && radioMarcado.value === valorSiOtroDano) {
            danosBlock.style.display = 'block';
        }
    }

    // ===== validación al enviar =====
    form.addEventListener('submit', function (e) {
        var primerError = null;
        var tabConError = null;
        var totalErrores = 0;

        var fieldsets = form.querySelectorAll('.verif-pregunta');
        fieldsets.forEach(function (fs) {
            var radios = fs.querySelectorAll('input[type="radio"]');
            if (radios.length === 0) return;
            var requiere = radios[0].getAttribute('data-required') === '1';
            if (!requiere) return;

            var seleccionado = fs.querySelector('input[type="radio"]:checked');
            if (!seleccionado) {
                marcarPreguntaInvalida(fs);
                totalErrores++;
                if (!primerError) {
                    primerError = fs;
                    tabConError = fs.getAttribute('data-grupo');
                }
            } else {
                limpiarPreguntaInvalida(fs);
            }
        });

        // validar daños si el bloque está visible
        if (danosBlock && danosBlock.style.display !== 'none') {
            var danoConError = false;
            danosContainer.querySelectorAll('.dano-item').forEach(function (item) {
                var tipo = item.querySelector('.dano-tipo').value;
                var ubicacion = item.querySelector('.dano-ubicacion').value.trim();
                var descripcion = item.querySelector('.dano-descripcion').value.trim();
                if (!tipo || !ubicacion || !descripcion) {
                    danoConError = true;
                    item.style.borderColor = '#e85d75';
                } else {
                    item.style.borderColor = '#e6dcd6';
                }
            });
            if (danoConError) {
                totalErrores++;
                if (!primerError) {
                    primerError = danosBlock;
                }
            }

            // serializar daños
            var items = [];
            danosContainer.querySelectorAll('.dano-item').forEach(function (item, i) {
                var tipo = item.querySelector('.dano-tipo').value;
                var ubicacion = item.querySelector('.dano-ubicacion').value.trim();
                var descripcion = item.querySelector('.dano-descripcion').value.trim();
                var afecta = item.querySelector('.dano-afecta').value;
                var antiguedad = item.querySelector('.dano-antiguedad').value;

                if (tipo && ubicacion && descripcion) {
                    items.push({
                        id_tipo_dano: parseInt(tipo, 10),
                        ubicacion: ubicacion,
                        descripcion: descripcion,
                        afecta_uso: afecta,
                        antiguedad: antiguedad
                    });
                }

                // renombrar input de foto
                var foto = item.querySelector('.dano-foto');
                if (foto && foto.files.length > 0) {
                    foto.name = 'dano_foto_' + i;
                }
            });
            danosJsonInput.value = JSON.stringify(items);
        }

        // validar PIN
        var pinValor = (pinInput.value || '').trim();
        if (!/^[0-9]{4,10}\$/.test(pinValor)) {
            marcarPinInvalido(pinValor === '' ? 'Debes ingresar tu PIN.' : 'El PIN debe ser numérico (4 a 10 dígitos).');
            totalErrores++;
            if (!primerError) {
                primerError = pinCard;
            }
        } else {
            limpiarPinInvalido();
        }

        actualizarBadges();

        if (totalErrores === 0) {
            btnGuardar.disabled = true;
            btnGuardar.textContent = 'Guardando...';
            return;
        }

        e.preventDefault();

        if (tabConError) {
            activarTab(tabConError);
            setTimeout(function () {
                scrollYFoco(primerError);
            }, 200);
        } else {
            scrollYFoco(primerError);
        }
    });

    form.addEventListener('change', function (e) {
        if (e.target.type === 'radio') {
            var fs = e.target.closest('.verif-pregunta');
            if (fs) limpiarPreguntaInvalida(fs);
            actualizarBadges();
        }
    });

    pinInput.addEventListener('input', function () {
        if (/^[0-9]{4,10}\$/.test(pinInput.value.trim())) {
            limpiarPinInvalido();
        }
    });

    // auto-marcar errores del servidor
    if (erroresServidor && erroresServidor.length > 0) {
        var primero = null;
        var primerGrupo = null;

        erroresServidor.forEach(function (err) {
            if (err.tipo === 'pregunta' && err.id_pregunta) {
                var fs = form.querySelector('.verif-pregunta[data-pregunta-id="' + err.id_pregunta + '"]');
                if (fs) {
                    marcarPreguntaInvalida(fs);
                    if (!primero) {
                        primero = fs;
                        primerGrupo = fs.getAttribute('data-grupo');
                    }
                }
            } else if (err.tipo === 'pin') {
                marcarPinInvalido(err.mensaje);
                if (!primero) {
                    primero = pinCard;
                }
            }
        });

        actualizarBadges();

        if (primerGrupo) {
            activarTab(primerGrupo);
            setTimeout(function () { scrollYFoco(primero); }, 200);
        } else if (primero) {
            scrollYFoco(primero);
        }

        var banner = document.getElementById('verif-errores-banner');
        if (banner) {
            banner.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    // evidencia general
    var evidenciaInput = document.getElementById('evidencia');
    var evidenciaLabel = document.getElementById('evidencia-label');
    var evidenciaPreviewWrap = document.getElementById('evidencia-preview-wrap');
    var evidenciaPreviewImg = document.getElementById('evidencia-preview-img');
    var evidenciaRemove = document.getElementById('evidencia-remove');

    if (evidenciaInput) {
        evidenciaInput.addEventListener('change', function () {
            var file = this.files && this.files[0];
            if (!file) {
                evidenciaPreviewWrap.style.display = 'none';
                evidenciaLabel.textContent = 'Seleccionar imagen o tomar foto';
                return;
            }
            if (file.size > 5 * 1024 * 1024) {
                alert('La imagen excede 5 MB. Selecciona una más pequeña.');
                this.value = '';
                evidenciaPreviewWrap.style.display = 'none';
                evidenciaLabel.textContent = 'Seleccionar imagen o tomar foto';
                return;
            }
            evidenciaLabel.textContent = file.name;
            var reader = new FileReader();
            reader.onload = function (e) {
                evidenciaPreviewImg.src = e.target.result;
                evidenciaPreviewWrap.style.display = 'block';
            };
            reader.readAsDataURL(file);
        });

        evidenciaRemove.addEventListener('click', function () {
            evidenciaInput.value = '';
            evidenciaLabel.textContent = 'Seleccionar imagen o tomar foto';
            evidenciaPreviewWrap.style.display = 'none';
            evidenciaPreviewImg.src = '';
        });
    }
})();
JS
);