<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

use Enrolamiento\ErrorDeConexion;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * El transporte con un cliente PSR-18 del integrador (opciones `clienteHttp`, `fabricaDePedidos` y
 * `fabricaDeFlujos`). PSR-18 no tiene tiempo de espera por pedido: `timeoutMs` no se aplica y lo decide el cliente
 * PSR-18 (README).
 *
 * Nada de lo que lanza el cliente PSR-18 sale del SDK: su mensaje puede traer la URL o las cabeceras. Se cambia por
 * un `ErrorDeConexion` con un mensaje fijo y sin excepción anterior.
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class TransportePsr18 implements Transporte
{
    /** Lo que, en el mensaje de un `NetworkExceptionInterface`, dice sin dudas que venció el tiempo de espera. */
    private const TIEMPO_AGOTADO = '/timed out|timeout/i';

    public function __construct(
        private readonly ClientInterface $cliente,
        private readonly RequestFactoryInterface $fabricaDePedidos,
        private readonly StreamFactoryInterface $fabricaDeFlujos,
    ) {
    }

    public function enviar(
        string $metodo,
        string $url,
        #[\SensitiveParameter] array $cabeceras,
        #[\SensitiveParameter] ?string $cuerpo,
        int $timeoutMs,
    ): RespuestaCruda {
        try {
            $pedido = $this->fabricaDePedidos->createRequest($metodo, $url);
            foreach ($cabeceras as $nombre => $valor) {
                // La Authorization se revela aquí, en el último momento. El valor va en Latin-1 (`ñ` es el byte F1,
                // guía 11): PSR-7 guarda los bytes de una cabecera tal cual (Nyholm y Guzzle aceptan
                // 80–FF) y los clientes los escriben sin convertir, así que el byte llega como se le pasa.
                $pedido = $pedido->withHeader(
                    $nombre,
                    Latin1::desdeUtf8($valor instanceof Secreto ? $valor->revelar() : $valor),
                );
            }
            if ($cuerpo !== null) {
                $pedido = $pedido->withBody($this->fabricaDeFlujos->createStream($cuerpo));
            }
            $respuesta = $this->cliente->sendRequest($pedido);

            $recibidas = [];
            foreach ($respuesta->getHeaders() as $nombre => $valores) {
                $recibidas[strtolower((string) $nombre)] = implode(', ', $valores);
            }

            return new RespuestaCruda($respuesta->getStatusCode(), $recibidas, (string) $respuesta->getBody());
        } catch (NetworkExceptionInterface $e) {
            $agotado = preg_match(self::TIEMPO_AGOTADO, $e->getMessage()) === 1;
        } catch (\Throwable) {
            throw new ErrorDeConexion(
                null,
                false,
                'el cliente HTTP (`clienteHttp`) falló sin entregar una respuesta de la API; su mensaje no se muestra '
                . 'porque puede traer la URL o las credenciales. La API pudo recibir el pedido: consulte su estado '
                . 'antes de repetirlo.',
            );
        }

        throw new ErrorDeConexion(null, $agotado);
    }
}
