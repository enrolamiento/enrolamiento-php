<?php

declare(strict_types=1);

namespace Enrolamiento\Tests\Conformance;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;
use Enrolamiento\ErrorDeApi;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Tests\Falsos\TransporteFalso;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `vectors/errores.json` de sdk-conformance (guía 5): la respuesta simulada, con `maxReintentos 0`, da el error de
 * la clase, la jerarquía y los campos esperados. El `cuerpo` del error no se compara: en PHP guarda los bytes tal como
 * llegaron (U4).
 */
final class ErroresVectoresTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string,mixed>, 1: array<string,mixed>}>
     */
    public static function casos(): array
    {
        return Vectores::comoProveedor('errores');
    }

    /**
     * @param array<string,mixed> $entrada
     * @param array<string,mixed> $esperado
     */
    #[DataProvider('casos')]
    public function testError(array $entrada, array $esperado): void
    {
        self::assertIsString($entrada['operacion']);
        self::assertIsArray($entrada['params']);
        self::assertIsArray($entrada['respuesta']);
        $respuesta = $entrada['respuesta'];
        self::assertIsInt($respuesta['status']);
        // `cabeceras` puede faltar: la respuesta no trae ninguna.
        $cabeceras = $respuesta['cabeceras'] ?? [];
        self::assertIsArray($cabeceras);
        /** @var array<string,string> $cabeceras */

        // El cuerpo: `cuerpo` (texto) o, en el formato 2, `cuerpoBase64` (los bytes exactos).
        $transporte = new TransporteFalso(new RespuestaCruda($respuesta['status'], $cabeceras, Vectores::cuerpo($respuesta)));
        $cliente = ClienteEnrolamiento::paraPruebas(
            ['usuario' => '11111111-1', 'apikey' => 'apikey-de-prueba', 'maxReintentos' => 0],
            $transporte,
            static function (int $ms): void {
                self::fail('Con maxReintentos 0 no se espera.');
            },
            static fn (): float => 0.5,
        );

        $error = null;
        try {
            Vectores::llamarPorElMetodo($cliente, $entrada['operacion'], $entrada['params']);
        } catch (EnrolamientoError $e) {
            $error = $e;
        }

        self::assertInstanceOf(ErrorDeApi::class, $error, 'No lanzó un ErrorDeApi.');
        self::assertCount(1, $transporte->pedidos);
        self::assertSame($esperado['clase'], self::nombreCorto($error::class));
        self::assertSame($esperado['jerarquia'], self::jerarquia($error));
        self::assertSame($esperado['status'], $error->status);
        self::assertSame($esperado['codigo'], $error->codigo);
        self::assertSame($esperado['subcodigo'], $error->subcodigo);
        self::assertSame($esperado['mensaje'], $error->mensaje);
        self::assertSame($esperado['reintentable'], $error->reintentable);
        self::assertSame($esperado['operacion'], $error->operacion);
        self::assertSame($esperado['urlDeAyuda'], $error->urlDeAyuda);
    }

    /**
     * Las clases del error, de la propia a `EnrolamientoError`, sin el espacio de nombres.
     *
     * @return list<string>
     */
    private static function jerarquia(\Throwable $error): array
    {
        $clases = [];
        for ($clase = $error::class; $clase !== false; $clase = get_parent_class($clase)) {
            $clases[] = self::nombreCorto($clase);
            if ($clase === EnrolamientoError::class) {
                break;
            }
        }

        return $clases;
    }

    private static function nombreCorto(string $clase): string
    {
        $partes = explode('\\', $clase);

        return end($partes);
    }
}
