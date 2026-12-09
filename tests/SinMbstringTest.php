<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use PHPUnit\Framework\TestCase;

/**
 * `tests/sin-mbstring/verificar.php` es lo que corre la pata «sin ext-mbstring» de la integración continua, donde
 * PHPUnit no arranca. Aquí se corre en un proceso aparte, para que no deje de funcionar sin que nadie lo note.
 */
final class SinMbstringTest extends TestCase
{
    public function testElVerificadorSinPhpunitPasa(): void
    {
        $comando = [PHP_BINARY, __DIR__ . '/sin-mbstring/verificar.php'];
        $proceso = proc_open($comando, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
        self::assertIsResource($proceso);
        $salida = (string) stream_get_contents($tuberias[1]);
        $errores = (string) stream_get_contents($tuberias[2]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);
        $codigo = proc_close($proceso);

        self::assertSame(0, $codigo, $salida . $errores);
        self::assertStringStartsWith('Lectura de UTF-8 correcta, ', $salida);
    }

    public function testConLaOpcionFallaSiMbstringEstaCargada(): void
    {
        if (!extension_loaded('mbstring')) {
            self::markTestSkipped('Sin ext-mbstring: la opción no tiene nada que rechazar.');
        }
        $comando = [PHP_BINARY, __DIR__ . '/sin-mbstring/verificar.php', '--exigir-sin-mbstring'];
        $proceso = proc_open($comando, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
        self::assertIsResource($proceso);
        stream_get_contents($tuberias[1]);
        $errores = (string) stream_get_contents($tuberias[2]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);

        self::assertSame(1, proc_close($proceso));
        self::assertStringContainsString('ext-mbstring está cargada', $errores);
    }
}
