<?php

declare(strict_types=1);

namespace Enrolamiento;

/**
 * La API respondió con un status que no es 2xx. Las subclases dicen de qué familia es el error; decida por la clase
 * y por `codigo`, nunca por `mensaje`.
 *
 * La clase base, sin subclase, es además un 2xx cuyo cuerpo no es JSON (una página HTML, por ejemplo): la operación
 * pudo realizarse, así que verifique su resultado antes de repetirla. El SDK no la reintenta.
 */
class ErrorDeApi extends EnrolamientoError
{
    private const GUIA_DE_ERRORES = 'https://developers.enrolamiento.cl/docs/errores-y-reintentos/';

    private const MENSAJE_POR_OMISION = 'La API respondió con un error sin mensaje.';

    /** Status HTTP de la respuesta. */
    public readonly int $status;

    /** Código del error (`X-Codigo-Error` o lo que abre el cuerpo `CODIGO:…`); `null` si no trae. */
    public readonly ?string $codigo;

    /** Segundo segmento de `CODIGO:SUBCODIGO:mensaje`; `null` si no lo hay. */
    public readonly ?string $subcodigo;

    /** Mensaje para mostrar a una persona; nunca vacío. No decida por él: decida por `codigo`. */
    public readonly string $mensaje;

    /**
     * Cabecera `X-Reintentable` en minúsculas: `si`, `no` o `desconocido`; `null` si no vino o trae otro valor. Es la
     * clasificación del catálogo, no la decisión de la operación.
     */
    public readonly ?string $reintentable;

    /** `operationId` de la operación que se llamó. */
    public readonly string $operacion;

    /**
     * Dónde leer qué hacer con este error: la entrada de `codigo` en la guía «Errores y reintentos», o la guía misma
     * si el error no trae código.
     */
    public readonly string $urlDeAyuda;

    /**
     * Cabeceras de la respuesta, con los nombres en minúsculas.
     *
     * @var array<string,string>
     */
    public readonly array $cabeceras;

    /**
     * Cuerpo de la respuesta, completo, con los bytes tal como llegaron: puede traer bytes que no son UTF-8.
     * `mensaje`, `codigo` y `subcodigo` se leen de él como UTF-8, con un U+FFFD por cada secuencia inválida, y nunca
     * los traen.
     */
    public readonly string $cuerpo;

    /**
     * @param string $operacion `operationId` de la operación que se llamó.
     * @param string $mensaje Mensaje para una persona; si viene vacío o en blanco, se usa uno por omisión.
     * @param string|null $reintentable `si`, `no`, `desconocido` o `null`.
     * @param array<string,string> $cabeceras Cabeceras de la respuesta; los nombres se guardan en minúsculas.
     *
     * @internal Lo crea el SDK. La firma del constructor no es parte de la API pública y puede cambiar sin aviso:
     *     no lo instancie ni lo extienda.
     */
    public function __construct(
        string $operacion,
        int $status,
        ?string $codigo,
        ?string $subcodigo,
        string $mensaje,
        ?string $reintentable,
        array $cabeceras,
        string $cuerpo,
    ) {
        $mensaje = Interno\ClasificadorDeErrores::recortar($mensaje) === '' ? self::MENSAJE_POR_OMISION : $mensaje;
        $conCodigo = $codigo === null ? '' : ' ' . $codigo . ($subcodigo === null ? '' : ':' . $subcodigo);
        parent::__construct($operacion . ' (HTTP ' . $status . ')' . $conCodigo . ': ' . $mensaje);

        $this->status = $status;
        $this->codigo = $codigo;
        $this->subcodigo = $subcodigo;
        $this->mensaje = $mensaje;
        $this->reintentable = $reintentable;
        $this->operacion = $operacion;
        $this->urlDeAyuda = $codigo === null
            ? self::GUIA_DE_ERRORES
            : self::GUIA_DE_ERRORES . '#error-' . rawurlencode($codigo);
        $this->cabeceras = array_change_key_case($cabeceras, CASE_LOWER);
        $this->cuerpo = $cuerpo;
    }
}
