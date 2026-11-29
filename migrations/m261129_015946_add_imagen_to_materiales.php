<?php

use yii\db\Migration;

class m261129_015946_add_imagen_to_materiales extends Migration
{
    public function safeUp()
    {
        $this->addColumn(
            '{{%materiales}}',
            'imagen',
            $this->string(500)->null()->after('descripcion')
        );
    }

    public function safeDown()
    {
        $this->dropColumn('{{%materiales}}', 'imagen');
    }
}