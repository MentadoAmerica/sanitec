<?php

use yii\db\Migration;
use yii\db\Query;

/**
 * Nueva encuesta pública de satisfacción (versión 2).
 *
 *  - preguntas_satisfaccion: clave estable, tipo_respuesta, obligatoria, orden, version_encuesta y condición de visibilidad
 *  - categorias_opciones_satisfaccion y opciones_satisfaccion: opciones con identificador estable
 *  - respuestas_satisfaccion: id_opcion, valor_numerico, texto_libre y aplica (no aplicable por condición)
 *  - evaluaciones_satisfaccion.version_encuesta
 *  - configuración inicial de las cinco preguntas; las 15 preguntas anteriores se conservan como inactivas (versión 1)
 *
 * No elimina preguntas, evaluaciones ni respuestas. Compatible con MariaDB 10.x.
 */
class m261202_000001_encuesta_satisfaccion_v2 extends Migration
{
    private const VERSION_NUEVA = 2;

    public function safeUp()
    {
        $this->ampliarPreguntas();
        $this->crearCategoriasYOpciones();
        $this->ampliarRespuestas();
        $this->ampliarEvaluaciones();
        $this->configurarEncuesta();
    }

    public function safeDown()
    {
        $nuevas = (new Query())->from('{{%evaluaciones_satisfaccion}}')
            ->where(['version_encuesta' => self::VERSION_NUEVA])->exists($this->db);
        if ($nuevas) {
            echo "No se revierte: existen encuestas recibidas con la versión nueva y se perderían sus respuestas.\n";

            return false;
        }

        $this->update('{{%preguntas_satisfaccion}}', ['estado' => 1], ['version_encuesta' => 1]);
        $this->delete('{{%respuestas_satisfaccion}}', ['not', ['id_opcion' => null]]);
        $this->dropForeignKey('fk_rs_opcion', '{{%respuestas_satisfaccion}}');
        // el índice único anterior debe existir antes de quitar el nuevo (la llave foránea de evaluación lo necesita)
        $this->createIndex('uk_resp_sat_pregunta', '{{%respuestas_satisfaccion}}', ['id_evaluacion', 'id_pregunta'], true);
        $this->dropIndex('uk_resp_sat_opcion', '{{%respuestas_satisfaccion}}');
        foreach (['aplica', 'texto_libre', 'valor_numerico', 'id_opcion'] as $col) {
            $this->dropColumn('{{%respuestas_satisfaccion}}', $col);
        }
        $this->dropIndex('idx_eval_version_fecha', '{{%evaluaciones_satisfaccion}}');
        $this->dropColumn('{{%evaluaciones_satisfaccion}}', 'version_encuesta');

        $this->dropTable('{{%opciones_satisfaccion}}');
        $this->dropTable('{{%categorias_opciones_satisfaccion}}');
        $this->dropForeignKey('fk_preguntas_sat_condicion', '{{%preguntas_satisfaccion}}');
        $this->delete('{{%preguntas_satisfaccion}}', ['version_encuesta' => self::VERSION_NUEVA]);
        $this->dropIndex('uk_preguntas_sat_clave', '{{%preguntas_satisfaccion}}');
        foreach (['condicion_opciones_json', 'condicion_operador', 'condicion_origen_id', 'version_encuesta', 'orden', 'obligatoria', 'tipo_respuesta', 'clave'] as $col) {
            $this->dropColumn('{{%preguntas_satisfaccion}}', $col);
        }

        return true;
    }

    private function ampliarPreguntas(): void
    {
        $t = '{{%preguntas_satisfaccion}}';
        $this->addColumn($t, 'clave', $this->string(60)->null()->after('id_pregunta'));
        $this->addColumn($t, 'tipo_respuesta', $this->string(20)->null()->after('categoria'));
        $this->addColumn($t, 'obligatoria', $this->tinyInteger(1)->notNull()->defaultValue(1)->after('tipo_respuesta'));
        $this->addColumn($t, 'orden', $this->integer()->notNull()->defaultValue(0)->after('obligatoria'));
        $this->addColumn($t, 'version_encuesta', $this->smallInteger()->notNull()->defaultValue(1)->after('orden'));
        $this->addColumn($t, 'condicion_origen_id', $this->integer()->null());
        $this->addColumn($t, 'condicion_operador', $this->string(20)->null());
        $this->addColumn($t, 'condicion_opciones_json', $this->text()->null());
        $this->createIndex('uk_preguntas_sat_clave', $t, 'clave', true);
        $this->addForeignKey('fk_preguntas_sat_condicion', $t, 'condicion_origen_id', $t, 'id_pregunta', 'RESTRICT', 'CASCADE');

        // las preguntas anteriores se conservan como histórico (versión 1) y dejan de mostrarse
        $this->update($t, ['orden' => new \yii\db\Expression('id_pregunta'), 'estado' => 0], ['version_encuesta' => 1]);
    }

    private function crearCategoriasYOpciones(): void
    {
        $opciones = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci ENGINE=InnoDB';

        $this->createTable('{{%categorias_opciones_satisfaccion}}', [
            'id_categoria' => $this->primaryKey(),
            'id_pregunta' => $this->integer()->notNull(),
            'clave' => $this->string(60)->notNull(),
            'nombre' => $this->string(120)->notNull(),
            'icono' => $this->string(40)->null(),
            'orden' => $this->integer()->notNull()->defaultValue(0),
            'estado' => $this->tinyInteger(1)->notNull()->defaultValue(1),
        ], $opciones);
        $this->createIndex('uk_cat_opc_sat', '{{%categorias_opciones_satisfaccion}}', ['id_pregunta', 'clave'], true);
        $this->addForeignKey('fk_cat_opc_sat_pregunta', '{{%categorias_opciones_satisfaccion}}', 'id_pregunta',
            '{{%preguntas_satisfaccion}}', 'id_pregunta', 'RESTRICT', 'CASCADE');

        $this->createTable('{{%opciones_satisfaccion}}', [
            'id_opcion' => $this->primaryKey(),
            'id_pregunta' => $this->integer()->notNull(),
            'id_categoria' => $this->integer()->null(),
            'clave' => $this->string(60)->notNull(),
            'texto' => $this->string(255)->notNull(),
            'valor' => $this->smallInteger()->null(),
            'orden' => $this->integer()->notNull()->defaultValue(0),
            'estado' => $this->tinyInteger(1)->notNull()->defaultValue(1),
            'excluyente' => $this->tinyInteger(1)->notNull()->defaultValue(0),
            'requiere_texto' => $this->tinyInteger(1)->notNull()->defaultValue(0),
        ], $opciones);
        $this->createIndex('uk_opc_sat_clave', '{{%opciones_satisfaccion}}', ['id_pregunta', 'clave'], true);
        $this->addForeignKey('fk_opc_sat_pregunta', '{{%opciones_satisfaccion}}', 'id_pregunta',
            '{{%preguntas_satisfaccion}}', 'id_pregunta', 'RESTRICT', 'CASCADE');
        $this->addForeignKey('fk_opc_sat_categoria', '{{%opciones_satisfaccion}}', 'id_categoria',
            '{{%categorias_opciones_satisfaccion}}', 'id_categoria', 'RESTRICT', 'CASCADE');
    }

    private function ampliarRespuestas(): void
    {
        $t = '{{%respuestas_satisfaccion}}';
        $this->addColumn($t, 'id_opcion', $this->integer()->null()->after('id_pregunta'));
        $this->addColumn($t, 'valor_numerico', $this->smallInteger()->null());
        $this->addColumn($t, 'texto_libre', $this->string(255)->null());
        // aplica = 0: la pregunta no se mostró por su condición (no es una calificación de cero)
        $this->addColumn($t, 'aplica', $this->tinyInteger(1)->notNull()->defaultValue(1));
        $this->addForeignKey('fk_rs_opcion', $t, 'id_opcion', '{{%opciones_satisfaccion}}', 'id_opcion', 'RESTRICT', 'CASCADE');

        // la selección múltiple necesita varias filas por pregunta: el índice nuevo conserva la unicidad por opción
        $this->createIndex('uk_resp_sat_opcion', $t, ['id_evaluacion', 'id_pregunta', 'id_opcion'], true);
        $this->dropIndex('uk_resp_sat_pregunta', $t);
    }

    private function ampliarEvaluaciones(): void
    {
        $this->addColumn('{{%evaluaciones_satisfaccion}}', 'version_encuesta', $this->smallInteger()->notNull()->defaultValue(1));
        $this->createIndex('idx_eval_version_fecha', '{{%evaluaciones_satisfaccion}}', ['version_encuesta', 'fecha_hora']);
    }

    private function configurarEncuesta(): void
    {
        $escalaLimpieza = [
            ['muy_mala', 'Muy mala', 1], ['mala', 'Mala', 2], ['regular', 'Regular', 3],
            ['buena', 'Buena', 4], ['excelente', 'Excelente', 5],
        ];
        $escalaSatisfaccion = [
            ['muy_insatisfecho', 'Muy insatisfecho', 1], ['insatisfecho', 'Insatisfecho', 2], ['neutral', 'Neutral', 3],
            ['satisfecho', 'Satisfecho', 4], ['muy_satisfecho', 'Muy satisfecho', 5],
        ];

        $q1 = $this->crearPregunta('limpieza_general', '¿Cómo calificas la limpieza general del sanitario?', 'escala', 1);
        $this->crearOpciones($q1, $escalaLimpieza, true);

        $q2 = $this->crearPregunta('problemas_detectados', '¿Qué problemas encontraste durante tu visita?', 'multiple', 2);
        $cats = [
            'limpieza' => $this->crearCategoria($q2, 'limpieza', 'Limpieza', 'bi-droplet', 1),
            'abastecimiento' => $this->crearCategoria($q2, 'abastecimiento', 'Abastecimiento', 'bi-box-seam', 2),
            'mantenimiento' => $this->crearCategoria($q2, 'mantenimiento', 'Funcionamiento y mantenimiento', 'bi-tools', 3),
            'adicionales' => $this->crearCategoria($q2, 'adicionales', 'Opciones adicionales', 'bi-three-dots', 4),
        ];
        $problemas = [
            'limpieza' => [
                ['piso_sucio', 'Piso sucio o mojado'], ['inodoros_sucios', 'Inodoros o mingitorios sucios'],
                ['lavabos_sucios', 'Lavabos o espejos sucios'], ['puertas_sucias', 'Puertas, paredes o mamparas sucias'],
                ['basura_acumulada', 'Basura acumulada'], ['malos_olores', 'Malos olores'],
            ],
            'abastecimiento' => [
                ['sin_papel_higienico', 'Falta de papel higiénico'], ['sin_papel_manos', 'Falta de papel para secarse las manos'],
                ['sin_jabon', 'Falta de jabón'], ['sin_gel', 'Falta de gel antibacterial'],
            ],
            'mantenimiento' => [
                ['sin_agua', 'Falta de agua'], ['inodoros_fuera_servicio', 'Inodoros o mingitorios fuera de servicio'],
                ['obstrucciones', 'Obstrucciones'], ['fugas', 'Fugas de agua'], ['llaves_danadas', 'Llaves o lavabos dañados'],
                ['puertas_danadas', 'Puertas o cerraduras dañadas'], ['iluminacion', 'Iluminación deficiente'],
                ['dispensadores_danados', 'Dispensadores dañados'], ['papeleras_danadas', 'Papeleras dañadas o faltantes'],
                ['danos_instalaciones', 'Daños en las instalaciones'],
            ],
        ];
        $orden = 1;
        foreach ($problemas as $cat => $lista) {
            foreach ($lista as [$clave, $texto]) {
                $this->insert('{{%opciones_satisfaccion}}', [
                    'id_pregunta' => $q2, 'id_categoria' => $cats[$cat], 'clave' => $clave, 'texto' => $texto, 'orden' => $orden++,
                ]);
            }
        }
        $this->insert('{{%opciones_satisfaccion}}', [
            'id_pregunta' => $q2, 'id_categoria' => $cats['adicionales'], 'clave' => 'ninguno',
            'texto' => 'No encontré ningún problema', 'orden' => $orden++, 'excluyente' => 1,
        ]);
        $idNinguno = (int) $this->db->getLastInsertID();
        $this->insert('{{%opciones_satisfaccion}}', [
            'id_pregunta' => $q2, 'id_categoria' => $cats['adicionales'], 'clave' => 'otro',
            'texto' => 'Otro problema', 'orden' => $orden++, 'requiere_texto' => 1,
        ]);

        // las preguntas 3 y 4 solo aplican si se marcó algún problema distinto de "No encontré ningún problema"
        $condicion = [
            'condicion_origen_id' => $q2,
            'condicion_operador' => 'alguna_excepto',
            'condicion_opciones_json' => json_encode([$idNinguno]),
        ];
        $q3 = $this->crearPregunta('frecuencia_problemas', '¿Con qué frecuencia has observado estos problemas?', 'unica', 3, $condicion);
        $this->crearOpciones($q3, [
            ['primera_vez', 'Es la primera vez', null], ['varios_dias', 'Desde hace varios días', null],
            ['frecuente', 'Ocurre frecuentemente', null], ['no_se', 'No lo sé', null],
        ], false);

        $q4 = $this->crearPregunta('impacto_problemas', '¿En qué medida afectaron estos problemas el uso del sanitario?', 'unica', 4, $condicion);
        $this->crearOpciones($q4, [
            ['impidieron', 'Me impidieron utilizarlo', null], ['dificultaron', 'Dificultaron su uso', null],
            ['no_afectaron', 'No afectaron su uso', null], ['no_se', 'No lo sé', null],
        ], false);

        $q5 = $this->crearPregunta('satisfaccion_general', '¿Qué tan satisfecho estás con el estado general del sanitario?', 'escala', 5);
        $this->crearOpciones($q5, $escalaSatisfaccion, true);
    }

    private function crearPregunta(string $clave, string $texto, string $tipo, int $orden, array $extra = []): int
    {
        $this->insert('{{%preguntas_satisfaccion}}', array_merge([
            'clave' => $clave,
            'pregunta' => $texto,
            'categoria' => $tipo === 'multiple' ? 'problemas' : ($tipo === 'escala' ? 'calificacion' : 'seleccion'),
            'tipo_respuesta' => $tipo,
            'obligatoria' => 1,
            'orden' => $orden,
            'version_encuesta' => self::VERSION_NUEVA,
            'estado' => 1,
            'escala_min' => 1,
            'escala_max' => 5,
        ], $extra));

        return (int) $this->db->getLastInsertID();
    }

    private function crearCategoria(int $idPregunta, string $clave, string $nombre, string $icono, int $orden): int
    {
        $this->insert('{{%categorias_opciones_satisfaccion}}', [
            'id_pregunta' => $idPregunta, 'clave' => $clave, 'nombre' => $nombre, 'icono' => $icono, 'orden' => $orden,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    /** @param array<int, array{0:string,1:string,2:?int}> $lista */
    private function crearOpciones(int $idPregunta, array $lista, bool $conValor): void
    {
        foreach ($lista as $i => [$clave, $texto, $valor]) {
            $this->insert('{{%opciones_satisfaccion}}', [
                'id_pregunta' => $idPregunta, 'clave' => $clave, 'texto' => $texto,
                'valor' => $conValor ? $valor : null, 'orden' => $i + 1,
            ]);
        }
    }
}
