<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ErrorDeApi;
use Enrolamiento\Interno\ClasificadorDeErrores;
use Enrolamiento\Interno\Utf8;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * `Utf8::reparar` es lineal: 10 MB de `80`, de `C2` o de `FF` tardan menos de 3 veces lo que tarda recorrer por bytes
 * 10 MB de texto válido, y menos de 2 s; cada patrón adverso crece lineal de 1 MB a 10 MB. También sin JIT y con
 * `pcre.backtrack_limit` bajo. Corre en `composer test` (en la integración continua, en cada versión y en Windows);
 * `--exclude-group rendimiento` la salta en local.
 */
#[Group('rendimiento')]
final class Utf8RendimientoTest extends TestCase
{
    private const MB = 1024 * 1024;
    private const SEGUNDOS_MAXIMOS = 2.0;
    private const VECES_EL_VALIDO = 3.0;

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
     * @param array<string,string> $ini
     */
    #[DataProvider('configuraciones')]
    public function testDiezMegabytesInvalidosSonLineales(array $ini): void
    {
        $this->configurar($ini);

        // La base: 10 MB de ASCII válido con un byte inválido al final, para que el camino rápido falle y la máquina
        // de estados recorra todo.
        $ascii = str_repeat('Ocurrió un error en Peñalolén. ', intdiv(10 * self::MB, 33));
        $base = self::medir(static fn (): string => Utf8::reparar($ascii . "\x80"));

        // De a uno, para no tener los tres en memoria a la vez.
        foreach (["\x80" => 'todo 80', "\xC2" => 'todo C2', "\xFF" => 'todo FF'] as $byte => $caso) {
            $entrada = str_repeat((string) $byte, 10 * self::MB);
            $tiempo = self::medir(static fn (): string => Utf8::reparar($entrada));
            unset($entrada);
            self::assertLessThan(self::SEGUNDOS_MAXIMOS, $tiempo, $caso);
            self::assertLessThan(self::VECES_EL_VALIDO * $base, $tiempo, sprintf('%s: %.3f s, la base %.3f s', $caso, $tiempo, $base));
        }

        // El texto válido entero va por el camino rápido.
        $valido = self::medir(static fn (): string => Utf8::reparar($ascii));
        self::assertLessThan(self::SEGUNDOS_MAXIMOS, $valido);
        self::assertLessThan(self::SEGUNDOS_MAXIMOS, $base);
    }

    /**
     * @return array<string, array{string, array<string,string>}>
     */
    public static function patrones(): array
    {
        $patrones = [
            'texto válido con un byte inválido al final' => "Peñalolén € 😀 \u{FFFD} abc ",
            'E2 82 (cortada de 3)' => "\xE2\x82",
            'F0 9F 98 (cortada de 4)' => "\xF0\x9F\x98",
            'E0 80 (segundo fuera de rango)' => "\xE0\x80",
            'C2 41 (inválido y ASCII)' => "\xC2A",
            'ED A0 80 (surrogate codificado)' => "\xED\xA0\x80",
        ];
        $casos = [];
        foreach (self::configuraciones() as $configuracion => [$ini]) {
            foreach ($patrones as $patron => $bytes) {
                $casos[$patron . ', ' . $configuracion] = [$bytes, $ini];
            }
        }

        return $casos;
    }

    /**
     * Un patrón adverso repetido hasta 1 MB y hasta 10 MB, con un byte inválido al final: diez veces el texto tarda
     * a lo sumo unas diez veces (con holgura de 3), no cien.
     *
     * @param array<string,string> $ini
     */
    #[DataProvider('patrones')]
    public function testCadaPatronEsLinealDeUnoADiezMegabytes(string $patron, array $ini): void
    {
        $this->configurar($ini);
        $uno = str_repeat($patron, intdiv(self::MB, strlen($patron))) . "\xFF";

        $tiempoUno = self::medir(static fn (): string => Utf8::reparar($uno));
        unset($uno);
        $diez = str_repeat($patron, intdiv(10 * self::MB, strlen($patron))) . "\xFF";
        $tiempoDiez = self::medir(static fn (): string => Utf8::reparar($diez));

        self::assertLessThan(self::SEGUNDOS_MAXIMOS, $tiempoUno);
        self::assertLessThan(
            self::VECES_EL_VALIDO * 10 * $tiempoUno,
            $tiempoDiez,
            sprintf('1 MB: %.3f s, 10 MB: %.3f s', $tiempoUno, $tiempoDiez),
        );
    }

    /**
     * @param array<string,string> $ini
     */
    #[DataProvider('configuraciones')]
    public function testClasificarDiezMegabytesInvalidosNoLanzaYTardaMenosDeDosSegundos(array $ini): void
    {
        $this->configurar($ini);
        foreach (["\x80", "\xC2"] as $byte) {
            $cuerpo = str_repeat($byte, 10 * self::MB);
            $inicio = hrtime(true);
            $error = ClasificadorDeErrores::clasificar('certificaciones_v1_stats', 500, [], $cuerpo);
            $tiempo = (hrtime(true) - $inicio) / 1e9;

            self::assertInstanceOf(ErrorDeApi::class, $error);
            self::assertSame(1, preg_match('//u', $error->mensaje));
            self::assertSame($cuerpo, $error->cuerpo);
            unset($error, $cuerpo);
            self::assertLessThan(self::SEGUNDOS_MAXIMOS, $tiempo, bin2hex($byte));
        }
    }

    protected function setUp(): void
    {
        // Mide tiempo, no memoria: 10 MB de `80` son 30 MB de U+FFFD, y un error los guarda en `mensaje` y en el
        // mensaje de la excepción. Con los 128 MB por omisión de PHP, PHPUnit queda al borde.
        $this->configurar(['memory_limit' => '512M']);
    }

    protected function tearDown(): void
    {
        foreach ($this->iniAntes as $clave => $valor) {
            if ($valor !== false) {
                ini_set($clave, $valor);
            }
        }
        $this->iniAntes = [];
    }

    /**
     * @param array<string,string> $ini
     */
    private function configurar(array $ini): void
    {
        foreach ($ini as $clave => $valor) {
            $this->iniAntes[$clave] = ini_get($clave);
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
