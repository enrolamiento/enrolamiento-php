<?php

declare(strict_types=1);

namespace Enrolamiento;

/**
 * El SDK no pudo armar el pedido y no llamó a la API: faltan credenciales o un parámetro, falta `ambiente` o no es
 * el entero 0 ni 1, una clave desconocida o una opción fuera de rango. También si falta el secreto de los webhooks.
 */
class ErrorDeConfiguracion extends EnrolamientoError
{
    /**
     * @param string $mensaje Qué corregir, sin copiar valores de parámetros ni credenciales.
     */
    public function __construct(string $mensaje)
    {
        parent::__construct($mensaje);
    }
}
