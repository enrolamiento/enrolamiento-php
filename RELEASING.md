# Publicar una versión

Para quien mantiene el SDK. Cómo se trabaja en el repositorio está en [CONTRIBUTING.md](CONTRIBUTING.md).

Packagist no tiene publicación de confianza (OIDC) ni versiones en espera: publica cada etiqueta de versión que
aparece en este repositorio, en cuanto el webhook de su integración con GitHub le avisa. **Crear la etiqueta es
publicar.** Por eso la etiqueta la crea solo el flujo `Release` (`.github/workflows/release.yml`), con una GitHub App
y después de la aprobación de un revisor, y nadie la crea a mano (abajo, por qué).

## Lo que se configura una vez

- **La GitHub App `enrolamiento-release`**, de la organización `enrolamiento`: sin webhook, con los permisos de
  repositorio **Contents: Read and write** y **Metadata: Read-only** y ningún otro, instalable solo en esa cuenta, e
  instalada **solo** en `enrolamiento-php`. Es la única que puede crear etiquetas de versión (la regla de abajo).
- **El environment `release`** del repositorio:
  - el mantenedor que aprueba las versiones como **revisor obligatorio** (sin «Prevent self-review» si es el único revisor);
  - **«Allow administrators to bypass configured protection rules»** desmarcada: marcada, un administrador del
    repositorio puede correr el job `tag` sin la aprobación, y la aprobación es el único paso humano antes de
    Packagist;
  - en «Deployment branches and tags», solo la rama `main`;
  - la variable de environment `RELEASE_APP_CLIENT_ID`, con el **Client ID** de la App (empieza con `Iv`; está en
    la página de configuración de la App, en «General» › «About», junto al App ID, que no es lo mismo), y el secreto
    de environment `RELEASE_APP_PRIVATE_KEY`, con su clave privada (abajo, cómo se guarda y se rota). Al ser del
    environment, el secreto solo llega al job `tag`, y solo después de la aprobación.
- **La regla de etiquetas de versión** (Settings › Rules › Rulesets), activa: objetivo etiquetas, con el patrón de
  etiquetas de versión que se decidió al crearla, las reglas «Restrict creations», «Restrict updates», «Restrict
  deletions» y «Block force pushes», y en la lista de excepciones solo la App `enrolamiento-release`, siempre
  (`actor_type: Integration`, `bypass_mode: always`).
- **Packagist:** el paquete `enrolamiento/enrolamiento`, enviado desde la cuenta de Packagist que inició sesión con la
  cuenta GitHub `enrolabot`, con la integración de GitHub activa (Packagist muestra un aviso en la página del paquete
  si no lo está). No hay token de Packagist en este repositorio: el webhook lo configura la integración.

El secreto y la variable son del environment `release`: si lo renombra, en el flujo o en GitHub, el job `tag` deja de
verlos y falla sin crear nada.

## Cada versión

1. Con lo que la versión cambia ya escrito en la sección `## Sin publicar` de `CHANGELOG.md`, prepare la versión con
   la fecha del día en que va a correr el flujo (por omisión, la de hoy en UTC):

   ```sh
   composer preparar -- X.Y.Z                        # o: php tools/release-notes.php preparar X.Y.Z
   composer preparar -- X.Y.Z --fecha AAAA-MM-DD     # otra fecha
   ```

   Cambia el árbol de trabajo y no commitea: sube la versión en `ClienteEnrolamiento::VERSION`
   (`src/ClienteEnrolamiento.php`) y en las pruebas que la fijan (`tests/ConstantesTest.php` y el `User-Agent` de
   `tests/PedidoTest.php`), cambia el título `## Sin publicar` por `## X.Y.Z - AAAA-MM-DD` y deja arriba una sección
   `## Sin publicar` nueva y vacía, para lo que cambie después. No toca nada, y dice por qué, si la versión no es
   `X.Y.Z` o no es mayor que la actual, si el CHANGELOG ya la tiene, o si `## Sin publicar` falta o está vacía. Revise
   el diff, commitéelo, llévelo a `main` y espere la integración continua en verde. Si la fecha cambia antes de
   publicar, corríjala en un commit.

   Lo que la versión cambia de cara al integrador (una operación nueva, un error distinto) va en el CHANGELOG con la
   misma voz del README: esa sección es el texto del GitHub Release.
2. En GitHub › Actions › **Release** › **Run workflow**, con «Use workflow from» en `main`, escriba la versión sin la
   `v` (`X.Y.Z`). El flujo toma el commit de `main` de ese momento (el que muestra la ejecución): si alguien pushea a
   `main` mientras corre, se etiqueta igual el commit que se probó.
3. El job `verify` comprueba, antes de pedir la aprobación, que la versión tenga la forma `X.Y.Z`, que la etiqueta
   `vX.Y.Z` todavía no exista, que el CHANGELOG tenga el título con una fecha que exista y una sección no vacía
   (`php tools/release-notes.php --verificar X.Y.Z`) y que la versión sea `ClienteEnrolamiento::VERSION`. Después
   corre en PHP 8.5 lo mismo que el job `test` de la integración continua: `composer validate --strict`, el contrato
   en formato canónico, el catálogo con `catalog-v1.1`, `composer generate:check`, `composer test` con los vectores
   `vectors-v3`,
   `composer lint:readme` y `composer stan`. Las notas (la sección de la versión en el CHANGELOG, sin
   su título: `php tools/release-notes.php X.Y.Z`) las saca antes de instalar nada. Este job no ve ningún secreto.
4. El job `tag` **espera la aprobación** del environment `release`: el revisor la da en la ejecución del flujo, en
   GitHub › Actions › **Review deployments**. Antes de aprobar, revise que el commit de la ejecución sea el que quiere
   publicar y que `verify` esté en verde. Rechazar no crea nada. Aprobado, el job no baja el repositorio ni corre su
   código: con la clave de la App pide un token de instalación que vence en una hora
   (`actions/create-github-app-token`, revocado al terminar el job), crea con él la etiqueta anotada `vX.Y.Z` sobre
   el commit que `verify` probó y deja un **borrador** de GitHub Release titulado `vX.Y.Z` con las notas.
5. Packagist publica la etiqueta en un minuto o dos. Compruebe que
   `https://repo.packagist.org/p2/enrolamiento/enrolamiento.json` lista `X.Y.Z` y que se instala, en una carpeta
   vacía:

   ```sh
   composer require enrolamiento/enrolamiento:X.Y.Z
   ```

   Si a los cinco minutos no aparece, la integración no avisó: en la página del paquete en packagist.org, con la
   cuenta `enrolabot`, use **Update** y revise el aviso de la integración.
6. Publique el borrador de GitHub Release (Releases › el borrador › **Publish release**). Hasta entonces no es
   público.

Una versión publicada no se cambia: ni la etiqueta ni lo que Packagist instaló. Si salió con un error, publique
`X.Y.Z+1` con la corrección.

## Por qué no hay etiquetas a mano

Una etiqueta de versión es una publicación: Packagist la toma en cuanto existe, y quien la instaló la tiene en su
`composer.lock` aunque la etiqueta se borre o se mueva después. La regla de etiquetas de versión impide crearlas,
moverlas o borrarlas a todos, también a `enrolabot` y a los administradores; la única excepción es la App, y su
clave solo la usa el job `tag`, después de la aprobación. Así, entre un `git push` y Packagist siempre hay un revisor
y las comprobaciones de `verify`.

Un `git push origin vX.Y.Z` es rechazado: es lo esperado. El `GITHUB_TOKEN` del flujo tampoco puede etiquetar: es de
solo lectura (`permissions: contents: read`), y las reglas de etiquetas no lo aceptan como excepción. Por eso hace
falta la App.

Packagist publica como versión cualquier etiqueta que lo parezca, con la `v` o sin ella (`v1.0.0`, `1.0.0`): no cree
etiquetas en este repositorio, tampoco las que la regla no cubra.

## Rotar la clave de la App

La clave privada de la App es una credencial de larga vida, la única del repositorio. Rótela una vez al año, cuando
alguien que la tuvo deja de mantener el SDK, o en cuanto sospeche que se expuso. La clave vive solo en el secreto del
environment: nadie la guarda en otro lado.

1. En GitHub › la organización `enrolamiento` › Settings › Developer settings › GitHub Apps › `enrolamiento-release` ›
   **Private keys**, use **Generate a private key**. El navegador baja un archivo `.pem`.
2. Guárdela en el secreto, desde la carpeta donde quedó el archivo, y borre el archivo. Cambie `clave.pem` por el
   nombre del archivo que bajó (`enrolamiento-release.AAAA-MM-DD.private-key.pem`). La cuenta de `gh` que corre
   `gh secret set` tiene que ser administradora del repositorio: los secretos de un environment no los escribe otra.

   ```sh
   gh secret set RELEASE_APP_PRIVATE_KEY --env release --repo enrolamiento/enrolamiento-php < clave.pem
   rm clave.pem
   ```

3. En la misma página de la App, borre la clave anterior (**Delete**). Hasta que la borre, las dos funcionan.

**Si la clave se expuso**, el orden cambia, porque GitHub no deja borrar la única clave de una App:

1. Genere la clave nueva (paso 1 de arriba).
2. Borre en seguida la clave expuesta (**Delete**): desde ese momento no sirve para nada.
3. Guarde la nueva en el secreto (paso 2 de arriba).

Entre el segundo y el tercer paso no se puede publicar, y es lo que se quiere. Para cortar todo al instante, antes
incluso de generar la clave nueva, suspenda la instalación de la App: en la organización `enrolamiento` › Settings ›
GitHub Apps › `enrolamiento-release` › **Configure** › **Suspend**. Suspendida, ninguna clave obtiene un token; para
volver a publicar, **Unsuspend** en la misma página.

La clave nueva se prueba en la próxima publicación: si el job `tag` falla en «Installation token of the release App»,
no se creó nada (abajo).

## Cuando algo sale mal

**Si falla `verify`, o el revisor rechaza la aprobación.** No se creó nada. Corrija en `main` si hace falta y vuelva a
correr el flujo.

**Si nadie aprueba.** El job `tag` espera hasta 30 días y después la ejecución termina sin crear nada. Vuelva a correr
el flujo.

**Si `tag` falla al pedir el token** (falta la variable o el secreto, la clave no es de la App, la App no está
instalada en el repositorio). No se creó nada. Corrija la configuración y use **Re-run failed jobs**: `tag` vuelve a
pedir la aprobación y usa el mismo commit y las mismas notas de `verify`.

**Si `tag` falla al crear la etiqueta.** Si la etiqueta ya existe, el flujo no la mueve: la API no reemplaza una
referencia que existe. Mire la etiqueta (`git ls-remote --tags origin vX.Y.Z`): si es una publicación anterior, suba
la versión y vuelva a empezar. Si falló por otra cosa y la etiqueta no existe, use **Re-run failed jobs**.

**Si la etiqueta quedó y falló el borrador.** La versión ya está publicada: Packagist tomó la etiqueta. No vuelva a
correr el flujo ni el job, que fallan porque la etiqueta existe. Cree el borrador a mano, desde el commit de la
etiqueta, con la misma herramienta del flujo (la regla de etiquetas no lo impide: la etiqueta ya existe), y siga
desde el paso 5:

```sh
git fetch origin tag vX.Y.Z && git checkout vX.Y.Z
php tools/release-notes.php X.Y.Z > notas.md
gh release create vX.Y.Z --verify-tag --draft --title vX.Y.Z --notes-file notas.md
```
