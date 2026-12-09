<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

/**
 * Un generador de números con semilla fija (xorshift32), para las pruebas de propiedades: la misma semilla da los
 * mismos casos en toda versión de PHP y no toca el estado global de `mt_rand`.
 */
final class AzarSembrado
{
    /** Los bordes de la tabla 3-7 de Unicode y algunos ASCII: la mitad de los bytes sale de aquí. */
    private const INTERESANTES = [
        0x00, 0x20, 0x22, 0x3A, 0x3C, 0x41, 0x5C, 0x7B, 0x7F, 0x80, 0x8F, 0x90, 0x9F, 0xA0, 0xBB, 0xBF, 0xC0, 0xC1,
        0xC2, 0xDF, 0xE0, 0xE1, 0xEC, 0xED, 0xEE, 0xEF, 0xF0, 0xF1, 0xF3, 0xF4, 0xF5, 0xFF,
    ];

    /** Trozos de UTF-8 válido: así una parte de los casos es válida y otra mezcla lo válido con lo inválido. */
    private const VALIDOS = ['a', 'ñ', '€', '😀', "\u{FFFD}", "\u{FEFF}", "\u{10FFFF}", "\u{D7FF}", "\u{E000}", '{"a":1}'];

    private int $estado;

    public function __construct(int $semilla)
    {
        $this->estado = ($semilla & 0xFFFFFFFF) ?: 1;
    }

    /** Un entero entre `$minimo` y `$maximo`, ambos incluidos. */
    public function entre(int $minimo, int $maximo): int
    {
        $x = $this->estado;
        $x ^= ($x << 13) & 0xFFFFFFFF;
        $x ^= $x >> 17;
        $x ^= ($x << 5) & 0xFFFFFFFF;
        $this->estado = $x;

        return $minimo + $x % ($maximo - $minimo + 1);
    }

    /**
     * @template T
     * @param list<T> $opciones
     * @return T
     */
    public function elegir(array $opciones): mixed
    {
        return $opciones[$this->entre(0, count($opciones) - 1)];
    }

    /** Unos `$largo` trozos: bytes sueltos (interesantes o al azar) o caracteres válidos. */
    public function bytes(int $largo): string
    {
        $texto = '';
        for ($i = 0; $i < $largo; $i++) {
            $texto .= match ($this->entre(0, 3)) {
                0 => chr($this->elegir(self::INTERESANTES)),
                1 => chr($this->entre(0, 255)),
                2 => chr($this->entre(0x80, 0xFF)),
                default => $this->elegir(self::VALIDOS),
            };
        }

        return $texto;
    }
}
