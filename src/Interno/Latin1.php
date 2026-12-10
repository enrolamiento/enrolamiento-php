<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

/**
 * Los valores de cabecera en Latin-1, la codificación de los valores de cabecera de HTTP (guía 11). Aparte de
 * {@see Utf8}, cuyo decodificador no usa regex.
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class Latin1
{
    private function __construct()
    {
    }

    /**
     * Un valor de cabecera en Latin-1, como lo envían Node y el `http.client` de Python (guía 11): un texto en UTF-8
     * cuyos caracteres están todos bajo U+0100 sale con un byte por carácter (`ñ`, C3 B1, es F1). Cualquier otro valor
     * queda igual: uno que no es UTF-8 válido ya está en Latin-1, y uno con un carácter sobre U+00FF no llega aquí
     * (es `ErrorDeConfiguracion` antes de enviar). Sin mbstring ni iconv.
     */
    public static function desdeUtf8(#[\SensitiveParameter] string $texto): string
    {
        // ASCII, o un texto que no es UTF-8 válido, o con un carácter sobre U+00FF: igual.
        if (preg_match('/[\x80-\xFF]/', $texto) !== 1 || preg_match('/^[\x00-\x{FF}]*+$/Du', $texto) !== 1) {
            return $texto;
        }

        // Válido y bajo U+0100: todo lo que no es ASCII son dos bytes, C2 o C3 y uno de continuación.
        return (string) preg_replace_callback(
            '/[\xC2\xC3][\x80-\xBF]/',
            static fn (array $par): string => chr(((ord($par[0][0]) & 0x03) << 6) | (ord($par[0][1]) & 0x3F)),
            $texto,
        );
    }
}
