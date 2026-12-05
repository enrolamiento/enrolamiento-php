<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\Generated\Enums\Ambiente;
use Enrolamiento\Generated\Enums\EstadoCertificacion;
use Enrolamiento\Generated\Enums\EtapaCertificacion;
use Enrolamiento\Generated\Enums\Set;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Las clases de constantes que `tools/generate.php` escribe por cada enum del catálogo (decisión 4 del spec): enteros,
 * no `enum` nativo, para que un valor nuevo de la API no rompa al integrador.
 */
final class EnumsTest extends TestCase
{
    private const ESPACIO = 'Enrolamiento\\Generated\\Enums\\';

    public function testHaySieteClasesUnaPorEnumDelCatalogo(): void
    {
        $clases = $this->clasesGeneradas();

        self::assertSame(
            ['Ambiente', 'ClasificacionError', 'EstadoCertificacion', 'EtapaCertificacion', 'PasoCertificacion',
                'ReiniciarProceso', 'Set'],
            $clases,
        );
        self::assertSame(array_column($this->catalogo()['enums'], 'nombre'), $clases);
    }

    public function testCadaConstanteTieneElNombreYElValorDelCatalogo(): void
    {
        foreach ($this->catalogo()['enums'] as $enum) {
            $clase = self::clase($enum['nombre']);
            $esperadas = [];
            foreach ($enum['valores'] as $valor) {
                self::assertIsInt($valor['valor']);
                $esperadas[self::constante($valor['nombre'])] = $valor['valor'];
            }

            self::assertSame($esperadas, $clase->getConstants(), $enum['nombre']);
        }
    }

    public function testLosNombresVanEnMayusculasConGuionBajo(): void
    {
        self::assertSame(0, Ambiente::HOMOLOGACION);
        self::assertSame(1, Ambiente::PRODUCCION);
        self::assertSame(1, EstadoCertificacion::EN_PROGRESO);
        self::assertSame(2, EstadoCertificacion::COMPLETADA);
        self::assertSame(0, EtapaCertificacion::VERIFICACION_SII);
        self::assertSame(2, EtapaCertificacion::CONFIGURACION_SII);
        self::assertSame(33, Set::SET_BASICO);
        self::assertSame(110, Set::SET_EXPORTACION);
    }

    public function testCadaClaseEsFinalNoSeInstanciaYLlevaSusDescripciones(): void
    {
        foreach ($this->catalogo()['enums'] as $enum) {
            $clase = self::clase($enum['nombre']);

            self::assertTrue($clase->isFinal(), $enum['nombre']);
            self::assertFalse($clase->isInstantiable(), $enum['nombre']);
            self::assertSame([], $clase->getProperties(), $enum['nombre']);
            $doc = (string) $clase->getDocComment();
            if ($enum['descripcion'] !== null) {
                self::assertStringContainsString($enum['descripcion'], $doc, $enum['nombre']);
            }
            foreach ($enum['valores'] as $valor) {
                $constante = $clase->getReflectionConstant(self::constante($valor['nombre']));
                self::assertNotFalse($constante);
                self::assertTrue($constante->isPublic());
                if ($valor['descripcion'] !== null) {
                    self::assertStringContainsString($valor['descripcion'], (string) $constante->getDocComment());
                }
            }
        }
    }

    public function testCadaArchivoLlevaElEncabezadoDeNoEditar(): void
    {
        foreach ($this->clasesGeneradas() as $clase) {
            $texto = (string) file_get_contents(__DIR__ . "/../src/Generated/Enums/$clase.php");
            self::assertStringContainsString(
                'Generado por tools/generate.php desde contract/catalog.json. No editar a mano',
                $texto,
                $clase,
            );
        }
    }

    /**
     * @return ReflectionClass<object>
     */
    private static function clase(string $nombre): ReflectionClass
    {
        $completo = self::ESPACIO . $nombre;
        if (!class_exists($completo)) {
            self::fail("No existe la clase $completo.");
        }

        return new ReflectionClass($completo);
    }

    /**
     * `EnProgreso` → `EN_PROGRESO`, `VerificacionSII` → `VERIFICACION_SII` (PSR-1: constantes en mayúsculas con `_`).
     */
    private static function constante(string $nombre): string
    {
        return strtoupper((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '_', $nombre));
    }

    /**
     * @return list<string>
     */
    private function clasesGeneradas(): array
    {
        $archivos = glob(__DIR__ . '/../src/Generated/Enums/*.php');
        self::assertIsArray($archivos);
        $clases = array_map(static fn (string $ruta): string => basename($ruta, '.php'), $archivos);
        sort($clases, SORT_STRING);

        return $clases;
    }

    /**
     * @return array{enums: list<array{nombre: string, descripcion: string|null,
     *     valores: list<array{nombre: string, valor: mixed, descripcion: string|null}>}>}
     */
    private function catalogo(): array
    {
        /** @var array{enums: list<array{nombre: string, descripcion: string|null, valores: list<array{nombre: string, valor: mixed, descripcion: string|null}>}>} */
        return json_decode((string) file_get_contents(__DIR__ . '/../contract/catalog.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
