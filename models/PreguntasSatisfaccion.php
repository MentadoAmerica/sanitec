<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "preguntas_satisfaccion".
 *
 * @property int $id_pregunta
 * @property string $pregunta
 * @property string|null $categoria
 * @property int $estado
 * @property string|null $opciones_json
 * @property int $escala_min
 * @property int $escala_max
 * @property string|null $clave
 * @property string|null $tipo_respuesta
 * @property int $obligatoria
 * @property int $orden
 * @property int $version_encuesta
 * @property int|null $condicion_origen_id
 * @property string|null $condicion_operador
 * @property string|null $condicion_opciones_json
 *
 * @property RespuestasSatisfaccion[] $respuestasSatisfaccions
 */
class PreguntasSatisfaccion extends \yii\db\ActiveRecord
{
    public const VERSION_ACTUAL = 2;

    public static function tableName()
    {
        return 'preguntas_satisfaccion';
    }

    public function rules()
    {
        return [
            [['pregunta'], 'required'],
            [['estado'], 'default', 'value' => 1],
            [['escala_min'], 'default', 'value' => 1],
            [['escala_max'], 'default', 'value' => 5],
            [['estado', 'escala_min', 'escala_max'], 'integer'],
            [['estado'], 'in', 'range' => [0, 1]],
            [['pregunta'], 'string'],
            [['opciones_json'], 'string'],
            [['categoria'], 'string', 'max' => 50],
            [['escala_min'], 'integer', 'min' => 1, 'max' => 10],
            [['escala_max'], 'integer', 'min' => 2, 'max' => 10],
            [['escala_max'], 'compare', 'compareAttribute' => 'escala_min', 'operator' => '>='],
        ];
    }

    public function attributeLabels()
    {
        return [
            'id_pregunta' => 'Id Pregunta',
            'pregunta' => 'Pregunta',
            'categoria' => 'Categoría',
            'estado' => 'Estado',
            'opciones_json' => 'Opciones',
            'escala_min' => 'Valor mínimo',
            'escala_max' => 'Valor máximo',
        ];
    }

    public function getOptions(): array
    {
        if ($this->opciones_json === null || $this->opciones_json === '') {
            return [];
        }

        $options = json_decode($this->opciones_json, true);
        if (!is_array($options)) {
            return [];
        }

        $normalized = [];
        foreach ($options as $value => $label) {
            if (is_numeric($value) && is_string($label)) {
                $normalized[(int) $value] = $label;
            }
        }

        return $normalized;
    }

    public function getRespuestasSatisfaccions()
    {
        return $this->hasMany(RespuestasSatisfaccion::class, ['id_pregunta' => 'id_pregunta']);
    }

    /** Pregunta de la encuesta anterior (sin tipo de respuesta nuevo): solo consulta histórica. */
    public function esHistorica(): bool
    {
        return !in_array($this->tipo_respuesta, EncuestaNucleo::TIPOS, true);
    }

    public function getOpciones()
    {
        return $this->hasMany(OpcionesSatisfaccion::class, ['id_pregunta' => 'id_pregunta'])->orderBy(['orden' => SORT_ASC, 'id_opcion' => SORT_ASC]);
    }

    public function getCategorias()
    {
        return $this->hasMany(CategoriasOpcionesSatisfaccion::class, ['id_pregunta' => 'id_pregunta'])->orderBy(['orden' => SORT_ASC, 'id_categoria' => SORT_ASC]);
    }

    public function getPreguntaOrigen()
    {
        return $this->hasOne(self::class, ['id_pregunta' => 'condicion_origen_id']);
    }

    /** @return int[] ids de opción de la condición de visibilidad */
    public function getCondicionOpcionesIds(): array
    {
        $lista = json_decode((string) $this->condicion_opciones_json, true);

        return is_array($lista) ? array_values(array_map('intval', $lista)) : [];
    }

    public function tieneRespuestas(): bool
    {
        return RespuestasSatisfaccion::find()->where(['id_pregunta' => $this->id_pregunta])->exists();
    }

    public static function tipoEtiqueta(?string $tipo): string
    {
        return [
            EncuestaNucleo::TIPO_ESCALA => 'Escala',
            EncuestaNucleo::TIPO_UNICA => 'Selección única',
            EncuestaNucleo::TIPO_MULTIPLE => 'Selección múltiple',
        ][$tipo] ?? 'Anterior';
    }

    public static function operadorEtiqueta(?string $operador): string
    {
        return [
            EncuestaNucleo::OP_ALGUNA_DE => 'Se selecciona alguna de',
            EncuestaNucleo::OP_NINGUNA_DE => 'No se selecciona ninguna de',
            EncuestaNucleo::OP_ALGUNA_EXCEPTO => 'Se selecciona alguna distinta de',
        ][$operador] ?? '';
    }

    /** Pregunta, opciones y condición en el formato que usa EncuestaNucleo (solo opciones activas). */
    public function aEsquema(): array
    {
        $opciones = [];
        foreach ($this->opciones as $o) {
            if ((int) $o->estado !== 1) {
                continue;
            }
            $opciones[(int) $o->id_opcion] = [
                'id' => (int) $o->id_opcion,
                'texto' => $o->texto,
                'valor' => $o->valor !== null ? (int) $o->valor : null,
                'excluyente' => (int) $o->excluyente === 1,
                'requiere_texto' => (int) $o->requiere_texto === 1,
                'categoria' => $o->id_categoria !== null ? (int) $o->id_categoria : null,
            ];
        }

        return [
            'id' => (int) $this->id_pregunta,
            'clave' => $this->clave,
            'texto' => $this->pregunta,
            'tipo' => $this->tipo_respuesta,
            'obligatoria' => (int) $this->obligatoria === 1,
            'condicion' => $this->condicion_origen_id !== null && $this->condicion_operador !== null
                ? [
                    'origen' => (int) $this->condicion_origen_id,
                    'operador' => $this->condicion_operador,
                    'opciones' => $this->getCondicionOpcionesIds(),
                ]
                : null,
            'opciones' => $opciones,
        ];
    }

}
