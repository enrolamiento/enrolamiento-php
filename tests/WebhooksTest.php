<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ErrorDeConfiguracion;
use Enrolamiento\ErrorDeFirma;
use Enrolamiento\Webhooks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebhooksTest extends TestCase
{
    private const VARIABLE = 'ENROLAMIENTO_WEBHOOK_SECRETO';

    /** El caso «firma válida» de `vectors/webhooks.json`. */
    private const CUERPO_BASE64 = 'eyJldmVudG8iOiJjZXJ0aWZpY2FjaW9uLmZpbmFsaXphZGEiLCJpZCI6ImVudHJlZ2EtZGUtcHJ1ZWJhLTEiLCJmZWNoYSI6IjIwMjYtMTEtMzBUMDk6MDA6MDAtMDM6MDAiLCJydXQiOiIxMTExMTExMS0xIiwicmVzb2x1Y2lvbiI6eyJudW1lcm8iOjgwLCJmZWNoYSI6IjIwMjYtMTEtMzAifSwicmVzcGFsZG8iOm51bGx9';
    private const FECHA = '2026-11-30T09:00:00-03:00';
    private const FIRMA = 'sha256=34e90f19448dadaa7e40859a91267366d261f456cf17c5d3145c280eebbc5c2f';
    private const SECRETO = 'secreto-de-prueba';
    private const AHORA = 1796040000000;
    private const EVENTO = [
        'evento' => 'certificacion.finalizada',
        'id' => 'entrega-de-prueba-1',
        'fecha' => '2026-11-30T09:00:00-03:00',
        'rut' => '11111111-1',
        'resolucion' => ['numero' => 80, 'fecha' => '2026-11-30'],
        'respaldo' => null,
    ];

    /** Un secreto que no aparece en ningún otro lado, para buscarlo en mensajes y volcados. */
    private const SECRETO_UNICO = 'zq-secreto-que-no-debe-aparecer-7731';

    /** @var array<string,mixed> */
    private array $server;

    /** @var array<string,mixed> */
    private array $env;

    private string|false $getenv;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $this->env = $_ENV;
        $this->getenv = getenv(self::VARIABLE);
        unset($_SERVER[self::VARIABLE], $_ENV[self::VARIABLE]);
        putenv(self::VARIABLE);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_ENV = $this->env;
        putenv($this->getenv === false ? self::VARIABLE : self::VARIABLE . '=' . $this->getenv);
    }

    private static function cuerpo(): string
    {
        $cuerpo = base64_decode(self::CUERPO_BASE64, true);
        self::assertIsString($cuerpo);

        return $cuerpo;
    }

    /**
     * @return array<string,mixed>
     */
    private static function opciones(string $secreto = self::SECRETO): array
    {
        return ['secreto' => $secreto, 'ahora' => self::AHORA];
    }

    private static function firma(string $secreto, string $fecha, string $cuerpo): string
    {
        return 'sha256=' . hash_hmac('sha256', $fecha . '.' . $cuerpo, $secreto);
    }

    /**
     * Las formas en que llegan las cabeceras según el framework (Review Focus 5).
     *
     * @return array<string, array{0: array<mixed>|callable}>
     */
    public static function formasDeCabeceras(): array
    {
        return [
            'getallheaders()' => [['X-Enrolamiento-Fecha' => self::FECHA, 'X-Enrolamiento-Firma' => self::FIRMA]],
            'getallheaders() en minúsculas' => [
                ['x-enrolamiento-fecha' => self::FECHA, 'x-enrolamiento-firma' => self::FIRMA],
            ],
            '$_SERVER' => [[
                'REQUEST_METHOD' => 'POST',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_HOST' => 'erp.example',
                'HTTP_X_ENROLAMIENTO_FECHA' => self::FECHA,
                'HTTP_X_ENROLAMIENTO_FIRMA' => self::FIRMA,
                'argv' => [],
                'REQUEST_TIME' => 1796040000,
            ]],
            'Laravel/Symfony $request->headers->all()' => [[
                'host' => ['erp.example'],
                'x-enrolamiento-fecha' => [self::FECHA],
                'x-enrolamiento-firma' => [self::FIRMA],
            ]],
            'PSR-7 getHeaders()' => [[
                'Host' => ['erp.example'],
                'X-Enrolamiento-Fecha' => [self::FECHA],
                'X-Enrolamiento-Firma' => [self::FIRMA, 'sha256=otra'],
            ]],
            'callable(string): ?string' => [
                static fn (string $nombre): ?string => [
                    'x-enrolamiento-fecha' => self::FECHA,
                    'x-enrolamiento-firma' => self::FIRMA,
                ][strtolower($nombre)] ?? null,
            ],
            '[$request, \'header\'] (un método como callable)' => [[
                new class (['x-enrolamiento-fecha' => self::FECHA, 'x-enrolamiento-firma' => self::FIRMA]) {
                    /** @param array<string,string> $cabeceras */
                    public function __construct(private array $cabeceras)
                    {
                    }

                    public function header(string $nombre): ?string
                    {
                        return $this->cabeceras[strtolower($nombre)] ?? null;
                    }
                },
                'header',
            ]],
            'valores con espacios alrededor' => [
                ['X-Enrolamiento-Fecha' => ' ' . self::FECHA . ' ', 'X-Enrolamiento-Firma' => "\t" . self::FIRMA],
            ],
        ];
    }

    /**
     * @param array<mixed>|callable $cabeceras
     */
    #[DataProvider('formasDeCabeceras')]
    public function testCadaFormaDeCabecerasDaElMismoEvento(array|callable $cabeceras): void
    {
        self::assertSame(self::EVENTO, Webhooks::verificar(self::cuerpo(), $cabeceras, self::opciones()));
    }

    public function testSinSecretoNiVariableLanzaErrorDeConfiguracion(): void
    {
        $this->expectException(ErrorDeConfiguracion::class);
        $this->expectExceptionMessage(self::VARIABLE);

        Webhooks::verificar(self::cuerpo(), ['X-Enrolamiento-Fecha' => self::FECHA], ['ahora' => self::AHORA]);
    }

    public function testUnaClaveMalEscritaSeNombraAntesQueElSecretoQueFalta(): void
    {
        // M6: con `secret` en vez de `secreto`, y sin la variable, el error nombra la clave, no el secreto.
        try {
            Webhooks::verificar(self::cuerpo(), self::formasDeCabeceras()['getallheaders()'][0], ['secret' => 'x']);
        } catch (ErrorDeConfiguracion $e) {
            self::assertStringContainsString('«secret»', $e->getMessage());
            self::assertStringNotContainsString(self::VARIABLE, $e->getMessage());
            return;
        }
        self::fail('No lanzó ErrorDeConfiguracion.');
    }

    public function testElSecretoSeExigePrimeroAunqueFaltenLasCabeceras(): void
    {
        $this->expectException(ErrorDeConfiguracion::class);

        Webhooks::verificar('no es json', [], []);
    }

    public function testUnSecretoVacioEnLasOpcionesNoCaeAlEntorno(): void
    {
        $_SERVER[self::VARIABLE] = self::SECRETO;

        $this->expectException(ErrorDeConfiguracion::class);

        Webhooks::verificar(self::cuerpo(), self::formasDeCabeceras()['getallheaders()'][0], self::opciones(''));
    }

    public function testUnSecretoVacioEnElEntornoLanzaErrorDeConfiguracion(): void
    {
        $_SERVER[self::VARIABLE] = '';
        $_ENV[self::VARIABLE] = self::SECRETO;

        $this->expectException(ErrorDeConfiguracion::class);

        Webhooks::verificar(self::cuerpo(), self::formasDeCabeceras()['getallheaders()'][0], ['ahora' => self::AHORA]);
    }

    public function testUnSecretoQueNoEsTextoLanzaErrorDeConfiguracion(): void
    {
        $this->expectException(ErrorDeConfiguracion::class);

        Webhooks::verificar(self::cuerpo(), [], ['secreto' => 12345, 'ahora' => self::AHORA]);
    }

    public function testElSecretoEnServerVerifica(): void
    {
        $_SERVER[self::VARIABLE] = self::SECRETO;

        $evento = Webhooks::verificar(
            self::cuerpo(),
            self::formasDeCabeceras()['getallheaders()'][0],
            ['ahora' => self::AHORA],
        );

        self::assertSame(self::EVENTO, $evento);
    }

    public function testElSecretoSoloEnEnvVerificaComoEnSymfony(): void
    {
        $_ENV[self::VARIABLE] = self::SECRETO;
        self::assertArrayNotHasKey(self::VARIABLE, $_SERVER);
        self::assertFalse(getenv(self::VARIABLE));

        $evento = Webhooks::verificar(
            self::cuerpo(),
            self::formasDeCabeceras()['getallheaders()'][0],
            ['ahora' => self::AHORA],
        );

        self::assertSame(self::EVENTO, $evento);
    }

    public function testElSecretoConPutenvVerifica(): void
    {
        putenv(self::VARIABLE . '=' . self::SECRETO);

        $evento = Webhooks::verificar(
            self::cuerpo(),
            self::formasDeCabeceras()['getallheaders()'][0],
            ['ahora' => self::AHORA],
        );

        self::assertSame(self::EVENTO, $evento);
    }

    public function testElSecretoDelEntornoSeLeeEnCadaLlamada(): void
    {
        $cabeceras = self::formasDeCabeceras()['getallheaders()'][0];
        $_SERVER[self::VARIABLE] = self::SECRETO;
        self::assertSame(self::EVENTO, Webhooks::verificar(self::cuerpo(), $cabeceras, ['ahora' => self::AHORA]));

        $_SERVER[self::VARIABLE] = 'otro-secreto';
        $this->expectException(ErrorDeFirma::class);
        Webhooks::verificar(self::cuerpo(), $cabeceras, ['ahora' => self::AHORA]);
    }

    public function testUnEventoDesconocidoSeDevuelveIgual(): void
    {
        $cuerpo = '{"evento":"cosa.nueva","id":"entrega-x","detalle":{"a":[1,2]}}';
        $cabeceras = Webhooks::firmar($cuerpo, self::SECRETO, self::FECHA);

        $evento = Webhooks::verificar($cuerpo, $cabeceras, self::opciones());

        self::assertSame(['evento' => 'cosa.nueva', 'id' => 'entrega-x', 'detalle' => ['a' => [1, 2]]], $evento);
    }

    public function testFirmarDevuelveLasDosCabecerasQueVerificarExige(): void
    {
        $cabeceras = Webhooks::firmar(self::cuerpo(), self::SECRETO, self::FECHA);

        self::assertSame(['X-Enrolamiento-Fecha' => self::FECHA, 'X-Enrolamiento-Firma' => self::FIRMA], $cabeceras);
    }

    public function testFirmarSinFechaUsaLaHoraActualEnIso(): void
    {
        $antes = (int) floor(microtime(true) * 1000);
        $cabeceras = Webhooks::firmar(self::cuerpo(), self::SECRETO);
        $despues = (int) ceil(microtime(true) * 1000);

        $fecha = $cabeceras['X-Enrolamiento-Fecha'];
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/D', $fecha);
        $instante = (new \DateTimeImmutable($fecha))->format('Uv');
        self::assertGreaterThanOrEqual($antes, (int) $instante);
        self::assertLessThanOrEqual($despues, (int) $instante);
        self::assertSame(self::EVENTO, Webhooks::verificar(self::cuerpo(), $cabeceras, ['secreto' => self::SECRETO]));
    }

    public function testFirmarSinSecretoLanzaErrorDeConfiguracion(): void
    {
        $this->expectException(ErrorDeConfiguracion::class);

        Webhooks::firmar(self::cuerpo(), '');
    }

    public function testFirmarNoLeeElSecretoDelEntorno(): void
    {
        $_SERVER[self::VARIABLE] = self::SECRETO;

        $this->expectException(ErrorDeConfiguracion::class);

        Webhooks::firmar(self::cuerpo(), '');
    }

    /**
     * @return array<string, array{0: array<string,mixed>}>
     */
    public static function opcionesInvalidas(): array
    {
        return [
            'toleranciaMs negativa' => [['toleranciaMs' => -1]],
            'toleranciaMs con decimales' => [['toleranciaMs' => 1.5]],
            'toleranciaMs infinita' => [['toleranciaMs' => INF]],
            'toleranciaMs como texto' => [['toleranciaMs' => '300000']],
            'ahora como texto' => [['ahora' => '1796040000000']],
            'ahora NAN' => [['ahora' => NAN]],
            'una clave desconocida' => [['secret' => 'x']],
        ];
    }

    /**
     * @param array<string,mixed> $opciones
     */
    #[DataProvider('opcionesInvalidas')]
    public function testUnaOpcionInvalidaLanzaErrorDeConfiguracion(array $opciones): void
    {
        $this->expectException(ErrorDeConfiguracion::class);

        Webhooks::verificar(
            self::cuerpo(),
            self::formasDeCabeceras()['getallheaders()'][0],
            $opciones + ['secreto' => self::SECRETO],
        );
    }

    public function testToleranciaCeroAceptaSoloLaFechaExacta(): void
    {
        $cabeceras = self::formasDeCabeceras()['getallheaders()'][0];
        $exacto = (int) (new \DateTimeImmutable(self::FECHA))->format('Uv');

        self::assertSame(
            self::EVENTO,
            Webhooks::verificar(self::cuerpo(), $cabeceras, ['secreto' => self::SECRETO, 'ahora' => $exacto, 'toleranciaMs' => 0]),
        );
        $this->expectException(ErrorDeFirma::class);
        Webhooks::verificar(self::cuerpo(), $cabeceras, ['secreto' => self::SECRETO, 'ahora' => $exacto + 1, 'toleranciaMs' => 0]);
    }

    public function testLaFirmaSeRevisaAntesQueLaFecha(): void
    {
        $cabeceras = ['X-Enrolamiento-Fecha' => 'ayer', 'X-Enrolamiento-Firma' => 'sha256=' . str_repeat('0', 64)];

        $this->expectException(ErrorDeFirma::class);
        $this->expectExceptionMessage('X-Enrolamiento-Firma no corresponde');

        Webhooks::verificar(self::cuerpo(), $cabeceras, self::opciones());
    }

    public function testLaFechaSeRevisaAntesQueElCuerpo(): void
    {
        $cuerpo = 'no es json';
        $fecha = '2020-01-01T00:00:00Z';
        $cabeceras = ['X-Enrolamiento-Fecha' => $fecha, 'X-Enrolamiento-Firma' => self::firma(self::SECRETO, $fecha, $cuerpo)];

        $this->expectException(ErrorDeFirma::class);
        $this->expectExceptionMessage('tolerancia');

        Webhooks::verificar($cuerpo, $cabeceras, self::opciones());
    }

    /**
     * Cuerpos firmados que no son un evento.
     *
     * @return array<string, array{0: string}>
     */
    public static function cuerposQueNoSonEventos(): array
    {
        return [
            'vacío' => [''],
            'no es JSON' => ['hola'],
            'UTF-8 inválido' => ["{\"evento\":\"prueba\",\"nota\":\"Pe\xF1alol\xE9n\"}"],
            'un arreglo' => ['[1,2,3]'],
            'un texto' => ['"evento"'],
            'null' => ['null'],
            'objeto sin evento' => ['{"id":"x"}'],
            'evento que no es texto' => ['{"evento":7}'],
            'evento null' => ['{"evento":null}'],
            'objeto vacío' => ['{}'],
            'dos BOM' => ["\xEF\xBB\xBF\xEF\xBB\xBF{\"evento\":\"prueba\"}"],
            'blanco antes del BOM' => [" \xEF\xBB\xBF{\"evento\":\"prueba\"}"],
            'un BOM cortado' => ["\xEF\xBB{\"evento\":\"prueba\"}"],
            'un surrogate escapado sin pareja' => ['{"evento":"prueba","nota":"\\ud800"}'],
            'un surrogate sin pareja en una clave repetida que pierde' => ['{"evento":"prueba","\\udc00":1,"\\udc00":2}'],
            'NaN' => ['{"evento":"prueba","n":NaN}'],
        ];
    }

    #[DataProvider('cuerposQueNoSonEventos')]
    public function testUnCuerpoFirmadoQueNoEsUnEventoLanzaErrorDeFirma(string $cuerpo): void
    {
        $cabeceras = ['X-Enrolamiento-Fecha' => self::FECHA, 'X-Enrolamiento-Firma' => self::firma(self::SECRETO, self::FECHA, $cuerpo)];

        $this->expectException(ErrorDeFirma::class);
        $this->expectExceptionMessage('El cuerpo verificado');

        Webhooks::verificar($cuerpo, $cabeceras, self::opciones());
    }

    public function testUnCuerpoConBomFirmadoConElBomSeLeeSinEl(): void
    {
        $cuerpo = "\xEF\xBB\xBF{\"evento\":\"prueba\"}";
        $cabeceras = ['X-Enrolamiento-Fecha' => self::FECHA, 'X-Enrolamiento-Firma' => self::firma(self::SECRETO, self::FECHA, $cuerpo)];

        self::assertSame(['evento' => 'prueba'], Webhooks::verificar($cuerpo, $cabeceras, self::opciones()));
    }

    public function testLaFirmaCubreElBom(): void
    {
        $sinBom = '{"evento":"prueba"}';
        $conBom = "\xEF\xBB\xBF" . $sinBom;
        $firmaSinBom = ['X-Enrolamiento-Fecha' => self::FECHA, 'X-Enrolamiento-Firma' => self::firma(self::SECRETO, self::FECHA, $sinBom)];
        $firmaConBom = ['X-Enrolamiento-Fecha' => self::FECHA, 'X-Enrolamiento-Firma' => self::firma(self::SECRETO, self::FECHA, $conBom)];

        foreach ([[$conBom, $firmaSinBom], [$sinBom, $firmaConBom]] as [$cuerpo, $cabeceras]) {
            try {
                Webhooks::verificar($cuerpo, $cabeceras, self::opciones());
                self::fail('verificar() aceptó un cuerpo firmado con otros bytes.');
            } catch (ErrorDeFirma $error) {
                self::assertStringContainsString('no corresponde', $error->getMessage());
            }
        }
    }

    /**
     * Fechas firmadas que no son legibles: fallan cerrado.
     *
     * @return array<string, array{0: string}>
     */
    public static function fechasIlegibles(): array
    {
        return [
            'sin desfase' => ['2026-11-30T09:00:00'],
            'con espacio' => ['2026-11-30 09:00:00Z'],
            'desfase de 24 horas' => ['2026-11-30T09:00:00+24:00'],
            '30 de febrero' => ['2026-02-30T09:00:00Z'],
            'segundo 60' => ['2026-11-30T23:59:60Z'],
            'mes 13' => ['2026-13-01T09:00:00Z'],
            'un número' => ['1796040000000'],
        ];
    }

    #[DataProvider('fechasIlegibles')]
    public function testUnaFechaIlegibleLanzaErrorDeFirma(string $fecha): void
    {
        $cabeceras = static fn (string $nombre): ?string => match (strtolower($nombre)) {
            'x-enrolamiento-fecha' => $fecha,
            'x-enrolamiento-firma' => self::firma(self::SECRETO, $fecha, self::cuerpo()),
            default => null,
        };

        $this->expectException(ErrorDeFirma::class);
        $this->expectExceptionMessage('no es una fecha legible');

        Webhooks::verificar(self::cuerpo(), $cabeceras, ['secreto' => self::SECRETO, 'ahora' => self::AHORA, 'toleranciaMs' => PHP_INT_MAX]);
    }

    /**
     * Cabeceras que faltan o vienen vacías.
     *
     * @return array<string, array{0: array<mixed>|callable, 1: string}>
     */
    public static function cabecerasQueFaltan(): array
    {
        return [
            'sin cabeceras' => [[], 'X-Enrolamiento-Fecha'],
            'fecha vacía' => [['X-Enrolamiento-Fecha' => '  ', 'X-Enrolamiento-Firma' => self::FIRMA], 'X-Enrolamiento-Fecha'],
            'firma en lista vacía' => [['x-enrolamiento-fecha' => [self::FECHA], 'x-enrolamiento-firma' => []], 'X-Enrolamiento-Firma'],
            'firma que no es texto' => [['X-Enrolamiento-Fecha' => self::FECHA, 'X-Enrolamiento-Firma' => 7], 'X-Enrolamiento-Firma'],
            'callable que no encuentra nada' => [static fn (string $nombre): ?string => null, 'X-Enrolamiento-Fecha'],
            '$_SERVER sin las cabeceras' => [['REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'erp.example'], 'X-Enrolamiento-Fecha'],
        ];
    }

    /**
     * @param array<mixed>|callable $cabeceras
     */
    #[DataProvider('cabecerasQueFaltan')]
    public function testUnaCabeceraQueFaltaLanzaErrorDeFirma(array|callable $cabeceras, string $nombre): void
    {
        $this->expectException(ErrorDeFirma::class);
        $this->expectExceptionMessage('Falta la cabecera ' . $nombre);

        Webhooks::verificar(self::cuerpo(), $cabeceras, self::opciones());
    }

    /**
     * Funciones de cabeceras con otra forma: su error no sale tal cual (guía 5, «también ante un argumento con otra
     * forma»), porque podría traer el secreto o el cuerpo.
     *
     * @return array<string, array{0: callable}>
     */
    public static function funcionesDeCabecerasConOtraForma(): array
    {
        return [
            'con dos parámetros' => [static fn (string $a, string $b): ?string => null],
            'que recibe un entero' => [static fn (int $a): ?string => null],
            'el nombre de una función sin parámetros' => ['time'],
            'que lanza su propia excepción' => [
                static fn (string $nombre): ?string => throw new \RuntimeException('secreto-sembrado'),
            ],
            'que devuelve un entero' => [static fn (string $nombre): int => 7],
            'que devuelve false' => [static fn (string $nombre): bool => false],
            'que devuelve un objeto' => [static fn (string $nombre): object => new \stdClass()],
        ];
    }

    #[DataProvider('funcionesDeCabecerasConOtraForma')]
    public function testUnaFuncionDeCabecerasConOtraFormaLanzaErrorDeConfiguracion(callable $cabeceras): void
    {
        try {
            Webhooks::verificar(self::cuerpo(), $cabeceras, self::opciones());
            self::fail('verificar() debió lanzar ErrorDeConfiguracion.');
        } catch (ErrorDeConfiguracion $error) {
            self::assertStringContainsString('la función de cabeceras', $error->getMessage());
            self::assertStringNotContainsString('secreto-sembrado', $error->getMessage());
            self::assertNull($error->getPrevious());
        }
    }

    public function testLaFirmaEnMayusculasNoCorresponde(): void
    {
        $cabeceras = ['X-Enrolamiento-Fecha' => self::FECHA, 'X-Enrolamiento-Firma' => strtoupper(self::FIRMA)];

        $this->expectException(ErrorDeFirma::class);

        Webhooks::verificar(self::cuerpo(), $cabeceras, self::opciones());
    }

    public function testLosMensajesNoMuestranElSecretoNiLaFirmaNiElCuerpo(): void
    {
        $cuerpo = '{"evento":"prueba","nota":"contenido-del-cuerpo-reservado"}';
        $fecha = '2020-01-01T00:00:00Z';
        $firma = self::firma(self::SECRETO_UNICO, $fecha, $cuerpo);
        $casos = [
            [$cuerpo, ['X-Enrolamiento-Fecha' => self::FECHA, 'X-Enrolamiento-Firma' => $firma]],
            [$cuerpo, ['X-Enrolamiento-Fecha' => $fecha, 'X-Enrolamiento-Firma' => $firma]],
            ['["contenido-del-cuerpo-reservado"]', Webhooks::firmar('["contenido-del-cuerpo-reservado"]', self::SECRETO_UNICO, self::FECHA)],
        ];
        foreach ($casos as [$cuerpoDelCaso, $cabeceras]) {
            try {
                Webhooks::verificar($cuerpoDelCaso, $cabeceras, ['secreto' => self::SECRETO_UNICO, 'ahora' => self::AHORA]);
                self::fail('verificar() debió rechazar la entrega.');
            } catch (ErrorDeFirma $error) {
                self::assertStringNotContainsString(self::SECRETO_UNICO, $error->getMessage());
                self::assertStringNotContainsString(substr($firma, 7), $error->getMessage());
                self::assertStringNotContainsString('contenido-del-cuerpo-reservado', $error->getMessage());
            }
        }
    }

    public function testElVolcadoDeUnaExcepcionDeVerificarNoMuestraElSecreto(): void
    {
        if (PHP_VERSION_ID < 80200) {
            self::markTestSkipped(
                'PHP 8.1 ignora #[\SensitiveParameter]: con zend.exception_ignore_args=Off la traza muestra los '
                . 'argumentos. Se acepta en 8.1, sin soporte desde 2025-12-31 (decisión 5 del diseño).',
            );
        }

        // Los datos se arman dentro de cada función: una variable capturada aparecería en el volcado de la
        // función, que va en la traza como argumento de volcar(), y la prueba no probaría nada.
        $anterior = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            $volcados = [
                self::volcar(static fn () => Webhooks::verificar(self::cuerpo(), self::serverFalso(), self::opciones(self::SECRETO_UNICO))),
                self::volcar(static fn () => Webhooks::verificar(self::cuerpo(), [], ['secreto' => self::SECRETO_UNICO, 'toleranciaMs' => -1])),
                self::volcar(static fn () => Webhooks::verificar(self::cuerpo(), [], ['secreto' => [self::SECRETO_UNICO]])),
            ];
            $_SERVER[self::VARIABLE] = self::SECRETO_UNICO;
            $volcados[] = self::volcar(static fn () => Webhooks::verificar(self::cuerpo(), self::serverFalso(), ['ahora' => self::AHORA]));
        } finally {
            ini_set('zend.exception_ignore_args', $anterior === false ? '1' : $anterior);
        }

        foreach ($volcados as $volcado) {
            self::assertStringContainsString('SensitiveParameterValue', $volcado, 'La prueba no vio los argumentos en la traza.');
            self::assertStringNotContainsString(self::SECRETO_UNICO, $volcado);
            self::assertStringNotContainsString('zq-apikey-que-no-debe-aparecer-5521', $volcado);
        }
    }

    /**
     * Un `$_SERVER` con las cabeceras de una entrega mal firmada y, como el real, otras variables del entorno.
     *
     * @return array<string,string>
     */
    private static function serverFalso(): array
    {
        return [
            'HTTP_X_ENROLAMIENTO_FECHA' => self::FECHA,
            'HTTP_X_ENROLAMIENTO_FIRMA' => 'sha256=' . str_repeat('0', 64),
            'ENROLAMIENTO_APIKEY' => 'zq-apikey-que-no-debe-aparecer-5521',
        ];
    }

    /**
     * Corre `$llamada`, que tiene que lanzar, y devuelve el `var_dump` y el `print_r` de la excepción.
     */
    private static function volcar(callable $llamada): string
    {
        try {
            $llamada();
        } catch (\Throwable $error) {
            ob_start();
            var_dump($error);
            print_r($error);
            echo $error->getTraceAsString();

            return (string) ob_get_clean();
        }
        self::fail('La llamada debió lanzar.');
    }
}
