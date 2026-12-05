<?php

declare(strict_types=1);

namespace Enrolamiento\Tests\Falsos;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Un cliente PSR-18 para las pruebas: registra cada pedido y responde con lo que devuelve (o lanza) `$responder`.
 */
final class ClientePsr18Falso implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $pedidos = [];

    /** @var \Closure(RequestInterface): ResponseInterface */
    private \Closure $responder;

    /**
     * @param callable(RequestInterface): ResponseInterface $responder
     */
    public function __construct(callable $responder)
    {
        $this->responder = \Closure::fromCallable($responder);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->pedidos[] = $request;

        return ($this->responder)($request);
    }
}
