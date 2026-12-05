<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use PHPUnit\Framework\TestCase;

/**
 * tools/release-notes.php: las notas del borrador de GitHub Release y la verificación del título fechado, las dos
 * cosas que el flujo `Release` corre antes de etiquetar (.github/workflows/release.yml).
 */
final class ReleaseNotesTest extends TestCase
{
    private const CHANGELOG = <<<'MD'
        # Registro de cambios

        Texto de la cabecera.

        ## Sin publicar

        - Algo que todavía no sale.

        ## 0.10.0 - 2026-12-20

        ### Agregado

        - La versión con dos cifras.

        ## 0.1.0 - 2026-12-05


        ### Agregado

        - Primera versión: el cliente y `Webhooks`.
          Con una línea de continuación.

        ### Corregido

        - Un detalle.


        MD;

    /** @var list<string> */
    private array $archivos = [];

    protected function tearDown(): void
    {
        foreach ($this->archivos as $archivo) {
            @unlink($archivo);
        }
    }

    public function testLasNotasSonLaSeccionSinTituloNiLineasEnBlancoEnLosBordes(): void
    {
        [$salida, $error, $codigo] = $this->correr(['0.1.0', $this->changelog(self::CHANGELOG)]);

        self::assertSame(0, $codigo, $error);
        self::assertSame(
            "### Agregado\n\n- Primera versión: el cliente y `Webhooks`.\n  Con una línea de continuación.\n\n"
            . "### Corregido\n\n- Un detalle.\n",
            $salida,
        );
    }

    public function testLaSeccionTerminaEnElProximoTituloDeVersion(): void
    {
        [$salida, , $codigo] = $this->correr(['0.10.0', $this->changelog(self::CHANGELOG)]);

        self::assertSame(0, $codigo);
        self::assertSame("### Agregado\n\n- La versión con dos cifras.\n", $salida);
    }

    public function testUnaVersionQueEsPrefijoDeOtraNoSeConfunde(): void
    {
        $changelog = "## 0.1.00 - 2026-01-01\n\n- No.\n\n## 0.1.0 - 2026-01-02\n\n- Sí.\n";

        [$salida, , $codigo] = $this->correr(['0.1.0', $this->changelog($changelog)]);

        self::assertSame(0, $codigo);
        self::assertSame("- Sí.\n", $salida);
    }

    public function testLosPuntosDeLaVersionNoSonComodines(): void
    {
        [$salida, $error, $codigo] = $this->correr(['0x1x0', $this->changelog(self::CHANGELOG)]);

        self::assertSame(1, $codigo);
        self::assertSame('', $salida);
        self::assertStringContainsString('no tiene la versión 0x1x0', $error);
    }

    public function testFinDeLineaCrlf(): void
    {
        $changelog = str_replace("\n", "\r\n", self::CHANGELOG);

        [$salida, , $codigo] = $this->correr(['0.10.0', $this->changelog($changelog)]);

        self::assertSame(0, $codigo);
        self::assertSame("### Agregado\n\n- La versión con dos cifras.\n", $salida);
    }

    public function testUnaVersionQueNoEstaSaleConUno(): void
    {
        [$salida, $error, $codigo] = $this->correr(['0.2.0', $this->changelog(self::CHANGELOG)]);

        self::assertSame(1, $codigo);
        self::assertSame('', $salida);
        self::assertStringContainsString('el CHANGELOG no tiene la versión 0.2.0', $error);
    }

    public function testVerificarAceptaElTituloConFecha(): void
    {
        [$salida, $error, $codigo] = $this->correr(['--verificar', '0.1.0', $this->changelog(self::CHANGELOG)]);

        self::assertSame(0, $codigo, $error);
        self::assertSame('', $salida);
    }

    public function testVerificarRechazaSinPublicar(): void
    {
        $changelog = "## 0.2.0 - Sin publicar\n\n- Algo.\n";

        [, $error, $codigo] = $this->correr(['--verificar', '0.2.0', $this->changelog($changelog)]);

        self::assertSame(1, $codigo);
        self::assertStringContainsString('no trae la fecha: «## 0.2.0 - Sin publicar»', $error);
    }

    public function testVerificarRechazaElTituloSinFecha(): void
    {
        [, $error, $codigo] = $this->correr(['--verificar', '0.2.0', $this->changelog("## 0.2.0\n\n- Algo.\n")]);

        self::assertSame(1, $codigo);
        self::assertStringContainsString('no trae la fecha', $error);
    }

    public function testVerificarRechazaUnaFechaQueNoExiste(): void
    {
        foreach (['2026-13-45', '2026-02-29', '2026-00-10'] as $fecha) {
            $changelog = "## 0.2.0 - {$fecha}\n\n- Algo.\n";

            [, $error, $codigo] = $this->correr(['--verificar', '0.2.0', $this->changelog($changelog)]);

            self::assertSame(1, $codigo, $fecha);
            self::assertStringContainsString("no existe: «{$fecha}»", $error);
        }
    }

    public function testVerificarRechazaUnaSeccionVacia(): void
    {
        $changelog = "## 0.2.0 - 2026-12-20\n\n\n## 0.1.0 - 2026-12-05\n\n- Algo.\n";

        [, $error, $codigo] = $this->correr(['--verificar', '0.2.0', $this->changelog($changelog)]);

        self::assertSame(1, $codigo);
        self::assertStringContainsString('la sección de la versión 0.2.0 en el CHANGELOG está vacía', $error);
    }

    public function testUnTituloDentroDeUnBloqueDeCodigoNoEsUnTitulo(): void
    {
        $changelog = "```md\n## 0.2.0 - 2020-01-01\n```\n\n"
            . "## 0.2.0 - 2026-12-20\n\n- Ejemplo:\n\n  ```md\n  ## Sin publicar\n  ```\n\n"
            . "~~~~\n## 9.9.9\n~~~\n## 8.8.8\n~~~~\n\nFin.\n\n## 0.1.0 - 2026-12-05\n\n- Otra.\n";

        [$salida, $error, $codigo] = $this->correr(['0.2.0', $this->changelog($changelog)]);

        self::assertSame(0, $codigo, $error);
        self::assertSame(
            "- Ejemplo:\n\n  ```md\n  ## Sin publicar\n  ```\n\n~~~~\n## 9.9.9\n~~~\n## 8.8.8\n~~~~\n\nFin.\n",
            $salida,
        );
    }

    public function testVerificarRechazaUnaVersionQueNoEsta(): void
    {
        [, $error, $codigo] = $this->correr(['--verificar', '0.2.0', $this->changelog(self::CHANGELOG)]);

        self::assertSame(1, $codigo);
        self::assertStringContainsString('no tiene la versión 0.2.0', $error);
    }

    public function testSinVersionSaleConDos(): void
    {
        [, $error, $codigo] = $this->correr(['--verificar']);

        self::assertSame(2, $codigo);
        self::assertStringContainsString('Uso:', $error);
    }

    public function testUnArchivoQueNoExisteSaleConDos(): void
    {
        [, , $codigo] = $this->correr(['0.1.0', sys_get_temp_dir() . '/no-existe-' . bin2hex(random_bytes(6)) . '.md']);

        self::assertSame(2, $codigo);
    }

    public function testElChangelogDelRepositorioSeLeePorOmision(): void
    {
        [, $error, $codigo] = $this->correr(['0.0.0-no-existe']);

        self::assertSame(1, $codigo, $error);
        self::assertStringContainsString('no tiene la versión 0.0.0-no-existe', $error);
    }

    private function changelog(string $texto): string
    {
        $archivo = (string) tempnam(sys_get_temp_dir(), 'enrolamiento-changelog-');
        file_put_contents($archivo, $texto);
        $this->archivos[] = $archivo;

        return $archivo;
    }

    /**
     * @param list<string> $argumentos
     *
     * @return array{0: string, 1: string, 2: int} La salida estándar, la de error y el código de salida.
     */
    private function correr(array $argumentos): array
    {
        $comando = [PHP_BINARY, __DIR__ . '/../tools/release-notes.php', ...$argumentos];
        $proceso = proc_open($comando, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
        self::assertIsResource($proceso);
        $salida = (string) stream_get_contents($tuberias[1]);
        $error = (string) stream_get_contents($tuberias[2]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);

        return [$salida, $error, proc_close($proceso)];
    }
}
