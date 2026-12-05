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
    '__class__', '__dir__', '__file__', '__function__', '__line__', '__method__', '__namespace__', '__property__',
    '__trait__',
];

/**
 * Los miembros de ClienteEnrolamiento que no son grupos (métodos y propiedades, de cualquier visibilidad, más el
 * método del rasgo GruposDelCliente). Un grupo del primer nivel que se llame así sale con 2: chocaría con ellos.
 * GeneradorTest comprueba por reflexión que la lista está al día.
 */
const MIEMBROS_DEL_CLIENTE = [
    '__construct', '__debugInfo', '__serialize', '__unserialize', 'paraPruebas', 'llamar', 'llamarJson',
    'autorizacion', 'transporte', 'crearTransporte', 'guardarPsr18', 'dormir', 'azar', 'iniciarGrupos',
    'usuario', 'apikey', 'ambiente', 'urlBase', 'timeoutMs', 'maxReintentos', 'esperaMaximaMs', 'cabeceras',
    'clienteHttp', 'fabricaDePedidos', 'fabricaDeFlujos',
];

/**
 * Los nombres que importan los archivos generados (`use …`) o que el rasgo de los grupos lleva como propio. Una clase
 * de grupo que se llame así (sin distinguir mayúsculas) chocaría con ellos y el archivo no compilaría: sale con 2.
 */
const NOMBRES_IMPORTADOS = ['ClienteEnrolamiento', 'EnrolamientoError', 'GruposDelCliente'];

/** Los miembros que el generador pone en cada clase de grupo, además de sus métodos y subgrupos. */
const MIEMBROS_DEL_GRUPO = ['__construct', '__debugInfo', 'llamar'];

/**
 * Un `$params` que trae un campo con alguno de estos nombres (en cualquier nivel) lleva `#[\SensitiveParameter]`
 * (decisión 5 del spec): `Contrasenna` o `Data` exactos, o un nombre que contiene alguno de los otros.
 */
const SENSIBLES_EXACTOS = ['Contrasenna', 'Data'];
const SENSIBLES_CONTENIDOS = ['apikey', 'contrasen', 'secreto', 'token'];

/** La forma de las opciones de cada llamada (`Pedido::OPCIONES_DE_LLAMADA`). */
const FORMA_DE_OPCIONES = 'array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>}';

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
    if (!is_string($op['resumen'] ?? null)) {
        $problemas[] = '«resumen» no es un texto.';
    }
    if (!is_array($op['parametros'] ?? null) || ($op['parametros'] !== [] && array_is_list($op['parametros']))) {
        $problemas[] = '«parametros» no es un mapa.';
    }
    if (!array_key_exists('respuesta', $op) || ($op['respuesta'] !== null && !is_array($op['respuesta']))) {
        $problemas[] = '«respuesta» no es un tipo ni null.';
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
    $raiz = arbolDeGrupos($catalogo['operaciones']);
    $archivos['GruposDelCliente.php'] = generarRasgoDelCliente($raiz);
    foreach (clasesDeGrupo($raiz) as $grupo) {
        $archivos['Grupos/' . $grupo['clase'] . '.php'] = generarGrupo($grupo, $catalogo['esquemas']);
    }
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

/**
 * `anulacion_masiva.anular` → `anulacionMasivaAnular`: un punto o un guion bajo junta las partes (guía 1, como Node).
 */
function camello(string $nombre): string
{
    $partes = preg_split('/[._]/', $nombre) ?: [];
    $camello = (string) array_shift($partes);
    foreach ($partes as $parte) {
        $camello .= ucfirst($parte);
    }

    return $camello;
}

function esReservada(string $nombre): bool
{
    return in_array(strtolower($nombre), RESERVADAS, true);
}

/**
 * @param list<string> $lista
 */
function estaEn(string $nombre, array $lista): bool
{
    return in_array(strtolower($nombre), array_map('strtolower', $lista), true);
}

/**
 * El árbol de grupos (`x-sdk-group`): cada nodo con su clase, sus subgrupos y sus métodos. Sale con 2 (RuntimeException)
 * si un nombre no es un identificador de PHP, es una palabra reservada o choca con otro: nunca se renombra solo.
 *
 * @param list<array<string,mixed>> $operaciones
 *
 * @return array{ruta: list<string>, clase: string, subgrupos: array<string, mixed>, metodos: array<string, array<string,mixed>>}
 */
function arbolDeGrupos(array $operaciones): array
{
    $raiz = ['ruta' => [], 'clase' => '', 'subgrupos' => [], 'metodos' => []];
    $problemas = [];
    $clases = [];
    usort($operaciones, static fn (array $a, array $b): int => strcmp((string) $a['id'], (string) $b['id']));
    foreach ($operaciones as $op) {
        $id = (string) $op['id'];
        /** @var list<string> $grupo */
        $grupo = $op['grupo'];
        if ($grupo === []) {
            $problemas[] = "$id: «grupo» está vacío.";
            continue;
        }
        $nodo = &$raiz;
        foreach ($grupo as $segmento) {
            $propiedad = camello($segmento);
            if (!esIdentificador($propiedad)) {
                $problemas[] = "$id: el grupo «{$segmento}» no da un nombre de propiedad de PHP.";
                continue 2;
            }
            if (!isset($nodo['subgrupos'][$propiedad])) {
                if (esReservada($propiedad)) {
                    $problemas[] = "$id: el grupo `{$propiedad}` es una palabra reservada de PHP.";
                    continue 2;
                }
                $ruta = [...$nodo['ruta'], $propiedad];
                $miembros = $nodo['ruta'] === [] ? MIEMBROS_DEL_CLIENTE : MIEMBROS_DEL_GRUPO;
                if (estaEn($propiedad, $miembros)) {
                    $problemas[] = "$id: el grupo `{$propiedad}` choca con un miembro de "
                        . ($nodo['ruta'] === [] ? 'ClienteEnrolamiento' : 'la clase del grupo') . '.';
                    continue 2;
                }
                foreach (array_keys($nodo['subgrupos']) as $otro) {
                    if (strtolower($otro) === strtolower($propiedad)) {
                        $problemas[] = "$id: el grupo `{$propiedad}` se llama como `{$otro}` (sin distinguir mayúsculas).";
                        continue 3;
                    }
                }
                $clase = implode('', array_map(static fn (string $parte): string => ucfirst($parte), $ruta));
                if (esReservada($clase) || isset($clases[strtolower($clase)])) {
                    $problemas[] = "$id: la clase de grupo `{$clase}` es una palabra reservada o ya la usa otro grupo.";
                    continue 2;
                }
                if (estaEn($clase, NOMBRES_IMPORTADOS)) {
                    $problemas[] = "$id: la clase de grupo `{$clase}` se llama como un nombre que importan los "
                        . 'archivos generados.';
                    continue 2;
                }
                $clases[strtolower($clase)] = true;
                $nodo['subgrupos'][$propiedad] = ['ruta' => $ruta, 'clase' => $clase, 'subgrupos' => [], 'metodos' => []];
            }
            $nodo = &$nodo['subgrupos'][$propiedad];
        }
        $metodo = camello((string) $op['nombre']);
        if (!esIdentificador($metodo)) {
            $problemas[] = "$id: el nombre «{$op['nombre']}» no da un nombre de método de PHP.";
        } elseif (esReservada($metodo)) {
            $problemas[] = "$id: el método `{$metodo}` es una palabra reservada de PHP.";
        } elseif (estaEn($metodo, MIEMBROS_DEL_GRUPO) || estaEn($metodo, array_keys($nodo['metodos']))) {
            $problemas[] = "$id: el método `{$metodo}` ya existe en su grupo.";
        } else {
            $nodo['metodos'][$metodo] = $op;
        }
        unset($nodo);
    }
    unset($nodo);
    // Un subgrupo y un método con el mismo nombre en una clase confundirían: `->v1` y `->v1()`.
    $pendientes = [$raiz];
    while ($pendientes !== []) {
        $nodo = array_pop($pendientes);
        foreach ($nodo['subgrupos'] as $propiedad => $subgrupo) {
            if (estaEn((string) $propiedad, array_keys($nodo['metodos']))) {
                $problemas[] = '`' . implode('->', $subgrupo['ruta']) . "`: el subgrupo `{$propiedad}` se llama como un método de su grupo.";
            }
            $pendientes[] = $subgrupo;
        }
    }
    if ($problemas !== []) {
        throw new RuntimeException("los grupos y los métodos tienen problemas:\n  " . implode("\n  ", $problemas));
    }

    return ordenarGrupo($raiz);
}

/**
 * @param array<string,mixed> $nodo
 *
 * @return array{ruta: list<string>, clase: string, subgrupos: array<string, mixed>, metodos: array<string, array<string,mixed>>}
 */
function ordenarGrupo(array $nodo): array
{
    ksort($nodo['subgrupos'], SORT_STRING);
    ksort($nodo['metodos'], SORT_STRING);
    foreach ($nodo['subgrupos'] as $propiedad => $subgrupo) {
        $nodo['subgrupos'][$propiedad] = ordenarGrupo($subgrupo);
    }

    /** @var array{ruta: list<string>, clase: string, subgrupos: array<string, mixed>, metodos: array<string, array<string,mixed>>} */
    return $nodo;
}

/**
 * Todos los grupos bajo la raíz, en orden.
 *
 * @param array{subgrupos: array<string, mixed>} $nodo
 *
 * @return list<array{ruta: list<string>, clase: string, subgrupos: array<string, mixed>, metodos: array<string, array<string,mixed>>}>
 */
function clasesDeGrupo(array $nodo): array
{
    $clases = [];
    /** @var array{ruta: list<string>, clase: string, subgrupos: array<string, mixed>, metodos: array<string, array<string,mixed>>} $subgrupo */
    foreach ($nodo['subgrupos'] as $subgrupo) {
        $clases[] = $subgrupo;
        array_push($clases, ...clasesDeGrupo($subgrupo));
    }

    return $clases;
}

/**
 * El rasgo que pone los grupos del primer nivel en ClienteEnrolamiento, como propiedades públicas de solo lectura.
 *
 * @param array{subgrupos: array<string, mixed>} $raiz
 */
function generarRasgoDelCliente(array $raiz): string
{
    $usos = '';
    $propiedades = '';
    $creaciones = '';
    /** @var array{clase: string} $grupo */
    foreach ($raiz['subgrupos'] as $propiedad => $grupo) {
        $usos .= "use Enrolamiento\\Generated\\Grupos\\{$grupo['clase']};\n";
        $propiedades .= "    /** Las operaciones de `\$cliente->{$propiedad}`. */\n"
            . "    public readonly {$grupo['clase']} \${$propiedad};\n\n";
        $creaciones .= "        \$this->{$propiedad} = new {$grupo['clase']}(\$this);\n";
    }
    $encabezado = ENCABEZADO;

    return <<<PHP
        <?php

        $encabezado

        declare(strict_types=1);

        namespace Enrolamiento\\Generated;

        $usos
        /**
         * Los grupos de operaciones de ClienteEnrolamiento, uno por `x-sdk-group` del contrato (guía 1).
         *
         * @internal Lo usa ClienteEnrolamiento: use los grupos desde el cliente.
         */
        trait GruposDelCliente
        {
        $propiedades    /** Crea los grupos; el constructor del cliente lo llama una vez. */
            private function iniciarGrupos(): void
            {
        $creaciones    }
        }

        PHP;
}

/**
 * La clase de un grupo: sus subgrupos como propiedades públicas de solo lectura y un método por operación.
 *
 * @param array{ruta: list<string>, clase: string, subgrupos: array<string, mixed>, metodos: array<string, array<string,mixed>>} $grupo
 * @param array<mixed> $esquemas
 */
function generarGrupo(array $grupo, array $esquemas): string
{
    $clase = $grupo['clase'];
    $acceso = '$cliente->' . implode('->', $grupo['ruta']);
    $miembros = '';
    $creaciones = '';
    $volcado = [];
    /** @var array{clase: string} $subgrupo */
    foreach ($grupo['subgrupos'] as $propiedad => $subgrupo) {
        $miembros .= "    /** Las operaciones de `{$acceso}->{$propiedad}`. */\n"
            . "    public readonly {$subgrupo['clase']} \${$propiedad};\n\n";
        $creaciones .= "        \$this->{$propiedad} = new {$subgrupo['clase']}(\$cliente);\n";
        $volcado[] = "'{$propiedad}' => \$this->{$propiedad}";
    }
    $usos = "use Enrolamiento\\ClienteEnrolamiento;\n";
    $metodos = '';
    if ($grupo['metodos'] !== []) {
        $usos .= "use Enrolamiento\\EnrolamientoError;\n";
        $miembros .= "    /** @var \\Closure(string, array<array-key, mixed>, array<array-key, mixed>): mixed */\n"
            . "    private readonly \\Closure \$llamar;\n\n";
        $creaciones = "        \$this->llamar = \$cliente->llamarJson(...);\n" . $creaciones;
        foreach ($grupo['metodos'] as $nombre => $op) {
            $metodos .= "\n" . generarMetodo((string) $nombre, $op, $esquemas);
        }
    }
    $debug = $volcado === [] ? '[]' : '[' . implode(', ', $volcado) . ']';
    $tipoDebug = $volcado === [] ? 'array{}' : 'array<string, object>';
    $encabezado = ENCABEZADO;

    return <<<PHP
        <?php

        $encabezado

        declare(strict_types=1);

        namespace Enrolamiento\\Generated\\Grupos;

        $usos
        /**
         * Las operaciones de `$acceso`.
         *
         * La crea el cliente: úsela desde él (`$acceso`), no la cree usted.
         */
        final class $clase
        {
        $miembros    /**
             * @internal La crea ClienteEnrolamiento.
             */
            public function __construct(ClienteEnrolamiento \$cliente)
            {
        $creaciones    }

            /**
             * Para `var_dump` y `print_r`: sin el cliente (ni sus credenciales), solo los subgrupos.
             *
             * @return $tipoDebug
             */
            public function __debugInfo(): array
            {
                return $debug;
            }
        $metodos}

        PHP;
}

/**
 * Un método público por operación: `$params` con la forma cerrada de sus parámetros, `$opciones` de la llamada, y la
 * respuesta decodificada con su forma abierta.
 *
 * @param array<string,mixed> $op
 * @param array<mixed>        $esquemas
 */
function generarMetodo(string $nombre, array $op, array $esquemas): string
{
    /** @var array<string, array<string,mixed>> $parametros */
    $parametros = $op['parametros'];
    // `ambiente` sale de la forma si la operación no lo recibe; si lo recibe, es opcional (puede venir del cliente) y
    // es 0 o 1 (guía 2), como lo valida Pedido.
    $tieneAmbiente = $op['ambiente'] !== 'no';
    $fijos = [];
    if ($tieneAmbiente) {
        $parametros['ambiente'] = ['tipo' => ['t' => 'enum', 'nombre' => 'Ambiente'], 'requerido' => false]
            + ($parametros['ambiente'] ?? []);
        $parametros['ambiente']['requerido'] = false;
        $fijos['ambiente'] = '0|1';
    } else {
        unset($parametros['ambiente']);
    }
    $requeridos = array_filter($parametros, static fn (array $p): bool => $p['requerido'] === true);
    $formaDeParams = $parametros === [] ? 'array{}' : TiposPhpDoc::forma($parametros, $esquemas, false, $fijos);

    if ($op['respuesta'] === null) {
        $retorno = 'null';
    } else {
        /** @var array<mixed> $respuesta */
        $respuesta = $op['respuesta'];
        // `null` también si la API responde 2xx sin cuerpo.
        $respuesta['anulable'] = true;
        $retorno = TiposPhpDoc::de($respuesta, $esquemas, true);
    }

    $doc = '     * ' . TiposPhpDoc::comentario(trim((string) $op['resumen']), '    ') . "\n     *\n";
    if ($op['irreversible'] === true) {
        $doc .= "     * **Irreversible.** No se puede deshacer: revise los parámetros antes de llamar.\n     *\n";
    }
    $doc .= "     * Operación `{$op['id']}` del contrato.\n     *\n"
        . etiqueta('@param', $formaDeParams, ' $params')
        . etiqueta('@param', FORMA_DE_OPCIONES, ' $opciones')
        . "     *\n"
        . etiqueta('@return', $retorno, '')
        . "     *\n"
        . "     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las\n"
        . "     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.\n";
    $sensible = tieneCampoSensible($parametros, $esquemas, []) ? '#[\SensitiveParameter] ' : '';
    $omision = $requeridos === [] ? ' = []' : '';
    $id = literal((string) $op['id']);

    return <<<PHP
            /**
        $doc     */
            public function $nombre(
                {$sensible}array \$params$omision,
                #[\SensitiveParameter] array \$opciones = [],
            ): mixed {
                return (\$this->llamar)($id, \$params, \$opciones);
            }

        PHP;
}

/**
 * Una etiqueta del docblock de un método, en varias líneas si no cabe en el ancho.
 */
function etiqueta(string $etiqueta, string $tipo, string $sufijo): string
{
    $prefijo = '     * ';
    $texto = $etiqueta . ' ' . partirTipo($tipo, 0, ANCHO - strlen($prefijo)) . $sufijo;

    return $prefijo . str_replace("\n", "\n" . $prefijo, $texto) . "\n";
}

/**
 * Un tipo de PHPDoc partido en varias líneas si no cabe en `$ancho` con su sangría: cada elemento de la primera forma
 * (`array{…}`) en su línea, y así hacia adentro. PHPStan y PhpStorm leen las formas en varias líneas.
 */
function partirTipo(string $tipo, int $sangria, int $ancho): string
{
    if ($sangria + strlen($tipo) + 16 <= $ancho) {
        return $tipo;
    }
    $apertura = null;
    $cierre = null;
    $profundidad = 0;
    $elementos = [];
    $desde = 0;
    for ($i = 0, $largo = strlen($tipo); $i < $largo; $i++) {
        $caracter = $tipo[$i];
        if ($caracter === "'") {
            // Una clave entre comillas simples: se salta entera, con sus escapes.
            for ($i++; $i < $largo && $tipo[$i] !== "'"; $i++) {
                if ($tipo[$i] === '\\') {
                    $i++;
                }
            }
            continue;
        }
        if ($apertura === null) {
            if ($caracter === '{') {
                $apertura = $i;
                $desde = $i + 1;
            }
            continue;
        }
        if (in_array($caracter, ['{', '<', '('], true)) {
            $profundidad++;
        } elseif (in_array($caracter, ['}', '>', ')'], true)) {
            if ($caracter === '}' && $profundidad === 0) {
                $elementos[] = substr($tipo, $desde, $i - $desde);
                $cierre = $i;
                break;
            }
            $profundidad--;
        } elseif ($caracter === ',' && $profundidad === 0) {
            $elementos[] = substr($tipo, $desde, $i - $desde);
            $desde = $i + 1;
        }
    }
    if ($apertura === null || $cierre === null) {
        return $tipo;
    }
    $texto = substr($tipo, 0, $apertura + 1) . "\n";
    foreach ($elementos as $elemento) {
        $elemento = trim($elemento);
        $texto .= str_repeat(' ', $sangria + 4) . partirTipo($elemento, $sangria + 4, $ancho)
            . ($elemento === '...' ? '' : ',') . "\n";
    }

    return $texto . str_repeat(' ', $sangria) . substr($tipo, $cierre);
}

/**
 * Si algún campo de los parámetros, en cualquier nivel (dentro de un objeto, una lista o un esquema), es sensible:
 * el PFX y su contraseña también viajan dentro de `Certificado`.
 *
 * @param array<mixed>       $propiedades
 * @param array<mixed>       $esquemas
 * @param array<string,true> $vistos Los esquemas ya revisados, para no dar vueltas.
 */
function tieneCampoSensible(array $propiedades, array $esquemas, array $vistos): bool
{
    foreach ($propiedades as $nombre => $propiedad) {
        $nombre = (string) $nombre;
        if (in_array($nombre, SENSIBLES_EXACTOS, true)) {
            return true;
        }
        foreach (SENSIBLES_CONTENIDOS as $parte) {
            if (str_contains(strtolower($nombre), $parte)) {
                return true;
            }
        }
        if (is_array($propiedad) && is_array($propiedad['tipo'] ?? null)
            && tipoConCampoSensible($propiedad['tipo'], $esquemas, $vistos)) {
            return true;
        }
    }

    return false;
}

/**
 * @param array<mixed>       $tipo
 * @param array<mixed>       $esquemas
 * @param array<string,true> $vistos
 */
function tipoConCampoSensible(array $tipo, array $esquemas, array $vistos): bool
{
    switch ($tipo['t'] ?? null) {
        case 'lista':
        case 'mapa':
            return is_array($tipo['de'] ?? null) && tipoConCampoSensible($tipo['de'], $esquemas, $vistos);
        case 'objeto':
            return is_array($tipo['propiedades'] ?? null) && tieneCampoSensible($tipo['propiedades'], $esquemas, $vistos);
        case 'ref':
            $nombre = $tipo['nombre'] ?? null;
            if (!is_string($nombre) || isset($vistos[$nombre]) || !is_array($esquemas[$nombre]['propiedades'] ?? null)) {
                return false;
            }
            $vistos[$nombre] = true;

            return tieneCampoSensible($esquemas[$nombre]['propiedades'], $esquemas, $vistos);
        default:
            return false;
    }
}
