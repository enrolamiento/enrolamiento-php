<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

use Enrolamiento\ErrorDeConexion;

/**
 * Envía un intento de un pedido HTTP y devuelve la respuesta que llegó, sea cual sea su status. No reintenta, no
 * sigue redirecciones ni interpreta el cuerpo: eso lo hace el cliente.
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
interface Transporte
{
    /**
     * @param string $metodo `GET`, `POST`, `PUT` o `DELETE`.
     * @param string $url La URL completa, ya codificada.
     * @param array<string,string|Secreto> $cabeceras Nombre → valor; incluye `Authorization` como {@see Secreto}, que
     *     el transporte revela en el último momento, sin pasarlo como argumento.
     * @param string|null $cuerpo El cuerpo JSON, o `null` si el pedido no lleva cuerpo.
     * @param int $timeoutMs El tiempo de espera de este intento, en milisegundos.
     *
     * @throws ErrorDeConexion Si no llegó respuesta (falla de red o tiempo agotado). Su mensaje es un texto fijo, sin
     *     la URL, y no encadena otra excepción.
     */
    public function enviar(
        string $metodo,
        string $url,
        #[\SensitiveParameter] array $cabeceras,
        #[\SensitiveParameter] ?string $cuerpo,
        int $timeoutMs,
    ): RespuestaCruda;
}
