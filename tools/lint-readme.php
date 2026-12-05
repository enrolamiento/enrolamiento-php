<?php

// Revisa la sintaxis de cada bloque ```php de un Markdown con `php -l`: el código del README tiene que ser PHP válido
// en todas las versiones que soporta el SDK (la integración continua lo corre en cada una).
//
// Uso: php tools/lint-readme.php [<archivo.md> ...]   (por omisión, README.md)
//
// Un bloque que no empieza con `<?php` es un fragmento: se revisa con `<?php` antepuesto. Sale con 0 si todos pasan,
// con 1 si alguno falla, si un bloque no se cierra o si un archivo no tiene ningún bloque ```php (así un cambio de
// formato no deja la revisión sin nada que revisar), y con 2 si no puede leer un archivo.

declare(strict_types=1);

exit(principal(array_slice($argv, 1)));

/**
 * @param list<string> $archivos
 */
function principal(array $archivos): int
{
    if ($archivos === []) {
        $archivos = [dirname(__DIR__) . '/README.md'];
    }
    $fallas = 0;
    foreach ($archivos as $archivo) {
        $antes = $fallas;
        $texto = @file_get_contents($archivo);
        if ($texto === false) {
            fwrite(STDERR, "{$archivo}: no se pudo leer.\n");

            return 2;
        }
        try {
            $bloques = bloquesPhp($texto);
        } catch (RuntimeException $error) {
            fwrite(STDERR, "{$archivo}: {$error->getMessage()}\n");
            $fallas++;
            continue;
        }
        if ($bloques === []) {
            fwrite(STDERR, "{$archivo}: no tiene ningún bloque ```php.\n");
            $fallas++;
            continue;
        }
        foreach ($bloques as $linea => $codigo) {
            $error = revisar($codigo);
            if ($error !== null) {
                fwrite(STDERR, "{$archivo}:{$linea}: el bloque ```php no pasa php -l:\n{$error}\n");
                $fallas++;
            }
        }
        if ($fallas === $antes) {
            echo "{$archivo}: " . count($bloques) . " bloques ```php sin errores de sintaxis.\n";
        }
    }

    return $fallas === 0 ? 0 : 1;
}

/**
 * Los bloques ```php del texto, por la línea (desde 1) de su primera línea de código. Un bloque dentro de una lista
 * puede venir con sangría: se le quita la de su cerca de apertura.
 *
 * @return array<int, string>
 *
 * @throws RuntimeException Si un bloque ```php no se cierra.
 */
function bloquesPhp(string $texto): array
{
    $lineas = preg_split('/\r\n|\n|\r/', $texto) ?: [];
    $bloques = [];
    $abierto = null;
    $sangria = '';
    $codigo = [];
    foreach ($lineas as $i => $linea) {
        if ($abierto === null) {
            if (preg_match('/^(\s*)```php\s*$/', $linea, $coincidencia) === 1) {
                $abierto = $i + 2;
                $sangria = $coincidencia[1];
                $codigo = [];
            }
            continue;
        }
        if (preg_match('/^\s*```\s*$/', $linea) === 1) {
            $bloques[$abierto] = implode("\n", $codigo) . "\n";
            $abierto = null;
            continue;
        }
        $codigo[] = str_starts_with($linea, $sangria) ? substr($linea, strlen($sangria)) : $linea;
    }
    if ($abierto !== null) {
        throw new RuntimeException('el bloque ```php de la línea ' . ($abierto - 1) . ' no se cierra.');
    }

    return $bloques;
}

/**
 * La salida de `php -l` si el código no pasa; null si pasa.
 */
function revisar(string $codigo): ?string
{
    if (!str_starts_with(ltrim($codigo), '<?php')) {
        $codigo = "<?php\n" . $codigo;
    }
    $archivo = tempnam(sys_get_temp_dir(), 'enrolamiento-readme-');
    if ($archivo === false) {
        throw new RuntimeException('no se pudo crear un archivo temporal.');
    }
    try {
        file_put_contents($archivo, $codigo);
        $proceso = proc_open(
            [PHP_BINARY, '-d', 'display_errors=1', '-l', $archivo],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $tuberias,
        );
        if (!is_resource($proceso)) {
            throw new RuntimeException('no se pudo correr php -l.');
        }
        $salida = (string) stream_get_contents($tuberias[1]) . (string) stream_get_contents($tuberias[2]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);
        $codigoDeSalida = proc_close($proceso);
    } finally {
        @unlink($archivo);
    }

    return $codigoDeSalida === 0 ? null : trim(str_replace($archivo, '<bloque>', $salida));
}
