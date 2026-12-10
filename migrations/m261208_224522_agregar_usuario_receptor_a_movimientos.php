<?php

use yii\db\Migration;

class m261208_224522_agregar_usuario_receptor_a_movimientos extends Migration
{
    public function safeUp()
    {
        $schema = $this->db->getTableSchema('{{%movimientos_inventario}}', true);
        $idUsuario = $this->db->getTableSchema('{{%usuarios}}', true)->getColumn('id_usuario');

        if ($schema->getColumn('id_usuario_receptor') === null) {
            // mismo tipo que usuarios.id_usuario para que la llave foránea sea compatible
            $tipo = $this->integer()->null();
            if ($idUsuario->unsigned) {
                $tipo = $this->integer()->unsigned()->null();
            }
            $this->addColumn('{{%movimientos_inventario}}', 'id_usuario_receptor', $tipo->after('id_personal_receptor'));
            echo "    > columna id_usuario_receptor agregada\n";
        }

        // FK a usuarios.id_usuario (solo si no existe; cualquier otro error se propaga)
        $fkExiste = (int) $this->db->createCommand("
            SELECT COUNT(*) FROM information_schema.table_constraints
            WHERE constraint_schema = DATABASE()
              AND table_name = 'movimientos_inventario'
              AND constraint_name = 'fk_movimientos_usuario_receptor'
              AND constraint_type = 'FOREIGN KEY'
        ")->queryScalar();
        if ($fkExiste === 0) {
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