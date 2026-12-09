<?php

declare(strict_types=1);

namespace Enrolamiento\Interno;

/**
 * Lee bytes como UTF-8: cada subparte maximal inválida se lee como un U+FFFD (Unicode, capítulo 3, «U+FFFD
 * Substitution of Maximal Subparts», tablas 3-7 y 3-8). Es lo que hacen `TextDecoder` de JavaScript, el
 * `UTF8Encoding` de .NET (Core) y `bytes.decode('utf-8', 'replace')` de Python; PHP no lo trae sin mbstring, y
 * `JSON_INVALID_UTF8_SUBSTITUTE` pone un U+FFFD por byte.
 *
 * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
 */
final class Utf8
{
    /** U+FFFD REPLACEMENT CHARACTER, en UTF-8. */
    private const REEMPLAZO = "\xEF\xBF\xBD";

    /** 0x80–0xC1 y 0xF5–0xFF: nunca empiezan una secuencia, así que cada uno es una subparte maximal de un byte. */
    private const NUNCA_EMPIEZAN = "\x80\x81\x82\x83\x84\x85\x86\x87\x88\x89\x8A\x8B\x8C\x8D\x8E\x8F"
        . "\x90\x91\x92\x93\x94\x95\x96\x97\x98\x99\x9A\x9B\x9C\x9D\x9E\x9F"
        . "\xA0\xA1\xA2\xA3\xA4\xA5\xA6\xA7\xA8\xA9\xAA\xAB\xAC\xAD\xAE\xAF"
        . "\xB0\xB1\xB2\xB3\xB4\xB5\xB6\xB7\xB8\xB9\xBA\xBB\xBC\xBD\xBE\xBF"
        . "\xC0\xC1\xF5\xF6\xF7\xF8\xF9\xFA\xFB\xFC\xFD\xFE\xFF";

    /**
     * 0xC0–0xFF: nunca continúan una secuencia. Un byte que empieza una y va seguido de uno de estos es una subparte
     * maximal de un byte.
     */
    private const NUNCA_CONTINUAN = "\xC0\xC1\xC2\xC3\xC4\xC5\xC6\xC7\xC8\xC9\xCA\xCB\xCC\xCD\xCE\xCF"
        . "\xD0\xD1\xD2\xD3\xD4\xD5\xD6\xD7\xD8\xD9\xDA\xDB\xDC\xDD\xDE\xDF"
        . "\xE0\xE1\xE2\xE3\xE4\xE5\xE6\xE7\xE8\xE9\xEA\xEB\xEC\xED\xEE\xEF"
        . "\xF0\xF1\xF2\xF3\xF4\xF5\xF6\xF7\xF8\xF9\xFA\xFB\xFC\xFD\xFE\xFF";

    private function __construct()
    {
    }

    /**
     * `$bytes` como UTF-8 válido: igual si ya lo es; si no, con un U+FFFD en lugar de cada subparte maximal inválida.
     * Lo válido se copia sin cambios (un U+FFFD o un BOM que ya venían, también).
     *
     * Recorre los bytes una vez, sin regex y sin mbstring: es lineal y no puede fallar. Solo el camino rápido usa
     * PCRE, con un patrón vacío que no retrocede; si `preg_match` falla (`false`), se recorre igual.
     */
    public static function reparar(string $bytes): string
    {
        if (preg_match('//u', $bytes) === 1) {
            return $bytes;
        }

        $largo = strlen($bytes);
        $salida = '';
        // Desde dónde hay bytes válidos que todavía no se copiaron a `$salida`: se copian por tramos, no de a uno.
        $pendienteDesde = 0;
        $i = 0;
        while ($i < $largo) {
            $primero = ord($bytes[$i]);
            if ($primero < 0x80) {
                $i++;
                continue;
            }
            if ($primero < 0xC2 || $primero > 0xF4) {
                // Este byte y los que le siguen sin empezar una secuencia: un U+FFFD por cada uno.
                $racha = strspn($bytes, self::NUNCA_EMPIEZAN, $i);
                $salida .= substr($bytes, $pendienteDesde, $i - $pendienteDesde);
                $salida .= str_repeat(self::REEMPLAZO, $racha);
                $i += $racha;
                $pendienteDesde = $i;
                continue;
            }
            // La tabla 3-7: el primer byte dice cuántos de continuación siguen y en qué rango va el segundo; el
            // tercero y el cuarto van de 0x80 a 0xBF. `$fin` es dónde termina la subparte maximal si no es válida.
            if ($primero < 0xE0) {
                $minimo = 0x80;
                $maximo = 0xBF;
            } elseif ($primero < 0xF0) {
                $minimo = $primero === 0xE0 ? 0xA0 : 0x80;
                $maximo = $primero === 0xED ? 0x9F : 0xBF;
            } else {
                $minimo = $primero === 0xF0 ? 0x90 : 0x80;
                $maximo = $primero === 0xF4 ? 0x8F : 0xBF;
            }
            // Pasado el final, NUL: nunca continúa una secuencia, así que una cortada se detiene ahí.
            $segundo = ord($bytes[$i + 1] ?? "\0");
            if ($segundo < $minimo || $segundo > $maximo) {
                $fin = $i + 1;
            } elseif ($primero < 0xE0) {
                $i += 2;
                continue;
            } elseif (($tercero = ord($bytes[$i + 2] ?? "\0")) < 0x80 || $tercero > 0xBF) {
                $fin = $i + 2;
            } elseif ($primero < 0xF0) {
                $i += 3;
                continue;
            } elseif (($cuarto = ord($bytes[$i + 3] ?? "\0")) < 0x80 || $cuarto > 0xBF) {
                $fin = $i + 3;
            } else {
                $i += 4;
                continue;
            }
            // Cortada o con un byte fuera de rango: la subparte maximal (de `$i` hasta `$fin`) es un U+FFFD.
            $salida .= substr($bytes, $pendienteDesde, $i - $pendienteDesde);
            if ($fin > $i + 1 || $segundo < 0x80) {
                $salida .= self::REEMPLAZO;
            } elseif ($segundo < 0xC0) {
                // Solo el primer byte, y después uno de continuación fuera de rango: ese y los que le siguen sin
                // empezar una secuencia son un U+FFFD cada uno, como arriba.
                $racha = strspn($bytes, self::NUNCA_EMPIEZAN, $fin);
                $salida .= str_repeat(self::REEMPLAZO, 1 + $racha);
                $fin += $racha;
            } else {
                // Solo el primer byte, seguido de una racha de bytes que nunca continúan: cada uno de ellos, salvo el
                // último, va seguido de otro de la racha, así que también es un U+FFFD. El último se lee en la vuelta
                // siguiente: puede empezar una secuencia válida.
                $racha = strspn($bytes, self::NUNCA_CONTINUAN, $fin);
                $salida .= str_repeat(self::REEMPLAZO, $racha);
                $fin += $racha - 1;
            }
            $i = $fin;
            $pendienteDesde = $fin;
        }

        // Con `.=`: un cuerpo de 10 MB no se copia una vez más al final.
        $salida .= substr($bytes, $pendienteDesde);

        return $salida;
    }
}
