<?php

declare(strict_types=1);

namespace app\models;

use Yii;

/**
 * Protecciones proporcionadas contra envíos anónimos abusivos: no piden datos personales ni bloquean el uso normal.
 *  - Campo trampa (honeypot) que las personas no ven.
 *  - Tiempo mínimo de llenado (una encuesta completa tarda más que unos segundos).
 *  - Un formulario válido para un solo envío (nonce de un solo uso ligado a la sesión).
 *  - Límite por IP (almacenada solo como huella) y sanitario, y límite general por IP.
 */
final class AbusoEncuesta
{
    public const MIN_SEGUNDOS = 4;
    public const MAX_SEGUNDOS = 21600;
    public const LIMITE_POR_SANITARIO = 3;
    public const VENTANA_SANITARIO = 600;
    public const LIMITE_GENERAL = 30;
    public const VENTANA_GENERAL = 3600;
    private const CLAVE_SESION = 'encuesta_nonces';

    /** Genera el token del formulario (tiempo firmado + nonce de un solo uso). */
    public static function emitirToken(): string
    {
        $nonce = Yii::$app->security->generateRandomString(16);
        $session = Yii::$app->session;
        $vigentes = (array) $session->get(self::CLAVE_SESION, []);
        $vigentes[$nonce] = time();
        // se conservan pocos formularios abiertos por sesión
        arsort($vigentes);
        $session->set(self::CLAVE_SESION, array_slice($vigentes, 0, 5, true));

        return Yii::$app->security->hashData($nonce . '|' . time(), self::llave());
    }

    /** @return string|null mensaje de rechazo, o null si el envío es legítimo */
    public static function validarEnvio(?string $token, ?string $trampa, int $idSanitario, string $ip, ?int $ahora = null): ?string
    {
        if ($trampa !== null && trim($trampa) !== '') {
            return 'No se pudo procesar la encuesta.';
        }

        $datos = is_string($token) && $token !== '' ? Yii::$app->security->validateData($token, self::llave()) : false;
        $partes = $datos === false ? [] : explode('|', (string) $datos);
        if (count($partes) !== 2) {
            return 'El formulario expiró. Vuelve a escanear el código QR.';
        }
        [$nonce, $emitido] = $partes;
        $ahora ??= time();
        $transcurrido = $ahora - (int) $emitido;
        if ($transcurrido < self::MIN_SEGUNDOS) {
            return 'Revisa tus respuestas e inténtalo de nuevo en unos segundos.';
        }
        if ($transcurrido > self::MAX_SEGUNDOS) {
            return 'El formulario expiró. Vuelve a abrir la encuesta.';
        }

        $vigentes = (array) Yii::$app->session->get(self::CLAVE_SESION, []);
        if (!isset($vigentes[$nonce])) {
            return 'Esta encuesta ya fue enviada. ¡Gracias por participar!';
        }

        return self::limitar($idSanitario, $ip, $ahora);
    }

    /** Invalida el formulario tras guardar para evitar duplicados accidentales. */
    public static function consumir(string $token): void
    {
        $datos = Yii::$app->security->validateData($token, self::llave());
        if ($datos === false) {
            return;
        }
        $nonce = explode('|', (string) $datos)[0];
        $session = Yii::$app->session;
        $vigentes = (array) $session->get(self::CLAVE_SESION, []);
        unset($vigentes[$nonce]);
        $session->set(self::CLAVE_SESION, $vigentes);
    }

    /** Cuenta un envío aceptado para los límites por IP. */
    public static function registrar(int $idSanitario, string $ip, ?int $ahora = null): void
    {
        $ahora ??= time();
        foreach ([
            ['san', $idSanitario . '|' . $ip, self::VENTANA_SANITARIO],
            ['gen', $ip, self::VENTANA_GENERAL],
        ] as [$tipo, $clave, $ventana]) {
            $cache = Yii::$app->cache;
            $llave = self::llaveCache($tipo, $clave);
            $marcas = self::marcasVigentes((array) $cache->get($llave), $ahora, $ventana);
            $marcas[] = $ahora;
            $cache->set($llave, $marcas, $ventana);
        }
    }

    private static function limitar(int $idSanitario, string $ip, int $ahora): ?string
    {
        $cache = Yii::$app->cache;
        $porSanitario = self::marcasVigentes((array) $cache->get(self::llaveCache('san', $idSanitario . '|' . $ip)), $ahora, self::VENTANA_SANITARIO);
        if (count($porSanitario) >= self::LIMITE_POR_SANITARIO) {
            return 'Ya recibimos varias encuestas de este sanitario desde tu conexión. Intenta de nuevo en unos minutos.';
        }
        $general = self::marcasVigentes((array) $cache->get(self::llaveCache('gen', $ip)), $ahora, self::VENTANA_GENERAL);
        if (count($general) >= self::LIMITE_GENERAL) {
            return 'Se alcanzó el límite de encuestas por hora desde tu conexión. Intenta más tarde.';
        }

        return null;
    }

    /** @param int[] $marcas */
    public static function marcasVigentes(array $marcas, int $ahora, int $ventana): array
    {
        return array_values(array_filter($marcas, static fn ($m) => is_int($m) && $ahora - $m < $ventana));
    }

    private static function llaveCache(string $tipo, string $clave): string
    {
        return 'encuesta_' . $tipo . '_' . hash_hmac('sha256', $clave, self::llave());
    }

    private static function llave(): string
    {
        return (string) Yii::$app->request->cookieValidationKey;
    }
}
