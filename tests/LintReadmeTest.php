<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use PHPUnit\Framework\TestCase;

/**
 * tools/lint-readme.php: cada bloque ```php del README pasa `php -l`. La prueba del README de verdad hace que
 * `composer test` también lo revise.
 */
final class LintReadmeTest extends TestCase
{
    /** @var list<string> */
    private array $archivos = [];

    protected function tearDown(): void
    {
        foreach ($this->archivos as $archivo) {
            @unlink($archivo);
        }
    }

    public function testElReadmeDelRepositorioPasa(): void
    {
        [$salida, $codigo] = $this->correr(__DIR__ . '/../README.md');

        self::assertSame(0, $codigo, $salida);
        self::assertStringContainsString('sin errores de sintaxis', $salida);
    }

    public function testUnFragmentoSinEtiquetaDeAperturaPasa(): void
    {
        [$salida, $codigo] = $this->correr($this->markdown("Texto.\n\n```php\n\$a = 1;\necho \$a;\n```\n"));

        self::assertSame(0, $codigo, $salida);
        self::assertStringContainsString('1 bloques', $salida);
    }

    public function testUnBloqueConSangriaEnUnaListaPasa(): void
    {
        [$salida, $codigo] = $this->correr($this->markdown("- Uno:\n\n  ```php\n  <?php\n  echo 1;\n  ```\n"));

        self::assertSame(0, $codigo, $salida);
    }

    public function testUnErrorDeSintaxisFallaYDiceLaLinea(): void
    {
        $markdown = "# T\n\n```php\necho 1;\n```\n\n```php\n\$a = [1, 2;\n```\n";

        [$salida, $codigo] = $this->correr($this->markdown($markdown));

        self::assertSame(1, $codigo, $salida);
        self::assertStringContainsString(':8: el bloque ```php no pasa php -l', $salida);
        self::assertStringContainsString('<bloque>', $salida);
    }

    public function testLosBloquesDeOtroLenguajeNoSeRevisan(): void
    {
        $markdown = "```sh\ncomposer require enrolamiento/enrolamiento\n```\n\n```php\necho 1;\n```\n";

        [$salida, $codigo] = $this->correr($this->markdown($markdown));

        self::assertSame(0, $codigo, $salida);
        self::assertStringContainsString('1 bloques', $salida);
    }

    public function testSinBloquesPhpFalla(): void
    {
        [$salida, $codigo] = $this->correr($this->markdown("```sh\nls\n```\n"));

        self::assertSame(1, $codigo, $salida);
        self::assertStringContainsString('no tiene ningún bloque', $salida);
    }

    public function testUnBloqueSinCerrarFalla(): void
    {
        [$salida, $codigo] = $this->correr($this->markdown("```php\necho 1;\n"));

        self::assertSame(1, $codigo, $salida);
        self::assertStringContainsString('no se cierra', $salida);
    }

    public function testUnArchivoQueNoExisteSaleConDos(): void
    {
        [$salida, $codigo] = $this->correr(sys_get_temp_dir() . '/no-existe-' . bin2hex(random_bytes(6)) . '.md');

        self::assertSame(2, $codigo, $salida);
    }

    private function markdown(string $texto): string
    {
        $archivo = (string) tempnam(sys_get_temp_dir(), 'enrolamiento-md-');
        file_put_contents($archivo, $texto);
        $this->archivos[] = $archivo;

        return $archivo;
    }

    /**
     * @return array{0: string, 1: int} La salida (estándar y de error) y el código de salida.
     */
    private function correr(string $archivo): array
    {
        $comando = [PHP_BINARY, __DIR__ . '/../tools/lint-readme.php', $archivo];
        $proceso = proc_open($comando, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
        self::assertIsResource($proceso);
        $salida = (string) stream_get_contents($tuberias[1]) . (string) stream_get_contents($tuberias[2]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);

        return [$salida, proc_close($proceso)];
    }
}
