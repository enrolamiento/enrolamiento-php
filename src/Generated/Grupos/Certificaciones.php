<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Grupos;

use Enrolamiento\ClienteEnrolamiento;

/**
 * Las operaciones de `$cliente->certificaciones`.
 *
 * La crea el cliente: úsela desde él (`$cliente->certificaciones`), no la cree usted.
 */
final class Certificaciones
{
    /** Las operaciones de `$cliente->certificaciones->v1`. */
    public readonly CertificacionesV1 $v1;

    /** Las operaciones de `$cliente->certificaciones->v2`. */
    public readonly CertificacionesV2 $v2;

    /**
     * @internal La crea ClienteEnrolamiento.
     */
    public function __construct(ClienteEnrolamiento $cliente)
    {
        $this->v1 = new CertificacionesV1($cliente);
        $this->v2 = new CertificacionesV2($cliente);
    }

    /**
     * Para `var_dump` y `print_r`: sin el cliente (ni sus credenciales), solo los subgrupos.
     *
     * @return array<string, object>
     */
    public function __debugInfo(): array
    {
        return ['v1' => $this->v1, 'v2' => $this->v2];
    }
}
