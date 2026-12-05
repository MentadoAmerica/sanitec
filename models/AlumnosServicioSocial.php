<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "alumnos_servicio_social".
 *
 * @property int $id_alumno
 * @property int|null $id_usuario
 * @property string|null $nombre
 * @property string|null $apellidos
 * @property string|null $matricula
 * @property string|null $pin_hash
 * @property int $estado
 *
 * @property AlumnoHorariosSs[] $alumnoHorariosSses
 * @property Usuarios $usuario
 * @property Verificaciones[] $verificaciones
 */
class AlumnosServicioSocial extends \yii\db\ActiveRecord
{
    /** Marca para generar un PIN nuevo al guardar (solo si no se escribe uno explícitamente). */
    public $regenerarPin = false;

    /** PIN generado automáticamente en este guardado; solo vive en memoria para mostrarlo una vez. */
    public ?string $pinGenerado = null;

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'alumnos_servicio_social';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
{
    return [
        // ===== nombre y apellidos: obligatorios, en mayúsculas (los alumnos pueden no tener cuenta) =====
        ...(Esquema::tieneColumna('alumnos_servicio_social', 'nombre') ? [
            [['nombre', 'apellidos'], 'filter', 'filter' => [NormalizaTexto::class, 'mayusculas'], 'skipOnEmpty' => false],
            [['nombre', 'apellidos'], 'required', 'message' => 'Este dato es obligatorio.'],
            [['nombre', 'apellidos'], 'string', 'max' => 100, 'tooLong' => 'Máximo {max} caracteres.'],
        ] : []),

        // ===== cuenta vinculada: opcional (cuenta compartida de Servicio Social) =====
        [['id_usuario'], 'default', 'value' => null],
        [['id_usuario', 'estado'], 'integer'],
        [['id_usuario'], 'exist',
            'targetClass' => Usuarios::class,
            'targetAttribute' => 'id_usuario',
            'skipOnEmpty' => true,
            'message' => 'La cuenta seleccionada no existe.',
        ],
        [['id_usuario'], 'unique',
            'skipOnEmpty' => true,
            'message' => 'Esta cuenta ya tiene un registro de alumno asignado.',
        ],

        [['estado'], 'default', 'value' => 1],
        [['estado'], 'boolean'],

        // ===== matrícula: solo números, entre 6 y 10 dígitos, opcional =====
        [['matricula'], 'trim'],
        [['matricula'], 'default', 'value' => null],
        [['matricula'], 'match',
            'pattern' => '/^[0-9]{6,10}$/',
            'skipOnEmpty' => true,
            'message' => 'La matrícula debe ser numérica y tener entre 6 y 10 dígitos (típicamente 9).',
        ],
        [['matricula'], 'unique',
            'skipOnEmpty' => true,
            'message' => 'Esta matrícula ya está registrada por otro alumno.',
        ],

        // ===== PIN: los nuevos o modificados tienen exactamente 6 dígitos; los anteriores (4 a 10) siguen siendo válidos =====
        // (si se deja vacío, beforeValidate() conserva el existente o genera uno automáticamente)
        [['pin'], 'trim'],
        [['pin'], 'match',
            'pattern' => '/^[0-9]{6}$/',
            'skipOnEmpty' => true,
            'when' => fn ($m) => $m->isNewRecord || $m->isAttributeChanged('pin'),
            'message' => 'El PIN debe tener exactamente 6 dígitos numéricos.',
        ],
        [['pin'], 'match',
            'pattern' => '/^[0-9]{4,' . PinAlumno::LONGITUD_MAXIMA . '}$/',
            'skipOnEmpty' => true,
            'when' => fn ($m) => !$m->isNewRecord && !$m->isAttributeChanged('pin'),
            'message' => 'El PIN guardado no tiene un formato válido; genera uno nuevo.',
        ],
        [['pin'], 'unique',
            'skipOnEmpty' => true,
            'message' => 'Este PIN ya está asignado a otro alumno. Intenta con otro.',
        ],
        [['regenerarPin'], 'boolean'],
    ];
}

/** Nombre del alumno: datos propios y, si faltan, los de la cuenta vinculada (alumnos anteriores). */
public function getNombreCompleto(): string
{
    $propio = $this->hasAttribute('nombre')
        ? trim(trim((string) $this->nombre) . ' ' . trim((string) $this->apellidos))
        : '';
    if ($propio !== '') {
        return $propio;
    }
    $usuario = $this->usuario;

    return $usuario !== null ? $usuario->getNombreCompleto() : 'Alumno #' . $this->id_alumno;
}

/** Atributos a guardar al cambiar solo el PIN (incluye el hash cuando está disponible). */
public function atributosPin(): array
{
    return PinAlumno::disponible() ? ['pin', 'pin_hash'] : ['pin'];
}

public function beforeSave($insert)
{
    if (!parent::beforeSave($insert)) {
        return false;
    }
    if (PinAlumno::disponible() && $this->pin !== null && $this->pin !== '') {
        $this->pin_hash = PinAlumno::hash((string) $this->pin);
        PinAlumno::limpiarCache();
    }

    return true;
}

/**
 * Asegura el PIN antes de validar: un campo vacío conserva el PIN existente; si el alumno no tiene PIN
 * (o se pidió uno nuevo) se genera uno aleatorio. Un PIN escrito explícitamente reemplaza al anterior.
 */
public function beforeValidate()
{
    $this->pinGenerado = null;
    $escrito = $this->pin === null ? '' : trim((string) $this->pin);
    $actual = $this->isNewRecord ? null : (string) $this->getOldAttribute('pin');

    if ($escrito !== '') {
        $this->pin = $escrito;
    } elseif ($actual !== null && $actual !== '' && !$this->regenerarPin) {
        $this->pin = $actual;
    } else {
        try {
            $this->pin = self::generatePin();
            $this->pinGenerado = $this->pin;
        } catch (\Throwable $e) {
            Yii::error('No se pudo generar el PIN: ' . $e->getMessage(), __METHOD__);
            $this->pin = $actual !== null && $actual !== '' ? $actual : null;
            $this->addError('pin', 'No se pudo generar el PIN. Intenta guardar de nuevo.');

            return false;
        }
    }

    return parent::beforeValidate();
}

public static function generatePin(): string
{
    for ($intentos = 0; $intentos < 50; $intentos++) {
        $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        if (!self::find()->where(['pin' => $pin])->exists()) {
            return $pin;
        }
    }

    throw new \RuntimeException('No se encontró un PIN libre.');
}

/** Confirma en la base que el alumno quedó con PIN (consulta directa, sin usar el valor en memoria). */
public function tienePinGuardado(): bool
{
    if ($this->isNewRecord || !$this->id_alumno) {
        return false;
    }
    $pin = self::find()->select('pin')->where(['id_alumno' => $this->id_alumno])->scalar();

    return $pin !== false && $pin !== null && $pin !== '';
}

public static function findByPin(string $pin): ?self
{
    $pin = trim($pin);
    if (!PinAlumno::formatoValido($pin)) {
        return null;
    }
    $consulta = self::find()->where(['estado' => 1]);
    if (PinAlumno::usaHash()) {
        $consulta->andWhere(['pin_hash' => PinAlumno::hash($pin)]);
    } else {
        $consulta->andWhere(['pin' => $pin]);
    }

    return $consulta->one();
}

public function attributeLabels()
{
    return [
        'id_alumno' => 'ID',
        'id_usuario' => 'Cuenta vinculada',
        'nombre' => 'Nombre',
        'apellidos' => 'Apellidos',
        'matricula' => 'Matrícula',
        'pin' => 'PIN personal',
        'estado' => 'Estado',
    ];
}
    /**
     * Gets query for [[AlumnoHorariosSses]].
     *
     * @return \yii\db\ActiveQuery|AlumnoHorariosSsQuery
     */
    public function getAlumnoHorariosSses()
    {
        return $this->hasMany(AlumnoHorariosSs::class, ['id_alumno' => 'id_alumno']);
    }

    /**
     * Gets query for [[Usuario]].
     *
     * @return \yii\db\ActiveQuery|yii\db\ActiveQuery
     */
    public function getUsuario()
    {
        return $this->hasOne(Usuarios::class, ['id_usuario' => 'id_usuario']);
    }

    /**
     * Gets query for [[Verificaciones]].
     *
     * @return \yii\db\ActiveQuery|VerificacionesQuery
     */
    public function getVerificaciones()
    {
        return $this->hasMany(Verificaciones::class, ['id_alumno' => 'id_alumno']);
    }

    /**
     * {@inheritdoc}
     * @return AlumnosServicioSocialQuery the active query used by this AR class.
     */
    public static function find()
    {
        return new AlumnosServicioSocialQuery(get_called_class());
    }

}
