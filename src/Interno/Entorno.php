<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

/**
 * El único lector de variables de entorno del SDK (`ENROLAMIENTO_USUARIO`, `ENROLAMIENTO_APIKEY`,
 * `ENROLAMIENTO_WEBHOOK_SECRETO`).
 *
 * Busca en `$_SERVER`, luego en `$_ENV` y al final con `getenv()`: gana la primera fuente que tenga la clave con un
 * valor de texto, vacío incluido (como el `??` de Node). El Dotenv de Symfony carga el `.env` en `$_SERVER` y `$_ENV`
 * pero no en `getenv()`; con solo `getenv()` el SDK no vería las credenciales en una app Symfony. El valor se lee en
 * cada llamada y no se guarda.
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class Entorno
{
    /**
     * @param string $nombre El nombre de la variable.
     *
     * @return string|null Su valor, o `null` si ninguna fuente la define con un texto.
     */
    public static function leer(string $nombre): ?string
    {
        if (isset($_SERVER[$nombre]) && is_string($_SERVER[$nombre])) {
            return $_SERVER[$nombre];
        }
        if (isset($_ENV[$nombre]) && is_string($_ENV[$nombre])) {
            return $_ENV[$nombre];
        }
        $valor = getenv($nombre);

        return $valor === false ? null : $valor;
    }
}
