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
        'user' => 'id INTEGER PRIMARY KEY AUTOINCREMENT, id_rol INTEGER, username TEXT, status INTEGER, password_hash TEXT',
        'usuarios' => 'id_usuario INTEGER PRIMARY KEY AUTOINCREMENT, id_rol INTEGER NOT NULL, nombre TEXT NOT NULL, apellidos TEXT NOT NULL, '
            . 'correo TEXT NOT NULL, contrasena TEXT NOT NULL, telefono TEXT, estado INTEGER DEFAULT 1',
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
        'horarios_servicio_social' => 'id_horario_ss INTEGER PRIMARY KEY AUTOINCREMENT, dia_semana TEXT, hora_inicio TEXT, hora_fin TEXT, estado INTEGER DEFAULT 1',
        'rondas_programadas' => 'id_ronda INTEGER PRIMARY KEY AUTOINCREMENT, id_sanitario INTEGER NOT NULL, id_horario_ss INTEGER NOT NULL, '
            . 'fecha_programada TEXT NOT NULL, hora_programada TEXT NOT NULL, estado TEXT NOT NULL DEFAULT \'Pendiente\'',
        'verificaciones' => 'id_verificacion INTEGER PRIMARY KEY AUTOINCREMENT, id_ronda INTEGER NOT NULL, fecha_hora_inicio TEXT',
        'evaluaciones_satisfaccion' => 'id_evaluacion INTEGER PRIMARY KEY AUTOINCREMENT, id_sanitario INTEGER NOT NULL, fecha_hora TEXT NOT NULL, '
            . 'calificacion_general INTEGER, version_encuesta INTEGER NOT NULL DEFAULT 1',
        'preguntas_satisfaccion' => 'id_pregunta INTEGER PRIMARY KEY AUTOINCREMENT, pregunta TEXT NOT NULL, clave TEXT, version_encuesta INTEGER NOT NULL DEFAULT 1, '
            . 'tipo_respuesta TEXT, estado INTEGER DEFAULT 1',
        'respuestas_satisfaccion' => 'id_respuesta INTEGER PRIMARY KEY AUTOINCREMENT, id_evaluacion INTEGER NOT NULL, id_pregunta INTEGER NOT NULL, '
            . 'id_opcion INTEGER, valor_numerico INTEGER, aplica INTEGER NOT NULL DEFAULT 1',
        'opciones_satisfaccion' => 'id_opcion INTEGER PRIMARY KEY AUTOINCREMENT, id_pregunta INTEGER NOT NULL, texto TEXT NOT NULL, valor INTEGER, estado INTEGER DEFAULT 1',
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
