<?php

declare(strict_types=1);

namespace Enrolamiento\Tests\Humo;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\Generated\Enums\Set;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Humo: el SDK contra un servidor de verdad, por la red y con el transporte curl.
 *
 * - Contra Prism (`ENROLAMIENTO_PRISM_URL`, con Prism sirviendo `contract/openapi.json`): una operación por grupo del
 *   cliente. Prism responde un 4xx si el pedido no cumple el contrato, y el SDK lo lanzaría; si lo cumple, responde el
 *   ejemplo 200 del contrato, que la prueba lee.
 * - Contra el sandbox público (`ENROLAMIENTO_HUMO_SANDBOX=1`): `certificaciones->v1->stats()`, lo que prueba un
 *   integrador sin cuenta. El sandbox es compartido (5 llamadas por segundo): hace una sola.
 *
 * Sin su variable, cada prueba se salta y dice cuál definir. Corre con `vendor/bin/phpunit --testsuite humo`; la
 * integración continua corre cada grupo (`--group prism`, `--group sandbox`) con `--fail-on-skipped`, para que una
 * variable que falta no pase por un humo verde.
 */
final class HumoTest extends TestCase
{
    /** RUT y certificado de los ejemplos del contrato; Prism acepta cualquier valor con la forma correcta. */
    private const RUT = '11111111-1';
    private const CONTRASENNA = '********';
    private const DATA = 'MIIC';

    #[Group('prism')]
    public function testCaf(): void
    {
        $cafs = $this->contraPrism()->caf->listar([
            'rut' => self::RUT,
            'tipoDocumento' => 33,
            'Contrasenna' => self::CONTRASENNA,
            'Data' => self::DATA,
        ]);

        self::assertIsArray($cafs);
        self::assertSame([1101, 1001], array_column($cafs['Cafs'] ?? [], 'FolioInicial'));
    }

    #[Group('prism')]
    public function testCertificacionesV1(): void
    {
        $certificacion = $this->contraPrism()->certificaciones->v1->consultar(['rut' => self::RUT]);

        self::assertIsArray($certificacion);
        self::assertSame('Calle Ejemplo 123, Santiago', $certificacion['Direccion'] ?? null);
    }

    #[Group('prism')]
    public function testCertificacionesV2(): void
    {
        $iniciada = $this->contraPrism()->certificaciones->v2->iniciar([
            'rut' => self::RUT,
            'Certificado' => ['Contrasenna' => self::CONTRASENNA, 'Data' => self::DATA],
            'Productos' => [['Nombre' => 'Licencia mensual', 'Precio' => 10000]],
            'Servicios' => [['Nombre' => 'Implementación', 'Precio' => 100000]],
            'Sets' => [Set::SET_BASICO],
        ]);

        self::assertTrue($iniciada);
    }

    #[Group('prism')]
    public function testCertificados(): void
    {
        $valido = $this->contraPrism()->certificados->validar([
            'rut' => self::RUT,
            'actualizar' => true,
            'Contrasenna' => self::CONTRASENNA,
            'Data' => self::DATA,
        ]);

        self::assertTrue($valido);
    }

    #[Group('prism')]
    public function testEmpresas(): void
    {
        $empresa = $this->contraPrism()->empresas->datos([
            'rut' => self::RUT,
            'representantes' => true,
            'Contrasenna' => self::CONTRASENNA,
            'Data' => self::DATA,
        ]);

        self::assertIsArray($empresa);
        self::assertSame('Calle Ejemplo 123, Santiago', $empresa['Direccion'] ?? null);
    }

    #[Group('prism')]
    public function testPortabilidad(): void
    {
        $sesion = $this->contraPrism()->portabilidad->sesiones([
            'rut' => self::RUT,
            'email' => 'contacto@ejemplo.cl',
            'prueba' => false,
            'referencia_externa' => 'cliente-4821',
            'url_retorno' => 'https://erp.ejemplo.cl/portabilidad/volver',
        ]);

        self::assertIsArray($sesion);
        self::assertSame('9b1e4c7a2d5f48e0b3a6c9d2e5f8a1b4', $sesion['id']);
    }

    #[Group('prism')]
    public function testEstadoDePortabilidad(): void
    {
        $estado = $this->contraPrism()->portabilidad->estado(['rut' => self::RUT]);

        self::assertIsArray($estado);
        self::assertSame(self::RUT, $estado['rut'] ?? null);
        self::assertCount(5, $estado['etapas'] ?? []);
    }

    #[Group('prism')]
    public function testRespaldos(): void
    {
        $lista = $this->contraPrism()->respaldos->listar(['rut' => self::RUT]);

        self::assertIsArray($lista);
        self::assertSame('3f9c2a7e5b1d4c08a6e2f0b9d7c41e53', $lista['respaldos'][0]['id'] ?? null);
    }

    #[Group('sandbox')]
    public function testElSandboxRespondeLasEstadisticas(): void
    {
        if (getenv('ENROLAMIENTO_HUMO_SANDBOX') !== '1') {
            self::markTestSkipped(
                'Defina ENROLAMIENTO_HUMO_SANDBOX=1 para probar contra ' . ClienteEnrolamiento::URL_DEL_SANDBOX . '.',
            );
        }
        // Lo mismo que muestra el README en «Probar sin cuenta»: cualquier usuario y APIKey de prueba.
        $cliente = new ClienteEnrolamiento([
            'urlBase' => ClienteEnrolamiento::URL_DEL_SANDBOX,
            'usuario' => '11111111-1',
            'apikey' => 'cualquiera',
            'ambiente' => 0,
        ]);

        $stats = $cliente->certificaciones->v1->stats();

        self::assertIsArray($stats);
        self::assertGreaterThan(0, $stats['Total'] ?? 0);
    }

    private function contraPrism(): ClienteEnrolamiento
    {
        $url = getenv('ENROLAMIENTO_PRISM_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped(
                'Defina ENROLAMIENTO_PRISM_URL (p. ej. http://127.0.0.1:4010) con Prism sirviendo '
                . 'contract/openapi.json.',
            );
        }

        return new ClienteEnrolamiento([
            'urlBase' => $url,
            'usuario' => 'demo',
            'apikey' => 'demo',
            'ambiente' => 0,
            'maxReintentos' => 0,
        ]);
    }
}
