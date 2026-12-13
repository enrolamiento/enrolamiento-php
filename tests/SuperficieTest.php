<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\ErrorDeConfiguracion;
use Enrolamiento\Generated\GruposDelCliente;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Tests\Falsos\TransporteFalso;
use PHPStan\PhpDocParser\Ast\PhpDoc\InvalidTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ParamTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ReturnTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ThrowsTagValueNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;
use PHPUnit\Framework\TestCase;

/**
 * La forma pública que genera tools/generate.php: los grupos y un método por operación (guía 1).
 */
final class SuperficieTest extends TestCase
{
    private const CREDENCIALES = ['usuario' => '11111111-1', 'apikey' => 'apikey-de-prueba'];
    private const GRUPOS = 'Enrolamiento\\Generated\\Grupos\\';

    public function testHayUnMetodoPublicoPorOperacionConElNombreDeLaGuia1(): void
    {
        $metodos = array_keys(self::metodosDeOperacion());

        self::assertCount(35, $metodos);
        $esperados = [];
        foreach ($this->catalogo()['operaciones'] as $op) {
            $esperados[] = implode('->', array_map(self::camello(...), $op['grupo'])) . '->' . self::camello($op['nombre']);
        }
        sort($esperados);
        sort($metodos);
        self::assertSame($esperados, $metodos);
        // La tabla de la guía 1, tal cual.
        self::assertContains('caf->descargar', $metodos);
        self::assertContains('caf->anulacionMasivaAnular', $metodos);
        self::assertContains('certificaciones->v1->consultar', $metodos);
    }

    /**
     * Cada método llama a su operación: una clave desconocida da el error de esa operación, sin pedido.
     */
    public function testCadaMetodoLlamaASuOperacion(): void
    {
        $porNombre = [];
        foreach ($this->catalogo()['operaciones'] as $op) {
            $porNombre[implode('->', array_map(self::camello(...), $op['grupo'])) . '->' . self::camello($op['nombre'])] = $op['id'];
        }
        $transporte = new TransporteFalso();
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['ambiente' => 0], $transporte);

        foreach ($porNombre as $ruta => $id) {
            $partes = explode('->', $ruta);
            $metodo = array_pop($partes);
            $objeto = $cliente;
            foreach ($partes as $parte) {
                $objeto = $objeto->{$parte};
            }
            try {
                $objeto->{$metodo}(['claveQueNoExiste' => 1]);
                self::fail("$ruta no lanzó.");
            } catch (ErrorDeConfiguracion $e) {
                self::assertStringStartsWith($id . ':', $e->getMessage(), $ruta);
            }
        }
        self::assertCount(0, $transporte->pedidos);
    }

    public function testLosGruposSonPropiedadesPublicasDeSoloLectura(): void
    {
        $cliente = new ClienteEnrolamiento(self::CREDENCIALES);
        $propiedades = [];
        foreach ((new \ReflectionClass(GruposDelCliente::class))->getProperties() as $propiedad) {
            $propiedades[] = $propiedad->getName();
        }
        sort($propiedades);

        self::assertSame(['caf', 'certificaciones', 'certificados', 'empresas', 'portabilidad', 'respaldos'], $propiedades);
        foreach ($propiedades as $nombre) {
            $propiedad = new \ReflectionProperty(ClienteEnrolamiento::class, $nombre);
            self::assertTrue($propiedad->isPublic(), $nombre);
            self::assertTrue($propiedad->isReadOnly(), $nombre);
        }
        $v1 = new \ReflectionProperty(self::GRUPOS . 'Certificaciones', 'v1');
        self::assertTrue($v1->isPublic() && $v1->isReadOnly());
        self::assertSame(self::GRUPOS . 'CertificacionesV1', $cliente->certificaciones->v1::class);
        self::assertSame(self::GRUPOS . 'CertificacionesV2', $cliente->certificaciones->v2::class);
        self::assertSame(self::GRUPOS . 'Caf', $cliente->caf::class);
        self::assertSame($cliente->caf, $cliente->caf, 'El grupo se crea una vez.');

        $this->expectException(\Error::class);
        $cliente->caf = $cliente->caf;
    }

    public function testDescargarSinAmbienteEnNingunLadoNoEnvia(): void
    {
        $transporte = TransporteFalso::ok('"caf"');
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        try {
            $cliente->caf->descargar(['rut' => '11111111-1', 'tipoDocumento' => 33, 'cantidad' => 1]);
            self::fail('No lanzó.');
        } catch (ErrorDeConfiguracion $e) {
            self::assertStringContainsString('ambiente', $e->getMessage());
        }
        self::assertCount(0, $transporte->pedidos);
    }

    public function testStatsDevuelveElEjemploDelContratoComoArreglo(): void
    {
        $ejemplo = '{"PorEstado":{"Completada":3300,"Creada":120,"EnProgreso":410,"Error":140},'
            . '"PorEtapa":{"Completada":3300,"ConfiguracionSII":380,"DeclaracionFinal":80,"IngresoDatos":150,"VerificacionSII":60},'
            . '"PorPasoEnSII":{"Intercambio":60,"MuestrasImpresas":3300,"Ninguno":330,"Postulacion":40,"Prueba":150,"Simulacion":90},'
            . '"Total":3970}';
        $transporte = TransporteFalso::ok($ejemplo);
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $stats = $cliente->certificaciones->v1->stats();

        self::assertIsArray($stats);
        self::assertSame(3970, $stats['Total']);
        self::assertSame(410, $stats['PorEstado']['EnProgreso']);
        self::assertSame('/v1/certificaciones/stats', $transporte->rutaDe(0));
    }

    public function testEstadoDePortabilidadEsUnGetConElRutEnLaQuery(): void
    {
        $ejemplo = '{"rut":"11111111-1","paso":6,"pantalla":"respaldando","etapas":['
            . '{"clave":"configuracion","estado":"hecha"},{"clave":"set_de_pruebas","estado":"hecha"},'
            . '{"clave":"simulacion","estado":"hecha"},{"clave":"intercambio","estado":"hecha"},'
            . '{"clave":"muestras_impresas","estado":"hecha"}],"accion":null,'
            . '"avance":{"etapa":"copiando","listados":1280,"completos":812,"proximo_intento":null},'
            . '"finalizada":false,"resolucion":null,"resumen":null,"siguiente_consulta_en":60,'
            . '"actualizado":"2026-11-20T12:00:00-03:00"}';
        $transporte = TransporteFalso::ok($ejemplo);
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES + ['ambiente' => 0], $transporte);

        $estado = $cliente->portabilidad->estado(['rut' => '11111111-1']);

        self::assertSame('GET', $transporte->pedidos[0]['metodo']);
        self::assertSame('/v1/portabilidad/estado', $transporte->rutaDe(0));
        // La operación no recibe `ambiente`: el del cliente no viaja.
        self::assertSame(['rut' => '11111111-1'], $transporte->queryDe(0));
        self::assertNull($transporte->pedidos[0]['cuerpo']);
        self::assertIsArray($estado);
        self::assertSame('respaldando', $estado['pantalla']);
        self::assertSame(812, $estado['avance']['completos'] ?? null);
        self::assertNull($estado['accion']);
        self::assertCount(5, $estado['etapas']);
        self::assertSame(60, $estado['siguiente_consulta_en']);
    }

    public function testConsultarSiiSaleComoCabecera(): void
    {
        $transporte = TransporteFalso::ok('"caf"');
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $caf = $cliente->caf->descargar([
            'rut' => '11111111-1',
            'tipoDocumento' => 33,
            'cantidad' => 1,
            'ambiente' => 0,
            'consultarSii' => 'forzar',
        ]);

        self::assertSame('caf', $caf);
        self::assertSame('forzar', $transporte->cabecerasDe(0)['x-consultar-sii'] ?? null);
        self::assertSame(['ambiente' => '0'], $transporte->queryDe(0));
    }

    public function testUnEstadoQueElEnumNoListaLlegaComoEntero(): void
    {
        $transporte = TransporteFalso::ok('{"Estado":7,"CampoNuevo":"x"}');
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $certificacion = $cliente->certificaciones->v1->consultar(['rut' => '11111111-1']);

        self::assertIsArray($certificacion);
        self::assertSame(7, $certificacion['Estado']);
        self::assertSame('x', $certificacion['CampoNuevo']);
    }

    public function testSoloLasOperacionesConDatosSensiblesOcultanSusParametros(): void
    {
        self::assertTrue($this->esSensible('Caf', 'descargar'));
        self::assertFalse($this->esSensible('CertificacionesV1', 'consultar'));
        // El PFX va dentro de `Certificado`: también se oculta.
        self::assertTrue($this->esSensible('CertificacionesV1', 'iniciar'));
        self::assertTrue($this->esSensible('Certificados', 'descargarECert'));
        self::assertFalse($this->esSensible('Respaldos', 'listar'));
        self::assertFalse($this->esSensible('Portabilidad', 'estado'));
        // Las opciones pueden traer cabeceras propias con un token: se ocultan siempre.
        foreach (self::metodosDeOperacion() as $nombre => $metodo) {
            self::assertCount(1, $metodo->getParameters()[1]->getAttributes(\SensitiveParameter::class), $nombre);
        }
    }

    public function testParamsEsObligatorioSoloSiLaOperacionTieneRequeridos(): void
    {
        self::assertFalse($this->parametro('Caf', 'descargar')->isOptional());
        self::assertTrue($this->parametro('CertificacionesV1', 'stats')->isOptional());
        self::assertTrue($this->parametro('Respaldos', 'listar')->isOptional());
        // El contrato declara `rut` opcional en la query de `portabilidad_v1_estado`.
        self::assertTrue($this->parametro('Portabilidad', 'estado')->isOptional());
        // `ambiente` puede venir del cliente: no cuenta como requerido.
        self::assertFalse($this->parametro('Empresas', 'permisos')->isOptional());
        foreach (self::metodosDeOperacion() as $nombre => $metodo) {
            self::assertCount(2, $metodo->getParameters(), $nombre);
            [$params, $opciones] = $metodo->getParameters();
            self::assertSame('params', $params->getName());
            self::assertSame('array', (string) $params->getType());
            self::assertSame('opciones', $opciones->getName());
            self::assertTrue($opciones->isOptional());
            self::assertSame('mixed', (string) $metodo->getReturnType(), $nombre);
        }
    }

    public function testElPhpDocDeCadaMetodoLoLeePhpStanSinErrores(): void
    {
        $config = new ParserConfig([]);
        $expresiones = new ConstExprParser($config);
        $parser = new PhpDocParser($config, new TypeParser($config, $expresiones), $expresiones);
        $lexer = new Lexer($config);

        foreach (self::metodosDeOperacion() as $nombre => $metodo) {
            $doc = $metodo->getDocComment();
            self::assertIsString($doc, $nombre);
            $nodo = $parser->parse(new TokenIterator($lexer->tokenize($doc)));
            $clases = [];
            foreach ($nodo->getTags() as $etiqueta) {
                self::assertNotInstanceOf(InvalidTagValueNode::class, $etiqueta->value, $nombre . ': ' . $etiqueta);
                $clases[] = $etiqueta->value::class;
            }
            self::assertSame(
                [ParamTagValueNode::class, ParamTagValueNode::class, ReturnTagValueNode::class, ThrowsTagValueNode::class],
                $clases,
                $nombre,
            );
            $params = $nodo->getParamTagValues();
            self::assertSame(['$params', '$opciones'], [$params[0]->parameterName, $params[1]->parameterName], $nombre);
        }
    }

    public function testLasFormasDeParamsSonCerradasYLasDeRespuestaAbiertas(): void
    {
        $doc = (string) (new \ReflectionMethod(self::GRUPOS . 'Caf', 'descargar'))->getDocComment();
        self::assertStringContainsString('ambiente?: 0|1', $doc);
        self::assertStringContainsString('@return string|null', $doc);

        $doc = (string) (new \ReflectionMethod(self::GRUPOS . 'CertificacionesV1', 'stats'))->getDocComment();
        self::assertStringContainsString('@param array{} $params', $doc);
        self::assertMatchesRegularExpression('/@return array\{\n(.*\n)*\s+\*\s+\.\.\.\n\s+\* \}\|null/', $doc);

        $doc = (string) (new \ReflectionMethod(self::GRUPOS . 'Caf', 'anulacionMasivaAnular'))->getDocComment();
        self::assertStringContainsString('**Irreversible.**', $doc);
        $param = substr($doc, (int) strpos($doc, '@param'), (int) strpos($doc, '$params') - (int) strpos($doc, '@param'));
        self::assertStringNotContainsString('...', $param, 'La forma de $params es cerrada.');
    }

    public function testLosVolcadosDelClienteYDeLosGruposNoMuestranCredencialesNiElCliente(): void
    {
        $cliente = new ClienteEnrolamiento(self::CREDENCIALES + ['urlBase' => 'https://interno.ejemplo.cl/api']);

        $info = $cliente->__debugInfo();
        self::assertArrayNotHasKey('apikey', $info);
        self::assertArrayNotHasKey('usuario', $info);
        self::assertStringNotContainsString('interno.ejemplo.cl', print_r($cliente, true));
        self::assertSame([], $cliente->caf->__debugInfo());
        self::assertSame(['v1', 'v2'], array_keys($cliente->certificaciones->__debugInfo()));
        self::assertStringNotContainsString('ClienteEnrolamiento', print_r($cliente->caf, true));

        self::assertSame('https://api.enrolamiento.cl', (new ClienteEnrolamiento())->__debugInfo()['urlBase']);
        self::assertSame(
            ClienteEnrolamiento::URL_DEL_SANDBOX,
            (new ClienteEnrolamiento(['urlBase' => ClienteEnrolamiento::URL_DEL_SANDBOX]))->__debugInfo()['urlBase'],
        );
    }

    public function testVarExportDelClienteNoAvisaReferenciasCirculares(): void
    {
        $cliente = new ClienteEnrolamiento(self::CREDENCIALES);
        $avisos = [];
        set_error_handler(static function (int $nivel, string $mensaje) use (&$avisos): bool {
            $avisos[] = $mensaje;

            return true;
        });
        try {
            var_export($cliente, true);
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $avisos);
    }

    public function testElClienteNoSeSerializa(): void
    {
        $cliente = new ClienteEnrolamiento(self::CREDENCIALES);

        try {
            serialize($cliente);
            self::fail('Se serializó.');
        } catch (ErrorDeConfiguracion $e) {
            self::assertStringContainsString('no se puede serializar', $e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }

    public function testOpcionesDeLaLlamadaLleganAlPedido(): void
    {
        $transporte = new TransporteFalso(new RespuestaCruda(200, [], '{"Total":1}'));
        $cliente = ClienteEnrolamiento::paraPruebas(self::CREDENCIALES, $transporte);

        $cliente->certificaciones->v1->stats([], ['timeoutMs' => 1234, 'cabeceras' => ['X-Traza' => 'abc']]);

        self::assertSame(1234, $transporte->pedidos[0]['timeoutMs']);
        self::assertSame('abc', $transporte->cabecerasDe(0)['x-traza'] ?? null);
    }

    // Ayudas

    /**
     * Los métodos de operación bajo los grupos del cliente, por su ruta (`caf->descargar`).
     *
     * @return array<string, \ReflectionMethod>
     */
    private static function metodosDeOperacion(): array
    {
        $metodos = [];
        foreach ((new \ReflectionClass(ClienteEnrolamiento::class))->getProperties(\ReflectionProperty::IS_PUBLIC) as $propiedad) {
            self::recorrer($propiedad, $propiedad->getName(), $metodos);
        }

        return $metodos;
    }

    /**
     * @param array<string, \ReflectionMethod> $metodos
     */
    private static function recorrer(\ReflectionProperty $propiedad, string $ruta, array &$metodos): void
    {
        $tipo = $propiedad->getType();
        self::assertInstanceOf(\ReflectionNamedType::class, $tipo);
        self::assertStringStartsWith(self::GRUPOS, $tipo->getName(), $ruta);
        /** @var class-string $clase */
        $clase = $tipo->getName();
        $reflexion = new \ReflectionClass($clase);
        self::assertTrue($reflexion->isFinal(), $clase);
        foreach ($reflexion->getMethods(\ReflectionMethod::IS_PUBLIC) as $metodo) {
            if (!str_starts_with($metodo->getName(), '__')) {
                $metodos[$ruta . '->' . $metodo->getName()] = $metodo;
            }
        }
        foreach ($reflexion->getProperties(\ReflectionProperty::IS_PUBLIC) as $subgrupo) {
            self::recorrer($subgrupo, $ruta . '->' . $subgrupo->getName(), $metodos);
        }
    }

    private function esSensible(string $grupo, string $metodo): bool
    {
        return $this->parametro($grupo, $metodo)->getAttributes(\SensitiveParameter::class) !== [];
    }

    private function parametro(string $grupo, string $metodo): \ReflectionParameter
    {
        return (new \ReflectionMethod(self::GRUPOS . $grupo, $metodo))->getParameters()[0];
    }

    /** `anulacion_masiva.anular` → `anulacionMasivaAnular`, como Node. */
    private static function camello(string $nombre): string
    {
        $partes = preg_split('/[._]/', $nombre) ?: [];

        return implode('', array_map(
            static fn (string $parte, int $i): string => $i === 0 ? $parte : ucfirst($parte),
            $partes,
            array_keys($partes),
        ));
    }

    /**
     * @return array{operaciones: list<array{id: string, grupo: list<string>, nombre: string}>}
     */
    private function catalogo(): array
    {
        /** @var array{operaciones: list<array{id: string, grupo: list<string>, nombre: string}>} */
        return json_decode((string) file_get_contents(__DIR__ . '/../contract/catalog.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
