<?php

/*
 * El SDK no exige ext-mbstring, y PHPUnit sí (lo comprueba al arrancar y usa mb_* en sus aserciones). Este script
 * verifica sin PHPUnit lo que depende de leer UTF-8: Utf8::reparar contra la tabla 3-8 de Unicode y el corpus de
 * sdk-conformance (vectors/utf8-corpus.json, en la carpeta de ENROLAMIENTO_VECTORES), la lectura de los surrogates
 * escapados sin pareja (Json, U3), la clasificación de un error con bytes inválidos o un surrogate suelto en el
 * Message, un 2xx con bytes inválidos o un surrogate suelto, y un valor de cabecera en Latin-1. Lo corre la pata
 * «sin ext-mbstring» de la integración continua con --exigir-sin-mbstring; con mbstring lo corre también
 * tests/SinMbstringTest.php, para que no deje de funcionar. Sale con 0 si todo pasa.
 *
 *     ENROLAMIENTO_VECTORES=<carpeta vectors> php tests/sin-mbstring/verificar.php [--exigir-sin-mbstring]
 */

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\ErrorDeApi;
use Enrolamiento\ErrorDeFramework;
use Enrolamiento\ErrorDeNegocio;
use Enrolamiento\Interno\ClasificadorDeErrores;
use Enrolamiento\Interno\Json;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Interno\Latin1;
use Enrolamiento\Interno\Utf8;
use Enrolamiento\Tests\Conformance\Vectores;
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

// U1: la tabla 3-8 y el corpus de sdk-conformance, cuyo esperado da el oráculo de Python.
$verificar(
    Utf8::reparar((string) hex2bin('61F18080E180C262806380BF64')) === 'a' . FFFD . FFFD . FFFD . 'b' . FFFD . 'c' . FFFD . FFFD . 'd',
    'la tabla 3-8',
);
$utf8 = static function (array $codePoints): string {
    $texto = '';
    foreach ($codePoints as $c) {
        $texto .= match (true) {
            $c < 0x80 => chr($c),
            $c < 0x800 => chr(0xC0 | ($c >> 6)) . chr(0x80 | ($c & 0x3F)),
            $c < 0x10000 => chr(0xE0 | ($c >> 12)) . chr(0x80 | (($c >> 6) & 0x3F)) . chr(0x80 | ($c & 0x3F)),
            default => chr(0xF0 | ($c >> 18)) . chr(0x80 | (($c >> 12) & 0x3F)) . chr(0x80 | (($c >> 6) & 0x3F)) . chr(0x80 | ($c & 0x3F)),
        };
    }
    return $texto;
};
try {
    $corpus = Vectores::corpus();
} catch (\RuntimeException $e) {
    fwrite(STDERR, 'FALLA: ' . $e->getMessage() . "\n");
    exit(1);
}
$distintos = 0;
foreach ($corpus as $caso) {
    if (Utf8::reparar($caso['bytes']) !== $utf8($caso['esperado'])) {
        $distintos++;
    }
}
$verificar(count($corpus) === 5000 && $distintos === 0, "el corpus: {$distintos} casos distintos del oráculo");

// U3: los surrogates escapados sin pareja, con el escáner (sin regex ni mbstring).
$verificar(
    Json::decodificar('{"a\ud800":"\udc00","p":"\ud83d\ude00","P":"\uD83D\uDE00","b":"\\\\ud800","i":"\udc00\ud800"}')
        === ['a' . FFFD => FFFD, 'p' => "\u{1F600}", 'P' => "\u{1F600}", 'b' => '\ud800', 'i' => FFFD . FFFD],
    'U3: sueltos, pares, mayúsculas, barra escapada e invertidos',
);
$verificar(Json::decodificar('{"\ud800":1,"\udc00":2}') === [FFFD => 2], 'U3: claves que quedan iguales');
try {
    Json::decodificar('"\ud8"');
    $verificar(false, 'U3: un escape cortado no es JSON');
} catch (\JsonException) {
}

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
$error = ClasificadorDeErrores::clasificar('certificaciones_v1_stats', 500, [], '{"Message":"X\ud800","Otro":"\udc00"}');
$verificar($error instanceof ErrorDeFramework && $error->mensaje === 'X' . FFFD, 'U3: un surrogate suelto en el Message');

// U2: un 2xx.
$transporte = new TransporteFalso(
    new RespuestaCruda(200, [], "\xEF\xBB\xBF{\"Comentario\":\"X\xE2\x82Y\"}"),
    new RespuestaCruda(200, [], "\xEF\xBB{}"),
    new RespuestaCruda(200, [], "\xEF\xBB\xBF{\"a\\ud800\":\"\xE2\x82\"}"),
);
$cliente = ClienteEnrolamiento::paraPruebas(['usuario' => '11111111-1', 'apikey' => 'apikey-de-prueba'], $transporte);
$verificar($cliente->llamarJson('certificaciones_v1_stats') === ['Comentario' => 'X' . FFFD . 'Y'], 'BOM y JSON con bytes inválidos');
try {
    $cliente->llamarJson('certificaciones_v1_stats');
    $verificar(false, 'un BOM cortado no es JSON');
} catch (ErrorDeApi $e) {
    $verificar($e::class === ErrorDeApi::class && $e->cuerpo === "\xEF\xBB{}", 'un BOM cortado no es JSON');
}
$verificar($cliente->llamarJson('certificaciones_v1_stats') === ['a' . FFFD => FFFD], 'U3: un 2xx con un surrogate suelto es éxito');

// Un valor de cabecera sale en Latin-1 (guía 11), también sin mbstring.
$verificar(Latin1::desdeUtf8('Muñoz ÿ') === "Mu\xF1oz \xFF", 'una cabecera en Latin-1');
$verificar(Latin1::desdeUtf8("Mu\xF1oz") === "Mu\xF1oz", 'una cabecera que ya está en Latin-1');

if ($fallas !== []) {
    fwrite(STDERR, 'FALLA: ' . implode('; ', $fallas) . "\n");
    exit(1);
}
echo 'Lectura de UTF-8 correcta, ' . ($conMbstring ? 'con' : 'sin') . " ext-mbstring.\n";
