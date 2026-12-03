<?php

declare(strict_types=1);

namespace app\models;

use Yii;

/**
 * Protección del PIN de alumno mediante HMAC-SHA256 con una clave del servidor independiente del código.
 *
 * La clave se lee de la variable de entorno SANITEC_PIN_KEY (mínimo 32 caracteres; no se versiona ni se genera aquí).
 * La búsqueda por hash solo se activa cuando existe la columna pin_hash, la clave está configurada y TODOS los PIN
 * ya tienen su hash; hasta entonces se sigue usando el PIN anterior, que no se elimina.
 */
final class PinAlumno
{
    public const LONGITUD_MINIMA_NUEVO = 6;
    public const LONGITUD_MAXIMA = 10;
    public const VARIABLE_CLAVE = 'SANITEC_PIN_KEY';

    private static ?bool $transicionCompleta = null;

    public static function clave(): ?string
    {
        $clave = getenv(self::VARIABLE_CLAVE);

        return is_string($clave) && strlen($clave) >= 32 ? $clave : null;
    }

    public static function hash(string $pin, ?string $clave = null): ?string
    {
        $clave ??= self::clave();

        return $clave === null ? null : hash_hmac('sha256', $pin, $clave);
    }

    /** Formato aceptado al identificar (los PIN anteriores pueden tener de 4 a 10 dígitos). */
    public static function formatoValido(string $pin): bool
    {
        return (bool) preg_match('/^[0-9]{4,' . self::LONGITUD_MAXIMA . '}$/', $pin);
    }

    /** Hay columna y clave: se puede guardar el hash junto al PIN. */
    public static function disponible(): bool
    {
        return self::clave() !== null && Esquema::tieneColumna('alumnos_servicio_social', 'pin_hash');
    }

    /** Todos los PIN existentes ya tienen hash (requisito para buscar por hash). */
    public static function transicionCompleta(): bool
    {
        if (self::$transicionCompleta === null) {
            self::$transicionCompleta = !AlumnosServicioSocial::find()
                ->where(['and', ['not', ['pin' => null]], ['<>', 'pin', '']])
                ->andWhere(['pin_hash' => null])
                ->exists();
        }

        return self::$transicionCompleta;
    }

    public static function usaHash(): bool
    {
        return self::disponible() && self::transicionCompleta();
    }

    public static function limpiarCache(): void
    {
        self::$transicionCompleta = null;
    }
}
