<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Grupos;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;

/**
 * Las operaciones de `$cliente->certificaciones->v1`.
 *
 * La crea el cliente: úsela desde él (`$cliente->certificaciones->v1`), no la cree usted.
 */
final class CertificacionesV1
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
     * Operación `certificaciones_v1_actualizar` del contrato.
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
        return ($this->llamar)('certificaciones_v1_actualizar', $params, $opciones);
    }

    /**
     * Actualiza casillas de intercambio en el SII para la empresa en el ambiente de producción.
     *
     * Operación `certificaciones_v1_actualizar_casillas_intercambio` del contrato.
     *
     * @param array{
     *     Contrasenna?: string,
     *     Data?: string,
     *     ambiente?: 0|1,
     *     correoContactoEmpresa: string,
     *     correoContactoSii: string,
     *     rut: string,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return bool|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function actualizarCasillasIntercambio(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('certificaciones_v1_actualizar_casillas_intercambio', $params, $opciones);
    }

    /**
     * Buscar certificación, especificando un set de filtros.
     *
     * Operación `certificaciones_v1_buscar` del contrato.
     *
     * @param array{
     *     Estado?: string,
     *     Estapa?: string,
     *     Fecha?: string,
     *     PasoEnSII?: string,
     *     RUT?: string,
     *     cantidadPorPagina: int,
     *     pagina: int,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return list<array{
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
     * }>|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function buscar(
        array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('certificaciones_v1_buscar', $params, $opciones);
    }

    /**
     * Obtener los datos de una certificación, dado el RUT de la empresa.
     *
     * Operación `certificaciones_v1_consultar` del contrato.
     *
     * @param array{rut: string} $params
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
    public function consultar(
        array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('certificaciones_v1_consultar', $params, $opciones);
    }

    /**
     * Crear una nueva certificación.
     *
     * Operación `certificaciones_v1_crear` del contrato.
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
        return ($this->llamar)('certificaciones_v1_crear', $params, $opciones);
    }

    /**
     * Declarar cumplimiento a la certificación en curso.
     *
     * Operación `certificaciones_v1_declarar_cumplimiento` del contrato.
     *
     * @param array{
     *     Contrasenna?: string,
     *     Data?: string,
     *     correoContactoEmpresa?: string,
     *     correoContactoSii?: string,
     *     rut: string,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return bool|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function declararCumplimiento(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('certificaciones_v1_declarar_cumplimiento', $params, $opciones);
    }

    /**
     * Iniciar el proceso de certificación.
     *
     * Operación `certificaciones_v1_iniciar` del contrato.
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
        return ($this->llamar)('certificaciones_v1_iniciar', $params, $opciones);
    }

    /**
     * Reinicia la certificación, eliminando todos los datos generados para la misma.
     *
     * Operación `certificaciones_v1_reiniciar` del contrato.
     *
     * @param array{
     *     Certificado?: array{Contrasenna: string, Data: string}|null,
     *     Direccion?: string|null,
     *     DireccionRegional?: string|null,
     *     Giro?: string|null,
     *     Motivo?: string|null,
     *     Paso?: int,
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
    public function reiniciar(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('certificaciones_v1_reiniciar', $params, $opciones);
    }

    /**
     * Muestra estadísticas de las certificaciones.
     *
     * Operación `certificaciones_v1_stats` del contrato.
     *
     * @param array{} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     PorEstado?: array<string, int>|null,
     *     PorEtapa?: array<string, int>|null,
     *     PorPasoEnSII?: array<string, int>|null,
     *     Total?: int,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function stats(
        array $params = [],
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('certificaciones_v1_stats', $params, $opciones);
    }
}
