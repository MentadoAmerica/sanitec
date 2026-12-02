<?php

namespace app\controllers;

use Yii;
use app\models\AlumnoHorariosSs;
use app\models\AlumnoHorariosSsSearch;
use app\models\AlumnosServicioSocial;
use app\models\HorariosServicioSocial;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;
use yii\filters\AccessControl;
use yii\db\IntegrityException;

class AlumnoHorariosSsController extends Controller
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
                            // solo admin
                            return (int) Yii::$app->user->identity->id_rol === 1;
                        },
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'delete' => ['POST'],
                ],
            ],
        ];
    }

    public function actionIndex()
    {
        $searchModel = new AlumnoHorariosSsSearch();
        $dataProvider = $searchModel->search($this->request->queryParams);
        $dataProvider->sort->defaultOrder = ['id_alumno_horario' => SORT_DESC];

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
        ]);
    }

    public function actionView($id_alumno_horario)
    {
        return $this->render('view', [
            'model' => $this->findModel($id_alumno_horario),
        ]);
    }

    public function actionCreate()
    {
        $model = new AlumnoHorariosSs();
        $model->estado = 1;
        $model->fecha_inicio = date('Y-m-d');

        // precarga desde el detalle del alumno o desde un horario
        if ($this->request->isGet) {
            $idAlumno = (int) $this->request->get('id_alumno');
            if ($idAlumno > 0 && AlumnosServicioSocial::find()->where(['id_alumno' => $idAlumno, 'estado' => 1])->exists()) {
                $model->id_alumno = $idAlumno;
            }
            $idHorario = (int) $this->request->get('id_horario_ss');
            if ($idHorario > 0 && HorariosServicioSocial::find()->where(['id_horario_ss' => $idHorario, 'estado' => 1])->exists()) {
                $model->id_horario_ss = $idHorario;
            }
        }

        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Inscripción registrada correctamente.');
            return $this->redirect($this->destino($model));
        }

        return $this->render('create', ['model' => $model]);
    }

    public function actionUpdate($id_alumno_horario)
    {
        $model = $this->findModel($id_alumno_horario);

        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Inscripción actualizada correctamente.');
            return $this->redirect($this->destino($model));
        }

        return $this->render('update', ['model' => $model]);
    }

    public function actionDelete($id_alumno_horario)
    {
        $model = $this->findModel($id_alumno_horario);
        $destino = $this->destino($model);

        try {
            $model->delete();
            Yii::$app->session->setFlash('success', 'Inscripción eliminada correctamente.');
        } catch (IntegrityException $e) {
            Yii::$app->session->setFlash(
                'error',
                'No se puede eliminar esta inscripción porque tiene registros asociados.'
            );
        }

        return $this->redirect($destino);
    }

    /**
     * Destino tras guardar o eliminar según el origen (parámetro `volver`, solo valores conocidos).
     */
    private function destino(AlumnoHorariosSs $model): array
    {
        switch ($this->request->get('volver')) {
            case 'horario':
                return ['/horarios-servicio-social/asignaciones', 'id_horario_ss' => $model->id_horario_ss];
            case 'alumno':
                return ['/alumnos-servicio-social/view', 'id_alumno' => $model->id_alumno];
            default:
                return ['index'];
        }
    }

    protected function findModel($id_alumno_horario)
    {
        if (($model = AlumnoHorariosSs::findOne(['id_alumno_horario' => $id_alumno_horario])) !== null) {
            return $model;
        }
        throw new NotFoundHttpException('La inscripción solicitada no existe.');
    }
}