<?php

/**
 * Genera src/Generated/ desde contract/catalog.json (guía 11).
 *
 *   php tools/generate.php           escribe los archivos y borra los .php de src/Generated/ que ya no genera.
 *   php tools/generate.php --check   no escribe: sale 1 y nombra los archivos si lo generado difiere de lo que hay.
 *
 * Sale 2 si el catálogo no tiene la forma esperada (formato 1, README de sdk-conformance, «El catálogo»).
 * La salida es determinista: los mismos bytes para el mismo catálogo.
 */

declare(strict_types=1);

const ENCABEZADO = '// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.';
const FORMATO_DEL_CATALOGO = 1;
const ANCHO = 120;

exit(principal(array_slice($argv, 1)));

/**
 * @param list<string> $argumentos
 */
function principal(array $argumentos): int
{
    $raiz = dirname(__DIR__);
    $comprobar = false;
    foreach ($argumentos as $argumento) {
        if ($argumento !== '--check') {
            fwrite(STDERR, "Uso: php tools/generate.php [--check]\n");

            return 2;
        }
        $comprobar = true;
    }

    try {
        $catalogo = leerCatalogo($raiz . '/contract/catalog.json');
        $archivos = generar($catalogo);
    } catch (RuntimeException $e) {
        fwrite(STDERR, 'tools/generate.php: ' . $e->getMessage() . "\n");

        return 2;
    }

    $carpeta = $raiz . '/src/Generated';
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
            fwrite(STDERR, "difiere de lo que genera el catálogo: src/Generated/$relativo\n");
        }
        foreach ($sobrantes as $relativo) {
            fwrite(STDERR, "el generador no escribe este archivo: src/Generated/$relativo\n");
        }
        fwrite(STDERR, "Corra «composer generate» y commitee el resultado.\n");

        return 1;
    }

    try {
        foreach ($distintos as $relativo) {
            escribir($carpeta . '/' . $relativo, $archivos[$relativo]);
            fwrite(STDOUT, "escrito src/Generated/$relativo\n");
        }
        foreach ($sobrantes as $relativo) {
            if (!unlink($carpeta . '/' . $relativo)) {
                throw new RuntimeException("no se pudo borrar src/Generated/$relativo.");
            }
            fwrite(STDOUT, "borrado src/Generated/$relativo\n");
        }
    } catch (RuntimeException $e) {
        fwrite(STDERR, 'tools/generate.php: ' . $e->getMessage() . "\n");

        return 2;
    }

    return 0;
}

/**
 * @return array{versionDelContrato: string, operaciones: list<array<string,mixed>>}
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
    if (!is_string($catalogo['versionDelContrato'] ?? null) || $catalogo['versionDelContrato'] === '') {
        throw new RuntimeException('el catálogo no trae versionDelContrato.');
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
    if ($problemas !== []) {
        throw new RuntimeException("el catálogo tiene problemas:\n  " . implode("\n  ", $problemas));
    }

    /** @var array{versionDelContrato: string, operaciones: list<array<string,mixed>>} */
    return $catalogo;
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
 * @param array{versionDelContrato: string, operaciones: list<array<string,mixed>>} $catalogo
 *
 * @return array<string,string> Ruta relativa a src/Generated/ → contenido.
 */
function generar(array $catalogo): array
{
    return [
        'Contrato.php' => generarContrato($catalogo['versionDelContrato']),
        'Operaciones.php' => generarOperaciones($catalogo['versionDelContrato'], $catalogo['operaciones']),
    ];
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
