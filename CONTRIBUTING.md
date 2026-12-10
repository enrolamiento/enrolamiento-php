# Desarrollo

Cómo trabajar en este repositorio. Requiere PHP 8.1 o posterior con `ext-curl` y `ext-json`, y Composer 2. Node 22
solo hace falta para regenerar el catálogo cuando cambia el contrato (ver «El código generado») y para correr Prism
en el humo.

```sh
composer install            # dependencias de desarrollo (no se commitea composer.lock: es una librería)
composer test               # las pruebas (PHPUnit), suites unit y conformance
composer stan               # análisis estático (PHPStan, nivel 8, con bleeding edge) de src/ y tests/stan/uso.php
composer lint:readme        # los bloques de PHP del README pasan php -l
composer validate --strict  # composer.json
```

`phpunit.xml.dist` tiene tres suites: `unit` (todo `tests/` menos `tests/Conformance/`, `tests/Humo/` y
`tests/package/`), `conformance` (los vectores de `sdk-conformance`) y `humo` (contra un servidor de verdad, abajo).
Sin `--testsuite`, PHPUnit corre `unit` y `conformance` (`defaultTestSuite`). Para correr una sola:
`composer test -- --testsuite unit`. Una advertencia o una prueba riesgosa hacen fallar la corrida (`failOnWarning`,
`failOnRisky`). Las pruebas de rendimiento de la lectura de UTF-8 y de JSON (`tests/Utf8RendimientoTest.php` y
`tests/JsonRendimientoTest.php`, grupo `rendimiento`, entre uno y dos minutos) corren siempre en la integración
continua; en local, las salta `composer test -- --exclude-group rendimiento`. `tests/SinMbstringTest.php`, de la suite
`unit`, también lee el corpus de los vectores: necesita `ENROLAMIENTO_VECTORES` (abajo, «Los vectores de
conformidad»).

La integración continua corre las pruebas en PHP 8.1, 8.2, 8.3, 8.4 y 8.5, en Linux, y en 8.1 y 8.5 en Windows;
localmente basta la versión que tenga. Solo use sintaxis y funciones de PHP 8.1 en `src/`, `tools/` y `tests/`.

## El humo

`tests/Humo/HumoTest.php` llama al SDK, con el transporte curl, contra un servidor de verdad. Cada prueba se salta,
con el motivo, si falta su variable:

```sh
npx --yes @stoplight/prism-cli@5.14.2 mock contract/openapi.json -h 127.0.0.1 -p 4010 &   # la versión de Node y .NET
ENROLAMIENTO_PRISM_URL=http://127.0.0.1:4010 ENROLAMIENTO_HUMO_SANDBOX=1 vendor/bin/phpunit --testsuite humo
```

Contra Prism (grupo `prism`), una operación por grupo del cliente: Prism sirve los ejemplos del contrato y responde
un 4xx a un pedido que no lo cumple, así que pasar exige que el SDK arme un pedido válido y lea la respuesta 200.
Contra el sandbox (grupo `sandbox`, `ENROLAMIENTO_HUMO_SANDBOX=1`), `certificaciones->v1->stats()` con credenciales
de prueba: es compartido (5 llamadas por segundo), así que en la integración continua corre en un job aparte, solo
cada noche y a mano, nunca en un push ni en un pull request, y no frena nada. La integración continua corre cada
grupo con `--group` y `--fail-on-skipped`: una variable que falta es una falla, no un humo verde.

## El paquete

`tests/package/` es un proyecto aparte que instala el SDK como lo haría un integrador, sin Guzzle ni otro cliente
HTTP. Composer lo toma de este repositorio por un repositorio `path` y lo copia (`symlink: false`) con las exclusiones
de `.gitattributes`, así que instala lo mismo que el archivo que se publica, incluidos los cambios sin commitear.
`run.php` comprueba que lo instalado sea solo el SDK y las interfaces PSR, sin `tests/`, `tools/` ni `contract/`,
levanta un `php -S` local (`servidor.php`, que responde el ejemplo del contrato) y llama a
`certificaciones->v1->stats()` con el transporte curl; sale con 0 si la respuesta trae `Total`.

```sh
cd tests/package && composer install && php run.php
rm -rf vendor composer.lock                         # en .gitignore; bórrelos para volver a copiar el SDK
```

Lo que Composer empaqueta lo decide `.gitattributes` (`export-ignore`): solo `src/`, `README.md`, `LICENSE`,
`CHANGELOG.md` y `composer.json`. `composer archive` lee esa lista y no `.gitignore`, por eso también nombra
`vendor/`, `composer.lock` y `.phpunit.cache/`. La integración continua arma el archivo y falla si trae algo más.

## Los bloques del README

Cada bloque `` ```php `` del README tiene que pasar `php -l` en todas las versiones de PHP que soporta el SDK:
`tools/lint-readme.php` (`composer lint:readme`) los extrae y los revisa, y la integración continua lo corre en cada
versión. Un bloque que no empieza con `<?php` es un fragmento: se revisa con `<?php` antepuesto, así que tiene que
ser válido al comienzo de un archivo (nada de un método suelto fuera de su clase). `tests/LintReadmeTest.php` prueba
la herramienta y corre sobre el README, así que `composer test` también lo revisa. Los bloques de otros lenguajes
(`sh`, `yaml`, `ini`, `neon`) no se revisan. `php -l` revisa la sintaxis, no que el ejemplo funcione: pruebe a mano
un ejemplo nuevo antes de agregarlo.

## La integración continua

`.github/workflows/ci.yml` corre en cada push a `main`, en cada pull request, cada noche y a mano desde Actions.
Las acciones van fijadas por SHA con un comentario con su versión exacta; Dependabot actualiza los dos cada semana,
junto con las dependencias de Composer (`.github/dependabot.yml`). Los jobs:

- `test` (Ubuntu, PHP 8.1 a 8.5; en GitHub, «PHP X.Y / Verify»): llama a `.github/workflows/verify.yml`, el mismo
  flujo que corre `release.yml` antes de etiquetar, así que la lista de pasos está una sola vez. `composer update`,
  `composer validate --strict`, el contrato en formato canónico, `composer catalog` con el script de
  `enrolamiento/sdk-conformance` en la etiqueta `catalog-v1.1` (Node 22) y `git diff --exit-code contract/catalog.json`,
  `composer generate:check`, `composer test` con los vectores fijados (abajo, «Los vectores de conformidad»),
  `composer lint:readme` y, solo en 8.5, `composer stan`.
- `lowest` (PHP 8.1): `composer update --prefer-lowest` y `composer test`, con los pisos de `composer.json`.
- `no-mbstring` (PHP 8.1 y 8.5, sin `ext-mbstring`): el SDK no la exige, pero PHPUnit sí y no arranca sin ella.
  Comprueba que no esté cargada (ni un polyfill), instala con `--ignore-platform-req=ext-mbstring` y corre
  `tests/sin-mbstring/verificar.php --exigir-sin-mbstring` (la lectura de UTF-8 y de los surrogates escapados, con el
  corpus de los vectores fijados, sin PHPUnit) y `tests/package`.
  `tests/SinMbstringTest.php` corre el mismo verificador en las demás patas, para que no deje de funcionar.
- `smoke` (Ubuntu): el grupo `prism` del humo contra Prism 5.14.2, con Node 22.
- `sandbox` (Ubuntu): el grupo `sandbox` del humo; corre solo en la ejecución nocturna y a mano
  (`workflow_dispatch`), e informa sin frenar nada (`continue-on-error`). En la nocturna es lo único que corre.
- `package` (PHP 8.1 y 8.5): `tests/package` y el contenido de `composer archive`.
- `windows` (PHP 8.1 y 8.5): `composer update`, las suites `unit` y `conformance`, y `tests/package`. Sin Prism ni
  Node: usa el `contract/catalog.json` commiteado.

`.github/workflows/mutation.yml` corre Infection sobre la lectura de UTF-8 y de JSON, solo en los pull requests que la
tocan (abajo, «Mutation testing»).

`.github/workflows/release.yml` publica una versión: se corre a mano y crea la etiqueta tras una aprobación.
`.github/workflows/publicar-borradores.yml` publica cada hora el borrador de GitHub Release de una versión que
Packagist ya lista (`tools/publicar-borradores.php`, probado en `tests/PublicarBorradoresTest.php`), y
`.github/workflows/probar-app.yml` prueba la clave de la App del release sin crear nada. Cómo se usan está en
[RELEASING.md](RELEASING.md).

## La lectura de UTF-8 y de JSON

`src/Interno/Utf8.php` lee el cuerpo de cada respuesta como UTF-8, con un U+FFFD por cada subparte maximal inválida
(Unicode, capítulo 3, tablas 3-7 y 3-8), sin regex con retroceso y sin mbstring: la regla U1 de la
[guía](https://github.com/enrolamiento/sdk-conformance/blob/main/GUIDELINES.md) (§5, «Unicode mal formado»). Sus
pruebas: `tests/Utf8Test.php` (las tablas, los bordes y las propiedades con un generador sembrado),
`tests/UnicodeMalFormadoTest.php` (un 2xx y la clasificación de un error), `tests/Utf8RendimientoTest.php` (el tiempo,
lineal) y, en la suite `conformance`, `tests/Conformance/Utf8CorpusVectoresTest.php`: los 5000 casos del corpus de
`sdk-conformance` (`vectors/utf8-corpus.json`), cuyo esperado da un oráculo independiente
(`bytes.decode('utf-8', 'replace')` de CPython), por `Utf8::reparar`, como un 200 (los casos `json`) y como un 500 por
el método público.

`src/Interno/Json.php` lee el JSON de un 2xx y del `Message` de un error con la regla U3: antes de `json_decode`, un
escáner de las cadenas del JSON (tres estados: fuera de un texto, en un texto y tras `\`) cambia cada escape
`\uD800`–`\uDFFF` sin pareja por `\ufffd`. Un par alto y bajo queda; `"\\ud800"` (la barra escapada) no cambia; un
escape cortado se deja para que `json_decode` lo rechace. Es lineal, sin regex y sin mbstring, y no recorre un texto
que no tiene ningún `\u` seguido de `d` o `D` y de `8` a `f`. `NaN` e `Infinity` no son JSON y, con una clave repetida,
gana la última (U5): lo hace `json_decode`, también con las claves que quedan iguales tras U3. Sus pruebas:
`tests/JsonTest.php` (cada caso de U3 y U5, por `Json` y por el camino del SDK, y las propiedades con un generador
sembrado) y `tests/JsonRendimientoTest.php` (10 MB, también sin JIT y con `pcre.backtrack_limit` bajo).

### Mutation testing

`infection.json5.dist` corre [Infection](https://infection.github.io/) sobre `src/Interno/Utf8.php` y
`src/Interno/Json.php`, y solo sobre ellos, sin las pruebas del grupo `rendimiento`. El umbral que corta es un MSI de
90 % (`minMsi`), y el mismo para el código cubierto (`minCoveredMsi`); por debajo, Infection sale con un código
distinto de 0.

**Cuándo corre.** `.github/workflows/mutation.yml` (PHP 8.5, PCOV) corre en cada pull request que toca uno de esos dos
archivos, sus pruebas, `phpunit.xml.dist`, `infection.json5.dist`, `tools/infection/` o el propio workflow; no corre
en los demás ni de noche. También se corre a mano desde Actions, con el input `umbral` (un entero de 0 a 100, 90 por
defecto) en lugar de los dos umbrales de la configuración. El MSI y los mutantes que sobreviven quedan en el resumen
del job.

**En local.** Infection no está en el `composer.json` del paquete (sus dependencias cambiarían lo que resuelve
`composer update` en cada versión de PHP): tiene su propio proyecto en `tools/infection/`, con `composer.lock`
commiteado y la versión fija. Pide PHP 8.3 o posterior (el SDK, 8.1), un driver de cobertura (PCOV o Xdebug) y
`ENROLAMIENTO_VECTORES`, porque el corpus de UTF-8 está en la suite `conformance`:

```sh
composer install
composer install --working-dir=tools/infection
ENROLAMIENTO_VECTORES=$PWD/../sdk-conformance/vectors tools/infection/vendor/bin/infection --threads=max
ENROLAMIENTO_VECTORES=$PWD/../sdk-conformance/vectors tools/infection/vendor/bin/infection --filter=src/Interno/Json.php
```

El resumen queda en `.infection/summary.log` (y en `.infection/summary.json`) y el detalle de los mutantes que
sobreviven, en `.infection/infection.log`; `.infection/` no se commitea. Subir la versión de Infection es cambiar
`tools/infection/composer.json` y correr `composer update --working-dir=tools/infection`.

Los mutantes que sobreviven son equivalentes (0.2.0: 277 mutantes, 14 sobreviven, MSI 94,95 %). En `Utf8.php`, 11
cambian las condiciones de los atajos para las rachas de bytes inválidos (los desactivan o los aplican donde también
son correctos), y la salida es la misma, solo más lenta. En `Json.php`, dos aflojan el atajo (`\ud` sin mirar el
dígito, o `d` o el dígito), que entonces recorre textos que no tiene que recorrer, sin cambiarlos; y uno salta 11 bytes
en vez de 12 tras un par, y cae en el último dígito del bajo, que `strcspn` pasa igual. Los mutantes que no terminan
(un bucle que ya no avanza) cuentan como detectados por el `timeout` de 30 segundos.

## Los vectores de conformidad

Las pruebas de conformidad (`tests/Conformance/`) leen los vectores de
[enrolamiento/sdk-conformance](https://github.com/enrolamiento/sdk-conformance) desde la carpeta `vectors` que
indique la variable `ENROLAMIENTO_VECTORES`. La integración continua y `release.yml` los toman fijados a `vectors-v4`:
mientras esa etiqueta no exista, a un commit de su rama (`396334092dca`), y no se publica una versión hasta fijar la
etiqueta.

```sh
git clone https://github.com/enrolamiento/sdk-conformance ../sdk-conformance
git -C ../sdk-conformance checkout 396334092dca  # vectors-v4, cuando exista la etiqueta
ENROLAMIENTO_VECTORES=$PWD/../sdk-conformance/vectors composer test
```

`tests/Conformance/Vectores.php` entiende el formato 1 de todos los archivos; el formato 2 de `errores.json` y
`reintentos.json` (una respuesta trae `cuerpo` o `cuerpoBase64`, en base64 canónico, exactamente uno; un reintento
puede traer `esperado.datos`, que se compara con lo que devolvió la llamada); el formato 3 de `reintentos.json`
(`esperado.sinDatos`: la llamada devolvió `null`); el formato 2 de `parametros.json` (las `cabeceras` del cliente y de
la llamada, la query sin decodificar en `esperado.queryCodificada` y el `User-Agent` en
`esperado.userAgentDelIntegrador`), y el corpus de UTF-8. Los nombres de los vectores son los del catálogo, que son
los de este SDK: no se traducen. Rechaza una
`version` que no conoce y toda clave que no conoce, en el archivo, en el caso, en `entrada`, en `esperado` y en cada
respuesta: un harness que ignorara `cuerpoBase64` correría el caso con el cuerpo vacío y pasaría sin probar nada. Esa
lectura la prueba `tests/FormatoDeVectoresTest.php` (suite `unit`, sin los vectores).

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
   `ENROLAMIENTO_CONFORMANCE`, en la etiqueta `catalog-v1.1`) sobre el contrato y escribe `contract/catalog.json`: lo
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
Enrolamiento. Dónde se cumple cada una:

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
| 9 | **Sandbox** | `src/ClienteEnrolamiento.php` (`URL_DEL_SANDBOX`); pruebas en `tests/ConstantesTest.php` y, contra el sandbox de verdad, el grupo `sandbox` de `tests/Humo/HumoTest.php` (job `sandbox`, cada noche). El README lo enseña en «Probar sin cuenta» y «Probar su integración». |
| 10 | **Publicación** | `.github/workflows/release.yml` y `RELEASING.md`: la etiqueta `vX.Y.Z` la crea solo ese flujo, con una GitHub App, tras la aprobación del environment protegido `release`; una regla de etiquetas de versión impide crearlas a cualquier otro. Packagist publica cada etiqueta, y el flujo deja un borrador de GitHub Release con la sección del `CHANGELOG.md` (`tools/release-notes.php`, probado en `tests/ReleaseNotesTest.php`); `composer preparar -- X.Y.Z` (la misma herramienta, probada en `tests/PrepararTest.php`) sube la versión y fecha el CHANGELOG. `tests/package/` y el job `package` prueban lo que Composer instalaría. |
| 11 | **Versión del contrato** | `src/ClienteEnrolamiento.php` (`VERSION`, y `User-Agent: enrolamiento-php/<VERSION>`), `src/Generated/Contrato.php` (`VERSION_DEL_CONTRATO`, generado) y `tools/generate.php` (`--check`); pruebas en `tests/ConstantesTest.php` y `tests/GeneradorTest.php`. La integración continua falla si regenerar el catálogo o el código da diff. |
| 12 | **Conformidad** | `tests/Conformance/` (`Vectores.php` carga los archivos de `ENROLAMIENTO_VECTORES`): `webhooks.json`, `ambiente.json`, `parametros.json`, `errores.json` y `reintentos.json` (formato 3), y `utf8-corpus.json` (`Utf8CorpusVectoresTest.php`), fijados en la integración continua a `vectors-v4` (a un commit de su rama, hasta que exista la etiqueta). |
