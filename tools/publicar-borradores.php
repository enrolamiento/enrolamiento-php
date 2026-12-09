<?php

// Qué borradores de GitHub Release se pueden publicar: los de una versión que Packagist ya lista y cuya etiqueta
// existe. Lo usa el flujo `Publish drafts` (.github/workflows/publicar-borradores.yml), que baja los tres datos y
// publica lo que este script escribe; el script no usa la red ni cambia nada.
//
// Uso: php tools/publicar-borradores.php <releases.json> <packagist.json> <etiquetas.txt>
//
// - releases.json: la salida de `gh release list --json tagName,name,isDraft`.
// - packagist.json: https://repo.packagist.org/p2/enrolamiento/enrolamiento.json.
// - etiquetas.txt: la salida de `git ls-remote --tags --refs origin` (`<sha>\trefs/tags/<etiqueta>` por línea).
//
// Escribe en stdout la etiqueta de cada borrador que se puede publicar, una por línea, y en stderr por qué deja cada
// uno de los demás. Un borrador se publica solo si su etiqueta es `vX.Y.Z`, su título es el mismo `vX.Y.Z` (los que
// crea release.yml), Packagist lista la versión `vX.Y.Z` y la etiqueta existe en el repositorio. Sale con 0 aunque no
// haya nada que publicar, y con 2 si faltan argumentos o un archivo no se puede leer o no tiene la forma esperada.

declare(strict_types=1);

const PAQUETE = 'enrolamiento/enrolamiento';

exit(principal(array_slice($argv, 1)));

/**
 * @param list<string> $argumentos
 */
function principal(array $argumentos): int
{
    if (count($argumentos) !== 3) {
        fwrite(STDERR, "Uso: php tools/publicar-borradores.php <releases.json> <packagist.json> <etiquetas.txt>\n");

        return 2;
    }
    try {
        $borradores = borradores(leerArchivo($argumentos[0]));
        $versiones = $borradores === [] ? [] : versionesEnPackagist(leerArchivo($argumentos[1]));
        $etiquetas = etiquetas(leerArchivo($argumentos[2]));
    } catch (RuntimeException $error) {
        fwrite(STDERR, "publicar-borradores: {$error->getMessage()}\n");

        return 2;
    }
    if ($borradores === []) {
        fwrite(STDERR, "No hay borradores.\n");

        return 0;
    }
    foreach ($borradores as [$etiqueta, $titulo]) {
        $motivo = motivoParaDejarlo($etiqueta, $titulo, $versiones, $etiquetas);
        if ($motivo === null) {
            echo $etiqueta, "\n";
            fwrite(STDERR, "{$etiqueta}: Packagist ya la lista y la etiqueta existe; se publica.\n");
        } else {
            fwrite(STDERR, "{$etiqueta}: queda como borrador, {$motivo}.\n");
        }
    }

    return 0;
}

/**
 * Por qué un borrador no se publica todavía, o null si se puede publicar.
 *
 * @param array<string, true> $versiones
 * @param array<string, true> $etiquetas
 */
function motivoParaDejarlo(string $etiqueta, string $titulo, array $versiones, array $etiquetas): ?string
{
    if (preg_match('/^v(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/', $etiqueta) !== 1) {
        return 'su etiqueta no es vX.Y.Z';
    }
    if ($titulo !== $etiqueta) {
        return "su título no es {$etiqueta}";
    }
    if (!isset($versiones[$etiqueta])) {
        return 'Packagist todavía no la lista';
    }
    if (!isset($etiquetas[$etiqueta])) {
        return 'la etiqueta no existe en el repositorio';
    }

    return null;
}

/**
 * Los borradores, como pares [etiqueta, título], en el orden del archivo.
 *
 * @return list<array{0: string, 1: string}>
 *
 * @throws RuntimeException
 */
function borradores(string $json): array
{
    $releases = json_decode($json, true);
    if (!is_array($releases) || !array_is_list($releases)) {
        throw new RuntimeException('la lista de releases no es un arreglo JSON.');
    }
    $borradores = [];
    foreach ($releases as $release) {
        if (!is_array($release) || !is_string($release['tagName'] ?? null) || !is_string($release['name'] ?? null)
            || !is_bool($release['isDraft'] ?? null)) {
            throw new RuntimeException('un release de la lista no trae tagName, name e isDraft.');
        }
        if ($release['isDraft']) {
            $borradores[] = [$release['tagName'], $release['name']];
        }
    }

    return $borradores;
}

/**
 * Las versiones del paquete que lista Packagist (el campo `version`, `v0.2.0`), como claves.
 *
 * @return array<string, true>
 *
 * @throws RuntimeException
 */
function versionesEnPackagist(string $json): array
{
    $datos = json_decode($json, true);
    $paquete = is_array($datos) && is_array($datos['packages'] ?? null) ? ($datos['packages'][PAQUETE] ?? null) : null;
    if (!is_array($paquete)) {
        throw new RuntimeException('la respuesta de Packagist no trae el paquete ' . PAQUETE . '.');
    }
    $versiones = [];
    foreach ($paquete as $version) {
        if (is_array($version) && is_string($version['version'] ?? null)) {
            $versiones[$version['version']] = true;
        }
    }

    return $versiones;
}

/**
 * Las etiquetas del repositorio, como claves, de las líneas `<sha>\trefs/tags/<etiqueta>` de `git ls-remote`.
 *
 * @return array<string, true>
 */
function etiquetas(string $texto): array
{
    $etiquetas = [];
    foreach (preg_split('/\r\n|\n|\r/', $texto) ?: [] as $linea) {
        if (preg_match('#^[0-9a-f]{40,64}\trefs/tags/([^\s^]+)$#', $linea, $coincidencia) === 1) {
            $etiquetas[$coincidencia[1]] = true;
        }
    }

    return $etiquetas;
}

/**
 * @throws RuntimeException
 */
function leerArchivo(string $archivo): string
{
    $texto = @file_get_contents($archivo);
    if ($texto === false) {
        throw new RuntimeException("no se pudo leer {$archivo}.");
    }

    return $texto;
}
