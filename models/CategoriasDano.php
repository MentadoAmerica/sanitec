<?php

namespace app\models;

/**
 * Categoría (sección) configurable de tipos de daño especial.
 *
 * @property int $id_categoria_dano
 * @property string $nombre
 * @property string|null $descripcion
 * @property int $orden
 * @property int $estado
 *
 * @property TiposDano[] $tiposDano
 */
class CategoriasDano extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return 'categorias_dano';
    }

    public function rules()
    {
        return [
            [['descripcion'], 'default', 'value' => null],
            [['orden'], 'default', 'value' => 0],
            [['estado'], 'default', 'value' => 1],
            [['nombre', 'descripcion'], 'trim'],
            [['nombre'], 'filter', 'filter' => [NormalizaTexto::class, 'mayusculas'], 'skipOnEmpty' => false],
            [['nombre'], 'required', 'message' => 'El nombre es obligatorio.'],
            [['nombre'], 'string', 'max' => 100],
            [['descripcion'], 'string', 'max' => 1000],
            [['orden'], 'integer', 'min' => 0, 'max' => 9999],
            [['estado'], 'in', 'range' => [0, 1]],
        ];
    }

    public function attributeLabels()
    {
        return [
            'id_categoria_dano' => 'ID',
            'nombre' => 'Nombre de la categoría',
            'descripcion' => 'Descripción',
            'orden' => 'Orden',
            'estado' => 'Estado',
        ];
    }

    public function getTiposDano()
    {
        return $this->hasMany(TiposDano::class, ['id_categoria_dano' => 'id_categoria_dano']);
    }

    /** @return array<int, string> */
    public static function opciones(): array
    {
        $opciones = [];
        foreach (self::find()->orderBy(['orden' => SORT_ASC, 'nombre' => SORT_ASC])->all() as $c) {
            $opciones[(int) $c->id_categoria_dano] = $c->nombre . ((int) $c->estado === 1 ? '' : ' (inactiva)');
        }

        return $opciones;
    }
}
