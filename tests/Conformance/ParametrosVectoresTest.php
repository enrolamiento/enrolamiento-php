<?php

declare(strict_types=1);

namespace Enrolamiento\Tests\Conformance;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;
use Enrolamiento\Tests\Falsos\TransporteFalso;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `vectors/ambiente.json` (guía 2) y `vectors/parametros.json` (guías 3, 6 y 11) de sdk-conformance, por los métodos
 * públicos. Desde el formato 2 de `parametros.json` (`vectors-v4`), con las `cabeceras` del cliente y de la llamada, la
 * query sin decodificar y el `User-Agent`.
 */
final class ParametrosVectoresTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string,mixed>, 1: array<string,mixed>}>
     */
    public static function casosDeAmbiente(): array
    {
        return Vectores::comoProveedor('ambiente');
    }

    /**
     * @return array<string, array{0: array<string,mixed>, 1: array<string,mixed>}>
     */
    public static function casosDeParametros(): array
    {
        return Vectores::comoProveedor('parametros');
    }

    /**
     * @param array<string,mixed> $entrada
     * @param array<string,mixed> $esperado
     */
    #[DataProvider('casosDeAmbiente')]
    public function testAmbiente(array $entrada, array $esperado): void
    {
        $this->correr($entrada, $esperado);
    }

    /**
     * @param array<string,mixed> $entrada
     * @param array<string,mixed> $esperado
     */
    #[DataProvider('casosDeParametros')]
    public function testParametros(array $entrada, array $esperado): void
    {
        $this->correr($entrada, $esperado);
    }

    /**
     * @param array<string,mixed> $entrada
     * @param array<string,mixed> $esperado
     */
    private function correr(array $entrada, array $esperado): void
    {
        self::assertIsString($entrada['operacion']);
        self::assertIsArray($entrada['params']);
        self::assertArrayHasKey('ambienteDelCliente', $entrada);

        $transporte = TransporteFalso::ok();
        $opciones = ['usuario' => '11111111-1', 'apikey' => 'apikey-de-prueba'];
        if ($entrada['ambienteDelCliente'] !== null) {
            $opciones['ambiente'] = $entrada['ambienteDelCliente'];
        }
        // Formato 2: las `cabeceras` del cliente y de la llamada.
        $cabecerasDeOpciones = [];
        $deLaLlamada = [];
        foreach (['opcionesDelCliente', 'opcionesDeLlamada'] as $clave) {
            if (!isset($entrada[$clave])) {
                continue;
            }
            self::assertIsArray($entrada[$clave]);
            self::assertIsArray($entrada[$clave]['cabeceras']);
            $cabecerasDeOpciones[] = $entrada[$clave]['cabeceras'];
            if ($clave === 'opcionesDelCliente') {
                $opciones['cabeceras'] = $entrada[$clave]['cabeceras'];
            } else {
                $deLaLlamada['cabeceras'] = $entrada[$clave]['cabeceras'];
            }
        }

        $error = null;
        try {
            $cliente = ClienteEnrolamiento::paraPruebas($opciones, $transporte);
            Vectores::llamarPorElMetodo($cliente, $entrada['operacion'], $entrada['params'], $deLaLlamada);
        } catch (EnrolamientoError $e) {
            $error = $e;
        }

        if ($esperado['envia'] === true) {
            self::assertNull($error, $error === null ? '' : get_class($error) . ': ' . $error->getMessage());
            self::assertCount(1, $transporte->pedidos);
            $pedido = $transporte->pedidos[0];
            self::assertSame($esperado['metodoHttp'], $pedido['metodo']);
            self::assertSame($esperado['ruta'], $transporte->rutaDe(0));
            self::assertIsArray($esperado['query']);
            $query = $transporte->queryDe(0);
            ksort($query);
            $queryEsperada = $esperado['query'];
            ksort($queryEsperada);
            self::assertSame($queryEsperada, $query);
            if ($esperado['cuerpo'] === null) {
                self::assertNull($pedido['cuerpo']);
            } else {
                self::assertIsString($pedido['cuerpo']);
                self::assertSame(
                    self::ordenado($esperado['cuerpo']),
                    self::ordenado(json_decode($pedido['cuerpo'], true, 512, JSON_THROW_ON_ERROR)),
                );
            }
            // Las cabeceras `X-` del pedido, exactamente: sin `cabeceras` en lo esperado, no lleva ninguna.
            $cabeceras = $transporte->cabecerasDe(0);
            $esperadas = $esperado['cabeceras'] ?? [];
            self::assertIsArray($esperadas);
            $esperadas = array_change_key_case($esperadas, CASE_LOWER);
            ksort($esperadas);
            $cabecerasX = array_filter(
                $cabeceras,
                static fn (string $nombre): bool => str_starts_with($nombre, 'x-'),
                ARRAY_FILTER_USE_KEY,
            );
            ksort($cabecerasX);
            self::assertSame($esperadas, $cabecerasX, 'cabeceras X-');
            // Formato 2: la query tal como va en la URL, partida en `&` y cada par en el primer `=`.
            if (array_key_exists('queryCodificada', $esperado)) {
                self::assertIsArray($esperado['queryCodificada']);
                $codificada = self::queryCodificada($pedido['url']);
                ksort($codificada);
                $codificadaEsperada = $esperado['queryCodificada'];
                ksort($codificadaEsperada);
                self::assertSame($codificadaEsperada, $codificada, 'query codificada');
            }
            // Formato 2: el User-Agent del SDK, y detrás, separado por un espacio, el del integrador.
            if (array_key_exists('userAgentDelIntegrador', $esperado)) {
                $propio = 'enrolamiento-php/' . ClienteEnrolamiento::VERSION;
                $agregado = $esperado['userAgentDelIntegrador'];
                self::assertTrue($agregado === null || is_string($agregado));
                self::assertSame($agregado === null ? $propio : $propio . ' ' . $agregado, $cabeceras['user-agent'] ?? null);
            }

            return;
        }

        self::assertFalse($esperado['envia']);
        self::assertCount(0, $transporte->pedidos, 'El SDK envió un pedido que debía rechazar.');
        self::assertNotNull($error, 'El SDK no lanzó ' . (string) $esperado['error'] . '.');
        self::assertSame('Enrolamiento\\' . $esperado['error'], get_class($error));
        $mensaje = $error->getMessage();
        if (array_key_exists('sugerencia', $esperado)) {
            if ($esperado['sugerencia'] === null) {
                self::assertStringNotContainsString('¿quiso decir', $mensaje);
            } else {
                self::assertIsString($esperado['sugerencia']);
                self::assertStringContainsString('¿quiso decir `' . $esperado['sugerencia'] . '`?', $mensaje);
            }
        }
        foreach (self::textos([$entrada['params'], $cabecerasDeOpciones]) as $texto) {
            if (strlen($texto) < 4) {
                continue;
            }
            self::assertDoesNotMatchRegularExpression(
                '/(?<![\p{L}\p{N}_])' . preg_quote($texto, '/') . '(?![\p{L}\p{N}_])/u',
                $mensaje,
                'El mensaje repite el valor de un parámetro.',
            );
        }
    }

    /**
     * La query de una URL sin decodificar, de nombre a valor: partida en `&` y cada par en el primer `=`.
     *
     * @return array<string,string>
     */
    private static function queryCodificada(string $url): array
    {
        $partes = explode('?', $url, 2);
        if (count($partes) === 1 || $partes[1] === '') {
            return [];
        }
        $query = [];
        foreach (explode('&', $partes[1]) as $par) {
            [$nombre, $valor] = array_pad(explode('=', $par, 2), 2, '');
            $query[$nombre] = $valor;
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    private static function textos(mixed $valor): array
    {
        if (is_string($valor)) {
            return [$valor];
        }
        if (!is_array($valor)) {
            return [];
        }
        $textos = [];
        foreach ($valor as $elemento) {
            array_push($textos, ...self::textos($elemento));
        }

        return $textos;
    }

    private static function ordenado(mixed $valor): mixed
    {
        if (!is_array($valor)) {
            return $valor;
        }
        if (!array_is_list($valor)) {
            ksort($valor);
        }

        return array_map(self::ordenado(...), $valor);
    }
}
