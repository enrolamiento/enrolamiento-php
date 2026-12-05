<?php

declare(strict_types=1);

namespace Enrolamiento;

/**
 * Un webhook no pasó la verificación: falta una cabecera, la firma no corresponde, la fecha está fuera de la
 * tolerancia o el cuerpo no es un evento. Responda con un 4xx y no procese la entrega.
 */
class ErrorDeFirma extends EnrolamientoError
{
    /**
     * @param string $mensaje El motivo del rechazo.
     */
    public function __construct(string $mensaje)
    {
        parent::__construct($mensaje);
    }
}
