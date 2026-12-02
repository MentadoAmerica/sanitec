<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "alumnos_servicio_social".
 *
 * @property int $id_alumno
 * @property int $id_usuario
 * @property string|null $matricula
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
        [['id_usuario'], 'required'],
        [['id_usuario', 'estado'], 'integer'],
        [['matricula'], 'string', 'max' => 30],
        [['pin'], 'trim'],
        [['pin'], 'string', 'max' => 10],
        [['pin'], 'match', 'pattern' => '/^[0-9]{4,10}$/', 'message' => 'El PIN debe tener entre 4 y 10 dígitos numéricos.'],
        [['id_usuario'], 'unique'],
        [['matricula'], 'unique'],
        [['pin'], 'unique', 'message' => 'Ese PIN ya está asignado a otro alumno.'],
        [['regenerarPin'], 'boolean'],
        [['id_usuario'], 'exist', 'targetClass' => Usuarios::class, 'targetAttribute' => 'id_usuario'],
        [['estado'], 'default', 'value' => 1],
    ];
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
    if ($pin === '' || !preg_match('/^[0-9]{4,10}$/', $pin)) {
        return null;
    }
    return self::find()
        ->where(['pin' => $pin, 'estado' => 1])
        ->one();
}

public function attributeLabels()
{
    return [
        'id_alumno' => 'ID',
        'id_usuario' => 'Cuenta vinculada',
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
