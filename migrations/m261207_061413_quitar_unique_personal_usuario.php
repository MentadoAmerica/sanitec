<?php

use yii\db\Migration;

class m261207_061413_quitar_unique_personal_usuario extends Migration
{
    public function safeUp()
    {
        // Ya no se elimina el UNIQUE de personal.id_usuario: la llave foránea lo usa como índice (error 1553) y el
        // modelo Personal exige una sola fila por cuenta. Los índices se reconcilian en
        // m261209_040000_reconciliar_indice_personal_usuario (compatible con bases donde esta migración ya corrió).
        echo "    > sin cambios: se conserva el índice único de personal.id_usuario\n";
    }

    public function safeDown()
    {
        echo "no se revierte.\n";
        return false;
    }
}