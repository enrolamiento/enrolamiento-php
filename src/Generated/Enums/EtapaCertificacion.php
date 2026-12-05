<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Enums;

/**
 * Etapas por las que transita la certificación.
 *
 * Los valores del enum `EtapaCertificacion` del contrato. La API los envía y los recibe como enteros, y puede
 * sumar otros: compare con estas constantes sin suponer que la lista está completa.
 */
final class EtapaCertificacion
{
    /** En verificación del SII. Usualmente el representante legal puede tener situaciones pendientes en el SII. */
    public const VERIFICACION_SII = 0;

    /** Ingreso de datos. */
    public const INGRESO_DATOS = 1;

    /** Proceso en el SII. */
    public const CONFIGURACION_SII = 2;

    /** Declaración final. */
    public const DECLARACION_FINAL = 3;

    /** Finalizada */
    public const COMPLETADA = 4;

    private function __construct()
    {
    }
}
