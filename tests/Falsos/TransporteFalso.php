<?php

declare(strict_types=1);

namespace Enrolamiento\Tests\Falsos;

use Enrolamiento\ErrorDeConexion;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Interno\Secreto;
use Enrolamiento\Interno\Transporte;

/**
 * Un transporte para las pruebas: registra cada pedido y responde, en orden, una secuencia programada. Cada
 * elemento es una `RespuestaCruda`, {@see RED} (falla de red sin respuesta) o {@see TIEMPO_AGOTADO}. Sin más
 * respuestas programadas, lanza `\LogicException`: la prueba esperaba menos pedidos.
 */
final class TransporteFalso implements Transporte
{
    public const RED = 'red';
    public const TIEMPO_AGOTADO = 'tiempo-agotado';

    /** @var list<array{metodo: string, url: string, cabeceras: array<string,string>, cuerpo: ?string, timeoutMs: int}> */
    public array $pedidos = [];

    /** @var list<RespuestaCruda|self::RED|self::TIEMPO_AGOTADO> */
    private array $respuestas;

    /**
     * @param RespuestaCruda|self::RED|self::TIEMPO_AGOTADO ...$respuestas
     */
    public function __construct(RespuestaCruda|string ...$respuestas)
    {
        $this->respuestas = array_values($respuestas);
    }

    /** Responde `200` con `{}` una vez. */
    public static function ok(string $cuerpo = '{}'): self
    {
        return new self(new RespuestaCruda(200, ['Content-Type' => 'application/json'], $cuerpo));
    }

    public function enviar(
        string $metodo,
        string $url,
        #[\SensitiveParameter] array $cabeceras,
        #[\SensitiveParameter] ?string $cuerpo,
        int $timeoutMs,
    ): RespuestaCruda {
        $this->pedidos[] = [
            'metodo' => $metodo,
            'url' => $url,
            // Como un transporte real, revela la Authorization al enviar.
            'cabeceras' => array_map(
                static fn (string|Secreto $valor): string => $valor instanceof Secreto ? $valor->revelar() : $valor,
                $cabeceras,
            ),
            'cuerpo' => $cuerpo,
            'timeoutMs' => $timeoutMs,
        ];
        $respuesta = array_shift($this->respuestas);
        if ($respuesta === null) {
            throw new \LogicException(sprintf('TransporteFalso: el pedido %d no tenía respuesta programada.', count($this->pedidos)));
        }
        if ($respuesta === self::RED) {
            throw new ErrorDeConexion(null, false);
        }
        if ($respuesta === self::TIEMPO_AGOTADO) {
            throw new ErrorDeConexion(null, true);
        }

        return $respuesta;
    }

    /**
     * Las cabeceras del pedido `$i`, con el nombre en minúsculas.
     *
     * @return array<string,string>
     */
    public function cabecerasDe(int $i): array
    {
        return array_change_key_case($this->pedidos[$i]['cabeceras'], CASE_LOWER);
    }

    /** La ruta del pedido `$i`, sin el esquema ni el host y sin la query, tal como viajó (codificada). */
    public function rutaDe(int $i): string
    {
        $url = $this->pedidos[$i]['url'];
        $sinHost = (string) preg_replace('@^[a-z][a-z0-9+.-]*://[^/?#]*@i', '', $url);

        return explode('?', $sinHost, 2)[0];
    }

    /**
     * La query del pedido `$i` como mapa de textos decodificados.
     *
     * @return array<string,string>
     */
    public function queryDe(int $i): array
    {
        $partes = explode('?', $this->pedidos[$i]['url'], 2);
        if (count($partes) === 1 || $partes[1] === '') {
            return [];
        }
        $query = [];
        foreach (explode('&', $partes[1]) as $par) {
            [$nombre, $valor] = array_pad(explode('=', $par, 2), 2, '');
            $query[urldecode($nombre)] = urldecode($valor);
        }

        return $query;
    }
}
