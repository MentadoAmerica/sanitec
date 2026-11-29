<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "reportes_danos".
 *
 * @property int $id_reporte_dano
 * @property int $id_reporte
 * @property int $id_tipo_dano
 * @property string|null $ubicacion_especifica
 * @property string|null $descripcion
 * @property string|null $afecta_uso
 * @property string|null $antiguedad
 * @property string|null $evidencia_foto
 *
 * @property Reportes $reporte
 * @property TiposDano $tipoDano
 */
class ReportesDanos extends \yii\db\ActiveRecord
{


    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'reportes_danos';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['ubicacion_especifica', 'descripcion', 'afecta_uso', 'antiguedad', 'evidencia_foto'], 'default', 'value' => null],
            [['id_reporte', 'id_tipo_dano'], 'required'],
            [['id_reporte', 'id_tipo_dano'], 'integer'],
            [['descripcion'], 'string'],
            [['ubicacion_especifica'], 'string', 'max' => 255],
            [['afecta_uso'], 'string', 'max' => 20],
            [['antiguedad'], 'string', 'max' => 50],
            [['evidencia_foto'], 'string', 'max' => 500],
            [['id_reporte'], 'exist', 'skipOnError' => true, 'targetClass' => Reportes::class, 'targetAttribute' => ['id_reporte' => 'id_reporte']],
            [['id_tipo_dano'], 'exist', 'skipOnError' => true, 'targetClass' => TiposDano::class, 'targetAttribute' => ['id_tipo_dano' => 'id_tipo_dano']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id_reporte_dano' => 'Id Reporte Dano',
            'id_reporte' => 'Id Reporte',
            'id_tipo_dano' => 'Id Tipo Dano',
            'ubicacion_especifica' => 'Ubicacion Especifica',
            'descripcion' => 'Descripcion',
            'afecta_uso' => 'Afecta Uso',
            'antiguedad' => 'Antiguedad',
            'evidencia_foto' => 'Evidencia Foto',
        ];
    }

    /**
     * Gets query for [[Reporte]].
     *
     * @return \yii\db\ActiveQuery|ReportesQuery
     */
    public function getReporte()
    {
        return $this->hasOne(Reportes::class, ['id_reporte' => 'id_reporte']);
    }

    /**
     * Gets query for [[TipoDano]].
     *
     * @return \yii\db\ActiveQuery|TiposDanoQuery
     */
    public function getTipoDano()
    {
        return $this->hasOne(TiposDano::class, ['id_tipo_dano' => 'id_tipo_dano']);
    }

    /**
     * {@inheritdoc}
     * @return ReportesDanosQuery the active query used by this AR class.
     */
    public static function find()
    {
        return new ReportesDanosQuery(get_called_class());
    }

}
