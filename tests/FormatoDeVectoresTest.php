<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\Tests\Conformance\Vectores;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * La lectura de los vectores de sdk-conformance (`tests/Conformance/Vectores.php`): entiende el formato 2, el 3 de
 * `reintentos.json`, el 2 de `parametros.json` y el corpus, y rechaza una `version` o una clave que no conoce. Sin la carpeta de los vectores: arma el contenido aquí.
 */
final class FormatoDeVectoresTest extends TestCase
{
    // Errores

    public function testUnErrorDelFormato2ConCuerpoBase64SeLee(): void
    {
        $casos = Vectores::casosDe('errores', self::errores(2, ['status' => 500, 'cuerpoBase64' => base64_encode("\x80")]));

        self::assertCount(1, $casos);
        self::assertSame('un caso', $casos[0]['nombre']);
        self::assertIsArray($casos[0]['entrada']['respuesta']);
        self::assertSame("\x80", Vectores::cuerpo($casos[0]['entrada']['respuesta']));
    }

    public function testElFormato1SigueLeyendose(): void
    {
        $casos = Vectores::casosDe('errores', self::errores(1, ['status' => 500, 'cabeceras' => [], 'cuerpo' => 'x']));

        self::assertIsArray($casos[0]['entrada']['respuesta']);
        self::assertSame('x', Vectores::cuerpo($casos[0]['entrada']['respuesta']));
    }

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public static function rechazados(): array
    {
        $respuesta = ['status' => 500, 'cuerpo' => 'x'];
        $caso = self::casoDeError($respuesta);

        return [
            'version desconocida' => ['errores', self::errores(3, $respuesta), 'formato 3'],
            'version de texto' => ['errores', ['version' => '2', 'casos' => [$caso]], 'formato "2"'],
            'sin version' => ['errores', ['casos' => [$caso]], 'faltan claves: version'],
            'clave desconocida arriba' => ['errores', ['version' => 2, 'casos' => [$caso], 'extra' => 1], 'claves desconocidas: extra'],
            'sin casos' => ['errores', ['version' => 2, 'casos' => []], 'al menos un caso'],
            'clave desconocida en el caso' => ['errores', ['version' => 2, 'casos' => [$caso + ['nota' => 'x']]], 'claves desconocidas: nota'],
            'clave desconocida en la entrada' => [
                'errores',
                ['version' => 2, 'casos' => [array_replace_recursive($caso, ['entrada' => ['opcionesDelCliente' => ['maxReintentos' => 1]]])]],
                'claves desconocidas: opcionesDelCliente',
            ],
            'clave desconocida en esperado' => [
                'errores',
                ['version' => 2, 'casos' => [array_replace_recursive($caso, ['esperado' => ['cuerpo' => 'x']])]],
                'claves desconocidas: cuerpo',
            ],
            'falta una clave en esperado' => [
                'errores',
                ['version' => 2, 'casos' => [array_diff_key($caso, ['esperado' => 0]) + ['esperado' => ['clase' => 'ErrorDeNegocio']]]],
                'faltan claves',
            ],
            'clave desconocida en la respuesta' => ['errores', self::errores(2, $respuesta + ['cuerpoHex' => '80']), 'claves desconocidas: cuerpoHex'],
            'cuerpo y cuerpoBase64' => ['errores', self::errores(2, $respuesta + ['cuerpoBase64' => 'eA==']), 'exactamente uno'],
            'ni cuerpo ni cuerpoBase64' => ['errores', self::errores(2, ['status' => 500]), 'exactamente uno'],
            'cuerpoBase64 en el formato 1' => ['errores', self::errores(1, ['status' => 500, 'cuerpoBase64' => 'eA==']), 'claves desconocidas: cuerpoBase64'],
            'cuerpoBase64 que no es base64' => ['errores', self::errores(2, ['status' => 500, 'cuerpoBase64' => 'x!']), 'base64 canónico'],
            'cuerpoBase64 sin relleno' => ['errores', self::errores(2, ['status' => 500, 'cuerpoBase64' => 'eA']), 'base64 canónico'],
            'cuerpoBase64 con bits de más' => ['errores', self::errores(2, ['status' => 500, 'cuerpoBase64' => 'eB==']), 'base64 canónico'],
            'cuerpoBase64 con un salto de línea' => ['errores', self::errores(2, ['status' => 500, 'cuerpoBase64' => "eA==\n"]), 'base64 canónico'],
            'cuerpoBase64 que no es texto' => ['errores', self::errores(2, ['status' => 500, 'cuerpoBase64' => 1]), 'base64 canónico'],
            'un caso que no es objeto' => ['errores', ['version' => 2, 'casos' => [[1, 2]]], 'no es un objeto'],
            'datos en el formato 1' => ['reintentos', self::reintentos(1, ['intentos' => 1, 'datos' => null]), 'claves desconocidas: datos'],
            'clave desconocida en esperado de reintentos' => ['reintentos', self::reintentos(2, ['intentos' => 1, 'valor' => 1]), 'claves desconocidas: valor'],
            'red que no es true' => [
                'reintentos',
                ['version' => 2, 'casos' => [self::casoDeReintento([['red' => false]], ['intentos' => 1])]],
                'red» tiene que ser true',
            ],
            'red con otra clave' => [
                'reintentos',
                ['version' => 2, 'casos' => [self::casoDeReintento([['red' => true, 'status' => 500]], ['intentos' => 1])]],
                'claves desconocidas: status',
            ],
            'sinDatos en el formato 2' => ['reintentos', self::reintentos(2, ['intentos' => 1, 'sinDatos' => true]), 'claves desconocidas: sinDatos'],
            'sinDatos que no es true' => ['reintentos', self::reintentos(3, ['intentos' => 1, 'sinDatos' => false]), 'sinDatos» tiene que ser true'],
            'sinDatos con datos' => ['reintentos', self::reintentos(3, ['intentos' => 1, 'sinDatos' => true, 'datos' => null]), 'no va con «datos» ni con «lanza»'],
            'sinDatos con lanza' => [
                'reintentos',
                self::reintentos(3, ['intentos' => 1, 'sinDatos' => true, 'lanza' => 'ErrorDeApi']),
                'no va con «datos» ni con «lanza»',
            ],
            'reintentos en el formato 4' => ['reintentos', self::reintentos(4, ['intentos' => 1]), 'formato 4'],
            'parametros en el formato 3' => ['parametros', self::parametros(3, [], []), 'formato 3'],
            'opciones en el formato 1 de parametros' => [
                'parametros',
                self::parametros(1, ['opcionesDelCliente' => ['cabeceras' => []]], []),
                'claves desconocidas: opcionesDelCliente',
            ],
            'opciones en ambiente' => [
                'ambiente',
                ['version' => 1, 'casos' => [self::casoDeParametros(['opcionesDeLlamada' => ['cabeceras' => []]], [])]],
                'claves desconocidas: opcionesDeLlamada',
            ],
            'queryCodificada en el formato 1 de parametros' => [
                'parametros',
                self::parametros(1, [], ['queryCodificada' => []]),
                'claves desconocidas: queryCodificada',
            ],
            'userAgentDelIntegrador en el formato 1 de parametros' => [
                'parametros',
                self::parametros(1, [], ['userAgentDelIntegrador' => null]),
                'claves desconocidas: userAgentDelIntegrador',
            ],
            'opciones con otra clave que cabeceras' => [
                'parametros',
                self::parametros(2, ['opcionesDelCliente' => ['cabeceras' => [], 'timeoutMs' => 1]], []),
                'claves desconocidas: timeoutMs',
            ],
            'opciones sin cabeceras' => ['parametros', self::parametros(2, ['opcionesDeLlamada' => []], []), 'faltan claves: cabeceras'],
            'una cabecera que no es texto ni null' => [
                'parametros',
                self::parametros(2, ['opcionesDeLlamada' => ['cabeceras' => ['X-Traza' => 1]]], []),
                'de nombre a texto o null',
            ],
            'cabeceras que no son un objeto' => [
                'parametros',
                self::parametros(2, ['opcionesDeLlamada' => ['cabeceras' => ['a']]], []),
                'cabeceras: no es un objeto',
            ],
            'queryCodificada con un valor que no es texto' => [
                'parametros',
                self::parametros(2, [], ['queryCodificada' => ['ambiente' => null]]),
                'de nombre a texto.',
            ],
            'userAgentDelIntegrador que no es texto' => [
                'parametros',
                self::parametros(2, [], ['userAgentDelIntegrador' => 1]),
                'no es un texto ni null',
            ],
            'webhooks en el formato 2' => ['webhooks', ['version' => 2, 'casos' => []], 'formato 2'],
            'un archivo que no conoce' => ['otros', ['version' => 1, 'casos' => []], 'no conoce ese archivo'],
        ];
    }

    #[DataProvider('rechazados')]
    public function testLoQueNoConoceSeRechaza(string $archivo, mixed $contenido, string $mensaje): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($mensaje);

        Vectores::casosDe($archivo, $contenido);
    }

    // Reintentos

    public function testUnReintentoDelFormato2ConDatosSeLee(): void
    {
        $casos = Vectores::casosDe('reintentos', ['version' => 2, 'casos' => [self::casoDeReintento(
            [['red' => true], ['status' => 200, 'cuerpoBase64' => base64_encode('"x"')]],
            ['intentos' => 2, 'datos' => 'x'],
        )]]);

        self::assertSame('x', $casos[0]['esperado']['datos']);
        self::assertIsArray($casos[0]['entrada']['respuestas']);
        self::assertIsArray($casos[0]['entrada']['respuestas'][1]);
        self::assertSame('"x"', Vectores::cuerpo($casos[0]['entrada']['respuestas'][1]));
    }

    public function testUnReintentoDelFormato3ConSinDatosSeLee(): void
    {
        $casos = Vectores::casosDe('reintentos', self::reintentos(3, ['intentos' => 1, 'sinDatos' => true]));

        self::assertTrue($casos[0]['esperado']['sinDatos']);
    }

    // Parámetros

    public function testUnCasoDelFormato2DeParametrosSeLee(): void
    {
        $casos = Vectores::casosDe('parametros', self::parametros(
            2,
            [
                'opcionesDelCliente' => ['cabeceras' => ['User-Agent' => 'mi-erp/2.3']],
                'opcionesDeLlamada' => ['cabeceras' => ['X-Traza' => null]],
            ],
            ['queryCodificada' => ['mensaje' => 'a+b%2B'], 'userAgentDelIntegrador' => 'mi-erp/2.3'],
        ));

        self::assertSame(['cabeceras' => ['User-Agent' => 'mi-erp/2.3']], $casos[0]['entrada']['opcionesDelCliente']);
        self::assertSame(['cabeceras' => ['X-Traza' => null]], $casos[0]['entrada']['opcionesDeLlamada']);
        self::assertSame(['mensaje' => 'a+b%2B'], $casos[0]['esperado']['queryCodificada']);
        self::assertSame('mi-erp/2.3', $casos[0]['esperado']['userAgentDelIntegrador']);
    }

    public function testElFormato1DeParametrosSigueLeyendose(): void
    {
        $casos = Vectores::casosDe('parametros', self::parametros(1, [], ['cabeceras' => ['x-consultar-sii' => 'true']]));

        self::assertSame(['x-consultar-sii' => 'true'], $casos[0]['esperado']['cabeceras']);
    }

    public function testUnaRespuestaDelFormato1SinCuerpoEsVacia(): void
    {
        self::assertSame('', Vectores::cuerpo(['status' => 200]));
    }

    // El corpus

    public function testElCorpusSeLeeConLosBytesDecodificados(): void
    {
        $casos = Vectores::casosDelCorpus(self::corpus(1, ['id' => 1, 'tipo' => 'fijo', 'bytesBase64' => '4oI=', 'esperado' => [65533]]));

        self::assertSame([['id' => 1, 'tipo' => 'fijo', 'bytes' => "\xE2\x82", 'esperado' => [65533]]], $casos);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function corpusRechazados(): array
    {
        $caso = ['id' => 1, 'tipo' => 'fijo', 'bytesBase64' => '4oI=', 'esperado' => [65533]];

        return [
            'version desconocida' => [self::corpus(2, $caso), 'formato 2'],
            'sin semilla' => [['version' => 1, 'casos' => [$caso]], 'faltan claves: semilla'],
            'clave desconocida arriba' => [self::corpus(1, $caso) + ['nota' => 1], 'claves desconocidas: nota'],
            'clave desconocida en un caso' => [self::corpus(1, $caso + ['bytesHex' => 'e282']), 'claves desconocidas: bytesHex'],
            'falta una clave en un caso' => [self::corpus(1, array_diff_key($caso, ['tipo' => 0])), 'faltan claves: tipo'],
            'base64 no canónico' => [self::corpus(1, ['bytesBase64' => '4oJ='] + $caso), 'base64 canónico'],
            'esperado que no son code points' => [self::corpus(1, ['esperado' => ['a']] + $caso), 'code points'],
            'sin casos' => [['version' => 1, 'semilla' => 1, 'casos' => []], 'al menos un caso'],
        ];
    }

    #[DataProvider('corpusRechazados')]
    public function testLoQueNoConoceDelCorpusSeRechaza(mixed $contenido, string $mensaje): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($mensaje);

        Vectores::casosDelCorpus($contenido);
    }

    /**
     * @param array<string,mixed> $respuesta
     *
     * @return array<string,mixed>
     */
    private static function errores(int $version, array $respuesta): array
    {
        return ['version' => $version, 'casos' => [self::casoDeError($respuesta)]];
    }

    /**
     * @param array<string,mixed> $respuesta
     *
     * @return array<string,mixed>
     */
    private static function casoDeError(array $respuesta): array
    {
        return [
            'nombre' => 'un caso',
            'entrada' => [
                'operacion' => 'certificaciones_v1_stats',
                'metodo' => 'certificaciones.v1.stats',
                'params' => [],
                'respuesta' => $respuesta,
            ],
            'esperado' => [
                'clase' => 'ErrorDeNegocio',
                'jerarquia' => ['ErrorDeNegocio', 'ErrorDeApi', 'EnrolamientoError'],
                'status' => 500,
                'codigo' => null,
                'subcodigo' => null,
                'mensaje' => 'x',
                'reintentable' => null,
                'operacion' => 'certificaciones_v1_stats',
                'urlDeAyuda' => 'https://developers.enrolamiento.cl/',
            ],
        ];
    }

    /**
     * @param array<string,mixed> $esperado
     *
     * @return array<string,mixed>
     */
    private static function reintentos(int $version, array $esperado): array
    {
        return ['version' => $version, 'casos' => [self::casoDeReintento([['status' => 200, 'cuerpo' => '{}']], $esperado)]];
    }

    /**
     * @param list<array<string,mixed>> $respuestas
     * @param array<string,mixed> $esperado
     *
     * @return array<string,mixed>
     */
    private static function casoDeReintento(array $respuestas, array $esperado): array
    {
        return [
            'nombre' => 'un reintento',
            'entrada' => [
                'operacion' => 'certificaciones_v1_stats',
                'metodo' => 'certificaciones.v1.stats',
                'params' => [],
                'respuestas' => $respuestas,
            ],
            'esperado' => $esperado,
        ];
    }

    /**
     * @param array<string,mixed> $entrada Lo que se suma a la entrada.
     * @param array<string,mixed> $esperado Lo que se suma a lo esperado (con `envia: true`).
     *
     * @return array<string,mixed>
     */
    private static function parametros(int $version, array $entrada, array $esperado): array
    {
        return ['version' => $version, 'casos' => [self::casoDeParametros($entrada, $esperado)]];
    }

    /**
     * @param array<string,mixed> $entrada
     * @param array<string,mixed> $esperado
     *
     * @return array<string,mixed>
     */
    private static function casoDeParametros(array $entrada, array $esperado): array
    {
        return [
            'nombre' => 'un envío',
            'entrada' => [
                'operacion' => 'certificaciones_v1_consultar',
                'metodo' => 'certificaciones.v1.consultar',
                'params' => ['rut' => '11111111-1'],
                'ambienteDelCliente' => null,
            ] + $entrada,
            'esperado' => [
                'envia' => true,
                'metodoHttp' => 'GET',
                'ruta' => '/v1/certificaciones/11111111-1/consultar',
                'query' => [],
                'cuerpo' => null,
            ] + $esperado,
        ];
    }

    /**
     * @param array<string,mixed> $caso
     *
     * @return array<string,mixed>
     */
    private static function corpus(int $version, array $caso): array
    {
        return ['version' => $version, 'semilla' => 20261209, 'casos' => [$caso]];
    }
}
