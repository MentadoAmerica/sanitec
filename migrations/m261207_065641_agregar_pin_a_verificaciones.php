<?php

use yii\db\Migration;

class m261207_065641_agregar_pin_a_verificaciones extends Migration
{
    public function safeUp()
    {
        $schema = $this->db->getTableSchema('{{%verificaciones}}', true);

        if ($schema->getColumn('pin_usado') === null) {
            $this->addColumn(
                '{{%verificaciones}}',
                'pin_usado',
                $this->string(10)->null()->after('id_alumno')
            );
            echo "    > columna pin_usado agregada\n";
        }

        // índice para acelerar filtros por PIN
        $existeIdx = (int) $this->db->createCommand("
            SELECT COUNT(*) FROM information_schema.statistics
            WHERE table_schema = DATABASE()
              AND table_name = 'verificaciones'
              AND index_name = 'idx_verif_pin'
        ")->queryScalar();

        if ($existeIdx === 0) {
            $this->createIndex('idx_verif_pin', '{{%verificaciones}}', 'pin_usado');
            echo "    > índice idx_verif_pin creado\n";
        }

        // backfill: copiar el PIN del alumno a las verificaciones existentes
        $this->execute("
            UPDATE {{%verificaciones}} v
            INNER JOIN {{%alumnos_servicio_social}} a ON a.id_alumno = v.id_alumno
            SET v.pin_usado = a.pin
            WHERE v.pin_usado IS NULL AND a.pin IS NOT NULL
        ");
        echo "    > verificaciones existentes rellenadas con su PIN\n";
    }

    public function safeDown()
    {
        echo "no se revierte.\n";
        return false;
    }
}