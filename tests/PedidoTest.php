<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\ErrorDeConexion;
use Enrolamiento\ErrorDeConfiguracion;
use Enrolamiento\ErrorDeFramework;
use Enrolamiento\Interno\Operacion;
use Enrolamiento\Interno\Pedido;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Interno\Validacion;
use Enrolamiento\Tests\Falsos\TransporteFalso;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * El núcleo del pedido: credenciales (guía 8), opciones del cliente y de la llamada (guías 3 y 9), `ambiente`
 * (guía 2) y mensajes sin valores (guía 6). Los reintentos se prueban en ReintentosTest.
 */
final class PedidoTest extends TestCase
{
    private const VARIABLES = ['ENROLAMIENTO_USUARIO', 'ENROLAMIENTO_APIKEY'];
    private const CREDENCIALES = ['usuario' => '11111111-1', 'apikey' => 'apikey-de-prueba'];
    private const LISTAR = [
        'rut' => '11111111-1',
        'tipoDocumento' => 33,
        'Data' => 'cGZ4LWRlLXBydWViYQ==',
        'Contrasenna' => 'clave-de-prueba',
    ];

    /** @var array<string, array{server: mixed, env: mixed, getenv: string|false}> */
    private array $guardadas = [];

    protected function setUp(): void
    {
        foreach (self::VARIABLES as $nombre) {
            $this->guardadas[$nombre] = [
                'server' => $_SERVER[$nombre] ?? null,
                'env' => $_ENV[$nombre] ?? null,
                'getenv' => getenv($nombre),
            ];
            unset($_SERVER[$nombre], $_ENV[$nombre]);
            putenv($nombre);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->guardadas as $nombre => $valores) {
            unset($_SERVER[$nombre], $_ENV[$nombre]);
            if ($valores['server'] !== null) {
                $_SERVER[$nombre] = $valores['server'];
            }
            if ($valores['env'] !== null) {
                $_ENV[$nombre] = $valores['env'];
            }
            putenv($valores['getenv'] === false ? $nombre : $nombre . '=' . $valores['getenv']);
        }
    }

    // Credenciales (guía 8)

    public function testLasCredencialesDelEntornoSeLeenEnElPedidoNoAlCrearElCliente(): void
    {
        $transporte = TransporteFalso::ok();
        $cliente = ClienteEnrolamiento::paraPruebas([], $transporte);
        putenv('ENROLAMIENTO_USUARIO=usuario-de-getenv');
        putenv('ENROLAMIENTO_APIKEY=apikey-de-getenv');

        $cliente->llamar('certificaciones_v1_stats');

        self::assertSame(
            'Basic ' . base64_encode('usuario-de-getenv:apikey-de-getenv'),
            $transporte->cabecerasDe(0)['authorization'],
        );
    }

    public function testLasCredencialesSeLeenEnCadaPedido(): void
    {
        $transporte = new TransporteFalso(...[self::respuestaOk(), self::respuestaOk()]);
        $cliente = ClienteEnrolamiento::paraPruebas([], $transporte);
        putenv('ENROLAMIENTO_USUARIO=primero');
        putenv('ENROLAMIENTO_APIKEY=apikey-1');
        $cliente->llamar('certificaciones_v1_stats');
        putenv('ENROLAMIENTO_USUARIO=segundo');
        putenv('ENROLAMIENTO_APIKEY=apikey-2');
        $cliente->llamar('certificaciones_v1_stats');

        self::assertSame('Basic ' . base64_encode('segundo:apikey-2'), $transporte->cabecerasDe(1)['authorization']);
    }

    public function testLasCredencialesSoloEnEnvComoEnSymfony(): void
    {
        $_ENV['ENROLAMIENTO_USUARIO'] = 'usuario-de-env';
        $_ENV['ENROLAMIENTO_APIKEY'] = 'apikey-de-env';
        $transporte = TransporteFalso::ok();

        ClienteEnrolamiento::paraPruebas([], $transporte)->llamar('certificaciones_v1_stats');

        self::assertSame(
            'Basic ' . base64_encode('usuario-de-env:apikey-de-env'),
            $transporte->cabecerasDe(0)['authorization'],
        );
    }

    public function testServerGanaAGetenv(): void
    {
        putenv('ENROLAMIENTO_USUARIO=usuario-de-getenv');
        putenv('ENROLAMIENTO_APIKEY=apikey-de-getenv');
        $_SERVER['ENROLAMIENTO_USUARIO'] = 'usuario-de-server';
        $transporte = TransporteFalso::ok();

        ClienteEnrolamiento::paraPruebas([], $transporte)->llamar('certificaciones_v1_stats');

        self::assertSame(
            'Basic ' . base64_encode('usuario-de-server:apikey-de-getenv'),
            $transporte->cabecerasDe(0)['authorization'],
        );
    }

    public function testLasOpcionesGananAlEntorno(): void
    {
        putenv('ENROLAMIENTO_USUARIO=usuario-de-getenv');
        putenv('ENROLAMIENTO_APIKEY=apikey-de-getenv');
        $transporte = TransporteFalso::ok();

        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte)->llamar('certificaciones_v1_stats');

        self::assertSame(
            'Basic ' . base64_encode('11111111-1:apikey-de-prueba'),
            $transporte->cabecerasDe(0)['authorization'],
        );
    }

    /**
     * @return array<string, array{0: array<string,string>}>
     */
    public static function credencialesIncompletas(): array
    {
        return [
            'sin nada' => [[]],
            'sin apikey' => [['usuario' => '11111111-1']],
            'sin usuario' => [['apikey' => 'apikey-de-prueba']],
            'apikey vacía' => [['usuario' => '11111111-1', 'apikey' => '']],
        ];
    }

    /**
     * @param array<string,string> $opciones
     */
    #[DataProvider('credencialesIncompletas')]
    public function testSinCredencialesNoSeEnviaNada(array $opciones): void
    {
        $transporte = TransporteFalso::ok();
        $cliente = ClienteEnrolamiento::paraPruebas($opciones, $transporte);

        $error = $this->capturar(fn () => $cliente->llamar('certificaciones_v1_stats'));

        self::assertStringContainsString('ENROLAMIENTO_USUARIO', $error->getMessage());
        self::assertStringContainsString('ENROLAMIENTO_APIKEY', $error->getMessage());
        self::assertCount(0, $transporte->pedidos);
    }

    public function testAuthorizationEsBasicConLasCredencialesEnUtf8(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(['usuario' => 'ñandú', 'apikey' => 'contraseña-ñ'], $transporte)
            ->llamar('certificaciones_v1_stats');

        self::assertSame(
            'Basic ' . base64_encode("\xC3\xB1and\xC3\xBA:contrase\xC3\xB1a-\xC3\xB1"),
            $transporte->cabecerasDe(0)['authorization'],
        );
    }

    public function testUnaCabeceraAuthorizationDelLlamadorNoReemplazaLaDelSdk(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['cabeceras' => ['authorization' => 'Bearer otro']], $transporte)
            ->llamar('certificaciones_v1_stats');

        $autorizaciones = array_filter(
            $transporte->pedidos[0]['cabeceras'],
            static fn (string $nombre): bool => strtolower($nombre) === 'authorization',
            ARRAY_FILTER_USE_KEY,
        );
        self::assertSame(['Authorization' => 'Basic ' . base64_encode('11111111-1:apikey-de-prueba')], $autorizaciones);
    }

    // Opciones del cliente y transporte

    public function testUnaClaveConGuionBajoEsDesconocidaYLaListaDeValidasNoTieneNinguna(): void
    {
        $error = $this->capturar(fn () => new ClienteEnrolamiento(['_transporte' => TransporteFalso::ok()]));

        $mensaje = $error->getMessage();
        self::assertStringContainsString('`_transporte`', $mensaje);
        self::assertSame(1, preg_match('/Las opciones son: ([^.]+)\./u', $mensaje, $m), $mensaje);
        $validas = array_map('trim', explode(',', str_replace('`', '', $m[1])));
        self::assertSame(
            ['usuario', 'apikey', 'ambiente', 'urlBase', 'timeoutMs', 'maxReintentos', 'esperaMaximaMs', 'cabeceras',
                'clienteHttp', 'fabricaDePedidos', 'fabricaDeFlujos'],
            $validas,
        );
        foreach ($validas as $clave) {
            self::assertStringNotContainsString('_', $clave);
        }
    }

    public function testUnaClaveDesconocidaADosEdicionesNoTieneSugerencia(): void
    {
        $error = $this->capturar(fn () => new ClienteEnrolamiento(['ambeinte' => 0]));

        self::assertStringContainsString('`ambeinte`', $error->getMessage());
        self::assertStringNotContainsString('¿quiso decir', $error->getMessage());
    }

    public function testUnaClaveConOtrasMayusculasSugiereLaBuena(): void
    {
        $error = $this->capturar(fn () => new ClienteEnrolamiento(['Ambiente' => 0]));

        self::assertStringContainsString('(¿quiso decir `ambiente`?)', $error->getMessage());
    }

    public function testElClienteNoCreaElTransporteAlConstruirse(): void
    {
        $cliente = new ClienteEnrolamiento();

        $propiedad = new \ReflectionProperty(ClienteEnrolamiento::class, 'transporte');
        self::assertNull($propiedad->getValue($cliente));
    }

    public function testParaPruebasUsaElTransporteDado(): void
    {
        $transporte = TransporteFalso::ok();
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $propiedad = new \ReflectionProperty(ClienteEnrolamiento::class, 'transporte');
        self::assertSame($transporte, $propiedad->getValue($cliente));
    }

    public function testParaPruebasGuardaDormirYAzar(): void
    {
        $dormir = static function (int $ms): void {
        };
        $azar = static fn (): float => 0.5;
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, TransporteFalso::ok(), $dormir, $azar);

        self::assertNotNull((new \ReflectionProperty(ClienteEnrolamiento::class, 'dormir'))->getValue($cliente));
        self::assertNotNull((new \ReflectionProperty(ClienteEnrolamiento::class, 'azar'))->getValue($cliente));
    }

    public function testElPedidoLlevaUserAgentAcceptYContentType(): void
    {
        $transporte = new TransporteFalso(self::respuestaOk(), self::respuestaOk());
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['ambiente' => 0], $transporte);
        $cliente->llamar('certificaciones_v1_stats');
        $cliente->llamar('caf_v1_listar', self::LISTAR);

        $sinCuerpo = $transporte->cabecerasDe(0);
        self::assertSame('enrolamiento-php/0.3.0', $sinCuerpo['user-agent']);
        self::assertSame('application/json', $sinCuerpo['accept']);
        self::assertArrayNotHasKey('content-type', $sinCuerpo);
        self::assertNull($transporte->pedidos[0]['cuerpo']);
        self::assertSame('application/json', $transporte->cabecerasDe(1)['content-type']);
    }

    public function testLaUrlBasePorOmisionYElTimeoutPorOmision(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte)->llamar('certificaciones_v1_stats');

        self::assertSame('https://api.enrolamiento.cl/v1/certificaciones/stats', $transporte->pedidos[0]['url']);
        self::assertSame(65000, $transporte->pedidos[0]['timeoutMs']);
    }

    // urlBase (guía 9)

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function urlsAceptadas(): array
    {
        return [
            'localhost' => ['http://localhost:4010', 'http://localhost:4010/v1/certificaciones/stats'],
            '127.0.0.1' => ['http://127.0.0.1:4010/', 'http://127.0.0.1:4010/v1/certificaciones/stats'],
            '[::1]' => ['http://[::1]:4010', 'http://[::1]:4010/v1/certificaciones/stats'],
            'sandbox' => [ClienteEnrolamiento::URL_DEL_SANDBOX, 'https://sandbox.enrolamiento.cl/v1/certificaciones/stats'],
            'https con ruta' => ['https://ejemplo.cl/api/', 'https://ejemplo.cl/api/v1/certificaciones/stats'],
            'HTTPS en mayúsculas' => ['HTTPS://ejemplo.cl', 'HTTPS://ejemplo.cl/v1/certificaciones/stats'],
        ];
    }

    #[DataProvider('urlsAceptadas')]
    public function testUrlBaseAceptada(string $urlBase, string $url): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['urlBase' => $urlBase], $transporte)
            ->llamar('certificaciones_v1_stats');

        self::assertSame($url, $transporte->pedidos[0]['url']);
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function urlsRechazadas(): array
    {
        return [
            'http a un host remoto' => ['http://ejemplo.cl', 'ejemplo.cl'],
            'http a un subdominio de localhost' => ['http://localhost.ejemplo.cl', 'ejemplo.cl'],
            'con credenciales' => ['https://usuario-secreto:clave-secreta@ejemplo.cl', 'secret'],
            'con usuario solo' => ['https://usuario-secreto@ejemplo.cl', 'secret'],
            'con query' => ['https://ejemplo.cl/?token=valor-secreto', 'secreto'],
            'con fragmento' => ['https://ejemplo.cl/#valor-secreto', 'secreto'],
            'sin esquema' => ['api.ejemplo.cl', 'ejemplo.cl'],
            'ftp' => ['ftp://ejemplo.cl', 'ejemplo.cl'],
            'con espacios' => ['https://ejemplo .cl', 'ejemplo .cl'],
            'vacía' => ['', 'xxxxxx'],
            'no es texto' => [42, 'xxxxxx'],
        ];
    }

    #[DataProvider('urlsRechazadas')]
    public function testUrlBaseRechazadaSinCopiarla(mixed $urlBase, string $noDebeAparecer): void
    {
        $error = $this->capturar(fn () => new ClienteEnrolamiento(self::CREDENCIALES + ['urlBase' => $urlBase]));

        self::assertStringContainsString('urlBase', $error->getMessage());
        self::assertStringNotContainsString($noDebeAparecer, $error->getMessage());
    }

    // ambiente (guía 2, Review Focus 2)

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function ambientesQueNoSonElEntero0Ni1(): array
    {
        return [
            "'0'" => ['0'],
            "'1'" => ['1'],
            '0.0' => [0.0],
            '1.0' => [1.0],
            'false' => [false],
            'true' => [true],
            'el entero 2' => [2],
            'el entero -1' => [-1],
            'un arreglo' => [[0]],
        ];
    }

    #[DataProvider('ambientesQueNoSonElEntero0Ni1')]
    public function testAmbienteEnLaLlamadaQueNoEsElEntero0Ni1(mixed $ambiente): void
    {
        $transporte = TransporteFalso::ok();
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $error = $this->capturar(fn () => $cliente->llamar('caf_v1_listar', self::LISTAR + ['ambiente' => $ambiente]));

        self::assertStringContainsString('entero', $error->getMessage());
        self::assertStringContainsString('`ambiente`', $error->getMessage());
        self::assertCount(0, $transporte->pedidos);
    }

    #[DataProvider('ambientesQueNoSonElEntero0Ni1')]
    public function testAmbienteDelClienteQueNoEsElEntero0Ni1(mixed $ambiente): void
    {
        $transporte = TransporteFalso::ok();

        $error = $this->capturar(function () use ($ambiente, $transporte): void {
            ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['ambiente' => $ambiente], $transporte)
                ->llamar('caf_v1_listar', self::LISTAR);
        });

        self::assertStringContainsString('entero', $error->getMessage());
        self::assertStringContainsString('`ambiente`', $error->getMessage());
        self::assertCount(0, $transporte->pedidos);
    }

    public function testAmbienteNullEnLaLlamadaTomaElDelCliente(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['ambiente' => 1], $transporte)
            ->llamar('caf_v1_listar', self::LISTAR + ['ambiente' => null]);

        self::assertSame(['ambiente' => '1'], $transporte->queryDe(0));
    }

    public function testAmbienteNullEnLaLlamadaSinAmbienteEnElClienteFalta(): void
    {
        $transporte = TransporteFalso::ok();
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $error = $this->capturar(fn () => $cliente->llamar('caf_v1_listar', self::LISTAR + ['ambiente' => null]));

        self::assertStringContainsString('falta `ambiente`', $error->getMessage());
        self::assertCount(0, $transporte->pedidos);
    }

    public function testAmbienteNullEnElClienteEsComoNoDarlo(): void
    {
        $transporte = TransporteFalso::ok();
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['ambiente' => null], $transporte);

        $error = $this->capturar(fn () => $cliente->llamar('caf_v1_listar', self::LISTAR));

        self::assertStringContainsString('falta `ambiente`', $error->getMessage());
        self::assertCount(0, $transporte->pedidos);
    }

    public function testAmbienteDeTextoDiceComoConvertirlo(): void
    {
        $error = $this->capturar(fn () => new ClienteEnrolamiento(['ambiente' => '0']));

        self::assertStringContainsString('(int)', $error->getMessage());
    }

    // Cuerpo, ruta, query y cabeceras

    public function testUnTextoEnLatin1EnElCuerpoNoSeEnviaNiSeCopia(): void
    {
        $transporte = TransporteFalso::ok();
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['ambiente' => 0], $transporte);

        $error = $this->capturar(
            fn () => $cliente->llamar('caf_v1_listar', ['Contrasenna' => "Pe\xF1alol\xE9n"] + self::LISTAR),
        );

        self::assertStringNotContainsString("Pe\xF1alol\xE9n", $error->getMessage());
        self::assertStringContainsString('UTF-8', $error->getMessage());
        self::assertSame(1, preg_match('//u', $error->getMessage()), 'El mensaje no es UTF-8 válido.');
        self::assertNull($error->getPrevious());
        self::assertCount(0, $transporte->pedidos);
    }

    public function testUnNumeroNoFinitoEnElCuerpoNoSeEnvia(): void
    {
        $transporte = TransporteFalso::ok();
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $this->capturar(fn () => $cliente->llamar('portabilidad_v1_sesiones', ['rut' => '11111111-1', 'prueba' => NAN]));

        self::assertCount(0, $transporte->pedidos);
    }

    public function testElCuerpoSinPropiedadesEsUnObjetoVacio(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['ambiente' => 0], $transporte)
            ->llamar('caf_v1_listar', ['rut' => '11111111-1', 'tipoDocumento' => 33]);

        self::assertSame('{}', $transporte->pedidos[0]['cuerpo']);
    }

    public function testElCuerpoConservaNullDecimalesBarrasYUnicode(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte)->llamar('portabilidad_v1_sesiones', [
            'rut' => '11111111-1',
            'referencia_externa' => null,
            'url_retorno' => 'https://ejemplo.cl/volver?a=ñ',
        ]);

        self::assertSame(
            '{"rut":"11111111-1","referencia_externa":null,"url_retorno":"https://ejemplo.cl/volver?a=ñ"}',
            $transporte->pedidos[0]['cuerpo'],
        );
    }

    public function testUnDecimalSinParteFraccionariaConservaElPuntoCero(): void
    {
        // JSON_PRESERVE_ZERO_FRACTION: 1.0 viaja como 1.0, no como 1. El contrato 1.19.0 no tiene campos de número
        // decimal; se usan campos de texto porque el SDK pasa el valor del cuerpo tal como llega, sin validar su tipo.
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte)->llamar('portabilidad_v1_sesiones', [
            'rut' => '11111111-1',
            'referencia_externa' => 1.0,
            'url_retorno' => 2.5,
        ]);

        self::assertSame(
            '{"rut":"11111111-1","referencia_externa":1.0,"url_retorno":2.5}',
            $transporte->pedidos[0]['cuerpo'],
        );
    }

    public function testNullEnLaQuerySeOmite(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte)
            ->llamar('caf_v1_descargar', self::LISTAR + ['cantidad' => 10, 'ambiente' => 1, 'ultimoFolio' => null]);

        self::assertSame(['ambiente' => '1'], $transporte->queryDe(0));
    }

    public function testLaQueryConvierteBooleanosYCodificaLosValores(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte)->llamar(
            'caf_v1_descargar',
            self::LISTAR + ['cantidad' => 10, 'ambiente' => 0, 'descargarCafAntiguos' => true, 'ultimoFolio' => 5],
        );

        self::assertSame(['descargarCafAntiguos' => 'true', 'ultimoFolio' => '5', 'ambiente' => '0'], $transporte->queryDe(0));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function rutasInvalidas(): array
    {
        return ['null' => [null], 'vacía' => [''], '.' => ['.'], '..' => ['..'], 'un arreglo' => [['x']]];
    }

    #[DataProvider('rutasInvalidas')]
    public function testParametroDeRutaInvalido(mixed $rut): void
    {
        $transporte = TransporteFalso::ok();
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $error = $this->capturar(fn () => $cliente->llamar('certificaciones_v1_consultar', ['rut' => $rut]));

        self::assertStringContainsString('`rut`', $error->getMessage());
        self::assertCount(0, $transporte->pedidos);
    }

    public function testLaRutaSeCodificaComoEncodeURIComponent(): void
    {
        $transporte = new TransporteFalso(self::respuestaOk(), self::respuestaOk());
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);
        $cliente->llamar('respaldos_v1_consultar', ['id' => 'a b+ñ~%']);
        // `!'()*` quedan sin codificar, como en encodeURIComponent; rawurlencode los codificaría.
        $cliente->llamar('respaldos_v1_consultar', ['id' => "AZaz09-_.!~*'()"]);

        self::assertSame('/v1/respaldos/a%20b%2B%C3%B1~%25', $transporte->rutaDe(0));
        self::assertSame("/v1/respaldos/AZaz09-_.!~*'()", $transporte->rutaDe(1));
    }

    public function testLaQuerySeCodificaComoUrlSearchParams(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte)->llamar(
            'caf_v1_anulacion_masiva_anular',
            [
                'rut' => '11111111-1',
                'tipoDocumento' => 33,
                'folioInicial' => 1,
                'folioFinal' => 10,
                'ambiente' => 0,
                'Data' => 'x',
                'Contrasenna' => 'y',
                'mensaje' => "a b+*~'()!",
            ],
        );

        // `*` queda; el espacio es `+`; `~`, `'`, `(`, `)` y `!` van codificados.
        self::assertStringEndsWith('?mensaje=a+b%2B*%7E%27%28%29%21&ambiente=0', $transporte->pedidos[0]['url']);
    }

    public function testUnaCabeceraDeParametroAceptaTextoYBooleano(): void
    {
        $transporte = new TransporteFalso(self::respuestaOk(), self::respuestaOk());
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['ambiente' => 0], $transporte);
        $cliente->llamar('caf_v1_descargar', self::LISTAR + ['cantidad' => 1, 'consultarSii' => 'forzar']);
        $cliente->llamar('caf_v1_descargar', self::LISTAR + ['cantidad' => 1, 'consultarSii' => true]);

        self::assertSame('forzar', $transporte->cabecerasDe(0)['x-consultar-sii']);
        self::assertSame('true', $transporte->cabecerasDe(1)['x-consultar-sii']);
    }

    public function testUnParametroDeCabeceraNullEsAusente(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['ambiente' => 0], $transporte)
            ->llamar('caf_v1_descargar', self::LISTAR + ['cantidad' => 1, 'consultarSii' => null]);

        self::assertArrayNotHasKey('x-consultar-sii', $transporte->cabecerasDe(0));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function valoresDeCabeceraInvalidos(): array
    {
        return [
            'CR LF' => ["mi-erp\r\nX-Inyectada: 1"],
            'NUL' => ["mi-erp\x002.3"],
            'DEL' => ["mi-erp\x7F2.3"],
            'un carácter sobre U+00FF' => ['mi-erp €'],
            'un emoji' => ["mi-erp \u{1F600}"],
        ];
    }

    #[DataProvider('valoresDeCabeceraInvalidos')]
    public function testUnValorDeCabeceraInvalidoNoSeEnviaNiSeCopia(string $valor): void
    {
        $transporte = TransporteFalso::ok();
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $error = $this->capturar(fn () => $cliente->llamar(
            'certificaciones_v1_stats',
            [],
            ['cabeceras' => ['User-Agent' => $valor]],
        ));

        self::assertStringNotContainsString('mi-erp', $error->getMessage());
        self::assertCount(0, $transporte->pedidos);
    }

    public function testUnValorDeCabeceraEnLatin1OConCaracteresHastaUFFSeAcepta(): void
    {
        $transporte = new TransporteFalso(self::respuestaOk(), self::respuestaOk());
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);
        $cliente->llamar('certificaciones_v1_stats', [], ['cabeceras' => ['X-Nombre' => "Mu\xF1oz"]]);
        $cliente->llamar('certificaciones_v1_stats', [], ['cabeceras' => ['X-Nombre' => "Mu\u{F1}oz\tÿ"]]);

        self::assertSame("Mu\xF1oz", $transporte->cabecerasDe(0)['x-nombre']);
        self::assertSame("Mu\u{F1}oz\tÿ", $transporte->cabecerasDe(1)['x-nombre']);
    }

    // User-Agent (guía 11)

    public function testElUserAgentDelIntegradorVaDetrasDelDelSdk(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['cabeceras' => ['User-Agent' => 'mi-erp/2.3']], $transporte)
            ->llamar('certificaciones_v1_stats');

        self::assertSame(
            'enrolamiento-php/' . ClienteEnrolamiento::VERSION . ' mi-erp/2.3',
            $transporte->cabecerasDe(0)['user-agent'],
        );
    }

    public function testElUserAgentDeLaLlamadaGanaAlDelClienteSinDistinguirMayusculas(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['cabeceras' => ['User-Agent' => 'cliente/1.0']], $transporte)
            ->llamar('certificaciones_v1_stats', [], ['cabeceras' => ['USER-AGENT' => " \t llamada/2.0 \t"]]);

        $cabeceras = $transporte->pedidos[0]['cabeceras'];
        self::assertSame(['User-Agent' => 'enrolamiento-php/' . ClienteEnrolamiento::VERSION . ' llamada/2.0'], array_filter(
            $cabeceras,
            static fn (string $nombre): bool => strtolower($nombre) === 'user-agent',
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * @return array<string, array{0: array<string,mixed>, 1: array<string,mixed>}>
     */
    public static function userAgentsQueNoAgreganNada(): array
    {
        return [
            'vacío' => [['User-Agent' => ''], []],
            'de solo espacios y tabuladores' => [[], ['user-agent' => " \t "]],
            'null en la llamada, sin el del cliente' => [[], ['User-Agent' => null]],
        ];
    }

    /**
     * @param array<string,mixed> $delCliente
     * @param array<string,mixed> $deLaLlamada
     */
    #[DataProvider('userAgentsQueNoAgreganNada')]
    public function testUnUserAgentVacioNoAgregaNada(array $delCliente, array $deLaLlamada): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['cabeceras' => $delCliente], $transporte)
            ->llamar('certificaciones_v1_stats', [], ['cabeceras' => $deLaLlamada]);

        self::assertSame('enrolamiento-php/' . ClienteEnrolamiento::VERSION, $transporte->cabecerasDe(0)['user-agent']);
    }

    public function testUnUserAgentNullEnLaLlamadaDejaElDelCliente(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['cabeceras' => ['User-Agent' => 'mi-erp/2.3']], $transporte)
            ->llamar('certificaciones_v1_stats', [], ['cabeceras' => ['User-Agent' => null]]);

        self::assertSame(
            'enrolamiento-php/' . ClienteEnrolamiento::VERSION . ' mi-erp/2.3',
            $transporte->cabecerasDe(0)['user-agent'],
        );
    }

    public function testUnaCabeceraConSaltoDeLineaNoSeEnviaNiSeCopia(): void
    {
        $transporte = TransporteFalso::ok();
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['ambiente' => 0], $transporte);

        $error = $this->capturar(fn () => $cliente->llamar(
            'caf_v1_descargar',
            self::LISTAR + ['cantidad' => 1, 'consultarSii' => "forzar\r\nX-Inyectada: valor-secreto"],
        ));

        self::assertStringNotContainsString('valor-secreto', $error->getMessage());
        self::assertCount(0, $transporte->pedidos);
    }

    // Opciones de la llamada

    public function testLasCabecerasDeLaLlamadaGananALasDelCliente(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(
            self::CREDENCIALES + ['cabeceras' => ['X-Uno' => 'cliente', 'X-Dos' => 'cliente']],
            $transporte,
        )->llamar('certificaciones_v1_stats', [], ['cabeceras' => ['x-dos' => 'llamada'], 'timeoutMs' => 1000]);

        $cabeceras = $transporte->cabecerasDe(0);
        self::assertSame('cliente', $cabeceras['x-uno']);
        self::assertSame('llamada', $cabeceras['x-dos']);
        self::assertSame(1000, $transporte->pedidos[0]['timeoutMs']);
    }

    public function testUnaOpcionDeLaLlamadaDesconocidaSugiereLaParecida(): void
    {
        $transporte = TransporteFalso::ok();
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $error = $this->capturar(fn () => $cliente->llamar('certificaciones_v1_stats', [], ['timeoutms' => 10]));

        self::assertStringContainsString('(¿quiso decir `timeoutMs`?)', $error->getMessage());
        self::assertCount(0, $transporte->pedidos);
    }

    /**
     * @return array<string, array{0: array<string,mixed>, 1: string}>
     */
    public static function opcionesFueraDeRango(): array
    {
        return [
            'timeoutMs 0' => [['timeoutMs' => 0], 'timeoutMs'],
            'timeoutMs decimal' => [['timeoutMs' => 1.5], 'timeoutMs'],
            'timeoutMs texto' => [['timeoutMs' => '1000'], 'timeoutMs'],
            'maxReintentos 11' => [['maxReintentos' => 11], 'maxReintentos'],
            'maxReintentos -1' => [['maxReintentos' => -1], 'maxReintentos'],
            'esperaMaximaMs -1' => [['esperaMaximaMs' => -1], 'esperaMaximaMs'],
            'cabeceras lista' => [['cabeceras' => ['X-A: b']], 'cabeceras'],
            'cabeceras con nombre inválido' => [['cabeceras' => ['X A' => 'b']], 'cabeceras'],
            'cabeceras con valor no texto' => [['cabeceras' => ['X-A' => 1]], 'X-A'],
            'usuario no texto' => [['usuario' => 11111111], 'usuario'],
            'apikey no texto' => [['apikey' => 12345678], 'apikey'],
        ];
    }

    /**
     * @param array<string,mixed> $opciones
     */
    #[DataProvider('opcionesFueraDeRango')]
    public function testOpcionDelClienteFueraDeRango(array $opciones, string $nombre): void
    {
        $error = $this->capturar(fn () => new ClienteEnrolamiento($opciones));

        self::assertStringContainsString($nombre, $error->getMessage());
        self::assertStringNotContainsString('12345678', $error->getMessage());
    }

    public function testOpcionDeLaLlamadaFueraDeRango(): void
    {
        $transporte = TransporteFalso::ok();
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $error = $this->capturar(fn () => $cliente->llamar('certificaciones_v1_stats', [], ['maxReintentos' => 11]));

        self::assertStringContainsString('maxReintentos', $error->getMessage());
        self::assertCount(0, $transporte->pedidos);
    }

    // Un intento

    public function testUnaRespuestaQueNoEs2xxLanzaElErrorClasificadoSinOtroIntento(): void
    {
        $transporte = new TransporteFalso(new RespuestaCruda(503, ['Retry-After' => '1'], '{"Message":"x"}'));

        try {
            ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte)->llamar('certificaciones_v1_stats');
            self::fail('No lanzó ErrorDeFramework.');
        } catch (ErrorDeFramework $e) {
            self::assertSame(503, $e->status);
            self::assertSame(['retry-after' => '1'], $e->cabeceras);
        }
        self::assertCount(1, $transporte->pedidos);
    }

    public function testUnaOperacionQueRecibeAmbienteLoExigeAunqueElCatalogoNoLoMarqueObligatorio(): void
    {
        $op = new Operacion(
            id: 'sintetica_v1_query',
            grupo: ['sintetica'],
            nombre: 'query',
            metodo: 'GET',
            ruta: '/v1/sintetica',
            enRuta: [],
            enQuery: ['ambiente'],
            enCabecera: [],
            enCuerpo: [],
            cuerpo: 'ninguno',
            idempotente: true,
            irreversible: false,
            ambiente: 'query',
            ambienteObligatorio: false,
            queryFija: [],
            reintentable: ['automatico' => [], 'manual' => [], 'nunca' => []],
        );

        $error = $this->capturar(
            fn () => Pedido::armar($op, [], [], null, 'https://api.enrolamiento.cl', [], 65000, 2, 30000),
        );
        $conAmbiente = Pedido::armar($op, ['ambiente' => 0], [], null, 'https://api.enrolamiento.cl', [], 65000, 2, 30000);

        self::assertStringContainsString('falta `ambiente`', $error->getMessage());
        self::assertSame('https://api.enrolamiento.cl/v1/sintetica?ambiente=0', $conAmbiente->url);
    }

    public function testUnObjetoAnonimoSeDescribeSinRutaDeArchivoNiNul(): void
    {
        $descripcion = Validacion::describir(new class () {
        });

        self::assertSame('un objeto class@anonymous', $descripcion);
    }

    public function testUnaCabeceraNullSeOmiteComoUnaOpcionNull(): void
    {
        $transporte = TransporteFalso::ok();
        ClienteEnrolamiento::paraPruebas(
            self::CREDENCIALES + ['cabeceras' => ['X-Nula' => null, 'X-Cliente' => 'a']],
            $transporte,
        )->llamar('certificaciones_v1_stats', [], ['cabeceras' => ['X-Otra-Nula' => null]]);

        $cabeceras = $transporte->cabecerasDe(0);
        self::assertSame('a', $cabeceras['x-cliente']);
        self::assertArrayNotHasKey('x-nula', $cabeceras);
        self::assertArrayNotHasKey('x-otra-nula', $cabeceras);
    }

    public function testUnaFallaDeRedEnUnaOperacionNoIdempotenteSeLanzaSinOtroIntento(): void
    {
        $transporte = new TransporteFalso(TransporteFalso::RED, self::respuestaOk());

        try {
            ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte)
                ->llamar('caf_v1_descargar', self::LISTAR + ['cantidad' => 1, 'ambiente' => 0]);
            self::fail('No lanzó ErrorDeConexion.');
        } catch (ErrorDeConexion) {
        }

        self::assertCount(1, $transporte->pedidos);
    }

    public function testUnaOperacionQueNoExiste(): void
    {
        $transporte = TransporteFalso::ok();

        $this->capturar(fn () => ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte)->llamar('no_existe'));

        self::assertCount(0, $transporte->pedidos);
    }

    private static function respuestaOk(): RespuestaCruda
    {
        return new RespuestaCruda(200, ['content-type' => 'application/json'], '{}');
    }

    private function capturar(callable $accion): ErrorDeConfiguracion
    {
        try {
            $accion();
        } catch (ErrorDeConfiguracion $e) {
            return $e;
        }
        self::fail('No lanzó ErrorDeConfiguracion.');
    }
}
