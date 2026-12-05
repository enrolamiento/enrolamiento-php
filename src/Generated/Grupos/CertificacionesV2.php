<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Grupos;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;

/**
 * Las operaciones de `$cliente->certificaciones->v2`.
 *
 * La crea el cliente: úsela desde él (`$cliente->certificaciones->v2`), no la cree usted.
 */
final class CertificacionesV2
{
    /** @var \Closure(string, array<array-key, mixed>, array<array-key, mixed>): mixed */
    private readonly \Closure $llamar;

    /**
     * @internal La crea ClienteEnrolamiento.
     */
    public function __construct(ClienteEnrolamiento $cliente)
    {
        $this->llamar = $cliente->llamarJson(...);
    }

    /**
     * Para `var_dump` y `print_r`: sin el cliente (ni sus credenciales), solo los subgrupos.
     *
     * @return array{}
     */
    public function __debugInfo(): array
    {
        return [];
    }

    /**
     * Actualizar los datos de una certificación.
     *
     * Operación `certificaciones_v2_actualizar` del contrato.
     *
     * @param array{
     *     Certificado?: array{Contrasenna: string, Data: string}|null,
     *     Direccion?: string|null,
     *     DireccionRegional?: string|null,
     *     Giro?: string|null,
     *     Productos?: list<array{Nombre?: string|null, Precio?: int}>|null,
     *     RazonSocial?: string|null,
     *     Referencia?: string|null,
     *     Servicios?: list<array{Nombre?: string|null, Precio?: int}>|null,
     *     Sets?: list<int>|null,
     *     rut: string,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return bool|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function actualizar(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('certificaciones_v2_actualizar', $params, $opciones);
    }

    /**
     * Crear una nueva certificación.
     *
     * Operación `certificaciones_v2_crear` del contrato.
     *
     * @param array{
     *     CertData?: string,
     *     Contrasenna?: string,
     *     Sets?: list<int>|null,
     *     TodosSets?: bool,
     *     rut: string,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     Actecos?: list<array{
     *         AffectoIva?: string|null,
     *         Codigo?: string|null,
     *         Nombre?: string|null,
     *         ...
     *     }>|null,
     *     ClasificacionError?: int,
     *     CodigoError?: string|null,
     *     Comentario?: string|null,
     *     Direccion?: string|null,
     *     DireccionModificada?: string|null,
     *     DireccionRegional?: string|null,
     *     DireccionRegionalModificada?: string|null,
     *     Estado?: int,
     *     Etapa?: int,
     *     Fecha?: string,
     *     FechaEstado?: string,
     *     Giro?: string|null,
     *     GiroModificado?: string|null,
     *     HorasEnEstado?: int|null,
     *     PasoEnSII?: int,
     *     Productos?: list<array{Nombre?: string|null, Precio?: int, ...}>|null,
     *     RUT?: string|null,
     *     RazonSocial?: string|null,
     *     RazonSocialModificada?: string|null,
     *     Reinicios?: int,
     *     Servicios?: list<array{Nombre?: string|null, Precio?: int, ...}>|null,
     *     Sets?: list<int>|null,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function crear(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('certificaciones_v2_crear', $params, $opciones);
    }

    /**
     * Iniciar el proceso de certificación.
     *
     * Operación `certificaciones_v2_iniciar` del contrato.
     *
     * @param array{
     *     Certificado?: array{Contrasenna: string, Data: string}|null,
     *     Direccion?: string|null,
     *     DireccionRegional?: string|null,
     *     Giro?: string|null,
     *     Productos?: list<array{Nombre?: string|null, Precio?: int}>|null,
     *     RazonSocial?: string|null,
     *     Referencia?: string|null,
     *     Servicios?: list<array{Nombre?: string|null, Precio?: int}>|null,
     *     Sets?: list<int>|null,
     *     rut: string,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return bool|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function iniciar(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('certificaciones_v2_iniciar', $params, $opciones);
    }
}
