<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;
use Enrolamiento\ErrorDeConexion;
use Enrolamiento\ErrorDeConfiguracion;
use Enrolamiento\ErrorDeNegocio;
use Enrolamiento\Tests\Falsos\ClientePsr18Falso;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;
use PHPUnit\Framework\TestCase;

/**
 * El transporte PSR-18: `clienteHttp` con `fabricaDePedidos` y `fabricaDeFlujos` (las tres o ninguna), y lo que
 * lanza el cliente (Review Focus 4).
 */
final class TransportePsr18Test extends TestCase
{
    private const CREDENCIALES = ['usuario' => '11111111-1', 'apikey' => 'apikey-de-prueba'];
    private const DESCARGAR = [
        'rut' => '11111111-1',
        'tipoDocumento' => 33,
        'cantidad' => 10,
        'Data' => 'cGZ4LWRlLXBydWViYQ==',
        'Contrasenna' => 'clave-de-prueba',
        'ambiente' => 0,
    ];

    public function testEnviaElPedidoYLeeLaRespuesta(): void
    {
        $http = new ClientePsr18Falso(static fn (): Response => new Response(
            200,
            ['Content-Type' => 'application/json', 'X-Doble' => ['uno', 'dos']],
            '"<AUTORIZACION/>"',
        ));

        $datos = $this->cliente($http)->llamarJson('caf_v1_descargar', self::DESCARGAR, ['cabeceras' => ['X-Mia' => 'si']]);

        self::assertSame('<AUTORIZACION/>', $datos);
        self::assertCount(1, $http->pedidos);
        $pedido = $http->pedidos[0];
        self::assertSame('POST', $pedido->getMethod());
        self::assertSame('https://api.enrolamiento.cl/v1/caf/11111111-1/descargar/33/10?ambiente=0', (string) $pedido->getUri());
        self::assertSame('Basic ' . base64_encode('11111111-1:apikey-de-prueba'), $pedido->getHeaderLine('Authorization'));
        self::assertSame('application/json', $pedido->getHeaderLine('Content-Type'));
        self::assertSame('si', $pedido->getHeaderLine('X-Mia'));
        self::assertSame(
            ['Data' => 'cGZ4LWRlLXBydWViYQ==', 'Contrasenna' => 'clave-de-prueba'],
            json_decode((string) $pedido->getBody(), true),
        );
    }

    public function testUnaCabeceraConEnieSaleComoElByteF1EnLatin1(): void
    {
        $http = new ClientePsr18Falso(static fn (): Response => new Response(200, ['Content-Type' => 'application/json'], '{}'));

        $this->cliente($http)->llamar(
            'caf_v1_descargar',
            self::DESCARGAR + ['consultarSii' => 'ñ'],
            ['cabeceras' => ['X-Nombre' => 'Muñoz ÿ']],
        );

        $pedido = $http->pedidos[0];
        self::assertSame("\xF1", $pedido->getHeaderLine('X-Consultar-Sii'));
        self::assertSame("Mu\xF1oz \xFF", $pedido->getHeaderLine('X-Nombre'));
        self::assertSame('Basic ' . base64_encode('11111111-1:apikey-de-prueba'), $pedido->getHeaderLine('Authorization'));
    }

    public function testLasCabecerasDeLaRespuestaQuedanEnMinusculasYUnidas(): void
    {
        $http = new ClientePsr18Falso(static fn (): Response => new Response(200, ['X-Doble' => ['uno', 'dos']], '{}'));

        $respuesta = $this->cliente($http)->llamar('certificaciones_v1_stats');

        self::assertSame('uno, dos', $respuesta->cabeceras['x-doble']);
    }

    public function testUnaRespuestaQueNoEs2xxSeClasifica(): void
    {
        $http = new ClientePsr18Falso(static fn (): Response => new Response(500, ['X-Codigo-Error' => 'UKN'], 'UKN:x'));

        $error = $this->capturar(fn () => $this->cliente($http)->llamar('caf_v1_descargar', self::DESCARGAR));

        self::assertInstanceOf(ErrorDeNegocio::class, $error);
        self::assertSame('UKN', $error->codigo);
    }

    public function testUnaExcepcionPropiaDelClienteEsErrorDeConexionSinLaUrlYDescargarNoSeRepite(): void
    {
        $http = new ClientePsr18Falso(static function (): never {
            throw new \RuntimeException('secreto https://u:p@x');
        });

        $error = $this->capturar(fn () => $this->cliente($http)->llamar('caf_v1_descargar', self::DESCARGAR));

        self::assertInstanceOf(ErrorDeConexion::class, $error);
        self::assertFalse($error->tiempoAgotado);
        self::assertStringNotContainsString('u:p@x', $error->getMessage());
        self::assertStringNotContainsString('secreto', $error->getMessage());
        self::assertStringNotContainsString('u:p@x', (string) $error);
        self::assertNull($error->getPrevious());
        self::assertCount(1, $http->pedidos);
    }

    public function testUnaNetworkExceptionConTimedOutEsTiempoAgotado(): void
    {
        $agotado = new ClientePsr18Falso(static function (RequestInterface $pedido): never {
            throw self::excepcionDeRed('cURL error 28: Operation TIMED OUT after 30001 milliseconds', $pedido);
        });
        $timeout = new ClientePsr18Falso(static function (RequestInterface $pedido): never {
            throw self::excepcionDeRed('Idle Timeout reached for "https://u:p@x"', $pedido);
        });
        $otra = new ClientePsr18Falso(static function (RequestInterface $pedido): never {
            throw self::excepcionDeRed('Could not resolve host: x', $pedido);
        });

        $errores = [];
        foreach ([$agotado, $timeout, $otra] as $http) {
            $errores[] = $this->capturar(fn () => $this->cliente($http)->llamar('caf_v1_descargar', self::DESCARGAR));
        }

        self::assertInstanceOf(ErrorDeConexion::class, $errores[0]);
        self::assertInstanceOf(ErrorDeConexion::class, $errores[1]);
        self::assertInstanceOf(ErrorDeConexion::class, $errores[2]);
        self::assertTrue($errores[0]->tiempoAgotado);
        self::assertTrue($errores[1]->tiempoAgotado);
        self::assertFalse($errores[2]->tiempoAgotado);
        self::assertStringNotContainsString('u:p@x', $errores[1]->getMessage());
        self::assertStringNotContainsString('resolve', $errores[2]->getMessage());
    }

    public function testUnaRequestExceptionEsErrorDeConexionConMensajeFijo(): void
    {
        $http = new ClientePsr18Falso(static function (RequestInterface $pedido): never {
            throw new class ('pedido inválido para https://u:p@x', $pedido) extends \RuntimeException implements RequestExceptionInterface {
                public function __construct(string $mensaje, private readonly RequestInterface $pedido)
                {
                    parent::__construct($mensaje);
                }

                public function getRequest(): RequestInterface
                {
                    return $this->pedido;
                }
            };
        });

        $error = $this->capturar(fn () => $this->cliente($http)->llamar('caf_v1_descargar', self::DESCARGAR));

        self::assertInstanceOf(ErrorDeConexion::class, $error);
        self::assertStringNotContainsString('u:p@x', $error->getMessage());
        self::assertNull($error->getPrevious());
    }

    public function testClienteHttpSinFabricaDeFlujosEsErrorDeConfiguracion(): void
    {
        $fabrica = new Psr17Factory();
        $http = new ClientePsr18Falso(static fn (): Response => new Response(200));

        $sinFlujos = $this->capturar(fn () => new ClienteEnrolamiento(['clienteHttp' => $http, 'fabricaDePedidos' => $fabrica]));
        $sinCliente = $this->capturar(
            fn () => new ClienteEnrolamiento(['fabricaDePedidos' => $fabrica, 'fabricaDeFlujos' => $fabrica]),
        );

        self::assertInstanceOf(ErrorDeConfiguracion::class, $sinFlujos);
        self::assertStringContainsString('`fabricaDeFlujos`', $sinFlujos->getMessage());
        self::assertInstanceOf(ErrorDeConfiguracion::class, $sinCliente);
        self::assertStringContainsString('`clienteHttp`', $sinCliente->getMessage());
        self::assertCount(0, $http->pedidos);
    }

    public function testUnValorQueNoImplementaLaInterfazEsErrorDeConfiguracionSinRutasDeArchivo(): void
    {
        $fabrica = new Psr17Factory();
        $anonimo = new class () {
        };

        $error = $this->capturar(fn () => new ClienteEnrolamiento([
            'clienteHttp' => $anonimo,
            'fabricaDePedidos' => $fabrica,
            'fabricaDeFlujos' => $fabrica,
        ]));
        $texto = $this->capturar(fn () => new ClienteEnrolamiento([
            'clienteHttp' => new ClientePsr18Falso(static fn (): Response => new Response(200)),
            'fabricaDePedidos' => 'https://u:p@x',
            'fabricaDeFlujos' => $fabrica,
        ]));

        self::assertInstanceOf(ErrorDeConfiguracion::class, $error);
        self::assertStringContainsString('ClientInterface', $error->getMessage());
        self::assertStringNotContainsString(__FILE__, $error->getMessage());
        self::assertStringNotContainsString("\0", $error->getMessage());
        self::assertStringContainsString('RequestFactoryInterface', $texto->getMessage());
        self::assertStringNotContainsString('u:p@x', $texto->getMessage());
    }

    // Ayudas

    private function cliente(ClientePsr18Falso $http): ClienteEnrolamiento
    {
        $fabrica = new Psr17Factory();

        return new ClienteEnrolamiento(self::CREDENCIALES + [
            'maxReintentos' => 0,
            'clienteHttp' => $http,
            'fabricaDePedidos' => $fabrica,
            'fabricaDeFlujos' => $fabrica,
        ]);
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

    private static function excepcionDeRed(string $mensaje, RequestInterface $pedido): NetworkExceptionInterface
    {
        return new class ($mensaje, $pedido) extends \RuntimeException implements NetworkExceptionInterface {
            public function __construct(string $mensaje, private readonly RequestInterface $pedido)
            {
                parent::__construct($mensaje);
            }

            public function getRequest(): RequestInterface
            {
                return $this->pedido;
            }
        };
    }
}
