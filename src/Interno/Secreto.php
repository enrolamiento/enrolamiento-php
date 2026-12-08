<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

/**
 * Un valor secreto (una credencial, la cabecera `Authorization`, una `urlBase` propia o el valor de una cabecera) que
 * no queda a la vista. El objeto no guarda nada: el valor vive en un mapa estático de la clase, indexado por el
 * objeto. Así `var_export`, `print_r`, `var_dump`, `(array)`, `json_encode` y los volcadores que leen las variables
 * de una closure, como `dump()` y `dd()` de Symfony VarDumper y Laravel, no lo encuentran; y `serialize` falla. Quien
 * lo necesita lo pide con {@see revelar()} en el último momento, sin pasarlo como argumento.
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class Secreto
{
    /**
     * El valor de cada secreto vivo. Un `WeakMap`: la entrada se borra sola cuando el objeto se libera.
     *
     * @var \WeakMap<self, \Closure(): string>|null
     */
    private static ?\WeakMap $valores = null;

    /**
     * @param \Closure(): string $valor Calcula el valor cuando se revela.
     */
    private function __construct(\Closure $valor)
    {
        self::valores()[$this] = $valor;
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
        $valor = self::valores()[$this] ?? throw new \LogicException('Secreto sin valor.');

        return $valor();
    }

    /**
     * Un clon no tendría valor en el mapa: no se clona. Clonar el cliente no lo necesita, porque copia la referencia.
     */
    private function __clone()
    {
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

    /**
     * Un secreto no se serializa: el texto serializado llevaría el valor o quedaría sin él.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new \LogicException('Un secreto no se puede serializar.');
    }

    /**
     * @param array<array-key, mixed> $datos
     */
    public function __unserialize(array $datos): void
    {
        throw new \LogicException('Un secreto no se puede deserializar.');
    }

    /** @return \WeakMap<self, \Closure(): string> */
    private static function valores(): \WeakMap
    {
        return self::$valores ??= new \WeakMap();
    }
}
