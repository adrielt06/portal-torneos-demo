/* Botón con ícono para mostrar u ocultar la contraseña. Sin dependencias.
   Sin este script el campo sigue siendo una contraseña normal: el botón lo crea el script.
   El estado se informa solo con el cambio de nombre ("Mostrar" a "Ocultar"); el ícono es decorativo. */
(function () {
    'use strict';

    var SVG = 'http://www.w3.org/2000/svg';
    var campos = document.querySelectorAll('input[type="password"]');

    Array.prototype.forEach.call(campos, function (campo) {
        var repeticion = campo.id === 'contrasena_confirmation';
        var textos = {
            mostrar: repeticion ? 'Mostrar la repetición de la contraseña' : 'Mostrar contraseña',
            ocultar: repeticion ? 'Ocultar la repetición de la contraseña' : 'Ocultar contraseña'
        };

        var envoltorio = document.createElement('div');
        envoltorio.className = 'contrasena-envoltorio';
        campo.parentNode.insertBefore(envoltorio, campo);
        envoltorio.appendChild(campo);

        var contenedor = document.createElement('span');
        contenedor.className = 'con-tip tip-der';

        var boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'btn-icono btn-icono-secundario';
        boton.setAttribute('aria-controls', campo.id);

        var svg = document.createElementNS(SVG, 'svg');
        svg.setAttribute('class', 'icono');
        svg.setAttribute('width', '22');
        svg.setAttribute('height', '22');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        var uso = document.createElementNS(SVG, 'use');
        svg.appendChild(uso);

        var nombre = document.createElement('span');
        nombre.className = 'solo-lectores';

        var tip = document.createElement('span');
        tip.className = 'tip';
        tip.setAttribute('aria-hidden', 'true');

        boton.appendChild(svg);
        boton.appendChild(nombre);
        contenedor.appendChild(boton);
        contenedor.appendChild(tip);
        envoltorio.appendChild(contenedor);

        function poner(visible) {
            campo.type = visible ? 'text' : 'password';
            uso.setAttribute('href', visible ? '#i-ojo-tachado' : '#i-ojo');
            nombre.textContent = visible ? textos.ocultar : textos.mostrar;
            // La explicación visible es corta: "Mostrar contraseña" / "Ocultar contraseña".
            tip.textContent = visible ? 'Ocultar contraseña' : 'Mostrar contraseña';
        }

        poner(false);

        boton.addEventListener('click', function () { poner(campo.type === 'password'); });

        // Al enviar o volver con "atrás", la contraseña vuelve a quedar oculta.
        if (campo.form) { campo.form.addEventListener('submit', function () { poner(false); }); }
        window.addEventListener('pageshow', function () { poner(false); });
    });
}());
