<?php

declare(strict_types=1);

namespace Enrolamiento\Tests\Conformance;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\Generated\Operaciones;

/**
 * Lee un archivo de vectores de `enrolamiento/sdk-conformance` desde la carpeta de la variable
 * `ENROLAMIENTO_VECTORES` (README de sdk-conformance, «Cómo se leen los vectores»).
 *
 * Entiende el formato 1 de todos los archivos; el formato 2 de `errores.json` y `reintentos.json` (una respuesta
 * trae `cuerpo` o `cuerpoBase64`, exactamente uno; un reintento puede traer `esperado.datos`); el formato 3 de
 * `reintentos.json` (`esperado.sinDatos`, desde `vectors-v4`); el formato 2 de `parametros.json` (las `cabeceras` de
 * `opcionesDelCliente` y `opcionesDeLlamada`, `esperado.queryCodificada` y `esperado.userAgentDelIntegrador`, desde
 * `vectors-v4`), y el corpus de UTF-8 (`utf8-corpus.json`). Rechaza una `version` que no conoce y toda clave que no conoce, en el caso, en `entrada`, en
 * `esperado` y en cada respuesta simulada: un harness que ignorara `cuerpoBase64` correría el caso con el cuerpo
 * vacío y pasaría sin probar nada. Las pruebas de esta lectura están en `tests/FormatoDeVectoresTest.php`.
 *
 * Sin la variable, o con un archivo que no entiende, lanza una excepción con un mensaje que dice qué hacer: llamado
 * desde un data provider, PHPUnit marca la prueba como fallida. Las pruebas de conformidad nunca se saltan.
 */
final class Vectores
{
    private const VARIABLE = 'ENROLAMIENTO_VECTORES';

    /** Los archivos de casos y las versiones de su formato que este harness entiende. Cada formato amplía el anterior. */
    public const VERSIONES_CONOCIDAS = [
        'webhooks' => [1],
        'ambiente' => [1],
        'parametros' => [1, 2],
        'errores' => [1, 2],
        'reintentos' => [1, 2, 3],
    ];

    /** Las versiones del corpus de UTF-8 (`utf8-corpus.json`) que este harness entiende. */
    public const VERSIONES_DEL_CORPUS = [1];

    /** Las claves de `entrada` de una llamada a una operación. */
    private const LLAMADA = ['operacion', 'metodo', 'params'];

    /**
     * Los casos de un archivo, en el orden del archivo.
     *
     * @param string $archivo El nombre del archivo, con o sin `.json`: `webhooks`, `ambiente`, `errores`…
     *
     * @return list<array{nombre: string, entrada: array<string,mixed>, esperado: array<string,mixed>}>
     */
    public static function cargar(string $archivo): array
    {
        $archivo = str_ends_with($archivo, '.json') ? substr($archivo, 0, -5) : $archivo;

        return self::casosDe($archivo, self::leer($archivo . '.json'));
    }

    /**
     * Comprueba el contenido de un archivo de casos, ya leído como JSON (arreglos asociativos), y devuelve sus casos.
     * Lanza `\RuntimeException` ante lo que no conoce.
     *
     * @param string $archivo El nombre del archivo, sin `.json`: una clave de {@see VERSIONES_CONOCIDAS}.
     *
     * @return list<array{nombre: string, entrada: array<string,mixed>, esperado: array<string,mixed>}>
     */
    public static function casosDe(string $archivo, mixed $contenido): array
    {
        $conocidas = self::VERSIONES_CONOCIDAS[$archivo] ?? throw new \RuntimeException(sprintf(
            '%s.json: este harness no conoce ese archivo.',
            $archivo,
        ));
        $donde = $archivo . '.json';
        $datos = self::comprobarClaves($donde, $contenido, ['version', 'casos']);
        $version = $datos['version'];
        if (!is_int($version) || !in_array($version, $conocidas, true)) {
            throw new \RuntimeException(sprintf(
                '%s: formato %s; este harness entiende el %s. Actualice el harness o fije los vectores a una etiqueta '
                . 'que entienda.',
                $donde,
                json_encode($version),
                implode(' y el ', $conocidas),
            ));
        }
        if (!is_array($datos['casos']) || !array_is_list($datos['casos']) || $datos['casos'] === []) {
            throw new \RuntimeException(sprintf('%s: «casos» no es una lista con al menos un caso.', $donde));
        }

        $casos = [];
        foreach ($datos['casos'] as $i => $caso) {
            $casos[] = self::comprobarCaso($archivo, $version, $caso, $i);
        }

        return $casos;
    }

    /**
     * Los casos del corpus de UTF-8 (`utf8-corpus.json`), con los bytes ya decodificados del base64.
     *
     * @return list<array{id: int, tipo: string, bytes: string, esperado: list<int>}>
     */
    public static function corpus(): array
    {
        return self::casosDelCorpus(self::leer('utf8-corpus.json'));
    }

    /**
     * Comprueba el corpus de UTF-8, ya leído como JSON, y devuelve sus casos. Lanza ante lo que no conoce.
     *
     * @return list<array{id: int, tipo: string, bytes: string, esperado: list<int>}>
     */
    public static function casosDelCorpus(mixed $contenido): array
    {
        $donde = 'utf8-corpus.json';
        $datos = self::comprobarClaves($donde, $contenido, ['version', 'semilla', 'casos']);
        if (!in_array($datos['version'], self::VERSIONES_DEL_CORPUS, true)) {
            throw new \RuntimeException(sprintf(
                '%s: formato %s; este harness entiende el %s.',
                $donde,
                json_encode($datos['version']),
                implode(' y el ', self::VERSIONES_DEL_CORPUS),
            ));
        }
        if (!is_array($datos['casos']) || !array_is_list($datos['casos']) || $datos['casos'] === []) {
            throw new \RuntimeException(sprintf('%s: «casos» no es una lista con al menos un caso.', $donde));
        }

        $casos = [];
        foreach ($datos['casos'] as $i => $caso) {
            $aqui = sprintf('%s, caso #%d', $donde, $i + 1);
            $caso = self::comprobarClaves($aqui, $caso, ['id', 'tipo', 'bytesBase64', 'esperado']);
            $esperado = $caso['esperado'];
            if (!is_int($caso['id']) || !is_string($caso['tipo']) || !is_array($esperado) || !array_is_list($esperado)) {
                throw new \RuntimeException(sprintf('%s: «id», «tipo» o «esperado» no tienen su tipo.', $aqui));
            }
            $puntos = [];
            foreach ($esperado as $punto) {
                if (!is_int($punto)) {
                    throw new \RuntimeException(sprintf('%s: «esperado» no es una lista de code points.', $aqui));
                }
                $puntos[] = $punto;
            }
            $casos[] = [
                'id' => $caso['id'],
                'tipo' => $caso['tipo'],
                'bytes' => self::base64Canonico($aqui . ', bytesBase64', $caso['bytesBase64']),
                'esperado' => $puntos,
            ];
        }

        return $casos;
    }

    /**
     * El cuerpo de una respuesta simulada, ya comprobada: los bytes de `cuerpoBase64`, o el texto de `cuerpo` (que
     * se envía en UTF-8), o vacío si no trae ninguno (el formato 1 lo permite).
     *
     * @param array<array-key,mixed> $respuesta
     */
    public static function cuerpo(array $respuesta): string
    {
        if (array_key_exists('cuerpoBase64', $respuesta)) {
            return self::base64Canonico('cuerpoBase64', $respuesta['cuerpoBase64']);
        }
        $cuerpo = $respuesta['cuerpo'] ?? '';
        if (!is_string($cuerpo)) {
            throw new \RuntimeException('«cuerpo» no es un texto.');
        }

        return $cuerpo;
    }

    /**
     * Los mismos casos como data provider de PHPUnit: el nombre del caso es la clave y los argumentos son
     * `(array $entrada, array $esperado)`.
     *
     * @param string $archivo Como en {@see cargar()}.
     *
     * @return array<string, array{0: array<string,mixed>, 1: array<string,mixed>}>
     */
    public static function comoProveedor(string $archivo): array
    {
        $proveedor = [];
        foreach (self::cargar($archivo) as $caso) {
            if (array_key_exists($caso['nombre'], $proveedor)) {
                throw new \RuntimeException(sprintf('El caso «%s» de %s está repetido.', $caso['nombre'], $archivo));
            }
            $proveedor[$caso['nombre']] = [$caso['entrada'], $caso['esperado']];
        }

        return $proveedor;
    }

    /**
     * Llama la operación `$operacionId` de un vector por su método público: `grupo` y `nombre` del catálogo, en
     * camelCase (guía 1: `caf_v1_anulacion_masiva_anular` es `$cliente->caf->anulacionMasivaAnular()`). Los `params`
     * van con los nombres del catálogo, que son los de PHP: un parámetro de cabecera va por su clave de `enCabecera`
     * (`consultarSii`), sin traducir (guía 12).
     *
     * @param array<array-key, mixed> $params
     * @param array<array-key, mixed> $opciones Las de la llamada (`cabeceras`).
     */
    public static function llamarPorElMetodo(
        ClienteEnrolamiento $cliente,
        string $operacionId,
        array $params,
        array $opciones = [],
    ): mixed {
        $operacion = Operaciones::todas()[$operacionId] ?? throw new \RuntimeException(sprintf(
            'El vector nombra la operación «%s», que el catálogo no tiene.',
            $operacionId,
        ));
        $objeto = $cliente;
        foreach ($operacion->grupo as $grupo) {
            $objeto = $objeto->{self::camello($grupo)};
        }
        $metodo = [$objeto, self::camello($operacion->nombre)];
        if (!is_callable($metodo)) {
            throw new \RuntimeException(sprintf('No hay un método público para «%s».', $operacionId));
        }

        return $metodo($params, $opciones);
    }

    /** `anulacion_masiva.anular` → `anulacionMasivaAnular`. */
    private static function camello(string $nombre): string
    {
        $partes = preg_split('/[._]/', $nombre) ?: [];
        $camello = (string) array_shift($partes);
        foreach ($partes as $parte) {
            $camello .= ucfirst($parte);
        }

        return $camello;
    }

    /**
     * Un caso de `$archivo`, en el formato `$version`.
     *
     * @return array{nombre: string, entrada: array<string,mixed>, esperado: array<string,mixed>}
     */
    private static function comprobarCaso(string $archivo, int $version, mixed $caso, int $indice): array
    {
        $nombre = is_array($caso) && is_string($caso['nombre'] ?? null) ? $caso['nombre'] : '#' . ($indice + 1);
        $donde = sprintf('%s.json, caso «%s»', $archivo, $nombre);
        $caso = self::comprobarClaves($donde, $caso, ['nombre', 'entrada', 'esperado']);
        if (!is_string($caso['nombre'])) {
            throw new \RuntimeException(sprintf('%s: «nombre» no es un texto.', $donde));
        }
        $esperado = $caso['esperado'];
        switch ($archivo) {
            case 'webhooks':
                $entrada = self::comprobarClaves("{$donde}, entrada", $caso['entrada'], ['cuerpoBase64', 'cabeceras', 'secreto', 'ahora'], ['toleranciaMs']);
                $valido = is_array($esperado) && ($esperado['valido'] ?? null) === true;
                $esperado = self::comprobarClaves("{$donde}, esperado", $esperado, $valido ? ['valido', 'evento'] : ['valido', 'error']);
                break;
            case 'ambiente':
            case 'parametros':
                // El formato 2 de parametros.json (vectors-v4) suma las cabeceras de las opciones, la query codificada y
                // el User-Agent del integrador.
                $formato2 = $archivo === 'parametros' && $version >= 2;
                $opciones = $formato2 ? ['opcionesDelCliente', 'opcionesDeLlamada'] : [];
                $entrada = self::comprobarClaves("{$donde}, entrada", $caso['entrada'], [...self::LLAMADA, 'ambienteDelCliente'], $opciones);
                foreach ($opciones as $clave) {
                    if (array_key_exists($clave, $entrada)) {
                        self::comprobarOpciones("{$donde}, {$clave}", $entrada[$clave]);
                    }
                }
                $envia = is_array($esperado) && ($esperado['envia'] ?? null) === true;
                $extras = $formato2 ? ['queryCodificada', 'userAgentDelIntegrador'] : [];
                $esperado = $envia
                    ? self::comprobarClaves("{$donde}, esperado", $esperado, ['envia', 'metodoHttp', 'ruta', 'query', 'cuerpo'], ['cabeceras', ...$extras])
                    : self::comprobarClaves("{$donde}, esperado", $esperado, ['envia', 'error'], ['sugerencia']);
                if (array_key_exists('queryCodificada', $esperado)) {
                    self::comprobarTextos("{$donde}, queryCodificada", $esperado['queryCodificada'], false);
                }
                if (array_key_exists('userAgentDelIntegrador', $esperado)
                    && $esperado['userAgentDelIntegrador'] !== null && !is_string($esperado['userAgentDelIntegrador'])) {
                    throw new \RuntimeException(sprintf('%s: «userAgentDelIntegrador» no es un texto ni null.', $donde));
                }
                break;
            case 'errores':
                $entrada = self::comprobarClaves("{$donde}, entrada", $caso['entrada'], [...self::LLAMADA, 'respuesta']);
                self::comprobarRespuesta("{$donde}, respuesta", $entrada['respuesta'], $version);
                $esperado = self::comprobarClaves("{$donde}, esperado", $esperado, [
                    'clase', 'jerarquia', 'status', 'codigo', 'subcodigo', 'mensaje', 'reintentable', 'operacion', 'urlDeAyuda',
                ]);
                break;
            default:
                $entrada = self::comprobarClaves("{$donde}, entrada", $caso['entrada'], [...self::LLAMADA, 'respuestas'], ['opcionesDelCliente']);
                if (!is_array($entrada['respuestas']) || !array_is_list($entrada['respuestas']) || $entrada['respuestas'] === []) {
                    throw new \RuntimeException(sprintf('%s: «respuestas» no es una lista con al menos una.', $donde));
                }
                foreach ($entrada['respuestas'] as $i => $respuesta) {
                    self::comprobarRespuesta(sprintf('%s, respuesta %d', $donde, $i + 1), $respuesta, $version);
                }
                $esperado = self::comprobarClaves("{$donde}, esperado", $esperado, ['intentos'], match ($version) {
                    1 => ['lanza'],
                    2 => ['lanza', 'datos'],
                    default => ['lanza', 'datos', 'sinDatos'],
                });
                // Formato 3: `sinDatos` es `true`, y nunca junto a `datos` ni a `lanza`.
                if (array_key_exists('sinDatos', $esperado)) {
                    if ($esperado['sinDatos'] !== true) {
                        throw new \RuntimeException(sprintf('%s: «sinDatos» tiene que ser true.', $donde));
                    }
                    if (array_key_exists('datos', $esperado) || array_key_exists('lanza', $esperado)) {
                        throw new \RuntimeException(sprintf('%s: «sinDatos» no va con «datos» ni con «lanza».', $donde));
                    }
                }
        }

        return ['nombre' => $caso['nombre'], 'entrada' => $entrada, 'esperado' => $esperado];
    }

    /**
     * Las opciones de un caso de envío (formato 2 de `parametros.json`): solo `cabeceras`, de nombre a texto o `null`.
     */
    private static function comprobarOpciones(string $donde, mixed $opciones): void
    {
        $opciones = self::comprobarClaves($donde, $opciones, ['cabeceras']);
        self::comprobarTextos("{$donde}, cabeceras", $opciones['cabeceras'], true);
    }

    /** `$objeto` es un objeto JSON de nombre a texto (o a `null`, con `$conNull`); si no, lanza. */
    private static function comprobarTextos(string $donde, mixed $objeto, bool $conNull): void
    {
        if (!is_array($objeto) || ($objeto !== [] && array_is_list($objeto))) {
            throw new \RuntimeException(sprintf('%s: no es un objeto.', $donde));
        }
        foreach ($objeto as $valor) {
            if (!is_string($valor) && !($conNull && $valor === null)) {
                throw new \RuntimeException(sprintf('%s: no es un objeto de nombre a texto%s.', $donde, $conNull ? ' o null' : ''));
            }
        }
    }

    /**
     * Una respuesta simulada: `{ "red": true }`, o `status` con `cabeceras` opcionales y el cuerpo. En el formato 2
     * el cuerpo es `cuerpo` (texto) o `cuerpoBase64` (bytes, en base64 canónico), exactamente uno; en el formato 1,
     * solo `cuerpo`, opcional.
     */
    private static function comprobarRespuesta(string $donde, mixed $respuesta, int $version): void
    {
        if (is_array($respuesta) && array_key_exists('red', $respuesta)) {
            self::comprobarClaves($donde, $respuesta, ['red']);
            if ($respuesta['red'] !== true) {
                throw new \RuntimeException(sprintf('%s: «red» tiene que ser true.', $donde));
            }
            return;
        }
        if ($version === 1) {
            self::comprobarClaves($donde, $respuesta, ['status'], ['cabeceras', 'cuerpo']);
            return;
        }
        $respuesta = self::comprobarClaves($donde, $respuesta, ['status'], ['cabeceras', 'cuerpo', 'cuerpoBase64']);
        if (array_key_exists('cuerpo', $respuesta) === array_key_exists('cuerpoBase64', $respuesta)) {
            throw new \RuntimeException(sprintf('%s: una respuesta trae «cuerpo» o «cuerpoBase64», exactamente uno.', $donde));
        }
        if (array_key_exists('cuerpoBase64', $respuesta)) {
            self::base64Canonico("{$donde}, cuerpoBase64", $respuesta['cuerpoBase64']);
        }
    }

    /**
     * `$objeto` si es un objeto JSON (un arreglo asociativo, o vacío) con todas las claves de `$obligatorias` y
     * ninguna fuera de `$obligatorias` y `$opcionales`; si no, lanza.
     *
     * @param list<string> $obligatorias
     * @param list<string> $opcionales
     *
     * @return array<string,mixed>
     */
    private static function comprobarClaves(string $donde, mixed $objeto, array $obligatorias, array $opcionales = []): array
    {
        if (!is_array($objeto) || ($objeto !== [] && array_is_list($objeto))) {
            throw new \RuntimeException(sprintf('%s: no es un objeto.', $donde));
        }
        $faltan = array_values(array_filter($obligatorias, static fn (string $clave): bool => !array_key_exists($clave, $objeto)));
        if ($faltan !== []) {
            throw new \RuntimeException(sprintf('%s: faltan claves: %s.', $donde, implode(', ', $faltan)));
        }
        $desconocidas = array_values(array_diff(array_map('strval', array_keys($objeto)), $obligatorias, $opcionales));
        if ($desconocidas !== []) {
            throw new \RuntimeException(sprintf('%s: claves desconocidas: %s.', $donde, implode(', ', $desconocidas)));
        }

        /** @var array<string,mixed> $objeto */
        return $objeto;
    }

    /** Los bytes de `$valor`, si es base64 canónico (el que volvería a dar codificarlos); si no, lanza. */
    private static function base64Canonico(string $donde, mixed $valor): string
    {
        $bytes = is_string($valor) ? base64_decode($valor, true) : false;
        if ($bytes === false || base64_encode($bytes) !== $valor) {
            throw new \RuntimeException(sprintf('%s: no es base64 canónico.', $donde));
        }

        return $bytes;
    }

    /** El JSON de `$nombre` en la carpeta de los vectores. */
    private static function leer(string $nombre): mixed
    {
        $ruta = self::carpeta() . DIRECTORY_SEPARATOR . $nombre;
        if (!is_file($ruta)) {
            throw new \RuntimeException(sprintf(
                'No existe %s: revise que %s apunte a la carpeta vectors de sdk-conformance.',
                $ruta,
                self::VARIABLE,
            ));
        }
        $texto = file_get_contents($ruta);
        if ($texto === false) {
            throw new \RuntimeException(sprintf('No se pudo leer %s.', $ruta));
        }

        return json_decode($texto, true, 512, JSON_THROW_ON_ERROR);
    }

    private static function carpeta(): string
    {
        $carpeta = getenv(self::VARIABLE);
        if (!is_string($carpeta) || $carpeta === '') {
            $carpeta = $_SERVER[self::VARIABLE] ?? null;
        }
        if (!is_string($carpeta) || $carpeta === '') {
            throw new \RuntimeException(sprintf(
                'Falta la variable %1$s: defínala con la carpeta vectors de enrolamiento/sdk-conformance, por ejemplo '
                . '«%1$s=$PWD/../sdk-conformance/vectors composer test» (vea CONTRIBUTING.md, «Los vectores de '
                . 'conformidad»). Las pruebas de conformidad no se saltan.',
                self::VARIABLE,
            ));
        }

        return rtrim($carpeta, '/\\');
    }
}
