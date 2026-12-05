<?php

namespace app\models;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Common\Version;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Yii;
use yii\base\InvalidConfigException;
use yii\helpers\Url;

/**
 * Código QR de acceso público a la encuesta de un sanitario.
 *
 * El QR codifica la URL absoluta de la encuesta (`/encuestas/qr?token=…`). La URL base proviene de
 * `params['urlBasePublica']` (variable de entorno SANITEC_PUBLIC_BASE_URL); no se deriva del encabezado Host
 * de la petición, salvo en desarrollo (SANITEC_ENV=dev), donde se usa el host actual como respaldo.
 */
final class QrSanitario
{
    /** URL base pública validada (esquema http/https y host, sin credenciales, consulta ni fragmento), o null. */
    public static function urlBase(): ?string
    {
        $valor = Yii::$app->params['urlBasePublica'] ?? null;
        if (!is_string($valor) || trim($valor) === '') {
            return null;
        }
        $valor = rtrim(trim($valor), '/');
        $partes = parse_url($valor);
        if (
            $partes === false
            || !in_array(strtolower((string) ($partes['scheme'] ?? '')), ['http', 'https'], true)
            || empty($partes['host'])
            || isset($partes['user']) || isset($partes['pass']) || isset($partes['query']) || isset($partes['fragment'])
        ) {
            return null;
        }

        return $valor;
    }

    /** URL absoluta de la encuesta pública para el token, o null si no hay URL base configurada. */
    public static function urlEncuesta(string $token): ?string
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }
        $base = self::urlBase();
        if ($base === null) {
            return YII_ENV === 'dev' ? Url::to(['/encuestas/qr', 'token' => $token], true) : null;
        }

        $ruta = Yii::$app->urlManager->createUrl(['/encuestas/qr', 'token' => $token]);
        try {
            $prefijo = rtrim((string) Yii::$app->urlManager->getBaseUrl(), '/');
        } catch (InvalidConfigException $e) {
            $prefijo = '';
        }
        // la URL base ya incluye la ruta de la aplicación
        if ($prefijo !== '' && strpos($ruta, $prefijo . '/') === 0) {
            $ruta = substr($ruta, strlen($prefijo));
        }

        return $base . $ruta;
    }

    public static function pngDisponible(): bool
    {
        return extension_loaded('gd');
    }

    /** SVG del QR (no requiere GD). */
    public static function svg(string $url): string
    {
        return (string) (new QRCode(self::opciones(QRMarkupSVG::class)))->render($url);
    }

    /** PNG binario del QR; requiere la extensión GD. */
    public static function png(string $url): string
    {
        if (!self::pngDisponible()) {
            throw new \RuntimeException('La extensión GD no está habilitada.');
        }

        return (string) (new QRCode(self::opciones(QRGdImagePNG::class, ['scale' => 8])))->render($url);
    }

    private static function opciones(string $salida, array $extra = []): QROptions
    {
        return new QROptions($extra + [
            'version' => Version::AUTO,
            'eccLevel' => EccLevel::M,
            'outputInterface' => $salida,
            'outputBase64' => false,
        ]);
    }
}
