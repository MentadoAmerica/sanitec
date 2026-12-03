<?php

declare(strict_types=1);

namespace app\models;

use Yii;

/**
 * Identificación de un alumno mediante su PIN con límites de intentos pensados para una cuenta compartida.
 *
 * Los fallos se cuentan en tres ámbitos independientes (caché), para que un solo dispositivo no bloquee de inmediato
 * a toda la cuenta y, aun así, no se pueda adivinar un PIN sin freno:
 *  - sesión: pocos intentos por navegador;
 *  - IP + cuenta: más holgado, por si varios dispositivos comparten la IP del plantel;
 *  - global de la cuenta: tope alto contra ataques distribuidos.
 * El PIN nunca se registra ni se guarda; los mensajes no distinguen PIN inexistentes de alumnos inactivos.
 */
final class LimiteIntentosPin
{
    public const VENTANA = 900;
    public const LIMITES = [
        'sesion' => ['max' => 5, 'bloqueo' => 600],
        'ip' => ['max' => 20, 'bloqueo' => 600],
        'global' => ['max' => 100, 'bloqueo' => 300],
    ];
    public const MENSAJE_INVALIDO = 'PIN no válido. Verifica e inténtalo de nuevo.';

    /** @return array{sesion: string, ip: string, global: string} */
    private static function claves(int $idUsuario, ?array $contexto): array
    {
        $sesion = $contexto['sesion'] ?? (Yii::$app->has('session') ? (string) Yii::$app->session->getId() : '');
        $ip = $contexto['ip'] ?? (string) Yii::$app->request->getUserIP();

        return [
            'sesion' => 'sanitec_pin_s_' . $idUsuario . '_' . sha1($sesion),
            'ip' => 'sanitec_pin_i_' . $idUsuario . '_' . sha1($ip),
            'global' => 'sanitec_pin_g_' . $idUsuario,
        ];
    }

    /** Segundos restantes del bloqueo más largo aplicable (0 si no hay bloqueo). */
    public static function segundosBloqueo(int $idUsuario, ?array $contexto = null): int
    {
        $espera = 0;
        foreach (self::claves($idUsuario, $contexto) as $clave) {
            $dato = Yii::$app->cache->get($clave);
            if (is_array($dato) && !empty($dato['bloqueado_hasta'])) {
                $espera = max($espera, (int) $dato['bloqueado_hasta'] - time());
            }
        }

        return max(0, $espera);
    }

    public static function mensajeBloqueo(int $idUsuario, ?array $contexto = null): ?string
    {
        $espera = self::segundosBloqueo($idUsuario, $contexto);

        return $espera > 0
            ? 'Demasiados intentos de PIN. Intenta de nuevo en ' . (int) ceil($espera / 60) . ' minuto(s).'
            : null;
    }

    /** Registra un fallo en los tres ámbitos y devuelve los intentos restantes de la sesión. */
    public static function registrarFallo(int $idUsuario, ?array $contexto = null): int
    {
        $ahora = time();
        $restantes = 0;
        foreach (self::claves($idUsuario, $contexto) as $ambito => $clave) {
            $limite = self::LIMITES[$ambito];
            $dato = Yii::$app->cache->get($clave);
            if (!is_array($dato) || ($ahora - (int) ($dato['inicio'] ?? 0)) > self::VENTANA) {
                $dato = ['inicio' => $ahora, 'fallos' => 0, 'bloqueado_hasta' => 0];
            }
            $dato['fallos'] = (int) $dato['fallos'] + 1;
            if ($dato['fallos'] >= $limite['max']) {
                $dato['bloqueado_hasta'] = $ahora + $limite['bloqueo'];
                $dato['fallos'] = 0;
            }
            Yii::$app->cache->set($clave, $dato, self::VENTANA + $limite['bloqueo']);
            if ($ambito === 'sesion') {
                $restantes = max(0, $limite['max'] - (int) $dato['fallos']);
            }
        }

        return $restantes;
    }

    /** Un PIN correcto reinicia solo el contador de la sesión. */
    public static function reiniciarSesion(int $idUsuario, ?array $contexto = null): void
    {
        Yii::$app->cache->delete(self::claves($idUsuario, $contexto)['sesion']);
    }

    /**
     * Identifica al alumno activo que corresponde al PIN.
     *
     * @param int|null $idAlumnoEsperado si se indica, el PIN debe ser del alumno responsable (retomar un especial)
     * @return array{alumno: ?AlumnosServicioSocial, error: ?string}
     */
    public static function identificar(string $pin, int $idUsuario, ?array $contexto = null, ?int $idAlumnoEsperado = null): array
    {
        $bloqueo = self::mensajeBloqueo($idUsuario, $contexto);
        if ($bloqueo !== null) {
            return ['alumno' => null, 'error' => $bloqueo];
        }
        if ($pin === '') {
            return ['alumno' => null, 'error' => 'Debes ingresar tu PIN.'];
        }
        if (!PinAlumno::formatoValido($pin)) {
            return ['alumno' => null, 'error' => 'El PIN debe ser numérico (4 a 10 dígitos).'];
        }

        $alumno = AlumnosServicioSocial::findByPin($pin);
        if ($alumno === null || ($idAlumnoEsperado !== null && (int) $alumno->id_alumno !== $idAlumnoEsperado)) {
            $restantes = self::registrarFallo($idUsuario, $contexto);
            $bloqueo = self::mensajeBloqueo($idUsuario, $contexto);

            return ['alumno' => null, 'error' => $bloqueo !== null
                ? self::MENSAJE_INVALIDO . ' ' . $bloqueo
                : self::MENSAJE_INVALIDO . " Intentos restantes: {$restantes}."];
        }
        self::reiniciarSesion($idUsuario, $contexto);

        return ['alumno' => $alumno, 'error' => null];
    }
}
