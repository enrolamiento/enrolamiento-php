<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\Generated\Contrato;
use Enrolamiento\Generated\Operaciones;
use Enrolamiento\Interno\Operacion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * El código que `tools/generate.php` escribe desde `contract/catalog.json` (guía 11).
 */
final class GeneradorTest extends TestCase
{
    /** @var list<string> Las carpetas temporales de la prueba; tearDown las borra. */
    private array $temporales = [];

    protected function tearDown(): void
    {
        foreach ($this->temporales as $carpeta) {
            $this->borrar($carpeta);
        }
        $this->temporales = [];
    }

    public function testLaVersionDelContratoEsLaDelCatalogo(): void
    {
        self::assertSame('1.20.0', Contrato::VERSION_DEL_CONTRATO);
        self::assertSame('1.20.0', ClienteEnrolamiento::VERSION_DEL_CONTRATO);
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
        $archivos = $this->archivosPhp(__DIR__ . '/../src/Generated');
        self::assertContains('Operaciones.php', $archivos);
        self::assertContains('Contrato.php', $archivos);
        self::assertContains('Enums/Ambiente.php', $archivos);
        foreach ($archivos as $archivo) {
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

    public function testGenerarEnOtraCarpetaDaLosMismosBytesQueLoCommiteado(): void
    {
        $carpeta = $this->carpetaTemporal();

        [$salida, $codigo] = $this->correrGenerador('--salida=' . $carpeta);

        self::assertSame(0, $codigo, $salida);
        $commiteados = $this->archivosPhp(__DIR__ . '/../src/Generated');
        self::assertSame($commiteados, $this->archivosPhp($carpeta));
        foreach ($commiteados as $archivo) {
            self::assertFileEquals(__DIR__ . '/../src/Generated/' . $archivo, $carpeta . '/' . $archivo, $archivo);
        }
    }

    public function testElCheckFallaSiLoGeneradoDifiere(): void
    {
        $carpeta = $this->copiaDeLoGenerado();
        file_put_contents($carpeta . '/Enums/Set.php', "// cambio a mano\n", FILE_APPEND);

        [$salida, $codigo] = $this->correrGenerador('--check', '--salida=' . $carpeta);

        self::assertSame(1, $codigo, $salida);
        self::assertStringContainsString($carpeta . '/Enums/Set.php', $salida);
        self::assertStringNotContainsString('Contrato.php', $salida);
    }

    public function testElCheckFallaConUnArchivoQueElGeneradorNoEscribe(): void
    {
        $carpeta = $this->copiaDeLoGenerado();
        file_put_contents($carpeta . '/Sobrante.php', "<?php\n");

        [$salida, $codigo] = $this->correrGenerador('--check', '--salida=' . $carpeta);

        self::assertSame(1, $codigo, $salida);
        self::assertStringContainsString($carpeta . '/Sobrante.php', $salida);
        self::assertFileExists($carpeta . '/Sobrante.php');
    }

    public function testGenerarArreglaLoQueDifiereYBorraLoQueSobra(): void
    {
        $carpeta = $this->copiaDeLoGenerado();
        file_put_contents($carpeta . '/Contrato.php', "// cambio a mano\n", FILE_APPEND);
        file_put_contents($carpeta . '/Enums/Sobrante.php', "<?php\n");

        [$salida, $codigo] = $this->correrGenerador('--salida=' . $carpeta);

        self::assertSame(0, $codigo, $salida);
        self::assertFileEquals(__DIR__ . '/../src/Generated/Contrato.php', $carpeta . '/Contrato.php');
        self::assertFileDoesNotExist($carpeta . '/Enums/Sobrante.php');
        [$salida, $codigo] = $this->correrGenerador('--check', '--salida=' . $carpeta);
        self::assertSame(0, $codigo, $salida);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function versionesInvalidas(): iterable
    {
        yield 'cierra el comentario' => ['1.19.0 */ echo 1; /*'];
        yield 'salto de línea' => ["1.19.0\n"];
        yield 'comilla' => ["1.19.0'"];
        yield 'sin parche' => ['1.19'];
        yield 'con v' => ['v1.19.0'];
        yield 'vacía' => [''];
    }

    #[DataProvider('versionesInvalidas')]
    public function testUnaVersionDelContratoQueNoEsSemverSaleConDos(string $version): void
    {
        $catalogo = $this->catalogo();
        $catalogo['versionDelContrato'] = $version;
        $carpeta = $this->carpetaTemporal();

        [$salida, $codigo] = $this->correrConCatalogo($catalogo, $carpeta);

        self::assertSame(2, $codigo, $salida);
        self::assertStringContainsString('versionDelContrato', $salida);
        self::assertSame([], $this->archivosPhp($carpeta));
    }

    public function testUnaVersionConPrereleaseSeAcepta(): void
    {
        $catalogo = $this->catalogo();
        $catalogo['versionDelContrato'] = '2.0.0-rc.1';
        $carpeta = $this->carpetaTemporal();

        [$salida, $codigo] = $this->correrConCatalogo($catalogo, $carpeta);

        self::assertSame(0, $codigo, $salida);
        self::assertStringContainsString("VERSION_DEL_CONTRATO = '2.0.0-rc.1';", (string) file_get_contents($carpeta . '/Contrato.php'));
    }

    public function testUnEnumConNombreReservadoLlevaElSufijoEnum(): void
    {
        $catalogo = $this->catalogo();
        $catalogo['enums'][] = ['nombre' => 'List', 'descripcion' => null, 'valores' => [
            ['nombre' => 'Uno', 'valor' => 1, 'descripcion' => null],
        ]];
        $carpeta = $this->carpetaTemporal();

        [$salida, $codigo] = $this->correrConCatalogo($catalogo, $carpeta);

        self::assertSame(0, $codigo, $salida);
        self::assertFileDoesNotExist($carpeta . '/Enums/List.php');
        $texto = (string) file_get_contents($carpeta . '/Enums/ListEnum.php');
        self::assertStringContainsString('final class ListEnum', $texto);
        self::assertStringContainsString('public const UNO = 1;', $texto);
        $this->assertPhpValido($carpeta . '/Enums/ListEnum.php');
    }

    public function testLasDescripcionesNoCierranElComentario(): void
    {
        $catalogo = $this->catalogo();
        $catalogo['enums'][] = ['nombre' => 'Peligroso', 'descripcion' => "Uno */ echo 'x'; /*\nDos", 'valores' => [
            ['nombre' => 'Valor', 'valor' => 7, 'descripcion' => "Tres */ exit(9);\r\nCuatro"],
        ]];
        $carpeta = $this->carpetaTemporal();

        [$salida, $codigo] = $this->correrConCatalogo($catalogo, $carpeta);

        self::assertSame(0, $codigo, $salida);
        $archivo = $carpeta . '/Enums/Peligroso.php';
        $this->assertPhpValido($archivo);
        $texto = (string) file_get_contents($archivo);
        self::assertStringContainsString(" * Uno *\\/ echo 'x'; /*\n * Dos\n", $texto);
        self::assertStringContainsString("     * Tres *\\/ exit(9);\n     * Cuatro\n", $texto);
        self::assertSame(1, substr_count($texto, 'public const '));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function enumsInvalidos(): iterable
    {
        $valor = ['nombre' => 'Uno', 'valor' => 1, 'descripcion' => null];
        yield 'nombre que no es identificador' => [['nombre' => 'Mal-Nombre', 'descripcion' => null, 'valores' => [$valor]], 'Mal-Nombre'];
        yield 'valor que no es entero' => [['nombre' => 'Texto', 'descripcion' => null, 'valores' => [
            ['nombre' => 'Uno', 'valor' => 'uno', 'descripcion' => null],
        ]], 'Texto'];
        yield 'dos valores con la misma constante' => [['nombre' => 'Doble', 'descripcion' => null, 'valores' => [
            ['nombre' => 'EnProgreso', 'valor' => 1, 'descripcion' => null],
            ['nombre' => 'En_Progreso', 'valor' => 2, 'descripcion' => null],
        ]], 'EN_PROGRESO'];
        yield 'constante class' => [['nombre' => 'Clase', 'descripcion' => null, 'valores' => [
            ['nombre' => 'Class', 'valor' => 1, 'descripcion' => null],
        ]], 'CLASS'];
        yield 'descripción que no es texto' => [['nombre' => 'Desc', 'descripcion' => 3, 'valores' => [$valor]], 'Desc'];
        yield 'nombre repetido sin distinguir mayúsculas' => [['nombre' => 'ambiente', 'descripcion' => null, 'valores' => [$valor]], 'ambiente'];
    }

    /**
     * @param array<string, mixed> $enum
     */
    #[DataProvider('enumsInvalidos')]
    public function testUnEnumInvalidoSaleConDos(array $enum, string $mencion): void
    {
        $catalogo = $this->catalogo();
        $catalogo['enums'][] = $enum;
        $carpeta = $this->carpetaTemporal();

        [$salida, $codigo] = $this->correrConCatalogo($catalogo, $carpeta);

        self::assertSame(2, $codigo, $salida);
        self::assertStringContainsString($mencion, $salida);
        self::assertSame([], $this->archivosPhp($carpeta));
    }

    public function testUnaConstanteMagicaComoNombreDeEnumLlevaElSufijo(): void
    {
        $catalogo = $this->catalogo();
        $catalogo['enums'][] = ['nombre' => '__DIR__', 'descripcion' => null, 'valores' => [
            ['nombre' => 'Uno', 'valor' => 1, 'descripcion' => null],
        ]];
        $carpeta = $this->carpetaTemporal();

        [$salida, $codigo] = $this->correrConCatalogo($catalogo, $carpeta);

        self::assertSame(0, $codigo, $salida);
        $this->assertPhpValido($carpeta . '/Enums/__DIR__Enum.php');
    }

    public function testGeneraUnaClasePorGrupoYElRasgoDelCliente(): void
    {
        $esperados = ['Caf', 'Certificaciones', 'CertificacionesV1', 'CertificacionesV2', 'Certificados', 'Empresas',
            'Portabilidad', 'Respaldos'];
        $archivos = array_values(array_filter(
            $this->archivosPhp(__DIR__ . '/../src/Generated'),
            static fn (string $archivo): bool => str_starts_with($archivo, 'Grupos/'),
        ));

        self::assertSame(array_map(static fn (string $c): string => "Grupos/$c.php", $esperados), $archivos);
        self::assertFileExists(__DIR__ . '/../src/Generated/GruposDelCliente.php');
    }

    public function testElTextoDelCatalogoNoRompeNiInyectaEnElMetodo(): void
    {
        $catalogo = $this->catalogo();
        $op = $this->operacion($catalogo, 'certificaciones_v1_stats');
        $op['id'] = 'otros_v1_peligro';
        $op['grupo'] = ['otros'];
        $op['nombre'] = 'peligro';
        $op['resumen'] = "Uno */ exit(9); /*\n@deprecated usar otro";
        $catalogo['operaciones'][] = $op;
        $carpeta = $this->carpetaTemporal();

        [$salida, $codigo] = $this->correrConCatalogo($catalogo, $carpeta);

        self::assertSame(0, $codigo, $salida);
        $archivo = $carpeta . '/Grupos/Otros.php';
        $this->assertPhpValido($archivo);
        $texto = (string) file_get_contents($archivo);
        self::assertStringContainsString("     * Uno *\\/ exit(9); /*\n     * \\@deprecated usar otro\n", $texto);
        self::assertStringNotContainsString('* @deprecated', $texto);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function nombresQueChocan(): iterable
    {
        yield 'método con palabra reservada' => [['grupo' => ['caf'], 'nombre' => 'list'], 'list'];
        yield 'método con palabra reservada tras juntar' => [['grupo' => ['caf'], 'nombre' => 'func.tion'], 'funcTion'];
        yield 'método repetido en el grupo' => [['grupo' => ['caf'], 'nombre' => 'descargar'], 'descargar'];
        yield 'método que da el mismo nombre' => [['grupo' => ['caf'], 'nombre' => 'anulacion.masiva_anular'], 'anulacionMasivaAnular'];
        yield 'grupo con palabra reservada' => [['grupo' => ['class'], 'nombre' => 'uno'], 'class'];
        yield 'grupo que choca con un método del cliente' => [['grupo' => ['llamar_json'], 'nombre' => 'uno'], 'llamarJson'];
        yield 'grupo que choca con paraPruebas' => [['grupo' => ['paraPruebas'], 'nombre' => 'uno'], 'paraPruebas'];
        yield 'grupo que choca con una propiedad del cliente' => [['grupo' => ['transporte'], 'nombre' => 'uno'], 'transporte'];
        yield 'subgrupo que choca con un método del grupo' => [['grupo' => ['caf', 'descargar'], 'nombre' => 'uno'], 'descargar'];
        yield 'grupo que no es identificador' => [['grupo' => ['caf-v2'], 'nombre' => 'uno'], 'caf-v2'];
        yield 'nombre que no es identificador' => [['grupo' => ['caf'], 'nombre' => 'uno-dos'], 'uno-dos'];
        yield 'dos grupos con la misma clase' => [['grupo' => ['certificaciones_v1'], 'nombre' => 'uno'], 'CertificacionesV1'];
        // Los archivos generados importan estos nombres: una clase de grupo que se llame igual no compilaría.
        yield 'clase de grupo como ClienteEnrolamiento' => [['grupo' => ['cliente_enrolamiento'], 'nombre' => 'uno'], 'ClienteEnrolamiento'];
        yield 'clase de grupo como EnrolamientoError' => [['grupo' => ['enrolamiento_error'], 'nombre' => 'uno'], 'EnrolamientoError'];
        yield 'clase de grupo como GruposDelCliente' => [['grupo' => ['grupos_del_cliente'], 'nombre' => 'uno'], 'GruposDelCliente'];
        yield 'subgrupo cuya clase es ClienteEnrolamiento' => [['grupo' => ['cliente', 'enrolamiento'], 'nombre' => 'uno'], 'ClienteEnrolamiento'];
    }

    /**
     * @param array{grupo: list<string>, nombre: string} $cambio
     */
    #[DataProvider('nombresQueChocan')]
    public function testUnNombreQueChocaSaleConDosYLoNombra(array $cambio, string $mencion): void
    {
        $catalogo = $this->catalogo();
        $op = $this->operacion($catalogo, 'certificaciones_v1_stats');
        $op['id'] = 'nueva_v1_operacion';
        $op['grupo'] = $cambio['grupo'];
        $op['nombre'] = $cambio['nombre'];
        $catalogo['operaciones'][] = $op;
        $carpeta = $this->carpetaTemporal();

        [$salida, $codigo] = $this->correrConCatalogo($catalogo, $carpeta);

        self::assertSame(2, $codigo, $salida);
        self::assertStringContainsString($mencion, $salida);
        self::assertSame([], $this->archivosPhp($carpeta));
    }

    /**
     * La lista de miembros del cliente que usa el generador está al día: todo método o propiedad que el cliente
     * declara (fuera de los grupos) está en ella.
     */
    public function testElGeneradorConoceTodosLosMiembrosDelCliente(): void
    {
        $fuente = (string) file_get_contents(__DIR__ . '/../tools/generate.php');
        self::assertSame(1, preg_match('/const MIEMBROS_DEL_CLIENTE = \[(.*?)\];/s', $fuente, $coincidencia));
        preg_match_all("/'([^']+)'/", $coincidencia[1], $nombres);
        $conocidos = array_map('strtolower', $nombres[1]);

        $cliente = new \ReflectionClass(ClienteEnrolamiento::class);
        $grupos = new \ReflectionClass(\Enrolamiento\Generated\GruposDelCliente::class);
        $deLosGrupos = array_merge(
            array_map(static fn (\ReflectionProperty $p): string => $p->getName(), $grupos->getProperties()),
            array_map(static fn (\ReflectionMethod $m): string => $m->getName(), $grupos->getMethods()),
        );
        $propios = array_merge(
            array_map(static fn (\ReflectionProperty $p): string => $p->getName(), $cliente->getProperties()),
            array_map(static fn (\ReflectionMethod $m): string => $m->getName(), $cliente->getMethods()),
        );
        foreach (array_diff($propios, $deLosGrupos) as $nombre) {
            self::assertContains(strtolower($nombre), $conocidos, "Falta «{$nombre}» en MIEMBROS_DEL_CLIENTE.");
        }
        foreach ($grupos->getMethods() as $metodo) {
            self::assertContains(strtolower($metodo->getName()), $conocidos, 'El método del rasgo también.');
        }
    }

    public function testUnArgumentoDesconocidoSaleConDos(): void
    {
        [$salida, $codigo] = $this->correrGenerador('--salida');

        self::assertSame(2, $codigo, $salida);
        self::assertStringContainsString('Uso:', $salida);
    }

    private function carpetaTemporal(): string
    {
        $carpeta = sys_get_temp_dir() . '/enrolamiento-generador-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($carpeta, 0777, true));
        $this->temporales[] = $carpeta;

        return $carpeta;
    }

    private function copiaDeLoGenerado(): string
    {
        $carpeta = $this->carpetaTemporal();
        foreach ($this->archivosPhp(__DIR__ . '/../src/Generated') as $archivo) {
            $destino = $carpeta . '/' . $archivo;
            if (!is_dir(dirname($destino))) {
                mkdir(dirname($destino), 0777, true);
            }
            self::assertTrue(copy(__DIR__ . '/../src/Generated/' . $archivo, $destino));
        }

        return $carpeta;
    }

    private function borrar(string $ruta): void
    {
        if (is_dir($ruta) && !is_link($ruta)) {
            foreach ((array) scandir($ruta) as $nombre) {
                if ($nombre !== '.' && $nombre !== '..') {
                    $this->borrar($ruta . '/' . $nombre);
                }
            }
            rmdir($ruta);
        } elseif (file_exists($ruta) || is_link($ruta)) {
            unlink($ruta);
        }
    }

    /**
     * @return list<string> Los .php bajo la carpeta, relativos a ella, con `/` como separador (en Windows,
     *     getPathname() trae barras invertidas), ordenados después de normalizar, como archivosPhp() de
     *     tools/generate.php.
     */
    private function archivosPhp(string $carpeta): array
    {
        $archivos = [];
        $iterador = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($carpeta, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterador as $archivo) {
            if ($archivo instanceof \SplFileInfo && $archivo->isFile() && $archivo->getExtension() === 'php') {
                $archivos[] = str_replace('\\', '/', substr($archivo->getPathname(), strlen($carpeta) + 1));
            }
        }
        sort($archivos, SORT_STRING);

        return $archivos;
    }

    private function assertPhpValido(string $archivo): void
    {
        $proceso = proc_open([PHP_BINARY, '-l', $archivo], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
        self::assertIsResource($proceso);
        $salida = (string) stream_get_contents($tuberias[1]) . (string) stream_get_contents($tuberias[2]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);

        self::assertSame(0, proc_close($proceso), $salida);
    }

    /**
     * @param array<string, mixed> $catalogo
     *
     * @return array{0: string, 1: int}
     */
    private function correrConCatalogo(array $catalogo, string $salida): array
    {
        $ruta = $this->carpetaTemporal() . '/catalog.json';
        file_put_contents($ruta, json_encode($catalogo, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $this->correrGenerador('--catalogo=' . $ruta, '--salida=' . $salida);
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function correrGenerador(string ...$argumentos): array
    {
        $comando = [PHP_BINARY, __DIR__ . '/../tools/generate.php', ...array_values($argumentos)];
        $proceso = proc_open($comando, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
        self::assertIsResource($proceso);
        $salida = (string) stream_get_contents($tuberias[1]) . (string) stream_get_contents($tuberias[2]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);

        return [$salida, proc_close($proceso)];
    }

    /**
     * @param array{operaciones: list<array<string,mixed>>} $catalogo
     *
     * @return array<string,mixed>
     */
    private function operacion(array $catalogo, string $id): array
    {
        foreach ($catalogo['operaciones'] as $op) {
            if ($op['id'] === $id) {
                return $op;
            }
        }
        self::fail("No está $id.");
    }

    /**
     * @return list<string>
     */
    private function idsDelCatalogo(): array
    {
        return array_map(static fn (array $op): string => $op['id'], $this->catalogo()['operaciones']);
    }

    /**
     * @return array{operaciones: list<array<string,mixed>>, enums: list<array<string,mixed>>, versionDelContrato: string}
     */
    private function catalogo(): array
    {
        /** @var array{operaciones: list<array<string,mixed>>, enums: list<array<string,mixed>>, versionDelContrato: string} */
        return json_decode((string) file_get_contents(__DIR__ . '/../contract/catalog.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
