<?php

/*
 * Router de `php -S` para TransporteCurlTest. Responde según la cabecera `X-Escenario` y anota cada pedido, con el
 * valor de `X-Prueba`, en el archivo de la variable ENROLAMIENTO_REGISTRO (una línea por pedido).
 *
 * - `eco` (por omisión): 200 con un JSON que describe el pedido recibido; las cabeceras `X-`, en hexadecimal, para ver
 *   sus bytes exactos.
 * - `lento`: espera 2 s y responde 200 `{}`.
 * - `limite-una-vez`: el primer pedido de la prueba recibe 429 con `Retry-After: 1`; los siguientes, 200.
 * - `redireccion`: 302 a otra ruta.
 * - `cabeceras`: 200 con cabeceras repetidas y con mayúsculas.
 */

declare(strict_types=1);

$registro = (string) getenv('ENROLAMIENTO_REGISTRO');
$prueba = (string) ($_SERVER['HTTP_X_PRUEBA'] ?? '');
$anteriores = 0;
if (is_file($registro)) {
    foreach (file($registro, FILE_IGNORE_NEW_LINES) ?: [] as $linea) {
        if ($linea === $prueba) {
            $anteriores++;
        }
    }
}
file_put_contents($registro, $prueba . "\n", FILE_APPEND | LOCK_EX);

switch ($_SERVER['HTTP_X_ESCENARIO'] ?? 'eco') {
    case 'lento':
        sleep(2);
        header('Content-Type: application/json');
        echo '{}';
        break;
    case 'limite-una-vez':
        if ($anteriores === 0) {
            http_response_code(429);
            header('Retry-After: 1');
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Demasiados pedidos.';
        } else {
            header('Content-Type: application/json');
            echo '"<AUTORIZACION/>"';
        }
        break;
    case 'redireccion':
        http_response_code(302);
        header('Location: /v1/otra-ruta');
        break;
    case 'cabeceras':
        header('X-Doble: uno');
        header('X-Doble: dos', false);
        header('X-Con-Mayusculas: Valor');
        header('Content-Type: application/json');
        echo '{}';
        break;
    default:
        header('Content-Type: application/json');
        echo json_encode([
            'metodo' => $_SERVER['REQUEST_METHOD'],
            'uri' => $_SERVER['REQUEST_URI'],
            'contentType' => $_SERVER['CONTENT_TYPE'] ?? null,
            'accept' => $_SERVER['HTTP_ACCEPT'] ?? null,
            'userAgent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
            'expect' => $_SERVER['HTTP_EXPECT'] ?? null,
            'cuerpo' => file_get_contents('php://input'),
            'cabecerasXHex' => (object) array_map(
                'bin2hex',
                array_filter($_SERVER, static fn ($clave): bool => str_starts_with((string) $clave, 'HTTP_X_'), ARRAY_FILTER_USE_KEY),
            ),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

return true;
