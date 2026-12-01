#!/bin/sh
# Inicio del contenedor: valida, migra, prepara datos de demostracion y entrega el control a Apache.
# No imprime variables de entorno, no usa "set -x" y no reenvia la salida de artisan
# (puede incluir host, usuario o la URL de la base). Nunca borra ni recrea la base.
set -eu

fail() {
  echo "[inicio] $1" >&2
  exit 1
}

# PORT lo define la plataforma; por defecto 8080 para uso local. Sin privilegios: 1024-65535.
PORT="${PORT:-8080}"
case "$PORT" in
  ''|0*|*[!0-9]*) fail "PORT invalido" ;;
esac
[ "${#PORT}" -le 5 ] || fail "PORT invalido"
{ [ "$PORT" -ge 1024 ] && [ "$PORT" -le 65535 ]; } || fail "PORT fuera de rango (1024-65535)"
export PORT

# Solo se informa el nombre de la variable que falta.
[ -n "${APP_KEY:-}" ] || fail "falta la variable APP_KEY"
[ -n "${DB_URL:-}" ] || fail "falta la variable DB_URL"
# Solo se aceptan valores que Laravel interpreta como apagado. Para Laravel, "off", "no" o un
# valor con espacios activan el modo. Se compara sin transformar el valor.
case "${APP_DEBUG:-}" in
  ''|0|[Ff][Aa][Ll][Ss][Ee]) ;;
  *) fail "APP_DEBUG debe ser false, 0 o estar vacia" ;;
esac

# Espera maxima de conexion a la base (libpq) por intento.
export PGCONNECT_TIMEOUT="${PGCONNECT_TIMEOUT:-10}"

ATTEMPTS=3         # intentos de la migracion (base despertando o arranque simultaneo)
PAUSE=5            # segundos entre intentos
STEP_TIMEOUT=90    # segundos maximos por intento

# Migraciones: la salida se descarta siempre; solo se informa el resultado con mensajes fijos.
attempt=1
while :; do
  if timeout "$STEP_TIMEOUT" php -d memory_limit=128M artisan migrate --force --no-interaction >/dev/null 2>&1; then
    echo "[inicio] migraciones: ok"
    break
  fi
  echo "[inicio] migraciones: fallo el intento $attempt de $ATTEMPTS" >&2
  [ "$attempt" -lt "$ATTEMPTS" ] || fail "migraciones: no se pudieron aplicar; se detiene el inicio"
  attempt=$((attempt + 1))
  sleep "$PAUSE"
done

# Datos de demostracion: un solo intento. Si termina bien, se conserva unicamente la linea JSON
# completa del evento app.arranque (sin depender del orden de los campos); el resto se descarta.
# Un codigo distinto de 0 es una falla inesperada: se informa con un mensaje fijo y el sitio arranca.
if out="$(timeout "$STEP_TIMEOUT" php -d memory_limit=128M artisan demo:preparar --no-interaction 2>&1)"; then
  evento="$(printf '%s\n' "$out" | grep -E '^\{.*"evento" *: *"app\.arranque".*\}$' || true)"
  if [ -n "$evento" ]; then
    printf '%s\n' "$evento"
  else
    echo "[inicio] datos de demostracion: terminado sin evento de arranque"
  fi
else
  echo "[inicio] datos de demostracion: fallo inesperado; el sitio arranca igual" >&2
fi
unset out evento

# exec: Apache pasa a ser el proceso principal y recibe las senales de parada.
exec apache2-foreground
