<?php

use yii\db\Migration;
use yii\db\Query;

/**
 * Reportes especiales:
 *  - categorias_dano (sin catálogo inicial; las crea el administrador)
 *  - tipos_dano: id_categoria_dano, orden (conserva los 8 tipos y su relación con tipos_reporte)
 *  - reportes.origen (manual | cuestionario_general | cuestionario_especial), distinto del área responsable
 *  - reportes_danos: detalle por artículo afectado con su propia atención
 *  - observaciones_reporte: observaciones posteriores (mismo daño, artículo agregado, justificación…)
 *  - evidencias_fotograficas: varias fotografías asociadas a verificación, reporte, artículo u observación
 *
 * No elimina datos. Es idempotente.
 */
class m261130_000002_reportes_especiales extends Migration
{
    private const OPCIONES_TABLA = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB';

    public function safeUp()
    {
        if (!$this->existeTabla('{{%categorias_dano}}')) {
            $this->createTable('{{%categorias_dano}}', [
                'id_categoria_dano' => $this->primaryKey(),
                'nombre' => $this->string(100)->notNull(),
                'descripcion' => $this->text()->null(),
                'orden' => $this->integer()->notNull()->defaultValue(0),
                'estado' => $this->tinyInteger(1)->notNull()->defaultValue(1),
            ], self::OPCIONES_TABLA);
        }

        $tiposDano = $this->db->getTableSchema('{{%tipos_dano}}', true);
        if ($tiposDano->getColumn('id_categoria_dano') === null) {
            $this->addColumn('{{%tipos_dano}}', 'id_categoria_dano', $this->integer()->null()->after('id_tipo_reporte'));
            $this->addForeignKey('fk_tiposdano_categoria', '{{%tipos_dano}}', 'id_categoria_dano',
                '{{%categorias_dano}}', 'id_categoria_dano', 'SET NULL', 'CASCADE');
        }
        if ($tiposDano->getColumn('orden') === null) {
            $this->addColumn('{{%tipos_dano}}', 'orden', $this->integer()->notNull()->defaultValue(0)->after('prioridad_default'));
            $this->execute('UPDATE {{%tipos_dano}} SET orden = id_tipo_dano WHERE orden = 0');
        }

        $reportes = $this->db->getTableSchema('{{%reportes}}', true);
        if ($reportes->getColumn('origen') === null) {
            $this->addColumn('{{%reportes}}', 'origen', $this->string(30)->notNull()->defaultValue('manual')->after('area_responsable'));
            // clasifica el origen de los reportes existentes sin alterar su área
            $this->execute("UPDATE {{%reportes}} SET origen = 'cuestionario_general' WHERE id_verificacion IS NOT NULL");
            $this->execute("UPDATE {{%reportes}} SET origen = 'cuestionario_especial'
                WHERE id_reporte IN (SELECT id_reporte FROM {{%reportes_danos}})");
            $this->createIndex('idx_reportes_area_estado', '{{%reportes}}', ['area_responsable', 'estado']);
        }

        $danos = $this->db->getTableSchema('{{%reportes_danos}}', true);
        $columnasDano = [
            'id_verificacion' => $this->integer()->null(),
            'id_usuario_registra' => $this->integer()->null(),
            'fecha_registro' => $this->dateTime()->null(),
            'estado_atencion' => $this->string(20)->notNull()->defaultValue('pendiente'),
            'fecha_atencion' => $this->dateTime()->null(),
            'id_usuario_atiende' => $this->integer()->null(),
            'observacion_atencion' => $this->text()->null(),
        ];
        foreach ($columnasDano as $col => $tipo) {
            if ($danos->getColumn($col) === null) {
                $this->addColumn('{{%reportes_danos}}', $col, $tipo);
            }
        }
        $fks = array_keys($this->db->getTableSchema('{{%reportes_danos}}', true)->foreignKeys);
        if (!in_array('fk_repdanos_verificacion', $fks, true)) {
            $this->addForeignKey('fk_repdanos_verificacion', '{{%reportes_danos}}', 'id_verificacion',
                '{{%verificaciones}}', 'id_verificacion', 'SET NULL', 'CASCADE');
            $this->addForeignKey('fk_repdanos_registra', '{{%reportes_danos}}', 'id_usuario_registra',
                '{{%usuarios}}', 'id_usuario', 'SET NULL', 'CASCADE');
            $this->addForeignKey('fk_repdanos_atiende', '{{%reportes_danos}}', 'id_usuario_atiende',
                '{{%usuarios}}', 'id_usuario', 'SET NULL', 'CASCADE');
            // completa el contexto de los artículos ya registrados
            $this->execute('UPDATE {{%reportes_danos}} rd
                INNER JOIN {{%reportes}} r ON r.id_reporte = rd.id_reporte
                SET rd.id_verificacion = r.id_verificacion,
                    rd.id_usuario_registra = r.id_usuario_reporta,
                    rd.fecha_registro = r.fecha_hora_reporte
                WHERE rd.fecha_registro IS NULL');
            $this->execute("UPDATE {{%reportes_danos}} rd
                INNER JOIN {{%reportes}} r ON r.id_reporte = rd.id_reporte
                SET rd.estado_atencion = 'atendido', rd.fecha_atencion = r.fecha_cierre
                WHERE r.estado = 'Cerrado'");
        }

        if (!$this->existeTabla('{{%observaciones_reporte}}')) {
            $this->createTable('{{%observaciones_reporte}}', [
                'id_observacion' => $this->primaryKey(),
                'id_reporte' => $this->integer()->notNull(),
                'tipo' => $this->string(30)->notNull(),
                'observacion' => $this->text()->notNull(),
                'id_verificacion' => $this->integer()->null(),
                'id_usuario' => $this->integer()->null(),
                'id_reporte_relacionado' => $this->integer()->null(),
                'fecha_hora' => $this->dateTime()->notNull(),
            ], self::OPCIONES_TABLA);
            $this->addForeignKey('fk_obsrep_reporte', '{{%observaciones_reporte}}', 'id_reporte',
                '{{%reportes}}', 'id_reporte', 'RESTRICT', 'CASCADE');
            $this->addForeignKey('fk_obsrep_verificacion', '{{%observaciones_reporte}}', 'id_verificacion',
                '{{%verificaciones}}', 'id_verificacion', 'SET NULL', 'CASCADE');
            $this->addForeignKey('fk_obsrep_usuario', '{{%observaciones_reporte}}', 'id_usuario',
                '{{%usuarios}}', 'id_usuario', 'SET NULL', 'CASCADE');
            $this->addForeignKey('fk_obsrep_relacionado', '{{%observaciones_reporte}}', 'id_reporte_relacionado',
                '{{%reportes}}', 'id_reporte', 'SET NULL', 'CASCADE');
        }

        if (!$this->existeTabla('{{%evidencias_fotograficas}}')) {
            $this->createTable('{{%evidencias_fotograficas}}', [
                'id_evidencia' => $this->primaryKey(),
                'ruta' => $this->string(255)->notNull(),
                'nombre_original' => $this->string(255)->null(),
                'mime' => $this->string(50)->notNull(),
                'tamano' => $this->integer()->notNull(),
                'ancho' => $this->integer()->null(),
                'alto' => $this->integer()->null(),
                'id_verificacion' => $this->integer()->null(),
                'id_reporte' => $this->integer()->null(),
                'id_reporte_dano' => $this->integer()->null(),
                'id_observacion' => $this->integer()->null(),
                'id_usuario_sube' => $this->integer()->null(),
                'fecha_hora' => $this->dateTime()->notNull(),
            ], self::OPCIONES_TABLA);
            $this->createIndex('uk_evidencias_ruta', '{{%evidencias_fotograficas}}', 'ruta', true);
            $this->addForeignKey('fk_evid_verificacion', '{{%evidencias_fotograficas}}', 'id_verificacion',
                '{{%verificaciones}}', 'id_verificacion', 'RESTRICT', 'CASCADE');
            $this->addForeignKey('fk_evid_reporte', '{{%evidencias_fotograficas}}', 'id_reporte',
                '{{%reportes}}', 'id_reporte', 'RESTRICT', 'CASCADE');
            $this->addForeignKey('fk_evid_reporte_dano', '{{%evidencias_fotograficas}}', 'id_reporte_dano',
                '{{%reportes_danos}}', 'id_reporte_dano', 'RESTRICT', 'CASCADE');
            $this->addForeignKey('fk_evid_observacion', '{{%evidencias_fotograficas}}', 'id_observacion',
                '{{%observaciones_reporte}}', 'id_observacion', 'RESTRICT', 'CASCADE');
            $this->addForeignKey('fk_evid_usuario', '{{%evidencias_fotograficas}}', 'id_usuario_sube',
                '{{%usuarios}}', 'id_usuario', 'SET NULL', 'CASCADE');
        }
    }

    public function safeDown()
    {
        if ($this->existeTabla('{{%evidencias_fotograficas}}')) {
            $this->dropTable('{{%evidencias_fotograficas}}');
        }
        if ($this->existeTabla('{{%observaciones_reporte}}')) {
            $this->dropTable('{{%observaciones_reporte}}');
        }

        $fks = array_keys($this->db->getTableSchema('{{%reportes_danos}}', true)->foreignKeys);
        foreach (['fk_repdanos_verificacion', 'fk_repdanos_registra', 'fk_repdanos_atiende'] as $fk) {
            if (in_array($fk, $fks, true)) {
                $this->dropForeignKey($fk, '{{%reportes_danos}}');
            }
        }
        $danos = $this->db->getTableSchema('{{%reportes_danos}}', true);
        foreach (['id_verificacion', 'id_usuario_registra', 'fecha_registro', 'estado_atencion',
            'fecha_atencion', 'id_usuario_atiende', 'observacion_atencion'] as $col) {
            if ($danos->getColumn($col) !== null) {
                $this->dropColumn('{{%reportes_danos}}', $col);
            }
        }

        if ($this->db->getTableSchema('{{%reportes}}', true)->getColumn('origen') !== null) {
            $this->dropIndex('idx_reportes_area_estado', '{{%reportes}}');
            $this->dropColumn('{{%reportes}}', 'origen');
        }

        $tiposDano = $this->db->getTableSchema('{{%tipos_dano}}', true);
        if ($tiposDano->getColumn('id_categoria_dano') !== null) {
            $this->dropForeignKey('fk_tiposdano_categoria', '{{%tipos_dano}}');
            $this->dropColumn('{{%tipos_dano}}', 'id_categoria_dano');
        }
        if ($tiposDano->getColumn('orden') !== null) {
            $this->dropColumn('{{%tipos_dano}}', 'orden');
        }
        if ($this->existeTabla('{{%categorias_dano}}')) {
            $this->dropTable('{{%categorias_dano}}');
        }
    }

    private function existeTabla(string $tabla): bool
    {
        return $this->db->getTableSchema($tabla, true) !== null;
    }
}
