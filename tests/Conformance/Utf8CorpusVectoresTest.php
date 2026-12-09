<?php

declare(strict_types=1);

namespace Enrolamiento\Tests\Conformance;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\ErrorDeApi;
use Enrolamiento\Interno\ClasificadorDeErrores;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Interno\Utf8;
use Enrolamiento\Tests\Falsos\TransporteFalso;
use PHPUnit\Framework\TestCase;

/**
 * `vectors/utf8-corpus.json` de sdk-conformance (U1): 5000 casos de bytes cuyo esperado son los code points que da un
 * oráculo independiente (`bytes.decode('utf-8', 'replace')` de CPython), sin quitar el BOM.
 *
 * En PHP el `cuerpo` de un error guarda los bytes tal como llegaron (U4), así que el texto decodificado no sale entero
 * por ningún campo, como en Node. Se prueba por los tres caminos que sí lo muestran:
 *
 * - `Utf8::reparar`, la única lectura de UTF-8 del SDK, que usan `llamarJson` y la clasificación de un error;
 * - los casos `json`, como un 200 por el método público: el valor es el JSON del texto del oráculo, sin un BOM
 *   inicial (U2);
 * - cada caso como un 500 por el método público: `mensaje` es siempre UTF-8 válido, y es el texto del oráculo cuando
 *   la clasificación lo deja entero (sin `{`, `:` ni `<`, que pueden volverlo el `Message` de un JSON, un código o
 *   HTML, y sin quedar en blanco).
 */
final class Utf8CorpusVectoresTest extends TestCase
{
    private const CREDENCIALES = ['usuario' => '11111111-1', 'apikey' => 'apikey-de-prueba', 'maxReintentos' => 0];

    public function testUtf8RepararDaLosCodePointsDelOraculo(): void
    {
        $casos = Vectores::corpus();
        $distintos = [];
        foreach ($casos as $caso) {
            $obtenido = bin2hex(Utf8::reparar($caso['bytes']));
            $esperado = bin2hex(self::utf8($caso['esperado']));
            if ($obtenido !== $esperado) {
                $distintos[] = sprintf('caso %d: %s → %s, el oráculo %s', $caso['id'], bin2hex($caso['bytes']), $obtenido, $esperado);
            }
        }

        self::assertCount(5000, $casos);
        self::assertSame([], array_slice($distintos, 0, 10), count($distintos) . ' casos distintos del oráculo.');
    }

    public function testLosCasosJsonComoUn200DanElJsonDelTextoDelOraculo(): void
    {
        $casos = array_values(array_filter(Vectores::corpus(), static fn (array $caso): bool => $caso['tipo'] === 'json'));
        $transporte = new TransporteFalso(...array_map(
            static fn (array $caso): RespuestaCruda => new RespuestaCruda(200, ['Content-Type' => 'application/json'], $caso['bytes']),
            $casos,
        ));
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $distintos = [];
        foreach ($casos as $caso) {
            $texto = self::utf8($caso['esperado']);
            if (str_starts_with($texto, "\u{FEFF}")) {
                $texto = substr($texto, 3);
            }
            $esperado = json_decode($texto, true, 512, JSON_THROW_ON_ERROR);
            try {
                $obtenido = $cliente->certificaciones->v1->consultar(['rut' => '11111111-1']);
            } catch (ErrorDeApi $e) {
                $obtenido = $e::class . ': ' . $e->mensaje;
            }
            if ($obtenido !== $esperado) {
                $distintos[] = sprintf('caso %d: %s', $caso['id'], bin2hex($caso['bytes']));
            }
        }

        self::assertCount(2000, $casos);
        self::assertCount(2000, $transporte->pedidos);
        self::assertSame([], array_slice($distintos, 0, 10), count($distintos) . ' casos distintos del oráculo.');
    }

    public function testCadaCasoComoUn500DaUnMensajeValidoYElTextoDelOraculoSiQuedaEntero(): void
    {
        $casos = Vectores::corpus();
        $transporte = new TransporteFalso(...array_map(
            static fn (array $caso): RespuestaCruda => new RespuestaCruda(500, [], $caso['bytes']),
            $casos,
        ));
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $distintos = [];
        $enteros = 0;
        foreach ($casos as $caso) {
            try {
                $cliente->certificaciones->v1->consultar(['rut' => '11111111-1']);
                self::fail(sprintf('caso %d: un 500 no lanzó.', $caso['id']));
            } catch (ErrorDeApi $e) {
                $error = $e;
            }
            self::assertSame(1, preg_match('//u', $error->mensaje), sprintf('caso %d', $caso['id']));
            self::assertSame($caso['bytes'], $error->cuerpo);
            $texto = self::utf8($caso['esperado']);
            if (strpbrk($texto, '{:<') !== false || ClasificadorDeErrores::recortar($texto) === '') {
                continue;
            }
            $enteros++;
            if ($error->mensaje !== $texto) {
                $distintos[] = sprintf('caso %d: %s → %s', $caso['id'], bin2hex($caso['bytes']), bin2hex($error->mensaje));
            }
        }

        self::assertGreaterThan(2500, $enteros);
        self::assertSame([], array_slice($distintos, 0, 10), count($distintos) . ' casos distintos del oráculo.');
    }

    /**
     * UTF-8 de unos code points, sin mbstring.
     *
     * @param list<int> $codePoints
     */
    private static function utf8(array $codePoints): string
    {
        $texto = '';
        foreach ($codePoints as $codePoint) {
            if ($codePoint < 0x80) {
                $texto .= chr($codePoint);
            } elseif ($codePoint < 0x800) {
                $texto .= chr(0xC0 | ($codePoint >> 6)) . chr(0x80 | ($codePoint & 0x3F));
            } elseif ($codePoint < 0x10000) {
                $texto .= chr(0xE0 | ($codePoint >> 12)) . chr(0x80 | (($codePoint >> 6) & 0x3F))
                    . chr(0x80 | ($codePoint & 0x3F));
            } else {
                $texto .= chr(0xF0 | ($codePoint >> 18)) . chr(0x80 | (($codePoint >> 12) & 0x3F))
                    . chr(0x80 | (($codePoint >> 6) & 0x3F)) . chr(0x80 | ($codePoint & 0x3F));
            }
        }

        return $texto;
    }
}
