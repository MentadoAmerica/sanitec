<?php

use yii\db\Migration;

class m261129_024505_create_tipos_dano extends Migration
{
    public function safeUp()
    {
        $this->createTable('{{%tipos_dano}}', [
            'id_tipo_dano' => $this->primaryKey(),
            'nombre' => $this->string(100)->notNull(),
            'descripcion' => $this->text()->null(),
            'prioridad_default' => $this->string(20)->notNull()->defaultValue('normal'),
            'estado' => $this->tinyInteger(1)->notNull()->defaultValue(1),
        ]);

        // seed de tipos de daño
        $danos = [
            ['Papelera rota',           'Papelera del sanitario o de los lavabos', 'normal'],
            ['Falta de papelera',       'Ubicación donde falta la papelera',        'normal'],
            ['Puerta rota',             'Puerta, acceso o cubículo afectado',        'alta'],
            ['Espejo roto',             'Espejo dañado o roto',                      'alta'],
            ['Dispensador de jabón roto','No confundir con falta de jabón',          'normal'],
            ['Fuga de agua',            'Tuberías, llaves o sanitarios',              'urgente'],
            ['Llave o lavabo dañado',   'Especificar si es llave, lavabo o ambos',   'alta'],
            ['Otro daño',               'Descripción obligatoria',                    'normal'],
        ];

        foreach ($danos as [$nombre, $desc, $prioridad]) {
            $this->insert('{{%tipos_dano}}', [
                'nombre' => $nombre,
                'descripcion' => $desc,
                'prioridad_default' => $prioridad,
                'estado' => 1,
            ]);
        }
    }

    public function safeDown()
    {
        $this->dropTable('{{%tipos_dano}}');
    }
}