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

    private const MENSAJE_SIN_TEXTO = 'La API respondió con un error sin mensaje.';

    private const MENSAJE_HTML = 'La API respondió con una página HTML y no con un error de la API; puede venir de '
        . 'un intermediario, como un firewall o un proxy.';

    private function __construct()
    {
    }

    /**
     * Clasifica la respuesta: 409 sin código, 401, 504 sin código, código en cabecera, JSON con `Message`, `CODIGO:`
     * al comienzo del cuerpo, y el resto como `ErrorDeNegocio` sin código. Nunca lanza.
     *
     * Un cuerpo HTML (la página de un WAF o de un proxy) nunca queda como `mensaje`: se usa un texto fijo. El cuerpo
     * completo sigue en `cuerpo`.
     *
     * @param array<string,string> $cabeceras Cabeceras de la respuesta; los nombres se buscan sin importar mayúsculas.
     */
    public static function clasificar(string $operacion, int $status, array $cabeceras, string $cuerpo): ErrorDeApi
    {
        $codigoEnCabecera = trim(self::cabecera($cabeceras, 'x-codigo-error') ?? '');
        $codigoEnCabecera = $codigoEnCabecera === '' ? null : $codigoEnCabecera;
        $texto = trim($cuerpo);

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
            $reintentable = self::reintentable(self::cabecera($cabeceras, 'x-reintentable'));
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
                self::legible($mensaje),
                $reintentable,
                $cabeceras,
                $cuerpo,
            );
        }
        $mensajeDeFramework = self::mensajeDeFramework($cuerpo);
        if ($mensajeDeFramework !== null) {
            $mensaje = self::legible($mensajeDeFramework);
            return new ErrorDeFramework($operacion, $status, null, null, $mensaje, null, $cabeceras, $cuerpo);
        }
        if (preg_match(self::CON_CODIGO, $cuerpo, $partes) === 1) {
            [$subcodigo, $mensaje] = self::separarSubcodigo($partes[2]);
            return new ErrorDeNegocio(
                $operacion,
                $status,
                $partes[1],
                $subcodigo,
                self::legible($mensaje),
                null,
                $cabeceras,
                $cuerpo,
            );
        }
        return new ErrorDeNegocio($operacion, $status, null, null, self::legible($cuerpo), null, $cabeceras, $cuerpo);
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
        if (!str_starts_with(ltrim($cuerpo), '{')) {
            return null;
        }
        try {
            // Como Node y .NET, un byte que no es UTF-8 se lee como U+FFFD en vez de descartar el cuerpo.
            $json = json_decode($cuerpo, false, 512, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\JsonException) {
            // No era JSON: se sigue como texto plano.
            return null;
        }
        if ($json instanceof \stdClass && property_exists($json, 'Message') && is_string($json->Message)) {
            return $json->Message;
        }
        return null;
    }

    private static function reintentable(?string $valor): ?string
    {
        $normalizado = strtolower(trim($valor ?? ''));
        return in_array($normalizado, ['si', 'no', 'desconocido'], true) ? $normalizado : null;
    }

    /**
     * `$mensaje`, o `$porOmision` si está vacío o en blanco, o `$siEsHtml` si es una página HTML: `mensaje` nunca
     * queda vacío ni trae el marcado de un WAF o de un proxy.
     */
    private static function legible(
        string $mensaje,
        string $porOmision = self::MENSAJE_SIN_TEXTO,
        string $siEsHtml = self::MENSAJE_HTML,
    ): string {
        if (trim($mensaje) === '') {
            return $porOmision;
        }
        if (preg_match('/^\s*<[!?a-z]/i', $mensaje) === 1 || stripos($mensaje, '<html') !== false) {
            return $siEsHtml;
        }
        return $mensaje;
    }

    /**
     * La cabecera `$nombre` (en minúsculas), sin importar las mayúsculas con que vino, o `null`.
     *
     * @param array<string,string> $cabeceras
     */
    private static function cabecera(array $cabeceras, string $nombre): ?string
    {
        foreach ($cabeceras as $clave => $valor) {
            if (strtolower((string) $clave) === $nombre) {
                return $valor;
            }
        }
        return null;
    }
}
