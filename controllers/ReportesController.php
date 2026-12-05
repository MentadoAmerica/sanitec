<?php

namespace app\controllers;

use Yii;
use app\models\Reportes;
use app\models\ReportesSearch;
use app\models\HistorialReportes;
use app\models\ServicioReportes;
use app\models\Verificaciones;
use app\models\User;
use app\models\AccesoRol;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\ForbiddenHttpException;
use yii\filters\VerbFilter;
use yii\filters\AccessControl;

class ReportesController extends Controller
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
                        'actions' => ['index', 'view'],
                        'matchCallback' => function () {
                            $identity = Yii::$app->user->identity;
                            return $identity instanceof User
                                && in_array((int) $identity->id_rol, [1, 2, 3], true);
                        },
                    ],
                    [
                        'allow' => true,
                        'roles' => ['@'],
                        'actions' => ['create'],
                        'matchCallback' => function () {
                            $identity = Yii::$app->user->identity;
                            return $identity instanceof User
                                && in_array((int) $identity->id_rol, [1, 2], true);
                        },
                    ],
                    [
                        'allow' => true,
                        'roles' => ['@'],
                        'actions' => ['update', 'cambiar-estado', 'devolver'],
                        'matchCallback' => static function () {
                            $identity = Yii::$app->user->identity;
                            return $identity instanceof User && (int) $identity->id_rol === 1;
                        },
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'cambiar-estado' => ['post'],
                    'devolver' => ['post'],
                ],
            ],
        ];
    }

    public function actionIndex()
    {
        $searchModel = new ReportesSearch();
        $dataProvider = $searchModel->search($this->request->queryParams);
        $dataProvider->sort->defaultOrder = ['fecha_hora_reporte' => SORT_DESC];
        $identity = $this->getIdentity();
        $esServicioSocial = (int) $identity->id_rol === 2;
        if ($esServicioSocial) {
            $dataProvider->query->andWhere(AccesoRol::condicionReportesSesion());
        }
        $areaVisible = AccesoRol::areaReportesVisible();
        if ($areaVisible !== null) {
            $dataProvider->query->andWhere(['area_responsable' => $areaVisible]);
        }

        $estado = $this->request->get('estado');
        if (in_array($estado, ['Pendiente', 'En atención', 'Atendido', 'Cerrado'], true)) {
            $dataProvider->query->andWhere(['estado' => $estado]);
        }

        $area = $this->request->get('area');
        if (in_array($area, ['intendencia', 'recursos_materiales'], true)) {
            $dataProvider->query->andWhere(['area_responsable' => $area]);
        }

        $queryConteos = Reportes::find();
        if ($esServicioSocial) {
            $queryConteos->andWhere(AccesoRol::condicionReportesSesion());
        }
        if ($areaVisible !== null) {
            $queryConteos->andWhere(['area_responsable' => $areaVisible]);
        }
        $conteos = ['todos' => (int) (clone $queryConteos)->count()];
        foreach ([
            'pendiente' => 'Pendiente',
            'en_atencion' => 'En atención',
            'atendido' => 'Atendido',
            'cerrado' => 'Cerrado',
        ] as $key => $estadoConteo) {
            $conteos[$key] = (int) (clone $queryConteos)->andWhere(['estado' => $estadoConteo])->count();
        }

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
            'estado' => $estado,
            'area' => $area,
            'conteos' => $conteos,
        ]);
    }

    public function actionView($id_reporte)
    {
        $model = $this->findModel($id_reporte);
        $historial = HistorialReportes::find()
            ->where(['id_reporte' => $id_reporte])
            ->orderBy(['fecha_hora' => SORT_DESC])
            ->all();

        $reporteDano = \app\models\ReportesDanos::find()
            ->where(['id_reporte' => $id_reporte])
            ->one();

        return $this->render('view', [
            'model' => $model,
            'historial' => $historial,
            'reporteDano' => $reporteDano,
        ]);
    }

    public function actionCreate()
    {
        $model = new Reportes();
        $model->estado = 'Pendiente';
        $idVerificacion = $this->request->get('id_verificacion');
        $identity = $this->getIdentity();
        $esServicioSocial = (int) $identity->id_rol === 2;
        if ($esServicioSocial && empty($idVerificacion)) {
            throw new ForbiddenHttpException('Genera el reporte desde una verificación finalizada.');
        }

        $verificacion = null;
        if (!empty($idVerificacion)) {
            $queryVerificacion = Verificaciones::find()->where([
                'id_verificacion' => $idVerificacion,
            ]);
            if ($esServicioSocial) {
                // la cuenta compartida solo genera reportes desde verificaciones registradas o retomadas con PIN en su sesión
                if (!AccesoRol::recordado('verificaciones', (int) $idVerificacion)) {
                    throw new ForbiddenHttpException('Solo puedes generar reportes desde las verificaciones de tu sesión.');
                }
                $queryVerificacion->andWhere(['IS NOT', 'fecha_hora_fin', null]);
            }
            $verificacion = $queryVerificacion->one();
            if ($verificacion === null) {
                throw new NotFoundHttpException('La verificación no existe o no puede generar reportes.');
            }
            $model->id_sanitario = $verificacion->id_sanitario;
            $model->evidencia_foto = $verificacion->evidencia_foto;
        }

        if ($this->request->isPost) {
            $model->load($this->request->post());
            $model->id_usuario_reporta = $identity->getId();
            $model->fecha_hora_reporte = date('Y-m-d H:i:s');

            if ($model->id_tipo_reporte) {
                $tipo = \app\models\TiposReporte::findOne($model->id_tipo_reporte);
                if ($tipo) {
                    $model->area_responsable = $tipo->area_responsable ?: 'intendencia';
                }
            }

            if ($verificacion !== null) {
                $model->id_verificacion = $verificacion->id_verificacion;
                $model->id_sanitario = $verificacion->id_sanitario;
                if ($esServicioSocial) {
                    $model->evidencia_foto = $verificacion->evidencia_foto;
                }
            }

            if ($model->save()) {
                $this->registrarHistorial($model->id_reporte, null, 'Pendiente', 'reporte creado');
                if ($esServicioSocial) {
                    AccesoRol::recordar('reportes', (int) $model->id_reporte);
                }
                Yii::$app->session->setFlash('success', 'Reporte registrado correctamente.');
                return $this->redirect(['view', 'id_reporte' => $model->id_reporte]);
            }
        }

        return $this->render('create', ['model' => $model]);
    }

    public function actionUpdate($id_reporte)
    {
        $model = $this->findModel($id_reporte);

        if ($model->estado === 'Cerrado') {
            Yii::$app->session->setFlash('error', 'Un reporte cerrado no se puede editar.');
            return $this->redirect(['view', 'id_reporte' => $model->id_reporte]);
        }

        if ($this->request->isPost && $model->load($this->request->post())) {
            // el estado solo cambia en cambiar-estado y devolver (con validación e historial)
            if ($model->isAttributeChanged('estado') || $model->isAttributeChanged('fecha_cierre')) {
                Yii::$app->session->setFlash('error', 'El estado del reporte solo puede cambiarse desde las acciones de estado.');
                return $this->redirect(['view', 'id_reporte' => $model->id_reporte]);
            }
            if ($model->save()) {
                Yii::$app->session->setFlash('success', 'Reporte actualizado correctamente.');
                return $this->redirect(['view', 'id_reporte' => $model->id_reporte]);
            }
        }

        return $this->render('update', ['model' => $model]);
    }

    public function actionCambiarEstado($id_reporte)
    {
        $model = $this->findModel($id_reporte);
        $nuevo = (string) $this->request->post('nuevo_estado');
        $observacion = trim((string) $this->request->post('observacion'));

        $this->ejecutarCambioDeEstado(
            (int) $model->id_reporte,
            fn () => ServicioReportes::cambiarEstado((int) $model->id_reporte, $nuevo, $observacion),
            'Estado actualizado a "' . $nuevo . '".'
        );

        return $this->redirect(['view', 'id_reporte' => $model->id_reporte]);
    }

    public function actionDevolver($id_reporte)
    {
        $model = $this->findModel($id_reporte);
        $observacion = trim((string) $this->request->post('observacion', ''));

        $this->ejecutarCambioDeEstado(
            (int) $model->id_reporte,
            fn () => ServicioReportes::cambiarEstado((int) $model->id_reporte, 'En atención', $observacion, true),
            'Reporte devuelto a "En atención".'
        );

        return $this->redirect(['view', 'id_reporte' => $id_reporte]);
    }

    /** Ejecuta el cambio y avisa el resultado con los mensajes flash institucionales. */
    private function ejecutarCambioDeEstado(int $idReporte, callable $cambio, string $exito): void
    {
        try {
            $cambio();
            Yii::$app->session->setFlash('success', $exito);
        } catch (\DomainException $e) {
            Yii::$app->session->setFlash('error', $e->getMessage());
        } catch (\Throwable $e) {
            Yii::error('No se pudo cambiar el estado del reporte #' . $idReporte . ': ' . $e->getMessage(), __METHOD__);
            Yii::$app->session->setFlash('error', 'No se pudo actualizar el estado del reporte; no se realizó ningún cambio. Inténtalo de nuevo.');
        }
    }

    protected function registrarHistorial($id_reporte, $anterior, $nuevo, $observacion)
    {
        $h = new HistorialReportes();
        $h->id_reporte = $id_reporte;
        $h->id_usuario = Yii::$app->user->id;
        $h->estado_anterior = $anterior;
        $h->estado_nuevo = $nuevo;
        $h->fecha_hora = date('Y-m-d H:i:s');
        $h->observaciones = $observacion !== '' ? $observacion : null;
        $h->save(false);
    }

    protected function findModel($id_reporte)
    {
        $query = Reportes::find()->where(['id_reporte' => $id_reporte]);
        $identity = $this->getIdentity();
        if ((int) $identity->id_rol === 2) {
            $query->andWhere(AccesoRol::condicionReportesSesion());
        }
        $areaVisible = AccesoRol::areaReportesVisible();
        if ($areaVisible !== null) {
            $query->andWhere(['area_responsable' => $areaVisible]);
        }
        if (($model = $query->one()) !== null && AccesoRol::puedeVerReporte($model)) {
            return $model;
        }
        throw new NotFoundHttpException('El reporte solicitado no existe.');
    }

    private function getIdentity(): User
    {
        $identity = Yii::$app->user->identity;
        if (!$identity instanceof User) {
            throw new ForbiddenHttpException('La sesión actual no corresponde a una cuenta válida.');
        }
        return $identity;
    }
}