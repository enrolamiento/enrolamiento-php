<?php

declare(strict_types=1);

namespace Enrolamiento\Tests;

use Enrolamiento\EnrolamientoError;
use Enrolamiento\ErrorDeApi;
use Enrolamiento\ErrorDeAutenticacion;
use Enrolamiento\ErrorDeConexion;
use Enrolamiento\ErrorDeConfiguracion;
use Enrolamiento\ErrorDeFirma;
use Enrolamiento\ErrorDeFramework;
use Enrolamiento\ErrorDeLimite;
use Enrolamiento\ErrorDeNegocio;
use Enrolamiento\ErrorDeTiempoAgotado;
use Enrolamiento\Interno\ClasificadorDeErrores;
use PHPUnit\Framework\TestCase;

final class ErroresTest extends TestCase
{
    private const OPERACION = 'certificaciones_v1_consultar';
    private const GUIA = 'https://developers.enrolamiento.cl/docs/errores-y-reintentos/';

    /** El texto fijo «HTML con mensaje» de la guía 5. */
    private const HTML_CON_MENSAJE = 'El mensaje del error viene en HTML y no se muestra aquí; la respuesta completa '
        . 'está en el error.';

    /** El texto fijo «HTML de intermediario» de la guía 5. */
    private const HTML_DE_INTERMEDIARIO = 'La API respondió con una página HTML y no con un error de la API; puede '
        . 'venir de un intermediario, como un firewall o un proxy.';

    /**
     * @param array<string,string> $cabeceras
     */
    private static function clasificar(int $status, array $cabeceras, string $cuerpo): ErrorDeApi
    {
        return ClasificadorDeErrores::clasificar(self::OPERACION, $status, $cabeceras, $cuerpo);
    }

    public function testLaJerarquiaEsLaDeLaGuia5(): void
    {
        self::assertTrue(is_subclass_of(EnrolamientoError::class, \RuntimeException::class));
        foreach ([ErrorDeConfiguracion::class, ErrorDeConexion::class, ErrorDeFirma::class, ErrorDeApi::class] as $clase) {
            self::assertSame(EnrolamientoError::class, get_parent_class($clase), $clase);
        }
        $familias = [
            ErrorDeNegocio::class,
            ErrorDeAutenticacion::class,
            ErrorDeLimite::class,
            ErrorDeTiempoAgotado::class,
            ErrorDeFramework::class,
        ];
        foreach ($familias as $clase) {
            self::assertSame(ErrorDeApi::class, get_parent_class($clase), $clase);
        }
    }

    public function testCadaClaseEsUnEnrolamientoError(): void
    {
        $errores = [
            new ErrorDeConfiguracion('Falta la opción «ambiente».'),
            new ErrorDeConexion(self::OPERACION, false),
            new ErrorDeFirma('La firma no corresponde.'),
            new ErrorDeApi(self::OPERACION, 500, null, null, 'x', null, [], 'x'),
            self::clasificar(409, [], ''),
            self::clasificar(401, [], ''),
            self::clasificar(504, [], ''),
            self::clasificar(404, [], '{"Message":"x"}'),
            self::clasificar(500, [], 'x'),
        ];
        foreach ($errores as $error) {
            self::assertInstanceOf(EnrolamientoError::class, $error, $error::class);
        }
    }

    public function test409SinCodigoEsErrorDeLimiteConReintentarEn60000Ms(): void
    {
        $error = self::clasificar(409, [], '');

        self::assertInstanceOf(ErrorDeLimite::class, $error);
        self::assertSame(60000, $error->reintentarEnMs);
        self::assertSame(409, $error->status);
        self::assertNull($error->codigo);
        self::assertSame('Se excedió el número de pedidos permitido.', $error->mensaje);
        self::assertSame(self::GUIA, $error->urlDeAyuda);
        self::assertSame(self::OPERACION, $error->operacion);
    }

    public function test409ConCodigoEsNegocio(): void
    {
        $error = self::clasificar(409, ['X-Codigo-Error' => 'CERT_EN_PROCESO'], 'CERT_EN_PROCESO:Hay un proceso en curso.');

        self::assertInstanceOf(ErrorDeNegocio::class, $error);
        self::assertSame('CERT_EN_PROCESO', $error->codigo);
        self::assertSame('Hay un proceso en curso.', $error->mensaje);
    }

    public function test401EsErrorDeAutenticacion(): void
    {
        $sinCuerpo = self::clasificar(401, [], '');
        $conMessage = self::clasificar(401, [], '{"Message":"Authorization has been denied for this request."}');

        self::assertInstanceOf(ErrorDeAutenticacion::class, $sinCuerpo);
        self::assertSame('La API rechazó las credenciales.', $sinCuerpo->mensaje);
        self::assertInstanceOf(ErrorDeAutenticacion::class, $conMessage);
        self::assertSame('Authorization has been denied for this request.', $conMessage->mensaje);
    }

    public function test504SinCodigoEsTiempoAgotadoYConCodigoEsNegocio(): void
    {
        $sinCodigo = self::clasificar(504, [], '<html>Gateway Timeout</html>');
        $conCodigo = self::clasificar(504, ['X-Codigo-Error' => 'SII_ERROR_CXN'], 'SII_ERROR_CXN:El SII no respondió.');

        self::assertInstanceOf(ErrorDeTiempoAgotado::class, $sinCodigo);
        self::assertSame(
            'La capa de entrada cortó el pedido a los 60 segundos; el pedido puede seguir en curso.',
            $sinCodigo->mensaje,
        );
        self::assertInstanceOf(ErrorDeNegocio::class, $conCodigo);
        self::assertSame('SII_ERROR_CXN', $conCodigo->codigo);
    }

    public function testCodigoEnCabeceraConSubcodigoEnElCuerpo(): void
    {
        $error = self::clasificar(500, ['X-Codigo-Error' => 'CAF_UNKNOWN'], 'CAF_UNKNOWN:SUB:texto');

        self::assertInstanceOf(ErrorDeNegocio::class, $error);
        self::assertSame('CAF_UNKNOWN', $error->codigo);
        self::assertSame('SUB', $error->subcodigo);
        self::assertSame('texto', $error->mensaje);
        self::assertSame(self::GUIA . '#error-CAF_UNKNOWN', $error->urlDeAyuda);
        self::assertSame(self::OPERACION . ' (HTTP 500) CAF_UNKNOWN:SUB: texto', $error->getMessage());
    }

    public function testCodigoEnCabeceraYCuerpoSinElCodigo(): void
    {
        $error = self::clasificar(500, ['X-Codigo-Error' => 'UKN'], 'Error desconocido del SII.');

        self::assertSame('UKN', $error->codigo);
        self::assertNull($error->subcodigo);
        self::assertSame('Error desconocido del SII.', $error->mensaje);
    }

    public function testReintentableSeNormalizaYUnValorDesconocidoEsNull(): void
    {
        $si = self::clasificar(500, ['X-Codigo-Error' => 'SII_ERROR_CXN', 'X-Reintentable' => ' SI '], 'SII_ERROR_CXN:x');
        $talvez = self::clasificar(500, ['X-Codigo-Error' => 'UKN', 'X-Reintentable' => 'talvez'], 'UKN:x');
        $desconocido = self::clasificar(500, ['x-codigo-error' => 'UKN', 'x-reintentable' => 'Desconocido'], 'UKN:x');

        self::assertSame('si', $si->reintentable);
        self::assertNull($talvez->reintentable);
        self::assertSame('desconocido', $desconocido->reintentable);
    }

    public function testJsonConMessageSinCodigoEsErrorDeFramework(): void
    {
        $error = self::clasificar(404, [], '{"Message":"x"}');

        self::assertInstanceOf(ErrorDeFramework::class, $error);
        self::assertNull($error->codigo);
        self::assertSame('x', $error->mensaje);
    }

    public function testJsonSinMessageOMalFormadoEsNegocioSinCodigo(): void
    {
        $sinMessage = self::clasificar(400, [], '{"error":"x"}');
        $messageNoTexto = self::clasificar(400, [], '{"Message":1}');
        $malFormado = self::clasificar(400, [], '{"Message":');

        foreach ([$sinMessage, $messageNoTexto, $malFormado] as $error) {
            self::assertSame(ErrorDeNegocio::class, $error::class);
            self::assertNull($error->codigo);
        }
        self::assertSame('{"error":"x"}', $sinMessage->mensaje);
    }

    public function testCodigoSoloEnElCuerpo(): void
    {
        $sinSub = self::clasificar(500, [], 'RUT_INVALIDO:El RUT no es válido.');
        $conSub = self::clasificar(500, [], "CERT_ERROR:CERT_REVOCADO:El certificado\nfue revocado.");

        self::assertSame('RUT_INVALIDO', $sinSub->codigo);
        self::assertNull($sinSub->subcodigo);
        self::assertSame('El RUT no es válido.', $sinSub->mensaje);
        self::assertSame('CERT_ERROR', $conSub->codigo);
        self::assertSame('CERT_REVOCADO', $conSub->subcodigo);
        self::assertSame("El certificado\nfue revocado.", $conSub->mensaje);
    }

    public function testElRestoEsNegocioSinCodigoConMensajeNuncaVacio(): void
    {
        $texto = self::clasificar(500, [], 'Ocurrió un error.');
        $vacio = self::clasificar(500, [], '');
        $blanco = self::clasificar(500, [], "  \n");

        self::assertSame(ErrorDeNegocio::class, $texto::class);
        self::assertNull($texto->codigo);
        self::assertSame('Ocurrió un error.', $texto->mensaje);
        self::assertSame('La API respondió con un error sin mensaje.', $vacio->mensaje);
        self::assertSame('La API respondió con un error sin mensaje.', $blanco->mensaje);
    }

    public function test403ConHtmlEsNegocioSinCodigoYSinElHtmlEnElMensaje(): void
    {
        $cuerpo = "<html>\n<head><title>403 Forbidden</title></head>\n<body>Request blocked.</body>\n</html>";
        $error = self::clasificar(403, ['Content-Type' => 'text/html'], $cuerpo);

        self::assertSame(ErrorDeNegocio::class, $error::class);
        self::assertNull($error->codigo);
        self::assertNotSame('', trim($error->mensaje));
        self::assertStringNotContainsStringIgnoringCase('<html', $error->mensaje);
        self::assertStringNotContainsStringIgnoringCase('<html', $error->getMessage());
        self::assertSame($cuerpo, $error->cuerpo);
        self::assertSame(self::GUIA, $error->urlDeAyuda);
    }

    public function testHtmlConDoctypeOComoMensajeDeUnCodigoTampocoQuedaEnElMensaje(): void
    {
        $doctype = self::clasificar(502, [], "\n<!DOCTYPE html><html><body>Bad Gateway</body></html>");
        $conCodigo = self::clasificar(500, ['X-Codigo-Error' => 'UKN'], '<html><body>x</body></html>');
        $limite = self::clasificar(409, [], '<html><body>Too many</body></html>');

        foreach ([$doctype, $conCodigo, $limite] as $error) {
            self::assertStringNotContainsStringIgnoringCase('<html', $error->mensaje);
            self::assertNotSame('', trim($error->mensaje));
        }
        self::assertSame('UKN', $conCodigo->codigo);
        self::assertSame('Se excedió el número de pedidos permitido.', $limite->mensaje);
    }

    public function testLaUrlDeAyudaCodificaElCodigo(): void
    {
        $error = self::clasificar(500, ['X-Codigo-Error' => 'COD#1'], 'COD#1:x');

        self::assertSame('COD#1', $error->codigo);
        self::assertSame('x', $error->mensaje);
        self::assertSame(self::GUIA . '#error-COD%231', $error->urlDeAyuda);
    }

    public function testLasCabecerasQuedanEnMinusculasYElCuerpoCompleto(): void
    {
        $error = self::clasificar(500, ['X-Codigo-Error' => 'UKN', 'Content-Type' => 'text/plain'], 'UKN:x');

        self::assertSame(['x-codigo-error' => 'UKN', 'content-type' => 'text/plain'], $error->cabeceras);
        self::assertSame('UKN:x', $error->cuerpo);
    }

    public function testUnCuerpoConUtf8InvalidoNoRompeLaClasificacion(): void
    {
        $error = self::clasificar(500, [], "{\"Message\":\"Pe\xF1alol\xE9n\"}");

        self::assertInstanceOf(ErrorDeFramework::class, $error);
        self::assertSame("Pe\u{FFFD}alol\u{FFFD}n", $error->mensaje);
    }

    public function testHtmlEnEl401DaElMensajeDeCredenciales(): void
    {
        $error = self::clasificar(401, [], '<html><body>401 Unauthorized</body></html>');

        self::assertInstanceOf(ErrorDeAutenticacion::class, $error);
        self::assertSame('La API rechazó las credenciales.', $error->mensaje);
    }

    public function testHtmlEnElMessageDelFrameworkNoQuedaEnElMensajeNiCulpaAUnIntermediario(): void
    {
        $error = self::clasificar(500, [], '{"Message":"<html><body>Server Error</body></html>"}');

        self::assertInstanceOf(ErrorDeFramework::class, $error);
        self::assertStringNotContainsStringIgnoringCase('<html', $error->mensaje);
        self::assertStringNotContainsString('intermediario', $error->mensaje);
        self::assertNotSame('', trim($error->mensaje));
    }

    public function testUnSignoMenorEnUnMensajeConCodigoNoEsHtml(): void
    {
        $error = self::clasificar(400, [], 'CAMPO_INVALIDO:<rut> es obligatorio');

        self::assertSame('CAMPO_INVALIDO', $error->codigo);
        self::assertSame('<rut> es obligatorio', $error->mensaje);
    }

    public function testHtmlConCodigoOEnElMessageDaElTextoFijoHtmlConMensaje(): void
    {
        $errores = [
            'código en cabecera' => self::clasificar(500, ['X-Codigo-Error' => 'UKN'], 'UKN:<html><body>x</body></html>'),
            'código en el cuerpo' => self::clasificar(500, [], 'UKN:<!DOCTYPE html><p>x</p>'),
            'código y subcódigo' => self::clasificar(500, [], 'CERT_ERROR:CERT_REVOCADO:<body>x</body>'),
            'código en cabecera, cuerpo sin él' => self::clasificar(500, ['X-Codigo-Error' => 'UKN'], '<html>x</html>'),
            'Message del framework' => self::clasificar(404, [], '{"Message":"<html><body>Not Found</body></html>"}'),
        ];

        foreach ($errores as $caso => $error) {
            self::assertSame(self::HTML_CON_MENSAJE, $error->mensaje, $caso);
        }
    }

    public function testHtmlSinCodigoDaElTextoFijoDeIntermediario(): void
    {
        $error = self::clasificar(403, [], '<html><body>Request blocked.</body></html>');

        self::assertSame(self::HTML_DE_INTERMEDIARIO, $error->mensaje);
    }

    public function testUnMessageHtmlEnUn401DaElTextoDeCredenciales(): void
    {
        // Review Focus 5: el 401 va antes que el framework, y su texto por omisión manda.
        $error = self::clasificar(401, [], '{"Message":"<html><body>Unauthorized</body></html>"}');

        self::assertInstanceOf(ErrorDeAutenticacion::class, $error);
        self::assertSame('La API rechazó las credenciales.', $error->mensaje);
    }

    public function testHtmlConCodigoUsaUnTextoNeutro(): void
    {
        $enCabecera = self::clasificar(500, ['X-Codigo-Error' => 'UKN'], 'UKN:<html><body>x</body></html>');
        $enCuerpo = self::clasificar(500, [], 'UKN:<!DOCTYPE html><p>x</p>');

        foreach ([$enCabecera, $enCuerpo] as $error) {
            self::assertSame('UKN', $error->codigo);
            self::assertStringNotContainsStringIgnoringCase('<html', $error->mensaje);
            self::assertStringNotContainsStringIgnoringCase('<!doctype', $error->mensaje);
            self::assertStringNotContainsString('intermediario', $error->mensaje);
        }
    }

    public function testBomYBodyOTextoAntesDelMarcadoSonHtml(): void
    {
        $conBom = self::clasificar(403, [], "\xEF\xBB\xBF<body>Request blocked.</body>");
        $conTextoAntes = self::clasificar(403, [], "Error 403\n<body>Request blocked.</body>");

        foreach ([$conBom, $conTextoAntes] as $error) {
            self::assertSame(ErrorDeNegocio::class, $error::class);
            self::assertNull($error->codigo);
            self::assertStringNotContainsStringIgnoringCase('<body', $error->mensaje);
            self::assertStringContainsString('intermediario', $error->mensaje);
        }
    }

    public function testCabecerasRepetidasConOtrasMayusculasNoDivergen(): void
    {
        $cabeceras = [
            'X-Codigo-Error' => 'PRIMERO',
            'x-codigo-error' => 'ULTIMO',
            'X-Reintentable' => 'no',
            'x-reintentable' => 'si',
        ];
        $error = self::clasificar(500, $cabeceras, 'ULTIMO:x');

        self::assertSame('ULTIMO', $error->codigo);
        self::assertSame('si', $error->reintentable);
        self::assertSame(['x-codigo-error' => 'ULTIMO', 'x-reintentable' => 'si'], $error->cabeceras);
        self::assertSame('x', $error->mensaje);
    }

    public function testUnaClaveConNulNoImpideLeerElMessage(): void
    {
        $error = self::clasificar(400, [], '{"\u0000a":1,"Message":"x"}');

        self::assertInstanceOf(ErrorDeFramework::class, $error);
        self::assertSame('x', $error->mensaje);
    }

    public function testElRecorteIncluyeElEspacioDuroYElSaltoDePagina(): void
    {
        $vacio = self::clasificar(500, [], "\u{00A0}\f\x0B ");
        $codigo = self::clasificar(
            500,
            ['X-Codigo-Error' => "\u{00A0}UKN\f", 'X-Reintentable' => "\u{00A0}No\f"],
            'UKN:x',
        );
        $limite = self::clasificar(409, [], "\u{00A0}Demasiados pedidos.\f");
        $conA = self::clasificar(500, [], 'Está mal à');

        self::assertSame('La API respondió con un error sin mensaje.', $vacio->mensaje);
        self::assertSame('UKN', $codigo->codigo);
        self::assertSame('no', $codigo->reintentable);
        self::assertSame('x', $codigo->mensaje);
        self::assertSame('Demasiados pedidos.', $limite->mensaje);
        self::assertSame('Está mal à', $conA->mensaje);
    }

    public function testUnCuerpoQueSoloEsUnBomDaElMensajePorOmision(): void
    {
        $soloBom = self::clasificar(500, [], "\xEF\xBB\xBF");
        $bomYTexto = self::clasificar(500, [], "\xEF\xBB\xBF Ocurrió un error.\xEF\xBB\xBF");
        $limite = self::clasificar(409, [], "\xEF\xBB\xBF");

        self::assertSame('La API respondió con un error sin mensaje.', $soloBom->mensaje);
        self::assertSame("\xEF\xBB\xBF Ocurrió un error.\xEF\xBB\xBF", $bomYTexto->mensaje);
        self::assertSame('Se excedió el número de pedidos permitido.', $limite->mensaje);
    }

    public function testUnaEtiquetaQueSoloEmpiezaComoHtmlNoEsHtml(): void
    {
        $header = self::clasificar(500, [], '<header> falta');
        $bodyguard = self::clasificar(500, [], 'Respuesta del <bodyguard>');

        self::assertSame('<header> falta', $header->mensaje);
        self::assertSame('Respuesta del <bodyguard>', $bodyguard->mensaje);
    }

    public function testUnaEtiquetaHtmlAlFinalDelCuerpoTambienEsHtml(): void
    {
        $alFinal = self::clasificar(500, [], 'Respuesta cortada <html');
        $sola = self::clasificar(500, [], '<body');

        self::assertStringNotContainsString('<html', $alFinal->mensaje);
        self::assertStringNotContainsString('<body', $sola->mensaje);
    }

    public function testRachasLargasDeBlancoSinJitNoDejanPasarTextoCrudo(): void
    {
        // ini_set('pcre.jit', '0') puede no afectar a los patrones que PCRE ya compiló y guardó en su caché (por
        // ejemplo, si otra prueba ya clasificó una respuesta en este proceso): la prueba es fiel sin JIT solo en un
        // proceso nuevo o con pcre.jit=0 desde el arranque.
        $jitAntes = ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        try {
            $espacios = str_repeat(' ', 100000);
            $limite = self::clasificar(409, [], $espacios);
            $conCodigo = self::clasificar(500, [], 'UKN:' . $espacios);
            $html = self::clasificar(500, [], str_repeat("\n", 100000) . '<html><body>x</body></html>');
            $interior = self::clasificar(500, [], 'x' . $espacios . 'y');
        } finally {
            ini_set('pcre.jit', $jitAntes === false ? '1' : $jitAntes);
        }

        self::assertInstanceOf(ErrorDeLimite::class, $limite);
        self::assertSame('Se excedió el número de pedidos permitido.', $limite->mensaje);
        self::assertSame('UKN', $conCodigo->codigo);
        self::assertSame('La API respondió con un error sin mensaje.', $conCodigo->mensaje);
        self::assertNull($html->codigo);
        self::assertStringNotContainsStringIgnoringCase('<html', $html->mensaje);
        self::assertStringContainsString('intermediario', $html->mensaje);
        self::assertSame('x' . $espacios . 'y', $interior->mensaje);
    }

    public function testErrorDeConexionTraeOperacionYTiempoAgotado(): void
    {
        $agotado = new ErrorDeConexion(self::OPERACION, true);
        $red = new ErrorDeConexion(null, false);
        $conDetalle = new ErrorDeConexion(self::OPERACION, false, 'revise los certificados de CA de PHP.');

        self::assertSame(self::OPERACION, $agotado->operacion);
        self::assertTrue($agotado->tiempoAgotado);
        self::assertStringStartsWith(self::OPERACION . ': ', $agotado->getMessage());
        self::assertStringContainsString('tiempo de espera', $agotado->getMessage());
        self::assertNull($red->operacion);
        self::assertFalse($red->tiempoAgotado);
        self::assertNotSame('', $red->getMessage());
        self::assertSame(self::OPERACION . ': revise los certificados de CA de PHP.', $conDetalle->getMessage());
    }

    public function testErrorDeApiNuncaTieneMensajeVacio(): void
    {
        $error = new ErrorDeApi(self::OPERACION, 200, null, null, '  ', null, ['X-A' => 'b'], '');

        self::assertSame('La API respondió con un error sin mensaje.', $error->mensaje);
        self::assertSame(['x-a' => 'b'], $error->cabeceras);
        self::assertSame(self::OPERACION . ' (HTTP 200): La API respondió con un error sin mensaje.', $error->getMessage());
    }
}
