<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Enums;

/**
 * Pasos por los que transita la certificación en el SII.
 *
 * Los valores del enum `PasoCertificacion` del contrato. La API los envía y los recibe como enteros, y puede
 * sumar otros: compare con estas constantes sin suponer que la lista está completa.
 */
final class PasoCertificacion
{
    /** Aún no comienza el proceso. */
    public const NINGUNO = 0;

    /** Postulación. */
    public const POSTULACION = 1;

    /** Set de prueba. */
    public const PRUEBA = 2;

    /** Set de simulación. */
    public const SIMULACION = 3;

    /** Set de intercambio. */
    public const INTERCAMBIO = 4;

    /** Muestras impresas. */
    public const MUESTRAS_IMPRESAS = 5;

    private function __construct()
    {
    }
}
