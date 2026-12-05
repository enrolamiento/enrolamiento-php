<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Enums;

/**
 * Clasificaciones de los tipos de errores.
 *
 * Los valores del enum `ClasificacionError` del contrato. La API los envía y los recibe como enteros, y puede
 * sumar otros: compare con estas constantes sin suponer que la lista está completa.
 */
final class ClasificacionError
{
    /** No se encuentra en error. */
    public const NINGUNO = 0;

    /** Error del sistema. Este debe resolverse en enrolamiento. */
    public const SISTEMA = 1;

    /** El usuario de la plataforma de enrolamiento puede resolver el problema. */
    public const ADMIN = 2;

    /** El cliente debe resolver la situación. */
    public const CLIENTE = 3;

    private function __construct()
    {
    }
}
