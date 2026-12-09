<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

/**
 * La lectura del JSON de una respuesta, con la regla U3 de la guía de los SDK (GUIDELINES.md §5, «Unicode mal
 * formado»): en un texto o una clave, cada escape `\uD800`–`\uDFFF` sin pareja se lee como U+FFFD. `json_decode` los
 * rechaza («Single unpaired UTF-16 surrogate»), así que se cambian en el texto antes de leerlo.
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class Json
{
    /** U+FFFD como escape de JSON: ASCII, del mismo largo que el escape que reemplaza. */
    private const REEMPLAZO = '\ufffd';

    private const HEXADECIMALES = '0123456789abcdefABCDEF';

    /** Lo que da {@see surrogate()}. */
    private const NINGUNO = 0;
    private const ALTO = 1;
    private const BAJO = 2;

    private function __construct()
    {
    }

    /**
     * `$texto` (UTF-8 válido, ya leído por {@see Utf8::reparar()}) como JSON, con U3: un arreglo asociativo o un valor
     * simple. Lanza `\JsonException` si no es JSON: U3 nunca vuelve error un JSON que `json_decode` lee, ni vuelve
     * JSON un texto que no lo es por otra razón que un surrogate suelto. `NaN`, `Infinity` y `-Infinity` no son JSON;
     * con una clave repetida gana la última, en el lugar de la primera (U5): lo hace `json_decode`, también con las
     * claves que quedan iguales tras U3.
     *
     * Arreglo asociativo: un objeto con una clave que empieza con NUL es válido (como en Node), y como un objeto de
     * PHP lanzaría. Sin `JSON_INVALID_UTF8_SUBSTITUTE`: el texto ya es UTF-8 válido, y esa opción pondría un U+FFFD
     * por byte.
     *
     * @throws \JsonException
     */
    public static function decodificar(string $texto): mixed
    {
        return json_decode(self::sinSurrogatesSueltos($texto), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * `$texto` con cada escape `\uD800`–`\uDFFF` sin pareja, en un texto o una clave del JSON, cambiado por
     * `\ufffd`. Un alto (`\uD800`–`\uDBFF`) seguido en seguida de un bajo (`\uDC00`–`\uDFFF`) es un par y queda.
     * Mayúsculas y minúsculas dan lo mismo. `"\\ud800"` (la barra escapada) es el texto literal y no cambia. Un
     * escape cortado o con algo que no es hexadecimal se deja, para que `json_decode` lo rechace.
     *
     * Lo demás queda igual, byte a byte: cada cambio pone un escape de `\u` y cuatro dígitos donde había otro, así que
     * un texto que no es JSON sigue sin serlo. Idempotente.
     *
     * Lineal, sin regex y sin mbstring. Si el texto no tiene ningún `\u` seguido de `d` o `D` y de `8` a `f`, se
     * devuelve sin recorrerlo. Si no, una máquina de tres estados: fuera de un texto, en un texto y tras `\`. Salta
     * con `strpos` y `strcspn` hasta la próxima comilla o barra, así que las vueltas son tantas como comillas y
     * barras, no como bytes.
     */
    public static function sinSurrogatesSueltos(string $texto): string
    {
        if (!self::tieneEscapeDeSurrogate($texto)) {
            return $texto;
        }

        $largo = strlen($texto);
        $salida = '';
        // Desde dónde hay bytes que todavía no se copiaron a `$salida`: se copian por tramos.
        $copiadoHasta = 0;
        $i = 0;
        // Fuera de un texto: hasta la próxima comilla.
        while (($comilla = strpos($texto, '"', $i)) !== false) {
            $i = $comilla + 1;
            // En un texto: hasta la próxima comilla, que lo cierra, o barra, que empieza un escape.
            while (true) {
                $i += strcspn($texto, '"\\', $i);
                if ($i >= $largo) {
                    // Un texto sin cerrar: no es JSON.
                    break 2;
                }
                if ($texto[$i] === '"') {
                    $i++;
                    break;
                }
                // Tras `\`: `$i` es la barra. Lo que no es un escape de surrogate entero (`\n`, `\\`, `\"`, `\u0041`
                // o uno cortado) se salta: la barra y el carácter que la sigue. En un escape, lo que queda son dígitos
                // hexadecimales, sin comillas ni barras; si no, el texto no es JSON y da lo mismo.
                $surrogate = self::surrogate($texto, $i);
                if ($surrogate === self::NINGUNO) {
                    $i += 2;
                    continue;
                }
                if ($surrogate === self::ALTO && self::surrogate($texto, $i + 6) === self::BAJO) {
                    // Un alto y en seguida un bajo: un par, que queda.
                    $i += 12;
                    continue;
                }
                $salida .= substr($texto, $copiadoHasta, $i - $copiadoHasta) . self::REEMPLAZO;
                $i += 6;
                $copiadoHasta = $i;
            }
        }

        // Sin cambios, `$salida` está vacía y `substr` desde 0 devuelve el mismo texto, sin copiarlo.
        return $salida . substr($texto, $copiadoHasta);
    }

    /**
     * Si en `$texto` hay un `\u` seguido de `d` o `D` y de `8` a `f` (en mayúsculas o minúsculas): un escape que puede
     * ser un surrogate. Puede dar falsos positivos (`"\\ud800"`), que cuestan un recorrido que no cambia nada, nunca
     * un resultado distinto. Con `strpos`, que no copia el texto: `stripos` lo pasa a minúsculas en cada llamada en
     * PHP 8.1.
     */
    private static function tieneEscapeDeSurrogate(string $texto): bool
    {
        $i = 0;
        while (($i = strpos($texto, '\u', $i)) !== false) {
            $i += 2;
            if (strspn($texto, 'dD', $i, 1) === 1 && strspn($texto, '89abcdefABCDEF', $i + 1, 1) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Qué hay en `$posicion`: un escape entero de un surrogate alto (`\uD800`–`\uDBFF`), de uno bajo
     * (`\uDC00`–`\uDFFF`), o ninguno de los dos (otra cosa, otro escape, o uno cortado o con algo que no es
     * hexadecimal). Sin convertir a número: lo deciden el tercer y el cuarto carácter.
     */
    private static function surrogate(string $texto, int $posicion): int
    {
        if (substr($texto, $posicion, 2) !== '\u' || strspn($texto, 'dD', $posicion + 2, 1) !== 1
            || strspn($texto, self::HEXADECIMALES, $posicion + 4, 2) !== 2) {
            return self::NINGUNO;
        }
        if (strspn($texto, '89abAB', $posicion + 3, 1) === 1) {
            return self::ALTO;
        }

        return strspn($texto, 'cdefCDEF', $posicion + 3, 1) === 1 ? self::BAJO : self::NINGUNO;
    }
}
