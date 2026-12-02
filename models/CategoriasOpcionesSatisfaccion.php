<?php

namespace app\models;

/**
 * @property int $id_categoria
 * @property int $id_pregunta
 * @property string $clave
 * @property string $nombre
 * @property string|null $icono
 * @property int $orden
 * @property int $estado
 */
class CategoriasOpcionesSatisfaccion extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return 'categorias_opciones_satisfaccion';
    }

    public function rules()
    {
        return [
            [['id_pregunta', 'nombre'], 'required'],
            [['nombre'], 'trim'],
            [['nombre'], 'string', 'max' => 120],
            [['icono'], 'string', 'max' => 40],
            [['icono'], 'match', 'pattern' => '/^bi-[a-z0-9-]+$/', 'message' => 'El icono debe ser una clase de Bootstrap Icons (por ejemplo bi-tools).'],
            [['id_pregunta', 'orden'], 'integer'],
            [['estado'], 'in', 'range' => [0, 1]],
            [['estado'], 'default', 'value' => 1],
            [['icono'], 'default', 'value' => null],
        ];
    }

    public function getOpciones()
    {
        return $this->hasMany(OpcionesSatisfaccion::class, ['id_categoria' => 'id_categoria']);
    }
}
