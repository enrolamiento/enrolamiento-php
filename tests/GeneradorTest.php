<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\Generated\Contrato;
use Enrolamiento\Generated\Operaciones;
use Enrolamiento\Interno\Operacion;
use PHPUnit\Framework\TestCase;

/**
 * El código que `tools/generate.php` escribe desde `contract/catalog.json` (guía 11).
 */
final class GeneradorTest extends TestCase
{
    public function testLaVersionDelContratoEsLaDelCatalogo(): void
    {
        self::assertSame('1.19.0', Contrato::VERSION_DEL_CONTRATO);
        self::assertSame('1.19.0', ClienteEnrolamiento::VERSION_DEL_CONTRATO);
    }

    public function testHayUnaOperacionPorCadaUnaDelCatalogo(): void
    {
        $todas = Operaciones::todas();

        self::assertCount(34, $todas);
        foreach ($todas as $id => $operacion) {
            self::assertInstanceOf(Operacion::class, $operacion);
            self::assertSame($id, $operacion->id);
        }
        self::assertSame($this->idsDelCatalogo(), array_keys($todas));
    }

    public function testCafDescargar(): void
    {
        $op = Operaciones::todas()['caf_v1_descargar'];

        self::assertSame('POST', $op->metodo);
        self::assertSame('/v1/caf/{rut}/descargar/{tipoDocumento}/{cantidad}', $op->ruta);
        self::assertSame(['rut', 'tipoDocumento', 'cantidad'], $op->enRuta);
        self::assertSame('query', $op->ambiente);
        self::assertTrue($op->ambienteObligatorio);
        self::assertFalse($op->idempotente);
        self::assertSame(['409', '429'], $op->reintentable['automatico']);
        self::assertSame(['caf'], $op->grupo);
        self::assertSame('descargar', $op->nombre);
        self::assertSame('plano', $op->cuerpo);
        self::assertSame(['Contrasenna', 'Data'], $op->enCuerpo);
    }

    public function testElAmbienteEnLaRuta(): void
    {
        self::assertSame('ruta', Operaciones::todas()['empresas_v1_permisos']->ambiente);
    }

    public function testLasCabecerasVanPorSuNombreEnElSdk(): void
    {
        self::assertSame('X-Consultar-Sii', Operaciones::todas()['caf_v1_descargar']->enCabecera['consultarSii']);
    }

    public function testLaQueryFija(): void
    {
        self::assertSame(['formato' => 'json'], Operaciones::todas()['respaldos_v1_descargar']->queryFija);
        self::assertSame([], Operaciones::todas()['caf_v1_descargar']->queryFija);
    }

    public function testCadaOperacionEsIgualALaDelCatalogo(): void
    {
        $catalogo = $this->catalogo();
        foreach ($catalogo['operaciones'] as $esperada) {
            $op = Operaciones::todas()[$esperada['id']];
            foreach (['grupo', 'nombre', 'metodo', 'ruta', 'enRuta', 'enQuery', 'enCabecera', 'enCuerpo', 'cuerpo',
                'idempotente', 'irreversible', 'ambiente', 'ambienteObligatorio', 'queryFija', 'reintentable'] as $campo) {
                self::assertSame($esperada[$campo], $op->{$campo}, $esperada['id'] . '.' . $campo);
            }
        }
    }

    public function testLoGeneradoLlevaElEncabezadoDeNoEditar(): void
    {
        foreach (['Operaciones.php', 'Contrato.php'] as $archivo) {
            $texto = (string) file_get_contents(__DIR__ . '/../src/Generated/' . $archivo);
            self::assertStringContainsString(
                'Generado por tools/generate.php desde contract/catalog.json. No editar a mano',
                $texto,
                $archivo,
            );
        }
    }

    public function testRegenerarNoDaDiferencias(): void
    {
        [$salida, $codigo] = $this->correrGenerador('--check');

        self::assertSame(0, $codigo, $salida);
    }

    public function testElCheckFallaSiLoGeneradoDifiere(): void
    {
        $archivo = __DIR__ . '/../src/Generated/Contrato.php';
        $original = (string) file_get_contents($archivo);
        try {
            file_put_contents($archivo, $original . "// cambio a mano\n");
            [$salida, $codigo] = $this->correrGenerador('--check');
        } finally {
            file_put_contents($archivo, $original);
        }

        self::assertSame(1, $codigo);
        self::assertStringContainsString('src/Generated/Contrato.php', $salida);
    }

    public function testElCheckFallaConUnArchivoQueElGeneradorNoEscribe(): void
    {
        $sobrante = __DIR__ . '/../src/Generated/Sobrante.php';
        try {
            file_put_contents($sobrante, "<?php\n");
            [$salida, $codigo] = $this->correrGenerador('--check');
        } finally {
            unlink($sobrante);
        }

        self::assertSame(1, $codigo);
        self::assertStringContainsString('src/Generated/Sobrante.php', $salida);
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function correrGenerador(string ...$argumentos): array
    {
        $comando = array_merge([PHP_BINARY, __DIR__ . '/../tools/generate.php'], $argumentos);
        $proceso = proc_open($comando, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
        self::assertIsResource($proceso);
        $salida = (string) stream_get_contents($tuberias[1]) . (string) stream_get_contents($tuberias[2]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);

        return [$salida, proc_close($proceso)];
    }

    /**
     * @return list<string>
     */
    private function idsDelCatalogo(): array
    {
        return array_map(static fn (array $op): string => $op['id'], $this->catalogo()['operaciones']);
    }

    /**
     * @return array{operaciones: list<array<string,mixed>>}
     */
    private function catalogo(): array
    {
        /** @var array{operaciones: list<array<string,mixed>>} */
        return json_decode((string) file_get_contents(__DIR__ . '/../contract/catalog.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
