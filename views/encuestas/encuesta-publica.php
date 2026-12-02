<?php

use app\models\EncuestaNucleo;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;
use yii\web\View;

/** @var yii\web\View $this */
/** @var app\models\Sanitarios $sanitario */
/** @var app\models\Edificios|null $edificio */
/** @var app\models\PreguntasSatisfaccion[] $preguntas */
/** @var string $token */
/** @var string $tokenFormulario */

$this->title = 'Encuesta de satisfacción';
$vistaPrevia = $vistaPrevia ?? false;

$iconosEscala = ['bi-emoji-angry', 'bi-emoji-frown', 'bi-emoji-neutral', 'bi-emoji-smile', 'bi-emoji-laughing'];
$config = ['preview' => $vistaPrevia, 'preguntas' => []];
foreach ($preguntas as $p) {
    $esquema = $p->aEsquema();
    $config['preguntas'][] = [
        'id' => $esquema['id'],
        'tipo' => $esquema['tipo'],
        'obligatoria' => $esquema['obligatoria'],
        'condicion' => $esquema['condicion'],
        'excluyentes' => array_values(array_map(static fn ($o) => $o['id'], array_filter($esquema['opciones'], static fn ($o) => $o['excluyente']))),
        'otros' => array_values(array_map(static fn ($o) => $o['id'], array_filter($esquema['opciones'], static fn ($o) => $o['requiere_texto']))),
        'texto' => $esquema['texto'],
    ];
}
$total = count($preguntas);
?>

<div class="enc-publica">
    <?php if ($vistaPrevia): ?>
        <div class="admin-alert admin-alert-warning">
            <i class="bi bi-eye-fill"></i>
            <div>Vista previa con las preguntas activas. Las respuestas no se guardan.
                <?= Html::a('Volver a preguntas', ['/evaluaciones-satisfaccion/preguntas'], ['class' => 'fw-semibold']) ?></div>
        </div>
    <?php endif; ?>

    <div id="enc-contenido">
        <section class="enc-intro">
            <span class="admin-eyebrow">Encuesta de satisfacción</span>
            <h1 class="enc-titulo">Evalúa este sanitario</h1>
            <p class="enc-subtitulo">Es anónima y toma menos de un minuto.</p>
            <div class="enc-ubicacion">
                <span><i class="bi bi-building" aria-hidden="true"></i> <?= Html::encode($edificio ? $edificio->nombre : 'Sin asignar') ?></span>
                <span><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= Html::encode($sanitario->nombre) ?><?= $sanitario->ubicacion ? ' · ' . Html::encode($sanitario->ubicacion) : '' ?></span>
            </div>
        </section>

        <?php if ($total === 0): ?>
            <div class="admin-card"><p class="admin-muted-count mb-0">La encuesta no está disponible por el momento.</p></div>
        <?php else: ?>
            <form id="enc-form" method="post" action="<?= Html::encode(Url::to(['/encuestas/guardar'])) ?>" novalidate>
                <input type="hidden" name="_csrf" value="<?= Html::encode(Yii::$app->request->csrfToken) ?>">
                <input type="hidden" name="token" value="<?= Html::encode($token) ?>">
                <input type="hidden" name="t" value="<?= Html::encode($tokenFormulario) ?>">
                <div class="enc-trampa" aria-hidden="true">
                    <label>No llenar este campo <input type="text" name="sitio_web" tabindex="-1" autocomplete="off"></label>
                </div>

                <?php foreach ($preguntas as $n => $pregunta): ?>
                    <?php
                    $id = (int) $pregunta->id_pregunta;
                    $opciones = array_values(array_filter($pregunta->opciones, static fn ($o) => (int) $o->estado === 1));
                    $esMultiple = $pregunta->tipo_respuesta === EncuestaNucleo::TIPO_MULTIPLE;
                    ?>
                    <fieldset class="enc-pregunta" id="enc-p-<?= $id ?>" data-id="<?= $id ?>">
                        <legend class="enc-pregunta-titulo">
                            <span class="enc-num"><?= $n + 1 ?></span>
                            <span><?= Html::encode($pregunta->pregunta) ?></span>
                        </legend>
                        <?php if ($esMultiple): ?>
                            <p class="enc-ayuda">Puedes elegir más de una opción.</p>
                        <?php endif; ?>

                        <?php if ($pregunta->tipo_respuesta === EncuestaNucleo::TIPO_ESCALA): ?>
                            <div class="enc-escala" style="--enc-cols: <?= count($opciones) ?>">
                                <?php foreach ($opciones as $i => $o): ?>
                                    <?php $nivel = count($opciones) > 1 ? (int) round($i * 4 / (count($opciones) - 1)) : 2; ?>
                                    <label class="enc-escala-opcion enc-nivel-<?= $nivel + 1 ?>">
                                        <input type="radio" name="p[<?= $id ?>]" value="<?= (int) $o->id_opcion ?>">
                                        <i class="bi <?= $iconosEscala[$nivel] ?>" aria-hidden="true"></i>
                                        <strong><?= $o->valor !== null ? (int) $o->valor : $i + 1 ?></strong>
                                        <span><?= Html::encode($o->texto) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($esMultiple): ?>
                            <?php
                            $grupos = [];
                            foreach ($pregunta->categorias as $c) {
                                if ((int) $c->estado === 1) {
                                    $grupos[(int) $c->id_categoria] = ['categoria' => $c, 'opciones' => []];
                                }
                            }
                            $sinCategoria = [];
                            foreach ($opciones as $o) {
                                if ($o->id_categoria !== null && isset($grupos[(int) $o->id_categoria])) {
                                    $grupos[(int) $o->id_categoria]['opciones'][] = $o;
                                } else {
                                    $sinCategoria[] = $o;
                                }
                            }
                            if ($sinCategoria) {
                                $grupos[0] = ['categoria' => null, 'opciones' => $sinCategoria];
                            }
                            $g = 0;
                            ?>
                            <?php foreach ($grupos as $grupo): ?>
                                <?php if (!$grupo['opciones']) continue; ?>
                                <div class="enc-categoria enc-cat-<?= $g % 4 ?>">
                                    <?php if ($grupo['categoria']): ?>
                                        <h3 class="enc-categoria-titulo">
                                            <?php if ($grupo['categoria']->icono): ?><i class="bi <?= Html::encode($grupo['categoria']->icono) ?>" aria-hidden="true"></i><?php endif; ?>
                                            <?= Html::encode($grupo['categoria']->nombre) ?>
                                        </h3>
                                    <?php endif; ?>
                                    <div class="enc-opciones">
                                        <?php foreach ($grupo['opciones'] as $o): ?>
                                            <label class="enc-opcion<?= (int) $o->excluyente ? ' enc-opcion-excluyente' : '' ?>">
                                                <input type="checkbox" name="p[<?= $id ?>][]" value="<?= (int) $o->id_opcion ?>">
                                                <span><?= Html::encode($o->texto) ?></span>
                                            </label>
                                            <?php if ((int) $o->requiere_texto): ?>
                                                <div class="enc-otro" data-opcion="<?= (int) $o->id_opcion ?>" hidden>
                                                    <input type="text" class="form-control" name="otro[<?= (int) $o->id_opcion ?>]"
                                                           maxlength="<?= EncuestaNucleo::MAX_TEXTO_LIBRE ?>" autocomplete="off"
                                                           placeholder="Describe brevemente el problema" aria-label="Descripción del otro problema">
                                                </div>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php $g++; ?>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="enc-opciones enc-opciones-unica">
                                <?php foreach ($opciones as $o): ?>
                                    <label class="enc-opcion">
                                        <input type="radio" name="p[<?= $id ?>]" value="<?= (int) $o->id_opcion ?>">
                                        <span><?= Html::encode($o->texto) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <div class="enc-error" role="alert" hidden></div>
                    </fieldset>
                <?php endforeach; ?>

                <button type="submit" class="btn-primary-admin enc-enviar" id="enc-enviar"<?= $vistaPrevia ? ' disabled' : '' ?>>
                    <?= $vistaPrevia ? 'Vista previa (no se envía)' : 'Enviar encuesta' ?>
                </button>
            </form>
        <?php endif; ?>
    </div>

    <section class="enc-gracias" id="enc-gracias" hidden tabindex="-1">
        <span class="enc-gracias-icono" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
        <h1 class="enc-titulo">¡Gracias por tu opinión!</h1>
        <p class="enc-subtitulo">Tu respuesta ayuda a mantener los sanitarios en buen estado. Ya puedes cerrar esta página.</p>
    </section>
</div>

<?php
$js = 'var CFG = ' . Json::htmlEncode($config) . ';' . <<<'JS'
(function () {
    var form = document.getElementById('enc-form');
    if (!form) return;
    var enviar = document.getElementById('enc-enviar');
    var ocupado = false;
    var preguntas = CFG.preguntas;
    var porId = {};
    preguntas.forEach(function (p) { porId[p.id] = p; });

    function tarjeta(id) { return document.getElementById('enc-p-' + id); }
    function seleccion(id) {
        var t = tarjeta(id);
        if (!t || t.hidden) return [];
        return Array.prototype.map.call(t.querySelectorAll('input[type=radio]:checked, input[type=checkbox]:checked'), function (i) { return parseInt(i.value, 10); });
    }
    function cumple(cond, sel) {
        if (!sel.length) return false;
        var lista = cond.opciones.map(Number);
        var comunes = sel.filter(function (v) { return lista.indexOf(v) !== -1; });
        if (cond.operador === 'alguna_de') return comunes.length > 0;
        if (cond.operador === 'ninguna_de') return comunes.length === 0;
        if (cond.operador === 'alguna_excepto') return sel.some(function (v) { return lista.indexOf(v) === -1; });
        return false;
    }
    function limpiarTarjeta(t) {
        t.querySelectorAll('input[type=radio], input[type=checkbox]').forEach(function (i) { i.checked = false; });
        t.querySelectorAll('.enc-otro').forEach(function (o) { o.hidden = true; o.querySelector('input').value = ''; });
        marcarError(t, null);
    }
    function marcarError(t, mensaje) {
        var e = t.querySelector('.enc-error');
        t.classList.toggle('enc-invalida', !!mensaje);
        e.hidden = !mensaje;
        e.textContent = mensaje || '';
    }
    // las preguntas condicionales se muestran u ocultan en orden; al ocultarse se borran sus respuestas
    function actualizarVisibilidad() {
        var n = 0;
        preguntas.forEach(function (p) {
            var t = tarjeta(p.id);
            var visible = true;
            if (p.condicion) {
                var origen = tarjeta(p.condicion.origen);
                visible = !!origen && !origen.hidden && cumple(p.condicion, seleccion(p.condicion.origen));
            }
            if (!visible && !t.hidden) limpiarTarjeta(t);
            t.hidden = !visible;
            if (visible) t.querySelector('.enc-num').textContent = String(++n);
        });
    }
    function sincronizarOtros(t) {
        t.querySelectorAll('.enc-otro').forEach(function (o) {
            var cb = t.querySelector('input[value="' + o.getAttribute('data-opcion') + '"]');
            o.hidden = !(cb && cb.checked);
            if (o.hidden) o.querySelector('input').value = '';
        });
    }

    form.addEventListener('change', function (e) {
        var input = e.target;
        var t = input.closest('.enc-pregunta');
        if (!t) return;
        var p = porId[t.getAttribute('data-id')];
        if (input.type === 'checkbox' && input.checked) {
            var esExcl = p.excluyentes.indexOf(parseInt(input.value, 10)) !== -1;
            t.querySelectorAll('input[type=checkbox]').forEach(function (otro) {
                if (otro === input) return;
                var otroExcl = p.excluyentes.indexOf(parseInt(otro.value, 10)) !== -1;
                if (esExcl || otroExcl) otro.checked = false;
            });
        }
        sincronizarOtros(t);
        marcarError(t, null);
        actualizarVisibilidad();
    });

    function validar() {
        var primero = null;
        preguntas.forEach(function (p) {
            var t = tarjeta(p.id);
            if (t.hidden) return;
            var sel = seleccion(p.id);
            var mensaje = null;
            if (!sel.length && p.obligatoria) {
                mensaje = 'Selecciona una opción.';
            } else {
                p.otros.forEach(function (idOtro) {
                    if (sel.indexOf(idOtro) === -1) return;
                    var campo = t.querySelector('input[name="otro[' + idOtro + ']"]');
                    if (!campo.value.trim()) mensaje = 'Describe brevemente el otro problema.';
                });
            }
            marcarError(t, mensaje);
            if (mensaje && !primero) primero = t;
        });
        return primero;
    }

    function aviso(titulo, mensaje) {
        if (window.SanitecModal) {
            window.SanitecModal.avisar({ title: titulo, message: mensaje, icon: 'bi-exclamation-triangle', tone: 'warning' });
        } else {
            window.alert(mensaje);
        }
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (ocupado || CFG.preview) return;
        var primero = validar();
        if (primero) {
            primero.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        ocupado = true;
        enviar.disabled = true;
        enviar.textContent = 'Enviando...';
        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (datos) {
            if (datos.success) {
                document.getElementById('enc-contenido').hidden = true;
                var g = document.getElementById('enc-gracias');
                g.hidden = false;
                window.scrollTo({ top: 0, behavior: 'smooth' });
                g.focus({ preventScroll: true });
                return;
            }
            ocupado = false;
            enviar.disabled = false;
            enviar.textContent = 'Enviar encuesta';
            if (datos.errores) {
                Object.keys(datos.errores).forEach(function (id) {
                    var t = tarjeta(id);
                    if (t) marcarError(t, datos.errores[id]);
                });
            }
            aviso('No se pudo enviar', datos.message || 'Inténtalo de nuevo.');
        }).catch(function () {
            ocupado = false;
            enviar.disabled = false;
            enviar.textContent = 'Enviar encuesta';
            aviso('Sin conexión', 'No se pudo enviar la encuesta. Revisa tu conexión e inténtalo de nuevo.');
        });
    });

    actualizarVisibilidad();
})();
JS;
$this->registerJs($js, View::POS_END);
