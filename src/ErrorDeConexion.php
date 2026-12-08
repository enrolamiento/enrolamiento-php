<?php

declare(strict_types=1);

namespace Enrolamiento;

/**
 * No llegó respuesta de la API: falló la red (`tiempoAgotado` falso) o venció `timeoutMs` (`tiempoAgotado`
 * verdadero).
 */
class ErrorDeConexion extends EnrolamientoError
{
    /** `operationId` de la operación que se llamó; `null` si el error no es de una operación. */
    public readonly ?string $operacion;

    /** `true` si venció el tiempo de espera del SDK. La API pudo recibir el pedido: puede seguir en curso. */
    public readonly bool $tiempoAgotado;

    /**
     * @param string|null $detalle Texto fijo del SDK que explica la falla y qué hacer; nunca la URL ni un valor de
     *                             parámetro. Si es `null`, se usa el texto por omisión según `$tiempoAgotado`.
     * @param \Throwable|null $anterior La excepción que causó la falla. Pásela solo si su mensaje no trae la URL ni
     *                                  credenciales: se imprime con la traza de este error.
     *
     * @internal Lo crea el SDK. La firma del constructor no es parte de la API pública y puede cambiar sin aviso:
     *     no lo instancie ni lo extienda.
     */
    public function __construct(
        ?string $operacion,
        bool $tiempoAgotado,
        ?string $detalle = null,
        ?\Throwable $anterior = null,
    ) {
        $detalle ??= $tiempoAgotado
            ? 'se agotó el tiempo de espera sin respuesta de la API. La API pudo recibir el pedido: consulte su '
                . 'estado antes de repetirlo.'
            : 'falló la conexión con la API y no llegó respuesta. La API pudo recibir el pedido: consulte su '
                . 'estado antes de repetirlo.';
        parent::__construct(
            $operacion === null ? ucfirst($detalle) : $operacion . ': ' . $detalle,
            0,
            $anterior,
        );
        $this->operacion = $operacion;
        $this->tiempoAgotado = $tiempoAgotado;
    }
}
