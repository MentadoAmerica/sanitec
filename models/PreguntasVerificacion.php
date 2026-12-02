<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "preguntas_verificacion".
 *
 * @property int $id_pregunta
 * @property string $pregunta
 * @property string|null $categoria
 * @property string|null $tipo_respuesta
 * @property string|null $opciones_json
 * @property string|null $respuestas_reporte_json
 * @property int $orden
 * @property int $obligatoria
 * @property int $estado
 * @property int|null $id_seccion                 (migración m261130_000001)
 * @property string|null $clave_funcion            (migración m261130_000001)
 * @property string|null $respuestas_especial_json (migración m261130_000001)
 *
 * @property RespuestasVerificacion[] $respuestasVerificacions
 * @property SeccionesVerificacion|null $seccion
 */
class PreguntasVerificacion extends \yii\db\ActiveRecord
{
    /** Identificador funcional estable de la pregunta final de control de daños especiales. */
    public const CLAVE_CONTROL_DANOS = 'control_danos_especiales';

    /** Secciones originales (se usan mientras no exista la tabla secciones_verificacion). */
    public const SECCIONES_BASE = [
        'limpieza' => 'Limpieza y condiciones',
        'abastecimiento' => 'Abastecimiento',
        'mantenimiento' => 'Funcionamiento y mantenimiento',
    ];

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'preguntas_verificacion';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        $reglas = [
            [['categoria', 'tipo_respuesta', 'opciones_json', 'respuestas_reporte_json'], 'default', 'value' => null],
            [['orden'], 'default', 'value' => 0],
            [['estado', 'obligatoria'], 'default', 'value' => 1],
            [['pregunta'], 'trim'],
            [['pregunta'], 'required', 'message' => 'La pregunta es obligatoria.'],
            [['pregunta'], 'string', 'max' => 1000],
            [['opciones_json', 'respuestas_reporte_json'], 'string'],
            [['orden'], 'integer', 'min' => 0, 'max' => 9999],
            [['obligatoria', 'estado'], 'in', 'range' => [0, 1]],
            [['categoria'], 'string', 'max' => 50],
            [['tipo_respuesta'], 'string', 'max' => 30],
            [['opciones_json'], 'validarOpciones', 'skipOnEmpty' => false],
        ];

        if ($this->hasAttribute('id_seccion')) {
            $reglas[] = [['clave_funcion', 'respuestas_especial_json'], 'default', 'value' => null];
            $reglas[] = [['id_seccion'], 'required', 'message' => 'Selecciona una sección.'];
            $reglas[] = [['id_seccion'], 'integer'];
            $reglas[] = [['id_seccion'], 'exist', 'targetClass' => SeccionesVerificacion::class, 'targetAttribute' => ['id_seccion' => 'id_seccion']];
            $reglas[] = [['clave_funcion'], 'string', 'max' => 50];
            $reglas[] = [['clave_funcion'], 'unique'];
            $reglas[] = [['respuestas_especial_json'], 'string'];
        }

        return $reglas;
    }

    public function validarOpciones($attribute): void
    {
        if (count($this->getOptions()) < 1) {
            $this->addError($attribute, 'Agrega al menos una opción de respuesta.');
        }
    }

    public function beforeSave($insert)
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }
        // mantiene "categoria" sincronizada con la clave de la sección (compatibilidad con consultas existentes)
        if ($this->hasAttribute('id_seccion') && $this->id_seccion) {
            $seccion = SeccionesVerificacion::findOne((int) $this->id_seccion);
            if ($seccion !== null) {
                $this->categoria = $seccion->clave;
            }
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id_pregunta' => 'ID',
            'pregunta' => 'Pregunta',
            'categoria' => 'Categoría',
            'tipo_respuesta' => 'Tipo de respuesta',
            'opciones_json' => 'Opciones',
            'respuestas_reporte_json' => 'Respuestas que generan reporte',
            'orden' => 'Orden',
            'obligatoria' => 'Obligatoria',
            'estado' => 'Estado',
            'id_seccion' => 'Sección',
            'clave_funcion' => 'Función especial',
            'respuestas_especial_json' => 'Respuestas que requieren el cuestionario especial',
        ];
    }

    /**
     * Gets query for [[RespuestasVerificacions]].
     *
     * @return \yii\db\ActiveQuery|RespuestasVerificacionQuery
     */
    public function getRespuestasVerificacions()
    {
        return $this->hasMany(RespuestasVerificacion::class, ['id_pregunta' => 'id_pregunta']);
    }

    /**
     * Gets query for [[Seccion]].
     */
    public function getSeccion()
    {
        return $this->hasOne(SeccionesVerificacion::class, ['id_seccion' => 'id_seccion']);
    }

    /**
     * {@inheritdoc}
     * @return PreguntasVerificacionQuery the active query used by this AR class.
     */
    public static function find()
    {
        return new PreguntasVerificacionQuery(get_called_class());
    }

    /** @return array<string, string> clave estable => texto visible */
    public function getOptions(): array
    {
        if (empty($this->opciones_json)) {
            return [];
        }
        $decoded = json_decode($this->opciones_json, true);
        if (!is_array($decoded)) {
            return [];
        }
        $opciones = [];
        foreach ($decoded as $clave => $texto) {
            $opciones[(string) $clave] = (string) $texto;
        }

        return $opciones;
    }

    /** @return array<string, array<int|string>> clave de opción => ids (o nombres heredados) de tipos de reporte */
    public function getReportTriggers(): array
    {
        if (empty($this->respuestas_reporte_json)) {
            return [];
        }
        $decoded = json_decode($this->respuestas_reporte_json, true);
        if (!is_array($decoded)) {
            return [];
        }
        $triggers = [];
        foreach ($decoded as $clave => $lista) {
            $triggers[(string) $clave] = is_array($lista) ? array_values($lista) : [$lista];
        }

        return $triggers;
    }

    /** @return string[] claves de opción que requieren el cuestionario especial */
    public function getRespuestasEspeciales(): array
    {
        if (!$this->hasAttribute('respuestas_especial_json') || empty($this->respuestas_especial_json)) {
            return [];
        }
        $decoded = json_decode((string) $this->respuestas_especial_json, true);

        return is_array($decoded) ? array_map('strval', array_values($decoded)) : [];
    }

    public function requiereEspecial(string $valor): bool
    {
        return in_array($valor, $this->getRespuestasEspeciales(), true);
    }

    public function esPreguntaControl(): bool
    {
        return $this->hasAttribute('clave_funcion') && $this->clave_funcion === self::CLAVE_CONTROL_DANOS;
    }

    /**
     * Tipos de reporte activos que genera una respuesta. Acepta ids (formato actual) o nombres (formato heredado).
     *
     * @return TiposReporte[]
     */
    public function getTiposReporteActivosParaRespuesta(string $valorRespuesta): array
    {
        $lista = $this->getReportTriggers()[$valorRespuesta] ?? [];
        $tipos = [];
        foreach ($lista as $ref) {
            $tipo = (is_int($ref) || ctype_digit((string) $ref))
                ? TiposReporte::findOne(['id_tipo_reporte' => (int) $ref, 'estado' => 1])
                : TiposReporte::findOne(['nombre' => (string) $ref, 'estado' => 1]);
            if ($tipo !== null) {
                $tipos[(int) $tipo->id_tipo_reporte] = $tipo;
            }
        }

        return array_values($tipos);
    }

    /**
     * Ids de tipos de reporte configurados para una opción (resuelve nombres heredados a ids).
     *
     * @return int[]
     */
    public function getIdsTiposReporteParaRespuesta(string $valorRespuesta): array
    {
        $ids = [];
        foreach ($this->getReportTriggers()[$valorRespuesta] ?? [] as $ref) {
            if (is_int($ref) || ctype_digit((string) $ref)) {
                $ids[] = (int) $ref;
                continue;
            }
            $id = TiposReporte::find()->select('id_tipo_reporte')->where(['nombre' => (string) $ref])->scalar();
            if ($id) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Mayor clave numérica de opción usada alguna vez (opciones actuales y respuestas históricas),
     * para no reutilizar claves retiradas y preservar el significado histórico de las respuestas.
     */
    public function maxClaveOpcionUsada(): int
    {
        $max = 0;
        foreach (array_keys($this->getOptions()) as $clave) {
            if (ctype_digit($clave)) {
                $max = max($max, (int) $clave);
            }
        }
        if (!$this->isNewRecord) {
            foreach ((new \yii\db\Query())
                ->select('respuesta')
                ->distinct()
                ->from('{{%respuestas_verificacion}}')
                ->where(['id_pregunta' => (int) $this->id_pregunta])
                ->column() as $valor) {
                if (ctype_digit((string) $valor)) {
                    $max = max($max, (int) $valor);
                }
            }
        }

        return $max;
    }

    /**
     * Secciones activas con sus preguntas activas (sin la pregunta de control), en orden.
     *
     * @return array<int, array{clave: string, nombre: string, letra: string, preguntas: PreguntasVerificacion[]}>
     */
    public static function findActivasAgrupadas(): array
    {
        $secciones = [];
        if (Esquema::cuestionarioConfigurable()) {
            $lista = SeccionesVerificacion::find()
                ->where(['estado' => 1])
                ->orderBy(['orden' => SORT_ASC, 'id_seccion' => SORT_ASC])
                ->all();
            foreach ($lista as $s) {
                $secciones['s' . $s->id_seccion] = ['clave' => 's' . $s->id_seccion, 'nombre' => $s->nombre, 'preguntas' => []];
            }
            $preguntas = self::find()
                ->where(['estado' => 1])
                ->andWhere(['or', ['clave_funcion' => null], ['<>', 'clave_funcion', self::CLAVE_CONTROL_DANOS]])
                ->orderBy(['orden' => SORT_ASC, 'id_pregunta' => SORT_ASC])
                ->all();
            foreach ($preguntas as $p) {
                $clave = 's' . (int) $p->id_seccion;
                if (isset($secciones[$clave])) {
                    $secciones[$clave]['preguntas'][] = $p;
                }
            }
        } else {
            foreach (self::SECCIONES_BASE as $clave => $nombre) {
                $secciones[$clave] = ['clave' => $clave, 'nombre' => $nombre, 'preguntas' => []];
            }
            $preguntas = self::find()
                ->where(['estado' => 1])
                ->orderBy(['orden' => SORT_ASC, 'id_pregunta' => SORT_ASC])
                ->all();
            foreach ($preguntas as $p) {
                $clave = $p->categoria ?: 'limpieza';
                if (!isset($secciones[$clave])) {
                    $secciones[$clave] = ['clave' => $clave, 'nombre' => ucfirst($clave), 'preguntas' => []];
                }
                $secciones[$clave]['preguntas'][] = $p;
            }
        }

        $resultado = [];
        $indice = 0;
        foreach ($secciones as $s) {
            $s['letra'] = chr(ord('A') + min($indice, 25));
            $resultado[] = $s;
            $indice++;
        }

        return $resultado;
    }

    /** Preguntas activas que forman parte del cuestionario (incluye la de control). @return self[] */
    public static function findActivasDelCuestionario(): array
    {
        $preguntas = [];
        foreach (self::findActivasAgrupadas() as $seccion) {
            foreach ($seccion['preguntas'] as $p) {
                $preguntas[(int) $p->id_pregunta] = $p;
            }
        }
        $control = self::findPreguntaControl();
        if ($control !== null) {
            $preguntas[(int) $control->id_pregunta] = $control;
        }

        return $preguntas;
    }

    /** Pregunta final de control (solo con el esquema configurable). */
    public static function findPreguntaControl(): ?self
    {
        if (!Esquema::cuestionarioConfigurable()) {
            return null;
        }

        return self::find()->where(['clave_funcion' => self::CLAVE_CONTROL_DANOS])->one();
    }
}
