/*
 * Chat del asistente. Sin dependencias, sin recursos externos, sin almacenamiento del navegador.
 * Todo lo que viene del servidor (respuestas, mensajes, citas) se pinta con textContent.
 * Las reglas (topes, edad, validación final, permisos) las decide el servidor.
 */
(function () {
    'use strict';

    var app = document.getElementById('asistente-app');
    var form = document.getElementById('asistente-form');
    if (!app || !form) {
        return;
    }

    var ESPERA_MS = 30000; // contrato, sección 5: se corta la espera a los 30 s

    var campo = document.getElementById('asistente-pregunta');
    var contador = document.getElementById('asistente-contador');
    var errorCampo = document.getElementById('asistente-error-pregunta');
    var selectorModo = document.getElementById('asistente-modo');
    var botonEnviar = document.getElementById('asistente-enviar');
    var botonDetener = document.getElementById('asistente-detener');
    var restantes = document.getElementById('asistente-restantes');
    var estado = document.getElementById('asistente-estado');
    var notaEspera = document.getElementById('asistente-nota-espera');
    var zonaError = document.getElementById('asistente-error');
    var zonaResultado = document.getElementById('asistente-resultado');

    var url = app.getAttribute('data-url');
    var torneo = app.getAttribute('data-torneo');
    var versionPagina = parseInt(app.getAttribute('data-version'), 10);
    var csrf = app.getAttribute('data-csrf');
    var clave = app.getAttribute('data-clave');
    var urlIngreso = app.getAttribute('data-url-ingreso');
    var urlConsentimiento = app.getAttribute('data-url-consentimiento');

    var enviando = false;
    var controlador = null;

    var MENSAJE_CORTE = 'No llegó la respuesta. Si volvés a preguntar con el mismo texto, se te muestra el resultado de la consulta anterior si ya terminó.';
    var NOTA_CORTE = 'El modelo puede seguir trabajando y esa consulta puede contar en el límite, según el contrato del servicio.';
    var MENSAJE_LARGO = 'La pregunta debe tener entre 3 y 500 caracteres.';
    var MENSAJES_PROPIOS = {
        red: 'No pude conectarme con el sitio. Revisá tu conexión y probá de nuevo.',
        ilegible: 'El sitio respondió de una forma que no pude leer. Probá de nuevo en un momento.',
        desconocida: 'No pude mostrar la respuesta. Probá de nuevo o leé el reglamento completo.'
    };

    var LEER = 'Mientras tanto, podés leer el reglamento completo.';

    // Qué se puede hacer ante cada error. Los mensajes en sí vienen del servidor.
    var AYUDAS = {
        csrf: 'recargar',
        clave_reutilizada: 'recargar',
        sin_sesion: 'ingresar',
        consentimiento_requerido: 'consentir',
        pedido_invalido: 'Revisá lo que escribiste y probá de nuevo.',
        ocupado: 'Esperá unos segundos y volvé a apretar Preguntar.',
        en_curso: 'Esperá unos segundos y volvé a apretar Preguntar.',
        interrumpida: 'Podés volver a preguntar.',
        tiempo_agotado: 'Podés probar de nuevo más tarde o leer el reglamento completo.',
        proveedor_error: LEER,
        respuesta_invalida: 'Podés reformular la pregunta o leer el reglamento completo.',
        limite_cuenta_hora: LEER,
        limite_cuenta_dia: LEER,
        limite_sitio_dia: LEER,
        limite_sitio_mes: LEER,
        cupo_proveedor: LEER,
        asistente_apagado: LEER,
        asistente_no_disponible: LEER,
        no_configurado: LEER,
        pregunta_desviada: 'Podés corregir tu pregunta y volver a preguntar. Este rechazo no cuenta como consulta.'
    };

    var ETIQUETAS = {
        limite_cuenta_hora: 'Límite alcanzado.',
        limite_cuenta_dia: 'Límite alcanzado.',
        limite_sitio_dia: 'Cupo agotado.',
        limite_sitio_mes: 'Cupo agotado.',
        cupo_proveedor: 'Cupo agotado.',
        asistente_apagado: 'Asistente apagado.',
        asistente_no_disponible: 'Asistente no disponible.',
        pregunta_desviada: 'Pregunta no aceptada.'
    };

    function el(etiqueta, clase, texto) {
        var nodo = document.createElement(etiqueta);
        if (clase) {
            nodo.className = clase;
        }
        if (texto !== undefined && texto !== null) {
            nodo.textContent = String(texto);
        }
        return nodo;
    }

    function vaciar(nodo) {
        while (nodo.firstChild) {
            nodo.removeChild(nodo.firstChild);
        }
    }

    function esEnlaceInterno(valor) {
        return typeof valor === 'string' && valor.charAt(0) === '/' && valor.charAt(1) !== '/';
    }

    function actualizarContador() {
        contador.textContent = campo.value.length + ' de 500 caracteres';
    }

    function mostrarRestantes(valor) {
        if (typeof valor === 'number' && isFinite(valor)) {
            var n = Math.max(0, Math.floor(valor));
            restantes.textContent = 'Te quedan ' + n + (n === 1 ? ' respuesta' : ' respuestas') + ' hoy';
            restantes.hidden = false;
        } else if (valor === null) {
            restantes.textContent = '';
            restantes.hidden = true;
        }
    }

    function limpiarMensajes() {
        vaciar(zonaError);
        errorCampo.hidden = true;
        errorCampo.textContent = '';
        campo.removeAttribute('aria-invalid');
        campo.setAttribute('aria-describedby', 'asistente-ayuda asistente-contador');
    }

    function errorEnCampo(mensaje) {
        errorCampo.textContent = mensaje;
        errorCampo.hidden = false;
        campo.setAttribute('aria-invalid', 'true');
        campo.setAttribute('aria-describedby', 'asistente-error-pregunta asistente-ayuda asistente-contador');
    }

    function mostrarError(mensaje, codigo, extras) {
        vaciar(zonaError);
        var caja = el('div', 'mensaje mensaje-error');
        caja.appendChild(el('span', 'etiqueta', ETIQUETAS[codigo] || 'Error.'));
        caja.appendChild(document.createTextNode(' ' + mensaje));

        if (extras && extras.length) {
            var lista = el('ul', 'lista-errores');
            extras.forEach(function (t) {
                lista.appendChild(el('li', null, t));
            });
            caja.appendChild(lista);
        }

        var ayuda = AYUDAS[codigo];
        if (ayuda === 'recargar') {
            var b = el('button', 'boton boton-secundario', 'Recargar la página');
            b.type = 'button';
            b.addEventListener('click', function () {
                window.location.reload();
            });
            caja.appendChild(el('p', 'acciones')).appendChild(b);
        } else if (ayuda === 'ingresar' && esEnlaceInterno(urlIngreso)) {
            var a1 = el('a', null, 'Ingresar');
            a1.href = urlIngreso;
            caja.appendChild(el('p')).appendChild(a1);
        } else if (ayuda === 'consentir' && esEnlaceInterno(urlConsentimiento)) {
            var a2 = el('a', null, 'Leer y aceptar cómo se envía mi pregunta');
            a2.href = urlConsentimiento;
            caja.appendChild(el('p')).appendChild(a2);
        } else if (ayuda && ayuda !== 'ingresar' && ayuda !== 'consentir') {
            caja.appendChild(el('p', 'ayuda-error', ayuda));
        }
        zonaError.appendChild(caja);
    }

    function mostrarCorte() {
        vaciar(zonaError);
        var caja = el('div', 'mensaje mensaje-aviso');
        caja.appendChild(el('span', 'etiqueta etiqueta-aviso', 'Sin respuesta todavía.'));
        caja.appendChild(document.createTextNode(' ' + MENSAJE_CORTE));
        caja.appendChild(el('p', 'ayuda-error', NOTA_CORTE));
        zonaError.appendChild(caja);
    }

    function cajaCita(cita) {
        var caja = el('article', 'cita');
        var numero = cita.articulo;
        caja.appendChild(el('h4', null, 'Artículo ' + numero + ', versión ' + cita.reglamento_version + ': ' + cita.titulo));
        caja.appendChild(el('p', 'cita-texto', cita.texto_literal));

        var destino = null;
        if (cita.reglamento_version === versionPagina && document.getElementById('articulo-' + numero)) {
            destino = '#articulo-' + numero; // el artículo está en esta misma página
        } else if (esEnlaceInterno(cita.enlace)) {
            destino = cita.enlace;
        }
        if (destino) {
            var enlace = el('a', null, 'Ver el artículo ' + numero + ' en el reglamento');
            enlace.href = destino;
            caja.appendChild(el('p', 'cita-enlace')).appendChild(enlace);
        }
        return caja;
    }

    function mostrarResultado(d) {
        vaciar(zonaResultado);
        var caja = el('div', 'respuesta');

        if (d.repetida === true) {
            caja.appendChild(el('p', 'ayuda', 'Este es el resultado de tu consulta anterior: ya estaba resuelta y no se hizo una consulta nueva.'));
        }

        if (d.tipo === 'respuesta_con_cita' && typeof d.texto === 'string' && Array.isArray(d.citas) && d.citas.length > 0) {
            var ia = el('div', 'respuesta-ia');
            ia.appendChild(el('h3', null, 'Respuesta del asistente (generada por IA)'));
            ia.appendChild(el('p', null, d.texto));
            caja.appendChild(ia);

            var literal = el('div', 'respuesta-literal');
            literal.appendChild(el('h3', null, 'Artículos del reglamento citados (texto literal)'));
            d.citas.forEach(function (c) {
                literal.appendChild(cajaCita(c));
            });
            caja.appendChild(literal);
        } else if (d.tipo === 'no_se' && typeof d.texto === 'string') {
            var ns = el('div', 'respuesta-ia respuesta-sin');
            ns.appendChild(el('h3', null, 'Sin respuesta en el reglamento'));
            ns.appendChild(el('p', null, d.texto));
            caja.appendChild(ns);
        } else if (d.tipo === 'no_verificada' && typeof d.texto === 'string') {
            var nv = el('div', 'respuesta-ia respuesta-sin');
            nv.appendChild(el('h3', null, 'Respuesta no verificada'));
            nv.appendChild(el('p', null, d.texto));
            caja.appendChild(nv);
        } else {
            mostrarError(MENSAJES_PROPIOS.desconocida, 'desconocida');
            return;
        }

        caja.appendChild(el('p', 'aviso-ia', 'Respuesta generada por IA. Puede equivocarse: verificá con los artículos.'));
        zonaResultado.appendChild(caja);
    }

    // Respuestas guardadas: mismo formato que resources/views/asistente/guardadas.blade.php. Todo con textContent.
    function nombreModelo(modelo) {
        return typeof modelo === 'string' && modelo.indexOf('gemma-4') !== -1 ? 'Gemma 4' : String(modelo);
    }

    function detalleGuardada(r) {
        var detalle = el('details', 'guardada');
        detalle.appendChild(el('summary', null, r.pregunta));

        var cuerpo = el('div', 'guardada-cuerpo');
        cuerpo.appendChild(el('p')).appendChild(el('span', 'etiqueta etiqueta-aviso', 'Respuesta guardada'));
        cuerpo.appendChild(el('div', 'respuesta-ia')).appendChild(el('p', null, r.respuesta));
        cuerpo.appendChild(el('p', 'ayuda',
            'Fecha: ' + r.generada_en + '. Modelo: ' + nombreModelo(r.modelo) + '. Reglamento versión ' + r.reglamento_version + '.'));

        (Array.isArray(r.citas) ? r.citas : []).forEach(function (c) {
            cuerpo.appendChild(cajaCita(c));
        });

        cuerpo.appendChild(el('p', 'aviso-ia', 'Respuesta generada por IA. Puede equivocarse: verificá con los artículos.'));
        detalle.appendChild(cuerpo);
        return detalle;
    }

    // Devuelve la sección "Respuestas guardadas" o null si no hay ninguna válida.
    function seccionGuardadas(cuerpo) {
        var lista = (Array.isArray(cuerpo.respuestas_guardadas) ? cuerpo.respuestas_guardadas : []).filter(function (r) {
            return r && typeof r.pregunta === 'string' && typeof r.respuesta === 'string';
        });
        if (lista.length === 0) {
            return null;
        }
        var seccion = el('section', 'guardadas');
        seccion.setAttribute('aria-labelledby', 'guardadas-titulo-js');
        var titulo = el('h3', null, 'Respuestas guardadas');
        titulo.id = 'guardadas-titulo-js';
        seccion.appendChild(titulo);
        seccion.appendChild(el('p', 'ayuda', 'No son respuestas del momento: se generaron antes con IA y se revisaron.'));
        lista.forEach(function (r) {
            seccion.appendChild(detalleGuardada(r));
        });
        return seccion;
    }

    // 504, 502 y 503 cupo_proveedor con lista: el formulario se queda; la sección va dentro de la región del error (se anuncia con él).
    var CODIGOS_CON_GUARDADAS = ['tiempo_agotado', 'proveedor_error', 'cupo_proveedor', 'respuesta_invalida'];

    // 503 asistente_apagado o asistente_no_disponible: el formulario se reemplaza por el aviso y la lista.
    function mostrarNoDisponible(cuerpo, mensaje, codigo) {
        form.hidden = true;
        notaEspera.hidden = true;
        restantes.hidden = true;
        vaciar(zonaResultado);
        mostrarError(mensaje, codigo);

        var seccion = seccionGuardadas(cuerpo);
        if (seccion) {
            zonaResultado.appendChild(seccion);
        }

        // El botón Preguntar ya no está: el foco va al aviso.
        zonaError.tabIndex = -1;
        zonaError.focus();
    }

    function esperando(si) {
        enviando = si;
        botonEnviar.disabled = si;
        campo.readOnly = si;
        if (selectorModo) {
            selectorModo.disabled = si;
        }
        form.setAttribute('aria-busy', si ? 'true' : 'false');
        botonDetener.hidden = !si;
        notaEspera.hidden = !si;
        estado.textContent = si ? 'Consultando…' : '';
        if (si) {
            botonDetener.focus();
        } else {
            botonEnviar.focus();
        }
    }

    function procesar(status, cuerpo, redirigido) {
        if (cuerpo === null) {
            if (status === 419) {
                mostrarError('La página caducó. Volvé a cargar la página.', 'csrf');
            } else if (status === 401 || redirigido) {
                mostrarError('Ingresá a tu cuenta para usar el asistente.', 'sin_sesion');
            } else {
                mostrarError(MENSAJES_PROPIOS.ilegible, 'ilegible');
            }
            return;
        }

        // Si llega clave_siguiente, reemplaza la actual; si no llega, se conserva.
        if (typeof cuerpo.clave_siguiente === 'string' && cuerpo.clave_siguiente !== '') {
            clave = cuerpo.clave_siguiente;
        }

        if (status >= 200 && status < 300 && typeof cuerpo.tipo === 'string') {
            if ('restantes_hoy' in cuerpo) {
                mostrarRestantes(cuerpo.restantes_hoy);
            }
            mostrarResultado(cuerpo);
            return;
        }

        var mensaje = typeof cuerpo.mensaje === 'string' ? cuerpo.mensaje : MENSAJES_PROPIOS.desconocida;
        var codigo = typeof cuerpo.codigo === 'string' ? cuerpo.codigo : '';
        var extras = [];

        if (status === 503 && (codigo === 'asistente_apagado' || codigo === 'asistente_no_disponible')) {
            mostrarNoDisponible(cuerpo, mensaje, codigo);
            return;
        }

        if (status === 422 && codigo === 'pregunta_desviada') {
            // La pregunta queda en el campo y la clave no cambia (no llega clave_siguiente).
            mostrarError(mensaje, codigo);
            campo.focus();
            return;
        }

        if (cuerpo.campos && typeof cuerpo.campos === 'object') {
            if (typeof cuerpo.campos.pregunta === 'string') {
                errorEnCampo(cuerpo.campos.pregunta);
            }
            ['torneo', 'clave_idempotencia', 'modo'].forEach(function (nombre) {
                if (typeof cuerpo.campos[nombre] === 'string') {
                    extras.push(cuerpo.campos[nombre]);
                }
            });
        }
        mostrarError(mensaje, codigo, extras);

        if ((status === 504 || status === 502 || status === 503) && CODIGOS_CON_GUARDADAS.indexOf(codigo) !== -1) {
            var guardadas = seccionGuardadas(cuerpo);
            if (guardadas) {
                zonaError.appendChild(guardadas);
            }
        }
    }

    function enviar() {
        if (enviando) {
            return;
        }
        limpiarMensajes();

        var pregunta = campo.value;
        if (pregunta.trim().length < 3 || pregunta.length > 500) {
            errorEnCampo(MENSAJE_LARGO);
            campo.focus();
            return;
        }

        vaciar(zonaResultado);

        var datos = { pregunta: pregunta, torneo: torneo, clave_idempotencia: clave };
        if (selectorModo && selectorModo.value !== '') {
            datos.modo = selectorModo.value;
        }

        controlador = new AbortController();
        var temporizador = window.setTimeout(function () {
            controlador.abort();
        }, ESPERA_MS);

        esperando(true);

        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(datos),
            signal: controlador.signal
        }).then(function (respuesta) {
            var status = respuesta.status;
            var redirigido = respuesta.redirected === true;
            return respuesta.text().then(function (texto) {
                var cuerpo = null;
                try {
                    var tmp = JSON.parse(texto);
                    cuerpo = tmp && typeof tmp === 'object' ? tmp : null;
                } catch (e) {
                    cuerpo = null;
                }
                window.clearTimeout(temporizador);
                esperando(false);
                procesar(status, cuerpo, redirigido);
            });
        }).catch(function (error) {
            window.clearTimeout(temporizador);
            esperando(false);
            if (error && error.name === 'AbortError') {
                mostrarCorte();
            } else {
                mostrarError(MENSAJES_PROPIOS.red, 'red');
            }
        });
    }

    form.hidden = false;
    actualizarContador();
    campo.addEventListener('input', actualizarContador);

    form.addEventListener('submit', function (evento) {
        evento.preventDefault();
        enviar();
    });

    botonDetener.addEventListener('click', function () {
        if (controlador) {
            controlador.abort();
        }
    });
})();
