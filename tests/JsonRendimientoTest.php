<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\Interno\ClasificadorDeErrores;
use Enrolamiento\Interno\Json;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Tests\Falsos\TransporteFalso;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * `Json::decodificar` (U3) es lineal: 10 MB con 10⁵ escapes `\ud800` sueltos, o con los casos adversos del escáner,
 * tardan menos de 3 veces lo que tarda leer 10 MB de JSON válido sin escapes, y menos de 2 s; cada patrón crece
 * lineal de 1 MB a 10 MB. También sin JIT y con `pcre.backtrack_limit` bajo (el escáner no usa PCRE: así se ve).
 * Corre en `composer test`; `--exclude-group rendimiento` la salta en local.
 */
#[Group('rendimiento')]
final class JsonRendimientoTest extends TestCase
{
    private const MB = 1024 * 1024;
    private const SEGUNDOS_MAXIMOS = 2.0;
    private const VECES_EL_VALIDO = 3.0;
    private const CIEN_MIL = '10⁵ \ud800 sueltos';

    /** @var array<string,string|false> */
    private array $iniAntes = [];

    /**
     * @return array<string, array{array<string,string>}>
     */
    public static function configuraciones(): array
    {
        return [
            'como venga' => [[]],
            'sin JIT y con pcre.backtrack_limit bajo' => [['pcre.jit' => '0', 'pcre.backtrack_limit' => '10']],
        ];
    }

    /**
     * Los patrones, cada uno repetido dentro de un arreglo JSON hasta el tamaño pedido.
     *
     * @return array<string, string>
     */
    private static function patrones(): array
    {
        return [
            // 10 MB con 10⁵ escapes sueltos: un texto de ~100 bytes por escape.
            self::CIEN_MIL => '"' . str_repeat('Peñalolén ', 7) . '\ud800",',
            'solo surrogates sueltos' => '"𐀀\udfff\ud800",',
            'pares válidos' => '"\ud83d\ude00\ud83d\ude00",',
            'textos cortos con escapes y un surrogate' => '"a\n","\\\\","\"",' . '"\ud800",',
            'barras escapadas que parecen surrogates' => '"\\\\ud800\\\\ud800\\\\ud800",',
            'escapes \u que no son surrogates' => '"\u0041\u00e9\ud7ff\ue000\u0041",',
            'cadena de altos' => '"\ud800\ud800\ud800\ud800\ud800\ud800\ud800\ud800",',
        ];
    }

    /**
     * El JSON válido de 10 MB sin escapes es la base. Los 10 MB con 10⁵ escapes sueltos tardan menos de 3 veces la
     * base, y cada patrón, menos de 2 s. Los demás patrones son mucho más densos (más de un millón de escapes en
     * 10 MB, uno cada 6 a 25 bytes): su linealidad la mide {@see testCadaPatronEsLinealDeUnoADiezMegabytes()}.
     *
     * @param array<string,string> $ini
     */
    #[DataProvider('configuraciones')]
    public function testDiezMegabytesSonLinealesYMenosDeDosSegundos(array $ini): void
    {
        $this->configurar($ini);
        $valido = self::arreglo('{"Rut":"11111111-1","Estado":"Peñalolén 😀","Total":12345,"Ok":true},', 10 * self::MB);
        $base = self::medir(static fn (): mixed => Json::decodificar($valido));
        self::assertSame($valido, Json::sinSurrogatesSueltos($valido));
        unset($valido);
        self::assertLessThan(self::SEGUNDOS_MAXIMOS, $base);

        foreach (self::patrones() as $caso => $patron) {
            $json = self::arreglo($patron, 10 * self::MB);
            $tiempo = self::medir(static fn (): mixed => Json::decodificar($json));
            unset($json);
            self::assertLessThan(self::SEGUNDOS_MAXIMOS, $tiempo, $caso);
            if ($caso === self::CIEN_MIL) {
                self::assertLessThan(
                    self::VECES_EL_VALIDO * $base,
                    $tiempo,
                    sprintf('%s: %.3f s, la base %.3f s', $caso, $tiempo, $base),
                );
            }
        }
    }

    public function testElPrimerPatronTieneCienMilEscapesSueltos(): void
    {
        $json = self::arreglo(self::patrones()[self::CIEN_MIL], 10 * self::MB);
        $valor = Json::decodificar($json);

        self::assertIsArray($valor);
        // Cada elemento, salvo el `null` del final, tiene un escape suelto.
        self::assertGreaterThanOrEqual(100000, count($valor) - 1);
        self::assertSame(count($valor) - 1, substr_count(Json::sinSurrogatesSueltos($json), '\ufffd'));
    }

    /**
     * Cada patrón de 1 MB y de 10 MB: diez veces el texto tarda a lo sumo unas diez veces (con holgura de 3).
     *
     * @param array<string,string> $ini
     */
    #[DataProvider('configuraciones')]
    public function testCadaPatronEsLinealDeUnoADiezMegabytes(array $ini): void
    {
        $this->configurar($ini);
        foreach (self::patrones() as $caso => $patron) {
            $uno = self::arreglo($patron, self::MB);
            $tiempoUno = self::medir(static fn (): string => Json::sinSurrogatesSueltos($uno));
            unset($uno);
            $diez = self::arreglo($patron, 10 * self::MB);
            $tiempoDiez = self::medir(static fn (): string => Json::sinSurrogatesSueltos($diez));
            unset($diez);

            self::assertLessThan(
                self::VECES_EL_VALIDO * 10 * max($tiempoUno, 0.005),
                $tiempoDiez,
                sprintf('%s: 1 MB %.3f s, 10 MB %.3f s', $caso, $tiempoUno, $tiempoDiez),
            );
        }
    }

    /**
     * Lo adverso para el atajo y para el escáner, sin ser JSON: 10 MB de `\u` sin `d`, de `\ud` sin dígito, de barras
     * y de comillas, con un `\ud800` al final que obliga a recorrer todo.
     *
     * @param array<string,string> $ini
     */
    #[DataProvider('configuraciones')]
    public function testLoAdversoQueNoEsJsonTambienEsLineal(array $ini): void
    {
        $this->configurar($ini);
        foreach (['\u', '\ud', '\\', '"', '"\\', '\ud8"'] as $trozo) {
            $texto = str_repeat($trozo, intdiv(10 * self::MB, strlen($trozo))) . '"\ud800"';
            $tiempo = self::medir(static fn (): string => Json::sinSurrogatesSueltos($texto));
            unset($texto);
            self::assertLessThan(self::SEGUNDOS_MAXIMOS, $tiempo, $trozo);
        }
    }

    /**
     * Por el camino del SDK: un 2xx de 10 MB con 10⁵ surrogates sueltos y un 500 con un `Message` de 10 MB con uno
     * cada 7 bytes.
     *
     * @param array<string,string> $ini
     */
    #[DataProvider('configuraciones')]
    public function testUn2xxYUnErrorDeDiezMegabytesTardanMenosDeDosSegundos(array $ini): void
    {
        $this->configurar($ini);
        $cuerpo = self::arreglo(self::patrones()[self::CIEN_MIL], 10 * self::MB);
        $cliente = ClienteEnrolamiento::paraPruebas(
            ['usuario' => '11111111-1', 'apikey' => 'apikey-de-prueba'],
            new TransporteFalso(new RespuestaCruda(200, [], $cuerpo)),
        );
        $inicio = hrtime(true);
        $datos = $cliente->llamarJson('certificaciones_v1_stats');
        $tiempo = (hrtime(true) - $inicio) / 1e9;
        self::assertIsArray($datos);
        self::assertLessThan(self::SEGUNDOS_MAXIMOS, $tiempo, '2xx');
        unset($datos);

        $mensaje = '{"Message":"' . str_repeat('x\ud800', intdiv(10 * self::MB, 7)) . '"}';
        $inicio = hrtime(true);
        $error = ClasificadorDeErrores::clasificar('certificaciones_v1_stats', 500, [], $mensaje);
        $tiempo = (hrtime(true) - $inicio) / 1e9;
        self::assertSame(1, preg_match('//u', $error->mensaje));
        self::assertStringStartsWith("x\u{FFFD}x\u{FFFD}", $error->mensaje);
        self::assertLessThan(self::SEGUNDOS_MAXIMOS, $tiempo, 'Message');
    }

    protected function setUp(): void
    {
        $this->configurar(['memory_limit' => '1G']);
    }

    protected function tearDown(): void
    {
        // El administrador de memoria de PHP guarda los bloques que se liberaron: sin devolverlos, bajar
        // `memory_limit` a lo que había falla con una advertencia, porque cuenta como uso.
        gc_mem_caches();
        foreach ($this->iniAntes as $clave => $valor) {
            if ($valor !== false) {
                ini_set($clave, $valor);
            }
        }
        $this->iniAntes = [];
    }

    /** Un arreglo JSON con `$elemento` (que termina en coma) repetido hasta unos `$bytes`. */
    private static function arreglo(string $elemento, int $bytes): string
    {
        return '[' . str_repeat($elemento, intdiv($bytes, strlen($elemento))) . 'null]';
    }

    /**
     * @param array<string,string> $ini
     */
    private function configurar(array $ini): void
    {
        foreach ($ini as $clave => $valor) {
            if (!array_key_exists($clave, $this->iniAntes)) {
                $this->iniAntes[$clave] = ini_get($clave);
            }
            ini_set($clave, $valor);
        }
    }

    /** El menor de tres tiempos, en segundos: lo que tarda sin el ruido de la máquina. */
    private static function medir(callable $llamada): float
    {
        $mejor = INF;
        for ($i = 0; $i < 3; $i++) {
            $inicio = hrtime(true);
            $llamada();
            $mejor = min($mejor, (hrtime(true) - $inicio) / 1e9);
        }

        return $mejor;
    }
}
