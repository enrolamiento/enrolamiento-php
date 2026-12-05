<?php

/*
 * Prueba del paquete: el SDK instalado con Composer desde este repositorio (composer.json de esta carpeta, repositorio
 * `path` copiado, no enlazado), sin Guzzle ni otro cliente HTTP, llama a `certificaciones->v1->stats()` con el
 * transporte curl contra un `php -S` local que responde el ejemplo del contrato. Sale con 0 si recibe `Total`.
 *
 *     composer install && php run.php
 */

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;

/** Escribe el motivo en la salida de error y termina con 1. */
function fallar(string $motivo): never
{
    fwrite(STDERR, "FALLA: {$motivo}\n");
    exit(1);
}

// Solo el SDK y sus dependencias PSR: ningún cliente HTTP que el transporte curl pudiera estar usando sin saberlo.
$instalados = json_decode((string) file_get_contents(__DIR__ . '/vendor/composer/installed.json'), true);
$nombres = array_map(static fn (array $paquete): string => $paquete['name'], $instalados['packages'] ?? $instalados);
sort($nombres);
$esperados = ['enrolamiento/enrolamiento', 'psr/http-client', 'psr/http-factory', 'psr/http-message'];
if ($nombres !== $esperados) {
    fallar('paquetes instalados inesperados: ' . implode(', ', $nombres));
}

// Composer copia el paquete (`symlink: false`) con las exclusiones de `.gitattributes`, como el archivo que publica:
// lo instalado no trae las pruebas, las herramientas ni el contrato.
$paquete = __DIR__ . '/vendor/enrolamiento/enrolamiento';
if (is_link($paquete) || !is_file($paquete . '/src/ClienteEnrolamiento.php')) {
    fallar('el paquete no quedó copiado en vendor/enrolamiento/enrolamiento.');
}
foreach (['tests', 'tools', 'contract', 'vendor'] as $carpeta) {
    if (file_exists($paquete . '/' . $carpeta)) {
        fallar("el paquete instalado trae {$carpeta}/.");
    }
}

$socket = stream_socket_server('tcp://127.0.0.1:0', $numero, $texto);
if ($socket === false) {
    fallar("no se consiguió un puerto libre: {$texto}");
}
$puerto = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
fclose($socket);

$salida = (string) tempnam(sys_get_temp_dir(), 'enrolamiento-paquete-');
$entorno = getenv();
unset($entorno['PHP_CLI_SERVER_WORKERS']);
$servidor = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:{$puerto}", __DIR__ . '/servidor.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $salida, 'a'], 2 => ['file', $salida, 'a']],
    $tuberias,
    __DIR__,
    $entorno,
);
if (!is_resource($servidor)) {
    fallar('no arrancó php -S.');
}

// `exit` no corre los `finally`: dentro del try, una falla se lanza, para que el servidor siempre se detenga.
$motivo = null;
try {
    $limite = microtime(true) + 10;
    $escucha = false;
    while (!$escucha && microtime(true) < $limite) {
        $conexion = @fsockopen('127.0.0.1', $puerto, $numero, $texto, 0.2);
        if (is_resource($conexion)) {
            fclose($conexion);
            $escucha = true;
        } else {
            usleep(50000);
        }
    }
    if (!$escucha) {
        throw new RuntimeException('php -S no quedó escuchando en 10 s: ' . (string) file_get_contents($salida));
    }

    $cliente = new ClienteEnrolamiento([
        'urlBase' => "http://127.0.0.1:{$puerto}",
        'usuario' => '11111111-1',
        'apikey' => 'cualquiera',
        'ambiente' => 0,
    ]);
    $stats = $cliente->certificaciones->v1->stats();
    if (!is_array($stats) || !is_int($stats['Total'] ?? null)) {
        throw new RuntimeException('la respuesta no trae Total: ' . var_export($stats, true));
    }
    echo 'enrolamiento-php ', ClienteEnrolamiento::VERSION, ' (contrato ', ClienteEnrolamiento::VERSION_DEL_CONTRATO,
        ', PHP ', PHP_VERSION, ', ', PHP_OS_FAMILY, "): stats() respondió Total = {$stats['Total']}\n";
} catch (EnrolamientoError | RuntimeException $error) {
    $motivo = $error instanceof EnrolamientoError
        ? get_class($error) . ': ' . $error->getMessage()
        : $error->getMessage();
} finally {
    proc_terminate($servidor);
    proc_close($servidor);
    @unlink($salida);
}

if ($motivo !== null) {
    fallar($motivo);
}
exit(0);
