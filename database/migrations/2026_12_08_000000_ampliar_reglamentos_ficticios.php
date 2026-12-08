<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ampliación de los reglamentos ficticios de los 4 torneos de ejemplo. Todo es ficticio.
 *
 * Un reglamento publicado no se edita (triggers de la migración 2026_12_02_000000): por eso cada torneo recibe
 * una VERSIÓN NUEVA con el texto completo de todos sus artículos (los temas que se repetían entre la versión
 * anterior y los nuevos están fusionados en un solo artículo). Las versiones anteriores quedan intactas.
 * En una sola transacción, la anterior pasa a vigente = false (único campo que el trigger permite cambiar)
 * y la nueva entra como vigente = true. Los artículos se numeran por su posición (1, 2, 3...).
 *
 * Idempotente: si la versión nueva ya existe, o el torneo no existe, o la versión anterior no es la vigente,
 * no hace nada con ese torneo. Si un reglamento supera los límites (25 artículos, 1.000 caracteres por texto,
 * 2.500 palabras), lanza una excepción y no inserta nada. Nunca borra ni actualiza artículos.
 */
return new class extends Migration
{
    private const MAX_ARTICULOS = 25;

    private const MAX_PALABRAS = 2500;

    public function up(): void
    {
        $especificaciones = $this->especificaciones();

        // Se validan todos antes de tocar la base.
        foreach ($especificaciones as $slug => $spec) {
            $this->validar($slug, $spec['version'], $spec['articulos']);
        }

        DB::transaction(function () use ($especificaciones) {
            foreach ($especificaciones as $slug => $spec) {
                $torneoId = DB::table('torneos')->where('slug', $slug)->value('id');
                if ($torneoId === null) {
                    continue;
                }

                $yaExiste = DB::table('reglamentos')
                    ->where('torneo_id', $torneoId)
                    ->where('version', $spec['version'])
                    ->exists();
                if ($yaExiste) {
                    continue;
                }

                $base = DB::table('reglamentos')
                    ->where('torneo_id', $torneoId)
                    ->where('version', $spec['version'] - 1)
                    ->where('vigente', true)
                    ->first();
                if ($base === null) {
                    continue;
                }

                // Antes de insertar: el índice único parcial admite un solo vigente por torneo.
                DB::table('reglamentos')->where('id', $base->id)->update(['vigente' => false]);

                $reglamentoId = DB::table('reglamentos')->insertGetId([
                    'torneo_id' => $torneoId,
                    'version' => $spec['version'],
                    'vigente' => true,
                    'publicado_en' => '2026-12-08 00:00:00+00',
                    'palabras' => $this->palabras($spec['articulos']),
                ]);

                foreach ($spec['articulos'] as $i => [$titulo, $texto]) {
                    DB::table('articulos')->insert([
                        'reglamento_id' => $reglamentoId,
                        'numero' => $i + 1,
                        'titulo' => $titulo,
                        'texto' => $texto,
                    ]);
                }
            }
        });
    }

    /**
     * Sin acción: los artículos y los reglamentos publicados no se pueden borrar (triggers) y una carga
     * nunca borra datos. En local, las tablas se eliminan con las migraciones que las crean.
     */
    public function down(): void
    {
        //
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $articulos
     */
    private function palabras(array $articulos): int
    {
        $total = 0;
        foreach ($articulos as [$titulo, $texto]) {
            $total += count(preg_split('/\s+/u', trim($titulo.' '.$texto), -1, PREG_SPLIT_NO_EMPTY));
        }

        return $total;
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $articulos
     */
    private function validar(string $slug, int $version, array $articulos): void
    {
        if (count($articulos) < 1 || count($articulos) > self::MAX_ARTICULOS) {
            throw new RuntimeException("El reglamento {$slug} v{$version} debe tener de 1 a ".self::MAX_ARTICULOS.' artículos.');
        }

        if ($this->palabras($articulos) > self::MAX_PALABRAS) {
            throw new RuntimeException("El reglamento {$slug} v{$version} supera las ".self::MAX_PALABRAS.' palabras.');
        }

        foreach ($articulos as [$titulo, $texto]) {
            if (mb_strlen($titulo) > 100 || mb_strlen($texto) > 1000) {
                throw new RuntimeException("Un artículo de {$slug} v{$version} supera el largo permitido.");
            }
        }
    }

    /**
     * Versión nueva por torneo (la siguiente a la vigente actual) y sus artículos completos.
     * Premios sin dinero real; todo ficticio y sin marcas. Las citas a otros artículos son por título.
     *
     * @return array<string, array{version: int, articulos: array<int, array{0: string, 1: string}>}>
     */
    private function especificaciones(): array
    {
        return [
            'copa-shooter-tactico-5v5' => [
                'version' => 2,
                'articulos' => [
                    ['Objeto', 'Este reglamento ficticio rige la Copa de shooter táctico 5 contra 5. Cada serie enfrenta a 2 equipos de 5 jugadores en mapas elegidos por la organización.'],
                    ['Lista del equipo, suplentes y cambios', 'Cada equipo puede anotar hasta 8 personas en su lista: 5 juegan como titulares y hasta 3 quedan como suplentes. Una vez iniciada la copa no se pueden agregar personas a la lista. Los cambios de jugadores solo se hacen entre mapas, con aviso escrito al árbitro al menos 5 minutos antes del inicio del mapa siguiente. Quien sale de un mapa puede volver en uno posterior. Dentro de un mapa solo se admite un cambio si una falla técnica impide seguir jugando a un integrante y el árbitro lo aprueba. Ninguna persona puede integrar la lista de 2 equipos de la copa.'],
                    ['Horarios y calendario', 'La organización publica el calendario de las series en el canal oficial con al menos 72 horas de anticipación, con la fecha y la hora de cada una. Los capitanes confirman la presencia de su equipo en ese canal 15 minutos antes de la hora fijada. Una serie solo cambia de horario si los 2 capitanes lo piden por escrito con 48 horas de anticipación y la organización lo aprueba. La organización también puede mover una serie si el servicio del juego lo exige.'],
                    ['Inicio de la serie y mínimo para jugar', 'La serie comienza cuando están conectados los 10 jugadores, 5 por equipo. Un equipo necesita al menos 4 jugadores conectados para comenzar. Si pasada la hora fijada falta alguno, el árbitro espera hasta 10 minutos. Vencido ese plazo, el equipo que tenga al menos 4 jugadores conectados puede comenzar la serie con 4, y el equipo que no cumple ese mínimo pierde la serie por 2 a 0.'],
                    ['Formato y prórroga', 'Cada serie se juega al mejor de 3 mapas. Un mapa termina cuando un equipo gana 13 rondas. Si un mapa llega a 12 rondas para cada equipo, no rige ese tope: se juegan rondas adicionales y el mapa lo gana el primer equipo que logre una diferencia de 2 rondas. Los equipos intercambian de bando cada 2 rondas adicionales.'],
                    ['Descansos entre mapas', 'Entre un mapa y el siguiente hay un descanso de 5 minutos. Si al terminar el descanso un equipo no está listo, el árbitro espera hasta 3 minutos más; vencido ese plazo, el equipo pierde el mapa por 13 a 0. Los equipos no pueden usar el descanso para cambiar la configuración del juego acordada por la organización.'],
                    ['Pausas tácticas y su abuso', 'Cada equipo puede pedir hasta 2 pausas tácticas por mapa, de 60 segundos cada una, que no se acumulan de un mapa al siguiente. Las pide el capitán, por voz, en la fase de preparación de una ronda. La pausa por problemas de conexión es aparte (artículo Desconexiones y fallas técnicas) y no gasta pausas tácticas. Pedir pausas fuera de esos casos, extenderlas o usarlas para pasar información durante la ronda se sanciona con una advertencia y, si se repite, con la pérdida de la ronda siguiente.'],
                    ['Desconexiones y fallas técnicas', 'Si un jugador se desconecta durante la primera ronda de un mapa y antes de que se haya producido daño entre los equipos, el árbitro reinicia el mapa. Si la desconexión ocurre después, el mapa continúa. Si no se puede determinar si hubo daño, el árbitro restaura la ronda desde el último punto guardado. Cuando un jugador pierde la conexión, su equipo puede pausar el mapa hasta 5 minutos para que vuelva o seguir con 1 jugador menos. Si por desconexiones un equipo queda con menos de 4 jugadores, pierde el mapa en curso. Si hay una caída general del servicio, la organización puede suspender la serie y fijar una nueva fecha, que se avisa con 24 horas de anticipación.'],
                    ['Puntos', 'La serie ganada vale 3 puntos y la serie perdida vale 0 puntos. No hay empates.'],
                    ['Desempates', 'Si 2 equipos empatan en puntos, se compara primero el resultado entre ellos y después la diferencia de rondas. Si 3 o más equipos empatan, se arma una tabla solo con las series jugadas entre ellos y se ordena por puntos de esa tabla, después por diferencia de rondas en esas series y por último por rondas a favor en toda la copa. Si el empate sigue en un puesto que define una clasificación o un premio, se juega 1 mapa de desempate elegido por sorteo.'],
                    ['Resultados y pruebas', 'Al terminar cada serie, los 2 capitanes envían al canal oficial, dentro de los 15 minutos, una captura de pantalla de la tabla final de cada mapa. Si los resultados informados no coinciden, el árbitro decide con esas capturas y, si hace falta, con el registro de la partida. Las capturas deben corresponder a partidas de la copa y no pueden mostrar datos personales. Alterar una captura se considera trampa.'],
                    ['Ausencia y abandono', 'Si un equipo no se presenta a una serie sin avisar antes de la hora fijada, pierde la serie por 2 a 0 y se registra su ausencia; con 2 ausencias sin aviso queda eliminado de la copa. Un equipo que abandona una serie en curso pierde la serie por 2 a 0 y recibe una advertencia. Un equipo que se retira de la copa debe avisar por escrito antes de la hora de su próxima serie: las series pendientes se dan por perdidas por 2 a 0 y los resultados anteriores se mantienen.'],
                    ['Conducta y sanciones', 'La primera falta de conducta en el chat o en la voz recibe una advertencia. La segunda expulsa al jugador del mapa en curso y lo suspende en la serie siguiente. Usar programas externos que den ventaja, aprovechar errores del juego a propósito, jugar con la cuenta de otra persona o perder una serie a propósito se sanciona con la descalificación del jugador y de su equipo, y sus resultados quedan anulados. Los nombres de usuario ofensivos o inapropiados deben corregirse antes de jugar; si no se corrigen dentro de las 24 horas, el jugador no puede participar.'],
                    ['Premios', 'Los premios de la copa son simbólicos y no incluyen dinero. El equipo campeón recibe 1 medalla digital de oro y 100 puntos de ranking ficticios; el subcampeón, 1 medalla de plata y 60 puntos; el tercer puesto, 1 medalla de bronce y 30 puntos. Los premios se otorgan a los titulares y suplentes que jugaron al menos 1 mapa. Un equipo descalificado pierde sus premios y sus puntos.'],
                    ['Reclamos y apelaciones', 'Los reclamos se presentan por escrito al organizador dentro de las 24 horas posteriores a la serie, con capturas de pantalla o el registro de la partida como prueba. La organización responde dentro de las 48 horas. Contra esa respuesta cabe 1 apelación, solo por un error de procedimiento, dentro de las 24 horas siguientes. Mientras se resuelve, se mantiene el resultado informado. La decisión final del organizador no admite nuevos recursos.'],
                    ['Conformidad y casos no previstos', 'Anotarse en la copa implica aceptar este reglamento. Si surge un caso que el reglamento no prevé, la organización decide y publica su aclaración en el canal oficial. Esas aclaraciones valen hacia adelante y no cambian los resultados ya jugados.'],
                ],
            ],
            'liga-futbol-virtual-1v1' => [
                'version' => 3,
                'articulos' => [
                    ['Información general', 'Este reglamento ficticio rige la Liga de fútbol virtual 1 contra 1, un torneo individual de un videojuego de fútbol que se juega en línea, en la plataforma que indica la organización. El cupo es de 16 participantes y cada persona se anota una sola vez.'],
                    ['Formato y desempates', 'Todos juegan contra todos, una vez cada pareja. La victoria vale 3 puntos, el empate vale 1 punto y la derrota vale 0 puntos. Si 2 participantes igualan en puntos, se ubica primero a quien tenga mayor diferencia de goles. Si el empate persiste, se ordena por goles a favor, después por el resultado entre los participantes igualados y, por último, por una partida de desempate que fija la organización. Con 3 o más participantes igualados, el resultado directo se calcula con una tabla formada solo por las partidas entre ellos. La organización puede ajustar el formato si el evento lo requiere.'],
                    ['Fase eliminatoria opcional', 'Si la organización ajusta el formato y agrega una fase eliminatoria, cada cruce se juega a 1 partida. Si termina empatada, se juegan 2 tiempos de prórroga de 2 minutos cada uno y, si el empate sigue, una tanda de 5 penales por participante, seguida de penales de a uno hasta desempatar. La organización publica los cruces con 72 horas de anticipación.'],
                    ['Duración de las partidas', 'Cada partida se juega en 2 tiempos de 6 minutos. La organización publica antes de comenzar la configuración estándar del juego, sin cambios, y nadie puede modificarla por su cuenta.'],
                    ['Cuentas', 'Cada participante juega con su cuenta personal, que es intransferible: está prohibido compartirla o jugar con la cuenta de otra persona. El apodo puede cambiarse hasta 3 días antes del inicio de la liga.'],
                    ['Horarios y calendario', 'La organización publica el calendario en el canal oficial con al menos 72 horas de anticipación. Las partidas se reparten en fechas semanales y cada una tiene hora fijada. Ambos participantes pueden acordar jugarla antes dentro de la misma fecha, avisando por escrito al árbitro. Una partida pendiente al cierre de la fecha solo se juega con autorización de la organización; si no, se aplica el artículo Puntualidad y ausencia del rival.'],
                    ['Puntualidad y ausencia del rival', 'Cada participante debe estar listo 10 minutos antes de la hora fijada. Quien no se presenta a la sala de la partida dentro de los 5 minutos posteriores a la hora fijada pierde la partida. Quien sí está presente puede reclamar la ausencia al árbitro durante los 10 minutos siguientes, con una captura de pantalla de la sala; no se aceptan reclamos fuera de ese plazo. Si ninguno de los 2 se presenta, ambos pierden la partida, suman 0 puntos y el resultado se registra como 0 a 0.'],
                    ['Desconexiones, pausas y reinicios', 'La conexión es responsabilidad de quien juega. Si un participante pierde la conexión durante la partida, tiene 3 minutos para volver; si vuelve, la partida se retoma con el marcador y el tiempo que tenía, y si no vuelve en ese plazo, pierde la partida por 3 a 0. Cada participante puede pedir hasta 3 pausas por partida, de hasta 1 minuto cada una, solo con la pelota fuera de juego y por un motivo justificado, avisando al árbitro; su abuso se sanciona. Las partidas no se rehacen, salvo que ambos participantes acuerden y el árbitro lo apruebe, por ejemplo si la caída ocurre en los primeros 2 minutos y no hubo goles. Si la falla es de la plataforma y afecta a ambos, el árbitro decide cómo continuar.'],
                    ['Derrota por reglamento', 'Cuando una partida se pierde por reglamento, el resultado se registra como 3 a 0 o con la diferencia de goles existente en el momento de la interrupción, si es mayor. Quien gana suma 3 puntos y quien pierde suma 0. Los goles de una derrota por reglamento cuentan para la tabla de posiciones.'],
                    ['Resultados y pruebas', 'Al terminar cada partida, ambos participantes envían al canal oficial, dentro de los 15 minutos, una captura de pantalla del marcador final. Si los resultados no coinciden, el árbitro decide con las capturas y, si hace falta, con el registro de la partida. Las capturas no pueden mostrar datos personales. Informar un resultado falso o alterar una captura es trampa.'],
                    ['Programas externos y trampas', 'Está prohibido usar cualquier programa externo que dé ventaja sobre el rival. Quien lo haga queda descalificado de la liga. También se sanciona con la descalificación y la anulación de los resultados aprovechar errores del juego a propósito, suplantar a otra persona o perder una partida a propósito.'],
                    ['Conducta y sanciones', 'El trato entre participantes y con la organización debe ser respetuoso: está prohibido amenazar o agredir a otras personas. Las sanciones son escalonadas: advertencia, pérdida de la partida y descalificación. La organización evalúa la gravedad de cada caso. Los apodos ofensivos o inapropiados deben corregirse antes de jugar; si no se corrigen dentro de las 24 horas, el participante no puede jugar.'],
                    ['Abandono, retiros y cambios de participantes', 'Quien abandona una partida en curso la pierde por 3 a 0, o con la diferencia de goles existente si es mayor, y recibe una advertencia. Un participante que se retira de la liga debe avisarlo por escrito antes de la hora fijada de su próxima partida: sus partidas pendientes se dan por perdidas por 3 a 0 y los resultados ya jugados se mantienen; retirarse sin aviso se considera falta de conducta. La liga es individual: no hay equipos ni suplentes. Antes del cierre de inscripciones, un participante puede ceder su lugar a otra persona avisando por escrito a la organización; una vez comenzada la liga, el lugar no se cede ni se reemplaza.'],
                    ['Premios', 'Los premios de la liga son simbólicos y no incluyen dinero. Quien termina primero recibe 1 medalla digital de oro y 100 puntos de ranking ficticios; el segundo puesto, 1 medalla de plata y 60 puntos; el tercero, 1 medalla de bronce y 30 puntos. Un participante descalificado pierde sus premios y sus puntos.'],
                    ['Información oficial, reclamos y apelaciones', 'Los resultados y los avisos se publican en los canales oficiales de la liga. Los reclamos se presentan por escrito a la organización dentro de las 24 horas posteriores a la partida, con capturas de pantalla o el registro de la partida como prueba; pasado ese plazo, el resultado queda firme. La organización responde dentro de las 48 horas. Contra esa respuesta cabe 1 apelación, solo por un error de procedimiento, dentro de las 24 horas siguientes. La decisión final del organizador no admite nuevos recursos.'],
                    ['Conformidad', 'Anotarse en la liga implica aceptar este reglamento.'],
                ],
            ],
            'torneo-cartas-digital' => [
                'version' => 2,
                'articulos' => [
                    ['Información general', 'Este reglamento ficticio rige el Torneo de juego de cartas digital, un torneo individual de un juego de cartas coleccionables que se juega en línea, en la plataforma que indica la organización. Cada serie enfrenta a 2 jugadores.'],
                    ['Formato y emparejamientos', 'Cada serie se juega al mejor de 3 partidas y la final, al mejor de 7 partidas. El torneo tiene 5 rondas por sistema suizo. La serie ganada vale 1 punto y la perdida vale 0 puntos. En cada ronda se enfrentan jugadores con el mismo puntaje y no se repite el mismo cruce; los emparejamientos de la primera ronda se hacen por sorteo. Si la cantidad de jugadores es impar, 1 jugador descansa en esa ronda y suma 1 punto; nadie descansa más de 1 vez. La organización puede ajustar el formato si el evento lo requiere.'],
                    ['Orden de juego en la serie', 'En la primera partida de una serie, el jugador que comienza se decide por sorteo en la sala. En las partidas siguientes, quien perdió la partida anterior elige quién empieza. En la final se aplica la misma regla en cada una de las partidas.'],
                    ['Desempates del sistema suizo', 'Si 2 o más jugadores igualan en puntos, se compara primero el resultado entre ellos. Si el empate persiste, se ordena por la suma de puntos de los rivales enfrentados, después por la cantidad de partidas ganadas en todo el torneo y, si todavía hay igualdad en un puesto que define un premio, por sorteo realizado por la organización.'],
                    ['Mazo y cambios entre partidas', 'Cada jugador lleva un mazo de exactamente 30 cartas, con hasta 2 copias de la misma carta. Un mazo que no cumple estas condiciones no puede usarse en la serie. Entre las partidas de una serie, un jugador puede cambiar hasta 3 cartas de su mazo, siempre que el mazo siga cumpliendo esas condiciones.'],
                    ['Turnos y reloj', 'Cada turno dura 60 segundos: si el tiempo se agota, el turno termina de forma automática. Además, cada jugador tiene un reloj de 25 minutos por serie, que corre solo durante su turno; en la final, el reloj es de 40 minutos por jugador. Si el reloj de un jugador se agota, pierde la partida en curso. Las pausas autorizadas por el árbitro detienen el reloj.'],
                    ['Cuentas y cambios de jugadores', 'Cada jugador usa su cuenta personal, que es intransferible: está prohibido compartirla o ceder su uso a otra persona. El apodo puede cambiarse hasta 7 días antes del inicio del torneo. El torneo es individual: no hay suplentes ni reemplazos. Si un jugador no puede continuar, se retira según el artículo Abandono.'],
                    ['Horarios, puntualidad y confirmación de presencia', 'La hora de inicio de cada ronda se publica con al menos 48 horas de anticipación. Cuando la organización publica los emparejamientos en el canal oficial, cada jugador confirma su presencia allí dentro de los 10 minutos siguientes; quien no confirma queda fuera del emparejamiento de esa ronda y se aplica el artículo Ausencia. Cada jugador debe estar listo 10 minutos antes de la hora fijada. La organización dispone de 15 minutos para crear la sala de cada ronda.'],
                    ['Ausencia', 'Quien no está en la sala a los 10 minutos de haber sido creada pierde la serie por 2 a 0 y su rival suma 1 punto. Si ninguno de los 2 se presenta, ambos pierden la serie y suman 0 puntos. Quien se ausenta sin avisar en 2 rondas queda fuera del torneo. El jugador que llegó a tiempo debe enviar una captura de pantalla de la sala como prueba.'],
                    ['Desconexiones, pausas y reinicios', 'La conexión es responsabilidad de quien juega. Si un jugador pierde la conexión, tiene 2 minutos para volver a la partida; si vuelve, la partida continúa en el mismo estado, con el reloj detenido durante la caída, y si no vuelve en ese plazo, pierde la partida en curso. Las pausas solo se piden al árbitro por un motivo justificado, duran hasta 4 minutos y cada jugador puede pedir 1 por serie; abusar de ellas se sanciona. Las partidas no se rehacen, salvo que ambos jugadores acuerden y el árbitro lo apruebe, o que una falla de la plataforma afecte a ambos y no haya pasado el turno 3. Más de 3 desconexiones en una misma serie se consideran abuso.'],
                    ['Resultados y pruebas', 'Al terminar cada serie, el ganador informa el resultado en el canal oficial dentro de los 15 minutos y adjunta una captura de pantalla de la última partida. El perdedor confirma el resultado; si no lo confirma, el árbitro decide con las capturas. Las capturas no pueden mostrar datos personales.'],
                    ['Programas externos y trampas', 'Está prohibido usar cualquier programa externo que dé ventaja sobre el rival. Quien lo haga queda descalificado del torneo. También se sanciona con la descalificación perder una partida a propósito, acordar resultados con otro jugador, informar resultados falsos o jugar con la cuenta de otra persona.'],
                    ['Conducta y sanciones', 'El trato entre jugadores y con la organización debe ser respetuoso: está prohibido amenazar o agredir a otras personas, insultar o menospreciar, y alargar el tiempo a propósito. Las sanciones son escalonadas: advertencia, pérdida de la partida y descalificación. La organización evalúa la gravedad de cada caso. Los apodos ofensivos o inapropiados deben corregirse antes de jugar.'],
                    ['Abandono', 'Quien abandona una partida en curso la pierde y recibe una advertencia; si abandona la serie, pierde la serie por 2 a 0. Un jugador que se retira del torneo debe avisarlo por escrito antes de la publicación de la ronda siguiente: sus rivales pendientes reciben 1 punto cada uno y los resultados anteriores se mantienen. Retirarse sin aviso se considera falta de conducta.'],
                    ['Premios', 'Los premios del torneo son simbólicos y no incluyen dinero. Quien termina primero recibe 1 medalla digital de oro y 100 puntos de ranking ficticios; el segundo puesto, 1 medalla de plata y 60 puntos; el tercero, 1 medalla de bronce y 30 puntos. Los puestos se definen con la tabla final y los desempates del sistema suizo. Un jugador descalificado pierde sus premios y sus puntos.'],
                    ['Información oficial, reclamos, apelaciones y conformidad', 'Los resultados y los avisos se publican en los canales oficiales del torneo. Los reclamos se presentan por escrito a la organización dentro de las 24 horas posteriores a la serie; durante una serie, el jugador también puede llamar al árbitro en la sala y adjuntar capturas de pantalla como prueba. La organización responde dentro de las 48 horas. Contra esa respuesta cabe 1 apelación, solo por un error de procedimiento, dentro de las 24 horas siguientes. La decisión final del organizador no admite nuevos recursos. Anotarse en el torneo implica aceptar este reglamento.'],
                ],
            ],
            'duelo-dupla-2v2' => [
                'version' => 2,
                'articulos' => [
                    ['Objeto', 'Este reglamento ficticio rige el Duelo de duplas 2 contra 2, un torneo por equipos de un videojuego de combate que se juega en línea, en la plataforma que indica la organización. Cada serie enfrenta a 2 duplas.'],
                    ['Equipos y cambios de integrantes', 'Cada equipo se anota con 2 titulares: el capitán y 1 integrante más. No hay suplentes y la lista no puede modificarse después de anotarse. Cada persona integra una sola dupla en el torneo. Si un integrante deja el torneo de forma definitiva, la dupla queda eliminada. El capitán puede ceder ese rol al otro integrante avisando por escrito a la organización antes del inicio de una serie.'],
                    ['Formato y finales', 'Cada serie se juega al mejor de 3 combates. Un combate termina cuando una dupla gana 2 rondas. La final se juega al mejor de 5 combates, con la misma regla para cada combate. La organización publica el orden de las series antes de comenzar.'],
                    ['Duración de rondas y combates', 'Cada ronda dura como máximo 3 minutos y cada combate, como máximo 8 minutos en total. Si se agota el tiempo de una ronda, la gana la dupla con más vida restante. Si se agota el tiempo del combate, lo gana la dupla con más rondas y, si hay igualdad, se juega 1 ronda decisiva sin tiempo límite.'],
                    ['Escenarios por descarte', 'Antes de cada serie, la organización publica una lista de 5 escenarios. Las duplas descartan 1 escenario por vez, alternando y empezando la dupla que fija el sorteo, hasta que queda 1 para el primer combate. En los combates siguientes elige el escenario la dupla que ganó el combate anterior, entre los que todavía no se usaron en la serie.'],
                    ['Puntos y desempates', 'La serie ganada vale 3 puntos y la serie perdida vale 0 puntos. No hay empates. Si 2 duplas igualan en puntos, se compara primero el resultado entre ellas y después la diferencia de rondas. Si 3 o más duplas empatan, se arma una tabla solo con las series jugadas entre ellas y se ordena por puntos de esa tabla, después por diferencia de rondas en esas series y por último por rondas a favor en todo el torneo. Si el empate sigue en un puesto que define una clasificación o un premio, se juega 1 combate de desempate en un escenario elegido por sorteo.'],
                    ['Horarios y puntualidad', 'La organización publica el orden y los horarios de las series en el canal oficial con al menos 72 horas de anticipación. El capitán de cada dupla confirma la presencia en ese canal 15 minutos antes de la hora fijada. Una serie solo cambia de horario si los 2 capitanes lo piden por escrito con 48 horas de anticipación y la organización lo aprueba. Cada dupla debe estar lista 10 minutos antes de la hora fijada. Si pasados 5 minutos de la hora fijada falta 1 integrante, la dupla pierde el primer combate. Si falta la dupla completa, se aplica el artículo Ausencia y abandono.'],
                    ['Ausencia y abandono', 'Si pasados 5 minutos de la hora fijada falta la dupla completa, o si no se presenta sin avisar antes de esa hora, pierde la serie por 2 a 0 y se registra su ausencia; con 2 ausencias sin aviso queda eliminada. Una dupla que abandona una serie en curso pierde la serie por 2 a 0 y recibe una advertencia. Una dupla que se retira del torneo debe avisar por escrito antes de la hora de su próxima serie: las series pendientes se dan por perdidas por 2 a 0 y los resultados anteriores se mantienen.'],
                    ['Desconexiones, pausas y problemas técnicos', 'La conexión es responsabilidad de cada integrante. Si 1 integrante pierde la conexión, su dupla tiene 3 minutos para que vuelva; vencido ese plazo, pierde el combate en curso. El tiempo total de espera de una dupla por problemas técnicos no puede superar los 5 minutos por serie, sumando todas las caídas; superado ese total, pierde el combate en curso. Cada dupla puede pedir 1 pausa de 2 minutos por combate, siempre al árbitro. Si hay una caída general del servicio, la organización puede suspender la serie y fijar una nueva fecha, que se avisa con 24 horas de anticipación.'],
                    ['Resultados y pruebas', 'Al terminar cada serie, los 2 capitanes envían al canal oficial, dentro de los 15 minutos, una captura de pantalla del resultado de cada combate. Si los resultados informados no coinciden, el árbitro decide con esas capturas y, si hace falta, con el registro de la partida. Las capturas no pueden mostrar datos personales. Alterar una captura se considera trampa.'],
                    ['Programas externos, trampas y colusión', 'Está prohibido usar cualquier programa externo que dé ventaja sobre las otras duplas. Quien lo haga descalifica a su dupla del torneo. También se sanciona con la descalificación aprovechar errores del juego a propósito, jugar con la cuenta de otra persona, perder un combate a propósito, acordar el resultado con otra dupla o repartirse premios o puntos a cambio de un resultado; en los casos de acuerdo, se descalifica a las 2 duplas.'],
                    ['Conducta y sanciones', 'El trato entre participantes y con la organización debe ser respetuoso: está prohibido amenazar o agredir a otras personas. Las sanciones son escalonadas: advertencia, pérdida del combate y descalificación. La organización evalúa la gravedad de cada caso. Los nombres de usuario ofensivos o inapropiados deben corregirse antes de jugar; si no se corrigen dentro de las 24 horas, el integrante no puede participar.'],
                    ['Premios', 'Los premios del torneo son simbólicos y no incluyen dinero. La dupla campeona recibe 1 medalla digital de oro por integrante y 100 puntos de ranking ficticios por integrante; la subcampeona, 1 medalla de plata y 60 puntos; el tercer puesto, 1 medalla de bronce y 30 puntos. Una dupla descalificada pierde sus premios y sus puntos.'],
                    ['Reclamos, apelaciones y conformidad', 'Los resultados y los avisos se publican en los canales oficiales del torneo. Los reclamos se presentan por escrito a la organización dentro de las 24 horas posteriores a la serie, con capturas de pantalla o el registro de la partida como prueba. La organización responde dentro de las 48 horas. Contra esa respuesta cabe 1 apelación, solo por un error de procedimiento, dentro de las 24 horas siguientes; mientras se resuelve, se mantiene el resultado informado. La decisión final del organizador no admite nuevos recursos. Anotarse en el torneo implica aceptar este reglamento.'],
                ],
            ],
        ];
    }
};
