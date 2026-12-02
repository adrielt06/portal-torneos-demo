<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Consentimiento, cerrojo de reservas y consultas del asistente
     * (contrato reglamentos-y-asistente, secciones 3, 4.2, 6, 7 y 11).
     * Nunca se guarda el texto de la pregunta: solo su HMAC y su largo.
     */
    public function up(): void
    {
        Schema::create('consentimientos_asistente', function (Blueprint $table) {
            $table->id();
            // Si se borra la cuenta, se borra su constancia.
            $table->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            $table->string('version', 20);
            $table->timestampTz('aceptado_en')->useCurrent();

            // Aceptar dos veces la misma versión no duplica (idempotente). Sirve también para
            // "¿tiene consentimiento vigente?": buscar (usuario_id, version).
            $table->unique(['usuario_id', 'version']);
        });

        DB::statement("ALTER TABLE consentimientos_asistente ADD CONSTRAINT consentimientos_asistente_version_check CHECK (btrim(version) <> '')");

        // Cerrojo de las reservas: una sola fila (id = 1). Ver el comentario de uso más abajo.
        Schema::create('asistente_cerrojo', function (Blueprint $table) {
            $table->smallInteger('id')->primary();
        });
        DB::statement('ALTER TABLE asistente_cerrojo ADD CONSTRAINT asistente_cerrojo_una_fila_check CHECK (id = 1)');
        // Estructural (no es un dato de ejemplo): la fila tiene que existir para poder bloquearla.
        DB::statement('INSERT INTO asistente_cerrojo (id) VALUES (1) ON CONFLICT (id) DO NOTHING');

        Schema::create('consultas_asistente', function (Blueprint $table) {
            $table->id();
            // Única: una clave identifica una consulta (doble clic, reintentos del navegador).
            $table->uuid('clave_idempotencia')->unique();
            // Si se borra la cuenta, la fila se conserva (sigue contando en los topes del sitio).
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            // Las claves foráneas de torneo y reglamento se definen abajo (compuesta).
            $table->unsignedBigInteger('torneo_id');
            $table->unsignedBigInteger('reglamento_id');
            // HMAC-SHA256 en hexadecimal (64 caracteres). Nunca la pregunta.
            $table->string('pregunta_hmac', 64);
            $table->smallInteger('pregunta_largo');
            $table->string('estado', 30);
            $table->string('categoria_error', 30)->nullable();
            $table->string('motivo_validacion', 30)->nullable();
            // Lista de 1 a 3 enteros; solo en respuesta_con_cita.
            $table->jsonb('articulos_citados')->nullable();
            $table->string('modo', 1);
            // Respuesta validada que se mostró (hasta 400 caracteres); solo en respuesta_con_cita.
            $table->string('respuesta_texto', 400)->nullable();
            $table->smallInteger('llamadas_enviadas')->default(1);
            $table->smallInteger('http')->nullable();
            $table->integer('ms')->nullable();
            $table->string('forma_respuesta', 10)->nullable();
            $table->string('finish_reason', 20)->nullable();
            // Nulos significan "no informado"; nunca se estiman ni se reemplazan por 0.
            $table->integer('tokens_entrada')->nullable();
            $table->integer('tokens_salida')->nullable();
            $table->integer('tokens_total')->nullable();
            $table->integer('tokens_razonamiento')->nullable();
            $table->integer('neuronas')->nullable();
            // Hora de reserva, UTC. Por defecto la del reloj de la base; el backend puede fijarla
            // con su reloj para que las ventanas y la antigüedad de la reserva usen la misma fuente.
            $table->timestampTz('creada_en')->useCurrent();
            $table->timestampTz('terminada_en')->nullable();
        });

        // El reglamento tiene que ser del torneo indicado (no se puede mezclar).
        DB::statement('ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_reglamento_fk FOREIGN KEY (reglamento_id, torneo_id) REFERENCES reglamentos (id, torneo_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_torneo_fk FOREIGN KEY (torneo_id) REFERENCES torneos (id) ON DELETE RESTRICT');

        DB::statement("ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_estado_check CHECK (estado IN ('reservada', 'respuesta_con_cita', 'no_se', 'no_verificada', 'error'))");
        DB::statement("ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_categoria_error_check CHECK (categoria_error IS NULL OR categoria_error IN ('timeout', 'conexion', 'clave', 'limite_cloudflare', 'json_mode_no_cumplido', 'http_4xx', 'http_5xx', 'respuesta_invalida'))");
        DB::statement("ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_motivo_check CHECK (motivo_validacion IS NULL OR motivo_validacion IN ('esquema', 'citas_invalidas', 'cita_inexistente', 'cifra_no_respaldada'))");
        DB::statement("ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_modo_check CHECK (modo IN ('A', 'B', 'C'))");
        DB::statement("ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_pregunta_hmac_check CHECK (pregunta_hmac ~ '^[0-9a-f]{64}$')");
        DB::statement('ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_pregunta_largo_check CHECK (pregunta_largo BETWEEN 3 AND 500)');
        DB::statement('ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_llamadas_check CHECK (llamadas_enviadas BETWEEN 1 AND 2)');
        DB::statement('ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_http_check CHECK (http IS NULL OR http BETWEEN 100 AND 599)');
        DB::statement('ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_ms_check CHECK (ms IS NULL OR ms >= 0)');
        DB::statement('ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_tokens_check CHECK ((tokens_entrada IS NULL OR tokens_entrada >= 0) AND (tokens_salida IS NULL OR tokens_salida >= 0) AND (tokens_total IS NULL OR tokens_total >= 0) AND (tokens_razonamiento IS NULL OR tokens_razonamiento >= 0) AND (neuronas IS NULL OR neuronas >= 0))');
        DB::statement("ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_forma_respuesta_check CHECK (forma_respuesta IS NULL OR forma_respuesta IN ('raiz', 'result', 'ninguna'))");
        DB::statement("ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_finish_reason_check CHECK (finish_reason IS NULL OR finish_reason IN ('stop', 'length', 'tool_calls', 'content_filter', 'function_call', 'otro'))");
        // Reservada: sin hora de fin. Cualquier otro estado: con hora de fin.
        DB::statement("ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_terminada_en_check CHECK ((estado = 'reservada') = (terminada_en IS NULL))");
        // Hay categoría de error si y solo si el estado es error.
        DB::statement("ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_error_check CHECK ((estado = 'error') = (categoria_error IS NOT NULL))");
        // El texto del modelo y las citas se guardan solo en respuesta_con_cita (y siempre ahí).
        DB::statement("ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_respuesta_check CHECK ((estado = 'respuesta_con_cita') = (respuesta_texto IS NOT NULL) AND (estado = 'respuesta_con_cita') = (articulos_citados IS NOT NULL))");
        DB::statement("ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_articulos_citados_check CHECK (articulos_citados IS NULL OR (jsonb_typeof(articulos_citados) = 'array' AND jsonb_array_length(articulos_citados) BETWEEN 1 AND 3))");
        DB::statement("ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_motivo_estado_check CHECK (motivo_validacion IS NULL OR estado IN ('no_verificada', 'error'))");

        // Índices de los contadores. Los topes se cuentan siempre desde esta tabla (ver el comentario
        // de uso al final del archivo).
        //
        // 1) (usuario_id, creada_en): tope por hora de la cuenta (todas las filas de la cuenta en la hora)
        //    y tope por día de la cuenta (filas con estado respondido en el día). Es un rango por cuenta:
        //    pocas filas, sin recorrer la tabla.
        DB::statement('CREATE INDEX consultas_asistente_usuario_creada_idx ON consultas_asistente (usuario_id, creada_en)');
        // 2) creada_en con llamadas_enviadas incluida: suma del sitio por día y por mes
        //    (SUM(llamadas_enviadas) desde el inicio de la ventana) leída solo del índice.
        DB::statement('CREATE INDEX consultas_asistente_creada_idx ON consultas_asistente (creada_en) INCLUDE (llamadas_enviadas)');
        // 3) Parcial sobre las reservadas: buscar si hay una consulta en curso en el sitio
        //    (reservada de menos de 60 s) sin mirar el resto. Casi siempre tiene 0 o 1 fila.
        DB::statement("CREATE INDEX consultas_asistente_reservadas_idx ON consultas_asistente (creada_en) WHERE estado = 'reservada'");
        // 4) La clave de idempotencia ya tiene índice único (buscar la consulta repetida).
        // 5) reglamento_id: la clave foránea compuesta lo usa al borrar o cambiar reglamentos (raro).
        DB::statement('CREATE INDEX consultas_asistente_reglamento_idx ON consultas_asistente (reglamento_id, torneo_id)');
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        Schema::dropIfExists('consultas_asistente');
        Schema::dropIfExists('asistente_cerrojo');
        Schema::dropIfExists('consentimientos_asistente');
    }

    /*
     * CÓMO USAR EL CERROJO Y CÓMO SE CUENTA CADA TOPE (para `backend`)
     *
     * Reserva (contrato 4.2, paso 8), todo en UNA transacción corta:
     *   1. BEGIN
     *   2. SELECT id FROM asistente_cerrojo WHERE id = 1 FOR UPDATE   <- PRIMERA sentencia
     *      Es la única fila que se bloquea. Serializa todas las reservas del sitio. Se toma antes de
     *      leer cualquier otra cosa y no se bloquea ninguna otra fila (ni de users ni de consultas),
     *      por lo que no hay orden entre varios bloqueos ni interbloqueos posibles.
     *   3. Buscar por clave_idempotencia; buscar reservada en curso; contar topes; INSERT de la fila.
     *   4. COMMIT (suelta el cerrojo). Recién después se llama a Cloudflare.
     * Nunca llamar a la IA con la transacción abierta ni con el cerrojo tomado.
     * El reintento de conexión (contrato 9.2) repite: BEGIN, mismo SELECT ... FOR UPDATE, revisar
     * topes del sitio, UPDATE consultas_asistente SET llamadas_enviadas = 2 WHERE id = ?, COMMIT.
     * El cierre de la consulta (paso 12) es otro UPDATE de la misma fila (sin cerrojo).
     *
     * Topes (ventanas UTC fijas; el backend calcula inicio y fin y los pasa como parámetros):
     *   - Cuenta por hora, TODOS los intentos:
     *       COUNT(*) WHERE usuario_id = :u AND creada_en >= :inicio_hora AND creada_en < :fin_hora
     *   - Cuenta por día, SOLO respondidas:
     *       COUNT(*) WHERE usuario_id = :u AND creada_en >= :inicio_dia AND creada_en < :fin_dia
     *                AND estado IN ('respuesta_con_cita', 'no_se', 'no_verificada')
     *   - Sitio por día, toda llamada enviada:
     *       COALESCE(SUM(llamadas_enviadas), 0) WHERE creada_en >= :inicio_dia AND creada_en < :fin_dia
     *   - Sitio por mes: igual con el inicio y el fin del mes.
     *   Las filas 'reservada' e 'error' cuentan en la hora y en el sitio; las interrumpidas (reservada
     *   vieja) siguen contando. Una fila pertenece al día y al mes de su creada_en: un reintento que
     *   cruza la medianoche UTC se cuenta en el día de la reserva (se cuenta de más, nunca de menos
     *   en el día de origen). Se cuenta la fila nueva ya insertada (llamadas_enviadas = 1) o se
     *   compara antes de insertar con "contados + 1 > tope"; lo decide backend, siempre bajo el cerrojo.
     *   Consulta en curso en el sitio:
     *       EXISTS (... WHERE estado = 'reservada' AND creada_en > :ahora - interval '60 seconds')
     */
};
