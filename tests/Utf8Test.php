<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\Interno\Utf8;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `Utf8::reparar`: cada subparte maximal inválida es un U+FFFD (Unicode, capítulo 3, tablas 3-7 y 3-8), la regla U1
 * del plan «Unicode mal formado».
 */
final class Utf8Test extends TestCase
{
    private const FFFD = "\u{FFFD}";

    /** La semilla del generador de las pruebas de propiedades: fija, para que una falla se repita. */
    private const SEMILLA = 20261209;

    private const CASOS_DE_PROPIEDADES = 20000;

    public function testLaTabla3Guion8DeUnicode(): void
    {
        $entrada = hex2bin('61F18080E180C262806380BF64');

        $esperado = 'a' . str_repeat(self::FFFD, 3) . 'b' . self::FFFD . 'c' . self::FFFD . self::FFFD . 'd';

        self::assertSame($esperado, Utf8::reparar($entrada));
    }

    /**
     * Las filas «Subparte maximal» y «UTF-8 válido sin cambios» del análisis, y los bordes de la tabla 3-7: el primer
     * y el último valor de cada rango, y el vecino de fuera.
     *
     * @return array<string, array{string, string}> La entrada en hexadecimal y el esperado, con `~` por cada U+FFFD.
     */
    public static function subpartes(): array
    {
        return [
            '80 suelto' => ['80', '~'],
            'BF suelto' => ['BF', '~'],
            'C0 AF (sobrelarga)' => ['C0AF', '~~'],
            'C1 BF (sobrelarga)' => ['C1BF', '~~'],
            'C2 al final' => ['C2', '~'],
            'C2 41' => ['C241', '~A'],
            'E0 80 80 (sobrelarga)' => ['E08080', '~~~'],
            'E0 A0 cortado' => ['E0A0', '~'],
            'E2 82 cortado' => ['E282', '~'],
            'E2 82 41' => ['E28241', '~A'],
            'ED A0 80 (surrogate codificado)' => ['EDA080', '~~~'],
            'F0 8F BF BF (sobrelarga)' => ['F08FBFBF', '~~~~'],
            'F0 9F 98 cortado' => ['F09F98', '~'],
            'F0 9F 98 41' => ['F09F9841', '~A'],
            'F4 90 80 80 (> U+10FFFF)' => ['F4908080', '~~~~'],
            '80 80' => ['8080', '~~'],
            'F1 80 80 E1 80 C2' => ['F18080E180C2', '~~~'],
            'F5' => ['F5', '~'],
            'F7 BF BF BF' => ['F7BFBFBF', '~~~~'],
            'F8' => ['F8', '~'],
            'FC' => ['FC', '~'],
            'FE' => ['FE', '~'],
            'FF' => ['FF', '~'],
            'EF BB (BOM cortado)' => ['EFBB', '~'],
            'C2 C2 A9' => ['C2C2A9', '~©'],
            // Bordes de la tabla 3-7.
            '7F válido' => ['7F', "\x7F"],
            'C2 80 válido' => ['C280', "\u{80}"],
            'C2 BF válido' => ['C2BF', "\u{BF}"],
            'C2 C0' => ['C2C0', '~~'],
            'C2 7F' => ['C27F', "~\x7F"],
            'DF BF válido' => ['DFBF', "\u{7FF}"],
            'DF C0' => ['DFC0', '~~'],
            'E0 9F 80' => ['E09F80', '~~~'],
            'E0 A0 80 válido' => ['E0A080', "\u{800}"],
            'E0 BF BF válido' => ['E0BFBF', "\u{FFF}"],
            'E0 C0 80' => ['E0C080', '~~~'],
            'E0 A0 7F' => ['E0A07F', "~\x7F"],
            'E0 A0 C0' => ['E0A0C0', '~~'],
            'E1 80 80 válido' => ['E18080', "\u{1000}"],
            'E1 7F' => ['E17F', "~\x7F"],
            'EC BF BF válido' => ['ECBFBF', "\u{CFFF}"],
            'ED 80 80 válido' => ['ED8080', "\u{D000}"],
            'ED 7F' => ['ED7F', "~\x7F"],
            'ED 9F BF válido' => ['ED9FBF', "\u{D7FF}"],
            'EE 80 80 válido' => ['EE8080', "\u{E000}"],
            'EF BF BD válido (el U+FFFD)' => ['EFBFBD', self::FFFD],
            'EF BF BF válido' => ['EFBFBF', "\u{FFFF}"],
            'EF C0' => ['EFC0', '~~'],
            'F0 90 80 80 válido' => ['F0908080', "\u{10000}"],
            'F0 BF BF BF válido' => ['F0BFBFBF', "\u{3FFFF}"],
            'F0 C0' => ['F0C0', '~~'],
            'F0 90 7F' => ['F0907F', "~\x7F"],
            'F0 90 80 7F' => ['F090807F', "~\x7F"],
            'F0 90 80 C0' => ['F09080C0', '~~'],
            'F1 80 80 80 válido' => ['F1808080', "\u{40000}"],
            'F1 7F' => ['F17F', "~\x7F"],
            'F3 BF BF BF válido' => ['F3BFBFBF', "\u{FFFFF}"],
            'F3 C0' => ['F3C0', '~~'],
            'F4 80 80 80 válido' => ['F4808080', "\u{100000}"],
            'F4 8F BF BF válido' => ['F48FBFBF', "\u{10FFFF}"],
            'F4 7F' => ['F47F', "~\x7F"],
            // Texto válido alrededor de lo inválido: se copia igual.
            'ñ, €, emoji y un 80' => ['C3B1E282ACF09F988080', 'ñ€😀~'],
            'ASCII, un 80 y ASCII' => ['41804243', 'A~BC'],
            'NUL' => ['0080', "\0~"],
        ];
    }

    #[DataProvider('subpartes')]
    public function testCadaSubparteMaximalEsUnU0xFFFD(string $hex, string $esperado): void
    {
        $entrada = hex2bin($hex);
        self::assertIsString($entrada);

        self::assertSame(bin2hex(str_replace('~', self::FFFD, $esperado)), bin2hex(Utf8::reparar($entrada)));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validos(): array
    {
        return [
            'vacío' => [''],
            'ASCII' => ['Ocurrió un error.'],
            'ñ' => ['ñ'],
            '€' => ['€'],
            'emoji de 4 bytes' => ['😀'],
            'U+FFFD' => [self::FFFD],
            'BOM' => ["\u{FEFF}"],
            'ED 9F BF' => ["\u{D7FF}"],
            'EE 80 80' => ["\u{E000}"],
            'F4 8F BF BF' => ["\u{10FFFF}"],
            'NUL y controles' => ["\0\x01\x7F"],
            'JSON' => ['{"Comentario":"Peñalolén 😀"}'],
        ];
    }

    #[DataProvider('validos')]
    public function testElUtf8ValidoNoCambia(string $texto): void
    {
        self::assertSame($texto, Utf8::reparar($texto));
    }

    public function testSinCaminoRapidoElUtf8ValidoTampocoCambia(): void
    {
        // Un byte inválido al final obliga a recorrer todo por bytes: lo anterior se copia igual.
        $valido = '';
        foreach (self::validos() as [$texto]) {
            $valido .= $texto;
        }

        self::assertSame($valido . self::FFFD, Utf8::reparar($valido . "\x80"));
        self::assertSame(self::FFFD . $valido, Utf8::reparar("\x80" . $valido));
    }

    public function testCadaCodePointValidoSeCopiaIgualTambienPorBytes(): void
    {
        // Todo el rango, cada uno precedido de un byte inválido para no tomar el camino rápido: cubre cada borde de
        // la tabla 3-7 del lado válido. Los surrogates (D800–DFFF) no son code points de UTF-8.
        $entrada = '';
        $esperado = '';
        for ($codePoint = 0; $codePoint <= 0x10FFFF; $codePoint += $codePoint < 0x800 ? 1 : 7) {
            if ($codePoint >= 0xD800 && $codePoint <= 0xDFFF) {
                continue;
            }
            $caracter = self::codificar($codePoint);
            $entrada .= "\xFF" . $caracter;
            $esperado .= self::FFFD . $caracter;
        }

        self::assertSame(bin2hex($esperado), bin2hex(Utf8::reparar($entrada)));
    }

    public function testElCorpusDiferencialCoincideConElOraculoDePython(): void
    {
        $texto = file_get_contents(__DIR__ . '/fixtures/utf8-corpus.json');
        self::assertIsString($texto, 'Falta tests/fixtures/utf8-corpus.json: genérelo con python3 -I tools/utf8-corpus.py.');
        $corpus = json_decode($texto, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($corpus);
        self::assertSame(1, $corpus['version']);
        self::assertIsArray($corpus['casos']);
        self::assertCount(5000, $corpus['casos']);

        $distintos = [];
        foreach ($corpus['casos'] as $i => $caso) {
            self::assertIsArray($caso);
            $entrada = hex2bin((string) $caso['entrada']);
            self::assertIsString($entrada);
            $obtenido = bin2hex(Utf8::reparar($entrada));
            if ($obtenido !== $caso['esperado']) {
                $distintos[] = sprintf('caso %d: %s → %s, esperado %s', $i, $caso['entrada'], $obtenido, $caso['esperado']);
            }
        }

        self::assertSame([], array_slice($distintos, 0, 10), count($distintos) . ' casos distintos del oráculo.');
    }

    public function testLasPropiedadesConUnGeneradorSembrado(): void
    {
        $azar = new AzarSembrado(self::SEMILLA);
        for ($i = 0; $i < self::CASOS_DE_PROPIEDADES; $i++) {
            $entrada = $azar->bytes($azar->entre(0, 24));
            $salida = Utf8::reparar($entrada);
            $caso = 'caso ' . $i . ': ' . bin2hex($entrada);

            // Siempre bien formada.
            self::assertSame(1, preg_match('//u', $salida), $caso);
            // Idempotente.
            self::assertSame($salida, Utf8::reparar($salida), $caso);
            // La identidad sobre UTF-8 válido.
            if (preg_match('//u', $entrada) === 1) {
                self::assertSame($entrada, $salida, $caso);
                continue;
            }
            // Cada U+FFFD nuevo reemplaza al menos un byte inválido, y lo válido se copia: los bytes que faltan en la
            // salida (los inválidos) son al menos tantos como los U+FFFD nuevos, y hay al menos uno.
            $nuevos = substr_count($salida, self::FFFD) - substr_count($entrada, self::FFFD);
            $invalidos = strlen($entrada) - (strlen($salida) - 3 * $nuevos);
            self::assertGreaterThanOrEqual(1, $nuevos, $caso);
            self::assertLessThanOrEqual($invalidos, $nuevos, $caso);
            // Y una subparte maximal tiene a lo sumo 3 bytes (con 4 sería válida).
            self::assertLessThanOrEqual(3 * $nuevos, $invalidos, $caso);
        }
    }

    public function testUnErrorDePcreEnElCaminoRapidoVaPorLaMaquinaDeEstados(): void
    {
        // Con pcre.backtrack_limit y pcre.recursion_limit mínimos y sin JIT, `preg_match` puede devolver false: el
        // resultado tiene que ser el mismo.
        $limiteAntes = ini_get('pcre.backtrack_limit');
        $recursionAntes = ini_get('pcre.recursion_limit');
        $jitAntes = ini_get('pcre.jit');
        ini_set('pcre.backtrack_limit', '1');
        ini_set('pcre.recursion_limit', '1');
        ini_set('pcre.jit', '0');
        try {
            $invalido = Utf8::reparar("a\xE2\x82b\xC3\xB1");
            $valido = Utf8::reparar('ñandú');
        } finally {
            ini_set('pcre.backtrack_limit', $limiteAntes === false ? '1000000' : $limiteAntes);
            ini_set('pcre.recursion_limit', $recursionAntes === false ? '100000' : $recursionAntes);
            ini_set('pcre.jit', $jitAntes === false ? '1' : $jitAntes);
        }

        self::assertSame('a' . self::FFFD . 'bñ', $invalido);
        self::assertSame('ñandú', $valido);
    }

    public function testElDecodificadorNoUsaRegexConBacktrackingNiMbstringNiIconv(): void
    {
        $fuente = file_get_contents(__DIR__ . '/../src/Interno/Utf8.php');
        self::assertIsString($fuente);

        // La única regex es el camino rápido `//u`, sin cuantificadores.
        $llamadas = [];
        foreach (\PhpToken::tokenize($fuente) as $token) {
            if ($token->is(T_STRING) && preg_match('/^(?:preg_|mb_|iconv|utf8_(?:en|de)code$)/i', $token->text) === 1) {
                $llamadas[] = $token->text;
            }
        }
        self::assertSame(['preg_match'], $llamadas);
        self::assertSame(1, preg_match_all('/preg_match\(\'\/\/u\', \$bytes\)/', $fuente));
    }

    public function testNingunFuenteDelSdkUsaMbstring(): void
    {
        // El SDK no exige ext-mbstring (composer.json): ninguna llamada a mb_* en src/. Un texto que las nombre en un
        // mensaje no cuenta (Pedido.php lo sugiere al integrador).
        $archivos = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../src'));
        $llamadas = [];
        foreach ($archivos as $archivo) {
            if (!$archivo instanceof \SplFileInfo || $archivo->getExtension() !== 'php') {
                continue;
            }
            $fuente = (string) file_get_contents($archivo->getPathname());
            foreach (\PhpToken::tokenize($fuente) as $i => $token) {
                if ($token->is(T_STRING) && str_starts_with(strtolower($token->text), 'mb_')) {
                    $llamadas[] = $archivo->getFilename() . ': ' . $token->text;
                }
            }
        }

        self::assertSame([], $llamadas);
        $composer = json_decode((string) file_get_contents(__DIR__ . '/../composer.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        self::assertArrayNotHasKey('ext-mbstring', (array) $composer['require']);
    }

    /** UTF-8 de un code point, sin mbstring. */
    private static function codificar(int $codePoint): string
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
}
