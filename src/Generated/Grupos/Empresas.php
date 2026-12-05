<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Grupos;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;

/**
 * Las operaciones de `$cliente->empresas`.
 *
 * La crea el cliente: úsela desde él (`$cliente->empresas`), no la cree usted.
 */
final class Empresas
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
     * Obtiene la información de la empresa.
     *
     * Operación `empresas_v1_datos` del contrato.
     *
     * @param array{Contrasenna?: string, Data?: string, representantes?: bool, rut: string} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     Actecos?: list<array{
     *         AffectoIva?: string|null,
     *         Codigo?: string|null,
     *         Nombre?: string|null,
     *         ...
     *     }>|null,
     *     Direccion?: string|null,
     *     DireccionRegional?: string|null,
     *     DocumentosHomo?: list<array{
     *         Codigo?: string|null,
     *         FechaDenegado?: string|null,
     *         FechaPermitido?: string|null,
     *         Nombre?: string|null,
     *         ...
     *     }>|null,
     *     DocumentosProd?: list<array{
     *         Codigo?: string|null,
     *         FechaDenegado?: string|null,
     *         FechaPermitido?: string|null,
     *         Nombre?: string|null,
     *         ...
     *     }>|null,
     *     FechaResolucion?: string|null,
     *     FechaResolucionHomo?: string|null,
     *     FormaActuacionRepresentantes?: string|null,
     *     Giro?: string|null,
     *     NumeroResolucion?: int,
     *     NumeroResolucionHomo?: int,
     *     RUT?: string|null,
     *     RazonSocial?: string|null,
     *     RepresentantesLegales?: list<array{
     *         FechaInicio?: string|null,
     *         Nombre?: string|null,
     *         Rut?: string|null,
     *         ...
     *     }>|null,
     *     Sucursales?: list<array{
     *         Codigo?: string|null,
     *         Direccion?: string|null,
     *         TipoDireccion?: string|null,
     *         ...
     *     }>|null,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function datos(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('empresas_v1_datos', $params, $opciones);
    }

    /**
     * Actualiza el usuario con RUT {rutUsuario} con permisos en el SII para la empresa con RUT {rutEmpresa}.
     *
     * Operación `empresas_v1_permisos` del contrato.
     *
     * @param array{
     *     Contrasenna?: string,
     *     Data?: string,
     *     ambiente?: 0|1,
     *     rutEmpresa: string,
     *     rutUsuario: string,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return bool|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function permisos(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('empresas_v1_permisos', $params, $opciones);
    }
}
