/* Botón para mostrar u ocultar la contraseña. Sin dependencias.
   Sin este script el campo sigue siendo una contraseña normal: el botón lo crea el script. */
(function () {
    'use strict';

    var campos = document.querySelectorAll('input[type="password"]');

    Array.prototype.forEach.call(campos, function (campo) {
        var envoltorio = document.createElement('div');
        envoltorio.className = 'contrasena-envoltorio';
        campo.parentNode.insertBefore(envoltorio, campo);
        envoltorio.appendChild(campo);

        var boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'boton-ver';
        boton.textContent = 'Mostrar contraseña';
        boton.setAttribute('aria-pressed', 'false');
        boton.setAttribute('aria-controls', campo.id);
        envoltorio.appendChild(boton);

        function poner(visible) {
            campo.type = visible ? 'text' : 'password';
            boton.textContent = visible ? 'Ocultar contraseña' : 'Mostrar contraseña';
            boton.setAttribute('aria-pressed', visible ? 'true' : 'false');
        }

        boton.addEventListener('click', function () { poner(campo.type === 'password'); });

        // Al enviar o volver con "atrás", la contraseña vuelve a quedar oculta.
        if (campo.form) { campo.form.addEventListener('submit', function () { poner(false); }); }
        window.addEventListener('pageshow', function () { poner(false); });
    });
}());
