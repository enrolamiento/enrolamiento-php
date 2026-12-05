<?php

declare(strict_types=1);

namespace Enrolamiento;

use Enrolamiento\Generated\Contrato;
use Enrolamiento\Generated\Operaciones;
use Enrolamiento\Interno\Entorno;
use Enrolamiento\Interno\Pedido;
use Enrolamiento\Interno\RespuestaCruda;
use Enrolamiento\Interno\Transporte;
use Enrolamiento\Interno\Validacion;

/**
 * Cliente de la API de Enrolamiento.
 */
final class ClienteEnrolamiento
{
    /** Versión de este SDK. Va en el `User-Agent` de cada pedido (`enrolamiento-php/<VERSION>`). */
    public const VERSION = '0.1.0';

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

    private ?string $usuario;
    private ?string $apikey;
    /** @var 0|1|null */
    private ?int $ambiente;
    private string $urlBase;
    private int $timeoutMs;
    private int $maxReintentos;
    private int $esperaMaximaMs;
    /** @var array<string,string> */
    private array $cabeceras;

    /** Se crea en el primer pedido, no en el constructor. */
    private ?Transporte $transporte = null;

    /**
     * @var (\Closure(int): void)|null La espera entre reintentos, sustituida en las pruebas.
     *
     * @phpstan-ignore property.onlyWritten (la leen los reintentos, que llegan con la Task 6)
     */
    private ?\Closure $dormir = null;

    /**
     * @var (\Closure(): float)|null El azar de la espera entre reintentos, sustituido en las pruebas.
     *
     * @phpstan-ignore property.onlyWritten (la leen los reintentos, que llegan con la Task 6)
     */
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
        /** @var string|null $usuario */
        $usuario = $opciones['usuario'] ?? null;
        /** @var string|null $apikey */
        $apikey = $opciones['apikey'] ?? null;
        $this->usuario = $usuario;
        $this->apikey = $apikey;
        $this->ambiente = isset($opciones['ambiente'])
            ? Validacion::ambiente(self::PREFIJO, $opciones['ambiente'])
            : null;
        $this->urlBase = Validacion::urlBase(self::PREFIJO, $opciones['urlBase'] ?? self::URL_BASE);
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
        $this->cabeceras = Validacion::cabeceras(self::PREFIJO, $opciones['cabeceras'] ?? []);
        // clienteHttp, fabricaDePedidos y fabricaDeFlujos son claves válidas; el transporte PSR-18 que las valida y
        // las usa llega con la Task 6.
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
     * Valida, arma y envía la operación `$operacionId`. La entrada única de los métodos generados.
     *
     * @internal No es parte de la API pública del SDK: use los métodos de cada grupo.
     *
     * @param array<array-key,mixed> $params Ruta, query, cabeceras y cuerpo en un solo arreglo, con los nombres
     *     del contrato.
     * @param array<array-key,mixed> $opciones `timeoutMs`, `maxReintentos` y `cabeceras` de esta llamada.
     *
     * @throws ErrorDeConfiguracion Sin enviar nada, si los parámetros, las opciones o las credenciales no sirven.
     * @throws ErrorDeConexion Si no llegó respuesta.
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
                $this->urlBase,
                $this->cabeceras,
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

        // Un intento, sin clasificar la respuesta: los reintentos y los errores de la API llegan con la Task 6.
        return $this->transporte()->enviar($pedido->metodo, $pedido->url, $cabeceras, $pedido->cuerpo, $pedido->timeoutMs);
    }

    /**
     * La cabecera `Authorization` (guía 8). Las credenciales que no vienen en las opciones se leen del entorno en
     * cada pedido y no se guardan. La `apikey` se lee de la propiedad: no viaja como argumento.
     */
    private function autorizacion(): string
    {
        $usuario = $this->usuario ?? Entorno::leer('ENROLAMIENTO_USUARIO');
        $apikey = $this->apikey ?? Entorno::leer('ENROLAMIENTO_APIKEY');
        if ($usuario === null || $usuario === '' || $apikey === null || $apikey === '') {
            throw new ErrorDeConfiguracion(
                'Faltan las credenciales de la API: páselas como `usuario` y `apikey` al crear el cliente, o defina '
                . 'ENROLAMIENTO_USUARIO y ENROLAMIENTO_APIKEY en el entorno. No se envió nada.',
            );
        }

        return 'Basic ' . base64_encode($usuario . ':' . $apikey);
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
        // Provisorio hasta la Task 6, que trae los transportes curl y PSR-18 (con clienteHttp, fabricaDePedidos y
        // fabricaDeFlujos) y usa dormir y azar en los reintentos.
        throw new \LogicException(self::PREFIJO . ': esta versión del SDK todavía no trae un transporte HTTP.');
    }
}
