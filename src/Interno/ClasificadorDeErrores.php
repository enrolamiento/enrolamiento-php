<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

use Enrolamiento\ErrorDeApi;
use Enrolamiento\ErrorDeAutenticacion;
use Enrolamiento\ErrorDeFramework;
use Enrolamiento\ErrorDeLimite;
use Enrolamiento\ErrorDeNegocio;
use Enrolamiento\ErrorDeTiempoAgotado;

/**
 * Clasifica una respuesta de error de la API en su familia, en el orden de la guía 5 (la sección «Cómo leer un
 * error» de la guía «Errores y reintentos»).
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class ClasificadorDeErrores
{
    /** `CODIGO:resto`, con el código en mayúsculas. Sin `u`: un cuerpo con UTF-8 inválido no hace fallar la regex. */
    private const CON_CODIGO = '/^([A-Z][A-Z0-9_]*):(.*)\z/s';

    /**
     * Espacio en blanco que se recorta, como el `trim` de JavaScript donde importa: espacio, `\t`, `\n`, `\r`, NUL,
     * `\v`, `\f` y el espacio duro (U+00A0, en UTF-8). Por bytes, sin `u`, para no fallar con UTF-8 inválido.
     */
    private const BLANCO = '(?:[ \t\n\r\0\x0B\f]|\xC2\xA0)';

    /** Marcado HTML o XML: al comienzo (tras un BOM y blanco opcionales) o `<html`/`<body` en cualquier parte. */
    private const MARCADO = '/^(?:\xEF\xBB\xBF)?' . self::BLANCO . '*<(?:!doctype|html|head|body|\?xml)'
        . '|<(?:html|body)/i';

    private const MENSAJE_SIN_TEXTO = 'La API respondió con un error sin mensaje.';

    /** Para un HTML sin código: la página no la escribió la API. */
    private const MENSAJE_HTML_DE_INTERMEDIARIO = 'La API respondió con una página HTML y no con un error de la API; '
        . 'puede venir de un intermediario, como un firewall o un proxy.';

    /** Para un HTML que la API sí escribió (con código, o en el `Message` del framework). */
    private const MENSAJE_HTML = 'El mensaje del error viene en HTML y no se muestra aquí; el texto completo está '
        . 'en «cuerpo».';

    private function __construct()
    {
    }

    /**
     * Clasifica la respuesta: 409 sin código, 401, 504 sin código, código en cabecera, JSON con `Message`, `CODIGO:`
     * al comienzo del cuerpo, y el resto como `ErrorDeNegocio` sin código. Nunca lanza.
     *
     * Un mensaje en HTML (la página de un WAF o de un proxy) nunca queda como `mensaje`: se usa un texto fijo. El
     * cuerpo completo sigue en `cuerpo`.
     *
     * @param array<string,string> $cabeceras Cabeceras de la respuesta, sin importar mayúsculas. Se pasan a
     *                                        minúsculas una vez: si un nombre viene repetido, gana el último valor.
     */
    public static function clasificar(string $operacion, int $status, array $cabeceras, string $cuerpo): ErrorDeApi
    {
        $cabeceras = array_change_key_case($cabeceras, CASE_LOWER);
        $codigoEnCabecera = self::recortar($cabeceras['x-codigo-error'] ?? '');
        $codigoEnCabecera = $codigoEnCabecera === '' ? null : $codigoEnCabecera;
        $texto = self::recortar($cuerpo);

        if ($status === 409 && $codigoEnCabecera === null) {
            $porOmision = 'Se excedió el número de pedidos permitido.';
            $mensaje = self::legible($texto, $porOmision, $porOmision);
            return new ErrorDeLimite($operacion, $status, null, null, $mensaje, null, $cabeceras, $cuerpo);
        }
        if ($status === 401) {
            $porOmision = 'La API rechazó las credenciales.';
            $mensaje = self::legible(self::mensajeDeFramework($cuerpo) ?? $texto, $porOmision, $porOmision);
            return new ErrorDeAutenticacion($operacion, $status, null, null, $mensaje, null, $cabeceras, $cuerpo);
        }
        if ($status === 504 && $codigoEnCabecera === null) {
            $mensaje = 'La capa de entrada cortó el pedido a los 60 segundos; el pedido puede seguir en curso.';
            return new ErrorDeTiempoAgotado($operacion, $status, null, null, $mensaje, null, $cabeceras, $cuerpo);
        }
        if ($codigoEnCabecera !== null) {
            $reintentable = self::reintentable($cabeceras['x-reintentable'] ?? null);
            $subcodigo = null;
            $mensaje = $cuerpo;
            if (str_starts_with($cuerpo, $codigoEnCabecera . ':')) {
                [$subcodigo, $mensaje] = self::separarSubcodigo(substr($cuerpo, strlen($codigoEnCabecera) + 1));
            }
            return new ErrorDeNegocio(
                $operacion,
                $status,
                $codigoEnCabecera,
                $subcodigo,
                self::legible($mensaje, self::MENSAJE_SIN_TEXTO, self::MENSAJE_HTML),
                $reintentable,
                $cabeceras,
                $cuerpo,
            );
        }
        $mensajeDeFramework = self::mensajeDeFramework($cuerpo);
        if ($mensajeDeFramework !== null) {
            $mensaje = self::legible($mensajeDeFramework, self::MENSAJE_SIN_TEXTO, self::MENSAJE_HTML);
            return new ErrorDeFramework($operacion, $status, null, null, $mensaje, null, $cabeceras, $cuerpo);
        }
        if (preg_match(self::CON_CODIGO, $cuerpo, $partes) === 1) {
            [$subcodigo, $mensaje] = self::separarSubcodigo($partes[2]);
            return new ErrorDeNegocio(
                $operacion,
                $status,
                $partes[1],
                $subcodigo,
                self::legible($mensaje, self::MENSAJE_SIN_TEXTO, self::MENSAJE_HTML),
                null,
                $cabeceras,
                $cuerpo,
            );
        }
        $mensaje = self::legible($cuerpo, self::MENSAJE_SIN_TEXTO, self::MENSAJE_HTML_DE_INTERMEDIARIO);
        return new ErrorDeNegocio($operacion, $status, null, null, $mensaje, null, $cabeceras, $cuerpo);
    }

    /**
     * `$texto` sin el blanco del comienzo ni del final (espacio, `\t`, `\n`, `\r`, NUL, `\v`, `\f` y U+00A0). Lo usa
     * también `ErrorDeApi`, para recortar igual en todo el SDK.
     */
    public static function recortar(string $texto): string
    {
        return preg_replace('/^' . self::BLANCO . '+|' . self::BLANCO . '+\z/', '', $texto) ?? $texto;
    }

    /**
     * `SUBCODIGO:mensaje` da los dos; cualquier otro texto es mensaje sin subcódigo.
     *
     * @return array{0: ?string, 1: string}
     */
    private static function separarSubcodigo(string $resto): array
    {
        return preg_match(self::CON_CODIGO, $resto, $partes) === 1 ? [$partes[1], $partes[2]] : [null, $resto];
    }

    /**
     * El `Message` de un cuerpo JSON del framework, o `null` si el cuerpo no es un objeto JSON con `Message` de texto.
     */
    private static function mensajeDeFramework(string $cuerpo): ?string
    {
        if (!str_starts_with(self::recortar($cuerpo), '{')) {
            return null;
        }
        try {
            // Arreglo asociativo: un objeto con una clave que empieza con NUL es válido (como en Node), y como un
            // objeto de PHP lanzaría. Como Node y .NET, un byte que no es UTF-8 se lee como U+FFFD.
            $json = json_decode($cuerpo, true, 512, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\JsonException) {
            // No era JSON: se sigue como texto plano.
            return null;
        }
        if (!is_array($json) || array_is_list($json)) {
            return null;
        }
        $mensaje = $json['Message'] ?? null;
        return is_string($mensaje) ? $mensaje : null;
    }

    private static function reintentable(?string $valor): ?string
    {
        $normalizado = strtolower(self::recortar($valor ?? ''));
        return in_array($normalizado, ['si', 'no', 'desconocido'], true) ? $normalizado : null;
    }

    /**
     * `$mensaje`, o `$porOmision` si está vacío o en blanco, o `$siEsHtml` si trae marcado HTML: `mensaje` nunca
     * queda vacío ni trae la página de un WAF o de un proxy.
     */
    private static function legible(string $mensaje, string $porOmision, string $siEsHtml): string
    {
        if (self::recortar($mensaje) === '') {
            return $porOmision;
        }
        if (preg_match(self::MARCADO, $mensaje) === 1) {
            return $siEsHtml;
        }
        return $mensaje;
    }
}
