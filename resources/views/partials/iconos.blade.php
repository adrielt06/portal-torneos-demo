{{-- Ilustraciones e íconos propios (SVG en línea, sin descargas ni recursos externos). Genéricos: no representan juegos ni organizaciones reales. --}}
<svg class="sprite" width="0" height="0" aria-hidden="true" focusable="false">
  <defs>
    <linearGradient id="g-marca" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FF3D7F"/><stop offset=".5" stop-color="#FF5E5B"/><stop offset="1" stop-color="#FF8A3D"/></linearGradient>
    <linearGradient id="g-shooter" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#22110D"/><stop offset="1" stop-color="#55210F"/></linearGradient>
    <linearGradient id="g-futbol" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#062B2E"/><stop offset="1" stop-color="#0B5160"/></linearGradient>
    <linearGradient id="g-cartas" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#2A0F3D"/><stop offset="1" stop-color="#6B1E73"/></linearGradient>
    <linearGradient id="g-gris" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#1F1A26"/><stop offset="1" stop-color="#372F42"/></linearGradient>
    <radialGradient id="g-brillo" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#FF8A3D" stop-opacity=".55"/><stop offset="1" stop-color="#FF8A3D" stop-opacity="0"/></radialGradient>
    <radialGradient id="g-brillo-v" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#FF3D7F" stop-opacity=".6"/><stop offset="1" stop-color="#FF3D7F" stop-opacity="0"/></radialGradient>
    <pattern id="p-grilla" width="24" height="24" patternUnits="userSpaceOnUse"><path d="M24 0H0V24" fill="none" stroke="#fff" stroke-opacity=".06"/></pattern>
  </defs>

  <symbol id="logo" viewBox="0 0 40 40"><path d="M20 2 35 8v11c0 9-6.4 16.4-15 19-8.6-2.6-15-10-15-19V8z" fill="url(#g-marca)"/><path d="M22 9 13 22h6l-2 9 9-13h-6z" fill="#1A0B12"/></symbol>

  <symbol id="portada-shooter" viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice">
    <rect width="400" height="225" fill="url(#g-shooter)"/><rect width="400" height="225" fill="url(#p-grilla)"/>
    <circle cx="290" cy="112" r="140" fill="url(#g-brillo-v)"/>
    <path d="M-20 225 140 -10h60L40 225z" fill="#fff" fill-opacity=".04"/><path d="M60 225 220 -10h24L84 225z" fill="#FF8A3D" fill-opacity=".08"/>
    <g fill="none" stroke="#FFB3CC" stroke-width="3"><circle cx="290" cy="112" r="62"/><circle cx="290" cy="112" r="34" stroke-opacity=".6"/></g>
    <g stroke="#FF8A3D" stroke-width="4" stroke-linecap="round"><path d="M290 30v40M290 154v40M208 112h40M332 112h40"/></g>
    <circle cx="290" cy="112" r="5" fill="#FF8A3D"/>
    <g fill="#fff" fill-opacity=".9"><rect x="40" y="150" width="14" height="44" rx="3"/><rect x="60" y="138" width="14" height="56" rx="3"/><rect x="80" y="146" width="14" height="48" rx="3"/><rect x="100" y="132" width="14" height="62" rx="3"/><rect x="120" y="152" width="14" height="42" rx="3"/></g>
  </symbol>

  <symbol id="portada-futbol" viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice">
    <rect width="400" height="225" fill="url(#g-futbol)"/>
    <g fill="#fff" fill-opacity=".04"><rect x="0" width="50" height="225"/><rect x="100" width="50" height="225"/><rect x="200" width="50" height="225"/><rect x="300" width="50" height="225"/></g>
    <g fill="none" stroke="#7FF5E3" stroke-opacity=".75" stroke-width="3"><rect x="24" y="22" width="352" height="181" rx="4"/><path d="M200 22v181"/><circle cx="200" cy="112" r="34"/><rect x="24" y="66" width="52" height="92"/><rect x="324" y="66" width="52" height="92"/></g>
    <circle cx="200" cy="112" r="60" fill="url(#g-brillo)"/>
    <circle cx="246" cy="96" r="13" fill="#fff"/><path d="m246 87 6 4-2 7h-8l-2-7z" fill="#0B5160"/>
    <path d="M246 96 C 300 60 330 70 352 104" fill="none" stroke="#FF8A3D" stroke-width="3" stroke-dasharray="6 7" stroke-linecap="round"/>
  </symbol>

  <symbol id="portada-cartas" viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice">
    <rect width="400" height="225" fill="url(#g-cartas)"/><rect width="400" height="225" fill="url(#p-grilla)"/>
    <circle cx="250" cy="120" r="130" fill="url(#g-brillo-v)"/>
    <g transform="translate(250 205)">
      <g transform="rotate(-24)"><rect x="-44" y="-170" width="88" height="124" rx="10" fill="#2A1846" stroke="#FFB3CC" stroke-width="2"/><circle cx="0" cy="-108" r="16" fill="none" stroke="#FFB3CC" stroke-width="3"/></g>
      <g transform="rotate(0)"><rect x="-44" y="-176" width="88" height="124" rx="10" fill="#33205A" stroke="#FF8A3D" stroke-width="2"/><path d="M0-134 18-114 0-94-18-114z" fill="#FF8A3D"/></g>
      <g transform="rotate(24)"><rect x="-44" y="-170" width="88" height="124" rx="10" fill="url(#g-marca)"/><path d="M0-126 16-96H-16z" fill="#1A0B12"/></g>
    </g>
  </symbol>

  <symbol id="portada-general" viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice">
    <rect width="400" height="225" fill="url(#g-gris)"/><rect width="400" height="225" fill="url(#p-grilla)"/>
    <circle cx="200" cy="112" r="120" fill="url(#g-brillo-v)"/>
    <path d="M170 60h60v30c0 20-13 36-30 36s-30-16-30-36zM170 70h-16c0 16 8 24 20 27M230 70h16c0 16-8 24-20 27M200 126v22M178 160h44" fill="none" stroke="#FFB3CC" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
  </symbol>

  <symbol id="portada-vacia" viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice">
    <rect width="400" height="225" fill="url(#g-gris)"/><rect width="400" height="225" fill="url(#p-grilla)"/>
    <g fill="none" stroke="#A3AACB" stroke-opacity=".5" stroke-width="3" stroke-dasharray="8 8"><rect x="150" y="60" width="100" height="110" rx="10"/></g>
    <path d="M178 100h44M178 118h44M178 136h28" stroke="#A3AACB" stroke-opacity=".5" stroke-width="4" stroke-linecap="round"/>
  </symbol>

  <symbol id="arte-heroe" viewBox="0 0 460 380">
    <circle cx="240" cy="190" r="170" fill="url(#g-brillo-v)"/>
    <g class="flota-a"><g transform="translate(18 40) rotate(-8)"><rect width="200" height="118" rx="16" fill="#22110D"/><use href="#portada-shooter" width="200" height="118"/><rect width="200" height="118" rx="16" fill="none" stroke="#372F42" stroke-width="2"/></g></g>
    <g class="flota-b"><g transform="translate(250 22) rotate(7)"><rect width="190" height="112" rx="16" fill="#062B2E"/><use href="#portada-futbol" width="190" height="112"/><rect width="190" height="112" rx="16" fill="none" stroke="#372F42" stroke-width="2"/></g></g>
    <g class="flota-c"><g transform="translate(232 238) rotate(-5)"><rect width="200" height="118" rx="16" fill="#2A0F3D"/><use href="#portada-cartas" width="200" height="118"/><rect width="200" height="118" rx="16" fill="none" stroke="#372F42" stroke-width="2"/></g></g>
    <g class="flota-trofeo"><g transform="translate(120 140)">
      <ellipse cx="80" cy="200" rx="70" ry="10" fill="#000" fill-opacity=".35"/>
      <path d="M30 10h100v40c0 34-22 60-50 60S30 84 30 50z" fill="url(#g-marca)"/>
      <path d="M30 22H8c0 26 12 40 30 44M130 22h22c0 26-12 40-30 44" fill="none" stroke="#FF3D7F" stroke-width="8" stroke-linecap="round"/>
      <rect x="68" y="108" width="24" height="40" fill="#FF5E5B"/>
      <rect x="40" y="148" width="80" height="22" rx="6" fill="#FF8A3D"/>
      <rect x="28" y="170" width="104" height="22" rx="6" fill="#1A1620" stroke="#372F42" stroke-width="2"/>
      <path d="m80 34 7 14 15 2-11 10 3 15-14-7-14 7 3-15-11-10 15-2z" fill="#1A0B12" fill-opacity=".75"/>
    </g></g>
  </symbol>

  <symbol id="arte-ingreso" viewBox="0 0 360 320">
    <circle cx="180" cy="160" r="150" fill="url(#g-brillo-v)"/>
    <path d="M70 150c0-30 22-50 52-50h116c30 0 52 20 52 50l14 70c5 28-22 44-42 28l-38-30H138l-38 30c-20 16-47 0-42-28z" fill="#251F2D" stroke="url(#g-marca)" stroke-width="4"/>
    <path d="M122 150v36M104 168h36" stroke="#FF8A3D" stroke-width="8" stroke-linecap="round"/>
    <circle cx="238" cy="156" r="9" fill="#FF3D7F"/><circle cx="262" cy="176" r="9" fill="#FF8A3D"/><circle cx="214" cy="176" r="9" fill="#FF5E5B"/>
    <g transform="translate(150 20)"><use href="#logo" width="60" height="60"/></g>
  </symbol>

  <symbol id="arte-error" viewBox="0 0 360 300">
    <circle cx="180" cy="150" r="140" fill="url(#g-brillo-v)"/>
    <g fill="none" stroke="#FFB3CC" stroke-width="4" stroke-dasharray="14 10"><circle cx="180" cy="150" r="90"/></g>
    <g stroke="#FF8A3D" stroke-width="6" stroke-linecap="round"><path d="M180 30v40M180 230v40M60 150h40M260 150h40"/></g>
    <text x="180" y="170" text-anchor="middle" font-family="system-ui, sans-serif" font-size="64" font-weight="700" fill="url(#g-marca)">?</text>
  </symbol>

  <symbol id="i-trofeo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 4h8v5a4 4 0 0 1-8 0zM8 6H5a3 3 0 0 0 3 4M16 6h3a3 3 0 0 1-3 4M12 13v4M8 20h8M9 17h6"/></symbol>
  <symbol id="i-mando" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8h12a4 4 0 0 1 4 4l-1 5a2 2 0 0 1-3.4 1L15 16H9l-2.6 2A2 2 0 0 1 3 17l-1-5a4 4 0 0 1 4-4zM7 11v3M5.5 12.5h3M16 12h.01M18 14h.01"/></symbol>
  <symbol id="i-calendario" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 3v4M16 3v4M3 10h18"/></symbol>
  <symbol id="i-libro" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2zM4 21V5M8 7h7"/></symbol>
  <symbol id="i-chispa" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l2.2 6.3L20.5 10l-6.3 2.2L12 18.5l-2.2-6.3L3.5 10l6.3-1.7zM19 15l1 2.5 2.5 1-2.5 1L19 22l-1-2.5-2.5-1 2.5-1z"/></symbol>
  <symbol id="i-escudo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4 6v6c0 5 3.4 8.4 8 9 4.6-.6 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/></symbol>
  <symbol id="i-alerta" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 4 2.6 18a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 4a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01"/></symbol>
  <symbol id="i-error" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/></symbol>
  <symbol id="i-ok" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></symbol>
  <symbol id="i-info" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></symbol>
  <symbol id="i-flecha-izq" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18 9 12l6-6"/></symbol>
  <symbol id="i-reloj" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
  <symbol id="i-usuario" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></symbol>
  <symbol id="i-panel" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="8" height="10" rx="2"/><rect x="13" y="3" width="8" height="6" rx="2"/><rect x="13" y="11" width="8" height="10" rx="2"/><rect x="3" y="15" width="8" height="6" rx="2"/></symbol>
  <symbol id="i-ojo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></symbol>
  <symbol id="i-ojo-tachado" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.6 5.1A10 10 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4M6.5 6.5A17 17 0 0 0 2 12s3.6 7 10 7a9.700 9.700 0 0 0 4.200-1M9.900 9.900a3 3 0 0 0 4.200 4.200M3 3l18 18"/></symbol>
  <symbol id="i-amigo-menos" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M17 11h6"/></symbol>
  <symbol id="i-bloquear" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m5.600 5.600 12.800 12.800"/></symbol>
  <symbol id="i-enviar" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13M22 2l-7 20-4-9-9-4z"/></symbol>
  <symbol id="i-cerrar" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.500" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6 6 18"/></symbol>
  <symbol id="i-amigos" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 4a4 4 0 0 1 0 7.500M18 15a7 7 0 0 1 4 6"/></symbol>
  <symbol id="i-abajo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.500" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></symbol>
  <symbol id="i-encendido"viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v8M6.3 7a8 8 0 1 0 11.4 0"/></symbol>
</svg>
