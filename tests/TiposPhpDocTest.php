<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ReturnTagValueNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TiposPhpDoc;

/**
 * Los tipos del catálogo en PHPDoc (`tools/generator/TiposPhpDoc.php`): lo que la Task 7b escribe en `@param` y
 * `@return`.
 */
final class TiposPhpDocTest extends TestCase
{
    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function tiposSimples(): iterable
    {
        yield 'texto' => [['t' => 'texto'], 'string'];
        yield 'texto con valores, sin unión de literales' => [['t' => 'texto', 'valores' => ['a', 'b']], 'string'];
        yield 'entero' => [['t' => 'entero'], 'int'];
        yield 'numero' => [['t' => 'numero'], 'float|int'];
        yield 'booleano' => [['t' => 'booleano'], 'bool'];
        yield 'cualquiera' => [['t' => 'cualquiera'], 'mixed'];
        yield 'enum, siempre int' => [['t' => 'enum', 'nombre' => 'EstadoCertificacion'], 'int'];
        yield 'lista de texto' => [['t' => 'lista', 'de' => ['t' => 'texto']], 'list<string>'];
        yield 'mapa de entero' => [['t' => 'mapa', 'de' => ['t' => 'entero']], 'array<string, int>'];
        yield 'mapa con claves, sin claves fijas' => [
            ['t' => 'mapa', 'de' => ['t' => 'entero'], 'claves' => ['Creada', 'Error']],
            'array<string, int>',
        ];
        yield 'texto anulable' => [['t' => 'texto', 'anulable' => true], 'string|null'];
        yield 'numero anulable' => [['t' => 'numero', 'anulable' => true], 'float|int|null'];
        yield 'cualquiera anulable sigue siendo mixed' => [['t' => 'cualquiera', 'anulable' => true], 'mixed'];
        yield 'lista anulable de enteros anulables' => [
            ['t' => 'lista', 'anulable' => true, 'de' => ['t' => 'entero', 'anulable' => true]],
            'list<int|null>|null',
        ];
        yield 'objeto en línea' => [
            ['t' => 'objeto', 'propiedades' => [
                'total' => ['tipo' => ['t' => 'entero'], 'requerido' => true, 'descripcion' => null],
                'nota' => ['tipo' => ['t' => 'texto'], 'requerido' => false, 'descripcion' => null],
            ]],
            'array{total: int, nota?: string}',
        ];
        yield 'objeto anulable' => [
            ['t' => 'objeto', 'anulable' => true, 'propiedades' => [
                'a' => ['tipo' => ['t' => 'booleano'], 'requerido' => true, 'descripcion' => null],
            ]],
            'array{a: bool}|null',
        ];
    }

    /**
     * @param array<string, mixed> $tipo
     */
    #[DataProvider('tiposSimples')]
    public function testTraduceElTipo(array $tipo, string $esperado): void
    {
        self::assertSame($esperado, TiposPhpDoc::de($tipo, []));
    }

    public function testFormaMarcaLosOpcionalesConInterrogacion(): void
    {
        $forma = TiposPhpDoc::forma([
            'rut' => ['tipo' => ['t' => 'texto'], 'requerido' => true, 'descripcion' => 'RUT.'],
            'ambiente' => ['tipo' => ['t' => 'enum', 'nombre' => 'Ambiente'], 'requerido' => false, 'descripcion' => null],
            'nota' => ['tipo' => ['t' => 'texto', 'anulable' => true], 'requerido' => false, 'descripcion' => null],
        ], []);

        self::assertSame('array{rut: string, ambiente?: int, nota?: string|null}', $forma);
    }

    public function testUnaClaveQueNoEsIdentificadorVaEntreComillasSimples(): void
    {
        $forma = TiposPhpDoc::forma([
            'referencia-externa' => ['tipo' => ['t' => 'texto'], 'requerido' => false, 'descripcion' => null],
            'referencia_externa' => ['tipo' => ['t' => 'texto'], 'requerido' => true, 'descripcion' => null],
            '1x' => ['tipo' => ['t' => 'entero'], 'requerido' => true, 'descripcion' => null],
            "it's" => ['tipo' => ['t' => 'entero'], 'requerido' => true, 'descripcion' => null],
            'a\\b' => ['tipo' => ['t' => 'entero'], 'requerido' => true, 'descripcion' => null],
        ], []);

        self::assertSame(
            "array{'referencia-externa'?: string, referencia_externa: string, '1x': int, 'it\\'s': int, 'a\\\\b': int}",
            $forma,
        );
        $this->assertTipoValido($forma);
    }

    public function testUnaClaveQueCerrariaElComentarioNoSeEscribe(): void
    {
        $this->expectException(RuntimeException::class);

        TiposPhpDoc::forma(['a*/b' => ['tipo' => ['t' => 'texto'], 'requerido' => true, 'descripcion' => null]], []);
    }

    public function testUnaClaveConSaltoDeLineaNoSeEscribe(): void
    {
        $this->expectException(RuntimeException::class);

        TiposPhpDoc::forma(["a\nb" => ['tipo' => ['t' => 'texto'], 'requerido' => true, 'descripcion' => null]], []);
    }

    public function testSinPropiedadesEsUnMapaCualquiera(): void
    {
        self::assertSame('array<string, mixed>', TiposPhpDoc::forma([], []));
    }

    public function testRefDaLaFormaDelEsquemaAProfundidadCompleta(): void
    {
        $esquemas = [
            'Certificacion' => ['descripcion' => null, 'propiedades' => [
                'Id' => ['tipo' => ['t' => 'entero'], 'requerido' => true, 'descripcion' => null],
                'Empresa' => ['tipo' => ['t' => 'ref', 'nombre' => 'Empresa', 'anulable' => true], 'requerido' => false, 'descripcion' => null],
            ]],
            'Empresa' => ['descripcion' => null, 'propiedades' => [
                'Rut' => ['tipo' => ['t' => 'texto'], 'requerido' => true, 'descripcion' => null],
                'Contacto' => ['tipo' => ['t' => 'ref', 'nombre' => 'Contacto'], 'requerido' => false, 'descripcion' => null],
            ]],
            'Contacto' => ['descripcion' => null, 'propiedades' => [
                'Correos' => ['tipo' => ['t' => 'lista', 'de' => ['t' => 'texto']], 'requerido' => false, 'descripcion' => null],
            ]],
        ];

        self::assertSame(
            'array{Id: int, Empresa?: array{Rut: string, Contacto?: array{Correos?: list<string>}}|null}',
            TiposPhpDoc::de(['t' => 'ref', 'nombre' => 'Certificacion'], $esquemas),
        );
    }

    public function testUnEsquemaQueSeReferenciaASiMismoCortaSinRecursion(): void
    {
        $esquemas = [
            'Nodo' => ['descripcion' => null, 'propiedades' => [
                'Valor' => ['tipo' => ['t' => 'entero'], 'requerido' => true, 'descripcion' => null],
                'Hijos' => ['tipo' => ['t' => 'lista', 'de' => ['t' => 'ref', 'nombre' => 'Nodo']], 'requerido' => false, 'descripcion' => null],
            ]],
        ];

        $forma = TiposPhpDoc::de(['t' => 'ref', 'nombre' => 'Nodo'], $esquemas);

        self::assertSame('array{Valor: int, Hijos?: list<array<string, mixed>>}', $forma);
        $this->assertTipoValido($forma);
    }

    public function testDosEsquemasQueSeReferencianEntreSiCortanSinRecursion(): void
    {
        $esquemas = [
            'A' => ['descripcion' => null, 'propiedades' => [
                'b' => ['tipo' => ['t' => 'ref', 'nombre' => 'B'], 'requerido' => true, 'descripcion' => null],
            ]],
            'B' => ['descripcion' => null, 'propiedades' => [
                'a' => ['tipo' => ['t' => 'ref', 'nombre' => 'A', 'anulable' => true], 'requerido' => true, 'descripcion' => null],
            ]],
        ];

        self::assertSame('array{b: array{a: array<string, mixed>|null}}', TiposPhpDoc::de(['t' => 'ref', 'nombre' => 'A'], $esquemas));
        self::assertSame('array{a: array{b: array<string, mixed>}|null}', TiposPhpDoc::de(['t' => 'ref', 'nombre' => 'B'], $esquemas));
    }

    public function testElMismoEsquemaDosVecesEnHermanosNoEsRecursion(): void
    {
        $esquemas = [
            'Par' => ['descripcion' => null, 'propiedades' => [
                'x' => ['tipo' => ['t' => 'ref', 'nombre' => 'Punto'], 'requerido' => true, 'descripcion' => null],
                'y' => ['tipo' => ['t' => 'ref', 'nombre' => 'Punto'], 'requerido' => true, 'descripcion' => null],
            ]],
            'Punto' => ['descripcion' => null, 'propiedades' => [
                'v' => ['tipo' => ['t' => 'entero'], 'requerido' => true, 'descripcion' => null],
            ]],
        ];

        self::assertSame('array{x: array{v: int}, y: array{v: int}}', TiposPhpDoc::de(['t' => 'ref', 'nombre' => 'Par'], $esquemas));
    }

    public function testUnRefQueNoEstaEnLosEsquemasFalla(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Fantasma');

        TiposPhpDoc::de(['t' => 'ref', 'nombre' => 'Fantasma'], []);
    }

    public function testUnTipoDesconocidoFalla(): void
    {
        $this->expectException(RuntimeException::class);

        TiposPhpDoc::de(['t' => 'fecha'], []);
    }

    public function testElComentarioNoSeCierraNiPierdeLineas(): void
    {
        self::assertSame(
            "Uno *\\/ dos\n     * tres\n     * cuatro\n     * cinco",
            TiposPhpDoc::comentario("Uno */ dos\ntres\r\ncuatro\rcinco", '    '),
        );
        self::assertSame('Sin cambios.', TiposPhpDoc::comentario('Sin cambios.'));
        self::assertSame("a\n * b", TiposPhpDoc::comentario("a\nb"));
    }

    public function testLaFormaDeCadaEsquemaDelCatalogoLaAceptaElParserDePhpDoc(): void
    {
        $esquemas = $this->catalogo()['esquemas'];
        self::assertNotEmpty($esquemas);
        foreach ($esquemas as $nombre => $esquema) {
            $this->assertTipoValido(TiposPhpDoc::forma($esquema['propiedades'], $esquemas), $nombre);
        }
    }

    public function testLosTiposDeCadaOperacionDelCatalogoLosAceptaElParserDePhpDoc(): void
    {
        $catalogo = $this->catalogo();
        foreach ($catalogo['operaciones'] as $op) {
            $this->assertTipoValido(TiposPhpDoc::forma($op['parametros'], $catalogo['esquemas']), $op['id']);
            if ($op['respuesta'] !== null) {
                $this->assertTipoValido(TiposPhpDoc::de($op['respuesta'], $catalogo['esquemas']), $op['id']);
            }
        }
    }

    public function testAbiertaTerminaCadaFormaEnPuntosSuspensivos(): void
    {
        $esquemas = [
            'Certificacion' => ['descripcion' => null, 'propiedades' => [
                'Id' => ['tipo' => ['t' => 'entero'], 'requerido' => true, 'descripcion' => null],
                'Empresa' => ['tipo' => ['t' => 'ref', 'nombre' => 'Empresa', 'anulable' => true], 'requerido' => false, 'descripcion' => null],
                'Productos' => ['tipo' => ['t' => 'lista', 'de' => ['t' => 'objeto', 'propiedades' => [
                    'Codigo' => ['tipo' => ['t' => 'entero'], 'requerido' => true, 'descripcion' => null],
                ]]], 'requerido' => false, 'descripcion' => null],
            ]],
            'Empresa' => ['descripcion' => null, 'propiedades' => [
                'Rut' => ['tipo' => ['t' => 'texto'], 'requerido' => true, 'descripcion' => null],
                'Matriz' => ['tipo' => ['t' => 'ref', 'nombre' => 'Empresa'], 'requerido' => false, 'descripcion' => null],
            ]],
        ];

        $forma = TiposPhpDoc::de(['t' => 'ref', 'nombre' => 'Certificacion'], $esquemas, true);

        self::assertSame(
            'array{Id: int, Empresa?: array{Rut: string, Matriz?: array<string, mixed>, ...}|null, '
            . 'Productos?: list<array{Codigo: int, ...}>, ...}',
            $forma,
        );
        $this->assertTipoValido($forma);
        self::assertStringNotContainsString('...', TiposPhpDoc::de(['t' => 'ref', 'nombre' => 'Certificacion'], $esquemas));
        self::assertSame('array{a: int, ...}', TiposPhpDoc::forma(['a' => ['tipo' => ['t' => 'entero'], 'requerido' => true]], [], true));
        self::assertSame('array<string, mixed>', TiposPhpDoc::forma([], [], true));
    }

    public function testLosTiposFijosReemplazanElDeSuClaveEnElPrimerNivel(): void
    {
        $propiedades = [
            'ambiente' => ['tipo' => ['t' => 'enum', 'nombre' => 'Ambiente'], 'requerido' => true],
            'rut' => ['tipo' => ['t' => 'texto'], 'requerido' => true],
            'Hijo' => ['tipo' => ['t' => 'objeto', 'propiedades' => [
                'ambiente' => ['tipo' => ['t' => 'enum', 'nombre' => 'Ambiente'], 'requerido' => true],
            ]], 'requerido' => false],
        ];

        self::assertSame(
            'array{ambiente: 0|1, rut: string, Hijo?: array{ambiente: int}}',
            TiposPhpDoc::forma($propiedades, [], false, ['ambiente' => '0|1']),
        );
    }

    public function testUnaLineaQueEmpiezaConArrobaNoEsUnaEtiqueta(): void
    {
        self::assertSame("Uno\n * \\@deprecated usar otro", TiposPhpDoc::comentario("Uno\n@deprecated usar otro"));
        self::assertSame("Uno\n *   \\@x", TiposPhpDoc::comentario("Uno\r\n  @x"));
        self::assertSame('\\@deprecated usar otro', TiposPhpDoc::comentario('@deprecated usar otro'));
        self::assertSame('correo@dominio.cl', TiposPhpDoc::comentario('correo@dominio.cl'));

        $varias = "/**\n * " . TiposPhpDoc::comentario("Uno\n@deprecated usar otro") . "\n */";
        $una = '/** ' . TiposPhpDoc::comentario('@deprecated usar otro') . ' */';
        $unaConSalto = '/** ' . TiposPhpDoc::comentario("Uno\n@deprecated usar otro") . ' */';
        foreach (['varias líneas' => $varias, 'una línea' => $una, 'una línea con salto' => $unaConSalto] as $como => $doc) {
            self::assertCount(0, $this->leer($doc)->getTags(), $como . ': ' . $doc);
        }
        // Sin el escape, el parser sí ve la etiqueta: la prueba no es vacía.
        self::assertCount(1, $this->leer("/**\n * Uno\n * @deprecated usar otro\n */")->getTags());
        self::assertCount(1, $this->leer('/** @deprecated usar otro */')->getTags());
    }

    public function testLasRespuestasAbiertasDeCadaOperacionLasAceptaElParserDePhpDoc(): void
    {
        $catalogo = $this->catalogo();
        foreach ($catalogo['operaciones'] as $op) {
            if ($op['respuesta'] !== null) {
                $this->assertTipoValido(TiposPhpDoc::de($op['respuesta'], $catalogo['esquemas'], true), $op['id']);
            }
        }
    }

    /**
     * La comprobación de arriba no es vacía: una forma rota no pasa.
     *
     * @return iterable<string, array{0: string}>
     */
    public static function tiposRotos(): iterable
    {
        yield 'valor que falta' => ['array{a: }'];
        yield 'llave sin cerrar' => ['array{a: int'];
        yield 'sobra texto' => ['array{a: int} b'];
        yield 'genérico vacío' => ['list<>'];
    }

    #[DataProvider('tiposRotos')]
    public function testUnaFormaRotaNoPasaLaComprobacion(string $tipo): void
    {
        self::assertNotNull($this->problemaDelTipo($tipo));
    }

    private function leer(string $docblock): PhpDocNode
    {
        $config = new ParserConfig([]);
        $expresiones = new ConstExprParser($config);
        $parser = new PhpDocParser($config, new TypeParser($config, $expresiones), $expresiones);

        return $parser->parse(new TokenIterator((new Lexer($config))->tokenize($docblock)));
    }

    private function assertTipoValido(string $tipo, string $donde = ''): void
    {
        self::assertNull($this->problemaDelTipo($tipo), $donde . ': ' . $tipo);
    }

    /**
     * Lee el tipo como lo lee PHPStan, en un `@return` de un docblock. Da null si lo leyó entero y sin errores.
     */
    private function problemaDelTipo(string $tipo): ?string
    {
        $config = new ParserConfig([]);
        $expresiones = new ConstExprParser($config);
        $tipos = new TypeParser($config, $expresiones);
        $parser = new PhpDocParser($config, $tipos, $expresiones);
        $nodo = $parser->parse(new TokenIterator((new Lexer($config))->tokenize("/**\n * @return $tipo\n */")));

        $etiquetas = $nodo->getTags();
        if (count($etiquetas) !== 1) {
            return 'etiquetas: ' . count($etiquetas);
        }
        $valor = $etiquetas[0]->value;
        if (!$valor instanceof ReturnTagValueNode) {
            return 'no es un @return válido: ' . $valor::class . ' ' . $valor;
        }
        if ($valor->description !== '') {
            return 'quedó texto sin leer: ' . $valor->description;
        }
        if (count($nodo->children) !== 1) {
            return 'el docblock tiene más que la etiqueta';
        }

        return null;
    }

    /**
     * @return array{esquemas: array<string, array{propiedades: array<string, array<string, mixed>>}>,
     *     operaciones: list<array{id: string, parametros: array<string, array<string, mixed>>, respuesta: array<string, mixed>|null}>}
     */
    private function catalogo(): array
    {
        /** @var array{esquemas: array<string, array{propiedades: array<string, array<string, mixed>>}>, operaciones: list<array{id: string, parametros: array<string, array<string, mixed>>, respuesta: array<string, mixed>|null}>} */
        return json_decode((string) file_get_contents(__DIR__ . '/../contract/catalog.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
