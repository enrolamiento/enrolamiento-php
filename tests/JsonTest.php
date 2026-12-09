<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;
use Enrolamiento\ErrorDeApi;
use Enrolamiento\ErrorDeAutenticacion;
use Enrolamiento\ErrorDeFramework;
use Enrolamiento\ErrorDeNegocio;
use Enrolamiento\Interno\ClasificadorDeErrores;
use Enrolamiento\Interno\Json;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Tests\Falsos\TransporteFalso;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `Json`: la regla U3 (un escape `\uD800`–`\uDFFF` sin pareja, en un texto o una clave, es un U+FFFD) y la U5 (`NaN`
 * e `Infinity` no son JSON; con una clave repetida gana la última) de la guía de los SDK, en `Json` y por el camino
 * del SDK: un 2xx (`llamarJson`) y el `Message` de un error.
 */
final class JsonTest extends TestCase
{
    private const FFFD = "\u{FFFD}";
    private const OPERACION = 'certificaciones_v1_consultar';
    private const SEMILLA = 20261210;

    private const MENSAJE_2XX_NO_JSON = 'La API respondió con éxito (status 2xx), pero con un cuerpo que no es JSON. '
        . 'La operación pudo realizarse: verifique su resultado antes de repetirla, porque repetirla podría hacerla '
        . 'dos veces (por ejemplo, timbrar folios otra vez). El SDK no la reintenta. La respuesta completa está en el '
        . 'error.';

    private const MENSAJE_HTML = 'El mensaje del error viene en HTML y no se muestra aquí; la respuesta completa está '
        . 'en el error.';

    // U3, en Json::decodificar

    /**
     * El JSON (en comillas simples de PHP: cada `\` es una barra del JSON) y el valor que da.
     *
     * @return array<string, array{string, mixed}>
     */
    public static function surrogates(): array
    {
        $f = self::FFFD;

        return [
            'alto suelto' => ['"a\ud800b"', "a{$f}b"],
            'bajo suelto' => ['"a\udc00b"', "a{$f}b"],
            'invertidos: dos sueltos' => ['"\udc00\ud800"', $f . $f],
            'alto al final' => ['"a\ud800"', "a{$f}"],
            'alto y una A' => ['"\ud800A"', "{$f}A"],
            'alto y un escape que no es surrogate' => ['"\ud800\u0041"', "{$f}A"],
            'alto y el texto literal \udc00' => ['"\ud800\\\\udc00"', $f . '\udc00'],
            'par válido' => ['"\ud83d\ude00"', '😀'],
            'el primer y el último par' => ['"\ud800\udc00\udbff\udfff"', "\u{10000}\u{10FFFF}"],
            'alto suelto en mayúsculas' => ['"\uD800"', $f],
            'par válido en mayúsculas' => ['"\uD83D\uDE00"', '😀'],
            'par válido con mayúsculas y minúsculas' => ['"\uD83d\uDe00"', '😀'],
            'bordes: DBFF, DC00, DFFF y D7FF, E000' => ['"\udbff|\udc00|\udfff|\ud7ff|\ue000"', "{$f}|{$f}|{$f}|\u{D7FF}|\u{E000}"],
            'dos altos y un bajo: uno suelto y un par' => ['"\ud800\ud800\udc00"', "{$f}\u{10000}"],
            'un par y un bajo' => ['"\ud800\udc00\udc00"', "\u{10000}{$f}"],
            'dos altos' => ['"\udbff\udbff"', $f . $f],
            'dos bajos' => ['"\udfff\udfff"', $f . $f],
            'barra escapada: el texto literal \ud800' => ['"\\\\ud800"', '\ud800'],
            'barra escapada y un alto suelto' => ['"\\\\\ud800"', '\\' . $f],
            'dos barras escapadas: literal' => ['"\\\\\\\\ud800"', '\\\\ud800'],
            'comilla escapada y un alto suelto' => ['"\"\ud800"', '"' . $f],
            'tras otros escapes' => ['"\n\t\/\b\f\r\ud800"', "\n\t/\x08\f\r{$f}"],
            'UTF-8 alrededor' => ['"ñ\ud800€\udc00😀"', "ñ{$f}€{$f}😀"],
            'en una clave' => ['{"a\ud800":1}', ["a{$f}" => 1]],
            'en una clave y en su valor' => ['{"\udc00":"\ud800"}', [$f => $f]],
            'anidado' => [
                '[{"a":["x\udc00",{"b\ud800":"\ud800","c":[[["\udfff"]]]}]},"\ud800",1,null]',
                [['a' => ["x{$f}", ["b{$f}" => $f, 'c' => [[[$f]]]]]], $f, 1, null],
            ],
            'en un campo que no se lee' => ['{"Rut":"11111111-1","Nuevo":{"Nota":"x\ud800"}}', ['Rut' => '11111111-1', 'Nuevo' => ['Nota' => "x{$f}"]]],
            'claves que quedan iguales: gana la última, en el lugar de la primera' => [
                '{"x":0,"\ud800":1,"y":3,"\udfff":2}',
                ['x' => 0, $f => 2, 'y' => 3],
            ],
            'una clave que queda igual a un U+FFFD que ya venía' => ['{"\ufffd":1,"\ud800":2}', [$f => 2]],
            'escapes que no son surrogates no cambian' => ['"\u00e9\u0041\ud7ff\ufffd"', "éA\u{D7FF}{$f}"],
            'el texto JSON solo: escalar' => ['"\ud800"', $f],
            'blanco alrededor' => [" \n\"\\ud800\"\t ", $f],
        ];
    }

    #[DataProvider('surrogates')]
    public function testCadaSurrogateSueltoEsUnU0xFFFD(string $json, mixed $esperado): void
    {
        self::assertSame($esperado, Json::decodificar($json));
    }

    /**
     * Un escape cortado, con algo que no es hexadecimal o fuera de un texto se deja: `json_decode` lo rechaza.
     *
     * @return array<string, array{string}>
     */
    public static function noJson(): array
    {
        return [
            'escape cortado: \ud8' => ['"\ud8"'],
            'escape cortado al final del texto' => ['"\ud80'],
            'alto y un bajo cortado' => ['"\ud800\udc0"'],
            'alto y \u solo' => ['"\ud800\u"'],
            'alto y una barra al final' => ['"\ud800\\'],
            'no hexadecimal' => ['"\ud80g"'],
            'alto y un bajo no hexadecimal' => ['"\ud800\udcxz"'],
            'un surrogate fuera de un texto' => ['[\ud800]'],
            'un texto sin cerrar' => ['"\ud800'],
            'un texto sin cerrar tras una barra escapada' => ['"\\\\'],
            'otro error después del surrogate' => ['["\ud800",]'],
            'otro error antes del surrogate' => ['[,"\ud800"]'],
            'NaN' => ['NaN'],
            'Infinity' => ['Infinity'],
            '-Infinity' => ['-Infinity'],
            'NaN dentro de un valor' => ['{"a":[1,NaN]}'],
            'Infinity con un surrogate' => ['["\ud800",Infinity]'],
            'vacío' => [''],
        ];
    }

    #[DataProvider('noJson')]
    public function testLoQueNoEsJsonSigueSinSerlo(string $json): void
    {
        $this->expectException(\JsonException::class);

        Json::decodificar($json);
    }

    public function testUnaClaveRepetidaGanaLaUltimaEntera(): void
    {
        // U5, con el arreglo asociativo que usa el SDK, y también con objetos de PHP.
        $json = '{"a":{"b":1},"z":0,"a":{"c":2}}';

        self::assertSame(['a' => ['c' => 2], 'z' => 0], Json::decodificar($json));
        $objeto = json_decode(Json::sinSurrogatesSueltos($json), false, 512, JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $objeto);
        self::assertEquals((object) ['a' => (object) ['c' => 2], 'z' => 0], $objeto);
        $objeto = json_decode(Json::sinSurrogatesSueltos('{"\ud800":1,"\udc00":2}'), false, 512, JSON_THROW_ON_ERROR);
        self::assertEquals((object) [self::FFFD => 2], $objeto);
    }

    // El texto que da Json::sinSurrogatesSueltos

    /**
     * @return array<string, array{string, string}>
     */
    public static function textos(): array
    {
        return [
            'alto suelto' => ['"\ud800"', '"\ufffd"'],
            'par' => ['"\ud83d\ude00"', '"\ud83d\ude00"'],
            'bajo y alto' => ['["\udc00","\uD800"]', '["\ufffd","\ufffd"]'],
            'en una clave' => ['{"\udfff":"\ud800"}', '{"\ufffd":"\ufffd"}'],
            'barra escapada' => ['"\\\\ud800"', '"\\\\ud800"'],
            'cortado' => ['"\ud8"', '"\ud8"'],
            'fuera de un texto' => ['\ud800', '\ud800'],
            'tras un texto' => ['"a" \ud800', '"a" \ud800'],
            'sin cerrar' => ['"\ud800', '"\ufffd'],
            'alto y otro alto' => ['"\ud800\ud800"', '"\ufffd\ufffd"'],
            'sin escapes' => ['{"a":"b"}', '{"a":"b"}'],
            'un \u que no es surrogate' => ['"\u0041\ud7ff\ue000"', '"\u0041\ud7ff\ue000"'],
            '\ud sin dígito después' => ['"\ud"', '"\ud"'],
            'vacío' => ['', ''],
        ];
    }

    #[DataProvider('textos')]
    public function testElTextoSoloCambiaEnLosSurrogatesSueltos(string $json, string $esperado): void
    {
        self::assertSame($esperado, Json::sinSurrogatesSueltos($json));
    }

    public function testElEscanerNoUsaRegexNiMbstringNiIconv(): void
    {
        $fuente = file_get_contents(__DIR__ . '/../src/Interno/Json.php');
        self::assertIsString($fuente);

        $llamadas = [];
        foreach (\PhpToken::tokenize($fuente) as $token) {
            if ($token->is(T_STRING) && preg_match('/^(?:preg_|mb_|iconv|ctype_|utf8_(?:en|de)code$)/i', $token->text) === 1) {
                $llamadas[] = $token->text;
            }
        }
        self::assertSame([], $llamadas);
    }

    // Propiedades

    /**
     * Textos JSON válidos, con escapes de surrogates al azar en sus textos y sus claves. El generador sabe qué
     * unidades UTF-16 puso en cada texto, así que el esperado sale de ellas (un modelo independiente del escáner):
     * cada surrogate sin pareja es un U+FFFD. Siempre se leen, y como el modelo.
     */
    public function testUnJsonConSurrogatesAlAzarSiempreSeLeeComoElModelo(): void
    {
        $azar = new AzarSembrado(self::SEMILLA);
        for ($i = 0; $i < 5000; $i++) {
            [$json, $esperado] = self::valorAlAzar($azar, 0);
            $caso = sprintf('caso %d: %s', $i, $json);

            $obtenido = Json::decodificar($json);

            self::assertSame($esperado, $obtenido, $caso);
            self::assertTrue(self::todoTextoEsUtf8Valido($obtenido), $caso);
            // Idempotente.
            $reparado = Json::sinSurrogatesSueltos($json);
            self::assertSame($reparado, Json::sinSurrogatesSueltos($reparado), $caso);
            // El texto reparado lo lee `json_decode` solo, y da lo mismo: no queda nada que U3 tenga que cambiar.
            self::assertSame($esperado, json_decode($reparado, true, 512, JSON_THROW_ON_ERROR), $caso);
        }
    }

    /**
     * Textos al azar, JSON o no, de trozos que importan al escáner (comillas, barras, escapes enteros y cortados).
     * Cuatro propiedades: la salida de `json_decode` trae siempre UTF-8 válido; si `json_decode` lee el texto
     * original, el escáner no lo cambia (la identidad, sin surrogates sueltos); U3 solo quita el error de un
     * surrogate suelto (`JSON_ERROR_UTF16`), nunca otro, y nunca agrega uno; el escáner es idempotente.
     */
    public function testConTextosAlAzarU3SoloQuitaElErrorDeUnSurrogateSuelto(): void
    {
        $azar = new AzarSembrado(self::SEMILLA + 1);
        $trozos = [
            '"', '"', '"', '\\', '\\\\', '\"', '\ud800', '\uDBFF', '\udc00', '\uDFFF', '\ud83d', '\ude00', '\u0041',
            '\ud7ff', '\ue000', '\ufffd', '\ud8', '\u', '\ud', '\ud80g', 'a', 'ñ', '😀', "\u{FFFD}", '{', '}', '[', ']',
            ':', ',', ' ', '1', 'null', 'NaN', '\n', 'u', 'd800',
        ];
        $prefijos = ['', '"', '["', '{"', '{"a":"', '"\\\\'];
        $sufijos = ['', '"', '"]', '":1}', '"}'];
        $leidos = 0;
        $porU3 = 0;
        for ($i = 0; $i < 30000; $i++) {
            $json = $azar->elegir($prefijos);
            for ($n = $azar->entre(0, 10); $n > 0; $n--) {
                $json .= $azar->elegir($trozos);
            }
            $json .= $azar->elegir($sufijos);
            $caso = sprintf('caso %d: %s', $i, $json);

            $reparado = Json::sinSurrogatesSueltos($json);
            self::assertSame($reparado, Json::sinSurrogatesSueltos($reparado), $caso . ' (idempotencia)');
            self::assertSame(strlen($json), strlen($reparado), $caso . ' (cada cambio es un escape del mismo largo)');

            $original = json_decode($json, true);
            $errorOriginal = json_last_error();
            try {
                $obtenido = Json::decodificar($json);
            } catch (\JsonException) {
                // Lo que no es JSON por otra razón que un surrogate suelto sigue sin serlo.
                self::assertNotSame(JSON_ERROR_NONE, $errorOriginal, $caso . ' (U3 volvió error un JSON)');
                continue;
            }
            $leidos++;
            self::assertTrue(self::todoTextoEsUtf8Valido($obtenido), $caso);
            if ($errorOriginal === JSON_ERROR_NONE) {
                // La identidad: sin surrogates sueltos, ni el texto ni el valor cambian.
                self::assertSame($json, $reparado, $caso);
                self::assertSame($original, $obtenido, $caso);
                continue;
            }
            // Si U3 lo vuelve JSON, el único error del original era un surrogate suelto.
            self::assertSame(JSON_ERROR_UTF16, $errorOriginal, $caso);
            $porU3++;
        }

        // Que el generador produzca de los tres: JSON, JSON gracias a U3 y no JSON.
        self::assertGreaterThan(1000, $leidos);
        self::assertGreaterThan(300, $porU3);
    }

    public function testSinUnEscapeQuePuedaSerSurrogateElTextoNoCambia(): void
    {
        $azar = new AzarSembrado(self::SEMILLA + 2);
        for ($i = 0; $i < 5000; $i++) {
            $texto = $azar->bytes($azar->entre(0, 24));
            if (preg_match('/\\\\u[dD][89a-fA-F]/', $texto) === 1) {
                continue;
            }
            self::assertSame($texto, Json::sinSurrogatesSueltos($texto), bin2hex($texto));
        }
    }

    // Por el camino del SDK: un 2xx

    public function testUn2xxConUnSurrogateSueltoEsExitoConUnU0xFFFD(): void
    {
        // Antes de 0.2.0 era el error fijo «2xx no JSON».
        $transporte = new TransporteFalso(
            new RespuestaCruda(200, [], '{"Caf":"\udfff"}'),
            new RespuestaCruda(200, [], "\xEF\xBB\xBF\"\\ud800\""),
            new RespuestaCruda(200, [], "{\"a\\ud800\":\"\xE2\x82\"}"),
        );
        $cliente = $this->cliente($transporte);

        self::assertSame(['Caf' => self::FFFD], $cliente->caf->descargar([
            'rut' => '11111111-1', 'tipoDocumento' => 33, 'Data' => 'cGZ4', 'Contrasenna' => 'clave', 'cantidad' => 10, 'ambiente' => 0,
        ]));
        self::assertSame(self::FFFD, $cliente->llamarJson(self::OPERACION, ['rut' => '11111111-1']));
        // U1 y U3 juntos: un byte inválido y un surrogate suelto, cada uno un U+FFFD.
        self::assertSame(['a' . self::FFFD => self::FFFD], $cliente->llamarJson(self::OPERACION, ['rut' => '11111111-1']));
        self::assertCount(3, $transporte->pedidos);
    }

    public function testUn2xxConUnEscapeCortadoSigueSiendoElErrorFijo(): void
    {
        $cuerpo = '{"a":"\ud8"}';
        $transporte = new TransporteFalso(new RespuestaCruda(200, [], $cuerpo));

        $error = $this->capturar(fn () => $this->cliente($transporte)->llamarJson(self::OPERACION, ['rut' => '11111111-1']));

        self::assertSame(ErrorDeApi::class, $error::class);
        self::assertInstanceOf(ErrorDeApi::class, $error);
        self::assertSame(self::MENSAJE_2XX_NO_JSON, $error->mensaje);
        self::assertSame($cuerpo, $error->cuerpo);
    }

    // Por el camino del SDK: el `Message` de un error

    /**
     * @return array<string, array{int, string, class-string<ErrorDeApi>, string}>
     */
    public static function errores(): array
    {
        $f = self::FFFD;

        return [
            'Message con un alto suelto' => [500, '{"Message":"x\ud800"}', ErrorDeFramework::class, "x{$f}"],
            'Message con un par: su carácter' => [500, '{"Message":"\ud83d\ude00"}', ErrorDeFramework::class, '😀'],
            'Message con la barra escapada' => [500, '{"Message":"\\\\ud800"}', ErrorDeFramework::class, '\ud800'],
            'Message de solo un surrogate suelto: no es un mensaje vacío' => [500, '{"Message":"\udc00"}', ErrorDeFramework::class, $f],
            'un surrogate suelto en un campo que no se lee: sigue siendo del framework' => [
                500, '{"Message":"Ocurrió un error.","Detalle":{"x\ud800":"\udc00"}}', ErrorDeFramework::class, 'Ocurrió un error.',
            ],
            'en la clave Message' => [500, '{"Mess\ud800age":"x","Message":"y"}', ErrorDeFramework::class, 'y'],
            '401 con Message con un surrogate suelto' => [401, '{"Message":"Sin acceso \ud800"}', ErrorDeAutenticacion::class, "Sin acceso {$f}"],
            'Message HTML con un surrogate suelto: sigue siendo HTML' => [500, '{"Message":"<html>\ud800"}', ErrorDeFramework::class, self::MENSAJE_HTML],
            'Message con un escape cortado: texto plano, como antes' => [500, '{"Message":"x\ud8"}', ErrorDeNegocio::class, '{"Message":"x\ud8"}'],
            'claves que quedan iguales junto al Message' => [500, '{"\ud800":"a","Message":"b","\udc00":"c"}', ErrorDeFramework::class, 'b'],
        ];
    }

    /**
     * @param class-string<ErrorDeApi> $clase
     */
    #[DataProvider('errores')]
    public function testElMessageSeLeeConU3SinCambiarLaFamilia(int $status, string $cuerpo, string $clase, string $mensaje): void
    {
        $error = ClasificadorDeErrores::clasificar(self::OPERACION, $status, [], $cuerpo);

        self::assertSame($clase, $error::class);
        self::assertSame($mensaje, $error->mensaje);
        self::assertSame($cuerpo, $error->cuerpo);
    }

    /**
     * Un valor JSON al azar y el valor que debe dar, hasta profundidad 3.
     *
     * @return array{string, mixed}
     */
    private static function valorAlAzar(AzarSembrado $azar, int $profundidad): array
    {
        $tipo = $azar->entre(0, $profundidad >= 3 ? 1 : 3);
        if ($tipo === 0) {
            return self::textoAlAzar($azar);
        }
        if ($tipo === 1) {
            return $azar->elegir([['1', 1], ['null', null], ['true', true], ['-2.5', -2.5]]);
        }
        $n = $azar->entre(0, 4);
        if ($tipo === 2) {
            $partes = [];
            $valor = [];
            for ($k = 0; $k < $n; $k++) {
                [$json, $esperado] = self::valorAlAzar($azar, $profundidad + 1);
                $partes[] = $json;
                $valor[] = $esperado;
            }

            return ['[' . implode(',', $partes) . ']', $valor];
        }
        $partes = [];
        $valor = [];
        for ($k = 0; $k < $n; $k++) {
            [$clave, $claveEsperada] = self::textoAlAzar($azar);
            [$json, $esperado] = self::valorAlAzar($azar, $profundidad + 1);
            $partes[] = $clave . ':' . $json;
            // Como `json_decode` asociativo: una clave repetida (también tras U3) reemplaza el valor en su lugar; una
            // clave numérica es un entero.
            $valor[$claveEsperada] = $esperado;
        }

        return ['{' . implode(',', $partes) . '}', $valor];
    }

    /**
     * Un texto JSON al azar y su valor. Cada trozo es una unidad UTF-16 escrita como escape (en mayúsculas o
     * minúsculas), un carácter literal o un escape de barra; el valor sale de las unidades, con un U+FFFD por cada
     * surrogate sin pareja.
     *
     * @return array{string, string}
     */
    private static function textoAlAzar(AzarSembrado $azar): array
    {
        $json = '"';
        /** @var list<int|string> $unidades Una unidad UTF-16 (entero) o un texto literal que no es surrogate. */
        $unidades = [];
        for ($n = $azar->entre(0, 6); $n > 0; $n--) {
            switch ($azar->entre(0, 5)) {
                case 0:
                case 1:
                    // Un surrogate, alto o bajo, bordes incluidos.
                    $unidad = $azar->elegir([0xD800, 0xD83D, 0xDBFF, 0xDC00, 0xDE00, 0xDFFF, $azar->entre(0xD800, 0xDFFF)]);
                    $hex = sprintf('%04x', $unidad);
                    $json .= '\u' . ($azar->entre(0, 1) === 0 ? $hex : strtoupper($hex));
                    $unidades[] = $unidad;
                    break;
                case 2:
                    $unidad = $azar->elegir([0x41, 0xE9, 0xD7FF, 0xE000, 0xFFFD]);
                    $json .= sprintf('\u%04X', $unidad);
                    $unidades[] = self::utf8($unidad);
                    break;
                case 3:
                    [$escape, $literal] = $azar->elegir([['\\\\', '\\'], ['\"', '"'], ['\n', "\n"], ['\/', '/']]);
                    $json .= $escape;
                    $unidades[] = $literal;
                    break;
                case 4:
                    // Texto que parece un escape pero es literal: tras una barra escapada.
                    $json .= '\\\\ud800';
                    $unidades[] = '\ud800';
                    break;
                default:
                    $literal = $azar->elegir(['a', 'ñ', '€', '😀', "\u{FFFD}", 'd800', 'u']);
                    $json .= $literal;
                    $unidades[] = $literal;
            }
        }

        $valor = '';
        $total = count($unidades);
        for ($k = 0; $k < $total; $k++) {
            $unidad = $unidades[$k];
            if (is_string($unidad)) {
                $valor .= $unidad;
                continue;
            }
            $siguiente = $unidades[$k + 1] ?? null;
            if ($unidad < 0xDC00 && is_int($siguiente) && $siguiente >= 0xDC00) {
                $valor .= self::utf8(0x10000 + (($unidad - 0xD800) << 10) + ($siguiente - 0xDC00));
                $k++;
                continue;
            }
            $valor .= self::FFFD;
        }

        return [$json . '"', $valor];
    }

    /** UTF-8 de un code point que no es surrogate, sin mbstring. */
    private static function utf8(int $codePoint): string
    {
        if ($codePoint < 0x80) {
            return chr($codePoint);
        }
        if ($codePoint < 0x800) {
            return chr(0xC0 | ($codePoint >> 6)) . chr(0x80 | ($codePoint & 0x3F));
        }
        if ($codePoint < 0x10000) {
            return chr(0xE0 | ($codePoint >> 12)) . chr(0x80 | (($codePoint >> 6) & 0x3F)) . chr(0x80 | ($codePoint & 0x3F));
        }

        return chr(0xF0 | ($codePoint >> 18)) . chr(0x80 | (($codePoint >> 12) & 0x3F))
            . chr(0x80 | (($codePoint >> 6) & 0x3F)) . chr(0x80 | ($codePoint & 0x3F));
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

    private function cliente(TransporteFalso $transporte): ClienteEnrolamiento
    {
        return ClienteEnrolamiento::paraPruebas(
            ['usuario' => '11111111-1', 'apikey' => 'apikey-de-prueba', 'maxReintentos' => 0],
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
