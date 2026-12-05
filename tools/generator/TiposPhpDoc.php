<?php

declare(strict_types=1);

/**
 * Los tipos del catálogo (README de sdk-conformance, «El catálogo») en PHPDoc, para los `@param` y `@return` que
 * escribe tools/generate.php.
 *
 * - Los enums son `int` y los textos con `valores` son `string`, nunca una unión de literales: un valor nuevo de la API
 *   no debe romper el análisis estático del integrador (decisión 4 del spec).
 * - Un `ref` se expande a la forma de su esquema a profundidad completa; si el esquema ya se está expandiendo (un
 *   esquema que se nombra a sí mismo, directa o indirectamente), corta en `array<string, mixed>`.
 * - Un `mapa`, con `claves` o sin ellas, es `array<string, X>`.
 *
 * Lanza RuntimeException si el catálogo trae algo que no sabe traducir; tools/generate.php sale con 2.
 */
final class TiposPhpDoc
{
    private const CORTE = 'array<string, mixed>';

    private function __construct()
    {
    }

    /**
     * @param array<mixed> $tipo     Un tipo del catálogo (`{"t": …}`).
     * @param array<mixed> $esquemas Los `esquemas` del catálogo, por nombre.
     */
    public static function de(array $tipo, array $esquemas): string
    {
        return self::tipo($tipo, $esquemas, []);
    }

    /**
     * La forma de arreglo de unas propiedades: `array{a: int, b?: string}`. Las requeridas van sin `?`, las demás con
     * `?`; sin propiedades, `array<string, mixed>`.
     *
     * @param array<mixed> $propiedades Las `propiedades` de un esquema u objeto, o los `parametros` de una operación.
     * @param array<mixed> $esquemas    Los `esquemas` del catálogo, por nombre.
     */
    public static function forma(array $propiedades, array $esquemas): string
    {
        return self::formaDe($propiedades, $esquemas, []);
    }

    /**
     * Un texto del catálogo listo para ir dentro de un docblock: un `*` seguido de `/` no cierra el comentario (queda
     * `*\/`) y cada salto de línea sigue el comentario con `$sangria * `.
     */
    public static function comentario(string $texto, string $sangria = ''): string
    {
        $texto = str_replace('*/', '*\\/', $texto);

        return (string) preg_replace('/\r\n|\r|\n/', "\n$sangria * ", $texto);
    }

    /**
     * @param array<mixed>       $tipo
     * @param array<mixed>       $esquemas
     * @param array<string,true> $expandiendo Los esquemas cuya forma se está escribiendo, para cortar la recursión.
     */
    private static function tipo(array $tipo, array $esquemas, array $expandiendo): string
    {
        $t = $tipo['t'] ?? null;
        $php = match ($t) {
            'texto' => 'string',
            'entero', 'enum' => 'int',
            'numero' => 'float|int',
            'booleano' => 'bool',
            'cualquiera' => 'mixed',
            'lista' => 'list<' . self::tipo(self::anidado($tipo), $esquemas, $expandiendo) . '>',
            'mapa' => 'array<string, ' . self::tipo(self::anidado($tipo), $esquemas, $expandiendo) . '>',
            'objeto' => self::formaDe(self::propiedadesDe($tipo, 'un objeto en línea'), $esquemas, $expandiendo),
            'ref' => self::ref($tipo, $esquemas, $expandiendo),
            default => throw new RuntimeException('tipo desconocido en el catálogo: ' . json_encode($t) . '.'),
        };
        if (($tipo['anulable'] ?? false) === true && $php !== 'mixed') {
            $php .= '|null';
        }

        return $php;
    }

    /**
     * @param array<mixed>       $tipo
     * @param array<mixed>       $esquemas
     * @param array<string,true> $expandiendo
     */
    private static function ref(array $tipo, array $esquemas, array $expandiendo): string
    {
        $nombre = $tipo['nombre'] ?? null;
        if (!is_string($nombre) || !is_array($esquemas[$nombre] ?? null)) {
            throw new RuntimeException('ref a un esquema que no está en el catálogo: ' . json_encode($nombre) . '.');
        }
        if (isset($expandiendo[$nombre])) {
            return self::CORTE;
        }
        $expandiendo[$nombre] = true;

        return self::formaDe(self::propiedadesDe($esquemas[$nombre], "el esquema $nombre"), $esquemas, $expandiendo);
    }

    /**
     * @param array<mixed>       $propiedades
     * @param array<mixed>       $esquemas
     * @param array<string,true> $expandiendo
     */
    private static function formaDe(array $propiedades, array $esquemas, array $expandiendo): string
    {
        if ($propiedades === []) {
            return self::CORTE;
        }
        $elementos = [];
        foreach ($propiedades as $clave => $propiedad) {
            $clave = (string) $clave;
            if (!is_array($propiedad) || !is_array($propiedad['tipo'] ?? null) || !is_bool($propiedad['requerido'] ?? null)) {
                throw new RuntimeException("la propiedad «{$clave}» no trae «tipo» y «requerido».");
            }
            $elementos[] = self::clave($clave) . ($propiedad['requerido'] ? '' : '?') . ': '
                . self::tipo($propiedad['tipo'], $esquemas, $expandiendo);
        }

        return 'array{' . implode(', ', $elementos) . '}';
    }

    /**
     * Una clave de forma de arreglo: tal cual si es un identificador de PHP, si no entre comillas simples.
     */
    private static function clave(string $clave): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $clave) === 1) {
            return $clave;
        }
        // Una clave entre comillas no puede llevar `*/` (cerraría el docblock: dentro de un comentario de PHP no hay
        // escape que valga) ni caracteres de control (un salto de línea partiría la etiqueta).
        if (str_contains($clave, '*/') || preg_match('/[\x00-\x1F\x7F]/', $clave) === 1) {
            throw new RuntimeException('la propiedad ' . json_encode($clave) . ' no se puede escribir en un PHPDoc.');
        }

        return "'" . strtr($clave, ['\\' => '\\\\', "'" => "\\'"]) . "'";
    }

    /**
     * @param array<mixed> $tipo
     *
     * @return array<mixed>
     */
    private static function anidado(array $tipo): array
    {
        if (!is_array($tipo['de'] ?? null)) {
            throw new RuntimeException('un tipo ' . json_encode($tipo['t'] ?? null) . ' sin «de».');
        }

        return $tipo['de'];
    }

    /**
     * @param array<mixed> $conPropiedades
     *
     * @return array<mixed>
     */
    private static function propiedadesDe(array $conPropiedades, string $donde): array
    {
        if (!is_array($conPropiedades['propiedades'] ?? null)) {
            throw new RuntimeException("$donde no trae «propiedades».");
        }

        return $conPropiedades['propiedades'];
    }
}
