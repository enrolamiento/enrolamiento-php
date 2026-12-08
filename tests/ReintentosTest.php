<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;
use Enrolamiento\ErrorDeApi;
use Enrolamiento\ErrorDeConexion;
use Enrolamiento\ErrorDeLimite;
use Enrolamiento\ErrorDeNegocio;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Interno\Transporte;
use Enrolamiento\Tests\Falsos\TransporteFalso;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Los reintentos de la guía 4 (esperas, `Retry-After`, límites), la lectura de la respuesta 2xx (Review Focus 3),
 * los errores de un transporte que no son del SDK (Review Focus 4) y que la `apikey` no queda a la vista (decisión 5
 * del spec).
 */
final class ReintentosTest extends TestCase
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
    private const APIKEY_SEMBRADA = 'APIKEY-SEMBRADA-123';

    /** El texto fijo «2xx no JSON» de la guía 5 (`GUIDELINES.md` de `sdk-conformance`). */
    private const MENSAJE_2XX_NO_JSON = 'La API respondió con éxito (status 2xx), pero con un cuerpo que no es JSON. '
        . 'La operación pudo realizarse: verifique su resultado antes de repetirla, porque repetirla podría hacerla '
        . 'dos veces (por ejemplo, timbrar folios otra vez). El SDK no la reintenta. La respuesta completa está en el '
        . 'error.';

    /** @var list<int> */
    private array $esperas = [];

    // La respuesta 2xx

    public function testUn200ConHtmlEsErrorDeApiConStatus200YMensajeFijo(): void
    {
        $html = '<html><head><title>DTE-OFGA</title></head><body>Error del SII</body></html>';
        $transporte = new TransporteFalso(new RespuestaCruda(200, ['Content-Type' => 'text/html'], $html));

        $error = $this->capturar(fn () => $this->cliente($transporte)->llamarJson('caf_v1_descargar', self::DESCARGAR));

        self::assertSame(ErrorDeApi::class, $error::class);
        self::assertInstanceOf(ErrorDeApi::class, $error);
        self::assertSame(200, $error->status);
        self::assertNull($error->codigo);
        self::assertSame('caf_v1_descargar', $error->operacion);
        self::assertSame($html, $error->cuerpo);
        self::assertSame('text/html', $error->cabeceras['content-type']);
        self::assertStringNotContainsStringIgnoringCase('<html', $error->mensaje);
        self::assertStringNotContainsStringIgnoringCase('<html', $error->getMessage());
        self::assertStringNotContainsString('DTE-OFGA', $error->getMessage());
        self::assertStringNotContainsString('intermediario', $error->getMessage());
        self::assertSame(self::MENSAJE_2XX_NO_JSON, $error->mensaje);
        self::assertNull($error->subcodigo);
        self::assertNull($error->reintentable);
        self::assertCount(1, $transporte->pedidos);
    }

    public function testUn200HtmlEnCafDescargarHaceUnSoloPedidoConLosReintentosPorOmision(): void
    {
        // Review Focus 1: descargar pudo timbrar folios; repetirlo los timbraría otra vez.
        $html = '<html><body>Aviso</body></html>';
        $transporte = new TransporteFalso(
            new RespuestaCruda(200, ['Content-Type' => 'text/html'], $html),
            new RespuestaCruda(200, ['Content-Type' => 'application/json'], '"<AUTORIZACION/>"'),
        );

        $error = $this->capturar(fn () => $this->cliente($transporte)->caf->descargar(self::DESCARGAR));

        self::assertSame(ErrorDeApi::class, $error::class);
        self::assertInstanceOf(ErrorDeApi::class, $error);
        self::assertSame(self::MENSAJE_2XX_NO_JSON, $error->mensaje);
        self::assertCount(1, $transporte->pedidos);
        self::assertSame([], $this->esperas);
    }

    public function testUn200HtmlConCodigoYReintentableNoSeClasificaNiSeReintenta(): void
    {
        $transporte = new TransporteFalso(new RespuestaCruda(
            200,
            ['Content-Type' => 'text/html', 'X-Codigo-Error' => 'SII_ERROR_CXN', 'X-Reintentable' => 'si'],
            '<html><body>Aviso</body></html>',
        ));

        $error = $this->capturar(fn () => $this->cliente($transporte)->llamarJson('certificaciones_v1_stats'));

        self::assertSame(ErrorDeApi::class, $error::class);
        self::assertInstanceOf(ErrorDeApi::class, $error);
        self::assertNull($error->codigo);
        self::assertNull($error->reintentable);
        self::assertCount(1, $transporte->pedidos);
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function escalaresJson(): array
    {
        return [
            'texto' => ['"texto"', 'texto'],
            'true' => ['true', true],
            'entero' => ['42', 42],
            'null' => ['null', null],
            'con blanco de JSON alrededor' => [" \t\r\n42\n", 42],
            'con un BOM al comienzo' => ["\xEF\xBB\xBF{\"a\":1}", ['a' => 1]],
        ];
    }

    #[DataProvider('escalaresJson')]
    public function testUnValorJsonCompletoEsExito(string $cuerpo, mixed $esperado): void
    {
        // Review Focus 2: hay operaciones que responden un texto, un booleano o un entero.
        $transporte = TransporteFalso::ok($cuerpo);

        self::assertSame($esperado, $this->cliente($transporte)->llamarJson('certificaciones_v1_stats'));
        self::assertCount(1, $transporte->pedidos);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function cuerposSinDatos(): array
    {
        return [
            'vacío' => [''],
            'solo blancos de JSON' => [" \t\r\n"],
            'solo un BOM' => ["\xEF\xBB\xBF"],
            'un BOM y blancos' => ["\xEF\xBB\xBF  \n"],
        ];
    }

    #[DataProvider('cuerposSinDatos')]
    public function testUn2xxSinDatosEsNullYUnSoloPedido(string $cuerpo): void
    {
        // Review Focus 3.
        $transporte = TransporteFalso::ok($cuerpo);

        self::assertNull($this->cliente($transporte)->llamarJson('certificaciones_v1_stats'));
        self::assertCount(1, $transporte->pedidos);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function cuerposQueNoSonJson(): array
    {
        return [
            'U+00A0 antes de {}' => ["\xC2\xA0{}"],
            'NUL antes de {}' => ["\0{}"],
            'U+2003 antes de {}' => ["\u{2003}{}"],
            'dos BOM' => ["\xEF\xBB\xBF\xEF\xBB\xBF{}"],
            'solo U+00A0' => ["\xC2\xA0"],
            'un JSON cortado' => ['{"rut":"11111111-1","estado":'],
        ];
    }

    #[DataProvider('cuerposQueNoSonJson')]
    public function testUnCuerpoQueNoEsJsonEsErrorDeApiConElCuerpoSinRecortar(string $cuerpo): void
    {
        $transporte = TransporteFalso::ok($cuerpo);

        $error = $this->capturar(fn () => $this->cliente($transporte)->llamarJson('certificaciones_v1_stats'));

        self::assertSame(ErrorDeApi::class, $error::class);
        self::assertInstanceOf(ErrorDeApi::class, $error);
        self::assertSame(self::MENSAJE_2XX_NO_JSON, $error->mensaje);
        self::assertSame($cuerpo, $error->cuerpo);
    }

    public function testUnByteQueNoEsUtf8EnUn2xxSeLeeComoU0xFFFD(): void
    {
        $transporte = TransporteFalso::ok("{\"comuna\":\"Pe\xF1alol\xE9n\"}");

        self::assertSame(
            ['comuna' => "Pe\u{FFFD}alol\u{FFFD}n"],
            $this->cliente($transporte)->llamarJson('certificaciones_v1_stats'),
        );
    }

    public function testUn200ConTextoQueNoEsJsonTambienEsErrorDeApi(): void
    {
        $transporte = new TransporteFalso(new RespuestaCruda(200, [], 'listo, sin JSON'));

        $error = $this->capturar(fn () => $this->cliente($transporte)->llamarJson('certificaciones_v1_stats'));

        self::assertSame(ErrorDeApi::class, $error::class);
        self::assertStringNotContainsString('listo', $error->getMessage());
    }

    public function testUnCuerpoVacioEsNull(): void
    {
        $transporte = new TransporteFalso(new RespuestaCruda(204, [], ''));

        self::assertNull($this->cliente($transporte)->llamarJson('certificaciones_v1_stats'));
    }

    public function testUnObjetoJsonEsUnArregloAsociativo(): void
    {
        $transporte = TransporteFalso::ok('{"Total":3,"Detalle":{"Aprobadas":[1,2]}}');

        self::assertSame(
            ['Total' => 3, 'Detalle' => ['Aprobadas' => [1, 2]]],
            $this->cliente($transporte)->llamarJson('certificaciones_v1_stats'),
        );
    }

    public function testUnValorJsonQueNoEsObjetoSeDevuelveTalCual(): void
    {
        // caf_v1_descargar responde un texto JSON y caf_v1_anular un booleano.
        $texto = TransporteFalso::ok('"<AUTORIZACION/>"');
        $booleano = TransporteFalso::ok('true');

        self::assertSame('<AUTORIZACION/>', $this->cliente($texto)->llamarJson('caf_v1_descargar', self::DESCARGAR));
        self::assertTrue($this->cliente($booleano)->llamarJson('certificaciones_v1_stats'));
    }

    public function testLlamarDevuelveLaRespuestaCruda2xx(): void
    {
        $transporte = new TransporteFalso(new RespuestaCruda(201, ['X-Uno' => '1'], 'no JSON'));

        $respuesta = $this->cliente($transporte)->llamar('certificaciones_v1_stats');

        self::assertSame(201, $respuesta->status);
        self::assertSame('no JSON', $respuesta->cuerpo);
        self::assertSame(['x-uno' => '1'], $respuesta->cabeceras);
    }

    // Las esperas (guía 4)

    public function testLaEsperaSinRetryAfterDoblaDesde500HastaElTopeDe8000(): void
    {
        $transporte = new TransporteFalso(...array_fill(0, 7, TransporteFalso::RED));

        $this->capturar(fn () => $this->cliente($transporte, ['maxReintentos' => 6])->llamar('certificaciones_v1_stats'));

        self::assertSame([500, 1000, 2000, 4000, 8000, 8000], $this->esperas);
        self::assertCount(7, $transporte->pedidos);
    }

    /**
     * @return array<string, array{0: float, 1: int}>
     */
    public static function factores(): array
    {
        return ['azar 0 da 0,75' => [0.0, 750], 'azar 0,5 da 1' => [0.5, 1000], 'azar 1 da 1,25' => [1.0, 1250]];
    }

    #[DataProvider('factores')]
    public function testLaEsperaSeMultiplicaPorUnFactorEntre075Y125(float $azar, int $esperado): void
    {
        $transporte = new TransporteFalso(TransporteFalso::RED, TransporteFalso::RED, self::ok());

        $this->cliente($transporte, [], $azar)->llamar('certificaciones_v1_stats');

        self::assertSame([(int) round(500 * $esperado / 1000), $esperado], $this->esperas);
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function retryAfter(): array
    {
        return [
            'segundos' => ['2', 2000],
            'con blancos' => [' 3 ', 3000],
            'cero' => ['0', 0],
            'decimal: se ignora' => ['1.5', 500],
            'fecha HTTP: se ignora' => ['Wed, 21 Oct 2026 07:28:00 GMT', 500],
            'negativo: se ignora' => ['-1', 500],
        ];
    }

    #[DataProvider('retryAfter')]
    public function testRetryAfterEnSegundosEnterosManda(string $valor, int $esperaMs): void
    {
        $transporte = new TransporteFalso(
            new RespuestaCruda(500, ['X-Codigo-Error' => 'SII_ERROR_CXN', 'Retry-After' => $valor], 'SII_ERROR_CXN:x'),
            self::ok(),
        );

        $this->cliente($transporte)->llamar('certificaciones_v1_iniciar', ['rut' => '11111111-1']);

        self::assertSame([$esperaMs], $this->esperas);
    }

    public function testUnRetryAfterMayorQueEsperaMaximaMsNoSeReintenta(): void
    {
        $transporte = new TransporteFalso(
            new RespuestaCruda(500, ['X-Codigo-Error' => 'SII_ERROR_CXN', 'Retry-After' => '31'], 'SII_ERROR_CXN:x'),
        );

        $error = $this->capturar(
            fn () => $this->cliente($transporte)->llamar('certificaciones_v1_iniciar', ['rut' => '11111111-1']),
        );

        self::assertInstanceOf(ErrorDeNegocio::class, $error);
        self::assertSame([], $this->esperas);
        self::assertCount(1, $transporte->pedidos);
    }

    public function testUn409SinCodigoEspera60SegundosMasHasta10AlAzar(): void
    {
        $transporte = new TransporteFalso(new RespuestaCruda(409, [], ''), self::ok());

        $this->cliente($transporte, ['esperaMaximaMs' => 70000], 0.25)->llamar('certificaciones_v1_stats');

        self::assertSame([62500], $this->esperas);
    }

    public function testUn409SinCodigoPorOmisionNoSeReintenta(): void
    {
        $transporte = new TransporteFalso(new RespuestaCruda(409, [], ''));

        $error = $this->capturar(fn () => $this->cliente($transporte)->llamar('certificaciones_v1_stats'));

        self::assertInstanceOf(ErrorDeLimite::class, $error);
        self::assertCount(1, $transporte->pedidos);
    }

    public function testMaxReintentosDeLaLlamadaGanaAlDelCliente(): void
    {
        $transporte = new TransporteFalso(TransporteFalso::RED, TransporteFalso::RED);

        $this->capturar(
            fn () => $this->cliente($transporte, ['maxReintentos' => 5])
                ->llamar('certificaciones_v1_stats', [], ['maxReintentos' => 1]),
        );

        self::assertCount(2, $transporte->pedidos);
    }

    public function testUnaRespuestaQueNoEs2xxLanzaElErrorClasificado(): void
    {
        $transporte = new TransporteFalso(new RespuestaCruda(500, ['X-Codigo-Error' => 'ERROR_GENERAL'], 'ERROR_GENERAL:x'));

        $error = $this->capturar(fn () => $this->cliente($transporte)->llamar('certificaciones_v1_stats'));

        self::assertInstanceOf(ErrorDeNegocio::class, $error);
        self::assertSame('ERROR_GENERAL', $error->codigo);
        self::assertSame('certificaciones_v1_stats', $error->operacion);
    }

    // Lo que lanza el transporte (Review Focus 4)

    public function testUnErrorDeConexionDelTransporteLlevaLaOperacionYNoEncadena(): void
    {
        $transporte = new TransporteFalso(TransporteFalso::TIEMPO_AGOTADO);

        $error = $this->capturar(fn () => $this->cliente($transporte)->llamar('caf_v1_descargar', self::DESCARGAR));

        self::assertInstanceOf(ErrorDeConexion::class, $error);
        self::assertTrue($error->tiempoAgotado);
        self::assertSame('caf_v1_descargar', $error->operacion);
        self::assertStringStartsWith('caf_v1_descargar: se agotó el tiempo de espera', $error->getMessage());
        self::assertNull($error->getPrevious());
    }

    public function testCualquierOtraExcepcionDelTransporteEsErrorDeConexionConMensajeFijo(): void
    {
        $transporte = self::transporteQueLanza(new \RuntimeException('secreto https://u:p@x'));

        $error = $this->capturar(fn () => $this->cliente($transporte)->llamar('caf_v1_descargar', self::DESCARGAR));

        self::assertInstanceOf(ErrorDeConexion::class, $error);
        self::assertFalse($error->tiempoAgotado);
        self::assertSame('caf_v1_descargar', $error->operacion);
        self::assertStringNotContainsString('u:p@x', $error->getMessage());
        self::assertStringNotContainsString('secreto', $error->getMessage());
        self::assertNull($error->getPrevious());
        self::assertSame(1, $transporte->intentos);
        self::assertSame([], $this->esperas);
    }

    public function testUnErrorDelLenguajeEnElTransporteTambien(): void
    {
        $transporte = self::transporteQueLanza(new \TypeError('Authorization: Basic xyz'));

        $error = $this->capturar(fn () => $this->cliente($transporte, ['maxReintentos' => 0])->llamar('certificaciones_v1_stats'));

        self::assertInstanceOf(ErrorDeConexion::class, $error);
        self::assertStringNotContainsString('Basic', $error->getMessage());
    }

    // Sin secretos a la vista (decisión 5 del spec)

    public function testElClienteNoMuestraLaApikeyNiElUsuario(): void
    {
        $cliente = new ClienteEnrolamiento([
            'usuario' => 'USUARIO-SEMBRADO-9',
            'apikey' => self::APIKEY_SEMBRADA,
            'urlBase' => 'http://127.0.0.1:1',
        ]);

        foreach (self::volcados($cliente) as $como => $texto) {
            self::assertStringNotContainsString(self::APIKEY_SEMBRADA, $texto, $como);
            self::assertStringNotContainsString('USUARIO-SEMBRADO-9', $texto, $como);
            self::assertStringNotContainsString(base64_encode('USUARIO-SEMBRADO-9:' . self::APIKEY_SEMBRADA), $texto, $como);
        }
    }

    public function testUnaFallaDelTransporteNoMuestraLaApikeyEnElErrorNiEnSuTraza(): void
    {
        $basic = base64_encode('11111111-1:' . self::APIKEY_SEMBRADA);
        // Un transporte de terceros que pone la cabecera en su mensaje.
        $transporte = new class () implements Transporte {
            public function enviar(
                string $metodo,
                string $url,
                #[\SensitiveParameter] array $cabeceras,
                #[\SensitiveParameter] ?string $cuerpo,
                int $timeoutMs,
            ): RespuestaCruda {
                $autorizacion = $cabeceras['Authorization'];
                $texto = is_string($autorizacion) ? $autorizacion : $autorizacion->revelar();
                throw new \RuntimeException('falló ' . $url . ' con ' . $texto);
            }
        };
        $cliente = ClienteEnrolamiento::paraPruebas(
            ['usuario' => '11111111-1', 'apikey' => self::APIKEY_SEMBRADA, 'maxReintentos' => 0],
            $transporte,
        );

        $error = self::conArgumentosEnLaTraza(static fn () => $cliente->llamar('certificaciones_v1_stats'));

        self::assertInstanceOf(ErrorDeConexion::class, $error);
        self::assertArrayHasKey('args', $error->getTrace()[0], 'La prueba no vio los argumentos en la traza.');
        $textos = [
            '(string) $e' => (string) $error,
            'var_export($e->getTrace())' => var_export($error->getTrace(), true),
            'print_r($e)' => print_r($error, true),
        ] + self::volcados($cliente);
        foreach ($textos as $como => $texto) {
            self::assertStringNotContainsString(self::APIKEY_SEMBRADA, $texto, $como);
            self::assertStringNotContainsString($basic, $texto, $como);
        }
    }

    public function testElTransporteCurlNoGuardaLaApikeyALaVista(): void
    {
        // Puerto 1: la conexión se rechaza enseguida, sin servidor.
        $cliente = new ClienteEnrolamiento([
            'usuario' => '11111111-1',
            'apikey' => self::APIKEY_SEMBRADA,
            'urlBase' => 'http://127.0.0.1:1',
            'maxReintentos' => 0,
        ]);

        $error = self::conArgumentosEnLaTraza(static fn () => $cliente->llamar('certificaciones_v1_stats'));

        self::assertInstanceOf(ErrorDeConexion::class, $error);
        self::assertArrayHasKey('args', $error->getTrace()[0], 'La prueba no vio los argumentos en la traza.');
        $textos = [
            '(string) $e' => (string) $error,
            'var_export($e->getTrace())' => var_export($error->getTrace(), true),
            'print_r($e)' => print_r($error, true),
        ] + self::volcados($cliente);
        foreach ($textos as $como => $texto) {
            self::assertStringNotContainsString(self::APIKEY_SEMBRADA, $texto, $como);
            self::assertStringNotContainsString(base64_encode('11111111-1:' . self::APIKEY_SEMBRADA), $texto, $como);
        }
        self::assertStringNotContainsString('127.0.0.1', $error->getMessage());
    }

    // Ayudas

    private static function ok(): RespuestaCruda
    {
        return new RespuestaCruda(200, ['Content-Type' => 'application/json'], '{}');
    }

    /**
     * @param array<string,mixed> $opciones
     */
    private function cliente(Transporte $transporte, array $opciones = [], float $azar = 0.5): ClienteEnrolamiento
    {
        $this->esperas = [];

        return ClienteEnrolamiento::paraPruebas(
            self::CREDENCIALES + $opciones,
            $transporte,
            function (int $ms): void {
                $this->esperas[] = $ms;
            },
            static fn (): float => $azar,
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

    /**
     * Corre `$llamada` con `zend.exception_ignore_args` en 0, para que la traza del error traiga los argumentos de
     * cada función (en local y en la CI vale 1, y entonces la traza no probaría nada), y devuelve el error. En toda
     * versión de PHP, 8.1 incluida: después del constructor, la `apikey` nunca viaja como argumento.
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

    /**
     * Un transporte que lanza `$excepcion` en cada intento y los cuenta.
     *
     * @return Transporte&object{intentos: int}
     */
    private static function transporteQueLanza(\Throwable $excepcion): Transporte
    {
        return new class ($excepcion) implements Transporte {
            public int $intentos = 0;

            public function __construct(private readonly \Throwable $excepcion)
            {
            }

            public function enviar(
                string $metodo,
                string $url,
                #[\SensitiveParameter] array $cabeceras,
                #[\SensitiveParameter] ?string $cuerpo,
                int $timeoutMs,
            ): RespuestaCruda {
                $this->intentos++;
                throw $this->excepcion;
            }
        };
    }

    /**
     * El cliente volcado con `var_export`, `print_r`, `var_dump`, `serialize` (si se deja) y `json_encode`.
     *
     * @return array<string,string>
     */
    private static function volcados(ClienteEnrolamiento $cliente): array
    {
        ob_start();
        var_dump($cliente);
        $volcado = (string) ob_get_clean();
        try {
            $serializado = serialize($cliente);
        } catch (\Throwable $e) {
            $serializado = $e->getMessage();
        }

        return [
            'var_export' => var_export($cliente, true),
            'print_r' => print_r($cliente, true),
            'var_dump' => $volcado,
            'serialize' => $serializado,
            '(array)' => var_export((array) $cliente, true),
            'json_encode' => (string) json_encode($cliente),
        ];
    }
}
