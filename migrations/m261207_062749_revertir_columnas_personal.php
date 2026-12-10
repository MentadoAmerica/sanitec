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

        $existentes = array_values(array_filter(
            ['nombre', 'apellidos', 'telefono'],
            static fn (string $c) => $schema->getColumn($c) !== null
        ));

        // no se elimina nada que contenga información distinta de lo que ya está en usuarios
        $condiciones = [];
        foreach (['nombre', 'apellidos'] as $c) {
            if (in_array($c, $existentes, true)) {
                $condiciones[] = "(p.`$c` IS NOT NULL AND p.`$c` <> '' AND (u.id_usuario IS NULL OR p.`$c` COLLATE utf8mb4_unicode_ci <> u.`$c` COLLATE utf8mb4_unicode_ci))";
            }
        }
        if (in_array('telefono', $existentes, true)) {
            $condiciones[] = "(p.`telefono` IS NOT NULL AND p.`telefono` <> '')";
        }
        if ($condiciones !== []) {
            $conDatos = (int) $this->db->createCommand(
                'SELECT COUNT(*) FROM {{%personal}} p LEFT JOIN {{%usuarios}} u ON u.id_usuario = p.id_usuario WHERE '
                . implode(' OR ', $condiciones)
            )->queryScalar();
            if ($conDatos > 0) {
                throw new \RuntimeException(
                    "Hay {$conDatos} registro(s) de personal con datos propios en nombre/apellidos/telefono que no existen en usuarios; "
                    . 'respáldalos o cópialos antes de eliminar las columnas.'
                );
            }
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