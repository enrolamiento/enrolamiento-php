<?php

declare(strict_types=1);

namespace Enrolamiento;

use Enrolamiento\Generated\Contrato;
use Enrolamiento\Generated\GruposDelCliente;
use Enrolamiento\Generated\Operaciones;
use Enrolamiento\Interno\ClasificadorDeErrores;
use Enrolamiento\Interno\Entorno;
use Enrolamiento\Interno\Json;
use Enrolamiento\Interno\Pedido;
use Enrolamiento\Interno\Reintentos;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Interno\Secreto;
use Enrolamiento\Interno\Transporte;
use Enrolamiento\Interno\TransporteCurl;
use Enrolamiento\Interno\TransportePsr18;
use Enrolamiento\Interno\Utf8;
use Enrolamiento\Interno\Validacion;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Cliente de la API de Enrolamiento.
 *
 * Las operaciones están en sus grupos, como propiedades de solo lectura (guía 1):
 * `$cliente->certificaciones->v1->stats()`, `$cliente->caf->descargar([...])`.
 */
final class ClienteEnrolamiento
{
    use GruposDelCliente;

    /** Versión de este SDK. Va en el `User-Agent` de cada pedido (`enrolamiento-php/<VERSION>`). */
    public const VERSION = '0.3.0';

    /** `info.version` del contrato de la API del que se generó este SDK (guía 11). */
    public const VERSION_DEL_CONTRATO = Contrato::VERSION_DEL_CONTRATO;

    /**
     * URL base del sandbox público: responde los ejemplos del contrato, sin cuenta, con cualquier credencial.
     * Se usa en la opción `urlBase`.
     */
    public const URL_DEL_SANDBOX = 'https://sandbox.enrolamiento.cl';

    private const URL_BASE = 'https://api.enrolamiento.cl';
    private const TIMEOUT_MS = 65000;
    private const MAX_REINTENTOS = 2;
    private const ESPERA_MAXIMA_MS = 30000;
    private const PREFIJO = 'ClienteEnrolamiento';

    /** Las opciones del cliente, en el orden en que las nombra el mensaje de una clave desconocida. */
    private const OPCIONES = [
        'usuario',
        'apikey',
        'ambiente',
        'urlBase',
        'timeoutMs',
        'maxReintentos',
        'esperaMaximaMs',
        'cabeceras',
        'clienteHttp',
        'fabricaDePedidos',
        'fabricaDeFlujos',
    ];

    /**
     * Las opciones del cliente PSR-18: van las tres o ninguna.
     */
    private const OPCIONES_PSR18 = [
        'clienteHttp' => ClientInterface::class,
        'fabricaDePedidos' => RequestFactoryInterface::class,
        'fabricaDeFlujos' => StreamFactoryInterface::class,
    ];

    /** El texto fijo «2xx no JSON» de la guía 5: sin nombrar un campo, igual en todos los SDK. */
    private const MENSAJE_2XX_NO_JSON = 'La API respondió con éxito (status 2xx), pero con un cuerpo que no es JSON. '
        . 'La operación pudo realizarse: verifique su resultado antes de repetirla, porque repetirla podría hacerla '
        . 'dos veces (por ejemplo, timbrar folios otra vez). El SDK no la reintenta. La respuesta completa está en el '
        . 'error.';

    /** El BOM de UTF-8: uno solo al comienzo de un cuerpo 2xx se ignora (guía 5). */
    private const BOM = "\xEF\xBB\xBF";

    /** El blanco de JSON: espacio, `\t`, `\n` y `\r`. Ni U+00A0 ni NUL (guía 5). */
    private const BLANCO_DE_JSON = " \t\n\r";

    private const NO_SE_SERIALIZA = 'El cliente no se puede serializar; créelo de nuevo en cada proceso.';

    /** Lo que lanzó el transporte sin ser un `ErrorDeConexion` del SDK: no se copia (Review Focus 4). */
    private const FALLA_DEL_TRANSPORTE = 'el envío del pedido falló sin una respuesta de la API; el detalle no se '
        . 'muestra porque puede traer la URL o las credenciales. La API pudo recibir el pedido: consulte su estado '
        . 'antes de repetirlo.';

    /**
     * Las credenciales de las opciones, dentro de un `Closure`: `var_export`, `print_r` y `var_dump` no las muestran
     * (decisión 5 del spec).
     */
    private ?Secreto $usuario;
    private ?Secreto $apikey;
    /** @var 0|1|null */
    private ?int $ambiente;
    /**
     * También en un {@see Secreto}: una `urlBase` propia puede nombrar un host interno, y `var_export` y `(array)`
     * leen las propiedades sin pasar por {@see __debugInfo()}.
     */
    private Secreto $urlBase;
    private int $timeoutMs;
    private int $maxReintentos;
    private int $esperaMaximaMs;
    /**
     * Los valores, cada uno en un {@see Secreto}: una cabecera de proxy puede llevar un token. Los nombres sí se ven.
     *
     * @var array<string,Secreto>
     */
    private array $cabeceras;

    private ?ClientInterface $clienteHttp = null;
    private ?RequestFactoryInterface $fabricaDePedidos = null;
    private ?StreamFactoryInterface $fabricaDeFlujos = null;

    /** Se crea en el primer pedido, no en el constructor. */
    private ?Transporte $transporte = null;

    /** @var (\Closure(int): void)|null La espera entre reintentos, sustituida en las pruebas; si no, `usleep`. */
    private ?\Closure $dormir = null;

    /** @var (\Closure(): float)|null El azar de la espera entre reintentos, sustituido en las pruebas. */
    private ?\Closure $azar = null;

    /**
     * @param array<string,mixed> $opciones `usuario` y `apikey` (por omisión, `ENROLAMIENTO_USUARIO` y
     *     `ENROLAMIENTO_APIKEY`, leídas en cada pedido), `ambiente` (el entero 0 = homologación o 1 = producción),
     *     `urlBase`, `timeoutMs` (65000), `maxReintentos` (2, de 0 a 10), `esperaMaximaMs` (30000), `cabeceras`,
     *     `clienteHttp`, `fabricaDePedidos` y `fabricaDeFlujos`. Un `null` vale como no darla.
     *
     * @throws ErrorDeConfiguracion Si una clave no existe o un valor no es válido.
     */
    public function __construct(#[\SensitiveParameter] array $opciones = [])
    {
        Validacion::rechazarOpcionesDesconocidas(self::PREFIJO, '', $opciones, self::OPCIONES);

        foreach (['usuario', 'apikey'] as $credencial) {
            if (isset($opciones[$credencial]) && !is_string($opciones[$credencial])) {
                throw new ErrorDeConfiguracion(sprintf('%s: `%s` debe ser un texto.', self::PREFIJO, $credencial));
            }
        }
        $this->usuario = is_string($opciones['usuario'] ?? null) ? Secreto::de($opciones['usuario']) : null;
        $this->apikey = is_string($opciones['apikey'] ?? null) ? Secreto::de($opciones['apikey']) : null;
        $this->ambiente = isset($opciones['ambiente'])
            ? Validacion::ambiente(self::PREFIJO, $opciones['ambiente'])
            : null;
        $this->urlBase = Secreto::de(Validacion::urlBase(self::PREFIJO, $opciones['urlBase'] ?? self::URL_BASE));
        $this->timeoutMs = Validacion::entero(
            self::PREFIJO,
            'timeoutMs',
            $opciones['timeoutMs'] ?? self::TIMEOUT_MS,
            1,
            Validacion::MILISEGUNDOS_MAXIMOS,
        );
        $this->maxReintentos = Validacion::entero(
            self::PREFIJO,
            'maxReintentos',
            $opciones['maxReintentos'] ?? self::MAX_REINTENTOS,
            0,
            Validacion::REINTENTOS_MAXIMOS,
        );
        $this->esperaMaximaMs = Validacion::entero(
            self::PREFIJO,
            'esperaMaximaMs',
            $opciones['esperaMaximaMs'] ?? self::ESPERA_MAXIMA_MS,
            0,
            Validacion::MILISEGUNDOS_MAXIMOS,
        );
        $this->cabeceras = array_map(
            static fn (string $valor): Secreto => Secreto::de($valor),
            Validacion::cabeceras(self::PREFIJO, $opciones['cabeceras'] ?? []),
        );
        $this->guardarPsr18($opciones);
        $this->iniciarGrupos();
    }

    /**
     * Para `var_dump` y `print_r`: la configuración sin las credenciales, sin los valores de las cabeceras y sin una
     * `urlBase` propia (puede nombrar un host interno); la de omisión y la del sandbox sí se muestran.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $urlBase = $this->urlBase->revelar();

        return [
            'ambiente' => $this->ambiente,
            'urlBase' => in_array($urlBase, [self::URL_BASE, self::URL_DEL_SANDBOX], true) ? $urlBase : '[otra]',
            'timeoutMs' => $this->timeoutMs,
            'maxReintentos' => $this->maxReintentos,
            'esperaMaximaMs' => $this->esperaMaximaMs,
            'cabeceras' => array_keys($this->cabeceras),
            'clienteHttp' => $this->clienteHttp === null ? null : $this->clienteHttp::class,
        ];
    }

    /**
     * El cliente guarda credenciales y un transporte: no se serializa.
     *
     * @return array<string, mixed>
     *
     * @throws ErrorDeConfiguracion Siempre.
     */
    public function __serialize(): array
    {
        throw new ErrorDeConfiguracion(self::NO_SE_SERIALIZA);
    }

    /**
     * @param array<array-key, mixed> $datos
     *
     * @throws ErrorDeConfiguracion Siempre: un cliente no se arma desde un texto serializado.
     */
    public function __unserialize(array $datos): void
    {
        throw new ErrorDeConfiguracion(self::NO_SE_SERIALIZA);
    }

    /**
     * Un cliente con sustitutos para las pruebas del SDK.
     *
     * @internal No es parte de la API pública del SDK: puede cambiar sin aviso.
     *
     * @param array<string,mixed> $opciones Las mismas del constructor.
     * @param Transporte $transporte Recibe cada intento en lugar de la red.
     * @param (callable(int): void)|null $dormir Recibe la espera antes de un reintento, en milisegundos.
     * @param (callable(): float)|null $azar Da el factor de la espera, de 0 a 1.
     */
    public static function paraPruebas(
        #[\SensitiveParameter] array $opciones,
        Transporte $transporte,
        ?callable $dormir = null,
        ?callable $azar = null,
    ): self {
        $cliente = new self($opciones);
        $cliente->transporte = $transporte;
        $cliente->dormir = $dormir === null ? null : \Closure::fromCallable($dormir);
        $cliente->azar = $azar === null ? null : \Closure::fromCallable($azar);

        return $cliente;
    }

    /**
     * Valida, arma y envía la operación `$operacionId`, con los reintentos de la guía 4, y devuelve la respuesta 2xx
     * sin decodificar.
     *
     * @internal No es parte de la API pública del SDK: use los métodos de cada grupo.
     *
     * @param array<array-key,mixed> $params Ruta, query, cabeceras y cuerpo en un solo arreglo, con los nombres
     *     del contrato.
     * @param array<array-key,mixed> $opciones `timeoutMs`, `maxReintentos` y `cabeceras` de esta llamada.
     *
     * @throws ErrorDeConfiguracion Sin enviar nada, si los parámetros, las opciones o las credenciales no sirven.
     * @throws ErrorDeConexion Si no llegó respuesta, tras los reintentos que permita la guía 4.
     * @throws ErrorDeApi Si la respuesta no es 2xx, clasificada (guía 5), tras los reintentos que permita la guía 4.
     */
    public function llamar(
        string $operacionId,
        #[\SensitiveParameter] array $params = [],
        #[\SensitiveParameter] array $opciones = [],
    ): RespuestaCruda {
        $op = Operaciones::todas()[$operacionId] ?? throw new ErrorDeConfiguracion(sprintf(
            '%s: la operación `%s` no existe.',
            self::PREFIJO,
            Validacion::nombreParaMensaje($operacionId),
        ));
        try {
            $pedido = Pedido::armar(
                $op,
                $params,
                $opciones,
                $this->ambiente,
                $this->urlBase->revelar(),
                array_map(static fn (Secreto $valor): string => $valor->revelar(), $this->cabeceras),
                $this->timeoutMs,
                $this->maxReintentos,
                $this->esperaMaximaMs,
            );
        } catch (EnrolamientoError $e) {
            throw $e;
        } catch (\Throwable) {
            // Lo que falla antes de la red sin ser del SDK no se copia ni se encadena: podría traer un valor
            // (guía 6).
            throw new ErrorDeConfiguracion(sprintf(
                '%s: no se pudo armar el pedido con los parámetros y las opciones recibidos.',
                $op->id,
            ));
        }
        $cabeceras = $pedido->cabeceras;
        $cabeceras['Authorization'] = $this->autorizacion();
        $transporte = $this->transporte();
        $dormir = $this->dormir ?? self::dormir(...);
        $azar = $this->azar ?? self::azar(...);

        for ($intento = 1; ; $intento++) {
            $respuesta = null;
            $tiempoAgotado = false;
            $detalle = null;
            try {
                $respuesta = $transporte->enviar(
                    $pedido->metodo,
                    $pedido->url,
                    $cabeceras,
                    $pedido->cuerpo,
                    $pedido->timeoutMs,
                );
            } catch (ErrorDeConexion $e) {
                // De un transporte del SDK: su mensaje es un texto fijo, sin la URL.
                $tiempoAgotado = $e->tiempoAgotado;
                $detalle = $e->operacion === null ? lcfirst($e->getMessage()) : null;
            } catch (\Throwable) {
                $detalle = self::FALLA_DEL_TRANSPORTE;
            }

            if ($respuesta !== null) {
                if ($respuesta->status >= 200 && $respuesta->status <= 299) {
                    return $respuesta;
                }
                $error = ClasificadorDeErrores::clasificar(
                    $op->id,
                    $respuesta->status,
                    $respuesta->cabeceras,
                    $respuesta->cuerpo,
                );
            } else {
                // Un error nuevo, lanzado desde aquí y sin el anterior: la traza del transporte lleva sus argumentos
                // (en PHP 8.1, #[\SensitiveParameter] no los oculta) y una excepción de terceros puede traer la URL o
                // las cabeceras.
                $error = new ErrorDeConexion($op->id, $tiempoAgotado, $detalle);
            }

            $espera = Reintentos::espera(
                $op,
                $error,
                $intento,
                $pedido->maxReintentos,
                $pedido->esperaMaximaMs,
                $azar,
            );
            if ($espera === null) {
                throw $error;
            }
            $dormir($espera);
        }
    }

    /**
     * Como {@see llamar()}, pero devuelve el cuerpo de la respuesta 2xx decodificado (guía 5, «Un 2xx que no es
     * JSON»): `null` si, sin un BOM al comienzo, queda vacío o con solo blanco de JSON; si no, el JSON como arreglo
     * asociativo (un objeto o una lista) o como valor simple (texto, número, booleano o `null`). La entrada de los
     * métodos generados.
     *
     * En este orden: el cuerpo se lee como UTF-8, con un U+FFFD por cada subparte maximal inválida
     * ({@see Utf8::reparar()}; el `charset` del `Content-Type` no cuenta); se quita un solo BOM inicial; vacío o con
     * solo blanco de JSON es `null`; si no, se lee el JSON ({@see Json::decodificar()}): un escape `\uD800`–`\uDFFF`
     * sin pareja, en un texto o una clave, es un U+FFFD. Un BOM cortado (`EF BB`) es un U+FFFD, así que el cuerpo no es
     * JSON.
     *
     * @internal No es parte de la API pública del SDK: use los métodos de cada grupo.
     *
     * @param array<array-key,mixed> $params Como en {@see llamar()}.
     * @param array<array-key,mixed> $opciones Como en {@see llamar()}.
     *
     * @return mixed Un arreglo, un texto, un número, un booleano o `null`. El tipo es `mixed` a propósito: cada método
     *     generado da en su `@return` la forma de su operación, y PHPStan no la contradice con la de aquí.
     *
     * @throws ErrorDeConfiguracion Sin enviar nada, si los parámetros, las opciones o las credenciales no sirven.
     * @throws ErrorDeConexion Si no llegó respuesta.
     * @throws ErrorDeApi Si la respuesta no es 2xx, o si es 2xx y su cuerpo no es JSON (una página HTML, por
     *     ejemplo): entonces la clase base, con el `status` de la respuesta, el cuerpo completo en `cuerpo` y sin
     *     reintentar: la operación pudo realizarse.
     */
    public function llamarJson(
        string $operacionId,
        #[\SensitiveParameter] array $params = [],
        #[\SensitiveParameter] array $opciones = [],
    ): mixed {
        $respuesta = $this->llamar($operacionId, $params, $opciones);
        // El BOM se quita después de reparar: un BOM cortado ya es un U+FFFD y no se confunde con uno entero.
        $json = Utf8::reparar($respuesta->cuerpo);
        if (str_starts_with($json, self::BOM)) {
            $json = substr($json, strlen(self::BOM));
        }
        if (trim($json, self::BLANCO_DE_JSON) === '') {
            return null;
        }
        try {
            // Con U3: un surrogate escapado sin pareja es un U+FFFD, no un error.
            return Json::decodificar($json);
        } catch (\JsonException) {
            // Lo lanza el ErrorDeApi de abajo, sin encadenar.
        }

        // Un texto fijo, sin nada del cuerpo, que sigue completo y sin reparar en `cuerpo`. Nunca se reintenta:
        // `llamar()` ya devolvió el 2xx.
        throw new ErrorDeApi(
            $operacionId,
            $respuesta->status,
            null,
            null,
            self::MENSAJE_2XX_NO_JSON,
            null,
            $respuesta->cabeceras,
            $respuesta->cuerpo,
        );
    }

    /**
     * La cabecera `Authorization` (guía 8), como un {@see Secreto} que el transporte revela en el último momento.
     * Las credenciales que no vienen en las opciones se leen del entorno en cada pedido y no se guardan en el
     * cliente.
     */
    private function autorizacion(): Secreto
    {
        $usuario = $this->usuario?->revelar() ?? Entorno::leer('ENROLAMIENTO_USUARIO');
        $apikey = $this->apikey?->revelar() ?? Entorno::leer('ENROLAMIENTO_APIKEY');
        if ($usuario === null || $usuario === '' || $apikey === null || $apikey === '') {
            throw new ErrorDeConfiguracion(
                'Faltan las credenciales de la API: páselas como `usuario` y `apikey` al crear el cliente, o defina '
                . 'ENROLAMIENTO_USUARIO y ENROLAMIENTO_APIKEY en el entorno. No se envió nada.',
            );
        }

        return Secreto::calculado(static fn (): string => 'Basic ' . base64_encode($usuario . ':' . $apikey));
    }

    /** El transporte, que se crea en el primer pedido. */
    private function transporte(): Transporte
    {
        if ($this->transporte === null) {
            $this->transporte = $this->crearTransporte();
        }

        return $this->transporte;
    }

    private function crearTransporte(): Transporte
    {
        if ($this->clienteHttp !== null && $this->fabricaDePedidos !== null && $this->fabricaDeFlujos !== null) {
            return new TransportePsr18($this->clienteHttp, $this->fabricaDePedidos, $this->fabricaDeFlujos);
        }

        return new TransporteCurl();
    }

    /**
     * Valida y guarda `clienteHttp`, `fabricaDePedidos` y `fabricaDeFlujos`: las tres o ninguna, cada una con su
     * interfaz. Un `null` vale como no darla.
     *
     * @param array<array-key,mixed> $opciones
     */
    private function guardarPsr18(#[\SensitiveParameter] array $opciones): void
    {
        $dadas = [];
        foreach (self::OPCIONES_PSR18 as $nombre => $interfaz) {
            if (!isset($opciones[$nombre])) {
                continue;
            }
            if (!$opciones[$nombre] instanceof $interfaz) {
                throw new ErrorDeConfiguracion(sprintf(
                    '%s: `%s` debe implementar %s; se recibió %s.',
                    self::PREFIJO,
                    $nombre,
                    $interfaz,
                    Validacion::describir($opciones[$nombre]),
                ));
            }
            $dadas[] = $nombre;
        }
        if ($dadas === []) {
            return;
        }
        $faltan = array_values(array_diff(array_keys(self::OPCIONES_PSR18), $dadas));
        if ($faltan !== []) {
            throw new ErrorDeConfiguracion(sprintf(
                '%s: `clienteHttp` (un cliente PSR-18), `fabricaDePedidos` y `fabricaDeFlujos` (sus fábricas PSR-17) '
                . 'van las tres juntas, o ninguna para usar curl. Falta %s.',
                self::PREFIJO,
                implode(' y ', array_map(static fn (string $nombre): string => '`' . $nombre . '`', $faltan)),
            ));
        }
        /** @var ClientInterface $clienteHttp */
        $clienteHttp = $opciones['clienteHttp'];
        /** @var RequestFactoryInterface $fabricaDePedidos */
        $fabricaDePedidos = $opciones['fabricaDePedidos'];
        /** @var StreamFactoryInterface $fabricaDeFlujos */
        $fabricaDeFlujos = $opciones['fabricaDeFlujos'];
        $this->clienteHttp = $clienteHttp;
        $this->fabricaDePedidos = $fabricaDePedidos;
        $this->fabricaDeFlujos = $fabricaDeFlujos;
    }

    /** La espera de verdad entre reintentos. */
    private static function dormir(int $ms): void
    {
        if ($ms <= 0) {
            return;
        }
        // En dos partes: usleep() no acepta un millón de microsegundos o más en todos los sistemas.
        sleep(intdiv($ms, 1000));
        usleep(($ms % 1000) * 1000);
    }

    /** Un número al azar en [0, 1). */
    private static function azar(): float
    {
        return mt_rand() / (mt_getrandmax() + 1);
    }
}
