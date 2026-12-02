<?php

namespace app\controllers;

use Yii;
use app\models\Esquema;
use app\models\PreguntasVerificacion;
use app\models\RespuestasVerificacion;
use app\models\SeccionesVerificacion;
use app\models\TiposReporte;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\db\IntegrityException;

class PreguntasVerificacionController extends Controller
{
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    [
                        'allow' => true,
                        'roles' => ['@'],
                        'matchCallback' => function () {
                            return (int) Yii::$app->user->identity->id_rol === 1;
                        },
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'delete' => ['post'],
                    'cambiar-estado' => ['post'],
                ],
            ],
        ];
    }

    public function actionIndex()
    {
        $filtro = (string) $this->request->get('estado', 'todas');
        $query = PreguntasVerificacion::find()->orderBy(['orden' => SORT_ASC, 'id_pregunta' => SORT_ASC]);
        if ($filtro === 'activas') {
            $query->andWhere(['estado' => 1]);
        } elseif ($filtro === 'inactivas') {
            $query->andWhere(['estado' => 0]);
        } else {
            $filtro = 'todas';
        }
        $preguntas = $query->all();

        $configurable = Esquema::cuestionarioConfigurable();
        $secciones = [];
        if ($configurable) {
            foreach (SeccionesVerificacion::find()->orderBy(['orden' => SORT_ASC, 'id_seccion' => SORT_ASC])->all() as $s) {
                $secciones['s' . $s->id_seccion] = ['modelo' => $s, 'nombre' => $s->nombre, 'activa' => (int) $s->estado === 1, 'preguntas' => []];
            }
        } else {
            foreach (PreguntasVerificacion::SECCIONES_BASE as $clave => $nombre) {
                $secciones[$clave] = ['modelo' => null, 'nombre' => $nombre, 'activa' => true, 'preguntas' => []];
            }
        }
        $sinSeccion = [];
        foreach ($preguntas as $p) {
            $clave = $configurable ? 's' . (int) $p->id_seccion : ($p->categoria ?: 'limpieza');
            if (isset($secciones[$clave])) {
                $secciones[$clave]['preguntas'][] = $p;
            } else {
                $sinSeccion[] = $p;
            }
        }

        return $this->render('listado', [
            'secciones' => $secciones,
            'sinSeccion' => $sinSeccion,
            'filtro' => $filtro,
            'configurable' => $configurable,
            'tiposReporte' => $this->opcionesTiposReporte(true),
        ]);
    }

    public function actionCreate()
    {
        $model = new PreguntasVerificacion();
        $model->obligatoria = 1;
        $model->estado = 1;
        $model->categoria = 'limpieza';
        $model->orden = (int) PreguntasVerificacion::find()->max('orden') + 1;
        if ($model->hasAttribute('id_seccion')) {
            $model->id_seccion = (int) $this->request->get('id_seccion', 0) ?: null;
        }

        if ($this->request->isPost) {
            $this->procesarPost($model);
            if (!$model->hasErrors() && $model->save()) {
                Yii::$app->session->setFlash('success', 'Pregunta creada correctamente.');
                return $this->redirect(['index']);
            }
        }

        return $this->render('editor', [
            'model' => $model,
            'tiposReporte' => $this->opcionesTiposReporte(),
            'esNuevo' => true,
        ]);
    }

    public function actionUpdate($id_pregunta)
    {
        $model = $this->findModel($id_pregunta);

        if ($this->request->isPost) {
            $this->procesarPost($model);
            if (!$model->hasErrors() && $model->save()) {
                Yii::$app->session->setFlash('success', 'Pregunta actualizada correctamente.');
                return $this->redirect(['index']);
            }
        }

        return $this->render('editor', [
            'model' => $model,
            'tiposReporte' => $this->opcionesTiposReporte(),
            'esNuevo' => false,
        ]);
    }

    public function actionDelete($id_pregunta)
    {
        $model = $this->findModel($id_pregunta);
        if ($model->esPreguntaControl()) {
            Yii::$app->session->setFlash('error', 'La pregunta de control de daños especiales no se puede eliminar. Puedes editar su texto.');
            return $this->redirect(['index']);
        }
        if (RespuestasVerificacion::find()->where(['id_pregunta' => $model->id_pregunta])->exists()) {
            Yii::$app->session->setFlash('error',
                'No se puede eliminar porque ya tiene respuestas registradas. Puedes desactivarla para conservar el historial.');
            return $this->redirect(['index']);
        }
        try {
            $model->delete();
            Yii::$app->session->setFlash('success', 'Pregunta eliminada.');
        } catch (IntegrityException $e) {
            Yii::$app->session->setFlash('error',
                'No se puede eliminar porque ya tiene respuestas registradas. Puedes desactivarla.');
        }
        return $this->redirect(['index']);
    }

    /** Activa o desactiva una pregunta sin perder sus respuestas históricas. */
    public function actionCambiarEstado($id_pregunta)
    {
        $model = $this->findModel($id_pregunta);
        if ($model->esPreguntaControl() && (int) $model->estado === 1) {
            Yii::$app->session->setFlash('error', 'La pregunta de control de daños especiales debe permanecer activa.');
            return $this->redirect(['index']);
        }
        $model->estado = (int) $model->estado === 1 ? 0 : 1;
        if ($model->save(true, ['estado'])) {
            Yii::$app->session->setFlash('success', $model->estado ? 'Pregunta activada.' : 'Pregunta desactivada.');
        } else {
            Yii::$app->session->setFlash('error', implode(' ', $model->getFirstErrors()));
        }

        return $this->redirect(['index']);
    }

    private function procesarPost(PreguntasVerificacion $model): void
    {
        $post = $this->request->post('PreguntasVerificacion', []);
        $post = is_array($post) ? $post : [];
        $configurable = Esquema::cuestionarioConfigurable();
        $esControl = $model->esPreguntaControl();

        $model->pregunta = trim((string) ($post['pregunta'] ?? ''));
        $model->orden = max(0, (int) ($post['orden'] ?? 0));
        $model->obligatoria = $esControl || !empty($post['obligatoria']) ? 1 : 0;
        $model->estado = $esControl || !empty($post['estado']) ? 1 : 0;

        if ($configurable) {
            $model->id_seccion = (int) ($post['id_seccion'] ?? 0) ?: null;
        } else {
            $categoria = (string) ($post['categoria'] ?? 'limpieza');
            $model->categoria = array_key_exists($categoria, PreguntasVerificacion::SECCIONES_BASE) ? $categoria : 'limpieza';
        }

        $filas = json_decode((string) $this->request->post('opciones_json', '[]'), true);
        if (!is_array($filas) || $filas === []) {
            $model->addError('opciones_json', 'Agrega al menos una opción de respuesta.');
            return;
        }

        $actuales = $model->getOptions();
        $siguiente = $model->maxClaveOpcionUsada() + 1;
        $tiposValidos = array_map('intval', TiposReporte::find()->select('id_tipo_reporte')->where(['estado' => 1])->column());

        $opciones = [];
        $triggers = [];
        $especiales = [];
        foreach ($filas as $i => $fila) {
            $n = $i + 1;
            if (!is_array($fila)) {
                continue;
            }
            $texto = trim((string) ($fila['texto'] ?? ''));
            if ($texto === '') {
                continue;
            }
            if (mb_strlen($texto) > 255) {
                $model->addError('opciones_json', "La opción {$n} excede 255 caracteres.");
                continue;
            }
            // las claves existentes se conservan; las nuevas nunca reutilizan claves retiradas
            $clave = (string) ($fila['clave'] ?? '');
            if ($clave === '' || !array_key_exists($clave, $actuales) || isset($opciones[$clave])) {
                $clave = (string) $siguiente++;
            }
            $opciones[$clave] = $texto;

            $accion = (string) ($fila['accion'] ?? 'ninguna');
            if ($accion === 'especial') {
                if (!$configurable) {
                    $model->addError('opciones_json', 'Para enviar respuestas al cuestionario especial aplica primero las migraciones pendientes.');
                    continue;
                }
                $especiales[] = $clave;
            } elseif ($accion === 'reporte') {
                $ids = array_values(array_unique(array_map('intval', is_array($fila['tipos'] ?? null) ? $fila['tipos'] : [])));
                $ids = array_values(array_intersect($ids, $tiposValidos));
                if ($ids === []) {
                    $model->addError('opciones_json', "Selecciona al menos un tipo de reporte activo para la opción «{$texto}».");
                    continue;
                }
                $triggers[$clave] = $ids;
            }
        }

        if ($opciones === []) {
            $model->addError('opciones_json', 'Agrega al menos una opción con texto.');
            return;
        }
        if ($esControl && ($especiales === [] || count($especiales) === count($opciones))) {
            $model->addError('opciones_json', 'La pregunta de control necesita al menos una opción que envíe al cuestionario especial y otra que no.');
        }
        if ($esControl && $triggers !== []) {
            $model->addError('opciones_json', 'La pregunta de control no genera reportes directamente; los daños se registran en el cuestionario especial.');
        }

        $model->opciones_json = json_encode((object) $opciones, JSON_UNESCAPED_UNICODE);
        $model->respuestas_reporte_json = json_encode((object) $triggers, JSON_UNESCAPED_UNICODE);
        if ($model->hasAttribute('respuestas_especial_json')) {
            $model->respuestas_especial_json = json_encode($especiales);
        }
    }

    /** @return array<int, string> id => nombre (área entre paréntesis) */
    private function opcionesTiposReporte(bool $incluirInactivos = false): array
    {
        $query = TiposReporte::find()->orderBy(['nombre' => SORT_ASC]);
        if (!$incluirInactivos) {
            $query->where(['estado' => 1]);
        }
        $opciones = [];
        foreach ($query->all() as $t) {
            $opciones[(int) $t->id_tipo_reporte] = $t->nombre . ' (' . (TiposReporte::AREAS[$t->area_responsable] ?? $t->area_responsable) . ')';
        }

        return $opciones;
    }

    protected function findModel($id_pregunta)
    {
        if (($model = PreguntasVerificacion::findOne(['id_pregunta' => $id_pregunta])) !== null) {
            return $model;
        }
        throw new NotFoundHttpException('La pregunta no existe.');
    }
}