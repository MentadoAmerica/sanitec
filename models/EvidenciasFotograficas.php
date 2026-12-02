<?php

namespace app\models;

use Yii;

/**
 * Evidencia fotográfica almacenada de forma privada (ver ServicioEvidencias y EvidenciasController).
 *
 * @property int $id_evidencia
 * @property string $ruta
 * @property string|null $nombre_original
 * @property string $mime
 * @property int $tamano
 * @property int|null $ancho
 * @property int|null $alto
 * @property int|null $id_verificacion
 * @property int|null $id_reporte
 * @property int|null $id_reporte_dano
 * @property int|null $id_observacion
 * @property int|null $id_usuario_sube
 * @property string $fecha_hora
 */
class EvidenciasFotograficas extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return 'evidencias_fotograficas';
    }

    public function rules()
    {
        return [
            [['nombre_original', 'ancho', 'alto', 'id_verificacion', 'id_reporte', 'id_reporte_dano', 'id_observacion', 'id_usuario_sube'], 'default', 'value' => null],
            [['ruta', 'mime', 'tamano', 'fecha_hora'], 'required'],
            [['ruta'], 'match', 'pattern' => '#^privado/\d{4}/\d{2}/[a-f0-9]{32}\.(jpg|png|webp)$#'],
            [['ruta'], 'unique'],
            [['nombre_original'], 'string', 'max' => 255],
            [['mime'], 'in', 'range' => ['image/jpeg', 'image/png', 'image/webp']],
            [['tamano'], 'integer', 'min' => 1, 'max' => ServicioEvidencias::MAX_BYTES],
            [['ancho', 'alto', 'id_verificacion', 'id_reporte', 'id_reporte_dano', 'id_observacion', 'id_usuario_sube'], 'integer'],
            [['fecha_hora'], 'datetime', 'format' => 'php:Y-m-d H:i:s'],
            [['id_verificacion'], 'exist', 'skipOnEmpty' => true, 'targetClass' => Verificaciones::class, 'targetAttribute' => ['id_verificacion' => 'id_verificacion']],
            [['id_reporte'], 'exist', 'skipOnEmpty' => true, 'targetClass' => Reportes::class, 'targetAttribute' => ['id_reporte' => 'id_reporte']],
            [['id_reporte_dano'], 'exist', 'skipOnEmpty' => true, 'targetClass' => ReportesDanos::class, 'targetAttribute' => ['id_reporte_dano' => 'id_reporte_dano']],
            [['id_observacion'], 'exist', 'skipOnEmpty' => true, 'targetClass' => ObservacionesReporte::class, 'targetAttribute' => ['id_observacion' => 'id_observacion']],
        ];
    }

    /**
     * Valida, almacena y registra una fotografía. Lanza excepción si el registro no es válido.
     */
    public static function registrar(\yii\web\UploadedFile $archivo, array $validacion, array $vinculos): self
    {
        $ruta = ServicioEvidencias::guardar($archivo, $validacion);
        $evidencia = new self();
        $evidencia->ruta = $ruta;
        $evidencia->nombre_original = mb_substr(basename((string) $archivo->name), 0, 255);
        $evidencia->mime = $validacion['mime'];
        $evidencia->tamano = (int) $archivo->size;
        $evidencia->ancho = (int) $validacion['ancho'];
        $evidencia->alto = (int) $validacion['alto'];
        $evidencia->id_usuario_sube = Yii::$app->user->isGuest ? null : (int) Yii::$app->user->id;
        $evidencia->fecha_hora = date('Y-m-d H:i:s');
        foreach (['id_verificacion', 'id_reporte', 'id_reporte_dano', 'id_observacion'] as $campo) {
            if (isset($vinculos[$campo])) {
                $evidencia->$campo = (int) $vinculos[$campo];
            }
        }
        if (!$evidencia->save()) {
            throw new \RuntimeException('No se pudo registrar la evidencia: ' . implode(' ', $evidencia->getFirstErrors()));
        }

        return $evidencia;
    }

    public function getUrl(): string
    {
        return (string) ServicioEvidencias::url($this->ruta);
    }
}
