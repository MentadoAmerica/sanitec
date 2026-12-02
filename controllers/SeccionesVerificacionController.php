<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\AccesoRol;
use app\models\Esquema;
use app\models\PreguntasVerificacion;
use app\models\SeccionesVerificacion;
use Yii;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * Secciones configurables del cuestionario general (solo administrador).
 * Las secciones no se eliminan: se desactivan para conservar el historial.
 */
class SeccionesVerificacionController extends Controller
{
    public function behaviors()
    {
        return [
            'access' => AccesoRol::filtro([AccesoRol::ADMIN]),
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => ['cambiar-estado' => ['POST']],
            ],
        ];
    }

    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        if (!Esquema::cuestionarioConfigurable()) {
            Yii::$app->session->setFlash('error', 'Las secciones configurables requieren aplicar la migración m261130_000001_cuestionarios_configurables.');
            $this->redirect(['/preguntas-verificacion/index']);
            return false;
        }

        return true;
    }

    public function actionIndex()
    {
        $secciones = SeccionesVerificacion::find()->orderBy(['orden' => SORT_ASC, 'id_seccion' => SORT_ASC])->all();
        $conteos = [];
        foreach ($secciones as $s) {
            $conteos[(int) $s->id_seccion] = [
                'activas' => (int) PreguntasVerificacion::find()->where(['id_seccion' => $s->id_seccion, 'estado' => 1])->count(),
                'total' => (int) PreguntasVerificacion::find()->where(['id_seccion' => $s->id_seccion])->count(),
            ];
        }

        return $this->render('@app/views/preguntas-verificacion/secciones', [
            'secciones' => $secciones,
            'conteos' => $conteos,
        ]);
    }

    public function actionCreate()
    {
        $model = new SeccionesVerificacion();
        $model->estado = 1;
        $model->orden = (int) SeccionesVerificacion::find()->max('orden') + 1;

        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Sección creada.');
            return $this->redirect(['index']);
        }

        return $this->render('@app/views/preguntas-verificacion/seccion-form', ['model' => $model]);
    }

    public function actionUpdate($id_seccion)
    {
        $model = $this->findModel((int) $id_seccion);
        $claveOriginal = $model->clave;

        if ($this->request->isPost && $model->load($this->request->post())) {
            // la clave es un identificador estable: no se modifica después de crearse
            $model->clave = $claveOriginal;
            $control = PreguntasVerificacion::findPreguntaControl();
            if ((int) $model->estado === 0 && $control !== null && (int) $control->id_seccion === (int) $model->id_seccion) {
                $model->addError('estado', 'Esta sección contiene la pregunta final de control; no puede desactivarse.');
            } elseif ($model->save()) {
                Yii::$app->session->setFlash('success', 'Sección actualizada.');
                return $this->redirect(['index']);
            }
        }

        return $this->render('@app/views/preguntas-verificacion/seccion-form', ['model' => $model]);
    }

    public function actionCambiarEstado($id_seccion)
    {
        $model = $this->findModel((int) $id_seccion);
        $nuevo = (int) $model->estado === 1 ? 0 : 1;
        if ($nuevo === 0) {
            $control = PreguntasVerificacion::findPreguntaControl();
            if ($control !== null && (int) $control->id_seccion === (int) $model->id_seccion) {
                Yii::$app->session->setFlash('error', 'Esta sección contiene la pregunta final de control. Muévela a otra sección antes de desactivarla.');
                return $this->redirect(['index']);
            }
            if ((int) SeccionesVerificacion::find()->where(['estado' => 1])->count() <= 1) {
                Yii::$app->session->setFlash('error', 'Debe quedar al menos una sección activa.');
                return $this->redirect(['index']);
            }
        }
        $model->estado = $nuevo;
        if ($model->save(true, ['estado'])) {
            Yii::$app->session->setFlash('success', $nuevo ? 'Sección activada.' : 'Sección desactivada; sus preguntas dejarán de mostrarse.');
        }

        return $this->redirect(['index']);
    }

    private function findModel(int $id): SeccionesVerificacion
    {
        $model = SeccionesVerificacion::findOne($id);
        if ($model === null) {
            throw new NotFoundHttpException('La sección no existe.');
        }

        return $model;
    }
}
