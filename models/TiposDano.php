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

    public const PRIORIDADES = [
        'urgente' => 'Urgente',
        'alta' => 'Alta',
        'normal' => 'Normal',
        'baja' => 'Baja',
    ];

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        $reglas = [
            [['descripcion', 'id_tipo_reporte'], 'default', 'value' => null],
            [['prioridad_default'], 'default', 'value' => 'normal'],
            [['estado'], 'default', 'value' => 1],
            [['nombre', 'descripcion'], 'trim'],
            [['nombre'], 'filter', 'filter' => [NormalizaTexto::class, 'mayusculas'], 'skipOnEmpty' => false],
            [['nombre'], 'required', 'message' => 'El nombre es obligatorio.'],
            [['descripcion'], 'string', 'max' => 1000],
            [['estado'], 'in', 'range' => [0, 1]],
            [['nombre'], 'string', 'max' => 100],
            [['prioridad_default'], 'in', 'range' => array_keys(self::PRIORIDADES), 'message' => 'Selecciona una prioridad válida.'],
            [['id_tipo_reporte'], 'required', 'message' => 'Asigna el tipo de reporte que se generará.'],
            [['id_tipo_reporte'], 'integer'],
            [['id_tipo_reporte'], 'exist', 'targetClass' => TiposReporte::class, 'targetAttribute' => ['id_tipo_reporte' => 'id_tipo_reporte']],
        ];
        if ($this->hasAttribute('orden')) {
            $reglas[] = [['orden'], 'default', 'value' => 0];
            $reglas[] = [['orden'], 'integer', 'min' => 0, 'max' => 9999];
            $reglas[] = [['id_categoria_dano'], 'default', 'value' => null];
            $reglas[] = [['id_categoria_dano'], 'integer'];
            $reglas[] = [['id_categoria_dano'], 'exist', 'skipOnEmpty' => true, 'targetClass' => CategoriasDano::class, 'targetAttribute' => ['id_categoria_dano' => 'id_categoria_dano']];
        }

        return $reglas;
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id_tipo_dano' => 'ID',
            'nombre' => 'Nombre del tipo de daño',
            'descripcion' => 'Descripción o indicaciones',
            'prioridad_default' => 'Prioridad inicial',
            'estado' => 'Estado',
            'id_tipo_reporte' => 'Tipo de reporte que se genera',
            'id_categoria_dano' => 'Categoría',
            'orden' => 'Orden',
        ];
    }

    public function getTipoReporte()
    {
        return $this->hasOne(TiposReporte::class, ['id_tipo_reporte' => 'id_tipo_reporte']);
    }

    public function getCategoria()
    {
        return $this->hasOne(CategoriasDano::class, ['id_categoria_dano' => 'id_categoria_dano']);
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
        $orden = Esquema::tieneColumna('tipos_dano', 'orden')
            ? ['orden' => SORT_ASC, 'nombre' => SORT_ASC]
            : ['nombre' => SORT_ASC];

        return self::find()
            ->where(['estado' => 1])
            ->orderBy($orden)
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
