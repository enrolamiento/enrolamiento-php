<?php

/*
 * El SDK no exige ext-mbstring, y PHPUnit sí (lo comprueba al arrancar y usa mb_* en sus aserciones). Este script
 * verifica sin PHPUnit lo que depende de leer UTF-8: Utf8::reparar contra la tabla 3-8 de Unicode y el corpus de
 * tests/fixtures, la clasificación de un error con bytes inválidos y un 2xx con bytes inválidos. Lo corre la pata
 * «sin ext-mbstring» de la integración continua con --exigir-sin-mbstring; con mbstring lo corre también
 * tests/SinMbstringTest.php, para que no deje de funcionar. Sale con 0 si todo pasa.
 *
 *     php tests/sin-mbstring/verificar.php [--exigir-sin-mbstring]
 */

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\ErrorDeApi;
use Enrolamiento\ErrorDeFramework;
use Enrolamiento\ErrorDeNegocio;
use Enrolamiento\Interno\ClasificadorDeErrores;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Interno\Utf8;
use Enrolamiento\Tests\Falsos\TransporteFalso;

const FFFD = "\u{FFFD}";

$fallas = [];
$verificar = static function (bool $cumple, string $que) use (&$fallas): void {
    if (!$cumple) {
        $fallas[] = $que;
    }
};

$conMbstring = extension_loaded('mbstring') || function_exists('mb_strlen');
if (in_array('--exigir-sin-mbstring', $argv, true) && $conMbstring) {
    fwrite(STDERR, "FALLA: ext-mbstring está cargada (o hay un polyfill): esta corrida no prueba nada sin ella.\n");
    exit(1);
}

// U1: la tabla 3-8 y el corpus del oráculo de Python.
$verificar(
    Utf8::reparar((string) hex2bin('61F18080E180C262806380BF64')) === 'a' . FFFD . FFFD . FFFD . 'b' . FFFD . 'c' . FFFD . FFFD . 'd',
    'la tabla 3-8',
);
$corpus = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/utf8-corpus.json'), true, 512, JSON_THROW_ON_ERROR);
$distintos = 0;
foreach ($corpus['casos'] as $caso) {
    if (bin2hex(Utf8::reparar((string) hex2bin($caso['entrada']))) !== $caso['esperado']) {
        $distintos++;
    }
}
$verificar(count($corpus['casos']) === 5000 && $distintos === 0, "el corpus: {$distintos} casos distintos del oráculo");

// U4: la clasificación de un error.
$error = ClasificadorDeErrores::clasificar('certificaciones_v1_stats', 400, [], "CERT_EN_PROCESO:X\xE2\x82Y");
$verificar(
    $error instanceof ErrorDeNegocio && $error->codigo === 'CERT_EN_PROCESO' && $error->mensaje === 'X' . FFFD . 'Y'
        && $error->cuerpo === "CERT_EN_PROCESO:X\xE2\x82Y",
    'CODIGO: con bytes inválidos',
);
$error = ClasificadorDeErrores::clasificar('certificaciones_v1_stats', 500, [], "{\"Message\":\"X\xC0\xAFY\"}");
$verificar($error instanceof ErrorDeFramework && $error->mensaje === 'X' . FFFD . FFFD . 'Y', 'el Message del framework');
$error = ClasificadorDeErrores::clasificar('certificaciones_v1_stats', 403, [], "\xA0<head>");
$verificar($error->mensaje === FFFD . '<head>', 'A0 <head> no es HTML');

// U2: un 2xx.
$transporte = new TransporteFalso(
    new RespuestaCruda(200, [], "\xEF\xBB\xBF{\"Comentario\":\"X\xE2\x82Y\"}"),
    new RespuestaCruda(200, [], "\xEF\xBB{}"),
);
$cliente = ClienteEnrolamiento::paraPruebas(['usuario' => '11111111-1', 'apikey' => 'apikey-de-prueba'], $transporte);
$verificar($cliente->llamarJson('certificaciones_v1_stats') === ['Comentario' => 'X' . FFFD . 'Y'], 'BOM y JSON con bytes inválidos');
try {
    $cliente->llamarJson('certificaciones_v1_stats');
    $verificar(false, 'un BOM cortado no es JSON');
} catch (ErrorDeApi $e) {
    $verificar($e::class === ErrorDeApi::class && $e->cuerpo === "\xEF\xBB{}", 'un BOM cortado no es JSON');
}

if ($fallas !== []) {
    fwrite(STDERR, 'FALLA: ' . implode('; ', $fallas) . "\n");
    exit(1);
}
echo 'Lectura de UTF-8 correcta, ' . ($conMbstring ? 'con' : 'sin') . " ext-mbstring.\n";
