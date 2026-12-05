<?php

declare(strict_types=1);

namespace Enrolamiento;

/**
 * HTTP 504 sin `X-Codigo-Error`: la capa de entrada cortó el pedido a los 60 segundos. El pedido puede seguir en
 * curso: consulte su estado antes de repetirlo.
 */
class ErrorDeTiempoAgotado extends ErrorDeApi
{
}
