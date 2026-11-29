<?php

use yii\db\Migration;

class m261129_024108_add_area_responsable_to_reportes extends Migration
{
    public function safeUp()
    {
        // columna en tipos_reporte
        $this->addColumn(
            '{{%tipos_reporte}}',
            'area_responsable',
            $this->string(50)->notNull()->defaultValue('intendencia')->after('categoria')
        );

        // columna en reportes (denormalizada para filtros rápidos)
        $this->addColumn(
            '{{%reportes}}',
            'area_responsable',
            $this->string(50)->notNull()->defaultValue('intendencia')->after('prioridad')
        );

        // ===== actualizar tipos de reporte existentes =====
        // los de Recursos Materiales (mantenimiento real)
        $this->update('{{%tipos_reporte}}',
            ['area_responsable' => 'recursos_materiales'],
            ['nombre' => [
                'Fuga de agua',
                'Obstrucción del WC',
                'Puerta o cerrojo dañado',
                'Luminaria fundida',
                'Lavabo tapado',
                'Sanitario fuera de servicio',
                'Llave o lavabo dañado',
                'Dispensador dañado',
            ]]
        );

        // ===== actualizar reportes existentes para que hereden el área =====
        // se hace con un UPDATE con JOIN
        $this->execute('
            UPDATE {{%reportes}} r
            INNER JOIN {{%tipos_reporte}} tr ON tr.id_tipo_reporte = r.id_tipo_reporte
            SET r.area_responsable = tr.area_responsable
        ');
    }

    public function safeDown()
    {
        $this->dropColumn('{{%reportes}}', 'area_responsable');
        $this->dropColumn('{{%tipos_reporte}}', 'area_responsable');
    }
}