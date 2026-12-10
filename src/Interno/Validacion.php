<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

use Enrolamiento\ErrorDeConfiguracion;

/**
 * Las validaciones que comparten las opciones del cliente, las de la llamada y los parámetros: claves desconocidas
 * con sugerencia (guía 3), `ambiente` (guía 2), `urlBase` (guía 9), enteros con rango y cabeceras. Los mensajes
 * nunca copian un valor de texto (guía 6): {@see describir()} da su tipo y su largo.
 *
 * Los argumentos con un valor recibido llevan `#[\SensitiveParameter]`: el valor puede ser un secreto y la
 * excepción se lanza desde aquí, con este marco en su traza.
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class Validacion
{
    /** El mayor plazo, en milisegundos, que acepta un `timeoutMs` o `esperaMaximaMs` (como en Node). */
    public const MILISEGUNDOS_MAXIMOS = 2147483647;

    /** El mayor `maxReintentos`. */
    public const REINTENTOS_MAXIMOS = 10;

    /** Un token de RFC 9110: lo que vale como nombre de cabecera. */
    private const NOMBRE_DE_CABECERA = '/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/D';

    /** Lo que no va en el valor de una cabecera: controles (CR, LF, NUL…) y DEL. */
    private const FUERA_DE_CABECERA = '/[^\t\x20-\x7e\x80-\xff]/';

    /** En un valor de cabecera en UTF-8, un carácter sobre U+00FF (guía 11): `€`, `😀`. */
    private const SOBRE_LATIN1 = '/[\x{100}-\x{10FFFF}]/u';

    /** Los hosts a los que `urlBase` puede llegar por `http`: solo la máquina local. */
    private const HOSTS_LOCALES = ['localhost', '127.0.0.1', '[::1]'];

    private function __construct()
    {
    }

    /**
     * Describe un valor recibido para un mensaje sin copiarlo: su tipo; de un número o un booleano, también el
     * valor; de un texto, solo su largo. Nunca lanza.
     */
    public static function describir(#[\SensitiveParameter] mixed $valor): string
    {
        return match (true) {
            $valor === null => 'null',
            is_bool($valor) => $valor ? 'bool true' : 'bool false',
            is_int($valor) => 'int ' . $valor,
            is_float($valor) => 'float ' . var_export($valor, true),
            is_string($valor) => self::largo($valor),
            is_array($valor) => 'un arreglo',
            // get_debug_type: de una clase anónima, get_class() da la ruta del archivo y un NUL.
            is_object($valor) => 'un objeto ' . get_debug_type($valor),
            default => get_debug_type($valor),
        };
    }

    /**
     * Rechaza las claves de un arreglo de opciones que no están en `$conocidas`, con sugerencia y la lista de las
     * válidas. No mira los valores.
     *
     * @param string $prefijo Lo que abre el mensaje: `ClienteEnrolamiento` o el `operationId`.
     * @param string $deQue Lo que sigue a «opción» y «opciones»: `''` o `' de la llamada'`.
     * @param array<array-key,mixed> $recibidas
     * @param list<string> $conocidas
     */
    public static function rechazarOpcionesDesconocidas(
        string $prefijo,
        string $deQue,
        #[\SensitiveParameter] array $recibidas,
        array $conocidas,
    ): void {
        $desconocidas = array_values(array_diff(array_map('strval', array_keys($recibidas)), $conocidas));
        if ($desconocidas === []) {
            return;
        }
        throw new ErrorDeConfiguracion(sprintf(
            '%s: %s %s. Las opciones%s son: %s. Los nombres distinguen mayúsculas y minúsculas.',
            $prefijo,
            count($desconocidas) === 1 ? 'no existe la opción' . $deQue : 'no existen las opciones' . $deQue,
            self::listaDeDesconocidas($desconocidas, $conocidas),
            $deQue,
            implode(', ', array_map(static fn (string $c): string => '`' . $c . '`', $conocidas)),
        ));
    }

    /**
     * Las claves desconocidas para un mensaje, separadas por comas, cada una con su sugerencia si la hay:
     * `` `Ambiente` (¿quiso decir `ambiente`?), `otra` ``.
     *
     * @param list<string> $desconocidas
     * @param list<string> $conocidas
     */
    public static function listaDeDesconocidas(array $desconocidas, array $conocidas): string
    {
        return implode(', ', array_map(static function (string $nombre) use ($conocidas): string {
            $texto = '`' . self::nombreParaMensaje($nombre) . '`';
            $parecida = self::parecida($nombre, $conocidas);

            return $parecida === null ? $texto : $texto . ' (¿quiso decir `' . $parecida . '`?)';
        }, $desconocidas));
    }

    /**
     * La clave conocida que difiere de `$nombre` solo en mayúsculas o, si ninguna, en una edición (un carácter de
     * más, de menos o cambiado). Entre varias, la primera en orden ordinal (guía 3).
     *
     * @param list<string> $conocidas
     */
    public static function parecida(string $nombre, array $conocidas): ?string
    {
        $ordenadas = array_values(array_unique($conocidas));
        sort($ordenadas, SORT_STRING);
        foreach ($ordenadas as $conocida) {
            if (strtolower($conocida) === strtolower($nombre)) {
                return $conocida;
            }
        }
        foreach ($ordenadas as $conocida) {
            if (self::aUnaEdicion($conocida, $nombre)) {
                return $conocida;
            }
        }

        return null;
    }

    /** `true` si `$a` y `$b` difieren en exactamente un carácter insertado, borrado o cambiado. */
    public static function aUnaEdicion(string $a, string $b): bool
    {
        $largoA = strlen($a);
        $largoB = strlen($b);
        if ($a === $b || abs($largoA - $largoB) > 1) {
            return false;
        }
        $i = 0;
        while ($i < $largoA && $i < $largoB && $a[$i] === $b[$i]) {
            $i++;
        }
        if ($largoA === $largoB) {
            return substr($a, $i + 1) === substr($b, $i + 1);
        }

        return $largoA > $largoB ? substr($a, $i + 1) === substr($b, $i) : substr($a, $i) === substr($b, $i + 1);
    }

    /**
     * Una clave recibida para un mensaje: sin caracteres de control y a lo más 40 caracteres (guía 3). Si no es
     * UTF-8 válido, los bytes fuera de ASCII se cambian por `?`.
     */
    public static function nombreParaMensaje(string $nombre): string
    {
        $limpio = (string) preg_replace('/[\x00-\x1f\x7f]/', '', $nombre);
        if (preg_match('//u', $limpio) !== 1) {
            $limpio = (string) preg_replace('/[\x80-\xff]/', '?', $limpio);
        }
        if (preg_match('/^.{41}/su', $limpio) !== 1 || preg_match('/^.{40}/su', $limpio, $corte) !== 1) {
            return $limpio;
        }

        return $corte[0] . '…';
    }

    /**
     * `ambiente` tiene que ser el entero 0 o 1: un texto (`'0'` de `getenv`), un decimal o un booleano no (guía 2).
     *
     * @return 0|1
     */
    public static function ambiente(string $prefijo, #[\SensitiveParameter] mixed $valor): int
    {
        if ($valor === 0 || $valor === 1) {
            return $valor;
        }
        throw new ErrorDeConfiguracion(sprintf(
            '%s: `ambiente` debe ser el entero 0 (homologación) o 1 (producción); se recibió %s.%s',
            $prefijo,
            self::describir($valor),
            is_string($valor) ? ' Si lo lee de una variable de entorno, conviértalo con (int).' : '',
        ));
    }

    /**
     * La URL base, sin `/` final. Solo `https`, o `http` hacia la máquina local: la cabecera Basic viajaría en
     * claro. Sin credenciales, query ni fragmento (guía 9). El mensaje no copia la URL: podría traer credenciales.
     */
    public static function urlBase(string $prefijo, #[\SensitiveParameter] mixed $valor): string
    {
        if (!is_string($valor)) {
            throw new ErrorDeConfiguracion(sprintf(
                '%s: `urlBase` debe ser un texto; se recibió %s.',
                $prefijo,
                self::describir($valor),
            ));
        }
        $invalida = new ErrorDeConfiguracion(sprintf(
            '%s: `urlBase` no es una URL absoluta válida (por ejemplo, https://api.enrolamiento.cl).',
            $prefijo,
        ));
        if ($valor === '' || preg_match('/[^\x21-\x7e]/', $valor) === 1) {
            throw $invalida;
        }
        if (strpbrk($valor, '?#') !== false || preg_match('#^[^:/?\#]+://[^/?\#]*@#', $valor) === 1) {
            throw new ErrorDeConfiguracion(sprintf(
                '%s: `urlBase` no puede llevar credenciales, query ni fragmento.',
                $prefijo,
            ));
        }
        $partes = parse_url($valor);
        if ($partes === false || !isset($partes['scheme'], $partes['host']) || $partes['host'] === ''
            || !str_starts_with(strtolower($valor), strtolower($partes['scheme']) . '://')) {
            throw $invalida;
        }
        if (isset($partes['user']) || isset($partes['pass'])) {
            throw new ErrorDeConfiguracion(sprintf(
                '%s: `urlBase` no puede llevar credenciales, query ni fragmento.',
                $prefijo,
            ));
        }
        $esquema = strtolower($partes['scheme']);
        $local = in_array(strtolower($partes['host']), self::HOSTS_LOCALES, true);
        if (!($esquema === 'https' || ($esquema === 'http' && $local))) {
            throw new ErrorDeConfiguracion(sprintf(
                '%s: `urlBase` debe usar https (http solo hacia localhost, 127.0.0.1 o [::1]): las credenciales '
                . 'viajarían en claro.',
                $prefijo,
            ));
        }

        return rtrim($valor, '/');
    }

    /**
     * Un entero en un rango: `timeoutMs`, `maxReintentos`, `esperaMaximaMs`.
     */
    public static function entero(
        string $prefijo,
        string $nombre,
        #[\SensitiveParameter] mixed $valor,
        int $minimo,
        int $maximo,
    ): int {
        if (is_int($valor) && $valor >= $minimo && $valor <= $maximo) {
            return $valor;
        }
        throw new ErrorDeConfiguracion(sprintf(
            '%s: `%s` debe ser un entero de %d a %d; se recibió %s.',
            $prefijo,
            $nombre,
            $minimo,
            $maximo,
            self::describir($valor),
        ));
    }

    /**
     * Las `cabeceras` de las opciones: un arreglo de nombre → valor de texto, con nombres válidos en HTTP.
     *
     * @return array<string,string>
     */
    public static function cabeceras(string $prefijo, #[\SensitiveParameter] mixed $valor): array
    {
        if (!is_array($valor)) {
            throw new ErrorDeConfiguracion(sprintf(
                '%s: `cabeceras` va en un arreglo de nombre => valor; se recibió %s.',
                $prefijo,
                self::describir($valor),
            ));
        }
        $cabeceras = [];
        foreach ($valor as $nombre => $texto) {
            if ($texto === null) {
                // Como una opción `null`: vale como no darla.
                continue;
            }
            if (!is_string($nombre) || preg_match(self::NOMBRE_DE_CABECERA, $nombre) !== 1) {
                throw new ErrorDeConfiguracion(sprintf(
                    '%s: `cabeceras` va en un arreglo de nombre => valor, con nombres válidos en HTTP; una de las '
                    . 'claves no lo es.',
                    $prefijo,
                ));
            }
            $cabeceras[$nombre] = self::valorDeCabecera($prefijo, 'la cabecera `' . $nombre . '`', $texto);
        }

        return $cabeceras;
    }

    /**
     * El valor de una cabecera: un texto sin controles (salvo el tabulador), sin DEL y, si es UTF-8, sin caracteres
     * sobre U+00FF (guía 11). Con `$aceptaBooleano`, `true` y `false` valen como `'true'` y `'false'`.
     */
    public static function valorDeCabecera(
        string $prefijo,
        string $que,
        #[\SensitiveParameter] mixed $valor,
        bool $aceptaBooleano = false,
    ): string {
        if ($aceptaBooleano && is_bool($valor)) {
            return $valor ? 'true' : 'false';
        }
        if (!is_string($valor)) {
            throw new ErrorDeConfiguracion(sprintf(
                '%s: %s debe ser un texto; se recibió %s.',
                $prefijo,
                $que,
                self::describir($valor),
            ));
        }
        // Un texto que no es UTF-8 válido no da coincidencia con /u: sus bytes son de Latin-1, todos bajo U+0100.
        if (preg_match(self::FUERA_DE_CABECERA, $valor) === 1 || preg_match(self::SOBRE_LATIN1, $valor) === 1) {
            throw new ErrorDeConfiguracion(sprintf(
                '%s: %s tiene caracteres que no van en una cabecera HTTP (saltos de línea, caracteres de control o '
                . 'caracteres sobre U+00FF, como €).',
                $prefijo,
                $que,
            ));
        }

        return $valor;
    }

    /** `string de N caracteres`: en caracteres si es UTF-8 válido; si no, en bytes. */
    private static function largo(#[\SensitiveParameter] string $texto): string
    {
        if (preg_match('//u', $texto) === 1) {
            $largo = (int) preg_match_all('/./su', $texto);

            return sprintf('string de %d %s', $largo, $largo === 1 ? 'carácter' : 'caracteres');
        }

        return sprintf('string de %d bytes', strlen($texto));
    }
}
