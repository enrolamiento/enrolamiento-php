<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

/**
 * Un valor secreto (una credencial o la cabecera `Authorization`) que no queda a la vista: vive dentro de un
 * `Closure`, así que `var_export`, `print_r`, `var_dump`, `(array)` y `json_encode` no lo muestran, y `serialize`
 * falla. Quien lo necesita lo pide con {@see revelar()} en el último momento, sin pasarlo como argumento.
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class Secreto
{
    /** @var \Closure(): string */
    private \Closure $valor;

    /**
     * @param \Closure(): string $valor Calcula el valor cuando se revela.
     */
    private function __construct(\Closure $valor)
    {
        $this->valor = $valor;
    }

    /** Guarda un valor ya conocido. */
    public static function de(#[\SensitiveParameter] string $valor): self
    {
        return new self(static fn (): string => $valor);
    }

    /**
     * Guarda un valor que se calcula al revelarlo.
     *
     * @param \Closure(): string $calculo
     */
    public static function calculado(\Closure $calculo): self
    {
        return new self($calculo);
    }

    public function revelar(): string
    {
        return ($this->valor)();
    }

    /**
     * Para `var_dump` y `print_r`: nunca el valor.
     *
     * @return array{valor: string}
     */
    public function __debugInfo(): array
    {
        return ['valor' => '[oculto]'];
    }
}
