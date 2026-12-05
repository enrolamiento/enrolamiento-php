<?php

declare(strict_types=1);

namespace Enrolamiento;

/**
 * HTTP 409 sin `X-Codigo-Error`: se excedió el límite de pedidos. El pedido no se ejecutó; espere `reintentarEnMs`
 * antes de repetirlo.
 */
class ErrorDeLimite extends ErrorDeApi
{
    /** Espera antes de reintentar, en milisegundos: 60000. */
    public readonly int $reintentarEnMs;

    /**
     * @param array<string,string> $cabeceras
     */
    public function __construct(
        string $operacion,
        int $status,
        ?string $codigo,
        ?string $subcodigo,
        string $mensaje,
        ?string $reintentable,
        array $cabeceras,
        string $cuerpo,
    ) {
        parent::__construct($operacion, $status, $codigo, $subcodigo, $mensaje, $reintentable, $cabeceras, $cuerpo);
        $this->reintentarEnMs = 60000;
    }
}
