<?php

namespace app\models;

use yii\base\Model;
use yii\data\ActiveDataProvider;
use app\models\AlumnosServicioSocial;

/**
 * AlumnosServicioSocialSearch represents the model behind the search form of `app\models\AlumnosServicioSocial`.
 */
class AlumnosServicioSocialSearch extends AlumnosServicioSocial
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id_alumno', 'id_usuario', 'estado'], 'integer'],
            [['matricula'], 'safe'],
            ...(\app\models\Esquema::tieneColumna('alumnos_servicio_social', 'nombre') ? [[['nombre', 'apellidos'], 'safe']] : []),
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function scenarios()
    {
        // bypass scenarios() implementation in the parent class
        return Model::scenarios();
    }

    /**
     * Creates data provider instance with search query applied
     *
     * @param array $params
     * @param string|null $formName Form name to be used into `->load()` method.
     *
     * @return ActiveDataProvider
     */
    public function search($params, $formName = null)
    {
        $query = AlumnosServicioSocial::find();

        // add conditions that should always apply here

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
        ]);

        $this->load($params, $formName);

        if (!$this->validate()) {
            // uncomment the following line if you do not want to return any records when validation fails
            // $query->where('0=1');
            return $dataProvider;
        }

        // grid filtering conditions
        $query->andFilterWhere([
            'id_alumno' => $this->id_alumno,
            'id_usuario' => $this->id_usuario,
            'estado' => $this->estado,
        ]);

        $query->andFilterWhere(['like', 'matricula', $this->matricula]);
        if (\app\models\Esquema::tieneColumna('alumnos_servicio_social', 'nombre') && trim((string) $this->nombre) !== '') {
            $texto = trim((string) $this->nombre);
            $query->andWhere(['or',
                ['like', 'nombre', $texto],
                ['like', 'apellidos', $texto],
                ['like', new \yii\db\Expression("CONCAT_WS(' ', nombre, apellidos)"), $texto],
            ]);
        }

        return $dataProvider;
    }
}
