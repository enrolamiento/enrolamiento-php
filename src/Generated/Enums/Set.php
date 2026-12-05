<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Enums;

/**
 * Sets posibles a certificar.
 *
 * Los valores del enum `Set` del contrato. La API los envía y los recibe como enteros, y puede
 * sumar otros: compare con estas constantes sin suponer que la lista está completa.
 */
final class Set
{
    /** SET Básico (33, 56, 61) */
    public const SET_BASICO = 33;

    /** SET Factura Exento (34, 56, 61) */
    public const SET_EXENTO = 34;

    /** SET Boleta Afecta (39, 61) */
    public const SET_BOLETA_AFECTA = 39;

    /** SET Boleta Exenta. (41, 61) */
    public const SET_BOLETA_EXENTA = 41;

    /** Set Liquidación (43) */
    public const SET_LIQUIDACION = 43;

    /** Set Factura Compra (46, 56, 61) */
    public const SET_FACTURA_COMPRA = 46;

    /** SET Guía de despacho (52) */
    public const SET_GUIA_DESPACHO = 52;

    /** SET Exportación (110, 111, 112) */
    public const SET_EXPORTACION = 110;

    private function __construct()
    {
    }
}
