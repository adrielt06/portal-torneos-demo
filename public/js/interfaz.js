/* Mejoras mínimas de interfaz. Sin dependencias, sin pedidos y sin guardar nada.
   Sin este script todo funciona: solo se pierde cerrar con Escape y el foco automático en "No". */
(function () {
    'use strict';

    document.documentElement.classList.add('js');

    // Al abrir un panel, el foco va a "No" (la opción que no cambia nada). "toggle" no burbujea: se escucha en captura.
    document.addEventListener('toggle', function (e) {
        var panel = e.target;
        if (!panel.matches || !panel.matches('details.accion-panel[open]')) { return; }
        var no = panel.querySelector('.panel-cancelar');
        if (no) { no.focus({ preventScroll: true }); }
    }, true);

    // "No" (Cancelar): cierra el panel sin enviar nada y devuelve el foco al ícono.
    document.addEventListener('click', function (e) {
        var boton = e.target.closest ? e.target.closest('.panel-cancelar') : null;
        if (!boton) { return; }
        var panel = boton.closest('details.accion-panel');
        if (!panel) { return; }
        panel.removeAttribute('open');
        var resumen = panel.querySelector('summary');
        if (resumen) { resumen.focus(); }
    });

    // Escape oculta la explicación visible (sin quitar el foco) o cierra el panel abierto y devuelve el foco a su ícono.
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') { return; }

        var foco = document.activeElement;
        var panel = foco && foco.closest ? foco.closest('details.accion-panel[open]') : null;

        if (panel) {
            panel.removeAttribute('open');
            var resumen = panel.querySelector('summary');
            if (resumen) { resumen.focus(); }
            return;
        }

        var visibles = document.querySelectorAll('.con-tip:hover, .con-tip:focus-within');
        Array.prototype.forEach.call(visibles, function (el) {
            el.classList.add('tip-off');
            var quitar = function () {
                el.classList.remove('tip-off');
                el.removeEventListener('mouseleave', quitar);
                el.removeEventListener('focusout', quitar);
            };
            el.addEventListener('mouseleave', quitar);
            el.addEventListener('focusout', quitar);
        });
    });
}());
