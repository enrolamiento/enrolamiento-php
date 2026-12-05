<?php

declare(strict_types=1);

namespace Enrolamiento\Tests\Conformance;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\Generated\Operaciones;

/**
 * Lee un archivo de vectores de `enrolamiento/sdk-conformance` desde la carpeta de la variable
 * `ENROLAMIENTO_VECTORES` (README de sdk-conformance, «Cómo se leen los vectores»).
 *
 * Sin la variable, o con un archivo que no tiene la forma `{ "version": 1, "casos": [...] }`, lanza una excepción
 * con un mensaje que dice qué hacer: llamado desde un data provider, PHPUnit marca la prueba como fallida. Las
 * pruebas de conformidad nunca se saltan.
 */
final class Vectores
{
    private const VARIABLE = 'ENROLAMIENTO_VECTORES';

    /**
     * Los casos de un archivo, en el orden del archivo.
     *
     * @param string $archivo El nombre del archivo, con o sin `.json`: `webhooks`, `ambiente`, `errores`…
     *
     * @return list<array{nombre: string, entrada: array<string,mixed>, esperado: array<string,mixed>}>
     */
    public static function cargar(string $archivo): array
    {
        $ruta = self::carpeta() . DIRECTORY_SEPARATOR . (str_ends_with($archivo, '.json') ? $archivo : $archivo . '.json');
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
        $datos = json_decode($texto, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($datos) || ($datos['version'] ?? null) !== 1 || !is_array($datos['casos'] ?? null)
            || !array_is_list($datos['casos']) || $datos['casos'] === []) {
            throw new \RuntimeException(sprintf(
                '%s no tiene la forma { "version": 1, "casos": [...] } con al menos un caso.',
                $ruta,
            ));
        }

        $casos = [];
        foreach ($datos['casos'] as $i => $caso) {
            if (!is_array($caso) || !is_string($caso['nombre'] ?? null) || !is_array($caso['entrada'] ?? null)
                || !is_array($caso['esperado'] ?? null)) {
                throw new \RuntimeException(sprintf(
                    'El caso %d de %s no tiene «nombre» de texto, «entrada» y «esperado».',
                    $i,
                    $ruta,
                ));
            }
            /** @var array<string,mixed> $entrada */
            $entrada = $caso['entrada'];
            /** @var array<string,mixed> $esperado */
            $esperado = $caso['esperado'];
            $casos[] = ['nombre' => $caso['nombre'], 'entrada' => $entrada, 'esperado' => $esperado];
        }

        return $casos;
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
     * camelCase (guía 1: `caf_v1_anulacion_masiva_anular` es `$cliente->caf->anulacionMasivaAnular()`).
     *
     * @param array<array-key, mixed> $params
     */
    public static function llamarPorElMetodo(ClienteEnrolamiento $cliente, string $operacionId, array $params): mixed
    {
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

        return $metodo($params);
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
