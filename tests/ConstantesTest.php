<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\ClienteEnrolamiento;
use PHPUnit\Framework\TestCase;

final class ConstantesTest extends TestCase
{
    public function testLaVersionDelSdkEsLaQueSePublica(): void
    {
        self::assertSame('0.1.1', ClienteEnrolamiento::VERSION);
    }

    public function testLaUrlDelSandboxEsLaPublica(): void
    {
        self::assertSame('https://sandbox.enrolamiento.cl', ClienteEnrolamiento::URL_DEL_SANDBOX);
    }

    public function testElCatalogoCommiteadoEsDelFormato1YDelContrato1190(): void
    {
        $texto = file_get_contents(__DIR__ . '/../contract/catalog.json');
        self::assertIsString($texto, 'Falta contract/catalog.json: genérelo con «composer catalog».');

        $catalogo = json_decode($texto, true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($catalogo);
        self::assertSame(1, $catalogo['formato'] ?? null);
        self::assertSame('1.19.0', $catalogo['versionDelContrato'] ?? null);
    }
}
