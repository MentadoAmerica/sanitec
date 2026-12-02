<?php

namespace app\models;

use Yii;

/**
 * Sección configurable del cuestionario general de verificación.
 *
 * @property int $id_seccion
 * @property string $clave
 * @property string $nombre
 * @property string|null $descripcion
 * @property int $orden
 * @property int $estado
 *
 * @property PreguntasVerificacion[] $preguntas
 */
class SeccionesVerificacion extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return 'secciones_verificacion';
    }

    public function rules()
    {
        return [
            [['descripcion'], 'default', 'value' => null],
            [['orden'], 'default', 'value' => 0],
            [['estado'], 'default', 'value' => 1],
            [['nombre', 'clave'], 'required', 'message' => 'Este campo es obligatorio.'],
            [['nombre', 'clave', 'descripcion'], 'trim'],
            [['nombre'], 'string', 'max' => 150],
            [['clave'], 'string', 'max' => 50],
            [['clave'], 'match', 'pattern' => '/^[a-z0-9_]+$/',
                'message' => 'La clave solo admite minúsculas, números y guion bajo.'],
            [['clave'], 'unique', 'message' => 'Ya existe una sección con esta clave.'],
            [['descripcion'], 'string', 'max' => 1000],
            [['orden'], 'integer', 'min' => 0, 'max' => 9999],
            [['estado'], 'in', 'range' => [0, 1]],
        ];
    }

    public function attributeLabels()
    {
        return [
            'id_seccion' => 'ID',
            'clave' => 'Clave interna',
            'nombre' => 'Nombre de la sección',
            'descripcion' => 'Descripción',
            'orden' => 'Orden',
            'estado' => 'Estado',
        ];
    }

    public function getPreguntas()
    {
        return $this->hasMany(PreguntasVerificacion::class, ['id_seccion' => 'id_seccion']);
    }

    /** @return array<int, string> id => nombre (incluye inactivas marcadas) */
    public static function opciones(): array
    {
        $opciones = [];
        foreach (self::find()->orderBy(['orden' => SORT_ASC, 'id_seccion' => SORT_ASC])->all() as $s) {
            $opciones[(int) $s->id_seccion] = $s->nombre . ((int) $s->estado === 1 ? '' : ' (inactiva)');
        }

        return $opciones;
    }
}
