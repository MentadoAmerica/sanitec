<?php

use yii\db\Migration;

class m261208_224522_agregar_usuario_receptor_a_movimientos extends Migration
{
    public function safeUp()
    {
        $schema = $this->db->getTableSchema('{{%movimientos_inventario}}', true);

        if ($schema->getColumn('id_usuario_receptor') === null) {
            $this->addColumn(
                '{{%movimientos_inventario}}',
                'id_usuario_receptor',
                $this->integer()->null()->after('id_personal_receptor')
            );
            echo "    > columna id_usuario_receptor agregada\n";
        }

        // FK a usuarios.id_usuario
        try {
            $this->addForeignKey(
                'fk_movimientos_usuario_receptor',
                '{{%movimientos_inventario}}',
                'id_usuario_receptor',
                '{{%usuarios}}',
                'id_usuario',
                'SET NULL',
                'CASCADE'
            );
            echo "    > FK fk_movimientos_usuario_receptor creada\n";
        } catch (\Exception $e) {
            echo "    > FK ya existía o error: " . $e->getMessage() . "\n";
        }

        // backfill: para movimientos existentes con id_personal_receptor,
        // resolver el id_usuario del personal (si tiene)
        $this->execute("
            UPDATE {{%movimientos_inventario}} mi
            INNER JOIN {{%personal}} p ON p.id_personal = mi.id_personal_receptor
            SET mi.id_usuario_receptor = p.id_usuario
            WHERE mi.id_usuario_receptor IS NULL
              AND p.id_usuario IS NOT NULL
        ");
        echo "    > backfill completado\n";
    }

    public function safeDown()
    {
        echo "no se revierte.\n";
        return false;
    }
}