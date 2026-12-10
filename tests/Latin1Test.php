<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\Interno\Latin1;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `Latin1::desdeUtf8`: un valor de cabecera entre U+0080 y U+00FF sale como un byte en Latin-1 (guía 11).
 */
final class Latin1Test extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function valoresDeCabecera(): array
    {
        return [
            'ASCII' => ['mi-erp/2.3', 'mi-erp/2.3'],
            'vacío' => ['', ''],
            'ñ' => ['ñ', "\xF1"],
            'U+0080 y U+00FF' => ["\u{80}a\u{FF}", "\x80a\xFF"],
            'todo Latin-1 suplementario' => [
                // En UTF-8, U+00A0–U+00BF son C2 y el byte; U+00C0–U+00FF, C3 y el byte menos 0x40.
                implode('', array_map(static fn (int $c): string => $c < 0xC0 ? "\xC2" . chr($c) : "\xC3" . chr($c - 0x40), range(0xA0, 0xFF))),
                implode('', array_map('chr', range(0xA0, 0xFF))),
            ],
            'ya en Latin-1 (no es UTF-8 válido)' => ["Mu\xF1oz", "Mu\xF1oz"],
            'un carácter sobre U+00FF queda igual' => ['año €', 'año €'],
        ];
    }

    #[DataProvider('valoresDeCabecera')]
    public function testUnValorDeCabeceraEnUtf8SaleEnLatin1(string $texto, string $esperado): void
    {
        self::assertSame($esperado, Latin1::desdeUtf8($texto));
    }
}
