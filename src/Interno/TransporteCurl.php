<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

use Enrolamiento\ErrorDeConexion;

/**
 * El transporte por omisión, con `ext-curl`. Un handle por cliente, reutilizado entre pedidos (keep-alive) y
 * limpiado con `curl_reset` antes de cada uno. TLS verificado siempre; no sigue redirecciones.
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class TransporteCurl implements Transporte
{
    /** `CURLE_OPERATION_TIMEDOUT`. */
    private const TIEMPO_AGOTADO = 28;

    /**
     * Sin paquete de CA, o con uno que no sirve: `CURLE_PEER_FAILED_VERIFICATION`/`CURLE_SSL_CACERT` (60) y
     * `CURLE_SSL_CACERT_BADFILE` (77).
     */
    private const SIN_CERTIFICADOS_DE_CA = [60, 77];

    private const REPETIR = 'La API pudo recibir el pedido: consulte su estado antes de repetirlo.';

    private ?\CurlHandle $handle = null;

    public function enviar(
        string $metodo,
        string $url,
        #[\SensitiveParameter] array $cabeceras,
        #[\SensitiveParameter] ?string $cuerpo,
        int $timeoutMs,
    ): RespuestaCruda {
        if ($this->handle === null) {
            $handle = curl_init();
            if ($handle === false) {
                throw new ErrorDeConexion(null, false, 'no se pudo iniciar curl y no se envió el pedido.');
            }
            $this->handle = $handle;
        }
        if ($metodo === '' || $url === '') {
            // CURLE_URL_MALFORMAT: el cliente nunca arma un pedido así.
            throw self::error(3);
        }
        $handle = $this->handle;
        curl_reset($handle);

        /** @var array<string,string> $recibidas */
        $recibidas = [];
        $opciones = [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => self::lineasDeCabecera($cabeceras, $cuerpo !== null),
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
            // Sin señales: con el resolver síncrono, un tiempo de espera de menos de 1 s las necesitaría.
            CURLOPT_NOSIGNAL => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            // Las codificaciones que curl sabe descomprimir.
            CURLOPT_ENCODING => '',
            CURLOPT_HEADERFUNCTION => static function (\CurlHandle $h, string $linea) use (&$recibidas): int {
                $largo = strlen($linea);
                if (str_starts_with($linea, 'HTTP/')) {
                    // Una línea de estado nueva (tras un 100 Continue, por ejemplo): las cabeceras anteriores no son
                    // de esta respuesta.
                    $recibidas = [];

                    return $largo;
                }
                $partes = explode(':', $linea, 2);
                if (count($partes) === 2) {
                    $nombre = strtolower(trim($partes[0]));
                    $valor = trim($partes[1]);
                    $recibidas[$nombre] = isset($recibidas[$nombre]) ? $recibidas[$nombre] . ', ' . $valor : $valor;
                }

                return $largo;
            },
        ];
        if ($metodo === 'GET') {
            $opciones[CURLOPT_HTTPGET] = true;
        }
        if ($cuerpo !== null) {
            $opciones[CURLOPT_POSTFIELDS] = $cuerpo;
        }
        curl_setopt_array($handle, $opciones);

        $texto = curl_exec($handle);
        if (!is_string($texto)) {
            throw self::error(curl_errno($handle));
        }

        return new RespuestaCruda(curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $recibidas, $texto);
    }

    /**
     * El `ErrorDeConexion` de un error de curl: un mensaje fijo con el número del error, nunca la URL ni el texto de
     * curl, y sin excepción anterior.
     */
    public static function error(int $numero): ErrorDeConexion
    {
        if ($numero === self::TIEMPO_AGOTADO) {
            return new ErrorDeConexion(null, true);
        }
        if (in_array($numero, self::SIN_CERTIFICADOS_DE_CA, true)) {
            return new ErrorDeConexion(null, false, sprintf(
                'no se pudo verificar el certificado TLS de la API (error de curl %d). Revise los certificados de CA '
                . 'de PHP: configure `curl.cainfo` y `openssl.cafile` en php.ini con un paquete de CA vigente (por '
                . 'ejemplo, el cacert.pem de https://curl.se/docs/caextract.html). No se envió el pedido.',
                $numero,
            ));
        }

        return new ErrorDeConexion(null, false, sprintf(
            'falló la conexión con la API (error de curl %d) y no llegó respuesta. %s',
            $numero,
            self::REPETIR,
        ));
    }

    /**
     * Las cabeceras como líneas `Nombre: valor`, con el valor en Latin-1 (`ñ` es el byte F1, guía 11). Revela la
     * `Authorization` aquí, en el último momento.
     *
     * @param array<string,string|Secreto> $cabeceras
     *
     * @return list<string>
     */
    private static function lineasDeCabecera(#[\SensitiveParameter] array $cabeceras, bool $conCuerpo): array
    {
        $lineas = [];
        foreach ($cabeceras as $nombre => $valor) {
            $lineas[] = $nombre . ': ' . Latin1::desdeUtf8($valor instanceof Secreto ? $valor->revelar() : $valor);
        }
        // Sin «Expect: 100-continue»: curl lo agrega a un cuerpo de más de 1 KB y espera la respuesta del servidor.
        $lineas[] = 'Expect:';
        if (!$conCuerpo) {
            // Sin un Content-Type que curl pudiera agregar por su cuenta.
            $lineas[] = 'Content-Type:';
        }

        return $lineas;
    }
}
