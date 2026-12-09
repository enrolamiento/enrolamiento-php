<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;
use Enrolamiento\ErrorDeApi;
use Enrolamiento\ErrorDeAutenticacion;
use Enrolamiento\ErrorDeFramework;
use Enrolamiento\ErrorDeLimite;
use Enrolamiento\ErrorDeNegocio;
use Enrolamiento\Interno\ClasificadorDeErrores;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Tests\Falsos\TransporteFalso;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unicode mal formado en las respuestas: el orden de un 2xx (U2) y la clasificación de un error (U4) leen el cuerpo
 * reparado por `Utf8::reparar` (U1). `cuerpo` guarda los bytes tal como llegaron.
 */
final class UnicodeMalFormadoTest extends TestCase
{
    private const FFFD = "\u{FFFD}";
    private const OPERACION = 'certificaciones_v1_consultar';
    private const CREDENCIALES = ['usuario' => '11111111-1', 'apikey' => 'apikey-de-prueba'];
    private const SEMILLA = 20261209;

    private const MENSAJE_2XX_NO_JSON = 'La API respondió con éxito (status 2xx), pero con un cuerpo que no es JSON. '
        . 'La operación pudo realizarse: verifique su resultado antes de repetirla, porque repetirla podría hacerla '
        . 'dos veces (por ejemplo, timbrar folios otra vez). El SDK no la reintenta. La respuesta completa está en el '
        . 'error.';

    private const HTML_DE_INTERMEDIARIO = 'La API respondió con una página HTML y no con un error de la API; puede '
        . 'venir de un intermediario, como un firewall o un proxy.';

    // U2: un 2xx

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function exitosConBytesInvalidos(): array
    {
        return [
            'E2 82 en un texto: un U+FFFD, no dos' => ["{\"Comentario\":\"X\xE2\x82Y\"}", ['Comentario' => 'X' . self::FFFD . 'Y']],
            'F0 9F 98 en un texto: un U+FFFD, no tres' => ["\"\xF0\x9F\x98\"", self::FFFD],
            'C0 AF en un texto: dos' => ["\"\xC0\xAF\"", self::FFFD . self::FFFD],
            'en una clave' => ["{\"a\x80\":1}", ['a' . self::FFFD => 1]],
            'un BOM y bytes inválidos en el JSON' => ["\xEF\xBB\xBF{\"a\":\"\xFF\"}", ['a' => self::FFFD]],
            'un BOM dentro de un texto se conserva' => ["\"a\u{FEFF}b\"", "a\u{FEFF}b"],
            'BOM, JSON con BOM dentro' => ["\u{FEFF}[\"\u{FEFF}\"]", ["\u{FEFF}"]],
            'U+FFFD válido no cambia' => ['"' . self::FFFD . '"', self::FFFD],
        ];
    }

    #[DataProvider('exitosConBytesInvalidos')]
    public function testUn2xxConBytesInvalidosEnUnTextoEsExitoConUnU0xFFFDPorSubparte(string $cuerpo, mixed $esperado): void
    {
        $transporte = TransporteFalso::ok($cuerpo);

        self::assertSame($esperado, $this->cliente($transporte)->llamarJson('certificaciones_v1_stats'));
        self::assertCount(1, $transporte->pedidos);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function noJson(): array
    {
        return [
            '80 antes del JSON' => ["\x80{}"],
            'C2 después del JSON' => ["{}\xC2"],
            'un BOM cortado (EF BB) y JSON' => ["\xEF\xBB{}"],
            'solo un BOM cortado' => ["\xEF\xBB"],
            'blanco y después el BOM' => [" \xEF\xBB\xBF{}"],
            'blanco y un BOM, sin JSON' => [" \xEF\xBB\xBF"],
            'un BOM y un byte inválido' => ["\xEF\xBB\xBF \x80"],
            'un byte inválido solo' => ["\xFF"],
        ];
    }

    #[DataProvider('noJson')]
    public function testUn2xxConBytesInvalidosFueraDeUnTextoEsElErrorFijoConElCuerpoCrudo(string $cuerpo): void
    {
        $transporte = TransporteFalso::ok($cuerpo);

        $error = $this->capturar(fn () => $this->cliente($transporte)->llamarJson('certificaciones_v1_stats'));

        self::assertSame(ErrorDeApi::class, $error::class);
        self::assertInstanceOf(ErrorDeApi::class, $error);
        self::assertSame(200, $error->status);
        self::assertSame(self::MENSAJE_2XX_NO_JSON, $error->mensaje);
        self::assertSame($cuerpo, $error->cuerpo);
        self::assertCount(1, $transporte->pedidos);
    }

    public function testElCharsetDelContentTypeSeIgnoraEnUn2xx(): void
    {
        $transporte = new TransporteFalso(new RespuestaCruda(
            200,
            ['Content-Type' => 'application/json; charset=iso-8859-1'],
            "{\"comuna\":\"Pe\xF1alol\xE9n\"}",
        ));

        self::assertSame(
            ['comuna' => 'Pe' . self::FFFD . 'alol' . self::FFFD . 'n'],
            $this->cliente($transporte)->llamarJson('certificaciones_v1_stats'),
        );
    }

    // U4: un error

    /**
     * @return array<string, array{int, array<string,string>, string, class-string<ErrorDeApi>, ?string, ?string, string}>
     */
    public static function erroresConBytesInvalidos(): array
    {
        $x = 'X' . self::FFFD . 'Y';

        return [
            'texto sin código' => [400, [], "X\xE2\x82Y", ErrorDeNegocio::class, null, null, $x],
            'texto sin código, 80' => [500, [], "X\x80Y", ErrorDeNegocio::class, null, null, $x],
            'CODIGO:' => [400, [], "CERT_EN_PROCESO:X\xE2\x82Y", ErrorDeNegocio::class, 'CERT_EN_PROCESO', null, $x],
            'CODIGO:SUBCODIGO:' => [
                500, [], "CERT_ERROR:CERT_REVOCADO:X\xC0\xAFY", ErrorDeNegocio::class, 'CERT_ERROR', 'CERT_REVOCADO',
                'X' . self::FFFD . self::FFFD . 'Y',
            ],
            'código en cabecera' => [
                500, ['X-Codigo-Error' => 'UKN'], "UKN:X\xF4\x90\x80\x80Y", ErrorDeNegocio::class, 'UKN', null,
                'X' . str_repeat(self::FFFD, 4) . 'Y',
            ],
            'código en cabecera, cuerpo sin él' => [
                500, ['X-Codigo-Error' => 'UKN'], "X\xED\xA0\x80Y", ErrorDeNegocio::class, 'UKN', null,
                'X' . str_repeat(self::FFFD, 3) . 'Y',
            ],
            'Message del framework: un U+FFFD, no dos' => [
                500, [], "{\"Message\":\"X\xE2\x82Y\"}", ErrorDeFramework::class, null, null, $x,
            ],
            'Message del framework, en una clave' => [
                404, [], "{\"a\xFF\":1,\"Message\":\"X\x80Y\"}", ErrorDeFramework::class, null, null, $x,
            ],
            '409 recortado' => [409, [], " X\xE2\x82Y ", ErrorDeLimite::class, null, null, $x],
            '401' => [401, [], "X\x80Y", ErrorDeAutenticacion::class, null, null, $x],
            '401 con Message' => [401, [], "{\"Message\":\"X\x80Y\"}", ErrorDeAutenticacion::class, null, null, $x],
            'charset latin1' => [
                400, ['Content-Type' => 'text/plain; charset=iso-8859-1'], "Pe\xF1alol\xE9n", ErrorDeNegocio::class,
                null, null, 'Pe' . self::FFFD . 'alol' . self::FFFD . 'n',
            ],
            'A0 <head> no es HTML' => [403, [], "\xA0<head>", ErrorDeNegocio::class, null, null, self::FFFD . '<head>'],
            'C2 A0 <head> sí es HTML' => [403, [], "\xC2\xA0<head>", ErrorDeNegocio::class, null, null, self::HTML_DE_INTERMEDIARIO],
            'A0 <html> es HTML en cualquier parte' => [403, [], "\xA0<html>", ErrorDeNegocio::class, null, null, self::HTML_DE_INTERMEDIARIO],
            'un BOM cortado antes de <head> no es blanco' => [403, [], "\xEF\xBB<head>", ErrorDeNegocio::class, null, null, self::FFFD . '<head>'],
            'solo bytes inválidos' => [500, [], "\x80\x80", ErrorDeNegocio::class, null, null, self::FFFD . self::FFFD],
        ];
    }

    /**
     * @param array<string,string> $cabeceras
     * @param class-string<ErrorDeApi> $clase
     */
    #[DataProvider('erroresConBytesInvalidos')]
    public function testLaClasificacionLeeElTextoReparadoYGuardaElCuerpoCrudo(
        int $status,
        array $cabeceras,
        string $cuerpo,
        string $clase,
        ?string $codigo,
        ?string $subcodigo,
        string $mensaje,
    ): void {
        $directo = ClasificadorDeErrores::clasificar(self::OPERACION, $status, $cabeceras, $cuerpo);
        $transporte = new TransporteFalso(new RespuestaCruda($status, $cabeceras, $cuerpo));
        $porElCliente = $this->capturar(
            fn () => $this->cliente($transporte, ['maxReintentos' => 0])->llamarJson('certificaciones_v1_stats'),
        );

        foreach (['directo' => $directo, 'por el cliente' => $porElCliente] as $via => $error) {
            self::assertSame($clase, $error::class, $via);
            self::assertInstanceOf(ErrorDeApi::class, $error);
            self::assertSame($codigo, $error->codigo, $via);
            self::assertSame($subcodigo, $error->subcodigo, $via);
            self::assertSame(bin2hex($mensaje), bin2hex($error->mensaje), $via);
            self::assertSame($cuerpo, $error->cuerpo, $via);
            self::assertSame(1, preg_match('//u', $error->getMessage()), $via);
        }
    }

    public function testUnCodigoEnCabeceraConBytesInvalidosSeRepara(): void
    {
        // `codigo` nunca trae bytes inválidos: la cabecera se repara como el cuerpo, y el cuerpo que empieza con el
        // mismo código (con los mismos bytes) da su mensaje. Las cabeceras del error quedan como llegaron.
        $error = ClasificadorDeErrores::clasificar(self::OPERACION, 500, ['X-Codigo-Error' => "UKN\xFF"], "UKN\xFF:x\x80");

        self::assertSame('UKN' . self::FFFD, $error->codigo);
        self::assertSame('x' . self::FFFD, $error->mensaje);
        self::assertSame(['x-codigo-error' => "UKN\xFF"], $error->cabeceras);
        self::assertSame("UKN\xFF:x\x80", $error->cuerpo);
        self::assertStringEndsWith('#error-UKN%EF%BF%BD', $error->urlDeAyuda);
        self::assertSame(1, preg_match('//u', $error->getMessage()));
    }

    // Propiedades

    public function testLaClasificacionDeBytesAlAzarNuncaLanzaNiDejaUnMensajeVacioOInvalido(): void
    {
        $azar = new AzarSembrado(self::SEMILLA);
        $estados = [400, 401, 403, 404, 409, 429, 500, 502, 503, 504];
        $prefijos = ['', 'UKN:', 'CERT_ERROR:CERT_REVOCADO:', '{"Message":"', '<html>', "\xEF\xBB\xBF", ' '];
        for ($i = 0; $i < 20000; $i++) {
            $cuerpo = $azar->elegir($prefijos) . $azar->bytes($azar->entre(0, 12));
            $cabeceras = $azar->entre(0, 3) === 0 ? ['X-Codigo-Error' => $azar->bytes($azar->entre(0, 4))] : [];
            $status = $azar->elegir($estados);
            $caso = sprintf('caso %d: %d %s %s', $i, $status, bin2hex(implode('', $cabeceras)), bin2hex($cuerpo));

            try {
                $error = ClasificadorDeErrores::clasificar(self::OPERACION, $status, $cabeceras, $cuerpo);
            } catch (\Throwable $e) {
                self::fail($caso . ': lanzó ' . $e::class . ': ' . $e->getMessage());
            }

            self::assertNotSame('', ClasificadorDeErrores::recortar($error->mensaje), $caso);
            self::assertSame(1, preg_match('//u', $error->mensaje), $caso);
            self::assertSame(1, preg_match('//u', $error->getMessage()), $caso);
            self::assertSame(1, preg_match('//u', (string) $error->codigo), $caso);
            self::assertSame(1, preg_match('//u', (string) $error->subcodigo), $caso);
            self::assertSame($cuerpo, $error->cuerpo, $caso);
        }
    }

    public function testUn2xxDeBytesAlAzarEsExitoConTextoValidoOElErrorFijo(): void
    {
        $azar = new AzarSembrado(self::SEMILLA + 1);
        $prefijos = ['', '"', '{"a":"', '["', "\xEF\xBB\xBF\"", "\xEF\xBB\xBF", ' '];
        $sufijos = ['', '"', '"}', '"]'];
        $cuerpos = [];
        for ($i = 0; $i < 5000; $i++) {
            $cuerpos[] = $azar->elegir($prefijos) . $azar->bytes($azar->entre(0, 8)) . $azar->elegir($sufijos);
        }
        $respuestas = array_map(
            static fn (string $cuerpo): RespuestaCruda => new RespuestaCruda(200, [], $cuerpo),
            $cuerpos,
        );
        $transporte = new TransporteFalso(...$respuestas);
        $cliente = $this->cliente($transporte);

        $exitos = 0;
        foreach ($cuerpos as $i => $cuerpo) {
            $caso = sprintf('caso %d: %s', $i, bin2hex($cuerpo));
            try {
                $datos = $cliente->llamarJson('certificaciones_v1_stats');
            } catch (ErrorDeApi $e) {
                self::assertSame(ErrorDeApi::class, $e::class, $caso);
                self::assertSame(self::MENSAJE_2XX_NO_JSON, $e->mensaje, $caso);
                self::assertSame($cuerpo, $e->cuerpo, $caso);
                continue;
            } catch (\Throwable $e) {
                self::fail($caso . ': lanzó ' . $e::class . ': ' . $e->getMessage());
            }
            $exitos++;
            self::assertTrue(self::todoTextoEsUtf8Valido($datos), $caso);
        }

        self::assertCount(5000, $transporte->pedidos);
        self::assertGreaterThan(500, $exitos);
    }

    private static function todoTextoEsUtf8Valido(mixed $valor): bool
    {
        if (is_string($valor)) {
            return preg_match('//u', $valor) === 1;
        }
        if (is_array($valor)) {
            foreach ($valor as $clave => $elemento) {
                if (!self::todoTextoEsUtf8Valido($clave) || !self::todoTextoEsUtf8Valido($elemento)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param array<string,mixed> $opciones
     */
    private function cliente(TransporteFalso $transporte, array $opciones = []): ClienteEnrolamiento
    {
        return ClienteEnrolamiento::paraPruebas(
            self::CREDENCIALES + $opciones,
            $transporte,
            static function (int $ms): void {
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
}
