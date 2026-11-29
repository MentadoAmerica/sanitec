<?php

use yii\db\Migration;

class m261129_024540_create_reportes_danos extends Migration
{
    public function safeUp()
    {
        $this->createTable('{{%reportes_danos}}', [
            'id_reporte_dano' => $this->primaryKey(),
            'id_reporte' => $this->integer()->notNull(),
            'id_tipo_dano' => $this->integer()->notNull(),
            'ubicacion_especifica' => $this->string(255)->null(),
            'descripcion' => $this->text()->null(),
            'afecta_uso' => $this->string(20)->null(), // 'si','no','no_determinado'
            'antiguedad' => $this->string(50)->null(), // 'primera_vez','varios_dias','recurrente'
            'evidencia_foto' => $this->string(500)->null(),
        ]);

        $this->addForeignKey(
            'fk_repdanos_reporte',
            '{{%reportes_danos}}', 'id_reporte',
            '{{%reportes}}', 'id_reporte',
            'CASCADE', 'CASCADE'
        );

        $this->addForeignKey(
            'fk_repdanos_tipo',
            '{{%reportes_danos}}', 'id_tipo_dano',
            '{{%tipos_dano}}', 'id_tipo_dano',
            'RESTRICT', 'CASCADE'
        );

        $this->createIndex('idx_repdanos_reporte', '{{%reportes_danos}}', 'id_reporte');
    }

    public function safeDown()
    {
        $this->dropTable('{{%reportes_danos}}');
    }
}