<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

use Enrolamiento\ErrorDeApi;
use Enrolamiento\ErrorDeConexion;
use Enrolamiento\ErrorDeLimite;
use Enrolamiento\ErrorDeTiempoAgotado;

/**
 * La política de reintentos de la guía 4: según `x-idempotente` y `x-reintentable` del contrato, la primera regla
 * que calza decide.
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class Reintentos
{
    /** Lo que se suma, al azar, a la espera de un `ErrorDeLimite`. */
    private const AZAR_DEL_LIMITE_MS = 10000;
    private const RETROCESO_BASE_MS = 500;
    private const RETROCESO_TOPE_MS = 8000;

    private function __construct()
    {
    }

    /**
     * Cuántos milisegundos esperar antes de repetir la operación `$op` tras `$error`, o `null` si no se repite.
     * `$intento` es el número del intento que falló (1 = el primero). Nunca reintenta si `$intento > $maxReintentos`
     * ni si la espera supera `$esperaMaximaMs`.
     *
     * @param \Closure(): float $azar Un número en [0, 1).
     */
    public static function espera(
        Operacion $op,
        ErrorDeApi|ErrorDeConexion $error,
        int $intento,
        int $maxReintentos,
        int $esperaMaximaMs,
        \Closure $azar,
    ): ?int {
        $esperaMs = self::esperaSegunLaRegla($op, $error, $intento, $azar);
        if ($esperaMs === null || $intento > $maxReintentos || $esperaMs > $esperaMaximaMs) {
            return null;
        }

        return (int) round($esperaMs);
    }

    /**
     * La espera que pide la primera regla que calza, o `null` si esa regla dice que no se reintenta.
     *
     * @param \Closure(): float $azar
     */
    private static function esperaSegunLaRegla(
        Operacion $op,
        ErrorDeApi|ErrorDeConexion $error,
        int $intento,
        \Closure $azar,
    ): ?float {
        // Regla 1. Sin respuesta, o la capa de entrada cortó (504 sin código): el pedido pudo ejecutarse. Solo se
        // repite lo idempotente.
        if ($error instanceof ErrorDeConexion || $error instanceof ErrorDeTiempoAgotado) {
            return $op->idempotente ? self::retroceso($intento, $azar) : null;
        }
        // Regla 2. El límite de pedidos (409 sin código) rechaza antes de ejecutar: repetir es seguro en cualquier
        // operación.
        if ($error instanceof ErrorDeLimite) {
            return $error->reintentarEnMs + self::AZAR_DEL_LIMITE_MS * $azar();
        }

        $codigo = $error->codigo;
        $reintentable = $op->reintentable;
        // Regla 3.
        if ($codigo !== null
            && (in_array($codigo, $reintentable['nunca'], true) || in_array($codigo, $reintentable['manual'], true))) {
            return null;
        }
        // Regla 4. El '409' de automatico es el límite de pedidos, que no trae código: un 409 con código lo decide
        // su código.
        $porStatus = !($error->status === 409 && $codigo !== null)
            && in_array((string) $error->status, $reintentable['automatico'], true);
        if (($codigo !== null && in_array($codigo, $reintentable['automatico'], true)) || $porStatus) {
            return self::retryAfter($error) ?? self::retroceso($intento, $azar);
        }
        // Regla 5. Un código que la operación no lista: decide X-Reintentable, y solo si repetir es seguro.
        if ($codigo !== null && $error->reintentable === 'si' && $op->idempotente) {
            return self::retryAfter($error) ?? self::retroceso($intento, $azar);
        }

        // Regla 6.
        return null;
    }

    /**
     * `500 · 2^(intento − 1)` ms con tope de 8000, por un factor al azar entre 0,75 y 1,25.
     *
     * @param \Closure(): float $azar
     */
    private static function retroceso(int $intento, \Closure $azar): float
    {
        $base = min(self::RETROCESO_BASE_MS * 2 ** min($intento - 1, 30), self::RETROCESO_TOPE_MS);

        return $base * (0.75 + 0.5 * $azar());
    }

    /** La cabecera `Retry-After` en milisegundos si trae segundos enteros no negativos; si no, `null`. */
    private static function retryAfter(ErrorDeApi $error): ?float
    {
        $valor = ClasificadorDeErrores::recortar($error->cabeceras['retry-after'] ?? '');
        if (preg_match('/^\d+\z/', $valor) !== 1) {
            return null;
        }

        return (float) $valor * 1000;
    }
}
