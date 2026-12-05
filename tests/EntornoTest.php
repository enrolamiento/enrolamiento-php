<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\Interno\Entorno;
use PHPUnit\Framework\TestCase;

final class EntornoTest extends TestCase
{
    private const CLAVE = 'ENROLAMIENTO_PRUEBA_DEL_ENTORNO';

    /** @var array<string,mixed> */
    private array $server;

    /** @var array<string,mixed> */
    private array $env;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $this->env = $_ENV;
        self::limpiar();
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_ENV = $this->env;
        putenv(self::CLAVE);
    }

    private static function limpiar(): void
    {
        unset($_SERVER[self::CLAVE], $_ENV[self::CLAVE]);
        putenv(self::CLAVE);
    }

    public function testConLaClaveEnLasTresFuentesGanaServer(): void
    {
        $_SERVER[self::CLAVE] = 'de-server';
        $_ENV[self::CLAVE] = 'de-env';
        putenv(self::CLAVE . '=de-getenv');

        self::assertSame('de-server', Entorno::leer(self::CLAVE));
    }

    public function testSinServerGanaEnv(): void
    {
        $_ENV[self::CLAVE] = 'de-env';
        putenv(self::CLAVE . '=de-getenv');

        self::assertSame('de-env', Entorno::leer(self::CLAVE));
    }

    public function testSoloConPutenvLeeGetenv(): void
    {
        putenv(self::CLAVE . '=de-getenv');

        self::assertSame('de-getenv', Entorno::leer(self::CLAVE));
    }

    public function testSinLaClaveEnNingunaFuenteDevuelveNull(): void
    {
        self::assertNull(Entorno::leer(self::CLAVE));
    }

    public function testVacioEnServerCuentaComoDefinido(): void
    {
        $_SERVER[self::CLAVE] = '';
        $_ENV[self::CLAVE] = 'de-env';
        putenv(self::CLAVE . '=de-getenv');

        self::assertSame('', Entorno::leer(self::CLAVE));
    }

    public function testUnValorQueNoEsTextoEnServerSeSalta(): void
    {
        $_SERVER[self::CLAVE] = ['no', 'es', 'texto'];
        $_ENV[self::CLAVE] = 'de-env';

        self::assertSame('de-env', Entorno::leer(self::CLAVE));
    }

    public function testUnValorQueNoEsTextoEnEnvSeSalta(): void
    {
        $_ENV[self::CLAVE] = 42;
        putenv(self::CLAVE . '=de-getenv');

        self::assertSame('de-getenv', Entorno::leer(self::CLAVE));
    }

    public function testSeLeeEnCadaLlamadaSinGuardarElValor(): void
    {
        $_SERVER[self::CLAVE] = 'primero';
        self::assertSame('primero', Entorno::leer(self::CLAVE));

        $_SERVER[self::CLAVE] = 'segundo';
        self::assertSame('segundo', Entorno::leer(self::CLAVE));

        unset($_SERVER[self::CLAVE]);
        self::assertNull(Entorno::leer(self::CLAVE));
    }
}
