<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "sanitarios".
 *
 * @property int $id_sanitario
 * @property int $id_edificio
 * @property string $nombre
 * @property string|null $tipo
 * @property string|null $ubicacion
 * @property string $codigo_qr
 * @property int $estado
 *
 * @property Edificios $edificio
 * @property EvaluacionesSatisfaccion[] $evaluacionesSatisfaccions
 * @property MovimientosInventario[] $movimientosInventarios
 * @property Reportes[] $reportes
 * @property RondasProgramadas[] $rondasProgramadas
 * @property Servicios[] $servicios
 * @property Verificaciones[] $verificaciones
 */
class Sanitarios extends \yii\db\ActiveRecord
{


    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'sanitarios';
    }

    /**
     * {@inheritdoc}
     */
    public function beforeValidate()
    {
        if (trim((string) $this->codigo_qr) === '') {
            $this->codigo_qr = self::generateUniqueQrToken();
        }

        return parent::beforeValidate();
    }

    public static function generateUniqueQrToken(): string
    {
        do {
            $token = 'SAN-' . strtoupper(substr(hash('sha256', uniqid((string) microtime(true), true)), 0, 12));
        } while (self::find()->where(['codigo_qr' => $token])->exists());

        return $token;
    }

    public function rules()
    {
        return [
            [['tipo', 'ubicacion'], 'default', 'value' => null],
            [['estado'], 'default', 'value' => 1],
            [['nombre', 'ubicacion'], 'filter', 'filter' => [NormalizaTexto::class, 'mayusculas'], 'skipOnEmpty' => false],
            [['id_edificio', 'nombre'], 'required'],
            [['id_edificio', 'estado'], 'integer'],
            [['nombre'], 'string', 'max' => 100],
            [['tipo'], 'string', 'max' => 50],
            [['ubicacion'], 'string', 'max' => 255],
            // el token QR se genera automáticamente (beforeValidate) y no se asigna desde formularios
            [['!codigo_qr'], 'string', 'max' => 255],
            [['!codigo_qr'], 'unique'],
            [['id_edificio'], 'exist', 'skipOnError' => true, 'targetClass' => Edificios::class, 'targetAttribute' => ['id_edificio' => 'id_edificio']],
        ];
    }

    /** URL absoluta de la encuesta pública que codifica el QR; null si falta la URL base configurada. */
    public function getUrlEncuesta(): ?string
    {
        return QrSanitario::urlEncuesta((string) $this->codigo_qr);
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id_sanitario' => 'Id Sanitario',
            'id_edificio' => 'Id Edificio',
            'nombre' => 'Nombre',
            'tipo' => 'Tipo',
            'ubicacion' => 'Ubicacion',
            'codigo_qr' => 'Código QR',
            'estado' => 'Estado',
        ];
    }

    /**
     * Gets query for [[Edificio]].
     *
     * @return \yii\db\ActiveQuery|EdificiosQuery
     */
    public function getEdificio()
    {
        return $this->hasOne(Edificios::class, ['id_edificio' => 'id_edificio']);
    }

    /**
     * Gets query for [[EvaluacionesSatisfaccions]].
     *
     * @return \yii\db\ActiveQuery|EvaluacionesSatisfaccionQuery
     */
    public function getEvaluacionesSatisfaccions()
    {
        return $this->hasMany(EvaluacionesSatisfaccion::class, ['id_sanitario' => 'id_sanitario']);
    }

    /**
     * Gets query for [[MovimientosInventarios]].
     *
     * @return \yii\db\ActiveQuery|MovimientosInventarioQuery
     */
    public function getMovimientosInventarios()
    {
        return $this->hasMany(MovimientosInventario::class, ['id_sanitario' => 'id_sanitario']);
    }

    /**
     * Gets query for [[Reportes]].
     *
     * @return \yii\db\ActiveQuery|ReportesQuery
     */
    public function getReportes()
    {
        return $this->hasMany(Reportes::class, ['id_sanitario' => 'id_sanitario']);
    }

    /**
     * Gets query for [[RondasProgramadas]].
     *
     * @return \yii\db\ActiveQuery|RondasProgramadasQuery
     */
    public function getRondasProgramadas()
    {
        return $this->hasMany(RondasProgramadas::class, ['id_sanitario' => 'id_sanitario']);
    }

    /**
     * Gets query for [[Servicios]].
     *
     * @return \yii\db\ActiveQuery|ServiciosQuery
     */
    public function getServicios()
    {
        return $this->hasMany(Servicios::class, ['id_sanitario' => 'id_sanitario']);
    }

    /**
     * Gets query for [[Verificaciones]].
     *
     * @return \yii\db\ActiveQuery|VerificacionesQuery
     */
    public function getVerificaciones()
    {
        return $this->hasMany(Verificaciones::class, ['id_sanitario' => 'id_sanitario']);
    }

    /**
     * {@inheritdoc}
     * @return SanitariosQuery the active query used by this AR class.
     */
    public static function find()
    {
        return new SanitariosQuery(get_called_class());
    }

}
