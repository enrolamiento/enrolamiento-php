<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

use Enrolamiento\ErrorDeConfiguracion;

/**
 * Un pedido validado y armado, listo para enviar: se arma una vez y sirve para cada intento. No lleva
 * `Authorization`: la agrega el cliente, que es el único que tiene la `apikey` (decisión 5 del spec).
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class Pedido
{
    /** Las opciones de cada llamada (guía 1). */
    public const OPCIONES_DE_LLAMADA = ['timeoutMs', 'maxReintentos', 'cabeceras'];

    private const FLAGS_JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_PRESERVE_ZERO_FRACTION;

    /**
     * @param array<string,string> $cabeceras Sin `Authorization`.
     */
    private function __construct(
        public readonly Operacion $operacion,
        public readonly string $metodo,
        public readonly string $url,
        public readonly array $cabeceras,
        public readonly ?string $cuerpo,
        public readonly int $timeoutMs,
        public readonly int $maxReintentos,
        public readonly int $esperaMaximaMs,
    ) {
    }

    /**
     * Valida los parámetros y las opciones de la llamada y arma URL, cabeceras y cuerpo. Lanza
     * `ErrorDeConfiguracion` sin tocar la red. Las opciones del cliente llegan ya validadas.
     *
     * @param array<array-key,mixed> $params Ruta, query, cabeceras y cuerpo en un solo arreglo, con los nombres del
     *     contrato (guía 1).
     * @param array<array-key,mixed> $opciones Las de la llamada: `timeoutMs`, `maxReintentos`, `cabeceras`.
     * @param int|null $ambienteDelCliente 0, 1 o `null` si el cliente no lo define.
     * @param array<string,string> $cabecerasDelCliente
     */
    public static function armar(
        Operacion $op,
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones,
        ?int $ambienteDelCliente,
        // Una urlBase propia puede nombrar un host interno: fuera de la traza, como las credenciales.
        #[\SensitiveParameter] string $urlBase,
        #[\SensitiveParameter] array $cabecerasDelCliente,
        int $timeoutMs,
        int $maxReintentos,
        int $esperaMaximaMs,
    ): self {
        Validacion::rechazarOpcionesDesconocidas($op->id, ' de la llamada', $opciones, self::OPCIONES_DE_LLAMADA);
        self::rechazarParametrosDesconocidos($op, $params);

        $ambiente = $op->ambiente === 'no' ? null : self::ambiente($op, $params, $ambienteDelCliente);
        $ruta = self::ruta($op, $params, $ambiente);
        $query = self::query($op, $params, $ambiente);
        $cuerpo = self::cuerpo($op, $params);
        $cabeceras = self::cabeceras($op, $params, $opciones, $cabecerasDelCliente, $cuerpo !== null);

        if (isset($opciones['timeoutMs'])) {
            $timeoutMs = Validacion::entero($op->id, 'timeoutMs', $opciones['timeoutMs'], 1, Validacion::MILISEGUNDOS_MAXIMOS);
        }
        if (isset($opciones['maxReintentos'])) {
            $maxReintentos = Validacion::entero(
                $op->id,
                'maxReintentos',
                $opciones['maxReintentos'],
                0,
                Validacion::REINTENTOS_MAXIMOS,
            );
        }

        return new self(
            $op,
            $op->metodo,
            $urlBase . $ruta . ($query === '' ? '' : '?' . $query),
            $cabeceras,
            $cuerpo,
            $timeoutMs,
            $maxReintentos,
            $esperaMaximaMs,
        );
    }

    /**
     * Rechaza toda clave que la operación no recibe: una errata (`Ambiente`, `ambiete`) no puede ir al cuerpo ni
     * perderse, porque sin `ambiente` la API opera en producción (guía 3). Un `null` no la salva: en PHP no hay
     * `undefined`.
     *
     * @param array<array-key,mixed> $params
     */
    private static function rechazarParametrosDesconocidos(Operacion $op, #[\SensitiveParameter] array $params): void
    {
        $conocidas = array_merge($op->enRuta, $op->enQuery, array_keys($op->enCabecera));
        if ($op->cuerpo === 'plano') {
            $conocidas = array_merge($conocidas, $op->enCuerpo);
        }
        $conocidas = array_values(array_diff($conocidas, ['ambiente']));
        if ($op->ambiente !== 'no') {
            $conocidas[] = 'ambiente';
        }
        $conocidas = array_values(array_unique($conocidas));
        $desconocidas = array_values(array_diff(array_map('strval', array_keys($params)), $conocidas));
        if ($desconocidas === []) {
            return;
        }
        throw new ErrorDeConfiguracion(sprintf(
            '%s: la operación no recibe %s. No se envió nada: los nombres distinguen mayúsculas y minúsculas.',
            $op->id,
            Validacion::listaDeDesconocidas($desconocidas, $conocidas),
        ));
    }

    /**
     * El `ambiente` del pedido: el de la llamada o, si no viene, el del cliente (guía 2). `null` en la llamada es un
     * `ambiente` ausente (guía 3, «Ausente y nulo»): se toma el del cliente.
     *
     * @param array<array-key,mixed> $params
     *
     * @return 0|1|null
     */
    private static function ambiente(Operacion $op, #[\SensitiveParameter] array $params, ?int $delCliente): ?int
    {
        if (($params['ambiente'] ?? null) !== null) {
            return Validacion::ambiente($op->id, $params['ambiente']);
        }
        if ($delCliente !== null) {
            return Validacion::ambiente($op->id, $delCliente);
        }
        // Toda operación que recibe `ambiente` lo exige, la marque el contrato o no (guía 2): sin él la API opera en
        // producción.
        if ($op->ambiente !== 'no') {
            throw new ErrorDeConfiguracion(sprintf(
                '%s: falta `ambiente`. Sin él la API opera en producción. Defínalo al crear el cliente '
                . "(`new ClienteEnrolamiento(['ambiente' => 0])`; 0 = homologación, 1 = producción) o páselo en la "
                . 'llamada.',
                $op->id,
            ));
        }

        return null;
    }

    /**
     * La ruta con sus parámetros codificados como `encodeURIComponent` de JavaScript (guía 3).
     *
     * @param array<array-key,mixed> $params
     */
    private static function ruta(Operacion $op, #[\SensitiveParameter] array $params, ?int $ambiente): string
    {
        $ruta = $op->ruta;
        if ($op->ambiente === 'ruta') {
            $ruta = str_replace('{ambiente}', (string) $ambiente, $ruta);
        }
        foreach ($op->enRuta as $nombre) {
            if ($nombre === 'ambiente' && $op->ambiente === 'ruta') {
                continue;
            }
            $valor = $params[$nombre] ?? null;
            if ($valor === null || $valor === '') {
                throw new ErrorDeConfiguracion(sprintf('%s: falta el parámetro de ruta `%s`.', $op->id, $nombre));
            }
            $texto = self::comoTexto($op, $nombre, $valor);
            // La codificación deja los puntos, y `.` o `..` cambiarían el endpoint.
            if ($texto === '.' || $texto === '..') {
                throw new ErrorDeConfiguracion(sprintf(
                    '%s: el parámetro de ruta `%s` no puede ser "." ni "..".',
                    $op->id,
                    $nombre,
                ));
            }
            $ruta = str_replace('{' . $nombre . '}', self::codificarEnRuta($texto), $ruta);
        }

        return $ruta;
    }

    /**
     * La query codificada como formulario (`application/x-www-form-urlencoded`), como `URLSearchParams` de Node
     * (guía 3). Un `null` se omite: es un parámetro ausente.
     *
     * @param array<array-key,mixed> $params
     */
    private static function query(Operacion $op, #[\SensitiveParameter] array $params, ?int $ambiente): string
    {
        $query = [];
        foreach ($op->enQuery as $nombre) {
            if ($nombre === 'ambiente' && $op->ambiente === 'query') {
                continue;
            }
            $valor = $params[$nombre] ?? null;
            if ($valor === null) {
                continue;
            }
            $query[$nombre] = self::comoTexto($op, $nombre, $valor);
        }
        if ($op->ambiente === 'query' && $ambiente !== null) {
            $query['ambiente'] = (string) $ambiente;
        }
        foreach ($op->queryFija as $nombre => $valor) {
            $query[$nombre] = $valor;
        }

        $partes = [];
        foreach ($query as $nombre => $valor) {
            $partes[] = self::codificarEnQuery((string) $nombre) . '=' . self::codificarEnQuery($valor);
        }

        return implode('&', $partes);
    }

    /**
     * El cuerpo JSON: las propiedades de `enCuerpo` que vienen en `$params`, en su orden; `{}` si no viene
     * ninguna. `null` si la operación no lleva cuerpo.
     *
     * @param array<array-key,mixed> $params
     */
    private static function cuerpo(Operacion $op, #[\SensitiveParameter] array $params): ?string
    {
        if ($op->cuerpo !== 'plano') {
            return null;
        }
        $propiedades = new \stdClass();
        foreach ($params as $nombre => $valor) {
            if (in_array((string) $nombre, $op->enCuerpo, true)) {
                $propiedades->{$nombre} = $valor;
            }
        }
        try {
            return json_encode($propiedades, self::FLAGS_JSON);
        } catch (\JsonException) {
            // El mensaje de json_encode no trae el valor, pero tampoco se encadena: decisión 6.
            throw new ErrorDeConfiguracion(sprintf(
                '%s: no se pudo convertir el cuerpo del pedido a JSON y no se envió nada. Revise que los textos estén '
                . 'en UTF-8 (uno en ISO-8859-1 se convierte con mb_convert_encoding($texto, \'UTF-8\', '
                . '\'ISO-8859-1\')) y que los números sean finitos (ni INF ni NAN).',
                $op->id,
            ));
        }
    }

    /**
     * `Accept`, las `cabeceras` del cliente y luego las de la llamada (sin distinguir mayúsculas: la última gana), las
     * de los parámetros (un `null` es un parámetro ausente), `User-Agent` y `Content-Type` si hay cuerpo. Una
     * `Authorization` de las opciones se descarta: la pone el cliente. Un `User-Agent` de las opciones no reemplaza
     * el del SDK: va detrás (guía 11).
     *
     * @param array<array-key,mixed> $params
     * @param array<array-key,mixed> $opciones
     * @param array<string,string> $delCliente
     *
     * @return array<string,string>
     */
    private static function cabeceras(
        Operacion $op,
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones,
        #[\SensitiveParameter] array $delCliente,
        bool $conCuerpo,
    ): array {
        /** @var array<string, array{0: string, 1: string}> $porMinuscula nombre en minúsculas → [nombre, valor] */
        $porMinuscula = [];
        $poner = static function (string $nombre, string $valor) use (&$porMinuscula): void {
            $porMinuscula[strtolower($nombre)] = [$nombre, $valor];
        };
        $poner('Accept', 'application/json');
        $deLaLlamada = isset($opciones['cabeceras']) ? Validacion::cabeceras($op->id, $opciones['cabeceras']) : [];
        foreach ([$delCliente, $deLaLlamada] as $extra) {
            foreach ($extra as $nombre => $valor) {
                $poner($nombre, $valor);
            }
        }
        // El de quien integra queda para ir detrás del del SDK.
        $userAgentDelIntegrador = $porMinuscula['user-agent'][1] ?? null;
        foreach ($op->enCabecera as $nombre => $cabecera) {
            if (($params[$nombre] ?? null) === null) {
                continue;
            }
            $poner($cabecera, Validacion::valorDeCabecera(
                $op->id,
                '`' . $nombre . '` (va en una cabecera)',
                $params[$nombre],
                true,
            ));
        }
        $poner('User-Agent', self::userAgent($userAgentDelIntegrador));
        if ($conCuerpo) {
            $poner('Content-Type', 'application/json');
        }
        unset($porMinuscula['authorization']);

        $cabeceras = [];
        foreach ($porMinuscula as [$nombre, $valor]) {
            $cabeceras[$nombre] = $valor;
        }

        return $cabeceras;
    }

    /**
     * El `User-Agent` del pedido: el del SDK, siempre primero, y detrás, separado por un espacio, el de quien integra
     * sin el espacio ni los tabuladores de los extremos. Si queda vacío, no se agrega nada (guía 11).
     */
    private static function userAgent(?string $delIntegrador): string
    {
        $propio = 'enrolamiento-php/' . \Enrolamiento\ClienteEnrolamiento::VERSION;
        $agregado = trim($delIntegrador ?? '', " \t");

        return $agregado === '' ? $propio : $propio . ' ' . $agregado;
    }

    /**
     * Un texto de la ruta como `encodeURIComponent`: quedan las letras y los dígitos ASCII y `-_.!~*'()`; lo demás va
     * como los `%XX` de sus bytes, en mayúsculas. `rawurlencode` codifica además `!*'()`.
     */
    private static function codificarEnRuta(#[\SensitiveParameter] string $texto): string
    {
        return strtr(rawurlencode($texto), ['%21' => '!', '%2A' => '*', '%27' => "'", '%28' => '(', '%29' => ')']);
    }

    /**
     * Un nombre o un valor de la query como `URLSearchParams` de Node: quedan las letras y los dígitos ASCII y
     * `*-._`, el espacio va como `+` y lo demás como los `%XX` de sus bytes, en mayúsculas. `urlencode` codifica
     * además `*`.
     */
    private static function codificarEnQuery(#[\SensitiveParameter] string $texto): string
    {
        return str_replace('%2A', '*', urlencode($texto));
    }

    /** Un parámetro de ruta o de query como texto: solo textos, números finitos y booleanos. */
    private static function comoTexto(Operacion $op, string $nombre, #[\SensitiveParameter] mixed $valor): string
    {
        return match (true) {
            is_string($valor) => $valor,
            is_int($valor) => (string) $valor,
            // json_encode da el decimal más corto que vuelve al mismo float, como String() de JavaScript.
            is_float($valor) && is_finite($valor) => (string) json_encode($valor),
            is_bool($valor) => $valor ? 'true' : 'false',
            default => throw new ErrorDeConfiguracion(sprintf(
                '%s: el parámetro `%s` debe ser un texto, un número finito o un booleano; se recibió %s.',
                $op->id,
                $nombre,
                Validacion::describir($valor),
            )),
        };
    }
}
