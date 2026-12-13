# Enrolamiento

SDK oficial de la [API de Enrolamiento](https://developers.enrolamiento.cl) para PHP: certificación de emisores de
documentos tributarios electrónicos ante el SII, folios (CAF), certificados digitales, datos de empresas,
portabilidad y respaldos MiPyme. Arma la autenticación, clasifica los errores, reintenta lo que el contrato de la API
permite reintentar y verifica los webhooks. Usa `ext-curl` y no necesita Guzzle ni otro cliente HTTP; si usted ya
tiene uno PSR-18, puede pasárselo.

## Instalación

```sh
composer require enrolamiento/enrolamiento
```

Requiere PHP 8.1 o posterior con `ext-curl` y `ext-json`. Vea [Compatibilidad](#compatibilidad).

## Probar sin cuenta

El sandbox, `ClienteEnrolamiento::URL_DEL_SANDBOX` (`https://sandbox.enrolamiento.cl`), responde los ejemplos del
contrato, sin estado y sin tocar el SII. Acepta cualquier usuario y APIKey: use valores de prueba, nunca su APIKey
real. Es compartido y admite 5 llamadas por segundo.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Enrolamiento\ClienteEnrolamiento;

// El sandbox responde los ejemplos del contrato, sin estado: sirve cualquier usuario y APIKey de prueba.
$enrolamiento = new ClienteEnrolamiento([
    'urlBase' => ClienteEnrolamiento::URL_DEL_SANDBOX,
    'usuario' => '11111111-1',
    'apikey' => 'cualquiera',
    'ambiente' => 0,
]);

$estadisticas = $enrolamiento->certificaciones->v1->stats();
echo 'Certificaciones en el sandbox: ', $estadisticas['Total'] ?? 0, "\n";
```

## Primera llamada

El cliente lee las credenciales de `ENROLAMIENTO_USUARIO` y `ENROLAMIENTO_APIKEY` si no se las pasa en las opciones
(`usuario`, `apikey`). Las busca en cada pedido, en `$_SERVER`, luego en `$_ENV` y al final con `getenv()`. En la
API conviven dos RUT. El usuario es el RUT de su empresa, como proveedor de software, el mismo con el que entra al
portal del cliente; la APIKey es la «Llave de acceso» de **Mi cuenta › API**. El RUT de cada llamada es el de la
empresa cliente que usted certifica. No escriba la APIKey en el código ni la mande al navegador.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\ErrorDeApi;

// Lee ENROLAMIENTO_USUARIO y ENROLAMIENTO_APIKEY del entorno. Sin `ambiente`, ninguna operación que lo recibe sale.
$enrolamiento = new ClienteEnrolamiento(['ambiente' => 0]);

// Una lectura de su cuenta, sin RUT ni `ambiente`: si responde, sus credenciales sirven.
$estadisticas = $enrolamiento->certificaciones->v1->stats();
echo 'Certificaciones de su cuenta: ', $estadisticas['Total'] ?? 0, "\n";

try {
    $certificacion = $enrolamiento->certificaciones->v1->consultar(['rut' => '11111111-1']);
    echo 'Estado: ', $certificacion['Estado'] ?? 'sin estado', "\n";
} catch (ErrorDeApi $error) {
    // Una empresa que todavía no se certifica con usted no tiene certificación: la API responde 404.
    if ($error->status !== 404) {
        throw $error;
    }
    echo "Esa empresa no tiene certificación.\n";
}
```

`certificaciones->v1->stats()` no recibe RUT: es lo primero que conviene probar. `consultar` responde **404** cuando
la empresa todavía no tiene una certificación con su cuenta; no es una falla de sus credenciales ni del SDK. Cree la
certificación con `certificaciones->v2->crear` y vuelva a consultar. El ejemplo decide por `$error->status` porque
ese 404 no trae `codigo`, solo el mensaje; con cualquier otro error, decida por `codigo` (ver [Errores](#errores)).

El cliente tiene un método por operación de la API, agrupados como en la
[referencia](https://developers.enrolamiento.cl/docs/referencia/):

| Grupo | Métodos |
|---|---|
| `certificaciones->v1` | `actualizar`, `actualizarCasillasIntercambio`, `buscar`, `consultar`, `crear`, `declararCumplimiento`, `iniciar`, `reiniciar`, `stats` |
| `certificaciones->v2` | `actualizar`, `crear`, `iniciar` |
| `caf` | `anulacionMasivaAnular`, `anulacionMasivaListar`, `anulados`, `anular`, `consulta`, `descargar`, `detalleFolios`, `detalleFoliosTodos`, `estadoFolios`, `listar`, `olvidarMemoria`, `reobtener`, `vencidos` |
| `certificados` | `descargarECert`, `solicitar`, `validar` |
| `empresas` | `datos`, `permisos` |
| `portabilidad` | `estado`, `sesiones` |
| `respaldos` | `consultar`, `descargar`, `listar` |

### Parámetros

Cada método recibe un solo arreglo con los nombres de campo de la API, sin traducir (`rut`, `tipoDocumento`, `Data`,
`Contrasenna`, `referencia_externa`); las cabeceras van sin `X-` y en camelCase (`consultarSii`). Las claves que
usted no pone no se envían, y una en `null` vale como no ponerla en la query, en una cabecera y en `ambiente`; en el
cuerpo va como el `null` de JSON, y en la ruta falta. Un segundo arreglo, opcional, cambia `timeoutMs`, `maxReintentos` y `cabeceras` solo
para esa llamada.

**Una errata en una clave** (`ambiete`, `tipodocumento`) nunca se envía: el SDK la detecta siempre, al llamar, y
lanza `ErrorDeConfiguracion` con una sugerencia («¿quiso decir `ambiente`?»), sin llamar a la API. Una errata a más
de una letra de la clave (`ambeinte`) se rechaza igual, sin sugerencia. Cada método trae además la forma de su
arreglo en PHPDoc (`@param array{rut: string, tipoDocumento: int, ambiente?: 0|1, …}`), que PhpStorm usa para
autocompletar. PHPStan 2 avisa antes de ejecutar de un tipo equivocado o de un parámetro
requerido que falta, pero una clave de más, como una errata, la avisa solo con
[bleeding edge](https://phpstan.org/blog/what-is-bleeding-edge) activado:

```neon
# phpstan.neon. Con PHPStan instalado como phar, la ruta es phar://phpstan.phar/conf/bleedingEdge.neon.
includes:
    - vendor/phpstan/phpstan/conf/bleedingEdge.neon
```

### Respuestas

Cada método devuelve el JSON de la respuesta 200 como arreglo asociativo, con los nombres del contrato
(`$certificacion['Estado']`, `$cafs['Cafs']`), o un texto, un entero o un booleano cuando la operación responde eso
(`caf->descargar` y `caf->reobtener` devuelven el XML del CAF en base64: decodifíquelo con `base64_decode`;
`certificados->validar`, `true`). Devuelve `null` si la respuesta 2xx no trae datos: vacía, o con solo un BOM
al comienzo y blanco de JSON (espacio, tabulación, salto de línea o retorno de carro). El cuerpo se lee siempre como
UTF-8, diga lo que diga el `charset` de `Content-Type`: cada secuencia de bytes que no es UTF-8 válido se lee como un
U+FFFD (�), como en el SDK de Node. Un escape `\uD800`–`\uDFFF` sin pareja en un texto o una clave del JSON también se
lee como U+FFFD, y la respuesta es éxito; un par (`\uD83D\uDE00`) es su carácter.

**Lea cada campo con `??`**, por ejemplo `$estadisticas['Total'] ?? 0`. Hoy el contrato no marca como obligatorio
ningún campo de las respuestas: la forma del PHPDoc los declara todos opcionales y PHPStan reporta un acceso directo
como `$estadisticas['Total']`. La API tampoco envía algunos campos cuando son `null`. Una clave que la API sume en
el futuro se lee igual: las formas de las respuestas son abiertas.

Los enums del contrato son enteros, con una clase de constantes por enum en `Enrolamiento\Generated\Enums`
(`EstadoCertificacion::COMPLETADA`, `Ambiente::HOMOLOGACION`). Compare con las constantes y deje siempre una rama
para un valor que no conozca: la API puede sumar valores.

## `ambiente`

**Advertencia:** una operación que recibe `ambiente` corre en **producción** del SII si `ambiente` falta o la API no
lo reconoce. Por eso el SDK:

- acepta solo el **entero** `0` (homologación) o `1` (producción), y lanza `ErrorDeConfiguracion` ante cualquier otro
  valor, sin enviar el pedido. El texto `'0'` (lo que devuelven `getenv()` y `env()`), `0.0`, `false` y `true`
  también se rechazan: convierta con `(int)`;
- toma el `ambiente` de la llamada o, si falta (o es `null`), el de las opciones del cliente;
- no envía sin `ambiente` ninguna de las 15 operaciones que lo reciben (las de `caf` salvo `olvidarMemoria`,
  `certificaciones->v1->actualizarCasillasIntercambio`, `certificados->validar` y `empresas->permisos`): lanza
  `ErrorDeConfiguracion`;
- rechaza una errata como `Ambiente` o `ambiete`, que de otro modo dejaría el pedido sin `ambiente`.

Defina `ambiente` en el cliente, siempre explícito: así ninguna llamada queda sin él. Cámbielo a producción solo
donde corresponde:

```php
use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\Generated\Enums\Ambiente;

$enrolamiento = new ClienteEnrolamiento(['ambiente' => Ambiente::HOMOLOGACION]);

// El certificado digital de la empresa, en base64, y su contraseña.
$certificado = [
    'Data' => base64_encode((string) file_get_contents('certificado.pfx')),
    'Contrasenna' => (string) getenv('CLAVE_DEL_PFX'),
];

// El de la llamada gana al del cliente.
$cafs = $enrolamiento->caf->listar(
    ['rut' => '11111111-1', 'tipoDocumento' => 33, 'ambiente' => Ambiente::PRODUCCION] + $certificado,
);
foreach ($cafs['Cafs'] ?? [] as $caf) {
    echo $caf['FolioInicial'] ?? '?', '-', $caf['FolioFinal'] ?? '?', "\n";
}
```

## Errores

Lo que lanza el SDK hereda de `EnrolamientoError`, que extiende `\RuntimeException`. Cuando la API respondió con un
status que no es 2xx, o con un 2xx con algo que no es JSON, el error hereda además de `ErrorDeApi`, con `status`,
`codigo`, `subcodigo`, `mensaje`, `reintentable`, `operacion`, `cabeceras`, `cuerpo` y `urlDeAyuda`, la dirección
donde la guía explica ese `codigo`. Son propiedades públicas de solo lectura. `cuerpo` guarda los bytes tal como
llegaron; `mensaje`, `codigo` y `subcodigo` se leen de él como UTF-8, con un U+FFFD por cada secuencia inválida.

| Clase | Cuándo |
|---|---|
| `ErrorDeNegocio` | La API rechazó el pedido, con código o sin él. También cualquier respuesta que no calza en las demás familias, como un 403 con la página HTML de un firewall. |
| `ErrorDeAutenticacion` | HTTP 401: credenciales inválidas o ausentes. |
| `ErrorDeLimite` | HTTP 409 sin `X-Codigo-Error`: se excedió el límite de pedidos. El pedido no se ejecutó. |
| `ErrorDeTiempoAgotado` | HTTP 504 sin `X-Codigo-Error`: la capa de entrada cortó a los 60 segundos. El pedido puede seguir en curso. |
| `ErrorDeFramework` | Cuerpo JSON con `Message`: ruta, verbo o parámetro inválido, o una excepción no controlada. |
| `ErrorDeApi` | La API respondió 2xx con algo que no es JSON (por ejemplo, la página HTML del SII). La operación pudo realizarse: verifique su resultado antes de repetirla. El SDK no la reintenta. Un 2xx sin datos (vacío, o con solo un BOM y blanco de JSON) no es error: el método devuelve `null`. |
| `ErrorDeConexion` | No llegó respuesta: la conexión falló o venció `timeoutMs` (`tiempoAgotado` es `true`). También si curl no pudo verificar el certificado TLS de la API: el mensaje dice cómo configurar los certificados de CA (ver [Compatibilidad](#compatibilidad)). |
| `ErrorDeConfiguracion` | El SDK no pudo armar el pedido y no llamó a la API: faltan credenciales o un parámetro requerido, falta `ambiente` o no es el entero 0 ni 1, una clave que la operación no recibe, una opción fuera de rango, un texto que no está en UTF-8. También si falta el secreto de los webhooks. |
| `ErrorDeFirma` | Un webhook no pasó la verificación. |

**Decida por `codigo`, nunca por el status HTTP ni por el texto del mensaje.** Los rechazos de negocio llegan casi
siempre como HTTP 500, también los que no son fallas, y el mensaje puede cambiar. La acción que corresponde a cada
código está en la guía [Errores y reintentos](https://developers.enrolamiento.cl/docs/errores-y-reintentos/).
Ningún mensaje del SDK copia el valor de un parámetro de texto, la APIKey ni la `urlBase`.

```php
use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\ErrorDeConexion;
use Enrolamiento\ErrorDeNegocio;

$enrolamiento = new ClienteEnrolamiento(['ambiente' => 0]);

try {
    $enrolamiento->certificaciones->v1->iniciar(['rut' => '11111111-1']);
} catch (ErrorDeNegocio $error) {
    if ($error->codigo !== 'CERT_EXPIRADO') {
        throw $error;
    }
    // El certificado está vencido: pida uno vigente a la empresa.
} catch (ErrorDeConexion $error) {
    if (!$error->tiempoAgotado) {
        throw $error;
    }
    // Sin respuesta: el pedido puede haberse ejecutado. Consulte antes de repetirlo.
}
```

## Reintentos

El SDK reintenta solo, con espera exponencial, lo que el contrato de la API dice que se puede repetir sin riesgo.
La decisión es por operación: cada una declara en el contrato si es idempotente y qué códigos se reintentan.

- **Sin respuesta** (`ErrorDeConexion` por una falla de red o por `timeoutMs`) **o HTTP 504 sin
  `X-Codigo-Error`**: se reintenta solo si la operación es idempotente, porque el primer intento pudo ejecutarse.
- **Un error con código**: se reintenta si la operación lo lista entre los automáticos, respetando `Retry-After`.
  Un código que la operación no lista se reintenta solo si `X-Reintentable` es `si` y la operación es idempotente.
- **Un status que la operación lista entre los automáticos**, como el 429, se reintenta también, respetando
  `Retry-After`, aunque la operación no sea idempotente: el 429 de `caf->descargar` (`CAF_REQUEST_IN_PROGRESS`, otra
  solicitud de folios en curso para el mismo RUT y tipo) dice que ese pedido no se ejecutó.
- **El límite de pedidos** (HTTP 409 sin código): no se reintenta por omisión. La API pide esperar 60 segundos y
  el SDK le suma hasta 10 al azar; eso supera `esperaMaximaMs`. Con `'esperaMaximaMs' => 70000` sí se reintenta.

`caf->descargar` timbra folios en el SII: tras una falla de red, un `timeoutMs` vencido o un 504 sin código no se
repite, porque el primer intento pudo timbrar un CAF. Recupérelo con `caf->reobtener` antes de volver a descargar
(ver [Llamadas largas](#llamadas-largas)).

`maxReintentos` (por omisión 2, de 0 a 10) y `timeoutMs` (por omisión 65000, por intento) valen en el cliente y en
cada llamada; `esperaMaximaMs` (por omisión 30000), solo en el cliente. Los tiempos son enteros, en milisegundos.
Mientras espera para reintentar, el SDK duerme el proceso (`usleep`).

```php
use Enrolamiento\ClienteEnrolamiento;

$enrolamiento = new ClienteEnrolamiento([
    'ambiente' => 0,
    'maxReintentos' => 2,      // de 0 a 10; con 0 no reintenta nada
    'esperaMaximaMs' => 30000, // un error que pide esperar más se lanza sin reintentar
    'timeoutMs' => 65000,      // cada intento
]);

// En una llamada: sin reintentos y con otro tiempo de espera.
$certificacion = $enrolamiento->certificaciones->v1->consultar(
    ['rut' => '11111111-1'],
    ['maxReintentos' => 0, 'timeoutMs' => 20000],
);
```

## Llamadas largas

Una operación puede esperar hasta 65 segundos por intento (`timeoutMs`), más los reintentos y sus esperas, y las que
hablan con el SII, como las de `caf`, suelen tardar decenas de segundos. Dentro del request de una página web, algo
puede cortarla antes:

- nginx, con `fastcgi_read_timeout` (60 segundos por omisión): el navegador recibe un 504 aunque PHP siga;
- PHP-FPM, con `request_terminate_timeout`, que mata el proceso;
- IIS, con `activityTimeout` y `requestTimeout` de FastCGI;
- `max_execution_time`: en Windows (IIS) cuenta el tiempo real, también la espera de la red; en Linux, no.

Corra las operaciones de CAF desde una cola (Laravel Queues, Symfony Messenger) o un cron, no dentro del request de
una página. Y si un `caf->descargar()` quedó en duda, **no lo repita**: el SII pudo timbrar el CAF. Queda en duda si
se cortó sin respuesta (`ErrorDeConexion`), si la capa de entrada respondió 504 sin código (`ErrorDeTiempoAgotado`),
si la API respondió 2xx con algo que no es JSON (un `ErrorDeApi` con `status` menor que 300; por ejemplo, la página
HTML del SII) o si llegó un 2xx vacío. Entonces:

1. Anote una revisión pendiente, con la hora y el `FolioInicial` de su último CAF (0 si no tenía ninguno). Guárdela
   por RUT, tipo de documento y `ambiente`: `caf->reobtener` responde por esos tres.
2. En una corrida posterior, pasados más de 5 minutos (el pedido en duda pudo quedar en cola tras el control de
   concurrencia y después en el SII), llame a `caf->reobtener()` sin `folioInicial` y con `descargarCafAntiguos`.
   Devuelve el último CAF timbrado, en base64, sin timbrar otro.
3. Decodifíquelo y compare su `FolioInicial` (el `<D>` de `<RNG>`) con el que anotó. Si es mayor, es el CAF del
   pedido en duda: guárdelo. Si no, el pedido no timbró nada: ahí sí puede volver a descargar.
4. Si la respuesta no se puede leer, o viene vacía cuando usted ya tenía un CAF, no cuadra: no descargue y revise a
   mano. El ejemplo lanza una excepción para que su cron o su cola lo informen.

```php
<?php

// descargar-caf.php: lo corre un cron o un worker de la cola cada pocos minutos, fuera del request web.
require __DIR__ . '/vendor/autoload.php';

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\ErrorDeApi;
use Enrolamiento\ErrorDeConexion;
use Enrolamiento\ErrorDeTiempoAgotado;

// Impleméntelas con su base de datos: hasta entonces lanzan, para que nada corra sin guardar la revisión.
// $clave es [rut, tipoDocumento, ambiente]. revisionPendiente() devuelve null o ['desde' => int, 'ultimoFolio' => int];
// ultimoFolioInicial(), el FolioInicial de su último CAF, o 0 si no tiene.
function sinImplementar(string $f): never { throw new \LogicException("Implemente {$f}() con su base de datos."); }
function revisionPendiente(array $clave): ?array { sinImplementar(__FUNCTION__); }
function marcarRevisionPendiente(array $clave, int $ultimoFolio, int $desde): void { sinImplementar(__FUNCTION__); }
function borrarRevisionPendiente(array $clave): void { sinImplementar(__FUNCTION__); }
function ultimoFolioInicial(array $clave): int { sinImplementar(__FUNCTION__); }
// guardarCaf() debe ser idempotente, con clave única por RUT, tipo, ambiente y FolioInicial: la revisión puede
// recibir otra vez un CAF que ya guardó.
function guardarCaf(array $clave, string $caf): void { sinImplementar(__FUNCTION__); }

/** El FolioInicial de un CAF en base64, como lo devuelve la API: 0 si está vacío, null si no se puede leer. */
function folioInicial(?string $caf): ?int
{
    if ($caf === null || $caf === '') {
        return 0;
    }
    $xml = base64_decode($caf, true);
    if ($xml === false || preg_match('#<RNG>\s*<D>(\d+)</D>#', $xml, $coincidencia) !== 1) {
        return null;
    }

    return (int) $coincidencia[1];
}

function descargarCaf(ClienteEnrolamiento $enrolamiento, array $pedido, int $cantidad): void
{
    $clave = [$pedido['rut'], $pedido['tipoDocumento'], $pedido['ambiente']];
    $revision = revisionPendiente($clave);
    if ($revision !== null) {
        if (time() - $revision['desde'] <= 300) {
            return; // El pedido en duda puede seguir en cola o en el SII: la próxima corrida revisa.
        }
        // Sin descargarCafAntiguos, un último CAF de más de 3 meses daría UNKNOWN_ERROR_CAF.
        $caf = $enrolamiento->caf->reobtener($pedido + ['descargarCafAntiguos' => true]);
        $folio = folioInicial($caf);
        if ($folio === null || ($folio === 0 && $revision['ultimoFolio'] > 0)) {
            // Lance, no salga en silencio: así su cron o su cola lo informan.
            throw new \RuntimeException(
                'Revisión de CAF pendiente sin resolver: revísela a mano antes de volver a descargar.',
            );
        }
        if ($folio > $revision['ultimoFolio']) {
            guardarCaf($clave, (string) $caf); // Es el CAF del pedido en duda. Primero guardarlo, después borrar.
            borrarRevisionPendiente($clave);

            return;
        }
        // No hay uno nuevo: el pedido en duda no timbró nada. Ahora sí se puede volver a descargar.
        borrarRevisionPendiente($clave);
    }

    try {
        $caf = $enrolamiento->caf->descargar($pedido + ['cantidad' => $cantidad]);
    } catch (ErrorDeConexion | ErrorDeTiempoAgotado $error) {
        $caf = null; // Sin respuesta: en duda.
    } catch (ErrorDeApi $error) {
        if (get_class($error) !== ErrorDeApi::class || $error->status >= 300) {
            throw $error; // Un rechazo: decida por $error->codigo.
        }
        $caf = null; // La API respondió 2xx con algo que no es JSON: también en duda.
    }
    // En duda, o un 2xx vacío: no lo repita; la próxima corrida revisa. (Con el RUT 1-9 o un RUT de prueba suyo,
    // descargar responde vacío siempre, así que cada corrida alterna entre anotar la revisión y resolverla.)
    if ($caf === null || $caf === '') {
        marcarRevisionPendiente($clave, ultimoFolioInicial($clave), time());

        return;
    }
    guardarCaf($clave, $caf);
}

descargarCaf(new ClienteEnrolamiento(), [
    'rut' => '11111111-1',
    'tipoDocumento' => 33,
    'ambiente' => 0,
    'Data' => base64_encode((string) file_get_contents('certificado.pfx')),
    'Contrasenna' => (string) getenv('CLAVE_DEL_PFX'),
], 100);
```

Si `caf->reobtener` falla, la excepción sale del script y la revisión sigue pendiente: no repita la descarga. Si
`UNKNOWN_ERROR_CAF` sigue aun con `descargarCafAntiguos`, revise a mano con `caf->listar` o escriba a soporte.

## Webhooks

`Webhooks::verificar($cuerpoCrudo, $cabeceras)` comprueba la firma de una entrega con el secreto de
`ENROLAMIENTO_WEBHOOK_SECRETO` (**Mi cuenta › Webhooks**), o con el de la opción `secreto`, y devuelve su evento como
arreglo; si no pasa, lanza `ErrorDeFirma`. Use el cuerpo crudo, tal como llegó, nunca uno ya decodificado (la firma
cubre sus bytes exactos, también un BOM inicial, que se ignora al leer el JSON); responda
con un 2xx en menos de 10 segundos y deduplique por `$evento['id']`. La API puede sumar eventos: responda con un 2xx
también a un `evento` que no conozca. Los eventos y sus campos están en la guía
[Webhooks](https://developers.enrolamiento.cl/docs/webhooks/).

`$cabeceras` acepta, sin distinguir mayúsculas, el arreglo de `getallheaders()`, `$_SERVER`, el de
`$request->headers->all()` de Laravel y Symfony, o una función que recibe el nombre de una cabecera y devuelve su
valor o `null`.

### PHP sin framework

```php
<?php

// webhook.php
require __DIR__ . '/vendor/autoload.php';

use Enrolamiento\ErrorDeFirma;
use Enrolamiento\Webhooks;

$cuerpo = (string) file_get_contents('php://input');
// Si su servidor no tiene getallheaders(), $_SERVER también sirve.
$cabeceras = function_exists('getallheaders') ? getallheaders() : $_SERVER;

try {
    // Lee el secreto de ENROLAMIENTO_WEBHOOK_SECRETO.
    $evento = Webhooks::verificar($cuerpo, $cabeceras);
} catch (ErrorDeFirma $error) {
    http_response_code(401);
    exit;
}

http_response_code(204);
if (($evento['evento'] ?? null) === 'certificacion.finalizada') {
    // Deduplique por $evento['id'] y procese el aviso; $evento['rut'] es la empresa.
}
```

### Laravel

`$request->getContent()` es el cuerpo crudo. Pase `$request->headers->all()`, que es un arreglo, y no
`$request->headers`, que es un objeto y daría un `TypeError`. Con `php artisan config:cache`, Laravel no carga el
`.env`, así que el SDK no ve `ENROLAMIENTO_WEBHOOK_SECRETO`: páselo desde la configuración (ver
[Laravel y Symfony](#laravel-y-symfony)).

```php
<?php

// routes/web.php
use Enrolamiento\ErrorDeFirma;
use Enrolamiento\Webhooks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/enrolamiento', function (Request $request) {
    try {
        $evento = Webhooks::verificar($request->getContent(), $request->headers->all(), [
            'secreto' => config('services.enrolamiento.webhook_secreto'),
        ]);
    } catch (ErrorDeFirma $error) {
        return response('', 401);
    }

    // Deduplique por $evento['id'] y procese el aviso en una cola, para responder rápido.
    return response()->noContent();
});
```

Una ruta de `routes/web.php` pasa por la protección CSRF: sin excluirla, Laravel responde **419** y el evento nunca
llega al SDK. Las rutas de `routes/api.php` no la tienen. En Laravel 11 o posterior, exclúyala en
`bootstrap/app.php`, sin tocar el resto del archivo:

```php
// bootstrap/app.php (Laravel 11 o posterior). Agregue solo esta línea dentro del
// ->withMiddleware(function (Middleware $middleware) { … }) que ya trae el archivo; deje lo demás como está.
$middleware->validateCsrfTokens(except: ['webhooks/enrolamiento']);
```

En Laravel 10 o anterior, en el middleware `VerifyCsrfToken`:

```php
<?php

// app/Http/Middleware/VerifyCsrfToken.php (Laravel 10 o anterior)
namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    protected $except = [
        'webhooks/enrolamiento',
    ];
}
```

### Symfony

`$request->getContent()` es el cuerpo crudo; pase `$request->headers->all()`, no `$request->headers`. El Dotenv de
Symfony carga el `.env` en `$_SERVER` y `$_ENV`, donde el SDK busca `ENROLAMIENTO_WEBHOOK_SECRETO`.

```php
<?php

// src/Controller/WebhookController.php
namespace App\Controller;

use Enrolamiento\ErrorDeFirma;
use Enrolamiento\Webhooks;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class WebhookController
{
    #[Route('/webhooks/enrolamiento', methods: ['POST'])]
    public function recibir(Request $request): Response
    {
        try {
            $evento = Webhooks::verificar($request->getContent(), $request->headers->all());
        } catch (ErrorDeFirma $error) {
            return new Response('', Response::HTTP_UNAUTHORIZED);
        }

        // Deduplique por $evento['id'] y procese el aviso con Messenger, para responder rápido.
        return new Response('', Response::HTTP_NO_CONTENT);
    }
}
```

Para probar su receptor, `Webhooks::firmar($cuerpo, $secreto)` firma un cuerpo como lo hace la API y devuelve las dos
cabeceras que `verificar` exige (`X-Enrolamiento-Fecha` y `X-Enrolamiento-Firma`).

## Laravel y Symfony

Cree un `ClienteEnrolamiento` por proceso y reutilícelo: mantiene abierta la conexión entre pedidos. El cliente no
se serializa (lanza `ErrorDeConfiguracion`): no lo guarde en una propiedad de un job de la cola; pídalo en
`handle()`.

### Laravel

Con `php artisan config:cache`, Laravel no carga el `.env` y el SDK no ve las variables de entorno. Póngalas en
`config/services.php` y pase la configuración al cliente:

```php
<?php

// config/services.php
return [
    // …sus otros servicios…
    'enrolamiento' => [
        'usuario' => env('ENROLAMIENTO_USUARIO'),
        'apikey' => env('ENROLAMIENTO_APIKEY'),
        // env() devuelve el texto '0', que el SDK rechaza: ambiente es el entero 0 o 1.
        'ambiente' => (int) env('ENROLAMIENTO_AMBIENTE', 0),
        'webhook_secreto' => env('ENROLAMIENTO_WEBHOOK_SECRETO'),
    ],
];
```

Regístrelo como singleton en un service provider, y pídalo por su tipo en un controlador o en el `handle()` de un
job:

```php
<?php

// app/Providers/AppServiceProvider.php
namespace App\Providers;

use Enrolamiento\ClienteEnrolamiento;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ClienteEnrolamiento::class, fn () => new ClienteEnrolamiento([
            'usuario' => config('services.enrolamiento.usuario'),
            'apikey' => config('services.enrolamiento.apikey'),
            'ambiente' => config('services.enrolamiento.ambiente'),
        ]));
    }
}
```

### Symfony

Un servicio en `config/services.yaml`. Las credenciales salen del `.env` o de los secretos de Symfony; `ambiente`,
con el procesador `int:` (sin él, `%env()%` da el texto `'0'`, que el SDK rechaza):

```yaml
# config/services.yaml
services:
    Enrolamiento\ClienteEnrolamiento:
        arguments:
            $opciones:
                usuario: '%env(ENROLAMIENTO_USUARIO)%'
                apikey: '%env(ENROLAMIENTO_APIKEY)%'
                ambiente: '%env(int:ENROLAMIENTO_AMBIENTE)%'
```

Con el autowiring, un controlador o un handler de Messenger lo recibe por su tipo, `ClienteEnrolamiento`.

## Transporte

Por omisión, el SDK usa `ext-curl`, con una conexión que reutiliza mientras viva el cliente, y `timeoutMs` corta cada
intento. Verifica siempre el certificado TLS de la API: no hay opción para apagarlo.

Si prefiere su propio cliente HTTP (para un proxy, un registro de pedidos o un middleware), pase un cliente PSR-18 y
sus fábricas PSR-17, las tres opciones juntas: `clienteHttp`, `fabricaDePedidos` y `fabricaDeFlujos`. **Con PSR-18,
`timeoutMs` no se aplica:** PSR-18 no tiene un tiempo de espera por pedido, así que manda el que configure en su
cliente; déjelo mayor que 65 segundos. Los reintentos del SDK funcionan igual, y `tiempoAgotado` es `true` solo si la
excepción de su cliente dice claramente que venció el tiempo.

Con Guzzle (`composer require guzzlehttp/guzzle`):

```php
use Enrolamiento\ClienteEnrolamiento;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;

$fabrica = new HttpFactory();
$enrolamiento = new ClienteEnrolamiento([
    'ambiente' => 0,
    // Con PSR-18, el tiempo de espera es el de Guzzle, en segundos: timeoutMs no se aplica.
    'clienteHttp' => new Client(['timeout' => 70, 'connect_timeout' => 10]),
    'fabricaDePedidos' => $fabrica,
    'fabricaDeFlujos' => $fabrica,
]);
```

Con Symfony HttpClient (`composer require symfony/http-client nyholm/psr7`), `Psr18Client` es el cliente y también
las dos fábricas:

```php
use Enrolamiento\ClienteEnrolamiento;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

// Con PSR-18, el tiempo de espera es el de Symfony, en segundos: timeoutMs no se aplica. `timeout` es la espera
// sin datos (por omisión, default_socket_timeout: 60 s en la mayoría de los servidores) y `max_duration`, el total.
$http = new Psr18Client(HttpClient::create(['timeout' => 70, 'max_duration' => 70]));
$enrolamiento = new ClienteEnrolamiento([
    'ambiente' => 0,
    'clienteHttp' => $http,
    'fabricaDePedidos' => $http,
    'fabricaDeFlujos' => $http,
]);
```

## Probar su integración

Para probar su propio código sin red, inyecte un cliente PSR-18 falso por las mismas opciones, `clienteHttp`,
`fabricaDePedidos` y `fabricaDeFlujos`. Por ejemplo, con `php-http/mock-client` y `nyholm/psr7`
(`composer require --dev php-http/mock-client nyholm/psr7`):

```php
<?php

use Enrolamiento\ClienteEnrolamiento;
use Enrolamiento\ErrorDeNegocio;
use Http\Mock\Client;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;

final class IniciarCertificacionTest extends TestCase
{
    public function testUnCertificadoVencidoLlegaComoErrorDeNegocio(): void
    {
        $psr17 = new Psr17Factory();
        $http = new Client($psr17);
        // Lo que respondería la API: un rechazo de negocio, con su código.
        $http->addResponse(
            $psr17->createResponse(500)
                ->withHeader('X-Codigo-Error', 'CERT_EXPIRADO')
                ->withBody($psr17->createStream('CERT_EXPIRADO:El certificado está vencido.')),
        );
        $enrolamiento = new ClienteEnrolamiento([
            'usuario' => '11111111-1',
            'apikey' => 'de-prueba',
            'ambiente' => 0,
            'maxReintentos' => 0,
            'clienteHttp' => $http,
            'fabricaDePedidos' => $psr17,
            'fabricaDeFlujos' => $psr17,
        ]);

        try {
            $enrolamiento->certificaciones->v1->iniciar(['rut' => '11111111-1']);
            self::fail('Se esperaba ErrorDeNegocio.');
        } catch (ErrorDeNegocio $error) {
            self::assertSame('CERT_EXPIRADO', $error->codigo);
        }
        $ultimo = $http->getLastRequest(); // RequestInterface, o false si no hubo pedidos.
        self::assertNotFalse($ultimo);
        self::assertSame('/v1/certificaciones/11111111-1/iniciar', $ultimo->getUri()->getPath());
    }
}
```

`php-http/mock-client` trae `php-http/discovery`, que es un plugin de Composer. Este ejemplo no lo necesita, porque
le pasa la fábrica de respuestas: si Composer pregunta si confía en él, puede responder que no.

Use el **sandbox** (`ClienteEnrolamiento::URL_DEL_SANDBOX`, con el usuario `11111111-1` y cualquier APIKey; ver
[Probar sin cuenta](#probar-sin-cuenta)) para recorrer las operaciones de punta a punta, por la red, al desarrollar o
en una prueba de integración: responde los ejemplos del contrato, sin estado, y no toca el SII ni simula sus
errores. Para probar cómo reacciona su código ante un error, use el cliente falso.

## Compatibilidad

- **PHP 8.1 o posterior**, con `ext-curl` y `ext-json`. Las únicas dependencias son las interfaces PSR
  (`psr/http-client`, `psr/http-factory` y `psr/http-message`). La integración continua prueba PHP 8.1 a 8.5 en
  Linux, y 8.1 y 8.5 en Windows.
- **PHP 8.1** está sin soporte desde el 31 de diciembre de 2025 y no aplica el atributo `#[\SensitiveParameter]`. Con
  `zend.exception_ignore_args=Off` (el valor de `php.ini-development`), la traza de un error lanzado *dentro* del
  constructor del cliente, o de una operación que recibe el certificado y su contraseña (`Data`, `Contrasenna`),
  muestra esos argumentos. El `php.ini-production` trae `On`, así que en producción no pasa; en desarrollo, use
  datos de prueba o PHP 8.2 o posterior, que los oculta siempre. En ninguna versión la APIKey aparece en las trazas
  de los errores de la API, ni en `var_dump` o `print_r` del cliente.
- **Windows (IIS):** si PHP no tiene un paquete de certificados de CA, curl no puede verificar el certificado TLS de
  la API y el SDK lanza `ErrorDeConexion` sin enviar el pedido. Descargue `cacert.pem` de
  https://curl.se/docs/caextract.html y configure las dos directivas en `php.ini`, con la ruta donde lo guardó:

```ini
curl.cainfo = "C:\php\extras\ssl\cacert.pem"
openssl.cafile = "C:\php\extras\ssl\cacert.pem"
```

## Versión del contrato

El SDK se genera del contrato OpenAPI publicado en https://developers.enrolamiento.cl/openapi.json. Esta versión se
generó de la **1.21.1** del contrato, la misma que expone `ClienteEnrolamiento::VERSION_DEL_CONTRATO`:

```php
use Enrolamiento\ClienteEnrolamiento;

echo 'enrolamiento-php ', ClienteEnrolamiento::VERSION, ', contrato ', ClienteEnrolamiento::VERSION_DEL_CONTRATO, "\n";
```

Cada pedido lleva `User-Agent: enrolamiento-php/<VERSION>`. Un `User-Agent` suyo en `cabeceras` no lo reemplaza:
va detrás, separado por un espacio (`enrolamiento-php/<VERSION> mi-erp/2.3`). La documentación de la API, con la referencia de cada
operación y las guías, está en https://developers.enrolamiento.cl.

## Soporte

- **Dudas de integración:** en las [Discussions](https://github.com/orgs/enrolamiento/discussions) de la organización.
- **Un error del SDK:** abra un [issue](https://github.com/enrolamiento/enrolamiento-php/issues) con la versión del
  SDK (`ClienteEnrolamiento::VERSION`), la de PHP, la operación y el código de error.
- **Algo de su cuenta** (credenciales, cobros, una certificación o una empresa en particular): soporte@enrolamiento.cl.
- **Una vulnerabilidad:** repórtela en privado, como dice la
  [política de seguridad](https://github.com/enrolamiento/.github/blob/main/SECURITY.md).

Los issues y las discusiones son públicos: no pegue su APIKey, certificados ni RUT de clientes.

Para trabajar en el SDK, vea
[CONTRIBUTING.md](https://github.com/enrolamiento/enrolamiento-php/blob/main/CONTRIBUTING.md).

## Licencia

MIT.
