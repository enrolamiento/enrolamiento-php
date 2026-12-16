# Registro de cambios

Todos los cambios relevantes de este paquete se anotan aquí. El formato sigue
[Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y las versiones siguen
[Versionado Semántico](https://semver.org/lang/es/).

## Sin publicar

## 0.6.0 - 2026-12-16

Generada de la versión **1.23.0** del contrato OpenAPI de la API de Enrolamiento (la 0.5.1, de la 1.21.1). Incluye
también el texto de la 1.21.2. Los mismos métodos, tipos y parámetros que la 0.5.1.

### Agregado

- El código `AUT_TIPO_DOCUMENTO_DENEGADO` de `caf->descargar()` (contrato 1.23.0): el SII no tiene habilitado ese
  tipo de documento para la empresa. Llega como `ErrorDeNegocio`, con `reintentable` en `'no'`: no lo repita, la
  empresa tiene que revisarlo en el SII. Hasta la API anterior, ese caso llegaba como `UKN`.

### Cambiado

- `caf->anulacionMasivaAnular()` (contrato 1.23.0): cuando falla la conexión con el SII, llega el código de esa
  falla (`CNX_HTTP_ERROR_CLOSED`, `CNX_HTTP_ERROR_TIMEOUT`, `CNX_HTTP_ERROR_SSLTLS`, `CNX_HTTP_ERROR_REMOTE` o
  `CNX_HTTP_ERROR_500`), con `reintentable` en `'si'`, en vez de `UKN`. El SDK **no lo reintenta solo**, porque la
  anulación es irreversible y pudo haberse hecho antes del corte: vuelva a listar los folios con
  `caf->anulacionMasivaListar()` antes de repetirla.
- El contrato dice ahora el origen de cada código de error (plataforma, SII, cliente o indeterminado), en la guía de
  errores de la documentación (contrato 1.22.0). No viaja en la respuesta ni cambia el SDK.

## 0.5.1 - 2026-12-13

Generada de la versión **1.21.1** del contrato OpenAPI de la API de Enrolamiento (la 0.5.0, de la 1.21.0). Sin cambios
en la API del SDK: ningún método, parámetro, campo ni código de error cambia.

### Cambiado

- El parámetro `rut` de `portabilidad->estado()` (operación `portabilidad_v1_estado`) trae ahora un ejemplo en el
  contrato (`11111111-1`), y los ejemplos de código de esa operación lo pasan. El contrato lo sigue declarando
  opcional, pero la API lo exige: sin él, o con un RUT inválido, llega `ErrorDeNegocio` con el código
  `ERROR_GENERAL`. Páselo siempre: `portabilidad->estado(['rut' => '11111111-1'])`.

## 0.5.0 - 2026-12-13

Generada de la versión **1.21.0** del contrato OpenAPI de la API de Enrolamiento (la 0.4.0, de la 1.20.0).

### Agregado

- `portabilidad->estado(['rut' => '11111111-1'])` (operación `portabilidad_v1_estado`, contrato 1.21.0): en qué va la
  portabilidad de una empresa, lo mismo que el widget le muestra. Devuelve un arreglo con `rut`, `paso` (de 1 a 8),
  `pantalla`, las cinco `etapas` de la certificación (`clave` y `estado`), `accion` (lo que el proceso espera para
  seguir, o `null`), `avance` (la copia de los documentos desde el SII, solo cuando `pantalla` es `respaldando`),
  `finalizada`, `resolucion`, `resumen`, `siguiente_consulta_en` (en cuántos segundos conviene volver a consultar;
  `0`, no hace falta hasta que algo cambie) y `actualizado`. Un RUT que su cuenta no tiene en portabilidad no es un
  error: responde la pantalla `certificado`, el comienzo. Es una lectura idempotente: el SDK la reintenta según el
  contrato (el `409` del límite de pedidos y `FUNCION_NO_VERIFICABLE`). El contrato declara `rut` opcional, pero la
  API lo exige: sin él, o con un RUT inválido, llega `ErrorDeNegocio` con el código `ERROR_GENERAL`. La API puede
  sumar claves nuevas a la respuesta en una versión menor: ignore las que no conozca.

## 0.4.0 - 2026-12-11

Generada de la versión **1.20.0** del contrato OpenAPI de la API de Enrolamiento (la 0.3.0, de la 1.19.0).

### Agregado

- El código `SII_TIMBRAJE_NO_DISPONIBLE` de `caf->descargar()` (contrato 1.20.0): el SII no pudo completar la
  solicitud de timbraje, con su página «No ha sido posible completar su solicitud. Inténtelo más tarde» o con la
  página de la solicitud incompleta. Llega como `ErrorDeNegocio` con su `codigo` y `reintentable` en `'si'`. El SDK no
  lo reintenta solo, porque `caf->descargar()` nunca se repite sin que usted lo decida: espere los segundos de
  `Retry-After` (en `cabeceras`) y repita, con espera creciente. El mensaje trae el código que el SII pide informar a
  su Mesa de Ayuda, si la página lo trae. Hasta la API anterior, ese caso llegaba como `UKN`.
- El código `AUT_FOLIOS_SUFICIENTES` de `caf->descargar()` (contrato 1.20.0): el SII no autoriza timbrar más folios
  de ese tipo porque la empresa tiene folios suficientes sin usar. Llega como `ErrorDeNegocio`, con `reintentable` en
  `'no'`: no lo repita. Hasta la API anterior, ese caso llegaba como `AUT_DOCTYPE_NOT_AUTHORIZED`.

## 0.3.0 - 2026-12-10

Las conductas que fijan las pautas comunes de los SDK oficiales con los vectores `vectors-v4`
([GUIDELINES.md](https://github.com/enrolamiento/sdk-conformance/blob/vectors-v4/GUIDELINES.md)), iguales en todos los
SDK.

### Cambiado

- **El `User-Agent` de `cabeceras` ya no reemplaza el del SDK**: va detrás, separado por un espacio
  (`enrolamiento-php/<VERSION> mi-erp/2.3`), sin el espacio ni los tabuladores de los extremos; vacío, no agrega nada.
  El de la llamada gana al del cliente. Hasta la 0.2.0 lo reemplazaba. Sección 11 de las pautas.
- **`null` en un parámetro de cabecera es un parámetro ausente** (`'consultarSii' => null`): no se envía. Hasta la
  0.2.0 lanzaba `ErrorDeConfiguracion`. Sección 3 de las pautas, «Ausente y nulo».
- **`'ambiente' => null` en la llamada es un `ambiente` ausente**: toma el del cliente o, si no hay, lanza el
  `ErrorDeConfiguracion` de siempre por falta de `ambiente`. Hasta la 0.2.0 lanzaba por un valor inválido. Nunca sale
  un pedido sin `ambiente`. En el cliente, `null` ya era como no darlo. Sección 3 de las pautas.
- **La query se codifica como `URLSearchParams` de Node**: `*` va sin codificar; hasta la 0.2.0 iba como `%2A`. Lo
  demás no cambia (el espacio es `+`; `~`, `'`, `(`, `)` y `!` van codificados). Sección 3 de las pautas.
- **La ruta se codifica como `encodeURIComponent`**: `!`, `'`, `(`, `)` y `*` van sin codificar; hasta la 0.2.0 iban
  como `%21`, `%27`, `%28`, `%29` y `%2A`. Sección 3 de las pautas.
- **Un valor de `cabeceras` o de un parámetro de cabecera con un carácter sobre U+00FF** (`€`, un emoji) es
  `ErrorDeConfiguracion`, sin enviar el pedido y sin copiar el valor en el mensaje. Hasta la 0.2.0 se enviaba con los
  bytes de UTF-8. Un texto con caracteres hasta U+00FF (`ñ`, `ÿ`) o en ISO-8859-1 se sigue enviando (abajo). Sección 11
  de las pautas.
- **Un carácter entre U+0080 y U+00FF en un valor de cabecera sale como un byte en Latin-1** (`ñ` es el byte F1),
  como en Node y en el `http.client` de Python, con curl y con un cliente PSR-18: en `cabeceras` (también el
  `User-Agent`) y en un parámetro de cabecera (`consultarSii`). Hasta la 0.2.0 salía con los bytes de UTF-8 (`ñ` era
  C3 B1). Un valor que no es UTF-8 válido ya está en Latin-1 y sale igual. Sección 11 de las pautas.
- **`Webhooks::verificar` acepta un cuerpo que empieza con un BOM** (U+FEFF) si la firma cubre esos bytes: se quita
  un solo BOM para leer el JSON. Hasta la 0.2.0 era `ErrorDeFirma` («no es JSON»). La firma sigue siendo sobre los
  bytes crudos: un cuerpo con BOM firmado sin él, o al revés, no pasa; dos BOM, o uno después de un blanco, no son
  JSON. Sección 7 de las pautas.

### Repositorio

- El ejecutor de conformidad lee el formato 2 de `parametros.json` (las `cabeceras` de las opciones,
  `queryCodificada` y `userAgentDelIntegrador`) y el formato 3 de `reintentos.json` (`sinDatos`), compara la query sin
  decodificar y el `User-Agent`, y exige que el pedido no lleve otras cabeceras `X-` que las esperadas. La integración
  continua lo corre contra la etiqueta `vectors-v4` de sdk-conformance.

## 0.2.0 - 2026-12-09

Lee como U+FFFD un escape de surrogate sin pareja en el JSON de una respuesta, como los demás SDK de Enrolamiento.

### Cambiado

- Un escape `\uD800`–`\uDFFF` sin pareja (`"\ud800"`) en un texto o una clave del JSON de una respuesta 2xx se lee
  como U+FFFD (�), y el método devuelve los datos. Antes era un `ErrorDeApi` con el mensaje de un 2xx que no es JSON.
  Un par alto y bajo (`"\uD83D\uDE00"`) sigue siendo su carácter, y `"\\ud800"` (la barra escapada) sigue siendo el
  texto `\ud800`. Si dos claves quedan iguales, gana la última, como con una clave repetida.
- Lo mismo en el `Message` de un error del framework: un cuerpo JSON con un surrogate sin pareja, en el `Message` o en
  otro campo, es ahora un `ErrorDeFramework` cuyo `mensaje` trae un U+FFFD, y no un `ErrorDeNegocio` con el cuerpo
  entero como mensaje.

## 0.1.2 - 2026-12-09

Lee igual que el SDK de Node una respuesta con bytes que no son UTF-8.

### Corregido

- El `mensaje`, el `codigo` y el `subcodigo` de un `ErrorDeApi` ya no traen bytes que no son UTF-8: el cuerpo de un
  error y la cabecera `X-Codigo-Error` se leen como UTF-8, con un U+FFFD por cada secuencia inválida, en un texto sin
  código, después de `CODIGO:` o de `SUBCODIGO:`, en un 401 y en un 409. Antes quedaban los bytes crudos, y un
  `json_encode` del mensaje o un registro en UTF-8 podían fallar con ellos. `cuerpo` sigue guardando los bytes tal
  como llegaron.

### Cambiado

- Una secuencia de bytes que no es UTF-8 válido en un 2xx se lee como un solo U+FFFD por subparte maximal (Unicode,
  capítulo 3), como `TextDecoder` de Node, y no como un U+FFFD por byte: `"\xE2\x82"` (un € cortado) es ahora un
  U+FFFD, no dos. Lo mismo en el `Message` del framework.

## 0.1.1 - 2026-12-08

Pasa los vectores de conformidad `vectors-v2` y usa el catálogo de `catalog-v1.1`: las reglas de errores son las de
la guía común de los SDK, las mismas del SDK de Node 0.7.0.

### Cambiado

- El mensaje de un error cuyo texto viene en HTML y que escribió la API (con código, o en el `Message` del framework)
  es ahora «El mensaje del error viene en HTML y no se muestra aquí; la respuesta completa está en el error.», el
  mismo texto en todos los SDK.
- El mensaje de un 2xx cuyo cuerpo no es JSON es ahora el texto común de todos los SDK, que explica que la operación
  pudo realizarse y que el SDK no la reintenta. Sigue siendo un `ErrorDeApi` de la clase base, con el cuerpo
  completo en `cuerpo`.
- Un 2xx con solo blancos de JSON, con solo un BOM o con un BOM y blancos es «sin datos»: el método devuelve `null`
  en vez de lanzar `ErrorDeApi`. Un BOM al comienzo de un JSON se ignora, y un byte que no es UTF-8 en un 2xx se lee
  como U+FFFD en vez de lanzar.
- Los constructores de `ErrorDeApi`, `ErrorDeConexion` y `ErrorDeLimite` quedan marcados `@internal`: los crea el
  SDK, y su firma puede cambiar.

### Corregido

- `dump()` y `dd()` de Symfony VarDumper (y de Laravel) mostraban la `apikey`, el `usuario`, una `urlBase` propia y
  los valores de `cabeceras`: leían las variables de la closure donde el cliente los guardaba. Ahora no los
  encuentran. Si usó `dump()` o `dd()` con un cliente en un registro o una página que otros pueden ver, cambie la
  APIKey en **Mi cuenta › API**.
- Una `urlBase` propia ya no aparece en la traza de un `ErrorDeConfiguracion` de parámetros con
  `zend.exception_ignore_args=0` (PHP 8.2 o posterior).
- `var_export($cliente)` y `(array) $cliente` ya no muestran una `urlBase` propia ni los valores de `cabeceras`: una
  cabecera de proxy puede llevar un token. Los nombres de las cabeceras sí se ven.
- `Webhooks::verificar()` revisa las claves de las opciones antes de buscar el secreto: con la errata `secret`, el
  error nombra la clave en vez de decir que falta el secreto. Su `@param` nombra las claves de `$opciones` y sigue
  aceptando un `array<string,mixed>`.
- La documentación de `ErrorDeConexion` ya no habla de cancelar un pedido: PHP no tiene cancelación.
- README: la causa de un `ErrorDeApi` en un 2xx dice lo mismo en todas partes; los ejemplos de webhooks responden
  401 a una firma inválida, como los de Node y .NET; el ejemplo de CAF nombra también los RUT de prueba del cliente
  y pide que `guardarCaf()` sea idempotente.

## 0.1.0 - 2026-12-05

Primera versión, 0.1.0, generada del contrato 1.19.0.

### Agregado

- `ClienteEnrolamiento`, con un arreglo de opciones: `usuario`, `apikey`, `ambiente`, `urlBase`, `timeoutMs` (65000
  por intento), `maxReintentos` (2, de 0 a 10), `esperaMaximaMs` (30000), `cabeceras`, y `clienteHttp`,
  `fabricaDePedidos` y `fabricaDeFlujos`. Sin `usuario` o sin `apikey`, lee la que falte de `ENROLAMIENTO_USUARIO` o
  `ENROLAMIENTO_APIKEY` en cada pedido, de `$_SERVER`, `$_ENV` o `getenv()`, en ese orden (así ve el `.env` de
  Symfony). Una opción que no existe lanza `ErrorDeConfiguracion`. `urlBase` acepta solo `https`, o `http` hacia
  `localhost`, `127.0.0.1` o `[::1]`, sin credenciales, query ni fragmento.
- Un método por operación del contrato 1.19.0 (34), en grupos del cliente (`$cliente->caf->descargar()`,
  `$cliente->certificaciones->v1->consultar()`). Cada uno recibe un arreglo con los nombres de campo de la API (las
  cabeceras sin `X-` y en camelCase: `consultarSii`) y un segundo arreglo opcional con `timeoutMs`, `maxReintentos` y
  `cabeceras` para esa llamada. Devuelve el JSON de la respuesta como arreglo, o el texto, el entero o el booleano que
  responda la operación, y `null` si la respuesta 2xx llegó vacía. El PHPDoc de cada método trae la forma de sus
  parámetros y de su respuesta (`array{…}`) para PHPStan y PhpStorm. Los enums del contrato son clases de constantes
  enteras en `Enrolamiento\Generated\Enums` (`Ambiente::HOMOLOGACION`, `EstadoCertificacion::COMPLETADA`).
- Una clave que la operación no recibe (una errata como `ambiete`) lanza `ErrorDeConfiguracion` con una sugerencia
  («¿quiso decir `ambiente`?»), sin enviar el pedido. También lo lanzan, sin enviar nada, un parámetro de ruta que
  falta o viene vacío, un parámetro de ruta o de query que no es texto, número finito ni booleano, y un cuerpo que no
  se puede convertir a JSON (un texto en ISO-8859-1, por ejemplo).
- `ambiente` obligatorio en las 15 operaciones que lo reciben, del cliente o de la llamada: sin él, o con un valor que
  no sea el entero 0 (homologación) o 1 (producción), lanza `ErrorDeConfiguracion` sin enviar el pedido. `'0'` (de
  `getenv`), `0.0`, `false` y `true` también lo lanzan.
- Errores tipados: `EnrolamientoError` (extiende `\RuntimeException`) y sus familias `ErrorDeApi` (`ErrorDeNegocio`,
  `ErrorDeAutenticacion`, `ErrorDeLimite`, `ErrorDeTiempoAgotado`, `ErrorDeFramework`), `ErrorDeConexion`,
  `ErrorDeConfiguracion` y `ErrorDeFirma`. Un 2xx con un contenido que no es JSON (una página HTML) es `ErrorDeApi`
  con su `status` y el contenido en `cuerpo`, nunca una `JsonException` ni un `null`; el HTML de un WAF o de un proxy
  nunca queda como `mensaje`.
- Reintentos según el contrato (`x-idempotente` y `x-reintentable` de cada operación), con espera exponencial o la de
  `Retry-After`: sin respuesta, o con un 504 de la capa de entrada, solo se repite una operación idempotente, así que
  `caf->descargar()` no se repite tras quedarse sin respuesta.
- Transporte con `ext-curl`, sin Guzzle ni otro cliente HTTP, creado en el primer pedido; o un cliente PSR-18 propio
  con sus fábricas PSR-17 (`clienteHttp`, `fabricaDePedidos` y `fabricaDeFlujos`, las tres juntas). Lo que lance el
  transporte es `ErrorDeConexion` con un mensaje fijo, sin la URL. Sin un paquete de certificados de CA (errores 60 y
  77 de curl, frecuentes en PHP para Windows), el mensaje dice que configure `curl.cainfo` y `openssl.cafile`.
- Las credenciales no quedan a la vista: `var_dump`, `print_r`, `var_export` y `json_encode` del cliente no muestran
  el usuario ni la APIKey, y `var_dump` y `print_r` tampoco los valores de `cabeceras` ni una `urlBase` propia. El
  cliente no se serializa (`serialize` lanza `ErrorDeConfiguracion`), y los parámetros que reciben credenciales llevan
  `#[\SensitiveParameter]`. Ningún mensaje de error muestra el valor de un parámetro de texto, la APIKey ni la
  `urlBase`.
- `Webhooks::verificar()`, con las cabeceras de `getallheaders()`, de Laravel o Symfony, de `getHeaders()` de PSR-7,
  de `$_SERVER` o de una función, el secreto de `ENROLAMIENTO_WEBHOOK_SECRETO` o de la opción `secreto`, y una
  tolerancia de 5 minutos para la fecha (`toleranciaMs`). `Webhooks::firmar()` firma un cuerpo como la API, para las
  pruebas del integrador.
- `ClienteEnrolamiento::VERSION`, la versión del SDK, que va en el `User-Agent` (`enrolamiento-php/0.1.0`);
  `ClienteEnrolamiento::VERSION_DEL_CONTRATO`, la del contrato del que se generó, y
  `ClienteEnrolamiento::URL_DEL_SANDBOX` (`https://sandbox.enrolamiento.cl`), para probar el SDK sin cuenta.
- PHP 8.1 o posterior con `ext-curl` y `ext-json`. Las únicas dependencias son las interfaces `psr/http-client`,
  `psr/http-factory` y `psr/http-message` (1.1 o 2.0). El paquete trae solo `src/`, `README.md`, `LICENSE`,
  `CHANGELOG.md` y `composer.json`.
