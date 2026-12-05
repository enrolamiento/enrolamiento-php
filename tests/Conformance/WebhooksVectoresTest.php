<?php

declare(strict_types=1);

namespace Enrolamiento\Tests\Conformance;

use Enrolamiento\ErrorDeFirma;
use Enrolamiento\Webhooks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `vectors/webhooks.json` de sdk-conformance (guía 7).
 */
final class WebhooksVectoresTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string,mixed>, 1: array<string,mixed>}>
     */
    public static function casos(): array
    {
        return Vectores::comoProveedor('webhooks');
    }

    /**
     * @param array<string,mixed> $entrada
     * @param array<string,mixed> $esperado
     */
    #[DataProvider('casos')]
    public function testElVector(array $entrada, array $esperado): void
    {
        self::assertIsString($entrada['cuerpoBase64']);
        $cuerpo = base64_decode($entrada['cuerpoBase64'], true);
        self::assertIsString($cuerpo, 'cuerpoBase64 no es base64 válido');
        self::assertIsArray($entrada['cabeceras']);
        self::assertIsString($entrada['secreto']);
        self::assertIsInt($entrada['ahora']);

        /** @var array<string,string> $cabeceras */
        $cabeceras = $entrada['cabeceras'];
        $opciones = ['secreto' => $entrada['secreto'], 'ahora' => $entrada['ahora']];
        if (array_key_exists('toleranciaMs', $entrada)) {
            $opciones['toleranciaMs'] = $entrada['toleranciaMs'];
        }

        if ($esperado['valido'] === true) {
            self::assertSame($esperado['evento'], Webhooks::verificar($cuerpo, $cabeceras, $opciones));

            $porNombre = array_change_key_case($cabeceras, CASE_LOWER);
            $firmadas = Webhooks::firmar($cuerpo, $entrada['secreto'], $porNombre['x-enrolamiento-fecha']);
            self::assertSame($porNombre, array_change_key_case($firmadas, CASE_LOWER));

            return;
        }

        self::assertFalse($esperado['valido']);
        self::assertSame('ErrorDeFirma', $esperado['error']);
        try {
            Webhooks::verificar($cuerpo, $cabeceras, $opciones);
            self::fail('verificar() aceptó una entrega que el vector rechaza.');
        } catch (ErrorDeFirma $error) {
            $mensaje = $error->getMessage();
            self::assertStringNotContainsString($entrada['secreto'], $mensaje);
            self::assertStringNotContainsString($cuerpo, $mensaje);
            foreach ($cabeceras as $nombre => $valor) {
                if (strtolower($nombre) === 'x-enrolamiento-firma') {
                    self::assertStringNotContainsString(preg_replace('/^sha256=/', '', $valor) ?? '', $mensaje);
                }
            }
        }
    }
}
