<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Enums;

/**
 * Ambientes del SII.
 *
 * Los valores del enum `Ambiente` del contrato. La API los envía y los recibe como enteros, y puede
 * sumar otros: compare con estas constantes sin suponer que la lista está completa.
 */
final class Ambiente
{
    /** Homologación. */
    public const HOMOLOGACION = 0;

    /** Producción. */
    public const PRODUCCION = 1;

    private function __construct()
    {
    }
}
