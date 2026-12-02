<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "respuestas_satisfaccion".
 *
 * @property int $id_respuesta
 * @property int $id_evaluacion
 * @property int $id_pregunta
 * @property string|null $respuesta
 *
 * @property EvaluacionesSatisfaccion $evaluacion
 * @property PreguntasSatisfaccion $pregunta
 */
class RespuestasSatisfaccion extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return 'respuestas_satisfaccion';
    }

    public function rules()
    {
        $reglas = [
            [['id_evaluacion', 'id_pregunta'], 'required'],
            [['id_evaluacion', 'id_pregunta'], 'integer'],
            [['respuesta'], 'string', 'max' => 255],
            [['id_evaluacion'], 'exist', 'skipOnError' => true, 'targetClass' => EvaluacionesSatisfaccion::class, 'targetAttribute' => ['id_evaluacion' => 'id_evaluacion']],
            [['id_pregunta'], 'exist', 'skipOnError' => true, 'targetClass' => PreguntasSatisfaccion::class, 'targetAttribute' => ['id_pregunta' => 'id_pregunta']],
        ];
        // columnas de la encuesta v2: solo si la migración ya fue aplicada
        if (Esquema::tieneColumna('respuestas_satisfaccion', 'id_opcion')) {
            $reglas[] = [['id_opcion', 'valor_numerico'], 'integer'];
            $reglas[] = [['texto_libre'], 'string', 'max' => 255];
            $reglas[] = [['aplica'], 'in', 'range' => [0, 1]];
            $reglas[] = [['aplica'], 'default', 'value' => 1];
        }

        return $reglas;
    }

    public function attributeLabels()
    {
        return [
            'id_respuesta' => 'Id Respuesta',
            'id_evaluacion' => 'Id Evaluación',
            'id_pregunta' => 'Pregunta',
            'respuesta' => 'Respuesta',
        ];
    }

    public function getEvaluacion()
    {
        return $this->hasOne(EvaluacionesSatisfaccion::class, ['id_evaluacion' => 'id_evaluacion']);
    }

    public function getPregunta()
    {
        return $this->hasOne(PreguntasSatisfaccion::class, ['id_pregunta' => 'id_pregunta']);
    }

    public static function find()
    {
        return new RespuestasSatisfaccionQuery(get_called_class());
    }
}
