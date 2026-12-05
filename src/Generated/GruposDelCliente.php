<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated;

use Enrolamiento\Generated\Grupos\Caf;
use Enrolamiento\Generated\Grupos\Certificaciones;
use Enrolamiento\Generated\Grupos\Certificados;
use Enrolamiento\Generated\Grupos\Empresas;
use Enrolamiento\Generated\Grupos\Portabilidad;
use Enrolamiento\Generated\Grupos\Respaldos;

/**
 * Los grupos de operaciones de ClienteEnrolamiento, uno por `x-sdk-group` del contrato (guía 1).
 *
 * @internal Lo usa ClienteEnrolamiento: use los grupos desde el cliente.
 */
trait GruposDelCliente
{
    /** Las operaciones de `$cliente->caf`. */
    public readonly Caf $caf;

    /** Las operaciones de `$cliente->certificaciones`. */
    public readonly Certificaciones $certificaciones;

    /** Las operaciones de `$cliente->certificados`. */
    public readonly Certificados $certificados;

    /** Las operaciones de `$cliente->empresas`. */
    public readonly Empresas $empresas;

    /** Las operaciones de `$cliente->portabilidad`. */
    public readonly Portabilidad $portabilidad;

    /** Las operaciones de `$cliente->respaldos`. */
    public readonly Respaldos $respaldos;

    /** Crea los grupos; el constructor del cliente lo llama una vez. */
    private function iniciarGrupos(): void
    {
        $this->caf = new Caf($this);
        $this->certificaciones = new Certificaciones($this);
        $this->certificados = new Certificados($this);
        $this->empresas = new Empresas($this);
        $this->portabilidad = new Portabilidad($this);
        $this->respaldos = new Respaldos($this);
    }
}
