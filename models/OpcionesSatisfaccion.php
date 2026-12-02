<?php

namespace app\models;

/**
 * @property int $id_opcion
 * @property int $id_pregunta
 * @property int|null $id_categoria
 * @property string $clave
 * @property string $texto
 * @property int|null $valor
 * @property int $orden
 * @property int $estado
 * @property int $excluyente
 * @property int $requiere_texto
 */
class OpcionesSatisfaccion extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return 'opciones_satisfaccion';
    }

    public function rules()
    {
        return [
            [['id_pregunta', 'texto'], 'required'],
            [['texto'], 'trim'],
            [['texto'], 'string', 'max' => 255],
            [['id_pregunta', 'id_categoria', 'valor', 'orden'], 'integer'],
            [['estado', 'excluyente', 'requiere_texto'], 'in', 'range' => [0, 1]],
            [['estado'], 'default', 'value' => 1],
            [['excluyente', 'requiere_texto'], 'default', 'value' => 0],
        ];
    }

    public function getCategoria()
    {
        return $this->hasOne(CategoriasOpcionesSatisfaccion::class, ['id_categoria' => 'id_categoria']);
    }

    public function getPregunta()
    {
        return $this->hasOne(PreguntasSatisfaccion::class, ['id_pregunta' => 'id_pregunta']);
    }

    public function tieneRespuestas(): bool
    {
        return RespuestasSatisfaccion::find()->where(['id_opcion' => $this->id_opcion])->exists();
    }
}
