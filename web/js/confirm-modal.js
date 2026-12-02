/*
 * Ventanas de confirmación institucionales de SANITEC.
 *
 * Sustituye window.confirm en los elementos con data-confirm (yii.confirm) y ofrece un
 * modal para operaciones bloqueadas por dependencias (data-bloqueo). Las acciones siguen
 * ejecutándose con el mecanismo de Yii (POST + token CSRF); este archivo solo cambia la presentación.
 *
 * Atributos opcionales en el elemento con data-confirm:
 *   data-confirm-title, data-confirm-ok, data-confirm-icon (clase bi-*), data-confirm-tone (danger|warning|info)
 */
(function () {
    'use strict';

    var modalEl = null;
    var modal = null;
    var trigger = null;
    var pendingOk = null;
    var busy = false;

    var TONOS = {
        eliminar: { title: 'Eliminar', ok: 'Eliminar', icon: 'bi-trash', tone: 'danger' },
        estado: { title: 'Cambiar estado', ok: 'Cambiar estado', icon: 'bi-toggles', tone: 'warning' },
        generico: { title: 'Confirmar acción', ok: 'Confirmar', icon: 'bi-question-circle', tone: 'info' }
    };

    function perfil(el, mensaje) {
        var base = TONOS.generico;
        if (/elimin|delete|borrar|retirar|quitar/i.test(mensaje)) {
            base = TONOS.eliminar;
        } else if (/estado|desactiv|activar|inactiv/i.test(mensaje)) {
            base = TONOS.estado;
        }
        var d = el ? el.dataset : {};
        return {
            title: d.confirmTitle || base.title,
            ok: d.confirmOk || base.ok,
            icon: d.confirmIcon || base.icon,
            tone: d.confirmTone || base.tone
        };
    }

    function traducir(mensaje) {
        return /are you sure you want to delete/i.test(mensaje) ? '¿Confirmas eliminar este elemento?' : mensaje;
    }

    function construir() {
        if (modalEl) {
            return;
        }
        modalEl = document.createElement('div');
        modalEl.className = 'modal fade sanitec-modal';
        modalEl.id = 'sanitec-confirm-modal';
        modalEl.tabIndex = -1;
        modalEl.setAttribute('aria-labelledby', 'sanitec-modal-title');
        modalEl.setAttribute('aria-describedby', 'sanitec-modal-msg');
        modalEl.setAttribute('aria-hidden', 'true');
        modalEl.innerHTML =
            '<div class="modal-dialog modal-dialog-centered">' +
                '<div class="modal-content">' +
                    '<div class="modal-body">' +
                        '<span class="sanitec-modal-icon" aria-hidden="true"><i class="bi"></i></span>' +
                        '<div class="sanitec-modal-text">' +
                            '<h2 class="sanitec-modal-title" id="sanitec-modal-title"></h2>' +
                            '<p class="sanitec-modal-msg" id="sanitec-modal-msg"></p>' +
                        '</div>' +
                    '</div>' +
                    '<div class="modal-footer"></div>' +
                '</div>' +
            '</div>';
        document.body.appendChild(modalEl);
        modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);

        modalEl.addEventListener('shown.bs.modal', function () {
            var cancelar = modalEl.querySelector('[data-sanitec-cancel]');
            if (cancelar) {
                cancelar.focus();
            }
        });
        modalEl.addEventListener('hidden.bs.modal', function () {
            busy = false;
            pendingOk = null;
            if (trigger && document.body.contains(trigger) && typeof trigger.focus === 'function') {
                trigger.focus();
            }
        });
    }

    function boton(texto, clase, extra) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = clase;
        b.textContent = texto;
        if (extra) {
            extra(b);
        }
        return b;
    }

    function bloquear(btn) {
        if (busy) {
            return false;
        }
        busy = true;
        modalEl.querySelectorAll('.modal-footer button, .modal-footer a').forEach(function (el) {
            el.setAttribute('disabled', 'disabled');
            el.setAttribute('aria-disabled', 'true');
            el.classList.add('disabled');
        });
        btn.setAttribute('aria-busy', 'true');
        return true;
    }

    function mostrar(opciones) {
        construir();
        busy = false;
        modalEl.dataset.tone = opciones.tone;
        modalEl.querySelector('.sanitec-modal-icon i').className = 'bi ' + opciones.icon;
        modalEl.querySelector('.sanitec-modal-title').textContent = opciones.title;
        modalEl.querySelector('.sanitec-modal-msg').textContent = opciones.message;

        var pie = modalEl.querySelector('.modal-footer');
        pie.textContent = '';
        if (!opciones.sinCancelar) {
            pie.appendChild(boton('Cancelar', 'btn-cancel-admin', function (b) {
                b.setAttribute('data-sanitec-cancel', '');
                b.addEventListener('click', function () {
                    if (!busy) {
                        modal.hide();
                    }
                });
            }));
        }
        opciones.acciones.forEach(function (a) {
            pie.appendChild(a);
        });
        modal.show();
    }

    function confirmar(mensaje, ok) {
        var el = this;
        trigger = el && el.nodeType === 1 ? el : document.activeElement;
        mensaje = traducir(String(mensaje));

        if (!window.bootstrap || !window.bootstrap.Modal) {
            if (window.confirm(mensaje) && ok) {
                ok();
            }
            return;
        }

        var p = perfil(trigger, mensaje);
        pendingOk = ok;
        var aceptar = boton(p.ok, 'btn-primary-admin', function (b) {
            b.setAttribute('data-sanitec-ok', '');
            b.addEventListener('click', function () {
                if (!bloquear(b)) {
                    return;
                }
                var accion = pendingOk;
                if (accion) {
                    accion();
                }
            });
        });
        mostrar({ title: p.title, message: mensaje, icon: p.icon, tone: p.tone, acciones: [aceptar] });
    }

    function enviarPost(url) {
        var form = document.createElement('form');
        form.method = 'post';
        form.action = url;
        form.style.display = 'none';
        var y = window.yii;
        if (y && y.getCsrfParam && y.getCsrfParam()) {
            var token = document.createElement('input');
            token.type = 'hidden';
            token.name = y.getCsrfParam();
            token.value = y.getCsrfToken();
            form.appendChild(token);
        }
        document.body.appendChild(form);
        form.submit();
    }

    // modal para operaciones bloqueadas por dependencias
    function bloqueo(el, evento) {
        if (!window.bootstrap || !window.bootstrap.Modal) {
            return;
        }
        evento.preventDefault();
        trigger = el;
        var d = el.dataset;
        var acciones = [];
        if (d.bloqueoVerUrl) {
            var ver = document.createElement('a');
            ver.className = 'btn-cancel-admin';
            ver.href = d.bloqueoVerUrl;
            ver.textContent = d.bloqueoVerTexto || 'Ver detalle';
            ver.addEventListener('click', function () {
                bloquear(ver);
            });
            acciones.push(ver);
        }
        if (d.bloqueoAccionUrl) {
            acciones.push(boton(d.bloqueoAccionTexto || 'Continuar', 'btn-primary-admin', function (b) {
                b.setAttribute('data-sanitec-ok', '');
                b.addEventListener('click', function () {
                    if (bloquear(b)) {
                        enviarPost(d.bloqueoAccionUrl);
                    }
                });
            }));
        }
        mostrar({
            title: d.bloqueoTitulo || 'No se puede eliminar',
            message: d.bloqueo,
            icon: d.confirmIcon || 'bi-exclamation-triangle',
            tone: d.confirmTone || 'warning',
            acciones: acciones
        });
    }

    // aviso informativo con un solo botón (sustituye a alert)
    window.SanitecModal = {
        avisar: function (opciones) {
            if (!window.bootstrap || !window.bootstrap.Modal) {
                window.alert(opciones.message);
                return;
            }
            trigger = document.activeElement;
            var entendido = boton('Entendido', 'btn-primary-admin', function (b) {
                b.setAttribute('data-sanitec-cancel', '');
                b.addEventListener('click', function () {
                    modal.hide();
                });
            });
            mostrar({
                title: opciones.title || 'Aviso',
                message: opciones.message,
                icon: opciones.icon || 'bi-exclamation-triangle',
                tone: opciones.tone || 'warning',
                sinCancelar: true,
                acciones: [entendido]
            });
        }
    };

    document.addEventListener('click', function (e) {
        var el = e.target.closest ? e.target.closest('[data-bloqueo]') : null;
        if (el) {
            bloqueo(el, e);
        }
    });

    window.addEventListener('pageshow', function (e) {
        if (e.persisted && modal) {
            modal.hide();
        }
    });

    // yii.js se carga al final del body, por eso la sustitución se hace al terminar de cargar el documento
    function instalar() {
        if (window.yii) {
            window.yii.confirm = confirmar;
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', instalar);
    } else {
        instalar();
    }
})();
