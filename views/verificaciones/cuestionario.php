<?php

use yii\helpers\Html;
use yii\helpers\Json;

/** @var yii\web\View $this */
/** @var app\models\RondasProgramadas $ronda */
/** @var array $secciones */
/** @var app\models\PreguntasVerificacion|null $preguntaControl */
/** @var bool $configurable */
/** @var array|null $danosHeredado */
/** @var app\models\TiposDano[] $tiposDano */
/** @var array $checklist */
/** @var string $observaciones */
/** @var array $errores */
/** @var string $danosJson */
/** @var string $token */

$this->title = 'Verificar sanitario';
$this->params['breadcrumbs'][] = ['label' => 'Rondas del día', 'url' => ['/rondas-programadas/index']];
$this->params['breadcrumbs'][] = $this->title;

$sanitario = $ronda->sanitario;
$edificio = $sanitario ? $sanitario->edificio : null;
$turno = $ronda->horarioSs;

$mapaTabs = [];
foreach ($secciones as $s) {
    $mapaTabs[$s['clave']] = 'etapa-' . $s['clave'];
}
$mapaTabs['final'] = 'etapa-final';

$letraFinal = 'D';
if (!empty($secciones)) {
    $ultima = end($secciones);
    $letraFinal = chr(ord(strtoupper(substr((string) $ultima['letra'], 0, 1))) + 1);
}

$renderPregunta = static function ($p, string $grupo, array $checklist, int $numero, bool $esControl = false): string {
    $valorActual = $checklist[$p->id_pregunta] ?? null;
    $obligatoria = (int) $p->obligatoria === 1 || $esControl;
    $especiales = $p->getRespuestasEspeciales();
    $html = '<fieldset class="verif-pregunta" data-pregunta-id="' . (int) $p->id_pregunta . '" data-grupo="' . Html::encode($grupo) . '"'
        . ' data-numero="' . $numero . '"' . ($esControl ? ' id="pregunta-control"' : '') . '>';
    $html .= '<legend class="verif-pregunta-titulo"><span class="verif-num">' . $numero . '.</span> ' . Html::encode($p->pregunta)
        . ($obligatoria ? ' <span class="verif-required">*</span>' : '') . '</legend>';
    $html .= '<div class="verif-opciones">';
    foreach ($p->getOptions() as $valor => $etiqueta) {
        $esEspecial = in_array((string) $valor, $especiales, true);
        $html .= '<label class="verif-opcion"><input type="radio" name="checklist[' . (int) $p->id_pregunta . ']"'
            . ' value="' . Html::encode((string) $valor) . '"'
            . ((string) $valorActual === (string) $valor ? ' checked' : '')
            . ($obligatoria ? ' data-required="1"' : '')
            . ($esEspecial ? ' data-especial="1"' : '')
            . '><span>' . Html::encode($etiqueta) . '</span></label>';
    }
    $html .= '</div><div class="verif-pregunta-error" style="display:none;"><i class="bi bi-exclamation-circle-fill"></i>'
        . '<span>Selecciona una opción.</span></div></fieldset>';

    return $html;
};
?>

<section class="admin-page">
    <header class="admin-page-header">
        <div>
            <span class="admin-eyebrow">Ronda en curso · Cuestionario general</span>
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
                <strong>Revisa los siguientes datos</strong>
            </div>
            <ul class="verif-errores-lista">
                <?php foreach ($errores as $err): ?>
                    <li><?= Html::encode($err['mensaje'] ?? '') ?></li>
                <?php endforeach; ?>
            </ul>
            <div class="verif-errores-hint">Corrige los campos marcados en rojo. Si adjuntaste una foto, vuelve a seleccionarla.</div>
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
    <input type="hidden" name="token_envio" value="<?= Html::encode($token) ?>">

    <?php
    $hayControl = $configurable && $preguntaControl !== null && (int) $preguntaControl->estado === 1;
    $etapasNav = [];
    $totalPreguntas = 0;
    foreach ($secciones as $s) {
        $etapasNav[] = ['id' => 'etapa-' . $s['clave'], 'letra' => $s['letra'], 'nombre' => $s['nombre'], 'total' => count($s['preguntas'])];
        $totalPreguntas += count($s['preguntas']);
    }
    $etapasNav[] = ['id' => 'etapa-final', 'letra' => $letraFinal, 'nombre' => 'Finalizar verificación', 'total' => $hayControl ? 1 : 0];
    $totalPreguntas += $hayControl ? 1 : 0;
    $ultimaEtapa = count($etapasNav) - 1;
    ?>

    <?php if (empty($secciones)): ?>
        <div class="admin-alert admin-alert-warning">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <div>No hay secciones activas en el cuestionario. Avisa al administrador.</div>
        </div>
    <?php endif; ?>

    <div class="verif-wizard" id="verif-wizard">
        <div class="verif-progreso">
            <div class="verif-progreso-top">
                <strong id="verif-contador">0 de <?= $totalPreguntas ?> preguntas contestadas</strong>
                <span id="verif-porcentaje">0%</span>
            </div>
            <div class="verif-barra" role="progressbar" aria-label="Progreso del cuestionario"
                 aria-valuemin="0" aria-valuemax="<?= $totalPreguntas ?>" aria-valuenow="0" id="verif-barra">
                <div class="verif-barra-fill" id="verif-barra-fill"></div>
            </div>
            <ol class="verif-pasos">
                <?php foreach ($etapasNav as $i => $e): ?>
                    <li>
                        <button type="button" class="verif-paso<?= $i === 0 ? ' is-actual' : '' ?>" data-etapa="<?= $i ?>"
                                data-letra="<?= Html::encode($e['letra']) ?>"
                                <?= $i === 0 ? 'aria-current="step"' : '' ?>>
                            <span class="verif-paso-marca" aria-hidden="true"><?= Html::encode($e['letra']) ?></span>
                            <span class="verif-paso-nombre"><?= Html::encode($e['nombre']) ?></span>
                            <?php if ($e['total'] > 0): ?>
                                <span class="verif-paso-cuenta">0/<?= (int) $e['total'] ?></span>
                            <?php endif; ?>
                            <span class="visually-hidden verif-paso-estado"></span>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ol>
            <p class="verif-etapa-actual" id="verif-etapa-actual" aria-live="polite"></p>
        </div>

        <?php $numero = 0; ?>
        <?php foreach ($secciones as $i => $s): ?>
            <div class="verif-etapa<?= $i === 0 ? ' is-actual' : '' ?>" id="etapa-<?= Html::encode($s['clave']) ?>"
                 data-etapa="<?= $i ?>" data-grupo="<?= Html::encode($s['clave']) ?>" tabindex="-1" aria-labelledby="titulo-<?= Html::encode($s['clave']) ?>">
                <h2 class="visually-hidden" id="titulo-<?= Html::encode($s['clave']) ?>"><?= Html::encode($s['letra'] . '. ' . $s['nombre']) ?></h2>
                <div class="verif-faltan" role="alert"></div>
                <div class="admin-card">
                    <?php if (empty($s['preguntas'])): ?>
                        <p class="admin-muted-count mb-0">Sin preguntas en esta sección.</p>
                    <?php else: ?>
                        <?php foreach ($s['preguntas'] as $p): ?>
                            <?= $renderPregunta($p, $s['clave'], $checklist, ++$numero) ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="verif-nav">
                    <?php if ($i === 0): ?>
                        <?= Html::a('Cancelar', ['/rondas-programadas/index'], [
                            'class' => 'btn-cancel-admin',
                            'data' => [
                                'confirm' => 'Se descartarán las respuestas capturadas en esta verificación.',
                                'confirm-title' => 'Cancelar verificación',
                                'confirm-ok' => 'Descartar',
                                'confirm-icon' => 'bi-x-circle',
                                'confirm-tone' => 'warning',
                            ],
                        ]) ?>
                    <?php else: ?>
                        <button type="button" class="btn-cancel-admin" data-anterior><i class="bi bi-arrow-left me-2"></i>Anterior</button>
                    <?php endif; ?>
                    <button type="button" class="btn-primary-admin verif-nav-sig" data-siguiente>Siguiente<i class="bi bi-arrow-right ms-2"></i></button>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="verif-etapa verif-etapa-final<?= empty($secciones) ? ' is-actual' : '' ?>" id="etapa-final"
             data-etapa="<?= $ultimaEtapa ?>" data-grupo="final" tabindex="-1" aria-labelledby="titulo-final">
            <h2 class="visually-hidden" id="titulo-final"><?= Html::encode($letraFinal) ?>. Finalizar verificación</h2>
            <div class="verif-faltan" role="alert"></div>

    <?php if ($hayControl): ?>
        <div class="admin-card mt-3" id="control-card">
            <p class="admin-muted-count mb-2">
                Si respondes afirmativamente, primero se guardará este cuestionario y después pasarás a una pantalla
                independiente para registrar los daños especiales.
            </p>
            <?= $renderPregunta($preguntaControl, 'final', $checklist, ++$numero, true) ?>
            <div class="admin-alert admin-alert-warning mt-2 mb-0" id="aviso-especial-obligatorio" style="display:none;">
                <i class="bi bi-info-circle-fill"></i>
                <div>Una o más respuestas requieren el cuestionario de daños especiales, por lo que esta pregunta se respondió automáticamente.</div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$configurable && $danosHeredado !== null && !empty($tiposDano)): ?>
        <?= $this->render('_danos_heredado', ['tiposDano' => $tiposDano, 'danosJson' => $danosJson, 'danosHeredado' => $danosHeredado]) ?>
    <?php endif; ?>

    <div class="admin-card mt-3">
        <h2 class="h6 fw-bold mb-2">Observaciones generales (opcional)</h2>
        <textarea name="observaciones" class="form-control" rows="3" maxlength="5000"
                  placeholder="Describe cualquier detalle relevante"><?= Html::encode($observaciones) ?></textarea>
    </div>

    <div class="admin-card mt-3">
        <h2 class="h6 fw-bold mb-2">Evidencia fotográfica general (opcional)</h2>
        <div class="admin-alert admin-alert-warning mb-3">
            <i class="bi bi-person-x-fill"></i>
            <div><strong>No fotografíes a personas</strong> dentro de los sanitarios. Captura solo instalaciones y mobiliario.</div>
        </div>

        <label for="evidencia" class="btn-evidencia-upload">
            <i class="bi bi-upload"></i>
            <span id="evidencia-label">Seleccionar imagen o tomar foto</span>
            <input type="file" name="evidencia" id="evidencia" accept="image/jpeg,image/png,image/webp"
                   capture="environment" style="display:none;">
        </label>
        <div class="form-text mt-2">Formatos: JPG, PNG o WEBP · Tamaño máximo: 5 MB</div>

        <div id="evidencia-preview-wrap" style="display:none;margin-top:14px;">
            <img id="evidencia-preview-img" alt="Vista previa"
                 style="max-width:100%;max-height:320px;border-radius:8px;border:1px solid #e6dcd6;">
            <button type="button" id="evidencia-remove" class="btn btn-sm mt-2"
                    style="background:#fbeaee;color:#7b1e2f;border:1px solid #e8c5cc;">
                <i class="bi bi-x-lg me-1"></i>Quitar foto
            </button>
        </div>
    </div>

    <div class="admin-card mt-3" id="pin-card">
        <h2 class="h6 fw-bold mb-2">PIN personal</h2>
        <p class="admin-muted-count mb-2">
            Ingresa <strong>tu</strong> PIN de alumno: identifica quién realizó la verificación y queda registrado a tu nombre.
        </p>
        <input type="password" name="pin" id="verif-pin" class="form-control verif-pin-input" inputmode="numeric"
               pattern="[0-9]{4,10}" maxlength="10" placeholder="••••••" autocomplete="off">
        <div class="verif-pin-error" id="verif-pin-error" style="display:none;">
            <i class="bi bi-exclamation-circle-fill"></i>
            <span>Debes ingresar tu PIN.</span>
        </div>
    </div>

    <div class="verif-nav">
            <button type="button" class="btn-cancel-admin" data-anterior><i class="bi bi-arrow-left me-2"></i>Anterior</button>
            <button type="submit" class="btn-primary-admin verif-nav-sig" id="btn-guardar-verif">Guardar verificación</button>
        </div>
    </div>
    </div>

    <?= Html::endForm() ?>
</section>

<?php
$config = Json::htmlEncode([
    'mapaTabs' => $mapaTabs,
    'errores' => array_values($errores),
    'maxBytes' => 5 * 1024 * 1024,
]);
$this->registerJs(<<<JS
(function () {
    var cfg = {$config};
    var form = document.getElementById('verificacion-form');
    var pinInput = document.getElementById('verif-pin');
    var pinError = document.getElementById('verif-pin-error');
    var pinCard = document.getElementById('pin-card');
    var btnGuardar = document.getElementById('btn-guardar-verif');
    var controlFs = document.getElementById('pregunta-control');
    var avisoEspecial = document.getElementById('aviso-especial-obligatorio');
    var raiz = document.getElementById('verif-wizard');
    var etapas = Array.prototype.slice.call(form.querySelectorAll('.verif-etapa'));
    var pasos = Array.prototype.slice.call(raiz.querySelectorAll('.verif-paso'));
    var etiquetaActual = document.getElementById('verif-etapa-actual');
    var contador = document.getElementById('verif-contador');
    var porcentaje = document.getElementById('verif-porcentaje');
    var barra = document.getElementById('verif-barra');
    var barraFill = document.getElementById('verif-barra-fill');
    var ultima = etapas.length - 1;
    var actual = 0;

    raiz.classList.add('verif-js');
    etapas.forEach(function (e, i) { if (e.classList.contains('is-actual')) actual = i; });

    function aviso(titulo, mensaje) {
        if (window.SanitecModal) {
            window.SanitecModal.avisar({ title: titulo, message: mensaje, icon: 'bi-image', tone: 'warning' });
        } else {
            window.alert(mensaje);
        }
    }
    function preguntasDe(etapa) {
        return Array.prototype.slice.call(etapa.querySelectorAll('.verif-pregunta'));
    }
    function respondida(fs) {
        return fs.querySelector('input[type="radio"]:checked') !== null;
    }
    function obligatoria(fs) {
        var r = fs.querySelector('input[type="radio"]');
        return !!r && r.getAttribute('data-required') === '1';
    }
    function marcar(fs) {
        fs.classList.add('verif-pregunta-invalida');
        var err = fs.querySelector('.verif-pregunta-error');
        if (err) err.style.display = 'flex';
    }
    function limpiar(fs) {
        fs.classList.remove('verif-pregunta-invalida');
        var err = fs.querySelector('.verif-pregunta-error');
        if (err) err.style.display = 'none';
    }
    function marcarPin(msg) {
        pinInput.classList.add('is-invalid');
        pinCard.classList.add('verif-pin-card-invalida');
        pinError.querySelector('span').textContent = msg || 'Debes ingresar tu PIN.';
        pinError.style.display = 'flex';
    }
    function limpiarPin() {
        pinInput.classList.remove('is-invalid');
        pinCard.classList.remove('verif-pin-card-invalida');
        pinError.style.display = 'none';
    }
    function pintarSeleccion(radio) {
        var grupo = form.querySelectorAll('input[type="radio"][name="' + radio.name + '"]');
        Array.prototype.forEach.call(grupo, function (r) {
            var lbl = r.closest('.verif-opcion');
            if (lbl) lbl.classList.toggle('is-selected', r.checked);
        });
    }

    // lista de preguntas pendientes de la etapa; se oculta cuando ya no hay ninguna marcada
    function resumenFaltan(etapa) {
        var caja = etapa.querySelector('.verif-faltan');
        if (!caja) return;
        var invalidas = Array.prototype.slice.call(etapa.querySelectorAll('.verif-pregunta-invalida'));
        caja.textContent = '';
        if (!invalidas.length) {
            caja.classList.remove('is-visible');
            return;
        }
        var texto = document.createElement('span');
        texto.textContent = invalidas.length === 1 ? 'Falta responder la pregunta ' : 'Faltan por responder las preguntas ';
        caja.appendChild(texto);
        invalidas.forEach(function (fs, i) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'verif-faltan-link';
            b.textContent = fs.getAttribute('data-numero');
            b.addEventListener('click', function () { irAPregunta(fs); });
            if (i > 0) caja.appendChild(document.createTextNode(i === invalidas.length - 1 ? ' y ' : ', '));
            caja.appendChild(b);
        });
        caja.classList.add('is-visible');
    }
    function irAPregunta(fs) {
        if (!fs) return;
        fs.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var r = fs.querySelector('input[type="radio"]:not(:disabled)');
        if (r) r.focus({ preventScroll: true });
    }

    function actualizar() {
        var total = 0, hechas = 0;
        etapas.forEach(function (etapa, i) {
            var lista = preguntasDe(etapa);
            var n = lista.filter(respondida).length;
            total += lista.length;
            hechas += n;
            var paso = pasos[i];
            if (!paso) return;
            var invalidas = etapa.querySelectorAll('.verif-pregunta-invalida').length;
            var completa = i !== ultima && lista.length > 0 && lista.filter(function (fs) { return obligatoria(fs) && !respondida(fs); }).length === 0;
            paso.classList.toggle('is-actual', i === actual);
            paso.classList.toggle('is-completa', i !== actual && completa);
            paso.classList.toggle('is-incompleta', i !== actual && !completa && invalidas > 0);
            if (i === actual) paso.setAttribute('aria-current', 'step'); else paso.removeAttribute('aria-current');
            var cuenta = paso.querySelector('.verif-paso-cuenta');
            if (cuenta) cuenta.textContent = n + '/' + lista.length;
            var estado = paso.querySelector('.verif-paso-estado');
            if (estado) estado.textContent = i === actual ? ' (sección actual)' : (completa ? ' (completada)' : ' (pendiente)');
            var marca = paso.querySelector('.verif-paso-marca');
            if (marca) {
                marca.textContent = '';
                if (i !== actual && completa) {
                    var ic = document.createElement('i');
                    ic.className = 'bi bi-check-lg';
                    marca.appendChild(ic);
                } else {
                    marca.textContent = paso.getAttribute('data-letra');
                }
            }
        });
        var pct = total ? Math.round(hechas * 100 / total) : 0;
        contador.textContent = hechas + ' de ' + total + ' preguntas contestadas';
        porcentaje.textContent = pct + '%';
        barra.setAttribute('aria-valuenow', String(hechas));
        barraFill.style.width = pct + '%';
        if (etiquetaActual) {
            var lista = preguntasDe(etapas[actual]);
            var nombre = pasos[actual].querySelector('.verif-paso-nombre').textContent;
            etiquetaActual.textContent = pasos[actual].getAttribute('data-letra') + '. ' + nombre
                + (lista.length ? ' · ' + lista.filter(respondida).length + ' de ' + lista.length : '');
        }
    }

    function mostrar(n, desplazar) {
        actual = Math.max(0, Math.min(ultima, n));
        etapas.forEach(function (e, i) { e.classList.toggle('is-actual', i === actual); });
        if (actual === ultima) sincronizarControl();
        actualizar();
        if (desplazar) {
            raiz.scrollIntoView({ behavior: 'smooth', block: 'start' });
            etapas[actual].focus({ preventScroll: true });
        }
    }

    // marca las obligatorias sin responder de la etapa; devuelve cuántas faltan
    function validarEtapa(i) {
        var primero = null, faltan = 0;
        preguntasDe(etapas[i]).forEach(function (fs) {
            if (obligatoria(fs) && !respondida(fs)) {
                marcar(fs);
                faltan++;
                if (!primero) primero = fs;
            } else {
                limpiar(fs);
            }
        });
        resumenFaltan(etapas[i]);
        return { total: faltan, primero: primero };
    }

    function intentarIr(destino) {
        if (destino > actual) {
            for (var k = actual; k < destino; k++) {
                var r = validarEtapa(k);
                if (r.total > 0) {
                    mostrar(k, true);
                    setTimeout(function () { irAPregunta(r.primero); }, 350);
                    return;
                }
            }
        }
        mostrar(destino, true);
    }

    // si alguna respuesta requiere el cuestionario especial, la pregunta final no puede responderse "No"
    function sincronizarControl() {
        if (!controlFs) return;
        var requiere = Array.prototype.some.call(
            form.querySelectorAll('.verif-etapa:not(.verif-etapa-final) input[type=radio][data-especial="1"]'),
            function (r) { return r.checked; }
        );
        var radiosControl = controlFs.querySelectorAll('input[type=radio]');
        radiosControl.forEach(function (r) {
            if (requiere) {
                r.disabled = r.getAttribute('data-especial') !== '1';
                if (r.getAttribute('data-especial') === '1' && !Array.prototype.some.call(radiosControl, function (x) { return x.checked && x.getAttribute('data-especial') === '1'; })) {
                    r.checked = true;
                }
            } else {
                r.disabled = false;
            }
        });
        if (avisoEspecial) avisoEspecial.style.display = requiere ? 'flex' : 'none';
        if (requiere) limpiar(controlFs);
    }

    form.addEventListener('submit', function (e) {
        var primeraEtapa = -1, primera = null, total = 0;
        etapas.forEach(function (etapa, i) {
            var r = validarEtapa(i);
            total += r.total;
            if (r.total > 0 && primeraEtapa === -1) { primeraEtapa = i; primera = r.primero; }
        });
        var pin = (pinInput.value || '').trim();
        if (!/^[0-9]{4,10}\$/.test(pin)) {
            marcarPin(pin === '' ? 'Debes ingresar tu PIN.' : 'El PIN debe ser numérico (4 a 10 dígitos).');
            total++;
            if (primeraEtapa === -1) { primeraEtapa = ultima; primera = pinCard; }
        } else {
            limpiarPin();
        }
        if (typeof window.sanitecSerializarDanos === 'function' && !window.sanitecSerializarDanos()) {
            total++;
            if (primeraEtapa === -1) { primeraEtapa = ultima; primera = document.getElementById('control-card') || pinCard; }
        }
        actualizar();
        if (total === 0) {
            // los radios deshabilitados no se envían; se habilitan solo para el envío del seleccionado
            form.querySelectorAll('input[type=radio]:disabled').forEach(function (r) { r.disabled = false; });
            btnGuardar.disabled = true;
            btnGuardar.textContent = 'Guardando...';
            return;
        }
        e.preventDefault();
        mostrar(primeraEtapa, true);
        setTimeout(function () {
            if (primera && primera.classList && primera.classList.contains('verif-pregunta')) irAPregunta(primera);
            else if (primera) primera.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }, 350);
    });

    form.addEventListener('change', function (e) {
        if (e.target.type === 'radio') {
            var fs = e.target.closest('.verif-pregunta');
            if (fs) {
                limpiar(fs);
                var etapa = fs.closest('.verif-etapa');
                if (etapa) resumenFaltan(etapa);
            }
            pintarSeleccion(e.target);
            sincronizarControl();
            actualizar();
        }
    });
    form.querySelectorAll('[data-siguiente]').forEach(function (b) {
        b.addEventListener('click', function () { intentarIr(actual + 1); });
    });
    form.querySelectorAll('[data-anterior]').forEach(function (b) {
        b.addEventListener('click', function () { mostrar(actual - 1, true); });
    });
    pasos.forEach(function (p, i) {
        p.addEventListener('click', function () { intentarIr(i); });
    });
    pinInput.addEventListener('input', function () {
        if (/^[0-9]{4,10}\$/.test(pinInput.value.trim())) limpiarPin();
    });

    if (cfg.errores.length) {
        var primeraEtapaErr = ultima, hayPregunta = false;
        cfg.errores.forEach(function (err) {
            if (err.tipo === 'pregunta' && err.id_pregunta) {
                var fs = form.querySelector('.verif-pregunta[data-pregunta-id="' + err.id_pregunta + '"]');
                if (fs) {
                    marcar(fs);
                    var span = fs.querySelector('.verif-pregunta-error span');
                    if (span && err.mensaje) span.textContent = err.mensaje;
                    var idx = etapas.indexOf(fs.closest('.verif-etapa'));
                    if (!hayPregunta || idx < primeraEtapaErr) { primeraEtapaErr = idx; hayPregunta = true; }
                }
            } else if (err.tipo === 'pin') {
                marcarPin(err.mensaje);
            }
        });
        etapas.forEach(resumenFaltan);
        mostrar(hayPregunta ? primeraEtapaErr : ultima, false);
        var banner = document.getElementById('verif-errores-banner');
        if (banner) banner.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    form.querySelectorAll('input[type="radio"]:checked').forEach(pintarSeleccion);
    sincronizarControl();
    actualizar();

    var input = document.getElementById('evidencia');
    var label = document.getElementById('evidencia-label');
    var wrap = document.getElementById('evidencia-preview-wrap');
    var img = document.getElementById('evidencia-preview-img');
    var quitar = document.getElementById('evidencia-remove');
    function reiniciarFoto() {
        input.value = '';
        label.textContent = 'Seleccionar imagen o tomar foto';
        wrap.style.display = 'none';
        img.removeAttribute('src');
    }
    input.addEventListener('change', function () {
        var file = this.files && this.files[0];
        if (!file) { reiniciarFoto(); return; }
        if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) === -1) {
            aviso('Imagen no válida', 'Solo se permiten imágenes JPG, PNG o WEBP.');
            reiniciarFoto();
            return;
        }
        if (file.size > cfg.maxBytes) {
            aviso('Imagen demasiado grande', 'La imagen excede 5 MB. Selecciona una más pequeña.');
            reiniciarFoto();
            return;
        }
        label.textContent = file.name;
        img.src = URL.createObjectURL(file);
        wrap.style.display = 'block';
    });
    quitar.addEventListener('click', reiniciarFoto);
})();
JS
);
