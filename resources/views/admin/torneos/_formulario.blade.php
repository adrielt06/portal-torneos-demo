{{--
    Campos comunes de crear y editar torneo (R-PA-03 / R-PA-05). Sin JavaScript.
    Variables:
      $accion              URL del POST
      $valores             array con los valores a mostrar: nombre, disciplina, descripcion, fecha_inicio (AAAA-MM-DD),
                           titulares_por_equipo, permite_suplente (bool), cupo_equipos (texto o ''), cierre_inscripcion (AAAA-MM-DDTHH:MM o '')
      $error               null o ['codigo','mensaje'] (el aviso de error ya lo dibuja la página que incluye este partial, con id="error-pagina")
      $claveEnvio          (solo al crear) UUID v4 nuevo
      $soloLectura         bool: campos deshabilitados y sin botón de guardar
      $estructuraBloqueada bool: titulares y suplente bloqueados porque ya hay inscripciones
      $textoBoton          texto del botón
    Todo texto sale escapado con {{ }}.
--}}
@php
    $soloLectura = $soloLectura ?? false;
    $estructuraBloqueada = $estructuraBloqueada ?? false;
    $codigoError = $error['codigo'] ?? null;
    $campoConError = [
        'nombre_invalido' => 'nombre',
        'disciplina_invalida' => 'disciplina',
        'descripcion_invalida' => 'descripcion',
        'fecha_invalida' => 'fecha_inicio',
        'titulares_invalido' => 'titulares_por_equipo',
        'suplente_no_permitido' => 'permite_suplente',
        'cupo_invalido' => 'cupo_equipos',
        'cupo_menor_a_inscriptos' => 'cupo_equipos',
        'cierre_invalido' => 'cierre_inscripcion',
        'cierre_posterior_al_inicio' => 'cierre_inscripcion',
        'estructura_bloqueada' => 'titulares_por_equipo',
    ][$codigoError] ?? null;
    // El campo con error se marca y se asocia al mensaje de la página (id="error-pagina").
    $invalido = fn (string $campo) => $campoConError === $campo ? 'true' : 'false';
    $describe = fn (string $campo, string $ids) => ($campoConError === $campo ? 'error-pagina ' : '').$ids;
@endphp

<form method="POST" action="{{ $accion }}" novalidate>
    @csrf
    @isset($claveEnvio)
        <input type="hidden" name="clave_envio" value="{{ $claveEnvio }}">
    @endisset
    @if ($estructuraBloqueada)
        {{-- Los campos bloqueados no se envían: se reenvían los valores guardados para que el servidor vea que no cambian. --}}
        <input type="hidden" name="titulares_por_equipo" value="{{ $valores['titulares_por_equipo'] ?? '' }}">
        @if (! empty($valores['permite_suplente']))
            <input type="hidden" name="permite_suplente" value="1">
        @endif
    @endif

    <fieldset class="grupo" @disabled($soloLectura)>
        <legend>Datos del torneo</legend>
        <p class="aviso" role="note">Usá nombres inventados. No escribas datos reales.</p>

        <div class="campo">
            <label for="nombre">Nombre (inventado)</label>
            <p class="ayuda" id="nombre-ayuda">De 3 a 80 caracteres: letras, números, espacios y . _ - : ( )</p>
            <input type="text" id="nombre" name="nombre" value="{{ $valores['nombre'] ?? '' }}" maxlength="80" required autocomplete="off"
                   aria-invalid="{{ $invalido('nombre') }}" aria-describedby="{{ $describe('nombre', 'nombre-ayuda') }}">
        </div>

        <div class="campo">
            <label for="disciplina">Disciplina</label>
            <p class="ayuda" id="disciplina-ayuda">De 3 a 60 caracteres: letras, números, espacios y . _ - : ( )</p>
            <input type="text" id="disciplina" name="disciplina" value="{{ $valores['disciplina'] ?? '' }}" maxlength="60" required autocomplete="off"
                   aria-invalid="{{ $invalido('disciplina') }}" aria-describedby="{{ $describe('disciplina', 'disciplina-ayuda') }}">
        </div>

        <div class="campo">
            <label for="descripcion">Descripción</label>
            <p class="ayuda" id="descripcion-ayuda">De 10 a 300 caracteres. Se muestra como texto, sin formato.</p>
            <textarea id="descripcion" name="descripcion" rows="4" maxlength="300" required
                      aria-invalid="{{ $invalido('descripcion') }}" aria-describedby="{{ $describe('descripcion', 'descripcion-ayuda') }}">{{ $valores['descripcion'] ?? '' }}</textarea>
        </div>

        <div class="campo">
            <label for="fecha_inicio">Fecha de inicio (ficticia)</label>
            <p class="ayuda" id="fecha_inicio-ayuda">Tiene que ser posterior a hoy y dentro de los próximos 2 años. Formato AAAA-MM-DD. El torneo empieza a las 00:00 UTC de ese día.</p>
            <input type="date" id="fecha_inicio" name="fecha_inicio" value="{{ $valores['fecha_inicio'] ?? '' }}" required
                   aria-invalid="{{ $invalido('fecha_inicio') }}" aria-describedby="{{ $describe('fecha_inicio', 'fecha_inicio-ayuda') }}">
        </div>
    </fieldset>

    <fieldset class="grupo" @disabled($soloLectura || $estructuraBloqueada)>
        <legend>Equipos</legend>
        @if ($estructuraBloqueada)
            <p class="ayuda" id="estructura-ayuda">No se puede cambiar el tamaño del equipo ni el suplente: el torneo ya tiene inscripciones.</p>
        @endif

        <div class="campo">
            <label for="titulares_por_equipo">Titulares por equipo</label>
            <p class="ayuda" id="titulares-ayuda">Un número de 1 a 10. Con 1, el torneo es individual.</p>
            <input type="number" id="titulares_por_equipo" @unless ($estructuraBloqueada) name="titulares_por_equipo" @endunless value="{{ $valores['titulares_por_equipo'] ?? '' }}" min="1" max="10" step="1" inputmode="numeric" required
                   aria-invalid="{{ $invalido('titulares_por_equipo') }}" aria-describedby="{{ $describe('titulares_por_equipo', 'titulares-ayuda'.($estructuraBloqueada ? ' estructura-ayuda' : '')) }}">
        </div>

        <div class="campo campo-casilla">
            <div class="casilla">
                <input type="checkbox" id="permite_suplente" @unless ($estructuraBloqueada) name="permite_suplente" @endunless value="1" @checked(! empty($valores['permite_suplente']))
                       aria-invalid="{{ $invalido('permite_suplente') }}" aria-describedby="{{ $describe('permite_suplente', 'suplente-ayuda'.($estructuraBloqueada ? ' estructura-ayuda' : '')) }}">
                <label for="permite_suplente">Permite un suplente por equipo</label>
            </div>
            <p class="ayuda" id="suplente-ayuda">Un torneo individual (1 titular) no admite suplente.</p>
        </div>
    </fieldset>

    <fieldset class="grupo" @disabled($soloLectura)>
        <legend>Cupo e inscripciones</legend>

        <div class="campo">
            <label for="cupo_equipos">Cupo de equipos (opcional)</label>
            <p class="ayuda" id="cupo-ayuda">Un número de 1 a 256. Dejalo vacío para no poner cupo.</p>
            <input type="number" id="cupo_equipos" name="cupo_equipos" value="{{ $valores['cupo_equipos'] ?? '' }}" min="1" max="256" step="1" inputmode="numeric"
                   aria-invalid="{{ $invalido('cupo_equipos') }}" aria-describedby="{{ $describe('cupo_equipos', 'cupo-ayuda') }}">
        </div>

        <div class="campo">
            <label for="cierre_inscripcion">Cierre de inscripciones, en UTC (opcional)</label>
            <p class="ayuda" id="cierre-ayuda">Fecha y hora en UTC (hora universal), no en hora de Argentina. Dejalo vacío para no habilitar inscripciones. No puede ser posterior al inicio del torneo. Al crear, tiene que ser futuro.</p>
            <input type="datetime-local" id="cierre_inscripcion" name="cierre_inscripcion" value="{{ $valores['cierre_inscripcion'] ?? '' }}"
                   aria-invalid="{{ $invalido('cierre_inscripcion') }}" aria-describedby="{{ $describe('cierre_inscripcion', 'cierre-ayuda') }}">
        </div>
    </fieldset>

    @unless ($soloLectura)
        <p class="acciones">
            <button type="submit" class="boton">{{ $textoBoton }}</button>
            <a class="boton boton-secundario" href="{{ url('/admin/torneos') }}">Volver a la lista</a>
        </p>
    @endunless
</form>
