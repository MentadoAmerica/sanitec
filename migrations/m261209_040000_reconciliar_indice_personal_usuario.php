<?php

use yii\db\Migration;

/**
 * Reconcilia el índice de personal.id_usuario en bases donde las migraciones m261207_* se aplicaron con su versión anterior
 * (que eliminaba uk_personal_usuario) y en bases que quedaron a medias. El modelo Personal exige una sola fila por cuenta.
 *
 * - Si existe un índice único sobre solo id_usuario: no hace nada.
 * - Si no existe y no hay cuentas duplicadas: crea uk_personal_usuario (único; admite varios NULL).
 * - Si hay cuentas duplicadas: no borra ni modifica filas; solo garantiza un índice no único y avisa.
 * No toca registros ni llaves foráneas.
 */
class m261209_040000_reconciliar_indice_personal_usuario extends Migration
{
    public function safeUp()
    {
        $indices = $this->db->createCommand("
            SELECT index_name, MAX(non_unique) AS non_unique, COUNT(*) AS columnas,
                   MAX(CASE WHEN seq_in_index = 1 THEN column_name END) AS primera
            FROM information_schema.statistics
            WHERE table_schema = DATABASE() AND table_name = 'personal'
            GROUP BY index_name
        ")->queryAll();

        $tieneUnico = false;
        $tieneIndice = false;
        foreach ($indices as $i) {
            if ($i['primera'] !== 'id_usuario') {
                continue;
            }
            $tieneIndice = true;
            if ((int) $i['non_unique'] === 0 && (int) $i['columnas'] === 1) {
                $tieneUnico = true;
            }
        }

        if ($tieneUnico) {
            echo "    > personal.id_usuario ya tiene índice único\n";

            return;
        }

        $duplicadas = (int) $this->db->createCommand("
            SELECT COUNT(*) FROM (
                SELECT id_usuario FROM {{%personal}} WHERE id_usuario IS NOT NULL GROUP BY id_usuario HAVING COUNT(*) > 1
            ) d
        ")->queryScalar();

        if ($duplicadas === 0) {
            $this->createIndex('uk_personal_usuario', '{{%personal}}', 'id_usuario', true);
            echo "    > índice único uk_personal_usuario creado\n";

            return;
        }

        if (!$tieneIndice) {
            $this->createIndex('idx_personal_usuario', '{{%personal}}', 'id_usuario', false);
        }
        echo "    > AVISO: hay {$duplicadas} cuenta(s) con más de un registro de personal; no se creó el índice único. "
            . "Depura los duplicados y vuelve a crearlo manualmente.\n";
    }

    public function safeDown()
    {
        echo "no se revierte.\n";

        return false;
    }
}
