<?php

declare(strict_types=1);

namespace app\tests\Support;

use Yii;

/**
 * Tablas mínimas en la base SQLite de pruebas (runtime/test.db, nunca MariaDB de desarrollo) para las pruebas de modelos.
 */
final class EsquemaPruebas
{
    private const TABLAS = [
        'roles' => 'id_rol INTEGER PRIMARY KEY, nombre TEXT',
        'alumnos_servicio_social' => 'id_alumno INTEGER PRIMARY KEY AUTOINCREMENT, id_usuario INTEGER, nombre TEXT, apellidos TEXT, '
            . 'matricula TEXT, pin TEXT, estado INTEGER DEFAULT 1',
        'edificios' => 'id_edificio INTEGER PRIMARY KEY AUTOINCREMENT, nombre TEXT NOT NULL, descripcion TEXT, ubicacion TEXT, estado INTEGER DEFAULT 1',
        'sanitarios' => 'id_sanitario INTEGER PRIMARY KEY AUTOINCREMENT, id_edificio INTEGER NOT NULL, nombre TEXT NOT NULL, tipo TEXT, '
            . 'ubicacion TEXT, codigo_qr TEXT NOT NULL UNIQUE, estado INTEGER DEFAULT 1',
        'tipos_reporte' => 'id_tipo_reporte INTEGER PRIMARY KEY AUTOINCREMENT, nombre TEXT NOT NULL, categoria TEXT, '
            . "area_responsable TEXT NOT NULL DEFAULT 'intendencia', prioridad TEXT, estado INTEGER DEFAULT 1",
        'categorias_dano' => 'id_categoria_dano INTEGER PRIMARY KEY AUTOINCREMENT, nombre TEXT NOT NULL, descripcion TEXT, orden INTEGER DEFAULT 0, estado INTEGER DEFAULT 1',
        'tipos_dano' => 'id_tipo_dano INTEGER PRIMARY KEY AUTOINCREMENT, id_categoria_dano INTEGER, id_tipo_reporte INTEGER, nombre TEXT NOT NULL, '
            . "descripcion TEXT, prioridad_default TEXT DEFAULT 'normal', orden INTEGER DEFAULT 0, estado INTEGER DEFAULT 1",
        'materiales' => 'id_material INTEGER PRIMARY KEY AUTOINCREMENT, nombre TEXT NOT NULL, descripcion TEXT, imagen TEXT, unidad_medida TEXT, '
            . 'stock_actual REAL DEFAULT 0, stock_minimo REAL DEFAULT 0, costo_unitario REAL, estado INTEGER DEFAULT 1',
        'personal' => 'id_personal INTEGER PRIMARY KEY AUTOINCREMENT, id_usuario INTEGER, tipo_personal TEXT NOT NULL, identificador TEXT NOT NULL, estado INTEGER DEFAULT 1',
        'reportes' => 'id_reporte INTEGER PRIMARY KEY AUTOINCREMENT, id_sanitario INTEGER NOT NULL, id_tipo_reporte INTEGER NOT NULL, '
            . 'id_verificacion INTEGER, id_usuario_reporta INTEGER NOT NULL, fecha_hora_reporte TEXT NOT NULL, descripcion TEXT, '
            . "evidencia_foto TEXT, prioridad TEXT, area_responsable TEXT NOT NULL DEFAULT 'intendencia', origen TEXT NOT NULL DEFAULT 'manual', "
            . "estado TEXT NOT NULL DEFAULT 'Pendiente', fecha_cierre TEXT",
        'historial_reportes' => 'id_historial INTEGER PRIMARY KEY AUTOINCREMENT, id_reporte INTEGER NOT NULL, id_usuario INTEGER, '
            . 'estado_anterior TEXT, estado_nuevo TEXT, fecha_hora TEXT NOT NULL, observaciones TEXT',
        'reportes_danos' => 'id_reporte_dano INTEGER PRIMARY KEY AUTOINCREMENT, id_reporte INTEGER NOT NULL, id_tipo_dano INTEGER, '
            . "ubicacion_especifica TEXT, descripcion TEXT, estado_atencion TEXT NOT NULL DEFAULT 'pendiente'",
    ];

    /** Recrea las tablas indicadas (todas si no se indica ninguna), vacías. */
    public static function crear(string ...$tablas): void
    {
        $db = Yii::$app->db;
        foreach ($tablas === [] ? array_keys(self::TABLAS) : $tablas as $tabla) {
            $db->createCommand("DROP TABLE IF EXISTS $tabla")->execute();
            $db->createCommand("CREATE TABLE $tabla (" . self::TABLAS[$tabla] . ')')->execute();
        }
        $db->getSchema()->refresh();
        self::reiniciarCacheEsquema();
    }

    public static function eliminar(string ...$tablas): void
    {
        $db = Yii::$app->db;
        foreach ($tablas === [] ? array_keys(self::TABLAS) : $tablas as $tabla) {
            $db->createCommand("DROP TABLE IF EXISTS $tabla")->execute();
        }
        $db->getSchema()->refresh();
        self::reiniciarCacheEsquema();
    }

    /** Esquema::tieneColumna() guarda resultados en una caché estática que debe limpiarse al recrear tablas. */
    public static function reiniciarCacheEsquema(): void
    {
        \app\models\Esquema::limpiarCache();
    }
}
