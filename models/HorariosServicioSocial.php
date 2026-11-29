<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "horarios_servicio_social".
 *
 * @property int $id_horario_ss
 * @property string $nombre_turno
 * @property string $dia_semana
 * @property string $hora_inicio
 * @property string $hora_fin
 * @property int $estado
 *
 * @property AlumnoHorariosSs[] $alumnoHorariosSses
 * @property RondasProgramadas[] $rondasProgramadas
 */
class HorariosServicioSocial extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return 'horarios_servicio_social';
    }

    public function rules()
    {
        return [
            [['estado'], 'default', 'value' => 1],
            [['nombre_turno', 'dia_semana', 'hora_inicio', 'hora_fin'], 'required'],
            [['hora_inicio', 'hora_fin'], 'safe'],
            [['estado'], 'integer'],
            [['nombre_turno'], 'string', 'max' => 50],
            [['dia_semana'], 'string', 'max' => 15],
            [['nombre_turno'], 'in',
                'range' => ['Matutino', 'Vespertino'],
                'message' => 'El turno debe ser Matutino o Vespertino.',
            ],
            [['hora_inicio'], 'validarHorario'],
        ];
    }

    /**
     * valida que:
     *   - hora_fin > hora_inicio
     *   - no exista otro horario del mismo turno y día que se solape
     */
    public function validarHorario($attribute, $params)
    {
        if ($this->hasErrors()) {
            return;
        }

        if (empty($this->hora_inicio) || empty($this->hora_fin)) {
            return;
        }

        // 1. hora_fin debe ser mayor a hora_inicio
        if (strtotime($this->hora_fin) <= strtotime($this->hora_inicio)) {
            $this->addError('hora_fin', 'La hora de término debe ser posterior a la hora de inicio.');
            return;
        }

        // 2. no debe solaparse con otro horario del mismo turno y día
        //    condición de solape: (nuevo_inicio < existente_fin) AND (nuevo_fin > existente_inicio)
        $query = self::find()
            ->where(['dia_semana' => $this->dia_semana])
            ->andWhere(['nombre_turno' => $this->nombre_turno])
            ->andWhere(['estado' => 1])
            ->andWhere(['<', 'hora_inicio', $this->hora_fin])
            ->andWhere(['>', 'hora_fin', $this->hora_inicio]);

        if (!$this->isNewRecord && !empty($this->id_horario_ss)) {
            $query->andWhere(['<>', 'id_horario_ss', $this->id_horario_ss]);
        }

        $conflicto = $query->one();
        if ($conflicto !== null) {
            $this->addError($attribute, sprintf(
                'Ya existe un horario %s del %s de %s a %s que se cruza con este bloque.',
                mb_strtolower($this->nombre_turno, 'UTF-8'),
                mb_strtolower($this->dia_semana, 'UTF-8'),
                substr($conflicto->hora_inicio, 0, 5),
                substr($conflicto->hora_fin, 0, 5)
            ));
        }
    }

    public function attributeLabels()
    {
        return [
            'id_horario_ss' => 'ID',
            'nombre_turno' => 'Turno',
            'dia_semana' => 'Día',
            'hora_inicio' => 'Hora de inicio',
            'hora_fin' => 'Hora de término',
            'estado' => 'Estado',
        ];
    }

    public function getAlumnoHorariosSses()
    {
        return $this->hasMany(AlumnoHorariosSs::class, ['id_horario_ss' => 'id_horario_ss']);
    }

    public function getRondasProgramadas()
    {
        return $this->hasMany(RondasProgramadas::class, ['id_horario_ss' => 'id_horario_ss']);
    }

    public static function find()
    {
        return new HorariosServicioSocialQuery(get_called_class());
    }
}