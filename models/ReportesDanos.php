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

    public const AFECTA_USO = [
        'si' => 'Sí, afecta el uso',
        'no' => 'No afecta el uso',
        'no_determinado' => 'No se pudo determinar',
    ];

    public const ANTIGUEDAD = [
        'primera_vez' => 'Es la primera vez que se observa',
        'varios_dias' => 'Lleva varios días sin atenderse',
        'recurrente' => 'Ocurre de forma recurrente',
    ];

    public const ESTADOS_ATENCION = [
        'pendiente' => 'Pendiente',
        'atendido' => 'Atendido',
    ];

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        $reglas = [
            [['ubicacion_especifica', 'descripcion', 'afecta_uso', 'antiguedad', 'evidencia_foto'], 'default', 'value' => null],
            [['ubicacion_especifica', 'descripcion'], 'trim'],
            [['id_reporte', 'id_tipo_dano'], 'required'],
            [['ubicacion_especifica'], 'required', 'message' => 'Indica la ubicación exacta del artículo.'],
            [['descripcion'], 'required', 'message' => 'Describe el daño del artículo.'],
            [['id_reporte', 'id_tipo_dano'], 'integer'],
            [['descripcion'], 'string', 'max' => 1000],
            [['ubicacion_especifica'], 'string', 'max' => 255],
            [['afecta_uso'], 'in', 'range' => array_keys(self::AFECTA_USO)],
            [['antiguedad'], 'in', 'range' => array_keys(self::ANTIGUEDAD)],
            [['evidencia_foto'], 'string', 'max' => 500],
            [['id_reporte'], 'exist', 'skipOnError' => true, 'targetClass' => Reportes::class, 'targetAttribute' => ['id_reporte' => 'id_reporte']],
            [['id_tipo_dano'], 'exist', 'skipOnError' => true, 'targetClass' => TiposDano::class, 'targetAttribute' => ['id_tipo_dano' => 'id_tipo_dano']],
        ];
        if ($this->hasAttribute('estado_atencion')) {
            $reglas[] = [['id_verificacion', 'id_usuario_registra', 'fecha_registro', 'fecha_atencion', 'id_usuario_atiende', 'observacion_atencion'], 'default', 'value' => null];
            $reglas[] = [['estado_atencion'], 'default', 'value' => 'pendiente'];
            $reglas[] = [['estado_atencion'], 'in', 'range' => array_keys(self::ESTADOS_ATENCION)];
            $reglas[] = [['id_verificacion', 'id_usuario_registra', 'id_usuario_atiende'], 'integer'];
            $reglas[] = [['observacion_atencion'], 'string', 'max' => 2000];
            $reglas[] = [['fecha_registro', 'fecha_atencion'], 'datetime', 'format' => 'php:Y-m-d H:i:s'];
        }

        return $reglas;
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

    public function getEvidencias()
    {
        return $this->hasMany(EvidenciasFotograficas::class, ['id_reporte_dano' => 'id_reporte_dano']);
    }

    public function estaPendiente(): bool
    {
        return !$this->hasAttribute('estado_atencion') || $this->estado_atencion !== 'atendido';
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
