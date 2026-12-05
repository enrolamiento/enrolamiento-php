<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Grupos;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;

/**
 * Las operaciones de `$cliente->certificados`.
 *
 * La crea el cliente: úsela desde él (`$cliente->certificados`), no la cree usted.
 */
final class Certificados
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
     * Descargar un certificado desde E-Cert.
     *
     * Operación `certificados_v1_descargar_e_cert` del contrato.
     *
     * @param array{Contrasenna?: string|null, ContrasennaPfx?: string|null, Usuario?: string|null} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return string|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function descargarECert(
        #[\SensitiveParameter] array $params = [],
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('certificados_v1_descargar_e_cert', $params, $opciones);
    }

    /**
     * Solicita un certificado.
     *
     * Operación `certificados_v1_solicitar` del contrato.
     *
     * @param array{
     *     Empresa?: array{
     *         Area?: string|null,
     *         Ciudad: string,
     *         Comuna: string,
     *         Direccion: string,
     *         Nombre: string,
     *         Region: string,
     *         Rut: string,
     *     }|null,
     *     Subscriptor?: array{
     *         ApeMaterno?: string|null,
     *         ApePaterno: string,
     *         Ciudad: string,
     *         Comuna: string,
     *         CopiaCedula: string,
     *         Correo: string,
     *         Direccion: string,
     *         Nombre: string,
     *         Region: string,
     *         Rut: string,
     *         Serie: string,
     *         Telefono: string,
     *     }|null,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return string|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function solicitar(
        array $params = [],
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('certificados_v1_solicitar', $params, $opciones);
    }

    /**
     * Valida que el certificado tenga permisos para la empresa.
     *
     * Operación `certificados_v1_validar` del contrato.
     *
     * @param array{Contrasenna?: string, Data?: string, actualizar?: bool, ambiente?: 0|1, rut: string} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return bool|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function validar(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('certificados_v1_validar', $params, $opciones);
    }
}
