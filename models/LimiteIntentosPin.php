<?php

declare(strict_types=1);

namespace app\models;

use Yii;

/**
 * Limita los intentos incorrectos de PIN por usuario autenticado.
 * Tras MAX_INTENTOS fallos dentro de VENTANA segundos, bloquea durante BLOQUEO segundos.
 */
final class LimiteIntentosPin
{
    public const MAX_INTENTOS = 5;
    public const VENTANA = 900;
    public const BLOQUEO = 900;

    private static function clave(int $idUsuario): string
    {
        return 'sanitec_pin_intentos_' . $idUsuario;
    }

    /** Segundos restantes de bloqueo (0 si no está bloqueado). */
    public static function segundosBloqueo(int $idUsuario): int
    {
        $dato = Yii::$app->cache->get(self::clave($idUsuario));
        if (!is_array($dato) || empty($dato['bloqueado_hasta'])) {
            return 0;
        }

        return max(0, (int) $dato['bloqueado_hasta'] - time());
    }

    public static function registrarFallo(int $idUsuario): int
    {
        $ahora = time();
        $dato = Yii::$app->cache->get(self::clave($idUsuario));
        if (!is_array($dato) || ($ahora - (int) ($dato['inicio'] ?? 0)) > self::VENTANA) {
            $dato = ['inicio' => $ahora, 'fallos' => 0, 'bloqueado_hasta' => 0];
        }
        $dato['fallos'] = (int) $dato['fallos'] + 1;
        if ($dato['fallos'] >= self::MAX_INTENTOS) {
            $dato['bloqueado_hasta'] = $ahora + self::BLOQUEO;
        }
        Yii::$app->cache->set(self::clave($idUsuario), $dato, self::VENTANA + self::BLOQUEO);

        return max(0, self::MAX_INTENTOS - (int) $dato['fallos']);
    }

    public static function reiniciar(int $idUsuario): void
    {
        Yii::$app->cache->delete(self::clave($idUsuario));
    }

    /**
     * Valida que el PIN corresponda al alumno autenticado. Devuelve null si es correcto o el mensaje de error.
     */
    public static function verificar(AlumnosServicioSocial $alumno, string $pin, int $idUsuario): ?string
    {
        $espera = self::segundosBloqueo($idUsuario);
        if ($espera > 0) {
            return 'Demasiados intentos incorrectos de PIN. Intenta de nuevo en ' . (int) ceil($espera / 60) . ' minuto(s).';
        }
        if ($pin === '') {
            return 'Debes ingresar tu PIN.';
        }
        if (!preg_match('/^[0-9]{4,10}$/', $pin)) {
            return 'El PIN debe ser numérico (4 a 10 dígitos).';
        }
        if ($alumno->pin === null || $alumno->pin === '') {
            return 'Tu cuenta no tiene un PIN asignado. Solicítalo a tu coordinador.';
        }
        if (!hash_equals((string) $alumno->pin, $pin)) {
            $restantes = self::registrarFallo($idUsuario);

            return $restantes > 0
                ? "PIN incorrecto. Te quedan {$restantes} intento(s)."
                : 'PIN incorrecto. Se bloquearon temporalmente los intentos durante ' . (self::BLOQUEO / 60) . ' minutos.';
        }
        self::reiniciar($idUsuario);

        return null;
    }
}
