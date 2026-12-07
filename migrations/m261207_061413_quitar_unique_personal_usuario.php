<?php

use yii\db\Migration;

class m261207_061413_quitar_unique_personal_usuario extends Migration
{
    public function safeUp()
    {
        $db = $this->db;

        // quitar el índice único uk_personal_usuario si existe
        $existe = (int) $db->createCommand("
            SELECT COUNT(*) FROM information_schema.statistics
            WHERE table_schema = DATABASE()
              AND table_name = 'personal'
              AND index_name = 'uk_personal_usuario'
        ")->queryScalar();

        if ($existe > 0) {
            $db->createCommand("ALTER TABLE `personal` DROP INDEX `uk_personal_usuario`")->execute();
            echo "    > índice uk_personal_usuario eliminado\n";
        } else {
            echo "    > uk_personal_usuario no existía\n";
        }

        // barrido extra por si hay otro índice único que cubra solo id_usuario
        $indices = $db->createCommand("SHOW INDEX FROM `personal` WHERE Non_unique = 0 AND Key_name <> 'PRIMARY'")->queryAll();
        $procesados = [];
        foreach ($indices as $idx) {
            $nombre = $idx['Key_name'];
            if (isset($procesados[$nombre])) {
                continue;
            }
            $procesados[$nombre] = true;

            $columnas = $db->createCommand("
                SELECT column_name
                FROM information_schema.statistics
                WHERE table_schema = DATABASE()
                  AND table_name = 'personal'
                  AND index_name = :nombre
                ORDER BY seq_in_index
            ", [':nombre' => $nombre])->queryColumn();

            if ($columnas === ['id_usuario']) {
                $db->createCommand("ALTER TABLE `personal` DROP INDEX `" . $nombre . "`")->execute();
                echo "    > índice {$nombre} eliminado (cubría solo id_usuario)\n";
            }
        }
    }

    public function safeDown()
    {
        echo "no se revierte.\n";
        return false;
    }
}