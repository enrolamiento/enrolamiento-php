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
//
// Preparar una versión (RELEASING.md, paso 1):
//
//      php tools/release-notes.php preparar 0.3.0          (o `composer preparar -- 0.3.0`)
//      php tools/release-notes.php preparar 0.3.0 --fecha 2026-12-20
//
// Cambia el árbol de trabajo y no commitea: pone la versión en todos los archivos que la llevan (archivosConVersion())
// y en CHANGELOG.md cambia el título `## Sin publicar` por `## 0.3.0 - <fecha>`, con una sección `## Sin publicar`
// nueva y vacía arriba. La fecha es la de hoy en UTC, salvo con --fecha. Sale con 1 sin tocar nada si la versión no es
// X.Y.Z (sin la v ni sufijos) o no es mayor que ClienteEnrolamiento::VERSION, si el CHANGELOG ya tiene la versión, no
// tiene `## Sin publicar` o esa sección está vacía, o si un archivo no trae la versión actual donde se la espera. Con
// --raiz trabaja sobre otra copia del repositorio (las pruebas).

declare(strict_types=1);

exit(principal(array_slice($argv, 1)));

/**
 * @param list<string> $argumentos
 */
function principal(array $argumentos): int
{
    if (($argumentos[0] ?? null) === 'preparar') {
        return principalDePreparar(array_slice($argumentos, 1));
    }
    $verificar = ($argumentos[0] ?? null) === '--verificar';
    if ($verificar) {
        array_shift($argumentos);
    }
    if (count($argumentos) < 1 || count($argumentos) > 2) {
        fwrite(STDERR, "Uso: php tools/release-notes.php [--verificar] <versión> [<CHANGELOG.md>]\n"
            . "     php tools/release-notes.php preparar <X.Y.Z> [--fecha AAAA-MM-DD] [--raiz <carpeta>]\n");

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

/**
 * Los archivos que llevan la versión del SDK, relativos a la raíz del repositorio, y dónde: la versión va en el lugar
 * de `%s`, y cada patrón aparece una sola vez en su archivo. `tests/PrepararTest.php` comprueba que en el repositorio
 * no haya otro archivo con la versión actual. Una función y no una constante: el `exit` de arriba corre antes de que
 * se defina una constante de este archivo.
 *
 * @return array<string, string>
 */
function archivosConVersion(): array
{
    return [
        'src/ClienteEnrolamiento.php' => "public const VERSION = '%s';",
        'tests/ConstantesTest.php' => "self::assertSame('%s', ClienteEnrolamiento::VERSION);",
        'tests/PedidoTest.php' => "self::assertSame('enrolamiento-php/%s', \$sinCuerpo['user-agent']);",
    ];
}

/**
 * @param list<string> $argumentos
 */
function principalDePreparar(array $argumentos): int
{
    $version = null;
    $fecha = gmdate('Y-m-d');
    $raiz = dirname(__DIR__);
    for ($i = 0; $i < count($argumentos); $i++) {
        $argumento = $argumentos[$i];
        $valor = $argumentos[$i + 1] ?? '--';
        if (($argumento === '--fecha' || $argumento === '--raiz') && !str_starts_with($valor, '--')) {
            $i++;
            if ($argumento === '--fecha') {
                $fecha = $valor;
            } else {
                $raiz = $valor;
            }
        } elseif ($version === null && !str_starts_with($argumento, '--')) {
            $version = $argumento;
        } else {
            $version = null;
            break;
        }
    }
    if ($version === null) {
        fwrite(STDERR, "Uso: php tools/release-notes.php preparar <X.Y.Z> [--fecha AAAA-MM-DD] [--raiz <carpeta>]\n");

        return 2;
    }
    try {
        $cambios = preparar($raiz, $version, $fecha);
    } catch (RuntimeException $error) {
        fwrite(STDERR, "preparar: {$error->getMessage()} No se cambió ningún archivo.\n");

        return 1;
    }
    // Primero se arman todos los archivos y después se escriben: un error no deja la versión a medio subir.
    foreach ($cambios as $archivo => $contenido) {
        if (file_put_contents("{$raiz}/{$archivo}", $contenido) === false) {
            fwrite(STDERR, "preparar: no se pudo escribir {$archivo}.\n");

            return 2;
        }
    }
    echo "Versión {$version} preparada con fecha {$fecha}: ", implode(', ', array_keys($cambios)), ".\n";
    echo "Revise el diff (git diff), commitéelo y llévelo a main (RELEASING.md).\n";

    return 0;
}

/**
 * Lo que cambia `preparar`, sin escribirlo: el contenido nuevo de cada archivo, por su ruta relativa a la raíz.
 *
 * @return array<string, string>
 *
 * @throws RuntimeException Si algo impide preparar la versión.
 */
function preparar(string $raiz, string $version, string $fecha): array
{
    if (preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/', $version) !== 1) {
        // Sin repetir el valor: puede ser cualquier cosa.
        throw new RuntimeException('la versión tiene que ser X.Y.Z (por ejemplo 0.3.0), sin la v ni sufijos.');
    }
    $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    if ($dia === false || $dia->format('Y-m-d') !== $fecha) {
        throw new RuntimeException('la fecha tiene que ser AAAA-MM-DD y existir.');
    }

    $cliente = leer($raiz, 'src/ClienteEnrolamiento.php');
    if (preg_match("/public const VERSION = '([^']*)';/", $cliente, $coincidencia) !== 1) {
        throw new RuntimeException('no se encontró ClienteEnrolamiento::VERSION en src/ClienteEnrolamiento.php.');
    }
    $actual = $coincidencia[1];
    if (version_compare($version, $actual, '<=')) {
        throw new RuntimeException("la versión {$version} no es mayor que la actual, {$actual}.");
    }

    $cambios = [];
    foreach (archivosConVersion() as $archivo => $patron) {
        $texto = leer($raiz, $archivo);
        $antes = sprintf($patron, $actual);
        $veces = substr_count($texto, $antes);
        if ($veces !== 1) {
            throw new RuntimeException(
                "{$archivo} tiene que traer una vez «{$antes}», y lo trae {$veces}: "
                . 'corrija el archivo o archivosConVersion().',
            );
        }
        $cambios[$archivo] = str_replace($antes, sprintf($patron, $version), $texto);
    }
    $cambios['CHANGELOG.md'] = changelogPreparado(leer($raiz, 'CHANGELOG.md'), $version, $fecha);

    return $cambios;
}

/**
 * El CHANGELOG con `## Sin publicar` fechado como `## <version> - <fecha>` y una sección `## Sin publicar` vacía
 * arriba. Respeta el fin de línea del archivo.
 *
 * @throws RuntimeException
 */
function changelogPreparado(string $changelog, string $version, string $fecha): string
{
    $lineas = lineas($changelog);
    try {
        indiceDelTitulo($lineas, $version);
        $repetida = true;
    } catch (RuntimeException) {
        $repetida = false;
    }
    if ($repetida) {
        throw new RuntimeException("el CHANGELOG ya tiene la versión {$version}.");
    }
    $enCodigo = dentroDeCodigo($lineas);
    $indice = null;
    foreach ($lineas as $i => $linea) {
        if (!$enCodigo[$i] && rtrim($linea) === '## Sin publicar') {
            $indice = $i;
            break;
        }
    }
    if ($indice === null) {
        throw new RuntimeException('el CHANGELOG no tiene la sección «## Sin publicar».');
    }
    if (notasDeVersion($changelog, 'Sin publicar') === '') {
        throw new RuntimeException(
            'la sección «## Sin publicar» del CHANGELOG está vacía: escriba qué cambia en la versión.',
        );
    }
    array_splice($lineas, $indice, 1, ['## Sin publicar', '', "## {$version} - {$fecha}"]);
    $fin = str_contains($changelog, "\r\n") ? "\r\n" : "\n";

    return implode($fin, $lineas);
}

function leer(string $raiz, string $archivo): string
{
    $texto = @file_get_contents("{$raiz}/{$archivo}");
    if ($texto === false) {
        throw new RuntimeException("no se pudo leer {$archivo}.");
    }

    return $texto;
}
