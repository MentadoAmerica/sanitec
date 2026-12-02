<?php

namespace app\controllers;

use Yii;
use app\models\AlumnosServicioSocial;
use app\models\AlumnosServicioSocialSearch;
use app\models\Usuarios;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;
use yii\filters\AccessControl;
use yii\db\IntegrityException;

class AlumnosServicioSocialController extends Controller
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
                    'delete' => ['POST'],
                    'generar-pin' => ['POST'],
                ],
            ],
        ];
    }

    public function actionIndex()
    {
        $searchModel = new AlumnosServicioSocialSearch();
        $dataProvider = $searchModel->search($this->request->queryParams);
        $dataProvider->sort->defaultOrder = ['id_alumno' => SORT_ASC];

        $totalActivos = (int) AlumnosServicioSocial::find()->where(['estado' => 1])->count();
        $totalInactivos = (int) AlumnosServicioSocial::find()->where(['estado' => 0])->count();

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
            'totalActivos' => $totalActivos,
            'totalInactivos' => $totalInactivos,
        ]);
    }

    public function actionView($id_alumno)
    {
        $model = $this->findModel($id_alumno);

        $turnos = Yii::$app->db->createCommand(
            'SELECT ahs.*, hss.nombre_turno, hss.dia_semana, hss.hora_inicio, hss.hora_fin
             FROM {{%alumno_horarios_ss}} ahs
             INNER JOIN {{%horarios_servicio_social}} hss
                 ON hss.id_horario_ss = ahs.id_horario_ss
             WHERE ahs.id_alumno = :id AND ahs.estado = 1
             ORDER BY hss.dia_semana ASC, hss.hora_inicio ASC',
            [':id' => $id_alumno]
        )->queryAll();

        $verificaciones = (int) Yii::$app->db->createCommand(
            'SELECT COUNT(*) FROM {{%verificaciones}} WHERE id_alumno = :id',
            [':id' => $id_alumno]
        )->queryScalar();

        return $this->render('view', [
            'model' => $model,
            'turnos' => $turnos,
            'verificaciones' => $verificaciones,
        ]);
    }

    public function actionCreate()
    {
        $model = new AlumnosServicioSocial();
        $model->estado = 1;

        // si vienes del flujo de usuarios, precargar el id_usuario
        if ($this->request->isGet) {
            $idUsuario = $this->request->get('id_usuario');
            if (!empty($idUsuario)) {
                $model->id_usuario = (int) $idUsuario;
            }
        }

        if ($this->request->isPost && $model->load($this->request->post())) {
            if ($this->guardarAlumno($model)) {
                Yii::$app->session->setFlash('success', 'Alumno de servicio social registrado correctamente.' . $this->avisoPin($model));
                return $this->redirect(['index']);
            }
        }

        return $this->render('create', ['model' => $model]);
    }   

    public function actionUpdate($id_alumno)
    {
        $model = $this->findModel($id_alumno);

        if ($this->request->isPost && $model->load($this->request->post())) {
            if ($this->guardarAlumno($model)) {
                Yii::$app->session->setFlash('success', 'Alumno de servicio social actualizado correctamente.' . $this->avisoPin($model));
                return $this->redirect(['index']);
            }
        }

        return $this->render('update', ['model' => $model]);
    }

    /**
     * Genera o reemplaza el PIN del alumno con las reglas habituales del modelo (6 dígitos únicos).
     * El PIN nuevo se muestra una sola vez en el detalle mediante un flash de lectura única.
     */
    public function actionGenerarPin($id_alumno)
    {
        $model = $this->findModel($id_alumno);
        $model->pin = '';
        $model->regenerarPin = true;

        if ($this->guardarAlumno($model, ['pin']) && $model->pinGenerado !== null) {
            Yii::$app->session->setFlash('pinNuevo', $model->pinGenerado);
        } else {
            Yii::$app->session->setFlash('error', 'No se pudo generar el PIN. Inténtalo de nuevo.');
        }

        return $this->redirect(['view', 'id_alumno' => $model->id_alumno]);
    }

    /**
     * Guarda el alumno y confirma que quedó con PIN en la base; si el guardado o el PIN fallan, no se informa éxito.
     */
    private function guardarAlumno(AlumnosServicioSocial $model, ?array $atributos = null): bool
    {
        $transaccion = Yii::$app->db->beginTransaction();
        try {
            if (!$model->save(true, $atributos)) {
                $transaccion->rollBack();

                return false;
            }
            if (!$model->tienePinGuardado()) {
                throw new \RuntimeException('El alumno quedó sin PIN tras guardar.');
            }
            $transaccion->commit();

            return true;
        } catch (\Throwable $e) {
            $transaccion->rollBack();
            Yii::error('Error al guardar el alumno de servicio social: ' . $e->getMessage(), __METHOD__);
            $model->addError('pin', 'No se pudo guardar el alumno o su PIN. Revisa los datos e inténtalo de nuevo.');

            return false;
        }
    }

    /** El PIN generado se comunica una sola vez, solo al administrador que realizó la operación. */
    private function avisoPin(AlumnosServicioSocial $model): string
    {
        if ($model->pinGenerado === null) {
            return '';
        }

        return ' PIN generado: ' . $model->pinGenerado . '. Anótalo y entrégalo al alumno; no volverá a mostrarse.';
    }

    public function actionDelete($id_alumno)
    {
        $model = $this->findModel($id_alumno);

        try {
            $model->delete();
            Yii::$app->session->setFlash('success', 'Alumno eliminado del programa de servicio social.');
        } catch (IntegrityException $e) {
            Yii::$app->session->setFlash(
                'error',
                'No se puede eliminar porque tiene verificaciones u otros registros asociados. Puedes marcarlo como inactivo.'
            );
        }

        return $this->redirect(['index']);
    }

    protected function findModel($id_alumno)
    {
        if (($model = AlumnosServicioSocial::findOne(['id_alumno' => $id_alumno])) !== null) {
            return $model;
        }
        throw new NotFoundHttpException('El alumno solicitado no existe.');
    }
}