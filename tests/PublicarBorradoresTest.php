<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use PHPUnit\Framework\TestCase;

/**
 * tools/publicar-borradores.php: qué borradores de GitHub Release publica el flujo `Publish drafts`
 * (.github/workflows/publicar-borradores.yml). Sin red: las releases, Packagist y las etiquetas llegan en archivos.
 */
final class PublicarBorradoresTest extends TestCase
{
    private const SHA = 'be1e599d8649c93bbc3f014d26542e9cd6851338';

    /** @var list<string> */
    private array $archivos = [];

    protected function tearDown(): void
    {
        foreach ($this->archivos as $archivo) {
            @unlink($archivo);
        }
    }

    public function testSinBorradoresNoPublicaNadaNiLeePackagist(): void
    {
        [$salida, $error, $codigo] = $this->correr(
            [self::release('v7.2.0', borrador: false), self::release('v7.1.2', borrador: false)],
            'esto no es JSON y no se lee',
            [],
        );

        self::assertSame(0, $codigo, $error);
        self::assertSame('', $salida);
        self::assertStringContainsString('No hay borradores.', $error);
    }

    public function testUnaListaVaciaTampocoPublicaNada(): void
    {
        [$salida, , $codigo] = $this->correr([], 'no se lee', []);

        self::assertSame(0, $codigo);
        self::assertSame('', $salida);
    }

    public function testPublicaElBorradorQuePackagistListaYCuyaEtiquetaExiste(): void
    {
        [$salida, $error, $codigo] = $this->correr(
            [self::release('v7.3.0'), self::release('v7.2.0', borrador: false)],
            self::packagist('v7.3.0', 'v7.2.0'),
            ['v7.3.0', 'v7.2.0'],
        );

        self::assertSame(0, $codigo, $error);
        self::assertSame("v7.3.0\n", $salida);
        self::assertStringContainsString('v7.3.0: Packagist ya la lista y la etiqueta existe; se publica.', $error);
    }

    public function testDejaElBorradorQuePackagistTodaviaNoLista(): void
    {
        [$salida, $error, $codigo] = $this->correr([self::release('v7.3.0')], self::packagist('v7.2.0'), ['v7.3.0']);

        self::assertSame(0, $codigo, $error);
        self::assertSame('', $salida);
        self::assertStringContainsString('v7.3.0: queda como borrador, Packagist todavía no la lista.', $error);
    }

    public function testDejaElBorradorSinEtiqueta(): void
    {
        [$salida, $error, $codigo] = $this->correr([self::release('v7.3.0')], self::packagist('v7.3.0'), ['v7.2.0']);

        self::assertSame(0, $codigo, $error);
        self::assertSame('', $salida);
        self::assertStringContainsString('la etiqueta no existe en el repositorio', $error);
    }

    public function testDejaElBorradorCuyaEtiquetaNoEsUnaVersion(): void
    {
        foreach (['7.3.0', 'v7.3', 'v7.3.0-rc.1', 'v00.3.0', 'notas', 'v7.3.0 '] as $etiqueta) {
            [$salida, $error, $codigo] = $this->correr(
                [self::release($etiqueta)],
                self::packagist($etiqueta),
                [$etiqueta],
            );

            self::assertSame(0, $codigo, $etiqueta);
            self::assertSame('', $salida, $etiqueta);
            self::assertStringContainsString('su etiqueta no es vX.Y.Z', $error, $etiqueta);
        }
    }

    public function testDejaElBorradorConOtroTitulo(): void
    {
        [$salida, $error, $codigo] = $this->correr(
            [['tagName' => 'v7.3.0', 'name' => 'Versión 7.3.0', 'isDraft' => true]],
            self::packagist('v7.3.0'),
            ['v7.3.0'],
        );

        self::assertSame(0, $codigo, $error);
        self::assertSame('', $salida);
        self::assertStringContainsString('su título no es v7.3.0', $error);
    }

    public function testLaVersionDePackagistSeComparaConLaV(): void
    {
        [$salida, , $codigo] = $this->correr([self::release('v7.3.0')], self::packagist('7.3.0'), ['v7.3.0']);

        self::assertSame(0, $codigo);
        self::assertSame('', $salida);
    }

    public function testVariosBorradoresEnElOrdenDeLaLista(): void
    {
        [$salida, $error, $codigo] = $this->correr(
            [self::release('v7.4.0'), self::release('v7.3.1'), self::release('v7.3.0')],
            self::packagist('v7.3.1', 'v7.3.0'),
            ['v7.4.0', 'v7.3.1', 'v7.3.0'],
        );

        self::assertSame(0, $codigo, $error);
        self::assertSame("v7.3.1\nv7.3.0\n", $salida);
        self::assertStringContainsString('v7.4.0: queda como borrador', $error);
    }

    public function testLeeElFormatoMinificadoDePackagist(): void
    {
        // En p2, cada versión repite solo los campos que cambian; `version` cambia siempre.
        $packagist = json_encode([
            'minified' => 'composer/2.0',
            'packages' => ['enrolamiento/enrolamiento' => [
                ['name' => 'enrolamiento/enrolamiento', 'version' => 'v7.3.0', 'version_normalized' => '7.3.7.0'],
                ['version' => 'v7.2.0', 'version_normalized' => '7.2.7.0'],
            ]],
            'security-advisories' => [],
        ], JSON_THROW_ON_ERROR);

        [$salida, , $codigo] = $this->correr([self::release('v7.2.0')], $packagist, ['v7.2.0']);

        self::assertSame(0, $codigo);
        self::assertSame("v7.2.0\n", $salida);
    }

    public function testLasEtiquetasSonLasDeGitLsRemote(): void
    {
        $etiquetas = self::SHA . "\trefs/tags/v7.3.0x\n" . self::SHA . "\trefs/tags/v7.3.0^{}\n"
            . self::SHA . "\trefs/heads/v7.3.0\nv7.3.0\n";

        $releases = [self::release('v7.3.0')];
        [$salida, $error, $codigo] = $this->correrConEtiquetas($releases, self::packagist('v7.3.0'), $etiquetas);

        self::assertSame(0, $codigo, $error);
        self::assertSame('', $salida);
        self::assertStringContainsString('la etiqueta no existe', $error);

        [$salida, , $codigo] = $this->correrConEtiquetas(
            [self::release('v7.3.0')],
            self::packagist('v7.3.0'),
            str_replace("\n", "\r\n", $etiquetas) . self::SHA . "\trefs/tags/v7.3.0\r\n",
        );
        self::assertSame(0, $codigo);
        self::assertSame("v7.3.0\n", $salida);
    }

    public function testUnPackagistSinElPaqueteSaleConDos(): void
    {
        foreach (['no es JSON', '{"packages":{}}', '{"packages":{"otro/paquete":[]}}', '[]'] as $packagist) {
            [$salida, $error, $codigo] = $this->correr([self::release('v7.3.0')], $packagist, ['v7.3.0']);

            self::assertSame(2, $codigo, $packagist);
            self::assertSame('', $salida);
            self::assertStringContainsString('no trae el paquete enrolamiento/enrolamiento', $error);
        }
    }

    public function testUnaListaDeReleasesMalFormadaSaleConDos(): void
    {
        $casos = ['no es JSON', '{"tagName":"v7.3.0"}', '[{"tagName":"v7.3.0","name":"v7.3.0"}]', '[1]'];
        foreach ($casos as $releases) {
            [$salida, , $codigo] = $this->correrConTexto($releases, self::packagist('v7.3.0'), '');

            self::assertSame(2, $codigo, $releases);
            self::assertSame('', $salida);
        }
    }

    public function testArgumentosOArchivosQueFaltanSalenConDos(): void
    {
        [, $error, $codigo] = $this->proceso(['solo-uno.json']);
        self::assertSame(2, $codigo);
        self::assertStringContainsString('Uso:', $error);

        $falta = sys_get_temp_dir() . '/no-existe-' . bin2hex(random_bytes(6));
        [, $error, $codigo] = $this->proceso([$falta, $falta, $falta]);
        self::assertSame(2, $codigo);
        self::assertStringContainsString('no se pudo leer', $error);
    }

    /**
     * @return array{tagName: string, name: string, isDraft: bool}
     */
    private static function release(string $etiqueta, bool $borrador = true): array
    {
        return ['tagName' => $etiqueta, 'name' => $etiqueta, 'isDraft' => $borrador];
    }

    private static function packagist(string ...$versiones): string
    {
        $lista = array_map(static fn (string $version): array => ['version' => $version], $versiones);

        return json_encode(
            ['minified' => 'composer/2.0', 'packages' => ['enrolamiento/enrolamiento' => $lista]],
            JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @param list<array<string, mixed>> $releases
     * @param list<string>               $etiquetas
     *
     * @return array{0: string, 1: string, 2: int}
     */
    private function correr(array $releases, string $packagist, array $etiquetas): array
    {
        $texto = implode('', array_map(static fn (string $e): string => self::SHA . "\trefs/tags/{$e}\n", $etiquetas));

        return $this->correrConEtiquetas($releases, $packagist, $texto);
    }

    /**
     * @param list<array<string, mixed>> $releases
     *
     * @return array{0: string, 1: string, 2: int}
     */
    private function correrConEtiquetas(array $releases, string $packagist, string $etiquetas): array
    {
        return $this->correrConTexto(json_encode($releases, JSON_THROW_ON_ERROR), $packagist, $etiquetas);
    }

    /**
     * @return array{0: string, 1: string, 2: int}
     */
    private function correrConTexto(string $releases, string $packagist, string $etiquetas): array
    {
        return $this->proceso([$this->archivo($releases), $this->archivo($packagist), $this->archivo($etiquetas)]);
    }

    private function archivo(string $texto): string
    {
        $archivo = (string) tempnam(sys_get_temp_dir(), 'enrolamiento-borradores-');
        file_put_contents($archivo, $texto);
        $this->archivos[] = $archivo;

        return $archivo;
    }

    /**
     * @param list<string> $argumentos
     *
     * @return array{0: string, 1: string, 2: int} La salida estándar, la de error y el código de salida.
     */
    private function proceso(array $argumentos): array
    {
        $comando = [PHP_BINARY, __DIR__ . '/../tools/publicar-borradores.php', ...$argumentos];
        $proceso = proc_open($comando, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
        self::assertIsResource($proceso);
        $salida = (string) stream_get_contents($tuberias[1]);
        $error = (string) stream_get_contents($tuberias[2]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);

        return [$salida, $error, proc_close($proceso)];
    }
}
