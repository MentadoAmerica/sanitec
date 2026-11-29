<?php

use yii\db\Migration;
use yii\db\Query;

class m261129_033845_fix_mapping_tipos_dano extends Migration
{
    public function safeUp()
    {
        // 1. agregar columna id_tipo_reporte a tipos_dano
        $this->addColumn(
            '{{%tipos_dano}}',
            'id_tipo_reporte',
            $this->integer()->null()->after('id_tipo_dano')
        );

        $this->addForeignKey(
            'fk_tiposdano_tiporeporte',
            '{{%tipos_dano}}', 'id_tipo_reporte',
            '{{%tipos_reporte}}', 'id_tipo_reporte',
            'SET NULL', 'CASCADE'
        );

        // 2. crear tipos_reporte que faltan para cubrir todos los daños
        $nuevos = [
            ['Papelera rota',            'mantenimiento', 'normal', 'recursos_materiales'],
            ['Falta de papelera',        'mantenimiento', 'normal', 'recursos_materiales'],
            ['Espejo roto',              'mantenimiento', 'alta',   'recursos_materiales'],
            ['Otro daño de mantenimiento','mantenimiento','normal', 'recursos_materiales'],
        ];

        foreach ($nuevos as [$nombre, $cat, $prio, $area]) {
            $existe = (new Query())
                ->from('{{%tipos_reporte}}')
                ->where(['nombre' => $nombre])
                ->exists();
            if (!$existe) {
                $this->insert('{{%tipos_reporte}}', [
                    'nombre'           => $nombre,
                    'categoria'        => $cat,
                    'prioridad'        => $prio,
                    'area_responsable' => $area,
                    'estado'           => 1,
                ]);
            }
        }

        // 3. mapear cada tipo_dano a su tipo_reporte correspondiente
        $mapping = [
            'Papelera rota'              => 'Papelera rota',
            'Falta de papelera'          => 'Falta de papelera',
            'Puerta rota'                => 'Puerta o cerrojo dañado',
            'Espejo roto'                => 'Espejo roto',
            'Dispensador de jabón roto'  => 'Dispensador dañado',
            'Fuga de agua'               => 'Fuga de agua',
            'Llave o lavabo dañado'      => 'Llave o lavabo dañado',
            'Otro daño'                  => 'Otro daño de mantenimiento',
        ];

        foreach ($mapping as $tipoDanoNombre => $tipoReporteNombre) {
            $idRep = (new Query())
                ->select('id_tipo_reporte')
                ->from('{{%tipos_reporte}}')
                ->where(['nombre' => $tipoReporteNombre])
                ->scalar();

            if ($idRep) {
                $this->update(
                    '{{%tipos_dano}}',
                    ['id_tipo_reporte' => $idRep],
                    ['nombre' => $tipoDanoNombre]
                );
            }
        }
    }

    public function safeDown()
    {
        $this->dropForeignKey('fk_tiposdano_tiporeporte', '{{%tipos_dano}}');
        $this->dropColumn('{{%tipos_dano}}', 'id_tipo_reporte');
    }
}