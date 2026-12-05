# Desarrollo

> **En construcción.** Este archivo describe el repositorio como quedará en la 0.1.0. Hoy existen el contrato, el
> catálogo, `tools/pull-contract.php`, el generador de las operaciones (`tools/generate.php`, `composer generate`,
> `composer generate:check` y `src/Generated/`, con los enums, los grupos y un método por operación), los transportes curl y PSR-18, los
> reintentos, las pruebas de conformidad de `webhooks.json`, `ambiente.json`, `parametros.json`, `errores.json` y
> `reintentos.json`, y la configuración de PHPUnit y PHPStan. Todavía no existen: la integración continua
> (`.github/workflows/`) ni la etiqueta `catalog-v1` de `sdk-conformance`. Lo mismo vale para varios archivos de la tabla de «Las doce decisiones». Este
> archivo se reescribe antes de publicar.

Cómo trabajar en este repositorio. Requiere PHP 8.1 o posterior con `ext-curl` y `ext-json`, y Composer 2. Node 22
solo hace falta para regenerar el catálogo cuando cambia el contrato (ver «El código generado»).

```sh
composer install            # dependencias de desarrollo (no se commitea composer.lock: es una librería)
composer test               # las pruebas (PHPUnit), suites unit y conformance
composer stan               # análisis estático (PHPStan, nivel 8, con bleeding edge) de src/ y tests/stan/uso.php
composer validate --strict  # composer.json
```

`phpunit.xml.dist` tiene dos suites: `unit` (todo `tests/` menos `tests/Conformance/`) y `conformance` (los vectores
de `sdk-conformance`). Para correr una sola: `composer test -- --testsuite unit`. Una advertencia o una prueba
riesgosa hacen fallar la corrida (`failOnWarning`, `failOnRisky`).

La integración continua corre las pruebas en PHP 8.1, 8.2, 8.3, 8.4 y 8.5, en Linux y en Windows; localmente basta
la versión que tenga.

## Los vectores de conformidad

Las pruebas de conformidad (`tests/Conformance/`) leen los vectores de
[enrolamiento/sdk-conformance](https://github.com/enrolamiento/sdk-conformance) desde la carpeta `vectors` que
indique la variable `ENROLAMIENTO_VECTORES`; la integración continua los toma fijados a la etiqueta `vectors-v1`.

```sh
git clone https://github.com/enrolamiento/sdk-conformance ../sdk-conformance
git -C ../sdk-conformance checkout vectors-v1
ENROLAMIENTO_VECTORES=$PWD/../sdk-conformance/vectors composer test
```

Sin la variable, las pruebas de conformidad fallan con un mensaje que dice cómo definirla: no se saltan. Cómo se lee
cada archivo de vectores está en el
[README de sdk-conformance](https://github.com/enrolamiento/sdk-conformance#cómo-se-leen-los-vectores).

## El código generado

`contract/openapi.json`, `contract/catalog.json` y `src/Generated/**` no se editan a mano. Cuando el contrato cambia:

```sh
composer contract:pull                                             # 1. baja el contrato publicado
ENROLAMIENTO_CONFORMANCE=$PWD/../sdk-conformance composer catalog  # 2. contrato → catálogo
composer generate                                                  # 3. catálogo → src/Generated
```

1. `composer contract:pull` (`tools/pull-contract.php`) baja `https://developers.enrolamiento.cl/openapi.json` y lo
   escribe en `contract/openapi.json` con las claves ordenadas y dos espacios de sangría, byte a byte igual que
   `scripts/pull-contract.mjs` del SDK de Node. Con `--from <archivo>` lo lee de un archivo; con `--out <archivo>`
   lo escribe en otro lado (`composer contract:pull -- --out /tmp/openapi.json`).
2. `composer catalog` corre `scripts/catalog.mjs` de `sdk-conformance` (la carpeta de la variable
   `ENROLAMIENTO_CONFORMANCE`, en la etiqueta `catalog-v1`) sobre el contrato y escribe `contract/catalog.json`: lo
   que el generador necesita saber de cada operación, de los enums y de los esquemas, en un JSON que no depende del
   lenguaje. El formato está en la sección
   [«El catálogo»](https://github.com/enrolamiento/sdk-conformance#el-catálogo) de su README. Es el único paso que
   necesita Node.
3. `composer generate` (`tools/generate.php`) escribe `src/Generated/` desde el catálogo, sin leer el contrato.
   `composer generate:check` no escribe nada y sale con 1 si regenerar produce un diff.
   `--salida=<carpeta>` y `--catalogo=<ruta>` cambian dónde escribe y qué catálogo lee: las pruebas generan en una
   carpeta temporal y nunca tocan `src/Generated/`.

Revise el diff de los tres y publique una versión con su entrada en `CHANGELOG.md`. La integración continua
regenera el catálogo y el código y falla si hay diferencias con lo commiteado.

## Las doce decisiones

Este SDK cumple las doce decisiones de la
[guía de diseño](https://github.com/enrolamiento/sdk-conformance/blob/main/GUIDELINES.md) de los SDK de
Enrolamiento. Mientras el SDK está en construcción, la tabla nombra los archivos que cumplirán cada decisión (ver el
aviso del comienzo).

| # | Decisión | Dónde se cumple |
|---|---|---|
| 1 | **Nombres** | `src/Generated/Grupos/` (un grupo por `x-sdk-group`, un método por `x-sdk-name`) y `src/Generated/Enums/`, escritos por `tools/generate.php`; parámetros en un arreglo con los nombres del contrato, cabeceras sin `X-` en camelCase (`consultarSii`). Pruebas en `tests/SuperficieTest.php`. Las opciones por llamada son `timeoutMs`, `maxReintentos` y `cabeceras`: **PHP no tiene una cancelación del lenguaje** (el `signal` de Node, el `CancellationToken` de .NET), así que no hay opción de cancelación. |
| 2 | **`ambiente`** | `src/Interno/Validacion.php` (solo el entero 0 o 1: `'0'`, `0.0`, `false` y `true` son `ErrorDeConfiguracion`) y `src/Interno/Pedido.php` (dónde va, según el catálogo); vectores de `ambiente.json` en `tests/Conformance/ParametrosVectoresTest.php`. |
| 3 | **Claves desconocidas** | `src/Interno/Validacion.php` (rechazo y sugerencia); vectores de `parametros.json` en `tests/Conformance/ParametrosVectoresTest.php` y pruebas en `tests/PedidoTest.php`. |
| 4 | **Reintentos solo según el contrato** | `src/Interno/Reintentos.php` (las reglas en orden, los límites, la espera y `Retry-After`) y `src/ClienteEnrolamiento.php` (el ciclo de intentos); pruebas en `tests/ReintentosTest.php` y vectores en `tests/Conformance/ReintentosVectoresTest.php`. |
| 5 | **Errores** | `src/EnrolamientoError.php` y sus subclases en `src/` (la jerarquía), `src/Interno/ClasificadorDeErrores.php` (la clasificación de una respuesta); pruebas en `tests/ErroresTest.php` y vectores en `tests/Conformance/ErroresVectoresTest.php`. |
| 6 | **Mensajes** | `src/Interno/Validacion.php` y los errores de `src/`: en español, con «usted», sin el valor de un parámetro de texto, la `apikey` ni la `urlBase`; pruebas en `tests/SinSecretosTest.php` y en los vectores. |
| 7 | **Webhooks** | `src/Webhooks.php` (`Webhooks::verificar()`, `Webhooks::firmar()`); pruebas en `tests/WebhooksTest.php` y vectores en `tests/Conformance/WebhooksVectoresTest.php`. |
| 8 | **Credenciales del entorno** | `src/Interno/Entorno.php` (`$_SERVER`, `$_ENV`, `getenv()`, leído en cada pedido); pruebas en `tests/EntornoTest.php` y `tests/PedidoTest.php`. |
| 9 | **Sandbox** | `src/ClienteEnrolamiento.php` (`URL_DEL_SANDBOX`); pruebas en `tests/ConstantesTest.php` y, contra el sandbox de verdad, `tests/Humo/HumoTest.php`. |
| 10 | **Publicación** | `.github/workflows/release.yml` y `RELEASING.md`: Packagist con aprobación del environment protegido y un borrador de GitHub Release con la sección del `CHANGELOG.md`. |
| 11 | **Versión del contrato** | `src/ClienteEnrolamiento.php` (`VERSION`, y `User-Agent: enrolamiento-php/<VERSION>`), `src/Generated/Contrato.php` (`VERSION_DEL_CONTRATO`, generado) y `tools/generate.php` (`--check`); pruebas en `tests/ConstantesTest.php` y `tests/GeneradorTest.php`. La integración continua falla si regenerar el catálogo o el código da diff. |
| 12 | **Conformidad** | `tests/Conformance/` (`Vectores.php` carga los archivos de `ENROLAMIENTO_VECTORES`): `webhooks.json`, `ambiente.json`, `parametros.json`, `errores.json` y `reintentos.json`, fijados a `vectors-v1` en la integración continua. |
