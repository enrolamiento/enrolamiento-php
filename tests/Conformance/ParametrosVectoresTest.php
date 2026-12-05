<?php

declare(strict_types=1);

namespace Enrolamiento\Tests\Conformance;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\EnrolamientoError;
use Enrolamiento\Tests\Falsos\TransporteFalso;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `vectors/ambiente.json` (guía 2) y `vectors/parametros.json` (guías 3 y 6) de sdk-conformance, por los métodos públicos.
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

        $error = null;
        try {
            $cliente = ClienteEnrolamiento::paraPruebas($opciones, $transporte);
            Vectores::llamarPorElMetodo($cliente, $entrada['operacion'], $entrada['params']);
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
            if (isset($esperado['cabeceras'])) {
                self::assertIsArray($esperado['cabeceras']);
                $cabeceras = $transporte->cabecerasDe(0);
                foreach ($esperado['cabeceras'] as $nombre => $valor) {
                    self::assertSame($valor, $cabeceras[$nombre] ?? null, (string) $nombre);
                }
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
        foreach (self::textos($entrada['params']) as $texto) {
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
