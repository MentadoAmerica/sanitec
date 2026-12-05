<?php

namespace app\models;

use Yii;
use yii\db\ActiveRecord;

class Usuarios extends ActiveRecord
{
    public static function tableName()
    {
        return 'usuarios';
    }

    public function rules()
{
    return [
        [['nombre', 'apellidos'], 'filter', 'filter' => [NormalizaTexto::class, 'mayusculas'], 'skipOnEmpty' => false],
        [['id_rol', 'nombre', 'apellidos', 'correo'], 'required',
            'message' => 'Este campo es obligatorio.'],
        [['id_rol'], 'integer'],
        [['id_rol'], 'exist',
            'targetClass' => Roles::class,
            'targetAttribute' => 'id_rol',
            'message' => 'El rol seleccionado no existe.',
        ],
        [['estado'], 'default', 'value' => 1],
        [['estado'], 'boolean'],

        [['nombre', 'apellidos'], 'trim'],
        [['nombre', 'apellidos'], 'string', 'max' => 100,
            'tooLong' => 'Máximo {max} caracteres.'],

        // ===== correo con validación estricta =====
        [['correo'], 'trim'],
        [['correo'], 'string', 'max' => 150,
            'tooLong' => 'El correo no puede exceder {max} caracteres.'],
        [['correo'], 'email',
            'message' => 'Ingresa un correo válido (ejemplo: usuario@dominio.com).'],
        [['correo'], 'unique',
            'message' => 'Este correo ya está registrado por otro usuario.',
        ],

        // ===== teléfono: exactamente 10 dígitos, opcional =====
        [['telefono'], 'trim'],
        [['telefono'], 'default', 'value' => null],
        [['telefono'], 'match',
            'pattern' => '/^[0-9]{10}$/',
            'skipOnEmpty' => true,
            'message' => 'El teléfono debe tener exactamente 10 dígitos numéricos (solo números, sin espacios ni guiones).',
        ],
        [['telefono'], 'string', 'max' => 10],

        // ===== contraseña =====
        [['contrasena'], 'string'],
        [['contrasena'], 'required', 'on' => 'create',
            'message' => 'La contraseña es obligatoria al crear el usuario.'],
        [['contrasena'], 'string', 'min' => 8,
            'tooShort' => 'La contraseña debe tener al menos {min} caracteres.',
            'skipOnEmpty' => true],
    ];
}

    public function attributeLabels()
    {
        return [
            'id_usuario' => 'ID',
            'id_rol' => 'Rol',
            'nombre' => 'Nombre',
            'apellidos' => 'Apellidos',
            'correo' => 'Correo institucional',
            'telefono' => 'Teléfono',
            'contrasena' => 'Contraseña',
            'estado' => 'Estado',
        ];
    }

    public function beforeSave($insert)
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }

        if ($insert) {
            // en alta siempre se hashea
            if (!empty($this->contrasena)) {
                $this->contrasena = Yii::$app->security->generatePasswordHash($this->contrasena);
            }
        } else {
            // en edición solo se hashea si el usuario escribió una nueva
            if (!empty($this->contrasena) && $this->isAttributeChanged('contrasena')) {
                $this->contrasena = Yii::$app->security->generatePasswordHash($this->contrasena);
            } else {
                // conserva el hash anterior si el campo quedó vacío
                $this->contrasena = $this->getOldAttribute('contrasena');
            }
        }

        return true;
    }

    public function getRol()
    {
        return $this->hasOne(Roles::class, ['id_rol' => 'id_rol']);
    }

    public function getNombreCompleto()
    {
        return trim(($this->nombre ?? '') . ' ' . ($this->apellidos ?? ''));
    }
}