<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Enums;

/**
 * Posible estados de la certificación.
 *
 * Los valores del enum `EstadoCertificacion` del contrato. La API los envía y los recibe como enteros, y puede
 * sumar otros: compare con estas constantes sin suponer que la lista está completa.
 */
final class EstadoCertificacion
{
    /** Creada, pero no comenzada aún. */
    public const CREADA = 0;

    /** En progreso. */
    public const EN_PROGRESO = 1;

    /** Finalizada. */
    public const COMPLETADA = 2;

    /** Con error */
    public const ERROR = 3;

    private function __construct()
    {
    }
}
