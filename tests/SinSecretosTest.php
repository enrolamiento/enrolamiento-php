<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;
use Enrolamiento\ErrorDeAutenticacion;
use Enrolamiento\ErrorDeConfiguracion;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Tests\Falsos\TransporteFalso;
use PHPUnit\Framework\TestCase;

/**
 * Sin secretos a la vista (decisión 5 del spec) por los métodos públicos: ni en los volcados del cliente ni en los
 * errores y sus trazas.
 */
final class SinSecretosTest extends TestCase
{
    private const APIKEY = 'APIKEY-SEMBRADA-123';
    private const USUARIO = 'USUARIO-SEMBRADO-9';
    private const CLAVE = 'CLAVE-SEMBRADA';

    public function testLosVolcadosDelClienteNoTraenLaApikey(): void
    {
        $cliente = new ClienteEnrolamiento(['usuario' => self::USUARIO, 'apikey' => self::APIKEY, 'ambiente' => 0]);

        ob_start();
        var_dump($cliente);
        $volcado = (string) ob_get_clean();
        $textos = [
            'print_r' => print_r($cliente, true),
            'var_dump' => $volcado,
            'var_export' => var_export($cliente, true),
        ];
        foreach ($textos as $como => $texto) {
            self::assertStringNotContainsString(self::APIKEY, $texto, $como);
            self::assertStringNotContainsString(self::USUARIO, $texto, $como);
        }
        // Los volcados muestran algo: no es que fallen en silencio.
        self::assertStringContainsString('ambiente', $textos['print_r']);
    }

    public function testUnErrorDeLaApiEnUnMetodoNoTraeLaApikeyNiEnSuTraza(): void
    {
        $transporte = new TransporteFalso(new RespuestaCruda(401, ['content-type' => 'application/json'], '{"codigo":"NO_AUTORIZADO"}'));
        $cliente = ClienteEnrolamiento::paraPruebas(
            ['usuario' => self::USUARIO, 'apikey' => self::APIKEY, 'ambiente' => 0],
            $transporte,
        );

        $error = self::conArgumentosEnLaTraza(static fn () => $cliente->caf->descargar(
            ['rut' => '11111111-1', 'tipoDocumento' => 33, 'cantidad' => 1],
        ));

        self::assertInstanceOf(ErrorDeAutenticacion::class, $error);
        self::assertArrayHasKey('args', $error->getTrace()[0], 'La prueba no vio los argumentos en la traza.');
        $basic = base64_encode(self::USUARIO . ':' . self::APIKEY);
        $textos = [
            '(string) $e' => (string) $error,
            'print_r($e->getTrace())' => print_r($error->getTrace(), true),
            'var_export($e->getTrace())' => var_export($error->getTrace(), true),
            'print_r($e)' => print_r($error, true),
        ];
        foreach ($textos as $como => $texto) {
            self::assertStringNotContainsString(self::APIKEY, $texto, $como);
            self::assertStringNotContainsString($basic, $texto, $como);
        }
    }

    public function testLaContrasennaNoQuedaEnLaTrazaDeUnErrorDeValidacion(): void
    {
        if (PHP_VERSION_ID < 80200) {
            self::markTestSkipped(
                'PHP 8.1 ignora #[\SensitiveParameter]: con zend.exception_ignore_args=Off la traza muestra los '
                . 'argumentos (decisión 5 del spec, aceptado en 8.1, sin soporte desde 2025-12-31).',
            );
        }
        $transporte = new TransporteFalso();
        $cliente = ClienteEnrolamiento::paraPruebas(['usuario' => self::USUARIO, 'apikey' => self::APIKEY], $transporte);

        // Sin `ambiente` en ningún lado: falla la validación, antes de la red.
        $error = self::conArgumentosEnLaTraza(static fn () => $cliente->caf->descargar(
            ['rut' => '11111111-1', 'tipoDocumento' => 33, 'cantidad' => 1, 'Contrasenna' => self::CLAVE, 'Data' => 'UEZYLVNFTUJSQURP'],
        ));

        self::assertInstanceOf(ErrorDeConfiguracion::class, $error);
        self::assertCount(0, $transporte->pedidos);
        $traza = $error->getTrace();
        self::assertArrayHasKey('args', $traza[0], 'La prueba no vio los argumentos en la traza.');
        // El marco del método público está en la traza, con sus argumentos ocultos.
        $marcos = array_values(array_filter($traza, static fn (array $marco): bool => ($marco['function'] ?? '') === 'descargar'));
        self::assertCount(1, $marcos);
        self::assertInstanceOf(\SensitiveParameterValue::class, $marcos[0]['args'][0] ?? null);
        $textos = [
            '(string) $e' => (string) $error,
            'print_r($e->getTrace())' => print_r($traza, true),
            'var_export($e->getTrace())' => var_export($traza, true),
        ];
        foreach ($textos as $como => $texto) {
            self::assertStringNotContainsString(self::CLAVE, $texto, $como);
            self::assertStringNotContainsString('UEZYLVNFTUJSQURP', $texto, $como);
            self::assertStringNotContainsString(self::APIKEY, $texto, $como);
        }
    }

    /**
     * Corre `$llamada` con `zend.exception_ignore_args` en 0, para que la traza traiga los argumentos de cada función
     * (en local y en la CI vale 1, y entonces la traza no probaría nada), y devuelve el error.
     */
    private static function conArgumentosEnLaTraza(callable $llamada): EnrolamientoError
    {
        $anterior = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            $llamada();
        } catch (EnrolamientoError $e) {
            return $e;
        } finally {
            ini_set('zend.exception_ignore_args', $anterior === false ? '1' : $anterior);
        }
        self::fail('No lanzó un EnrolamientoError.');
    }
}
