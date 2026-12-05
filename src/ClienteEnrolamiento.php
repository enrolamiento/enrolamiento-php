<?php

declare(strict_types=1);

namespace Enrolamiento;

/**
 * Cliente de la API de Enrolamiento.
 */
final class ClienteEnrolamiento
{
    /** Versión de este SDK. Va en el `User-Agent` de cada pedido (`enrolamiento-php/<VERSION>`). */
    public const VERSION = '0.1.0';

    /**
     * URL base del sandbox público: responde los ejemplos del contrato, sin cuenta, con cualquier credencial.
     * Se usa en la opción `urlBase`.
     */
    public const URL_DEL_SANDBOX = 'https://sandbox.enrolamiento.cl';
}
