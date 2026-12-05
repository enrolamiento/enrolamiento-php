<?php

// Notas de una versión: su sección del CHANGELOG.md, sin el título `## X.Y.Z - …`, hasta el próximo `## `. El flujo
// `Release` (.github/workflows/release.yml) las usa de cuerpo del borrador de GitHub Release. Hace lo mismo que
// `scripts/notas-de-version.mjs` del SDK de Node y `tools/ReleaseNotes` del de .NET.
//
// Uso: php tools/release-notes.php 0.2.0 > notas.md
//      php tools/release-notes.php --verificar 0.2.0
//      Un último argumento opcional es el CHANGELOG que se lee; por omisión, el CHANGELOG.md del repositorio.
//
// Sin --verificar escribe las notas en stdout. Con --verificar no escribe nada: sale con 1 si el título de la versión
// no trae una fecha válida (`## 0.2.0 - 2026-12-05`), por ejemplo si todavía dice «Sin publicar», o si la sección está
// vacía. En los dos casos sale con 1, y el error va a stderr, si la versión no está en el CHANGELOG; con 2 si faltan
// argumentos o no puede leer el archivo.
//
// Una línea `## ` dentro de un bloque de código (entre cercas ``` o ~~~) no es un título: no corta la sección.

declare(strict_types=1);

exit(principal(array_slice($argv, 1)));

/**
 * @param list<string> $argumentos
 */
function principal(array $argumentos): int
{
    $verificar = ($argumentos[0] ?? null) === '--verificar';
    if ($verificar) {
        array_shift($argumentos);
    }
    if (count($argumentos) < 1 || count($argumentos) > 2) {
        fwrite(STDERR, "Uso: php tools/release-notes.php [--verificar] <versión> [<CHANGELOG.md>]\n");

        return 2;
    }
    $version = $argumentos[0];
    $archivo = $argumentos[1] ?? dirname(__DIR__) . '/CHANGELOG.md';
    $changelog = @file_get_contents($archivo);
    if ($changelog === false) {
        fwrite(STDERR, "release-notes: no se pudo leer {$archivo}.\n");

        return 2;
    }
    try {
        if ($verificar) {
            verificarPublicable($changelog, $version);
        } else {
            echo notasDeVersion($changelog, $version), "\n";
        }
    } catch (RuntimeException $error) {
        fwrite(STDERR, "release-notes: {$error->getMessage()}\n");

        return 1;
    }

    return 0;
}

/**
 * La sección `## <version> …` del CHANGELOG, sin su título y sin líneas en blanco al principio ni al final. El texto
 * después de la versión (la fecha o «Sin publicar») no importa.
 *
 * @throws RuntimeException Si el CHANGELOG no tiene la versión.
 */
function notasDeVersion(string $changelog, string $version): string
{
    $lineas = lineas($changelog);
    $enCodigo = dentroDeCodigo($lineas);
    $inicio = indiceDelTitulo($lineas, $version);
    $fin = count($lineas);
    for ($i = $inicio + 1; $i < count($lineas); $i++) {
        if (!$enCodigo[$i] && str_starts_with($lineas[$i], '## ')) {
            $fin = $i;
            break;
        }
    }
    $seccion = array_slice($lineas, $inicio + 1, $fin - $inicio - 1);
    while ($seccion !== [] && trim($seccion[0]) === '') {
        array_shift($seccion);
    }
    while ($seccion !== [] && trim($seccion[count($seccion) - 1]) === '') {
        array_pop($seccion);
    }

    return implode("\n", $seccion);
}

/**
 * Lanza si el título de la versión en el CHANGELOG no es `## <version> - AAAA-MM-DD` con una fecha que exista, o si su
 * sección está vacía: una versión que todavía dice «Sin publicar», sin fecha o sin notas no se publica.
 *
 * @throws RuntimeException
 */
function verificarPublicable(string $changelog, string $version): void
{
    $lineas = lineas($changelog);
    $titulo = rtrim($lineas[indiceDelTitulo($lineas, $version)]);
    if (preg_match('/^## \S+ - (\d{4}-\d{2}-\d{2})$/', $titulo, $coincidencia) !== 1) {
        throw new RuntimeException("el título de la versión {$version} en el CHANGELOG no trae la fecha: «{$titulo}».");
    }
    // createFromFormat acepta 2026-13-45 y lo corre al mes siguiente: la fecha vale solo si vuelve igual.
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $coincidencia[1]);
    if ($fecha === false || $fecha->format('Y-m-d') !== $coincidencia[1]) {
        throw new RuntimeException(
            "la fecha de la versión {$version} en el CHANGELOG no existe: «{$coincidencia[1]}».",
        );
    }
    if (notasDeVersion($changelog, $version) === '') {
        throw new RuntimeException("la sección de la versión {$version} en el CHANGELOG está vacía.");
    }
}

/**
 * @return list<string>
 */
function lineas(string $texto): array
{
    return preg_split('/\r\n|\n|\r/', $texto) ?: [];
}

/**
 * Para cada línea, si está dentro de un bloque de código cercado (las cercas incluidas). Una cerca abre con tres o
 * más ``` o ~~~ y cierra con una línea de solo el mismo carácter, al menos tantas veces; un bloque sin cerrar llega al
 * final.
 *
 * @param list<string> $lineas
 *
 * @return list<bool>
 */
function dentroDeCodigo(array $lineas): array
{
    $marcas = [];
    $cerca = null;
    foreach ($lineas as $linea) {
        if ($cerca === null) {
            if (preg_match('/^\s*(`{3,}|~{3,})/', $linea, $coincidencia) === 1) {
                $cerca = $coincidencia[1];
            }
            $marcas[] = $cerca !== null;
            continue;
        }
        $marcas[] = true;
        if (preg_match('/^\s*(`{3,}|~{3,})\s*$/', $linea, $coincidencia) === 1
            && $coincidencia[1][0] === $cerca[0]
            && strlen($coincidencia[1]) >= strlen($cerca)) {
            $cerca = null;
        }
    }

    return $marcas;
}

/**
 * El índice de la línea `## <version>` (sola o seguida de un espacio). Se compara texto, no una expresión regular:
 * los puntos de la versión no son comodines.
 *
 * @param list<string> $lineas
 *
 * @throws RuntimeException Si no está.
 */
function indiceDelTitulo(array $lineas, string $version): int
{
    $titulo = "## {$version}";
    $enCodigo = dentroDeCodigo($lineas);
    foreach ($lineas as $i => $linea) {
        if ($enCodigo[$i]) {
            continue;
        }
        if ($linea === $titulo || str_starts_with($linea, "{$titulo} ")) {
            return $i;
        }
    }
    throw new RuntimeException("el CHANGELOG no tiene la versión {$version}.");
}
