<?php

declare(strict_types=1);

namespace Enrolamiento;

use Enrolamiento\Interno\Entorno;

/**
 * Verificación y firma de los webhooks de Enrolamiento (guía 7).
 *
 * Cada entrega trae `X-Enrolamiento-Fecha` y `X-Enrolamiento-Firma: sha256=<hex>`, el HMAC-SHA256 de
 * `<X-Enrolamiento-Fecha>.` seguido de los bytes exactos del cuerpo, con el secreto de los webhooks como clave.
 */
final class Webhooks
{
    private const CABECERA_FECHA = 'X-Enrolamiento-Fecha';
    private const CABECERA_FIRMA = 'X-Enrolamiento-Firma';
    private const PREFIJO_FIRMA = 'sha256=';
    private const TOLERANCIA_MS = 300000;
    private const VARIABLE_DEL_SECRETO = 'ENROLAMIENTO_WEBHOOK_SECRETO';
    private const OPCIONES = ['secreto', 'toleranciaMs', 'ahora'];

    /** El BOM de UTF-8 (U+FEFF). */
    private const BOM = "\xEF\xBB\xBF";

    /** Los blancos que se recortan de una cabecera: espacio, `\t`, `\n`, `\r`, NUL, `\v` y `\f`. */
    private const BLANCO = " \t\n\r\0\x0B\f";

    /**
     * `yyyy-MM-ddTHH:mm:ss`, fracción de segundo opcional, con desfase (`-03:00`) o `Z`. El desfase va de `-23:59` a
     * `+23:59`: PHP aceptaría `+24:00`, que `Date.parse` de Node rechaza.
     */
    private const FORMATO_FECHA =
        '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)$/D';

    private function __construct()
    {
    }

    /**
     * Verifica una entrega y devuelve su evento. Primero comprueba la firma y la fecha; solo después lee el cuerpo.
     *
     * Lanza `ErrorDeFirma` si la entrega no pasa (responda con un 4xx y no la procese) y `ErrorDeConfiguracion` si
     * falta el secreto o una opción no es válida.
     *
     * La API puede agregar eventos nuevos. Un evento que esta versión del SDK no conoce se devuelve igual, sin
     * cambios: deje siempre una rama por omisión para un `evento` que no reconozca (respóndale con un 2xx e
     * ignórelo).
     *
     * @param string $cuerpoCrudo El cuerpo tal como llegó, sin parsear: `file_get_contents('php://input')`,
     *     `$request->getContent()` en Laravel y Symfony o `(string) $request->getBody()` en PSR-7. La firma cubre sus
     *     bytes exactos.
     * @param array<mixed>|callable(string): ?string $cabeceras Las de la entrega, sin distinguir mayúsculas:
     *     `getallheaders()`, `$request->headers->all()` de Laravel o Symfony y `getHeaders()` de PSR-7 (de cada
     *     lista se usa el primer valor), `$_SERVER` (`HTTP_X_ENROLAMIENTO_FECHA` y `HTTP_X_ENROLAMIENTO_FIRMA`) o una
     *     función que recibe el nombre de la cabecera y devuelve su valor o `null`.
     * @param array{secreto?: string|null, toleranciaMs?: int|null, ahora?: int|null}|array<string,mixed> $opciones
     *     `secreto` (texto; por omisión, la variable de entorno `ENROLAMIENTO_WEBHOOK_SECRETO`, leída en cada llamada), `toleranciaMs` (entero; la diferencia máxima entre
     *     `X-Enrolamiento-Fecha` y el reloj, hacia atrás o hacia adelante; por omisión 300000, 5 minutos) y `ahora`
     *     (entero; el reloj, en milisegundos desde 1970; por omisión, la hora actual). Se validan al llamar: una
     *     clave desconocida o un valor de otro tipo lanza `ErrorDeConfiguracion`.
     *
     * @return array<string,mixed> El evento decodificado, con su `evento` de texto.
     *
     * @throws ErrorDeFirma
     * @throws ErrorDeConfiguracion
     */
    public static function verificar(
        string $cuerpoCrudo,
        #[\SensitiveParameter] array|callable $cabeceras,
        #[\SensitiveParameter] array $opciones = [],
    ): array {
        [$secreto, $tolerancia, $ahora] = self::validarOpciones($opciones);

        $fecha = self::exigirCabecera($cabeceras, self::CABECERA_FECHA);
        $firma = self::exigirCabecera($cabeceras, self::CABECERA_FIRMA);
        $esperada = self::calcularFirma($secreto, $fecha, $cuerpoCrudo);
        if (!str_starts_with($firma, self::PREFIJO_FIRMA)
            || !hash_equals($esperada, substr($firma, strlen(self::PREFIJO_FIRMA)))) {
            throw new ErrorDeFirma(
                'La cabecera ' . self::CABECERA_FIRMA . ' no corresponde al cuerpo y a ' . self::CABECERA_FECHA
                . ': revise el secreto y que el cuerpo sea el crudo, sin modificar.',
            );
        }
        self::comprobarFecha($fecha, $tolerancia, $ahora);

        return self::leerEvento($cuerpoCrudo);
    }

    /**
     * Firma un cuerpo como lo hace la API, para las pruebas del integrador. Devuelve las dos cabeceras que
     * {@see verificar()} exige. No lee el secreto del entorno.
     *
     * @param string $cuerpo Los bytes exactos que se van a enviar.
     * @param string|null $fecha Por omisión, la hora actual en ISO 8601 y UTC, con milisegundos.
     *
     * @return array{'X-Enrolamiento-Fecha': string, 'X-Enrolamiento-Firma': string}
     *
     * @throws ErrorDeConfiguracion Si el secreto está vacío.
     */
    public static function firmar(string $cuerpo, #[\SensitiveParameter] string $secreto, ?string $fecha = null): array
    {
        if ($secreto === '') {
            throw new ErrorDeConfiguracion('Falta el secreto para firmar el webhook.');
        }
        $fecha ??= (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');

        return [
            self::CABECERA_FECHA => $fecha,
            self::CABECERA_FIRMA => self::PREFIJO_FIRMA . self::calcularFirma($secreto, $fecha, $cuerpo),
        ];
    }

    /**
     * Valida las opciones de {@see verificar()} y devuelve el secreto, la tolerancia y el reloj. Recibe cualquier
     * arreglo, no la forma del `@param` de `verificar()`: quien integra puede pasar otra cosa, y esto es lo que lo
     * detiene.
     *
     * @param array<array-key,mixed> $opciones
     *
     * @return array{0: string, 1: int, 2: int}
     *
     * @throws ErrorDeConfiguracion
     */
    private static function validarOpciones(#[\SensitiveParameter] array $opciones): array
    {
        // Las claves primero: con la errata `secret`, el error nombra la clave y no «falta el secreto» (M6).
        foreach (array_keys($opciones) as $clave) {
            if (!in_array($clave, self::OPCIONES, true)) {
                throw new ErrorDeConfiguracion(sprintf(
                    'Webhooks::verificar: la opción «%s» no existe; las opciones son secreto, toleranciaMs y ahora.',
                    self::paraMensaje((string) $clave),
                ));
            }
        }
        $secreto = self::resolverSecreto($opciones['secreto'] ?? null);
        $tolerancia = $opciones['toleranciaMs'] ?? self::TOLERANCIA_MS;
        if (!is_int($tolerancia) || $tolerancia < 0) {
            throw new ErrorDeConfiguracion('`toleranciaMs` debe ser un entero de milisegundos, mayor o igual a 0.');
        }
        $ahora = $opciones['ahora'] ?? (int) floor(microtime(true) * 1000);
        if (!is_int($ahora)) {
            throw new ErrorDeConfiguracion('`ahora` debe ser un entero de milisegundos desde 1970.');
        }

        return [$secreto, $tolerancia, $ahora];
    }

    /**
     * El secreto de las opciones o, si no viene (o viene `null`), el del entorno. Vacío cuenta como que falta.
     */
    private static function resolverSecreto(#[\SensitiveParameter] mixed $secreto): string
    {
        $secreto ??= Entorno::leer(self::VARIABLE_DEL_SECRETO);
        if ($secreto !== null && !is_string($secreto)) {
            throw new ErrorDeConfiguracion('El secreto de los webhooks debe ser un texto.');
        }
        if ($secreto === null || $secreto === '') {
            throw new ErrorDeConfiguracion(
                "Falta el secreto de los webhooks: páselo en las opciones (['secreto' => …]) o defina "
                . self::VARIABLE_DEL_SECRETO . ' en el entorno.',
            );
        }

        return $secreto;
    }

    /** HMAC-SHA256 de `fecha.cuerpo`, con el secreto como texto UTF-8 (no se decodifica de hexadecimal). */
    private static function calcularFirma(#[\SensitiveParameter] string $secreto, string $fecha, string $cuerpo): string
    {
        $contexto = hash_init('sha256', HASH_HMAC, $secreto);
        hash_update($contexto, $fecha . '.');
        hash_update($contexto, $cuerpo);

        return hash_final($contexto);
    }

    /**
     * @param array<mixed>|callable $cabeceras
     */
    private static function exigirCabecera(#[\SensitiveParameter] array|callable $cabeceras, string $nombre): string
    {
        if (is_array($cabeceras) && !is_callable($cabeceras)) {
            $valor = self::buscarCabecera($cabeceras, $nombre);
        } else {
            $valor = self::llamarFuncionDeCabeceras($cabeceras, $nombre);
        }
        if (is_array($valor)) {
            $valor = $valor === [] ? null : $valor[array_key_first($valor)];
        }
        $texto = is_string($valor) ? trim($valor, self::BLANCO) : '';
        if ($texto === '') {
            throw new ErrorDeFirma("Falta la cabecera {$nombre}: la entrega no viene firmada por Enrolamiento.");
        }

        return $texto;
    }

    /**
     * Llama a la función de cabeceras del integrador. Se convierte en `ErrorDeConfiguracion`, con un mensaje fijo y sin
     * `previous` (guía 5), lo que lance sin ser del SDK: un `ArgumentCountError` o un `TypeError` de una función con
     * otra forma, o su propia excepción. Lo mismo vale si devuelve algo que no es texto, `null` ni una lista. El error
     * original podría traer el secreto o el cuerpo.
     */
    private static function llamarFuncionDeCabeceras(#[\SensitiveParameter] callable $cabeceras, string $nombre): mixed
    {
        $mensaje = 'Webhooks::verificar: la función de cabeceras falló; debe recibir el nombre de la cabecera y '
            . 'devolver su valor o null.';
        try {
            $valor = $cabeceras($nombre);
        } catch (EnrolamientoError $error) {
            throw $error;
        } catch (\Throwable) {
            throw new ErrorDeConfiguracion($mensaje);
        }
        if ($valor !== null && !is_string($valor) && !is_array($valor)) {
            throw new ErrorDeConfiguracion($mensaje);
        }

        return $valor;
    }

    /**
     * Busca `$nombre` sin distinguir mayúsculas y, si no está, su forma en `$_SERVER` (`HTTP_X_ENROLAMIENTO_FIRMA`).
     *
     * @param array<mixed> $cabeceras
     */
    private static function buscarCabecera(#[\SensitiveParameter] array $cabeceras, string $nombre): mixed
    {
        $buscada = strtolower($nombre);
        $deServer = 'HTTP_' . strtoupper(str_replace('-', '_', $nombre));
        $hayDeServer = false;
        $valorDeServer = null;
        foreach ($cabeceras as $clave => $valor) {
            if (!is_string($clave)) {
                continue;
            }
            if (strtolower($clave) === $buscada) {
                return $valor;
            }
            if (!$hayDeServer && $clave === $deServer) {
                $hayDeServer = true;
                $valorDeServer = $valor;
            }
        }

        return $valorDeServer;
    }

    private static function comprobarFecha(string $fecha, int $tolerancia, int $ahora): void
    {
        $instante = self::instante($fecha);
        if ($instante === null) {
            throw new ErrorDeFirma(sprintf(
                'La cabecera %s no es una fecha legible: "%s".',
                self::CABECERA_FECHA,
                self::paraMensaje($fecha),
            ));
        }
        $diferencia = abs($ahora - $instante);
        // Escrito para fallar cerrado: una comparación que no se pueda hacer rechaza la entrega.
        if (!($diferencia <= $tolerancia)) {
            throw new ErrorDeFirma(sprintf(
                'La cabecera %s (%s) difiere %d s del reloj de este servidor; la tolerancia es de %d s. Si la entrega '
                . 'es reciente, revise que el reloj esté sincronizado (NTP); si no, puede ser una entrega repetida.',
                self::CABECERA_FECHA,
                $fecha,
                (int) round($diferencia / 1000),
                (int) round($tolerancia / 1000),
            ));
        }
    }

    /**
     * La fecha en milisegundos desde 1970, o `null` si no tiene el formato o no es una fecha del calendario (el 30 de
     * febrero, el segundo 60, las 24:00): PHP las corre a la siguiente con una advertencia, y aquí se rechazan.
     */
    private static function instante(string $fecha): ?int
    {
        if (preg_match(self::FORMATO_FECHA, $fecha) !== 1) {
            return null;
        }
        try {
            $leida = new \DateTimeImmutable($fecha);
        } catch (\Exception) {
            return null;
        }
        $problemas = \DateTimeImmutable::getLastErrors();
        if ($problemas !== false && ($problemas['warning_count'] > 0 || $problemas['error_count'] > 0)) {
            return null;
        }

        return $leida->getTimestamp() * 1000 + (int) $leida->format('v');
    }

    /**
     * El evento de un cuerpo ya verificado (guía 7, «El cuerpo»). La firma cubrió los bytes crudos, también un BOM;
     * para leer el JSON se quita uno solo, al comienzo. Lo mal formado se rechaza, no se repara: `json_decode` rechaza
     * el UTF-8 inválido, un escape de surrogate sin pareja (también en una clave repetida que pierde), `NaN` e
     * `Infinity`; con una clave repetida gana la última.
     *
     * @return array<string,mixed>
     */
    private static function leerEvento(string $cuerpo): array
    {
        if (str_starts_with($cuerpo, self::BOM)) {
            $cuerpo = substr($cuerpo, strlen(self::BOM));
        }
        try {
            $evento = json_decode($cuerpo, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ErrorDeFirma('El cuerpo verificado no es JSON en UTF-8 válido.');
        }
        if (!is_array($evento) || !is_string($evento['evento'] ?? null)) {
            throw new ErrorDeFirma(
                'El cuerpo verificado no es un evento: no es un objeto JSON con `evento` de texto.',
            );
        }

        // Un `evento` desconocido se devuelve igual: un evento nuevo de la API no debe romper a un SDK anterior.
        /** @var array<string,mixed> $evento */
        return $evento;
    }

    /**
     * Un valor que controla el remitente, acotado para un mensaje de error: solo ASCII imprimible (lo demás, `?`) y a
     * lo más 40 caracteres.
     */
    private static function paraMensaje(string $valor): string
    {
        return (string) preg_replace('/[^\x20-\x7E]/', '?', substr($valor, 0, 40));
    }
}
