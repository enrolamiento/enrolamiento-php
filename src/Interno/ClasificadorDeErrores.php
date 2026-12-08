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
    /**
     * `CODIGO:resto`, con el código en mayúsculas. Sin `u`: un cuerpo con UTF-8 inválido no hace fallar la regex. Si
     * `preg_match` falla (`false`), se lee como «sin código» y el texto sigue revisado por `legible()`.
     */
    private const CON_CODIGO = '/^([A-Z][A-Z0-9_]*):(.*)\z/s';

    /** Blanco de un byte que se recorta: espacio, `\t`, `\n`, `\r`, NUL, `\v` y `\f`. */
    private const BLANCO_DE_UN_BYTE = " \t\n\r\0\x0B\f";

    /** Blanco de varios bytes que se recorta, en UTF-8: el espacio duro (U+00A0) y el BOM (U+FEFF). */
    private const BLANCO_DE_VARIOS_BYTES = ["\xC2\xA0", "\xEF\xBB\xBF"];

    /**
     * El mismo blanco, para una regex. Por bytes, sin `u`, para no fallar con UTF-8 inválido. Repítalo solo con un
     * cuantificador posesivo (`*+`, `++`): sin JIT, un grupo con `*` agota el límite de recursión de PCRE con unos
     * 20 000 caracteres en blanco.
     */
    private const BLANCO = '(?:[ \t\n\r\0\x0B\f]|\xC2\xA0|\xEF\xBB\xBF)';

    /**
     * Marcado HTML o XML: al comienzo, tras blanco opcional (BOM incluido), `<!doctype`, `<?xml` o la etiqueta
     * `html`, `head` o `body`; o la etiqueta `html` o `body` en cualquier parte. La etiqueta tiene que terminar ahí,
     * o el texto con ella (`<header>` y `<bodyguard>` no cuentan; un `<html` cortado al final, sí).
     */
    private const MARCADO = '/^' . self::BLANCO . '*+<(?:!doctype|\?xml|(?:html|head|body)(?=[\s>\/]|\z))'
        . '|<(?:html|body)(?=[\s>\/]|\z)/i';

    private const MENSAJE_SIN_TEXTO = 'La API respondió con un error sin mensaje.';

    /** Para un HTML sin código: la página no la escribió la API. */
    private const MENSAJE_HTML_DE_INTERMEDIARIO = 'La API respondió con una página HTML y no con un error de la API; '
        . 'puede venir de un intermediario, como un firewall o un proxy.';

    /** Para un HTML que la API sí escribió (con código, o en el `Message` del framework). */
    private const MENSAJE_HTML = 'El mensaje del error viene en HTML y no se muestra aquí; la respuesta completa está '
        . 'en el error.';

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
     * `$texto` sin el blanco del comienzo ni del final (espacio, `\t`, `\n`, `\r`, NUL, `\v`, `\f`, U+00A0 y
     * U+FEFF), como el `trim` de JavaScript donde importa. Lo usa también `ErrorDeApi`, para recortar igual en todo el
     * SDK.
     *
     * Recorre los bytes en vez de usar una regex: es lineal y no puede fallar. Una regex que recorta el final prueba
     * desde cada posición de una racha de blanco interior (cuadrática: 100 000 espacios entre dos letras tardan más de
     * un minuto sin JIT), y `preg_replace` devuelve `null` si agota un límite de PCRE.
     */
    public static function recortar(string $texto): string
    {
        $inicio = 0;
        $fin = strlen($texto);
        while ($inicio < $fin) {
            $largo = self::largoDelBlancoEn($texto, $inicio, $fin);
            if ($largo === 0) {
                break;
            }
            $inicio += $largo;
        }
        while ($fin > $inicio) {
            $largo = self::largoDelBlancoAntesDe($texto, $inicio, $fin);
            if ($largo === 0) {
                break;
            }
            $fin -= $largo;
        }
        return substr($texto, $inicio, $fin - $inicio);
    }

    /** Cuántos bytes de blanco empiezan en `$posicion` (0 si ninguno), sin pasar de `$fin`. */
    private static function largoDelBlancoEn(string $texto, int $posicion, int $fin): int
    {
        if (str_contains(self::BLANCO_DE_UN_BYTE, $texto[$posicion])) {
            return 1;
        }
        foreach (self::BLANCO_DE_VARIOS_BYTES as $blanco) {
            $largo = strlen($blanco);
            if ($posicion + $largo <= $fin && substr($texto, $posicion, $largo) === $blanco) {
                return $largo;
            }
        }
        return 0;
    }

    /** Cuántos bytes de blanco terminan justo antes de `$fin` (0 si ninguno), sin pasar de `$inicio`. */
    private static function largoDelBlancoAntesDe(string $texto, int $inicio, int $fin): int
    {
        if (str_contains(self::BLANCO_DE_UN_BYTE, $texto[$fin - 1])) {
            return 1;
        }
        foreach (self::BLANCO_DE_VARIOS_BYTES as $blanco) {
            $largo = strlen($blanco);
            if ($fin - $largo >= $inicio && substr($texto, $fin - $largo, $largo) === $blanco) {
                return $largo;
            }
        }
        return 0;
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
     *
     * Si PCRE no puede decidir (`preg_match` devuelve `false` al agotar un límite), el texto se trata como marcado y
     * se usa `$siEsHtml`: nunca se deja pasar el texto crudo sin revisar.
     */
    private static function legible(string $mensaje, string $porOmision, string $siEsHtml): string
    {
        if (self::recortar($mensaje) === '') {
            return $porOmision;
        }
        return preg_match(self::MARCADO, $mensaje) === 0 ? $mensaje : $siEsHtml;
    }
}
