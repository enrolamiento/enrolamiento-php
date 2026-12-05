<?php

/**
 * Genera src/Generated/ desde contract/catalog.json (guía 11).
 *
 *   php tools/generate.php           escribe los archivos y borra los .php de src/Generated/ que ya no genera.
 *   php tools/generate.php --check   no escribe: sale 1 y nombra los archivos si lo generado difiere de lo que hay.
 *
 * Con --salida=<carpeta> escribe o compara en esa carpeta en vez de src/Generated/, y con --catalogo=<ruta> lee ese
 * catálogo en vez de contract/catalog.json: las pruebas los usan para no tocar nunca los archivos commiteados.
 *
 * Sale 2 si el catálogo no tiene la forma esperada (formato 1, README de sdk-conformance, «El catálogo»).
 * La salida es determinista: los mismos bytes para el mismo catálogo.
 */

declare(strict_types=1);

require_once __DIR__ . '/generator/TiposPhpDoc.php';

const ENCABEZADO = '// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.';
const FORMATO_DEL_CATALOGO = 1;
const ANCHO = 120;
const USO = "Uso: php tools/generate.php [--check] [--salida=<carpeta>] [--catalogo=<ruta>]\n";

/**
 * Semver: va dentro de un docblock y de un literal, así que solo se aceptan estos caracteres.
 */
const VERSION_VALIDA = '/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/D';

/**
 * Palabras reservadas de PHP (y los nombres de tipo que no pueden nombrar una clase), en minúsculas. Un enum que se
 * llama así lleva el sufijo `Enum`: `class List` no compila.
 */
const RESERVADAS = [
    '__halt_compiler', 'abstract', 'and', 'array', 'as', 'bool', 'break', 'callable', 'case', 'catch', 'class',
    'clone', 'const', 'continue', 'declare', 'default', 'die', 'do', 'echo', 'else', 'elseif', 'empty', 'enddeclare',
    'endfor', 'endforeach', 'endif', 'endswitch', 'endwhile', 'enum', 'eval', 'exit', 'extends', 'false', 'final',
    'finally', 'float', 'fn', 'for', 'foreach', 'function', 'global', 'goto', 'if', 'implements', 'include',
    'include_once', 'instanceof', 'insteadof', 'int', 'interface', 'isset', 'iterable', 'list', 'match', 'mixed',
    'namespace', 'never', 'new', 'null', 'numeric', 'object', 'or', 'parent', 'print', 'private', 'protected',
    'public', 'readonly', 'require', 'require_once', 'resource', 'return', 'self', 'static', 'string', 'switch',
    'throw', 'trait', 'true', 'try', 'unset', 'use', 'var', 'void', 'while', 'xor', 'yield',
];

exit(principal(array_slice($argv, 1)));

/**
 * @param list<string> $argumentos
 */
function principal(array $argumentos): int
{
    $raiz = dirname(__DIR__);
    $comprobar = false;
    $carpeta = $raiz . '/src/Generated';
    $mostrar = 'src/Generated/';
    $rutaDelCatalogo = $raiz . '/contract/catalog.json';
    foreach ($argumentos as $argumento) {
        if ($argumento === '--check') {
            $comprobar = true;
        } elseif (str_starts_with($argumento, '--salida=') && strlen($argumento) > strlen('--salida=')) {
            $carpeta = rtrim(substr($argumento, strlen('--salida=')), '/\\');
            $mostrar = $carpeta . '/';
        } elseif (str_starts_with($argumento, '--catalogo=') && strlen($argumento) > strlen('--catalogo=')) {
            $rutaDelCatalogo = substr($argumento, strlen('--catalogo='));
        } else {
            fwrite(STDERR, USO);

            return 2;
        }
    }

    try {
        $catalogo = leerCatalogo($rutaDelCatalogo);
        $archivos = generar($catalogo);
    } catch (RuntimeException $e) {
        fwrite(STDERR, 'tools/generate.php: ' . $e->getMessage() . "\n");

        return 2;
    }

    $existentes = archivosPhp($carpeta);
    $distintos = [];
    foreach ($archivos as $relativo => $contenido) {
        $ruta = $carpeta . '/' . $relativo;
        if (!is_file($ruta) || file_get_contents($ruta) !== $contenido) {
            $distintos[] = $relativo;
        }
    }
    $sobrantes = array_values(array_diff($existentes, array_keys($archivos)));

    if ($comprobar) {
        if ($distintos === [] && $sobrantes === []) {
            return 0;
        }
        foreach ($distintos as $relativo) {
            fwrite(STDERR, "difiere de lo que genera el catálogo: {$mostrar}{$relativo}\n");
        }
        foreach ($sobrantes as $relativo) {
            fwrite(STDERR, "el generador no escribe este archivo: {$mostrar}{$relativo}\n");
        }
        fwrite(STDERR, "Corra «composer generate» y commitee el resultado.\n");

        return 1;
    }

    try {
        foreach ($distintos as $relativo) {
            escribir($carpeta . '/' . $relativo, $archivos[$relativo]);
            fwrite(STDOUT, "escrito {$mostrar}{$relativo}\n");
        }
        foreach ($sobrantes as $relativo) {
            if (!unlink($carpeta . '/' . $relativo)) {
                throw new RuntimeException("no se pudo borrar {$mostrar}{$relativo}.");
            }
            fwrite(STDOUT, "borrado {$mostrar}{$relativo}\n");
        }
    } catch (RuntimeException $e) {
        fwrite(STDERR, 'tools/generate.php: ' . $e->getMessage() . "\n");

        return 2;
    }

    return 0;
}

/**
 * @return array{versionDelContrato: string, operaciones: list<array<string,mixed>>,
 *     enums: list<array{nombre: string, descripcion: string|null,
 *         valores: list<array{nombre: string, valor: int, descripcion: string|null}>}>,
 *     esquemas: array<string, mixed>}
 */
function leerCatalogo(string $ruta): array
{
    $texto = @file_get_contents($ruta);
    if ($texto === false) {
        throw new RuntimeException("no se pudo leer $ruta: genérelo con «composer catalog».");
    }
    try {
        $catalogo = json_decode($texto, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new RuntimeException("$ruta no es JSON: " . $e->getMessage());
    }
    if (!is_array($catalogo) || ($catalogo['formato'] ?? null) !== FORMATO_DEL_CATALOGO) {
        throw new RuntimeException("$ruta no es un catálogo de formato " . FORMATO_DEL_CATALOGO . '.');
    }
    if (!is_string($catalogo['versionDelContrato'] ?? null)
        || preg_match(VERSION_VALIDA, $catalogo['versionDelContrato']) !== 1) {
        throw new RuntimeException('el catálogo no trae versionDelContrato como versión semver (1.19.0, 2.0.0-rc.1).');
    }
    if (!is_array($catalogo['operaciones'] ?? null) || !array_is_list($catalogo['operaciones'])) {
        throw new RuntimeException('el catálogo no trae la lista operaciones.');
    }
    $problemas = [];
    $ids = [];
    foreach ($catalogo['operaciones'] as $i => $operacion) {
        $id = is_array($operacion) && is_string($operacion['id'] ?? null) ? $operacion['id'] : "#$i";
        foreach (problemasDeOperacion($operacion) as $problema) {
            $problemas[] = "$id: $problema";
        }
        if (isset($ids[$id])) {
            $problemas[] = "$id: está repetida.";
        }
        $ids[$id] = true;
    }
    if (!is_array($catalogo['enums'] ?? null) || !array_is_list($catalogo['enums'])) {
        $problemas[] = 'el catálogo no trae la lista enums.';
    } else {
        array_push($problemas, ...problemasDeEnums($catalogo['enums']));
    }
    if (!is_array($catalogo['esquemas'] ?? null) || ($catalogo['esquemas'] !== [] && array_is_list($catalogo['esquemas']))) {
        $problemas[] = 'el catálogo no trae el mapa esquemas.';
    } else {
        array_push($problemas, ...problemasDeTipos($catalogo['esquemas'], $catalogo['operaciones']));
    }
    if ($problemas !== []) {
        throw new RuntimeException("el catálogo tiene problemas:\n  " . implode("\n  ", $problemas));
    }

    /** @var array{versionDelContrato: string, operaciones: list<array<string,mixed>>, enums: list<array{nombre: string, descripcion: string|null, valores: list<array{nombre: string, valor: int, descripcion: string|null}>}>, esquemas: array<string, mixed>} */
    return $catalogo;
}

/**
 * @param list<mixed> $enums
 *
 * @return list<string>
 */
function problemasDeEnums(array $enums): array
{
    $problemas = [];
    $clases = [];
    foreach ($enums as $i => $enum) {
        $nombre = is_array($enum) && is_string($enum['nombre'] ?? null) ? $enum['nombre'] : "enum #$i";
        if (!is_array($enum) || !esIdentificador($enum['nombre'] ?? null)) {
            $problemas[] = "$nombre: «nombre» no es un identificador de PHP.";
            continue;
        }
        if (!esTextoONulo($enum, 'descripcion')) {
            $problemas[] = "$nombre: «descripcion» no es un texto ni null.";
        }
        $clase = strtolower(claseDeEnum($nombre));
        if (isset($clases[$clase])) {
            $problemas[] = "$nombre: su clase se llama como la de {$clases[$clase]} (sin distinguir mayúsculas).";
        }
        $clases[$clase] = $nombre;
        if (!is_array($enum['valores'] ?? null) || !array_is_list($enum['valores']) || $enum['valores'] === []) {
            $problemas[] = "$nombre: «valores» no es una lista con valores.";
            continue;
        }
        $constantes = [];
        foreach ($enum['valores'] as $j => $valor) {
            if (!is_array($valor) || !esIdentificador($valor['nombre'] ?? null)) {
                $problemas[] = "$nombre: el valor #$j no tiene un «nombre» que sea identificador de PHP.";
                continue;
            }
            $constante = constanteDeEnum($valor['nombre']);
            if ($constante === 'CLASS') {
                $problemas[] = "$nombre.{$valor['nombre']}: daría la constante CLASS, que PHP no permite.";
            }
            if (isset($constantes[$constante])) {
                $problemas[] = "$nombre.{$valor['nombre']}: da la constante $constante, como {$constantes[$constante]}.";
            }
            $constantes[$constante] = $valor['nombre'];
            if (!is_int($valor['valor'] ?? null)) {
                $problemas[] = "$nombre.{$valor['nombre']}: «valor» no es un entero (los enums se generan como int).";
            }
            if (!esTextoONulo($valor, 'descripcion')) {
                $problemas[] = "$nombre.{$valor['nombre']}: «descripcion» no es un texto ni null.";
            }
        }
    }

    return $problemas;
}

/**
 * Que TiposPhpDoc sepa traducir cada esquema, parámetro y respuesta: un tipo que no sabe falla aquí, con su lugar.
 *
 * @param array<mixed>              $esquemas
 * @param list<array<string,mixed>> $operaciones
 *
 * @return list<string>
 */
function problemasDeTipos(array $esquemas, array $operaciones): array
{
    $problemas = [];
    foreach ($esquemas as $nombre => $esquema) {
        try {
            TiposPhpDoc::forma(is_array($esquema) && is_array($esquema['propiedades'] ?? null) ? $esquema['propiedades'] : [], $esquemas);
            if (!is_array($esquema) || !is_array($esquema['propiedades'] ?? null) || !esTextoONulo($esquema, 'descripcion')) {
                $problemas[] = "esquema $nombre: no es {descripcion, propiedades}.";
            }
        } catch (RuntimeException $e) {
            $problemas[] = "esquema $nombre: " . $e->getMessage();
        }
    }
    foreach ($operaciones as $op) {
        try {
            TiposPhpDoc::forma(is_array($op['parametros'] ?? null) ? $op['parametros'] : [], $esquemas);
            if (is_array($op['respuesta'] ?? null)) {
                TiposPhpDoc::de($op['respuesta'], $esquemas);
            }
        } catch (RuntimeException $e) {
            $problemas[] = "{$op['id']}: " . $e->getMessage();
        }
    }

    return $problemas;
}

function esIdentificador(mixed $valor): bool
{
    return is_string($valor) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $valor) === 1;
}

/**
 * @param array<mixed> $objeto
 */
function esTextoONulo(array $objeto, string $campo): bool
{
    return array_key_exists($campo, $objeto) && ($objeto[$campo] === null || is_string($objeto[$campo]));
}

/**
 * El nombre de la clase de un enum: el del contrato, con el sufijo `Enum` si es una palabra reservada de PHP.
 */
function claseDeEnum(string $nombre): string
{
    return in_array(strtolower($nombre), RESERVADAS, true) ? $nombre . 'Enum' : $nombre;
}

/**
 * El nombre de la constante de un valor de `x-enum-varnames`, en la convención de PHP (PSR-1: mayúsculas con `_`):
 * `EnProgreso` → `EN_PROGRESO`, `VerificacionSII` → `VERIFICACION_SII`.
 */
function constanteDeEnum(string $nombre): string
{
    return strtoupper((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '_', $nombre));
}

/**
 * @return list<string>
 */
function problemasDeOperacion(mixed $op): array
{
    if (!is_array($op)) {
        return ['no es un objeto.'];
    }
    $problemas = [];
    $textos = ['id', 'nombre', 'ruta'];
    foreach ($textos as $campo) {
        if (!is_string($op[$campo] ?? null) || $op[$campo] === '') {
            $problemas[] = "«{$campo}» no es un texto.";
        }
    }
    foreach (['grupo', 'enRuta', 'enQuery', 'enCuerpo'] as $campo) {
        if (!esListaDeTextos($op[$campo] ?? null)) {
            $problemas[] = "«{$campo}» no es una lista de textos.";
        }
    }
    foreach (['enCabecera', 'queryFija'] as $campo) {
        if (!esMapaDeTextos($op[$campo] ?? null)) {
            $problemas[] = "«{$campo}» no es un mapa de textos.";
        }
    }
    foreach (['idempotente', 'irreversible', 'ambienteObligatorio'] as $campo) {
        if (!is_bool($op[$campo] ?? null)) {
            $problemas[] = "«{$campo}» no es un booleano.";
        }
    }
    $valores = [
        'metodo' => ['GET', 'POST', 'PUT', 'DELETE'],
        'cuerpo' => ['plano', 'ninguno'],
        'ambiente' => ['no', 'query', 'ruta'],
    ];
    foreach ($valores as $campo => $permitidos) {
        if (!in_array($op[$campo] ?? null, $permitidos, true)) {
            $problemas[] = "«{$campo}» no es uno de " . implode(', ', $permitidos) . '.';
        }
    }
    $reintentable = $op['reintentable'] ?? null;
    if (!is_array($reintentable) || array_keys($reintentable) !== ['automatico', 'manual', 'nunca']
        || !esListaDeTextos($reintentable['automatico']) || !esListaDeTextos($reintentable['manual'])
        || !esListaDeTextos($reintentable['nunca'])) {
        $problemas[] = '«reintentable» no es {automatico, manual, nunca} con listas de textos.';
    }

    return $problemas;
}

function esListaDeTextos(mixed $valor): bool
{
    return is_array($valor) && array_is_list($valor)
        && array_filter($valor, static fn (mixed $v): bool => !is_string($v)) === [];
}

function esMapaDeTextos(mixed $valor): bool
{
    if (!is_array($valor)) {
        return false;
    }
    foreach ($valor as $clave => $texto) {
        if (!is_string($clave) || !is_string($texto)) {
            return false;
        }
    }

    return true;
}

/**
 * @param array{versionDelContrato: string, operaciones: list<array<string,mixed>>,
 *     enums: list<array{nombre: string, descripcion: string|null,
 *         valores: list<array{nombre: string, valor: int, descripcion: string|null}>}>,
 *     esquemas: array<string, mixed>} $catalogo
 *
 * @return array<string,string> Ruta relativa a src/Generated/ → contenido.
 */
function generar(array $catalogo): array
{
    $archivos = [
        'Contrato.php' => generarContrato($catalogo['versionDelContrato']),
        'Operaciones.php' => generarOperaciones($catalogo['versionDelContrato'], $catalogo['operaciones']),
    ];
    $enums = $catalogo['enums'];
    usort($enums, static fn (array $a, array $b): int => strcmp($a['nombre'], $b['nombre']));
    foreach ($enums as $enum) {
        $archivos['Enums/' . claseDeEnum($enum['nombre']) . '.php'] = generarEnum($enum);
    }

    return $archivos;
}

/**
 * Una clase de constantes enteras por enum (decisión 4 del spec), no un `enum` nativo: `from()` lanzaría con un valor
 * nuevo de la API y `tryFrom()` lo perdería.
 *
 * @param array{nombre: string, descripcion: string|null,
 *     valores: list<array{nombre: string, valor: int, descripcion: string|null}>} $enum
 */
function generarEnum(array $enum): string
{
    $nombre = $enum['nombre'];
    $clase = claseDeEnum($nombre);
    $doc = '';
    if ($enum['descripcion'] !== null && trim($enum['descripcion']) !== '') {
        $doc .= ' * ' . TiposPhpDoc::comentario($enum['descripcion']) . "\n *\n";
    }
    $doc .= " * Los valores del enum `$nombre` del contrato. La API los envía y los recibe como enteros, y puede\n"
        . " * sumar otros: compare con estas constantes sin suponer que la lista está completa.\n";
    if ($clase !== $nombre) {
        $doc .= " *\n * Lleva el sufijo `Enum` porque `" . strtolower($nombre) . "` es una palabra reservada de PHP.\n";
    }
    $constantes = [];
    foreach ($enum['valores'] as $valor) {
        $linea = '';
        $descripcion = $valor['descripcion'];
        if ($descripcion !== null && trim($descripcion) !== '') {
            $texto = TiposPhpDoc::comentario($descripcion, '    ');
            $linea .= str_contains($texto, "\n")
                ? "    /**\n     * $texto\n     */\n"
                : "    /** $texto */\n";
        }
        $constantes[] = $linea . '    public const ' . constanteDeEnum($valor['nombre']) . ' = ' . $valor['valor'] . ";\n";
    }
    $cuerpo = implode("\n", $constantes);
    $encabezado = ENCABEZADO;

    return <<<PHP
        <?php

        $encabezado

        declare(strict_types=1);

        namespace Enrolamiento\\Generated\\Enums;

        /**
        $doc */
        final class $clase
        {
        $cuerpo
            private function __construct()
            {
            }
        }

        PHP;
}

function generarContrato(string $version): string
{
    $encabezado = ENCABEZADO;
    $literal = literal($version);

    return <<<PHP
        <?php

        $encabezado

        declare(strict_types=1);

        namespace Enrolamiento\\Generated;

        /**
         * El contrato del que se generó este SDK.
         *
         * @internal Use `ClienteEnrolamiento::VERSION_DEL_CONTRATO`.
         */
        final class Contrato
        {
            /** `info.version` del contrato (`contract/openapi.json`). */
            public const VERSION_DEL_CONTRATO = $literal;

            private function __construct()
            {
            }
        }

        PHP;
}

/**
 * @param list<array<string,mixed>> $operaciones
 */
function generarOperaciones(string $version, array $operaciones): string
{
    usort($operaciones, static fn (array $a, array $b): int => strcmp((string) $a['id'], (string) $b['id']));
    $campos = ['id', 'grupo', 'nombre', 'metodo', 'ruta', 'enRuta', 'enQuery', 'enCabecera', 'enCuerpo', 'cuerpo',
        'idempotente', 'irreversible', 'ambiente', 'ambienteObligatorio', 'queryFija', 'reintentable'];
    $entradas = '';
    foreach ($operaciones as $op) {
        $entradas .= '            ' . literal($op['id']) . " => new Operacion(\n";
        foreach ($campos as $campo) {
            $entradas .= '                ' . $campo . ': ' . literal($op[$campo], 4) . ",\n";
        }
        $entradas .= "            ),\n";
    }
    $cantidad = count($operaciones);
    $encabezado = ENCABEZADO;

    return <<<PHP
        <?php

        $encabezado

        declare(strict_types=1);

        namespace Enrolamiento\\Generated;

        use Enrolamiento\\Interno\\Operacion;

        /**
         * Las $cantidad operaciones del contrato $version, por `operationId`. Los alias (`x-alias-de`) no están.
         *
         * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
         */
        final class Operaciones
        {
            /** @var array<string, Operacion>|null */
            private static ?array \$todas = null;

            private function __construct()
            {
            }

            /**
             * @return array<string, Operacion>
             */
            public static function todas(): array
            {
                return self::\$todas ??= [
        $entradas        ];
            }
        }

        PHP;
}

/**
 * Un valor del catálogo como literal de PHP: textos entre comillas simples, listas y mapas entre corchetes. En una
 * línea si cabe en el ancho; si no, un elemento por línea.
 */
function literal(mixed $valor, int $nivel = 0): string
{
    if (is_string($valor)) {
        return "'" . strtr($valor, ['\\' => '\\\\', "'" => "\\'"]) . "'";
    }
    if (is_bool($valor)) {
        return $valor ? 'true' : 'false';
    }
    if (is_int($valor)) {
        return (string) $valor;
    }
    if ($valor === null) {
        return 'null';
    }
    if (!is_array($valor)) {
        throw new RuntimeException('valor sin literal en el catálogo: ' . get_debug_type($valor));
    }
    if ($valor === []) {
        return '[]';
    }
    $esLista = array_is_list($valor);
    $elementos = [];
    foreach ($valor as $clave => $elemento) {
        $elementos[] = ($esLista ? '' : literal((string) $clave) . ' => ') . literal($elemento, $nivel + 1);
    }
    $enLinea = '[' . implode(', ', $elementos) . ']';
    if (strlen($enLinea) + 4 * $nivel + 30 <= ANCHO && !str_contains($enLinea, "\n")) {
        return $enLinea;
    }
    $sangria = str_repeat('    ', $nivel + 1);

    return "[\n" . $sangria . implode(",\n" . $sangria, $elementos) . ",\n" . str_repeat('    ', $nivel) . ']';
}

/**
 * @return list<string> Los .php bajo la carpeta, con la ruta relativa a ella y `/` como separador, ordenados.
 */
function archivosPhp(string $carpeta): array
{
    if (!is_dir($carpeta)) {
        return [];
    }
    $archivos = [];
    $iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($carpeta, FilesystemIterator::SKIP_DOTS));
    foreach ($iterador as $archivo) {
        if ($archivo instanceof SplFileInfo && $archivo->isFile() && $archivo->getExtension() === 'php') {
            $archivos[] = str_replace('\\', '/', substr($archivo->getPathname(), strlen($carpeta) + 1));
        }
    }
    sort($archivos, SORT_STRING);

    return $archivos;
}

function escribir(string $ruta, string $contenido): void
{
    $directorio = dirname($ruta);
    if (!is_dir($directorio) && !mkdir($directorio, 0777, true) && !is_dir($directorio)) {
        throw new RuntimeException("no se pudo crear $directorio.");
    }
    $temporal = $ruta . '.tmp';
    if (file_put_contents($temporal, $contenido) !== strlen($contenido) || !rename($temporal, $ruta)) {
        @unlink($temporal);
        throw new RuntimeException("no se pudo escribir $ruta.");
    }
}
