<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ClienteEnrolamiento;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `php tools/release-notes.php preparar X.Y.Z` (`composer preparar -- X.Y.Z`), el paso 1 de RELEASING.md: sube la
 * versión en los archivos que la llevan y fecha la sección `## Sin publicar` del CHANGELOG, con una nueva vacía arriba.
 * Corre sobre una copia en una carpeta temporal (`--raiz`), nunca sobre el repositorio.
 */
final class PrepararTest extends TestCase
{
    /** Los de archivosConVersion() en tools/release-notes.php. */
    private const ARCHIVOS_CON_VERSION = [
        'src/ClienteEnrolamiento.php',
        'tests/ConstantesTest.php',
        'tests/PedidoTest.php',
    ];

    private const CHANGELOG = <<<'MD'
        # Registro de cambios

        Cabecera.

        ## Sin publicar

        ### Agregado

        - Algo nuevo.

        ## 0.2.0 - 2026-12-09

        - Lo anterior.

        MD;

    private string $raiz = '';

    protected function setUp(): void
    {
        $this->raiz = sys_get_temp_dir() . '/enrolamiento-preparar-' . bin2hex(random_bytes(6));
        foreach (self::ARCHIVOS_CON_VERSION as $archivo) {
            $destino = "{$this->raiz}/{$archivo}";
            @mkdir(dirname($destino), 0777, true);
            copy(__DIR__ . "/../{$archivo}", $destino);
        }
        $this->escribir('CHANGELOG.md', self::CHANGELOG);
        // Las pruebas suponen que el repositorio está en esta versión: si no, la copia no sirve de punto de partida.
        $this->escribir(
            'src/ClienteEnrolamiento.php',
            str_replace(
                "VERSION = '" . ClienteEnrolamiento::VERSION . "';",
                "VERSION = '0.2.0';",
                $this->leer('src/ClienteEnrolamiento.php'),
            ),
        );
        $this->reemplazarEnLasPruebas(ClienteEnrolamiento::VERSION, '0.2.0');
    }

    protected function tearDown(): void
    {
        foreach (self::ARCHIVOS_CON_VERSION as $archivo) {
            @unlink("{$this->raiz}/{$archivo}");
        }
        @unlink("{$this->raiz}/CHANGELOG.md");
        @rmdir("{$this->raiz}/src");
        @rmdir("{$this->raiz}/tests");
        @rmdir($this->raiz);
    }

    public function testSubeLaVersionYFechaElChangelogConUnaSeccionNuevaVaciaArriba(): void
    {
        [$salida, $error, $codigo] = $this->correr(['preparar', '0.3.0', '--fecha', '2026-12-20']);

        self::assertSame(0, $codigo, $error);
        self::assertStringContainsString('Versión 0.3.0 preparada con fecha 2026-12-20', $salida);
        self::assertSame(
            "# Registro de cambios\n\nCabecera.\n\n## Sin publicar\n\n## 0.3.0 - 2026-12-20\n\n### Agregado\n\n"
            . "- Algo nuevo.\n\n## 0.2.0 - 2026-12-09\n\n- Lo anterior.\n",
            $this->leer('CHANGELOG.md'),
        );
        self::assertStringContainsString("public const VERSION = '0.3.0';", $this->leer('src/ClienteEnrolamiento.php'));
        self::assertStringContainsString(
            "self::assertSame('0.3.0', ClienteEnrolamiento::VERSION);",
            $this->leer('tests/ConstantesTest.php'),
        );
        self::assertStringContainsString("'enrolamiento-php/0.3.0'", $this->leer('tests/PedidoTest.php'));
        foreach (self::ARCHIVOS_CON_VERSION as $archivo) {
            self::assertStringNotContainsString('0.2.0', $this->leer($archivo), $archivo);
        }
    }

    public function testLoQuePreparaPasaVerificarYDaLasNotas(): void
    {
        [, $error, $codigo] = $this->correr(['preparar', '1.0.0', '--fecha', '2026-12-20']);
        self::assertSame(0, $codigo, $error);
        $changelog = "{$this->raiz}/CHANGELOG.md";

        [, $error, $codigo] = $this->correr(['--verificar', '1.0.0', $changelog]);
        self::assertSame(0, $codigo, $error);
        [$notas, $error, $codigo] = $this->correr(['1.0.0', $changelog]);
        self::assertSame(0, $codigo, $error);
        self::assertSame("### Agregado\n\n- Algo nuevo.\n", $notas);
        [$notas, , $codigo] = $this->correr(['0.2.0', $changelog]);
        self::assertSame(0, $codigo);
        self::assertSame("- Lo anterior.\n", $notas);
    }

    public function testSinFechaUsaLaDeHoyEnUtc(): void
    {
        $antes = gmdate('Y-m-d');
        [, $error, $codigo] = $this->correr(['preparar', '0.2.1']);
        $despues = gmdate('Y-m-d');

        self::assertSame(0, $codigo, $error);
        $changelog = $this->leer('CHANGELOG.md');
        self::assertTrue(
            str_contains($changelog, "## 0.2.1 - {$antes}\n") || str_contains($changelog, "## 0.2.1 - {$despues}\n"),
            $changelog,
        );
    }

    public function testRespetaElFinDeLineaCrlf(): void
    {
        $this->escribir('CHANGELOG.md', str_replace("\n", "\r\n", self::CHANGELOG));

        [, $error, $codigo] = $this->correr(['preparar', '0.3.0', '--fecha', '2026-12-20']);

        self::assertSame(0, $codigo, $error);
        self::assertStringContainsString(
            "## Sin publicar\r\n\r\n## 0.3.0 - 2026-12-20\r\n\r\n### Agregado",
            $this->leer('CHANGELOG.md'),
        );
    }

    public function testUnSinPublicarDentroDeUnBloqueDeCodigoNoCuenta(): void
    {
        $this->escribir(
            'CHANGELOG.md',
            "# Registro\n\n```md\n## Sin publicar\n```\n\n## Sin publicar\n\n- Algo.\n\n"
            . "## 0.2.0 - 2026-12-09\n\n- Antes.\n",
        );

        [, $error, $codigo] = $this->correr(['preparar', '0.3.0', '--fecha', '2026-12-20']);

        self::assertSame(0, $codigo, $error);
        self::assertSame(
            "# Registro\n\n```md\n## Sin publicar\n```\n\n## Sin publicar\n\n## 0.3.0 - 2026-12-20\n\n- Algo.\n\n"
            . "## 0.2.0 - 2026-12-09\n\n- Antes.\n",
            $this->leer('CHANGELOG.md'),
        );
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function versionesMalFormadas(): iterable
    {
        $versiones = ['v0.3.0', '0.3', '0.3.0.1', '0.3.0-rc.1', '0.3.0+1', '00.3.0', '0.03.0', ' 0.3.0', '0.3.0 ', ''];
        foreach ($versiones as $version) {
            yield "«{$version}»" => [$version];
        }
    }

    #[DataProvider('versionesMalFormadas')]
    public function testRechazaUnaVersionMalFormada(string $version): void
    {
        $this->fallaSinTocarNada(['preparar', $version], 'la versión tiene que ser X.Y.Z');
    }

    public function testRechazaUnaVersionQueNoEsMayor(): void
    {
        $this->fallaSinTocarNada(['preparar', '0.2.0'], 'la versión 0.2.0 no es mayor que la actual, 0.2.0');
        $this->fallaSinTocarNada(['preparar', '0.1.9'], 'la versión 0.1.9 no es mayor que la actual, 0.2.0');
        $this->fallaSinTocarNada(['preparar', '0.1.10'], 'no es mayor');
    }

    public function testLaVersionSeComparaPorNumerosNoPorTexto(): void
    {
        [, $error, $codigo] = $this->correr(['preparar', '0.10.0', '--fecha', '2026-12-20']);

        self::assertSame(0, $codigo, $error);
    }

    public function testRechazaUnaVersionQueYaEstaEnElChangelog(): void
    {
        $changelog = str_replace('## 0.2.0 - 2026-12-09', '## 0.3.0 - 2026-12-09', self::CHANGELOG);
        $this->escribir('CHANGELOG.md', $changelog);

        $this->fallaSinTocarNada(['preparar', '0.3.0'], 'el CHANGELOG ya tiene la versión 0.3.0');
    }

    public function testRechazaUnChangelogSinSinPublicar(): void
    {
        $this->escribir('CHANGELOG.md', "# Registro\n\n## 0.2.0 - 2026-12-09\n\n- Lo anterior.\n");

        $this->fallaSinTocarNada(['preparar', '0.3.0'], 'el CHANGELOG no tiene la sección «## Sin publicar»');
    }

    public function testRechazaUnaSeccionSinPublicarVacia(): void
    {
        $this->escribir('CHANGELOG.md', "# Registro\n\n## Sin publicar\n\n\n## 0.2.0 - 2026-12-09\n\n- Antes.\n");

        $this->fallaSinTocarNada(['preparar', '0.3.0'], 'la sección «## Sin publicar» del CHANGELOG está vacía');
    }

    public function testRechazaUnaFechaQueNoExiste(): void
    {
        foreach (['2026-02-29', '2026-13-01', '20261220', 'hoy'] as $fecha) {
            $this->fallaSinTocarNada(['preparar', '0.3.0', '--fecha', $fecha], 'la fecha tiene que ser AAAA-MM-DD');
        }
    }

    public function testRechazaUnArchivoSinLaVersionActual(): void
    {
        $this->escribir(
            'tests/PedidoTest.php',
            str_replace("'enrolamiento-php/0.2.0'", "'enrolamiento-php/0.1.0'", $this->leer('tests/PedidoTest.php')),
        );

        $this->fallaSinTocarNada(['preparar', '0.3.0'], 'tests/PedidoTest.php tiene que traer una vez');
    }

    public function testSinVersionOConArgumentosDeMasSaleConDos(): void
    {
        $casos = [
            ['preparar'],
            ['preparar', '0.3.0', '0.4.0'],
            ['preparar', '0.3.0', '--fecha'],
            ['preparar', '--otra'],
        ];
        foreach ($casos as $argumentos) {
            [, $error, $codigo] = $this->correr($argumentos);

            self::assertSame(2, $codigo, implode(' ', $argumentos));
            self::assertStringContainsString('Uso:', $error);
        }
    }

    /**
     * Si un archivo más empieza a llevar la versión, archivosConVersion() tiene que nombrarlo: si no, `preparar` lo
     * dejaría atrás. Fuera de comentarios, la versión actual solo aparece en esos archivos (y en las pruebas de las
     * notas, que la usan de ejemplo).
     */
    public function testNingunOtroArchivoLlevaLaVersion(): void
    {
        $version = ClienteEnrolamiento::VERSION;
        $raiz = dirname(__DIR__);
        $extra = [];
        $saltados = [
            ...self::ARCHIVOS_CON_VERSION,
            'tests/ReleaseNotesTest.php',
            'tests/PrepararTest.php',
            'tools/release-notes.php',
        ];
        foreach (['src', 'tests', 'tools'] as $carpeta) {
            $archivos = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator("{$raiz}/{$carpeta}", \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($archivos as $archivo) {
                $ruta = str_replace('\\', '/', substr((string) $archivo, strlen($raiz) + 1));
                $saltado = in_array($ruta, $saltados, true) || str_contains($ruta, '/vendor/');
                if (!str_ends_with($ruta, '.php') || $saltado) {
                    continue;
                }
                foreach (preg_split('/\R/', (string) file_get_contents((string) $archivo)) ?: [] as $numero => $linea) {
                    $codigo = ltrim($linea);
                    // Un comentario (`//`, `/*`, `*`) puede nombrar una versión vieja que hoy es la actual.
                    if (str_starts_with($codigo, '/') || str_starts_with($codigo, '*')) {
                        continue;
                    }
                    if (preg_match('/(?<![\d.])' . preg_quote($version, '/') . '(?![\d.])/', $codigo) === 1) {
                        $extra[] = "{$ruta}:" . ($numero + 1);
                    }
                }
            }
        }
        foreach (['composer.json', 'README.md'] as $ruta) {
            if (str_contains((string) file_get_contents("{$raiz}/{$ruta}"), $version)) {
                $extra[] = $ruta;
            }
        }

        self::assertSame([], $extra);
    }

    /**
     * @param list<string> $argumentos
     */
    private function fallaSinTocarNada(array $argumentos, string $mensaje): void
    {
        $antes = $this->contenidos();

        [$salida, $error, $codigo] = $this->correr($argumentos);

        self::assertSame(1, $codigo, $error);
        self::assertSame('', $salida);
        self::assertStringContainsString($mensaje, $error);
        self::assertStringContainsString('No se cambió ningún archivo.', $error);
        self::assertSame($antes, $this->contenidos());
    }

    /**
     * @return array<string, string>
     */
    private function contenidos(): array
    {
        $contenidos = [];
        foreach ([...self::ARCHIVOS_CON_VERSION, 'CHANGELOG.md'] as $archivo) {
            $contenidos[$archivo] = $this->leer($archivo);
        }

        return $contenidos;
    }

    private function reemplazarEnLasPruebas(string $de, string $a): void
    {
        $this->escribir(
            'tests/ConstantesTest.php',
            str_replace("assertSame('{$de}',", "assertSame('{$a}',", $this->leer('tests/ConstantesTest.php')),
        );
        $this->escribir(
            'tests/PedidoTest.php',
            str_replace("'enrolamiento-php/{$de}'", "'enrolamiento-php/{$a}'", $this->leer('tests/PedidoTest.php')),
        );
    }

    private function leer(string $archivo): string
    {
        return (string) file_get_contents("{$this->raiz}/{$archivo}");
    }

    private function escribir(string $archivo, string $texto): void
    {
        file_put_contents("{$this->raiz}/{$archivo}", $texto);
    }

    /**
     * @param list<string> $argumentos
     *
     * @return array{0: string, 1: string, 2: int} La salida estándar, la de error y el código de salida.
     */
    private function correr(array $argumentos): array
    {
        if (($argumentos[0] ?? null) === 'preparar') {
            $argumentos = [...$argumentos, '--raiz', $this->raiz];
        }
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
