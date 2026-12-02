<?php

namespace app\models;

/**
 * Observación posterior asociada a un reporte (no sobrescribe datos históricos).
 *
 * @property int $id_observacion
 * @property int $id_reporte
 * @property string $tipo
 * @property string $observacion
 * @property int|null $id_verificacion
 * @property int|null $id_usuario
 * @property int|null $id_reporte_relacionado
 * @property string $fecha_hora
 *
 * @property Reportes $reporte
 * @property Usuarios|null $usuario
 * @property EvidenciasFotograficas[] $evidencias
 */
class ObservacionesReporte extends \yii\db\ActiveRecord
{
    public const TIPO_MISMO_DANO = 'mismo_dano';
    public const TIPO_ARTICULO_AGREGADO = 'articulo_agregado';
    public const TIPO_JUSTIFICACION = 'justificacion';
    public const TIPO_ATENCION = 'atencion_articulo';

    public const TIPOS = [
        self::TIPO_MISMO_DANO => 'Mismo daño observado nuevamente',
        self::TIPO_ARTICULO_AGREGADO => 'Artículo afectado agregado',
        self::TIPO_JUSTIFICACION => 'Justificación de reporte independiente',
        self::TIPO_ATENCION => 'Atención de artículo',
    ];

    public static function tableName()
    {
        return 'observaciones_reporte';
    }

    public function rules()
    {
        return [
            [['id_verificacion', 'id_usuario', 'id_reporte_relacionado'], 'default', 'value' => null],
            [['id_reporte', 'tipo', 'observacion', 'fecha_hora'], 'required'],
            [['id_reporte', 'id_verificacion', 'id_usuario', 'id_reporte_relacionado'], 'integer'],
            [['tipo'], 'in', 'range' => array_keys(self::TIPOS)],
            [['observacion'], 'string', 'max' => 5000],
            [['fecha_hora'], 'datetime', 'format' => 'php:Y-m-d H:i:s'],
            [['id_reporte'], 'exist', 'targetClass' => Reportes::class, 'targetAttribute' => ['id_reporte' => 'id_reporte']],
            [['id_reporte_relacionado'], 'exist', 'skipOnEmpty' => true, 'targetClass' => Reportes::class, 'targetAttribute' => ['id_reporte_relacionado' => 'id_reporte']],
            [['id_verificacion'], 'exist', 'skipOnEmpty' => true, 'targetClass' => Verificaciones::class, 'targetAttribute' => ['id_verificacion' => 'id_verificacion']],
        ];
    }

    public function getReporte()
    {
        return $this->hasOne(Reportes::class, ['id_reporte' => 'id_reporte']);
    }

    public function getUsuario()
    {
        return $this->hasOne(Usuarios::class, ['id_usuario' => 'id_usuario']);
    }

    public function getEvidencias()
    {
        return $this->hasMany(EvidenciasFotograficas::class, ['id_observacion' => 'id_observacion']);
    }

    public function getTipoTexto(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }
}
