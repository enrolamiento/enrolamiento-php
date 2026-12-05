<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Grupos;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;

/**
 * Las operaciones de `$cliente->respaldos`.
 *
 * La crea el cliente: úsela desde él (`$cliente->respaldos`), no la cree usted.
 */
final class Respaldos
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
     * Consultar el estado de un respaldo MiPyme.
     *
     * Operación `respaldos_v1_consultar` del contrato.
     *
     * @param array{id: string} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     bytes: int|null,
     *     catalogo: string|null,
     *     codigo?: string|null,
     *     completo_hasta: string|null,
     *     disponible_hasta: string|null,
     *     documentos: array{emitidos: int|null, faltantes: int|null, recibidos: int|null, ...},
     *     estado: string,
     *     id: string,
     *     url: string|null,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function consultar(
        array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('respaldos_v1_consultar', $params, $opciones);
    }

    /**
     * Descargar el archivo .zip de un respaldo MiPyme.
     *
     * Operación `respaldos_v1_descargar` del contrato.
     *
     * @param array{id: string} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{url: string, vence: string, ...}|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function descargar(
        array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('respaldos_v1_descargar', $params, $opciones);
    }

    /**
     * Listar los respaldos MiPyme de una empresa.
     *
     * Operación `respaldos_v1_listar` del contrato.
     *
     * @param array{rut?: string} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     respaldos: list<array{
     *         bytes: int|null,
     *         catalogo: string|null,
     *         codigo?: string|null,
     *         completo_hasta: string|null,
     *         disponible_hasta: string|null,
     *         documentos: array{emitidos: int|null, faltantes: int|null, recibidos: int|null, ...},
     *         estado: string,
     *         id: string,
     *         url: string|null,
     *         ...
     *     }>,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function listar(
        array $params = [],
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('respaldos_v1_listar', $params, $opciones);
    }
}
