<?php

declare(strict_types=1);

/*
 * Llamadas de ejemplo que PHPStan revisa (composer stan): las formas de arreglo del PHPDoc generado tienen que ser
 * ciertas. No se ejecuta.
 *
 * Las líneas marcadas para que PHPStan las ignore son errores a propósito: si PHPStan deja de verlos (porque una
 * forma se volvió `mixed` o abierta), `reportUnmatchedIgnoredErrors` hace fallar el análisis.
 */

namespace Enrolamiento\Tests\Stan;

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\Generated\Enums\EstadoCertificacion;

function entero(int $valor): void
{
}

function texto(string $valor): void
{
}

function usar(ClienteEnrolamiento $cliente): void
{
    $stats = $cliente->certificaciones->v1->stats();
    if ($stats !== null) {
        entero($stats['Total'] ?? 0);
        // La respuesta es una forma abierta: una clave que la API sume después se lee sin error.
        texto((string) ($stats['CampoNuevo'] ?? ''));
        // @phpstan-ignore argument.type (Total es int: la forma de la respuesta es precisa)
        texto($stats['Total'] ?? 0);
    }

    $certificacion = $cliente->certificaciones->v1->consultar(['rut' => '11111111-1']);
    if ($certificacion !== null && ($certificacion['Estado'] ?? null) === EstadoCertificacion::COMPLETADA) {
        entero($certificacion['Estado']);
    }

    $caf = $cliente->caf->descargar(
        ['rut' => '11111111-1', 'tipoDocumento' => 33, 'cantidad' => 1, 'ambiente' => 0],
        ['timeoutMs' => 120000, 'maxReintentos' => 0],
    );
    if ($caf !== null) {
        texto($caf);
    }

    // @phpstan-ignore argument.type (errata: `ambeinte` no es un parámetro; la forma de $params es cerrada)
    $cliente->caf->listar(['rut' => '11111111-1', 'tipoDocumento' => 33, 'ambeinte' => 0]);

    // @phpstan-ignore argument.type (ambiente es el entero 0 o 1, no un texto)
    $cliente->caf->listar(['rut' => '11111111-1', 'tipoDocumento' => 33, 'ambiente' => '0']);

    // @phpstan-ignore arguments.count (params es obligatorio: la operación tiene parámetros requeridos)
    $cliente->caf->listar();

    // @phpstan-ignore argument.type (falta `rut`, que es requerido)
    $cliente->caf->listar(['tipoDocumento' => 33]);

    // @phpstan-ignore argument.type (timeoutMs es un entero de milisegundos)
    $cliente->caf->listar(['rut' => '11111111-1', 'tipoDocumento' => 33], ['timeoutMs' => '65000']);

    $estado = $cliente->portabilidad->estado(['rut' => '11111111-1']);
    if ($estado !== null) {
        entero($estado['paso']);
        texto($estado['pantalla']);
        if ($estado['avance'] !== null) {
            entero($estado['avance']['completos'] ?? 0);
        }
        foreach ($estado['etapas'] as $etapa) {
            texto($etapa['estado']);
        }
        // @phpstan-ignore argument.type (siguiente_consulta_en es int: la forma de la respuesta es precisa)
        texto($estado['siguiente_consulta_en']);
    }

    $cliente->empresas->permisos(['rutEmpresa' => '11111111-1', 'rutUsuario' => '22222222-2']);
    $cliente->respaldos->listar();
}
