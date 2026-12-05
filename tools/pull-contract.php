<?php

// Baja el contrato público de la API y lo escribe en contract/openapi.json, con las claves ordenadas y dos espacios
// de sangría, byte a byte igual que scripts/pull-contract.mjs del SDK de Node: así el diff entre versiones muestra
// solo lo que cambió.
//
// Uso: php tools/pull-contract.php [--from <archivo>] [--out <archivo>]
// Sin --from, lee https://developers.enrolamiento.cl/openapi.json (las pruebas lo cambian con la variable de entorno
// CONTRACT_URL). Sin --out, escribe en contract/openapi.json.

declare(strict_types=1);

const DESTINO = __DIR__ . '/../contract/openapi.json';
const ESPERA_MS = 30000;

/**
 * Valor de la opción `$nombre` (`--from`, `--out`), o null si no viene.
 *
 * @param list<string> $args
 */
function leerOpcion(array $args, string $nombre): ?string
{
    $i = array_search($nombre, $args, true);
    if ($i === false) {
        return null;
    }
    $archivo = $args[$i + 1] ?? '';
    if ($archivo === '') {
        throw new RuntimeException("{$nombre} necesita la ruta de un archivo");
    }

    return $archivo;
}

function urlDelContrato(): string
{
    $url = getenv('CONTRACT_URL');

    return is_string($url) && $url !== '' ? $url : 'https://developers.enrolamiento.cl/openapi.json';
}

function bajar(string $url): string
{
    $curl = curl_init($url);
    if ($curl === false) {
        throw new RuntimeException('no se pudo iniciar curl');
    }
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT_MS => ESPERA_MS,
        CURLOPT_CONNECTTIMEOUT_MS => ESPERA_MS,
        CURLOPT_USERAGENT => 'enrolamiento-php/pull-contract',
    ]);
    $cuerpo = curl_exec($curl);
    $error = curl_errno($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($error === CURLE_OPERATION_TIMEDOUT) {
        throw new RuntimeException(sprintf('%s no respondió en %d s', $url, ESPERA_MS / 1000));
    }
    if ($error !== 0 || !is_string($cuerpo)) {
        throw new RuntimeException(sprintf('%s: error de curl %d (%s)', $url, $error, curl_error($curl)));
    }
    if ($status !== 200) {
        throw new RuntimeException("{$url} respondió {$status}, se esperaba 200");
    }

    return $cuerpo;
}

/**
 * Copia el valor con las claves de cada objeto en el orden en que las escribe `JSON.stringify` tras el
 * `Object.keys(valor).sort()` de Node: primero las claves que son índices de arreglo en JavaScript, en orden numérico
 * (un objeto de JavaScript las recorre así sin importar el orden en que se agregaron); después las demás, ordenadas
 * como texto (por unidades UTF-16, que para estas claves es el orden de los bytes). Los arreglos conservan su orden.
 * Los objetos siguen siendo objetos, para que `{}` no salga como `[]`.
 */
function ordenarClaves(mixed $valor): mixed
{
    if (is_array($valor)) {
        return array_map(ordenarClaves(...), $valor);
    }
    if ($valor instanceof stdClass) {
        $propiedades = get_object_vars($valor);
        $claves = array_map('strval', array_keys($propiedades));
        $indices = array_values(array_filter($claves, esIndiceDeArreglo(...)));
        $otras = array_values(array_filter($claves, static fn (string $c): bool => !esIndiceDeArreglo($c)));
        usort($indices, static fn (string $a, string $b): int => (int) $a <=> (int) $b);
        sort($otras, SORT_STRING);
        $claves = array_merge($indices, $otras);
        $ordenado = new stdClass();
        foreach ($claves as $clave) {
            $ordenado->{$clave} = ordenarClaves($propiedades[$clave]);
        }

        return $ordenado;
    }

    return $valor;
}

/**
 * Si JavaScript trata la clave como índice de arreglo: un entero canónico (sin ceros a la izquierda ni signo) menor
 * que 2^32 − 1.
 */
function esIndiceDeArreglo(string $clave): bool
{
    return preg_match('/^(0|[1-9][0-9]*)$/', $clave) === 1
        && (strlen($clave) < 10 || (strlen($clave) === 10 && strcmp($clave, '4294967295') < 0));
}

/**
 * El JSON como lo escribe `JSON.stringify(valor, null, 2)` de JavaScript: dos espacios, sin escapar `/` ni lo que no
 * es ASCII.
 */
function comoNode(mixed $valor): string
{
    $json = json_encode(
        $valor,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS
            | JSON_THROW_ON_ERROR,
    );

    // JSON_PRETTY_PRINT sangra con cuatro espacios. Un texto JSON no tiene saltos de línea crudos, así que todo
    // espacio al comienzo de una línea es sangría.
    return preg_replace_callback(
        '/^(?: {4})+/m',
        static fn (array $m): string => str_repeat(' ', intdiv(strlen($m[0]), 2)),
        $json,
    ) ?? throw new RuntimeException('no se pudo cambiar la sangría');
}

/**
 * Escribe en `<destino>.tmp` y lo renombra sobre el destino: si algo falla a medio camino, el contrato anterior
 * queda intacto y no queda el temporal.
 */
function escribirAtomico(string $destino, string $contenido): void
{
    $temporal = $destino . '.tmp';
    try {
        $escritos = file_put_contents($temporal, $contenido);
        if ($escritos !== strlen($contenido)) {
            throw new RuntimeException("no se pudo escribir {$temporal}");
        }
        if (!rename($temporal, $destino)) {
            throw new RuntimeException("no se pudo reemplazar {$destino}");
        }
    } finally {
        if (is_file($temporal)) {
            unlink($temporal);
        }
    }
}

/** @param list<string> $args */
function main(array $args): void
{
    $origen = leerOpcion($args, '--from');
    $destino = leerOpcion($args, '--out') ?? DESTINO;
    $desde = $origen ?? urlDelContrato();

    if ($origen !== null) {
        $texto = file_get_contents($origen);
        if ($texto === false) {
            throw new RuntimeException("no se pudo leer {$origen}");
        }
    } else {
        $texto = bajar($desde);
    }

    try {
        $contrato = json_decode($texto, false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new RuntimeException("{$desde} no devolvió JSON ({$e->getMessage()})", 0, $e);
    }
    $version = $contrato instanceof stdClass ? ($contrato->openapi ?? null) : null;
    if (!is_string($version) || preg_match('/^3\.1(\.|$)/', $version) !== 1) {
        throw new RuntimeException(sprintf(
            '%s no es un contrato OpenAPI 3.1 (openapi: %s)',
            $desde,
            json_encode($version),
        ));
    }

    $carpeta = dirname($destino);
    if (!is_dir($carpeta) && !mkdir($carpeta, 0777, true) && !is_dir($carpeta)) {
        throw new RuntimeException("no se pudo crear {$carpeta}");
    }
    escribirAtomico($destino, comoNode(ordenarClaves($contrato)) . "\n");
    $versionDelContrato = $contrato->info->version ?? '?';
    fwrite(STDOUT, "{$destino} escrito desde {$desde} (versión {$versionDelContrato})\n");
}

try {
    main(array_slice($argv, 1));
} catch (Throwable $e) {
    fwrite(STDERR, 'pull-contract: ' . $e->getMessage() . "\n");
    exit(1);
}
