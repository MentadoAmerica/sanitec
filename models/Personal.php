<?php

namespace app\models;

use Yii;

/**
 * @property int $id_personal
 * @property int|null $id_usuario
 * @property string $tipo_personal
 * @property string $identificador
 * @property int $estado
 */
class Personal extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return 'personal';
    }

    public function rules()
    {
        return [
            [['tipo_personal', 'identificador'], 'required'],
            [['id_usuario', 'estado'], 'integer'],
            [['tipo_personal'], 'string', 'max' => 50],
            [['identificador'], 'string', 'max' => 100],
            [['identificador'], 'unique',
                'message' => 'Este identificador de tarjeta ya está registrado.',
            ],
            [['id_usuario'], 'unique',
                'message' => 'Esta cuenta ya tiene un registro de personal asignado.',
            ],
            [['id_usuario'], 'exist',
                'targetClass' => Usuarios::class,
                'targetAttribute' => 'id_usuario',
                'skipOnError' => true,
            ],
        ];
    }

    public function attributeLabels()
    {
        return [
            'id_personal' => 'ID',
            'id_usuario' => 'Cuenta vinculada',
            'tipo_personal' => 'Tipo de personal',
            'identificador' => 'Identificador de tarjeta',
            'estado' => 'Estado',
        ];
    }

    /**
     * Devuelve el nombre completo para mostrar en otras vistas.
     * Si la persona tiene cuenta vinculada, usa el nombre de la cuenta.
     * Si no, usa "Intendente · INT-XXX".
     */
    public function getNombreMostrar(): string
    {
        if ($this->usuario) {
            return $this->usuario->getNombreCompleto();
        }
        return ucfirst((string) $this->tipo_personal) . ' · ' . $this->identificador;
    }

    public function getUsuario()
    {
        return $this->hasOne(Usuarios::class, ['id_usuario' => 'id_usuario']);
    }

    public function getAsignacionesPersonals()
    {
        return $this->hasMany(AsignacionesPersonal::class, ['id_personal' => 'id_personal']);
    }

    public function getHorariosPersonals()
    {
        return $this->hasMany(HorariosPersonal::class, ['id_personal' => 'id_personal']);
    }

    public static function find()
    {
        return new PersonalQuery(get_called_class());
    }
}