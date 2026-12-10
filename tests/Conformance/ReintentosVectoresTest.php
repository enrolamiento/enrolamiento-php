<?php

declare(strict_types=1);

namespace Enrolamiento\Tests\Conformance;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Tests\Falsos\TransporteFalso;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `vectors/reintentos.json` de sdk-conformance (guía 4): la secuencia de respuestas simuladas da los `intentos`, el
 * error final (`lanza`) y, en el formato 2, el valor devuelto (`datos`) esperados; en el formato 3, también «sin
 * datos» (`sinDatos`). Las esperas se registran sin
 * esperar y el azar queda fijo en 0,5.
 */
final class ReintentosVectoresTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string,mixed>, 1: array<string,mixed>}>
     */
    public static function casos(): array
    {
        return Vectores::comoProveedor('reintentos');
    }

    /**
     * @param array<string,mixed> $entrada
     * @param array<string,mixed> $esperado
     */
    #[DataProvider('casos')]
    public function testReintentos(array $entrada, array $esperado): void
    {
        self::assertIsString($entrada['operacion']);
        self::assertIsArray($entrada['params']);
        self::assertIsArray($entrada['respuestas']);
        self::assertIsInt($esperado['intentos']);

        $respuestas = [];
        foreach ($entrada['respuestas'] as $respuesta) {
            self::assertIsArray($respuesta);
            if (($respuesta['red'] ?? false) === true) {
                $respuestas[] = TransporteFalso::RED;
                continue;
            }
            self::assertIsInt($respuesta['status']);
            // `cabeceras` puede faltar: la respuesta no trae ninguna.
            $cabeceras = $respuesta['cabeceras'] ?? [];
            self::assertIsArray($cabeceras);
            /** @var array<string,string> $cabeceras */
            $respuestas[] = new RespuestaCruda($respuesta['status'], $cabeceras, Vectores::cuerpo($respuesta));
        }
        $transporte = new TransporteFalso(...$respuestas);

        $opciones = ['usuario' => '11111111-1', 'apikey' => 'apikey-de-prueba'];
        if (isset($entrada['opcionesDelCliente'])) {
            self::assertIsArray($entrada['opcionesDelCliente']);
            $opciones += $entrada['opcionesDelCliente'];
        }
        /** @var list<int> $esperas */
        $esperas = [];
        $cliente = ClienteEnrolamiento::paraPruebas(
            $opciones,
            $transporte,
            static function (int $ms) use (&$esperas): void {
                $esperas[] = $ms;
            },
            static fn (): float => 0.5,
        );

        $error = null;
        $datos = null;
        try {
            $datos = Vectores::llamarPorElMetodo($cliente, $entrada['operacion'], $entrada['params']);
        } catch (EnrolamientoError $e) {
            $error = $e;
        }

        self::assertCount($esperado['intentos'], $transporte->pedidos, 'intentos');
        self::assertCount($esperado['intentos'] - 1, $esperas, 'una espera antes de cada reintento');
        if (isset($esperado['lanza'])) {
            self::assertNotNull($error, 'No lanzó ' . (string) $esperado['lanza'] . '.');
            $partes = explode('\\', $error::class);
            self::assertSame($esperado['lanza'], end($partes), $error->getMessage());
        } else {
            self::assertNull($error, $error === null ? '' : $error::class . ': ' . $error->getMessage());
        }
        // Formato 2: el valor que devolvió la llamada, como lo da `json_decode` asociativo (el orden de las claves
        // también cuenta: el de la respuesta, con una clave repetida en el lugar de la primera).
        if (array_key_exists('datos', $esperado)) {
            self::assertSame($esperado['datos'], $datos, 'datos');
        }
        // Formato 3: «sin datos» es `null` en PHP, como el JSON `null` (guía 5), no un error.
        if (($esperado['sinDatos'] ?? false) === true) {
            self::assertNull($datos, 'sin datos');
        }
    }
}
