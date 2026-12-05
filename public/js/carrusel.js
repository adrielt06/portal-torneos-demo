/* Carrusel de torneos destacados. Sin dependencias, sin avance automático.
   Sin este script la fila igual se desliza (scroll-snap) y se recorre con el teclado. */
(function () {
    'use strict';

    var raiz = document.querySelector('[data-carrusel]');
    if (!raiz) { return; }

    var pista = raiz.querySelector('[data-pista]');
    var controles = raiz.querySelector('[data-controles]');
    var puntitos = raiz.querySelector('[data-puntitos]');
    var diapos = pista.children;
    if (diapos.length < 2) { return; }

    var sinMovimiento = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var botones = [];

    function paso() {
        var a = diapos[0].getBoundingClientRect();
        var b = diapos[1].getBoundingClientRect();
        return Math.max(1, b.left - a.left);
    }

    function irA(n) {
        n = Math.max(0, Math.min(diapos.length - 1, n));
        pista.scrollTo({ left: diapos[n].offsetLeft - pista.offsetLeft, behavior: sinMovimiento ? 'auto' : 'smooth' });
    }

    function actual() {
        return Math.round(pista.scrollLeft / paso());
    }

    function marcar() {
        var n = actual();
        botones.forEach(function (b, k) { b.setAttribute('aria-current', k === n ? 'true' : 'false'); });
    }

    for (var i = 0; i < diapos.length; i++) {
        var p = document.createElement('button');
        p.type = 'button';
        p.className = 'puntito';
        p.setAttribute('aria-label', 'Ir al torneo ' + (i + 1));
        p.setAttribute('aria-current', i === 0 ? 'true' : 'false');
        (function (k) { p.addEventListener('click', function () { irA(k); }); })(i);
        puntitos.appendChild(p);
        botones.push(p);
    }

    raiz.querySelector('[data-accion="anterior"]').addEventListener('click', function () { irA(actual() - 1); });
    raiz.querySelector('[data-accion="siguiente"]').addEventListener('click', function () { irA(actual() + 1); });

    var espera;
    pista.addEventListener('scroll', function () {
        clearTimeout(espera);
        espera = setTimeout(marcar, 80);
    });

    pista.addEventListener('keydown', function (e) {
        if (e.target !== pista) { return; }
        if (e.key === 'ArrowRight') { e.preventDefault(); irA(actual() + 1); }
        if (e.key === 'ArrowLeft') { e.preventDefault(); irA(actual() - 1); }
    });

    controles.hidden = false;
    puntitos.hidden = false;
}());
