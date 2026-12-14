/* Mejoras mínimas de interfaz. Sin dependencias ni pedidos. Lo único que se guarda (en la pestaña y por un momento)
   es la posición de la pantalla al confirmar en un panel; ningún dato de personas.
   Sin este script todo funciona: se pierden cerrar con Escape, el foco en "No", la animación de salida y volver a la misma altura. */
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

    // Cierra el panel (primero sale hacia la derecha, salvo con movimiento reducido) y devuelve el foco al ícono.
    function cerrarPanel(panel) {
        if (panel.classList.contains('saliendo')) { return; }
        var terminar = function () {
            panel.classList.remove('saliendo');
            // Si mientras salía se abrió otro panel de la fila, este ya está cerrado y no se mueve el foco.
            if (!panel.open) { return; }
            panel.removeAttribute('open');
            var resumen = panel.querySelector('summary');
            if (resumen) { resumen.focus({ preventScroll: true }); }
        };
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            terminar();
            return;
        }
        panel.classList.add('saliendo');
        window.setTimeout(terminar, 300); // Igual a la duración de "panel-sale" en el CSS.
    }

    // "No" (Cancelar): cierra el panel sin enviar nada.
    document.addEventListener('click', function (e) {
        var boton = e.target.closest ? e.target.closest('.panel-cancelar') : null;
        if (!boton) { return; }
        var panel = boton.closest('details.accion-panel');
        if (panel) { cerrarPanel(panel); }
    });

    // "Sí" recarga la página: se guarda solo qué sección era y a qué altura de la pantalla estaba, para volver ahí.
    var CLAVE = 'amigos-posicion';

    document.addEventListener('submit', function (e) {
        var panel = e.target.closest ? e.target.closest('details.accion-panel') : null;
        var bloque = panel ? panel.closest('.bloque') : null;
        if (!bloque) { return; }
        try {
            window.sessionStorage.setItem(CLAVE, JSON.stringify({
                amigos: bloque.classList.contains('desplegable'),
                alto: bloque.getBoundingClientRect().top,
                cuando: Date.now()
            }));
        } catch (error) { /* Sin almacenamiento, la página vuelve arriba como siempre. */ }
    });

    (function volverALaPosicion() {
        if (!/\/amigos\/?$/.test(window.location.pathname)) { return; }
        var dato = null;
        try {
            dato = JSON.parse(window.sessionStorage.getItem(CLAVE));
            window.sessionStorage.removeItem(CLAVE);
        } catch (error) { return; }
        // Si hubo un error, la página queda arriba para que se vea el mensaje. Un dato viejo se descarta.
        if (!dato || Date.now() - dato.cuando > 30000 || document.getElementById('error-pagina')) { return; }
        var bloque = document.querySelector(dato.amigos ? 'details.desplegable' : '[aria-labelledby="recibidas-titulo"]');
        if (!bloque) { return; }
        if (dato.amigos) { bloque.open = true; }
        window.scrollBy(0, bloque.getBoundingClientRect().top - dato.alto);
    }());

    // Formulario de publicaciones: muestra solo los campos del tipo elegido y cuenta los caracteres del texto.
    // Sin este código se ven todos los campos, cada uno con su ayuda, y el contador queda con el valor inicial.
    (function formularioPublicacion() {
        var form = document.querySelector('[data-formulario-publicacion]');
        if (!form) { return; }

        var tipo = form.querySelector('[data-tipo]');
        var condicionales = form.querySelectorAll('[data-solo-tipo]');
        function aplicarTipo() {
            if (!tipo) { return; }
            Array.prototype.forEach.call(condicionales, function (campo) {
                campo.hidden = tipo.value !== campo.getAttribute('data-solo-tipo');
            });
        }
        if (tipo) {
            tipo.addEventListener('change', aplicarTipo);
            aplicarTipo();
        }

        var texto = form.querySelector('[data-contador]');
        var salida = texto ? document.getElementById(texto.getAttribute('data-contador')) : null;
        if (texto && salida) {
            var maximo = salida.getAttribute('data-maximo');
            var contar = function () {
                var n = texto.value.replace(/\r\n/g, '\n').length;
                salida.textContent = n.toLocaleString('es-AR') + ' de ' + Number(maximo).toLocaleString('es-AR') + ' caracteres.';
            };
            texto.addEventListener('input', contar);
            contar();
        }
    }());

    // Escape oculta la explicación visible (sin quitar el foco) o cierra el panel abierto y devuelve el foco a su ícono.
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') { return; }

        var foco = document.activeElement;
        var panel = foco && foco.closest ? foco.closest('details.accion-panel[open]') : null;

        if (panel) {
            cerrarPanel(panel);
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
