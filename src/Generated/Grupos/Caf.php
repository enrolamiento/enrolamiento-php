<?php

// Generado por tools/generate.php desde contract/catalog.json. No editar a mano: corra `composer generate`.

declare(strict_types=1);

namespace Enrolamiento\Generated\Grupos;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;

/**
 * Las operaciones de `$cliente->caf`.
 *
 * La crea el cliente: úsela desde él (`$cliente->caf`), no la cree usted.
 */
final class Caf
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
     * Anular folios emitidos de forma masiva para un CAF.
     *
     * **Irreversible.** No se puede deshacer: revise los parámetros antes de llamar.
     *
     * Operación `caf_v1_anulacion_masiva_anular` del contrato.
     *
     * @param array{
     *     Contrasenna?: string,
     *     Data?: string,
     *     ambiente?: 0|1,
     *     consultarSii?: string,
     *     folioFinal: int,
     *     folioInicial: int,
     *     mensaje?: string,
     *     rut: string,
     *     tipoDocumento: int,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{Anulados?: int, ...}|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function anulacionMasivaAnular(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('caf_v1_anulacion_masiva_anular', $params, $opciones);
    }

    /**
     * Consultar el listado de folios emitidos para anulación masiva.
     *
     * Operación `caf_v1_anulacion_masiva_listar` del contrato.
     *
     * @param array{Contrasenna?: string, Data?: string, ambiente?: 0|1, rut: string, tipoDocumento: int} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     Cafs?: list<array{
     *         Cantidad?: int,
     *         Dueno?: string|null,
     *         Fecha?: string|null,
     *         FolioFinal?: int,
     *         FolioInicial?: int,
     *         RUTDueno?: string|null,
     *         ...
     *     }>|null,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function anulacionMasivaListar(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('caf_v1_anulacion_masiva_listar', $params, $opciones);
    }

    /**
     * Consultar los rangos de folios anulados para el tipo de documento.
     *
     * Operación `caf_v1_anulados` del contrato.
     *
     * @param array{Contrasenna?: string, Data?: string, ambiente?: 0|1, rut: string, tipoDocumento: int} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     Estado?: string|null,
     *     Rangos?: list<array{Cantidad?: int, FolioFinal?: int, FolioInicial?: int, ...}>|null,
     *     Rut?: string|null,
     *     TipoDocumento?: int,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function anulados(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('caf_v1_anulados', $params, $opciones);
    }

    /**
     * Anular un rango de folios en el SII.
     *
     * **Irreversible.** No se puede deshacer: revise los parámetros antes de llamar.
     *
     * Operación `caf_v1_anular` del contrato.
     *
     * @param array{
     *     Contrasenna?: string,
     *     Data?: string,
     *     ambiente?: 0|1,
     *     cafFinal?: int,
     *     cafInicial?: int,
     *     fin: int,
     *     inicio: int,
     *     rut: string,
     *     tipoDocumento: int,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return bool|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function anular(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('caf_v1_anular', $params, $opciones);
    }

    /**
     * Consultar el último folio emitido para el tipo de documento.
     *
     * Operación `caf_v1_consulta` del contrato.
     *
     * @param array{
     *     Contrasenna?: string,
     *     Data?: string,
     *     ambiente?: 0|1,
     *     mesesVentana?: int,
     *     rut: string,
     *     tipoDocumento: int,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     Cafs?: list<array{
     *         Cantidad?: int,
     *         FechaAutorizacion?: string|null,
     *         FolioFinal?: int,
     *         FolioInicial?: int,
     *         ...
     *     }>|null,
     *     ConsultadoEn?: string|null,
     *     Fuente?: string|null,
     *     MesesRecorridos?: int|null,
     *     MesesVentanaEfectiva?: int|null,
     *     Pendiente?: array{Id?: string|null, Periodo?: string|null, ...}|null,
     *     PeriodoUltimaEmision?: string|null,
     *     Reintentable?: bool|null,
     *     ReintentarEnSegundos?: int|null,
     *     UltimoAnulado?: int|null,
     *     UltimoAnuladoEstado?: string|null,
     *     UltimoEnviado?: int|null,
     *     UltimoEnviadoEstado?: string|null,
     *     UltimoFolioAutorizado?: int|null,
     *     VentanaCubreTodosLosCaf?: bool|null,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function consulta(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('caf_v1_consulta', $params, $opciones);
    }

    /**
     * Descargar un CAF desde el SII.
     *
     * Operación `caf_v1_descargar` del contrato.
     *
     * @param array{
     *     Contrasenna?: string,
     *     Data?: string,
     *     ambiente?: 0|1,
     *     cantidad: int,
     *     consultarSii?: string,
     *     descargarCafAntiguos?: bool,
     *     rut: string,
     *     tipoDocumento: int,
     *     ultimoFolio?: int,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return string|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function descargar(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('caf_v1_descargar', $params, $opciones);
    }

    /**
     * Consultar en el SII, CAF por CAF, los tramos de folios disponibles, utilizados y anulados de un rango.
     *
     * Operación `caf_v1_detalle_folios` del contrato.
     *
     * @param array{
     *     Contrasenna?: string,
     *     Data?: string,
     *     ambiente?: 0|1,
     *     folioFinal: int,
     *     folioInicial: int,
     *     rut: string,
     *     tipoDocumento: int,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     Cafs?: list<array{
     *         Anulados?: int,
     *         CafFinal?: int,
     *         CafInicial?: int,
     *         Disponibles?: int,
     *         DisponiblesSinVerificar: bool,
     *         Fecha?: string|null,
     *         Rangos?: array{
     *             Anulados?: list<array{FolioFinal?: int, FolioInicial?: int, ...}>|null,
     *             Disponibles?: list<array{FolioFinal?: int, FolioInicial?: int, ...}>|null,
     *             Utilizados?: list<array{FolioFinal?: int, FolioInicial?: int, ...}>|null,
     *             ...
     *         }|null,
     *         Utilizados?: int,
     *         ...
     *     }>|null,
     *     FolioFinal?: int,
     *     FolioInicial?: int,
     *     FoliosFueraDeCaf?: list<array{FolioFinal?: int, FolioInicial?: int, ...}>|null,
     *     Rut?: string|null,
     *     TipoDocumento?: int,
     *     Totales?: array{Anulados?: int, Disponibles?: int, Utilizados?: int, ...}|null,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function detalleFolios(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('caf_v1_detalle_folios', $params, $opciones);
    }

    /**
     * Consultar en el SII, CAF por CAF, los tramos de folios disponibles, utilizados y anulados de todos los CAF de un tipo.
     *
     * Operación `caf_v1_detalle_folios_todos` del contrato.
     *
     * @param array{Contrasenna?: string, Data?: string, ambiente?: 0|1, rut: string, tipoDocumento: int} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     Cafs?: list<array{
     *         Anulados?: int,
     *         CafFinal?: int,
     *         CafInicial?: int,
     *         Disponibles?: int,
     *         DisponiblesSinVerificar: bool,
     *         Fecha?: string|null,
     *         Rangos?: array{
     *             Anulados?: list<array{FolioFinal?: int, FolioInicial?: int, ...}>|null,
     *             Disponibles?: list<array{FolioFinal?: int, FolioInicial?: int, ...}>|null,
     *             Utilizados?: list<array{FolioFinal?: int, FolioInicial?: int, ...}>|null,
     *             ...
     *         }|null,
     *         Utilizados?: int,
     *         ...
     *     }>|null,
     *     FolioFinal?: int,
     *     FolioInicial?: int,
     *     FoliosFueraDeCaf?: list<array{FolioFinal?: int, FolioInicial?: int, ...}>|null,
     *     Rut?: string|null,
     *     TipoDocumento?: int,
     *     Totales?: array{Anulados?: int, Disponibles?: int, Utilizados?: int, ...}|null,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function detalleFoliosTodos(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('caf_v1_detalle_folios_todos', $params, $opciones);
    }

    /**
     * Consultar en el SII el estado de un rango de folios: disponibles, utilizados y anulados.
     *
     * Operación `caf_v1_estado_folios` del contrato.
     *
     * @param array{
     *     Contrasenna?: string,
     *     Data?: string,
     *     ambiente?: 0|1,
     *     folioFinal: int,
     *     folioInicial: int,
     *     rut: string,
     *     tipoDocumento: int,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     Anulados?: int,
     *     Cantidad?: int,
     *     Disponibles?: int,
     *     FolioFinal?: int,
     *     FolioInicial?: int,
     *     Rut?: string|null,
     *     TipoDocumento?: int,
     *     Utilizados?: int,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function estadoFolios(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('caf_v1_estado_folios', $params, $opciones);
    }

    /**
     * Listar los CAF que el SII tiene autorizados para la empresa y el tipo de documento, en el ambiente pedido.
     *
     * Operación `caf_v1_listar` del contrato.
     *
     * @param array{Contrasenna?: string, Data?: string, ambiente?: 0|1, rut: string, tipoDocumento: int} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     Cafs?: list<array{
     *         Cantidad?: int,
     *         Dueno?: string|null,
     *         Fecha?: string|null,
     *         FolioFinal?: int,
     *         FolioInicial?: int,
     *         RUTDueno?: string|null,
     *         ...
     *     }>|null,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function listar(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('caf_v1_listar', $params, $opciones);
    }

    /**
     * Olvidar la memoria de rechazos del SII de una empresa. Solo para operaciones.
     *
     * Operación `caf_v1_memoria` del contrato.
     *
     * @param array{rut: string} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return int|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function olvidarMemoria(
        array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('caf_v1_memoria', $params, $opciones);
    }

    /**
     * Reobtener un CAF ya timbrado desde el SII: el último o, con folioInicial, el que empieza en ese folio.
     *
     * Operación `caf_v1_reobtener` del contrato.
     *
     * @param array{
     *     Contrasenna?: string,
     *     Data?: string,
     *     ambiente?: 0|1,
     *     descargarCafAntiguos?: bool,
     *     folioInicial?: int,
     *     rut: string,
     *     tipoDocumento: int,
     * } $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return string|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function reobtener(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('caf_v1_reobtener', $params, $opciones);
    }

    /**
     * Revisar en el SII qué CAF vencidos de la empresa todavía tienen folios disponibles, que hay que anular.
     *
     * Operación `caf_v1_vencidos` del contrato.
     *
     * @param array{Contrasenna?: string, Data?: string, ambiente?: 0|1, continuar?: string, rut: string} $params
     * @param array{timeoutMs?: int, maxReintentos?: int, cabeceras?: array<string, string>} $opciones
     *
     * @return array{
     *     Ambiente: int,
     *     Completo: bool,
     *     Continuar: string|null,
     *     Fecha: string|null,
     *     PorAnular: list<array{
     *         CafFinal: int,
     *         CafInicial: int,
     *         Disponibles: int,
     *         Fecha: string|null,
     *         FechaVencimiento: string|null,
     *         TipoDocumento: int,
     *         TramosDisponibles: list<array{FolioFinal?: int, FolioInicial?: int, ...}>|null,
     *         ...
     *     }>|null,
     *     Resumen: array{CafPorAnular: int, CafVencidosRevisados: int, FoliosPorAnular: int, ...}|null,
     *     Rut: string|null,
     *     SinRevisar: list<array{
     *         FolioFinal: int|null,
     *         FolioInicial: int|null,
     *         Motivo: string|null,
     *         TipoDocumento: int,
     *         ...
     *     }>|null,
     *     ...
     * }|null
     *
     * @throws EnrolamientoError ErrorDeConfiguracion sin enviar nada si los parámetros, las opciones o las
     *     credenciales no sirven; ErrorDeApi o ErrorDeConexion si el pedido falla, tras los reintentos.
     */
    public function vencidos(
        #[\SensitiveParameter] array $params,
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        return ($this->llamar)('caf_v1_vencidos', $params, $opciones);
    }
}
