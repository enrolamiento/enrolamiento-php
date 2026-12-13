<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Grupos;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;

/**
 * Las operaciones de `$cliente->portabilidad`.
 *
 * La crea el cliente: úsela desde él (`$cliente->portabilidad`), no la cree usted.
 */
final class Portabilidad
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
     * Consultar el estado de la portabilidad de una empresa.
     *
     * Operación `portabilidad_v1_estado` del contrato.
     *
     * @param array{rut?: string} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     accion: array{codigo: string, ...}|null,
     *     actualizado: string,
     *     avance: array{
     *         completos: int|null,
     *         etapa: string,
     *         listados: int|null,
     *         proximo_intento: string|null,
     *         ...
     *     }|null,
     *     etapas: list<array{clave: string, estado: string, ...}>,
     *     finalizada: bool,
     *     pantalla: string,
     *     paso: int,
     *     resolucion: array{fecha: string|null, numero: int, ...}|null,
     *     resumen: array{emitidos: int|null, faltantes: int|null, recibidos: int|null, ...}|null,
     *     rut: string,
     *     siguiente_consulta_en: int,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function estado(
        array $params = [],
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('portabilidad_v1_estado', $params, $opciones);
    }

    /**
     * Crear una sesión del widget de portabilidad para una empresa.
     *
     * Operación `portabilidad_v1_sesiones` del contrato.
     *
     * @param array{
     *     email?: string|null,
     *     escenario?: string|null,
     *     prueba?: bool,
     *     referencia_externa?: string|null,
     *     rut: string,
     *     url_retorno?: string|null,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     client_secret: string,
     *     escenario: string|null,
     *     expira: string,
     *     id: string,
     *     prueba: bool,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function sesiones(
        array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('portabilidad_v1_sesiones', $params, $opciones);
    }
}
