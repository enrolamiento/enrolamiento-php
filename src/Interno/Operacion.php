<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

/**
 * Lo que el SDK necesita saber de una operación del contrato para armar su pedido: los campos de la operación en
 * `contract/catalog.json` (README de sdk-conformance, «El catálogo»), sin `resumen`, `parametros` ni `respuesta`, que
 * solo usa el generador. Las instancias salen de {@see \Enrolamiento\Generated\Operaciones::todas()}.
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class Operacion
{
    /**
     * @param string $id El `operationId` del contrato.
     * @param list<string> $grupo `x-sdk-group` partido en sus puntos (`['certificaciones', 'v1']`).
     * @param string $nombre `x-sdk-name` tal cual (`anulacion_masiva.anular`).
     * @param 'GET'|'POST'|'PUT'|'DELETE' $metodo
     * @param string $ruta La plantilla, p. ej. `/v1/caf/{rut}/descargar/{tipoDocumento}/{cantidad}`.
     * @param list<string> $enRuta Los parámetros de ruta, en el orden de la plantilla.
     * @param list<string> $enQuery Los parámetros de query, ordenados.
     * @param array<string,string> $enCabecera Nombre en el SDK → cabecera HTTP (`consultarSii` → `X-Consultar-Sii`).
     * @param list<string> $enCuerpo Las propiedades del cuerpo JSON, ordenadas; `[]` si no lleva cuerpo.
     * @param 'plano'|'ninguno' $cuerpo `plano`: las propiedades de `enCuerpo` van en un objeto JSON.
     * @param bool $idempotente `true` solo si el contrato la marca con `x-idempotente: true`.
     * @param bool $irreversible `true` solo si el contrato la marca con `x-irreversible: true`.
     * @param 'no'|'query'|'ruta' $ambiente Dónde recibe `ambiente`.
     * @param bool $ambienteObligatorio Si es `true`, no se envía sin `ambiente` (guía 2).
     * @param array<string,string> $queryFija Parámetros de query que van siempre, con ese valor.
     * @param array{automatico: list<string>, manual: list<string>, nunca: list<string>} $reintentable Los códigos
     *     de `x-reintentable` del contrato.
     */
    public function __construct(
        public readonly string $id,
        public readonly array $grupo,
        public readonly string $nombre,
        public readonly string $metodo,
        public readonly string $ruta,
        public readonly array $enRuta,
        public readonly array $enQuery,
        public readonly array $enCabecera,
        public readonly array $enCuerpo,
        public readonly string $cuerpo,
        public readonly bool $idempotente,
        public readonly bool $irreversible,
        public readonly string $ambiente,
        public readonly bool $ambienteObligatorio,
        public readonly array $queryFija,
        public readonly array $reintentable,
    ) {
    }
}
