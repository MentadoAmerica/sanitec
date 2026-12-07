<?php

use yii\db\Migration;

class m261207_055515_extender_personal_datos extends Migration
{
    public function safeUp()
    {
        $schema = $this->db->getTableSchema('{{%personal}}', true);

        // 1. agregar nombre y apellidos
        if ($schema->getColumn('nombre') === null) {
            $this->addColumn('{{%personal}}', 'nombre', $this->string(100)->null()->after('id_usuario'));
        }
        if ($schema->getColumn('apellidos') === null) {
            $this->addColumn('{{%personal}}', 'apellidos', $this->string(100)->null()->after('nombre'));
        }
        if ($schema->getColumn('telefono') === null) {
            $this->addColumn('{{%personal}}', 'telefono', $this->string(20)->null()->after('apellidos'));
        }

        // 2. quitar el UNIQUE de id_usuario (permite varias personas por cuenta)
        foreach ($this->db->getSchema()->findUniqueIndexes($schema) as $columnas) {
            if ($columnas === ['id_usuario']) {
                $this->dropIndex('uk_personal_usuario', '{{%personal}}');
                break;
            }
        }

        // 3. rellenar nombre/apellidos de los registros existentes a partir de usuarios
        $rows = (new \yii\db\Query())
            ->select(['p.id_personal', 'u.nombre', 'u.apellidos'])
            ->from(['p' => '{{%personal}}'])
            ->leftJoin(['u' => '{{%usuarios}}'], 'u.id_usuario = p.id_usuario')
            ->where(['IS NOT', 'p.id_usuario', null])
            ->all($this->db);

        foreach ($rows as $r) {
            $this->update(
                '{{%personal}}',
                [
                    'nombre' => $r['nombre'],
                    'apellidos' => $r['apellidos'],
                ],
                ['id_personal' => $r['id_personal']]
            );
        }
    }

    public function safeDown()
    {
        $this->dropColumn('{{%personal}}', 'telefono');
        $this->dropColumn('{{%personal}}', 'apellidos');
        $this->dropColumn('{{%personal}}', 'nombre');

        $schema = $this->db->getTableSchema('{{%personal}}', true);
        $this->createIndex('uk_personal_usuario', '{{%personal}}', 'id_usuario', true);
    }
}