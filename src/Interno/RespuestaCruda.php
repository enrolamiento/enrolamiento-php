<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

/**
 * Lo que devolvió la API en un intento, sin interpretar: el status, las cabeceras y el cuerpo tal como llegó.
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class RespuestaCruda
{
    /** @var array<string,string> Las cabeceras de la respuesta, con el nombre en minúsculas. */
    public readonly array $cabeceras;

    /**
     * @param int $status El status HTTP.
     * @param array<string,string> $cabeceras Las cabeceras; el nombre se pasa a minúsculas.
     * @param string $cuerpo El cuerpo, tal como llegó (puede estar vacío).
     */
    public function __construct(
        public readonly int $status,
        array $cabeceras,
        public readonly string $cuerpo,
    ) {
        $this->cabeceras = array_change_key_case($cabeceras, CASE_LOWER);
    }
}
