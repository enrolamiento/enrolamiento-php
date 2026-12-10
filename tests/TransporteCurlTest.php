<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;
use Enrolamiento\ErrorDeConexion;
use Enrolamiento\ErrorDeNegocio;
use Enrolamiento\Interno\TransporteCurl;
use Enrolamiento\Tests\Falsos\TransporteFalso;
use PHPUnit\Framework\TestCase;

/**
 * El transporte curl contra un `php -S 127.0.0.1:<puerto libre> tests/servidor/router.php` que la prueba arranca y
 * detiene. Ver los escenarios en el router.
 */
final class TransporteCurlTest extends TestCase
{
    private const CREDENCIALES = ['usuario' => '11111111-1', 'apikey' => 'apikey-de-prueba'];
    private const DESCARGAR = [
        'rut' => '11111111-1',
        'tipoDocumento' => 33,
        'cantidad' => 10,
        'Contrasenna' => 'clave ñandú "con comillas"',
        'ambiente' => 0,
    ];

    /** @var resource|null */
    private static $servidor = null;
    private static int $puerto = 0;
    private static string $registro = '';
    private static string $salida = '';

    /** @var list<int> */
    private array $esperas = [];

    public static function setUpBeforeClass(): void
    {
        self::$puerto = self::puertoLibre();
        self::$registro = (string) tempnam(sys_get_temp_dir(), 'enrolamiento-registro-');
        self::$salida = (string) tempnam(sys_get_temp_dir(), 'enrolamiento-servidor-');
        $entorno = getenv();
        $entorno['ENROLAMIENTO_REGISTRO'] = self::$registro;
        unset($entorno['PHP_CLI_SERVER_WORKERS']);
        $proceso = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . self::$puerto, __DIR__ . '/servidor/router.php'],
            [0 => ['pipe', 'r'], 1 => ['file', self::$salida, 'a'], 2 => ['file', self::$salida, 'a']],
            $tuberias,
            __DIR__,
            $entorno,
        );
        if (!is_resource($proceso)) {
            self::fail('No arrancó php -S.');
        }
        self::$servidor = $proceso;
        $limite = microtime(true) + 10;
        while (microtime(true) < $limite) {
            $conexion = @fsockopen('127.0.0.1', self::$puerto, $numero, $texto, 0.2);
            if (is_resource($conexion)) {
                fclose($conexion);

                return;
            }
            usleep(50000);
        }
        self::detener();
        self::fail('php -S no quedó escuchando en 10 s: ' . (string) file_get_contents(self::$salida));
    }

    public static function tearDownAfterClass(): void
    {
        self::detener();
    }

    public function testElCuerpoYElContentTypeLleganExactos(): void
    {
        $datos = str_repeat('QUJD', 1000);
        $falso = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $falso)
            ->llamar('caf_v1_descargar', self::DESCARGAR + ['Data' => $datos]);

        $eco = $this->clienteCurl()->llamarJson(
            'caf_v1_descargar',
            self::DESCARGAR + ['Data' => $datos],
            ['cabeceras' => ['X-Escenario' => 'eco']],
        );

        self::assertIsArray($eco);
        self::assertSame('POST', $eco['metodo']);
        self::assertSame('/v1/caf/11111111-1/descargar/33/10?ambiente=0', $eco['uri']);
        self::assertSame('application/json', $eco['contentType']);
        self::assertSame('application/json', $eco['accept']);
        self::assertSame('enrolamiento-php/' . ClienteEnrolamiento::VERSION, $eco['userAgent']);
        self::assertSame('Basic ' . base64_encode('11111111-1:apikey-de-prueba'), $eco['authorization']);
        self::assertNull($eco['expect'], 'Sin «Expect: 100-continue» aunque el cuerpo pase de 1 KB.');
        self::assertSame($falso->pedidos[0]['cuerpo'], $eco['cuerpo']);
    }

    public function testUnaCabeceraConEnieSaleComoElByteF1EnLatin1(): void
    {
        $eco = $this->clienteCurl()->llamarJson(
            'caf_v1_descargar',
            self::DESCARGAR + ['Data' => 'QUJD', 'consultarSii' => 'ñ'],
            ['cabeceras' => ['X-Escenario' => 'eco', 'X-Nombre' => 'Muñoz']],
        );

        self::assertIsArray($eco);
        self::assertIsArray($eco['cabecerasXHex']);
        self::assertSame('f1', $eco['cabecerasXHex']['HTTP_X_CONSULTAR_SII']);
        self::assertSame(bin2hex("Mu\xF1oz"), $eco['cabecerasXHex']['HTTP_X_NOMBRE']);
    }

    public function testUnDeleteSinCuerpoYElHandleSeReutiliza(): void
    {
        $cliente = $this->clienteCurl();
        $opciones = ['cabeceras' => ['X-Escenario' => 'eco']];

        $primero = $cliente->llamarJson('caf_v1_memoria', ['rut' => '11111111-1'], $opciones);
        $segundo = $cliente->llamarJson('certificaciones_v1_stats', [], $opciones);

        self::assertIsArray($primero);
        self::assertIsArray($segundo);
        self::assertSame('DELETE', $primero['metodo']);
        self::assertSame('', $primero['cuerpo']);
        self::assertNull($primero['contentType']);
        self::assertSame('GET', $segundo['metodo']);
        self::assertSame('/v1/certificaciones/stats', $segundo['uri']);
        self::assertSame('', $segundo['cuerpo']);
    }

    public function testElClientePublicoCreaElTransporteCurlEnElPrimerPedido(): void
    {
        $cliente = new ClienteEnrolamiento(self::CREDENCIALES + ['urlBase' => 'http://127.0.0.1:' . self::$puerto]);

        $eco = $cliente->llamarJson('certificaciones_v1_stats', [], ['cabeceras' => ['X-Escenario' => 'eco']]);

        self::assertIsArray($eco);
        self::assertSame('GET', $eco['metodo']);
    }

    public function testUnaRespuestaQueTardaMasQueTimeoutMsEsTiempoAgotadoYDescargarNoSeRepite(): void
    {
        $prueba = uniqid('lento-', true);
        $inicio = microtime(true);

        $error = $this->capturar(fn () => $this->clienteCurl()->llamar(
            'caf_v1_descargar',
            self::DESCARGAR,
            ['timeoutMs' => 200, 'cabeceras' => ['X-Escenario' => 'lento', 'X-Prueba' => $prueba]],
        ));

        self::assertInstanceOf(ErrorDeConexion::class, $error);
        self::assertTrue($error->tiempoAgotado);
        self::assertSame('caf_v1_descargar', $error->operacion);
        self::assertLessThan(1.5, microtime(true) - $inicio);
        self::assertSame([], $this->esperas);
        // El servidor atiende de a un pedido: este llega después del lento y de cualquier reintento encolado.
        $this->clienteCurl()->llamar('certificaciones_v1_stats', [], ['cabeceras' => ['X-Escenario' => 'eco']]);
        self::assertSame(1, $this->pedidosEnElServidor($prueba));
    }

    public function testRetryAfterDeUn429AutomaticoSeRespeta(): void
    {
        $prueba = uniqid('limite-', true);

        $datos = $this->clienteCurl()->llamarJson(
            'caf_v1_descargar',
            self::DESCARGAR,
            ['cabeceras' => ['X-Escenario' => 'limite-una-vez', 'X-Prueba' => $prueba]],
        );

        self::assertSame('<AUTORIZACION/>', $datos);
        self::assertSame(2, $this->pedidosEnElServidor($prueba));
        self::assertSame([1000], $this->esperas);
    }

    public function testUnaRedireccionNoSeSigue(): void
    {
        $prueba = uniqid('redireccion-', true);

        $error = $this->capturar(fn () => $this->clienteCurl()->llamar(
            'certificaciones_v1_stats',
            [],
            ['cabeceras' => ['X-Escenario' => 'redireccion', 'X-Prueba' => $prueba]],
        ));

        self::assertInstanceOf(ErrorDeNegocio::class, $error);
        self::assertSame(302, $error->status);
        self::assertSame('/v1/otra-ruta', $error->cabeceras['location']);
        self::assertSame(1, $this->pedidosEnElServidor($prueba));
    }

    public function testLasCabecerasDeLaRespuestaQuedanEnMinusculasYLasRepetidasSeUnen(): void
    {
        $respuesta = $this->clienteCurl()->llamar('certificaciones_v1_stats', [], ['cabeceras' => ['X-Escenario' => 'cabeceras']]);

        self::assertSame(200, $respuesta->status);
        self::assertSame('uno, dos', $respuesta->cabeceras['x-doble']);
        self::assertSame('Valor', $respuesta->cabeceras['x-con-mayusculas']);
        self::assertSame('{}', $respuesta->cuerpo);
        foreach (array_keys($respuesta->cabeceras) as $nombre) {
            self::assertSame(strtolower($nombre), $nombre);
        }
    }

    public function testHttpsContraUnServidorSinTlsEsErrorDeConexionSinLaUrl(): void
    {
        $cliente = ClienteEnrolamiento::paraPruebas(
            self::CREDENCIALES + ['urlBase' => 'https://127.0.0.1:' . self::$puerto, 'maxReintentos' => 0],
            new TransporteCurl(),
        );

        $error = $this->capturar(fn () => $cliente->llamar('certificaciones_v1_stats'));

        self::assertInstanceOf(ErrorDeConexion::class, $error);
        self::assertFalse($error->tiempoAgotado);
        self::assertStringNotContainsString('127.0.0.1', $error->getMessage());
        self::assertMatchesRegularExpression('/error de curl \d+/', $error->getMessage());
        self::assertNull($error->getPrevious());
    }

    public function testLosErroresDeCurlTienenMensajeFijo(): void
    {
        foreach ([60, 77] as $numero) {
            $ca = TransporteCurl::error($numero);
            self::assertFalse($ca->tiempoAgotado);
            self::assertStringContainsString('curl.cainfo', $ca->getMessage());
            self::assertStringContainsString('openssl.cafile', $ca->getMessage());
            self::assertStringContainsString('(error de curl ' . $numero . ')', $ca->getMessage());
        }
        self::assertTrue(TransporteCurl::error(28)->tiempoAgotado);
        $otro = TransporteCurl::error(7);
        self::assertFalse($otro->tiempoAgotado);
        self::assertStringContainsString('(error de curl 7)', $otro->getMessage());
        self::assertNull($otro->getPrevious());
    }

    // Ayudas

    private function clienteCurl(): ClienteEnrolamiento
    {
        $this->esperas = [];

        return ClienteEnrolamiento::paraPruebas(
            self::CREDENCIALES + ['urlBase' => 'http://127.0.0.1:' . self::$puerto],
            new TransporteCurl(),
            function (int $ms): void {
                $this->esperas[] = $ms;
            },
            static fn (): float => 0.5,
        );
    }

    private function capturar(callable $llamada): EnrolamientoError
    {
        try {
            $llamada();
        } catch (EnrolamientoError $e) {
            return $e;
        }
        self::fail('No lanzó un EnrolamientoError.');
    }

    private function pedidosEnElServidor(string $prueba): int
    {
        $lineas = file(self::$registro, FILE_IGNORE_NEW_LINES);

        return count(array_filter($lineas === false ? [] : $lineas, static fn (string $linea): bool => $linea === $prueba));
    }

    private static function puertoLibre(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $numero, $texto);
        if ($socket === false) {
            self::fail('No hay un puerto libre: ' . $texto);
        }
        $nombre = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($nombre, (int) strrpos($nombre, ':') + 1);
    }

    private static function detener(): void
    {
        if (self::$servidor !== null) {
            proc_terminate(self::$servidor);
            proc_close(self::$servidor);
            self::$servidor = null;
        }
        foreach ([self::$registro, self::$salida] as $archivo) {
            if ($archivo !== '' && is_file($archivo)) {
                unlink($archivo);
            }
        }
    }
}
