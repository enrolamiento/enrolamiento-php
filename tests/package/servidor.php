<?php

/*
 * Router de `php -S` para run.php: responde a GET /v1/certificaciones/stats el ejemplo 200 del contrato
 * (contract/openapi.json) si el pedido trae la autenticación y el User-Agent del SDK; a todo lo demás, 404.
 */

declare(strict_types=1);

$ruta = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$autorizacion = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
$agente = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || $ruta !== '/v1/certificaciones/stats') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Ruta no encontrada.';

    return true;
}
if (!str_starts_with($autorizacion, 'Basic ') || !str_starts_with($agente, 'enrolamiento-php/')) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Faltan la autenticación o el User-Agent del SDK.';

    return true;
}

$contrato = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/contract/openapi.json'), true);
$respuesta = $contrato['paths']['/v1/certificaciones/stats']['get']['responses']['200'];
$ejemplo = $respuesta['content']['application/json']['example'];
header('Content-Type: application/json; charset=utf-8');
echo json_encode($ejemplo);

return true;
