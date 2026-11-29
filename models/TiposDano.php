<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "tipos_dano".
 *
 * @property int $id_tipo_dano
 * @property string $nombre
 * @property string|null $descripcion
 * @property string $prioridad_default
 * @property int $estado
 *
 * @property ReportesDanos[] $reportesDanos
 */
class TiposDano extends \yii\db\ActiveRecord
{


    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'tipos_dano';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['descripcion'], 'default', 'value' => null],
            [['prioridad_default'], 'default', 'value' => 'normal'],
            [['estado'], 'default', 'value' => 1],
            [['nombre'], 'required'],
            [['descripcion'], 'string'],
            [['estado'], 'integer'],
            [['nombre'], 'string', 'max' => 100],
            [['prioridad_default'], 'string', 'max' => 20],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id_tipo_dano' => 'Id Tipo Dano',
            'nombre' => 'Nombre',
            'descripcion' => 'Descripcion',
            'prioridad_default' => 'Prioridad Default',
            'estado' => 'Estado',
        ];
    }

    /**
     * Gets query for [[ReportesDanos]].
     *
     * @return \yii\db\ActiveQuery|ReportesDanosQuery
     */
    public function getReportesDanos()
    {
        return $this->hasMany(ReportesDanos::class, ['id_tipo_dano' => 'id_tipo_dano']);
    }

    public static function findActivos()
{
    return self::find()
        ->where(['estado' => 1])
        ->orderBy(['nombre' => SORT_ASC])
        ->all();
}
    /**
     * {@inheritdoc}
     * @return TiposDanoQuery the active query used by this AR class.
     */
    public static function find()
    {
        return new TiposDanoQuery(get_called_class());
    }

}
