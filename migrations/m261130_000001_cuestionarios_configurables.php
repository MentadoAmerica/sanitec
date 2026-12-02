<?php

use yii\db\Migration;
use yii\db\Query;

/**
 * Cuestionario general configurable:
 *  - secciones_verificacion (conserva A. Limpieza, B. Abastecimiento, C. Funcionamiento y mantenimiento)
 *  - preguntas_verificacion: id_seccion, clave_funcion, respuestas_especial_json
 *  - respuestas_verificacion.respuesta_texto (copia del texto de la opción al responder)
 *  - verificaciones: estado_especial, fecha_hora_fin_especial y unicidad por ronda
 *  - disparadores respuestas_reporte_json: de nombres a ids estables de tipos_reporte
 *  - identifica (o crea) la pregunta final de control de daños especiales
 *
 * No elimina datos. Es idempotente: comprueba cada objeto antes de crearlo.
 */
class m261130_000001_cuestionarios_configurables extends Migration
{
    private const CLAVE_CONTROL = 'control_danos_especiales';

    public function safeUp()
    {
        $this->crearSecciones();
        $this->ampliarPreguntas();
        $this->ampliarRespuestas();
        $this->ampliarVerificaciones();
        $this->convertirDisparadoresAIds();
        $this->configurarPreguntaControl();
    }

    public function safeDown()
    {
        // revierte los disparadores a nombres para el código anterior
        foreach ((new Query())->from('{{%preguntas_verificacion}}')->all($this->db) as $p) {
            $triggers = json_decode((string) $p['respuestas_reporte_json'], true);
            if (!is_array($triggers)) {
                continue;
            }
            $nuevo = [];
            foreach ($triggers as $clave => $lista) {
                foreach ((array) $lista as $ref) {
                    if (is_int($ref) || ctype_digit((string) $ref)) {
                        $nombre = (new Query())->select('nombre')->from('{{%tipos_reporte}}')
                            ->where(['id_tipo_reporte' => (int) $ref])->scalar($this->db);
                        $nuevo[(string) $clave][] = $nombre !== false ? $nombre : (string) $ref;
                    } else {
                        $nuevo[(string) $clave][] = (string) $ref;
                    }
                }
            }
            $this->update('{{%preguntas_verificacion}}',
                ['respuestas_reporte_json' => json_encode((object) $nuevo, JSON_UNESCAPED_UNICODE)],
                ['id_pregunta' => $p['id_pregunta']]);
        }

        $tablaVerif = $this->db->getTableSchema('{{%verificaciones}}', true);
        if (isset($this->db->getSchema()->findUniqueIndexes($tablaVerif)['uk_verificaciones_ronda'])) {
            $this->dropIndex('uk_verificaciones_ronda', '{{%verificaciones}}');
        }
        foreach (['fecha_hora_fin_especial', 'estado_especial'] as $col) {
            if ($tablaVerif->getColumn($col) !== null) {
                $this->dropColumn('{{%verificaciones}}', $col);
            }
        }
        if ($this->db->getTableSchema('{{%respuestas_verificacion}}', true)->getColumn('respuesta_texto') !== null) {
            $this->dropColumn('{{%respuestas_verificacion}}', 'respuesta_texto');
        }
        $tablaPreg = $this->db->getTableSchema('{{%preguntas_verificacion}}', true);
        if ($tablaPreg->getColumn('id_seccion') !== null) {
            $this->dropForeignKey('fk_preguntas_seccion', '{{%preguntas_verificacion}}');
            $this->dropColumn('{{%preguntas_verificacion}}', 'id_seccion');
        }
        foreach (['respuestas_especial_json', 'clave_funcion'] as $col) {
            if ($tablaPreg->getColumn($col) !== null) {
                $this->dropColumn('{{%preguntas_verificacion}}', $col);
            }
        }
        if ($this->db->getTableSchema('{{%secciones_verificacion}}', true) !== null) {
            $this->dropTable('{{%secciones_verificacion}}');
        }
    }

    private function crearSecciones(): void
    {
        if ($this->db->getTableSchema('{{%secciones_verificacion}}', true) === null) {
            $this->createTable('{{%secciones_verificacion}}', [
                'id_seccion' => $this->primaryKey(),
                'clave' => $this->string(50)->notNull(),
                'nombre' => $this->string(150)->notNull(),
                'descripcion' => $this->text()->null(),
                'orden' => $this->integer()->notNull()->defaultValue(0),
                'estado' => $this->tinyInteger(1)->notNull()->defaultValue(1),
            ], 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB');
            $this->createIndex('uk_secciones_clave', '{{%secciones_verificacion}}', 'clave', true);
        }

        $base = [
            ['limpieza', 'Limpieza y condiciones', 1],
            ['abastecimiento', 'Abastecimiento', 2],
            ['mantenimiento', 'Funcionamiento y mantenimiento', 3],
        ];
        foreach ($base as [$clave, $nombre, $orden]) {
            $existe = (new Query())->from('{{%secciones_verificacion}}')->where(['clave' => $clave])->exists($this->db);
            if (!$existe) {
                $this->insert('{{%secciones_verificacion}}', [
                    'clave' => $clave, 'nombre' => $nombre, 'orden' => $orden, 'estado' => 1,
                ]);
            }
        }
    }

    private function ampliarPreguntas(): void
    {
        $tabla = $this->db->getTableSchema('{{%preguntas_verificacion}}', true);
        if ($tabla->getColumn('id_seccion') === null) {
            $this->addColumn('{{%preguntas_verificacion}}', 'id_seccion', $this->integer()->null()->after('categoria'));
            $this->addForeignKey('fk_preguntas_seccion', '{{%preguntas_verificacion}}', 'id_seccion',
                '{{%secciones_verificacion}}', 'id_seccion', 'RESTRICT', 'CASCADE');
        }
        if ($tabla->getColumn('clave_funcion') === null) {
            $this->addColumn('{{%preguntas_verificacion}}', 'clave_funcion', $this->string(50)->null()->after('id_seccion'));
            $this->createIndex('uk_preguntas_clave_funcion', '{{%preguntas_verificacion}}', 'clave_funcion', true);
        }
        if ($tabla->getColumn('respuestas_especial_json') === null) {
            $this->addColumn('{{%preguntas_verificacion}}', 'respuestas_especial_json', $this->text()->null()->after('respuestas_reporte_json'));
        }

        // asigna la sección según la categoría existente (sin modificar la categoría)
        $secciones = (new Query())->select(['id_seccion', 'clave'])->from('{{%secciones_verificacion}}')->all($this->db);
        $porClave = [];
        foreach ($secciones as $s) {
            $porClave[$s['clave']] = (int) $s['id_seccion'];
        }
        foreach ((new Query())->select(['id_pregunta', 'categoria'])->from('{{%preguntas_verificacion}}')
            ->where(['id_seccion' => null])->all($this->db) as $p) {
            $clave = $p['categoria'] ?: 'limpieza';
            $id = $porClave[$clave] ?? $porClave['limpieza'];
            $this->update('{{%preguntas_verificacion}}', ['id_seccion' => $id], ['id_pregunta' => $p['id_pregunta']]);
        }
    }

    private function ampliarRespuestas(): void
    {
        $tabla = $this->db->getTableSchema('{{%respuestas_verificacion}}', true);
        if ($tabla->getColumn('respuesta_texto') === null) {
            $this->addColumn('{{%respuestas_verificacion}}', 'respuesta_texto', $this->string(255)->null()->after('respuesta'));
        }

        // conserva el significado histórico: copia el texto vigente de cada opción ya respondida
        $preguntas = (new Query())->select(['id_pregunta', 'opciones_json'])->from('{{%preguntas_verificacion}}')->all($this->db);
        foreach ($preguntas as $p) {
            $opciones = json_decode((string) $p['opciones_json'], true);
            if (!is_array($opciones)) {
                continue;
            }
            foreach ($opciones as $clave => $texto) {
                $this->update('{{%respuestas_verificacion}}',
                    ['respuesta_texto' => mb_substr((string) $texto, 0, 255)],
                    ['id_pregunta' => $p['id_pregunta'], 'respuesta' => (string) $clave, 'respuesta_texto' => null]);
            }
        }
    }

    private function ampliarVerificaciones(): void
    {
        $tabla = $this->db->getTableSchema('{{%verificaciones}}', true);
        if ($tabla->getColumn('estado_especial') === null) {
            // null = verificación anterior a esta función; sin_danos | pendiente | completado
            $this->addColumn('{{%verificaciones}}', 'estado_especial', $this->string(20)->null()->after('resultado_general'));
        }
        if ($tabla->getColumn('fecha_hora_fin_especial') === null) {
            $this->addColumn('{{%verificaciones}}', 'fecha_hora_fin_especial', $this->dateTime()->null()->after('estado_especial'));
        }

        // una sola verificación por ronda (solo si los datos actuales ya lo cumplen)
        $tabla = $this->db->getTableSchema('{{%verificaciones}}', true);
        $unicos = $this->db->getSchema()->findUniqueIndexes($tabla);
        if (!isset($unicos['uk_verificaciones_ronda'])) {
            $duplicadas = (new Query())->select('id_ronda')->from('{{%verificaciones}}')
                ->groupBy('id_ronda')->having('COUNT(*) > 1')->exists($this->db);
            if (!$duplicadas) {
                $this->createIndex('uk_verificaciones_ronda', '{{%verificaciones}}', 'id_ronda', true);
            } else {
                echo "    > Aviso: existen rondas con más de una verificación; no se creó el índice único.\n";
            }
        }
    }

    private function convertirDisparadoresAIds(): void
    {
        $tipos = [];
        foreach ((new Query())->select(['id_tipo_reporte', 'nombre'])->from('{{%tipos_reporte}}')->all($this->db) as $t) {
            $tipos[$t['nombre']] = (int) $t['id_tipo_reporte'];
        }
        foreach ((new Query())->select(['id_pregunta', 'respuestas_reporte_json'])->from('{{%preguntas_verificacion}}')->all($this->db) as $p) {
            $triggers = json_decode((string) $p['respuestas_reporte_json'], true);
            if (!is_array($triggers) || $triggers === []) {
                continue;
            }
            $nuevo = [];
            $cambio = false;
            foreach ($triggers as $clave => $lista) {
                foreach ((array) $lista as $ref) {
                    if (is_int($ref)) {
                        $nuevo[(string) $clave][] = $ref;
                    } elseif (ctype_digit((string) $ref)) {
                        $nuevo[(string) $clave][] = (int) $ref;
                        $cambio = true;
                    } elseif (isset($tipos[(string) $ref])) {
                        $nuevo[(string) $clave][] = $tipos[(string) $ref];
                        $cambio = true;
                    } else {
                        // nombre sin tipo equivalente: se conserva para no perder la configuración
                        $nuevo[(string) $clave][] = (string) $ref;
                    }
                }
            }
            if ($cambio) {
                $this->update('{{%preguntas_verificacion}}',
                    ['respuestas_reporte_json' => json_encode((object) $nuevo, JSON_UNESCAPED_UNICODE)],
                    ['id_pregunta' => $p['id_pregunta']]);
            }
        }
    }

    private function configurarPreguntaControl(): void
    {
        $yaExiste = (new Query())->from('{{%preguntas_verificacion}}')
            ->where(['clave_funcion' => self::CLAVE_CONTROL])->exists($this->db);
        if ($yaExiste) {
            return;
        }

        // identificación única (solo en esta migración) de la pregunta equivalente existente
        $candidatas = (new Query())->from('{{%preguntas_verificacion}}')
            ->where(['like', 'pregunta', 'otro daño'])
            ->orWhere(['like', 'pregunta', 'otro dano'])
            ->all($this->db);
        foreach ($candidatas as $p) {
            $opciones = json_decode((string) $p['opciones_json'], true);
            if (!is_array($opciones)) {
                continue;
            }
            $claveSi = null;
            foreach ($opciones as $clave => $texto) {
                $t = mb_strtolower(trim((string) $texto), 'UTF-8');
                if ($t === 'sí' || $t === 'si') {
                    $claveSi = (string) $clave;
                }
            }
            if ($claveSi !== null) {
                $this->update('{{%preguntas_verificacion}}', [
                    'clave_funcion' => self::CLAVE_CONTROL,
                    'respuestas_especial_json' => json_encode([$claveSi]),
                    'obligatoria' => 1,
                ], ['id_pregunta' => $p['id_pregunta']]);
                echo "    > Pregunta de control reutilizada: #{$p['id_pregunta']}\n";
                return;
            }
        }

        $idSeccion = (new Query())->select('id_seccion')->from('{{%secciones_verificacion}}')
            ->where(['clave' => 'mantenimiento'])->scalar($this->db);
        $orden = (int) (new Query())->from('{{%preguntas_verificacion}}')->max('orden', $this->db) + 1;
        $this->insert('{{%preguntas_verificacion}}', [
            'pregunta' => '¿Encontraste otro daño o problema que requiera atención especial?',
            'categoria' => 'mantenimiento',
            'id_seccion' => $idSeccion ?: null,
            'clave_funcion' => self::CLAVE_CONTROL,
            'opciones_json' => json_encode(['1' => 'No', '2' => 'Sí'], JSON_UNESCAPED_UNICODE),
            'respuestas_reporte_json' => '[]',
            'respuestas_especial_json' => json_encode(['2']),
            'orden' => $orden,
            'obligatoria' => 1,
            'estado' => 1,
        ]);
        echo "    > Pregunta de control creada.\n";
    }
}
