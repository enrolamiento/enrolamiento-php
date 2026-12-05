<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Enums;

/**
 * Procesos que se pueden reiniciar de la certificación.
 *
 * Los valores del enum `ReiniciarProceso` del contrato. La API los envía y los recibe como enteros, y puede
 * sumar otros: compare con estas constantes sin suponer que la lista está completa.
 */
final class ReiniciarProceso
{
    /** Reiniciar la certificación para que comience desde el set de prueba nuevamente. */
    public const CERTIFICACION = 0;

    /** Rehacer solo las muestras impresas y enviarlas al SII. */
    public const MUESTRAS_IMPRESAS = 1;

    /** Continuar la certificación que estaba en verificación SII. */
    public const VERIFICACION_SII = 2;

    private function __construct()
    {
    }
}
