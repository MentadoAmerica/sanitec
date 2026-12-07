<?php

use yii\db\Migration;

class m261207_062749_revertir_columnas_personal extends Migration
{
    public function safeUp()
    {
        $schema = $this->db->getTableSchema('{{%personal}}', true);
        if ($schema === null) {
            throw new \RuntimeException('La tabla personal no existe.');
        }

        if ($schema->getColumn('telefono') !== null) {
            $this->dropColumn('{{%personal}}', 'telefono');
            echo "    > columna telefono eliminada\n";
        }
        if ($schema->getColumn('apellidos') !== null) {
            $this->dropColumn('{{%personal}}', 'apellidos');
            echo "    > columna apellidos eliminada\n";
        }
        if ($schema->getColumn('nombre') !== null) {
            $this->dropColumn('{{%personal}}', 'nombre');
            echo "    > columna nombre eliminada\n";
        }
    }

    public function safeDown()
    {
        echo "no se revierte.\n";
        return false;
    }
}