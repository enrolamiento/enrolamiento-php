<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use PHPUnit\Framework\TestCase;

/**
 * `tools/pull-contract.php` escribe el contrato byte a byte como `scripts/pull-contract.mjs` del SDK de Node. Se
 * prueba con `--from`, sin red.
 */
final class PullContractTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        $this->carpeta = sys_get_temp_dir() . '/enrolamiento-pull-' . bin2hex(random_bytes(6));
        mkdir($this->carpeta);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->carpeta . '/*') ?: [] as $archivo) {
            unlink($archivo);
        }
        rmdir($this->carpeta);
    }

    public function testReescribirElContratoCommiteadoNoCambiaNingunByte(): void
    {
        $contrato = __DIR__ . '/../contract/openapi.json';
        $salida = $this->carpeta . '/openapi.json';

        [$codigo] = $this->correr('--from', $contrato, '--out', $salida);

        self::assertSame(0, $codigo);
        self::assertSame(file_get_contents($contrato), file_get_contents($salida));
    }

    public function testOrdenaLasClavesConDosEspaciosYConservaLosObjetosVacios(): void
    {
        $entrada = $this->carpeta . '/entrada.json';
        $salida = $this->carpeta . '/salida.json';
        file_put_contents(
            $entrada,
            '{"openapi":"3.1.0","paths":{"/v1/b":{},"/v1/a":{"x":"ñ/é","200":[],"110":1,"33":2,"033":3,"1a":4}},'
                . '"info":{"version":"9.9.9"}}',
        );

        [$codigo] = $this->correr('--from', $entrada, '--out', $salida);

        // Como JSON.stringify: primero las claves que son índices de arreglo («33», «110», «200»), en orden
        // numérico; después las demás («033», «1a», «x»), ordenadas como texto.
        self::assertSame(0, $codigo);
        self::assertSame(
            "{\n  \"info\": {\n    \"version\": \"9.9.9\"\n  },\n  \"openapi\": \"3.1.0\",\n  \"paths\": {\n"
                . "    \"/v1/a\": {\n      \"33\": 2,\n      \"110\": 1,\n      \"200\": [],\n      \"033\": 3,\n"
                . "      \"1a\": 4,\n      \"x\": \"ñ/é\"\n    },\n    \"/v1/b\": {}\n  }\n}\n",
            file_get_contents($salida),
        );
    }

    public function testUnaRespuestaQueNoEsJsonDiceDeDondeVinoSinEscribir(): void
    {
        $entrada = $this->carpeta . '/entrada.html';
        $salida = $this->carpeta . '/salida.json';
        file_put_contents($entrada, '<html><body>403 Forbidden</body></html>');

        [$codigo, $error] = $this->correr('--from', $entrada, '--out', $salida);

        self::assertSame(1, $codigo);
        self::assertStringContainsString($entrada . ' no devolvió JSON (', $error);
        self::assertFileDoesNotExist($salida);
    }

    public function testNoDejaElArchivoTemporalYReemplazaElDestino(): void
    {
        $salida = $this->carpeta . '/openapi.json';
        file_put_contents($salida, 'contenido viejo');

        [$codigo] = $this->correr('--from', __DIR__ . '/../contract/openapi.json', '--out', $salida);

        self::assertSame(0, $codigo);
        self::assertSame(file_get_contents(__DIR__ . '/../contract/openapi.json'), file_get_contents($salida));
        self::assertFileDoesNotExist($salida . '.tmp');
    }

    public function testRechazaLoQueNoEsOpenApi31SinEscribir(): void
    {
        $entrada = $this->carpeta . '/entrada.json';
        $salida = $this->carpeta . '/salida.json';
        file_put_contents($entrada, '{"openapi":"3.0.3"}');

        [$codigo, $error] = $this->correr('--from', $entrada, '--out', $salida);

        self::assertSame(1, $codigo);
        self::assertStringContainsString('no es un contrato OpenAPI 3.1', $error);
        self::assertFileDoesNotExist($salida);
    }

    /** @return array{int, string} el código de salida y lo escrito en stderr */
    private function correr(string ...$args): array
    {
        $comando = [PHP_BINARY, __DIR__ . '/../tools/pull-contract.php', ...array_values($args)];
        $proceso = proc_open($comando, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
        self::assertIsResource($proceso);
        stream_get_contents($tuberias[1]);
        $error = (string) stream_get_contents($tuberias[2]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);

        return [proc_close($proceso), $error];
    }
}
