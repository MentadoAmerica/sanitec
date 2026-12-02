<?php

declare(strict_types=1);

namespace app\models;

use Yii;

/**
 * Detecta si las migraciones de cuestionarios configurables y reportes especiales ya fueron aplicadas.
 * Permite que el código nuevo conviva con una base aún no migrada sin romper la aplicación.
 */
final class Esquema
{
    /** @var array<string, bool> */
    private static array $cache = [];

    public static function tieneColumna(string $tabla, string $columna): bool
    {
        $clave = $tabla . '.' . $columna;
        if (!array_key_exists($clave, self::$cache)) {
            $schema = Yii::$app->db->getTableSchema($tabla, true);
            self::$cache[$clave] = $schema !== null && $schema->getColumn($columna) !== null;
        }

        return self::$cache[$clave];
    }

    public static function tieneTabla(string $tabla): bool
    {
        $clave = $tabla . '.*';
        if (!array_key_exists($clave, self::$cache)) {
            self::$cache[$clave] = Yii::$app->db->getTableSchema($tabla, true) !== null;
        }

        return self::$cache[$clave];
    }

    /** Migración m261130_000001_cuestionarios_configurables aplicada. */
    public static function cuestionarioConfigurable(): bool
    {
        return self::tieneTabla('secciones_verificacion')
            && self::tieneColumna('preguntas_verificacion', 'clave_funcion')
            && self::tieneColumna('verificaciones', 'estado_especial');
    }

    /** Migración m261130_000002_reportes_especiales aplicada. */
    public static function reportesEspeciales(): bool
    {
        return self::tieneTabla('evidencias_fotograficas')
            && self::tieneTabla('observaciones_reporte')
            && self::tieneColumna('reportes_danos', 'estado_atencion');
    }

    /** Flujo completo de dos cuestionarios disponible. */
    public static function flujoEspecial(): bool
    {
        return self::cuestionarioConfigurable() && self::reportesEspeciales();
    }

    /** Migración m261202_000001_encuesta_satisfaccion_v2 aplicada. */
    public static function encuestaV2(): bool
    {
        return self::tieneTabla('opciones_satisfaccion')
            && self::tieneColumna('preguntas_satisfaccion', 'tipo_respuesta')
            && self::tieneColumna('respuestas_satisfaccion', 'id_opcion')
            && self::tieneColumna('evaluaciones_satisfaccion', 'version_encuesta');
    }

    public static function limpiarCache(): void
    {
        self::$cache = [];
    }
}
