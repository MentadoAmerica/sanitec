<?php

namespace app\controllers;

use Yii;
use app\models\Reportes;
use app\models\ReportesSearch;
use app\models\HistorialReportes;
use app\models\Verificaciones;
use app\models\AlumnosServicioSocial;
use app\models\User;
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
    $pinFilter = trim((string) $this->request->get('pin', ''));
    $alumnoFiltrado = null;
    $pinInvalido = false;

    if ($pinFilter !== '') {
        $alumnoFiltrado = \app\models\AlumnosServicioSocial::find()
            ->where(['pin' => $pinFilter, 'estado' => 1])
            ->one();
        if ($alumnoFiltrado === null) {
            $pinInvalido = true;
        }
    }

    $searchModel = new ReportesSearch();
    $dataProvider = $searchModel->search($this->request->queryParams);
    $dataProvider->sort->defaultOrder = ['fecha_hora_reporte' => SORT_DESC];

    // ===== filtro por PIN usando id_alumno =====
    if ($pinFilter !== '' && $alumnoFiltrado !== null) {
        $subQuery = (new \yii\db\Query())
            ->select('id_verificacion')
            ->from('{{%verificaciones}}')
            ->where(['id_alumno' => (int) $alumnoFiltrado->id_alumno]);
        $dataProvider->query->andWhere(['in', 'id_verificacion', $subQuery]);
    }

    $estado = $this->request->get('estado');
    if (in_array($estado, ['Pendiente', 'En atención', 'Atendido', 'Cerrado'], true)) {
        $dataProvider->query->andWhere(['estado' => $estado]);
    }

    $area = $this->request->get('area');
    if (in_array($area, ['intendencia', 'recursos_materiales'], true)) {
        $dataProvider->query->andWhere(['area_responsable' => $area]);
    }

    // ===== conteos por estado (SIN el filtro de estado, pero CON pin y área) =====
    $queryConteos = \app\models\Reportes::find();

    if ($pinFilter !== '' && $alumnoFiltrado !== null) {
        $subQuery = (new \yii\db\Query())
            ->select('id_verificacion')
            ->from('{{%verificaciones}}')
            ->where(['id_alumno' => (int) $alumnoFiltrado->id_alumno]);
        $queryConteos->andWhere(['in', 'id_verificacion', $subQuery]);
    }
    if (in_array($area, ['intendencia', 'recursos_materiales'], true)) {
        $queryConteos->andWhere(['area_responsable' => $area]);
    }

    $conteos = [
        'todos'       => (int) (clone $queryConteos)->count(),
        'pendiente'   => (int) (clone $queryConteos)->andWhere(['estado' => 'Pendiente'])->count(),
        'en_atencion' => (int) (clone $queryConteos)->andWhere(['estado' => 'En atención'])->count(),
        'atendido'    => (int) (clone $queryConteos)->andWhere(['estado' => 'Atendido'])->count(),
        'cerrado'     => (int) (clone $queryConteos)->andWhere(['estado' => 'Cerrado'])->count(),
    ];

    // ===== info del alumno por reporte (nombre + PIN) =====
    // 1. extraer ids de los reportes visibles desde los modelos (no del query)
    $idsReportes = [];
    $idVerificacionPorReporte = [];
    foreach ($dataProvider->getModels() as $m) {
        $idRep = (int) $m->id_reporte;
        $idsReportes[] = $idRep;
        if (!empty($m->id_verificacion)) {
            $idVerificacionPorReporte[$idRep] = (int) $m->id_verificacion;
        }
    }

    // 2. buscar alumnos por id_verificacion con join
    $infoAlumnos = [];
    $idsVerificaciones = array_values(array_unique(array_values($idVerificacionPorReporte)));

    if (!empty($idsVerificaciones)) {
        $rows = (new \yii\db\Query())
            ->select([
                'v.id_verificacion',
                'a.nombre AS alumno_nombre',
                'a.apellidos AS alumno_apellidos',
                'a.pin AS alumno_pin',
                'a.matricula AS alumno_matricula',
            ])
            ->from(['v' => '{{%verificaciones}}'])
            ->innerJoin(['a' => '{{%alumnos_servicio_social}}'], 'a.id_alumno = v.id_alumno')
            ->where(['in', 'v.id_verificacion', $idsVerificaciones])
            ->all();

        $mapaVerif = [];
        foreach ($rows as $row) {
            $mapaVerif[(int) $row['id_verificacion']] = [
                'nombre'    => trim((string) $row['alumno_nombre'] . ' ' . (string) $row['alumno_apellidos']),
                'pin'       => $row['alumno_pin'],
                'matricula' => $row['alumno_matricula'],
            ];
        }

        // 3. mapear al id_reporte
        foreach ($idVerificacionPorReporte as $idRep => $idVerif) {
            if (isset($mapaVerif[$idVerif])) {
                $infoAlumnos[$idRep] = $mapaVerif[$idVerif];
            }
        }
    }

    return $this->render('index', [
        'searchModel'     => $searchModel,
        'dataProvider'    => $dataProvider,
        'estado'          => $estado,
        'area'            => $area,
        'conteos'         => $conteos,
        'pinFilter'       => $pinFilter,
        'alumnoFiltrado'  => $alumnoFiltrado,
        'pinInvalido'     => $pinInvalido,
        'esServicioSocial' => (int) Yii::$app->user->identity->id_rol === 2,
        'infoAlumnos'     => $infoAlumnos,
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
                $alumno = AlumnosServicioSocial::findOne([
                    'id_usuario' => $identity->getId(),
                    'estado' => 1,
                ]);
                if ($alumno === null) {
                    throw new ForbiddenHttpException('Tu cuenta no está vinculada a un alumno activo de servicio social.');
                }
                $queryVerificacion->andWhere([
                    'id_alumno' => $alumno->id_alumno,
                ])->andWhere(['IS NOT', 'fecha_hora_fin', null]);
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

        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Reporte actualizado correctamente.');
            return $this->redirect(['view', 'id_reporte' => $model->id_reporte]);
        }

        return $this->render('update', ['model' => $model]);
    }

    public function actionCambiarEstado($id_reporte)
    {
        $model = $this->findModel($id_reporte);
        $nuevo = (string) $this->request->post('nuevo_estado');
        $observacion = trim((string) $this->request->post('observacion'));

        if (!in_array($nuevo, $model->getSiguientesEstados(), true)) {
            Yii::$app->session->setFlash('error', 'Transición de estado no permitida.');
            return $this->redirect(['view', 'id_reporte' => $model->id_reporte]);
        }

        $anterior = $model->estado;
        $model->estado = $nuevo;
        if ($nuevo === 'Cerrado') {
            $model->fecha_cierre = date('Y-m-d H:i:s');
        }

        if ($model->save()) {
            $this->registrarHistorial($model->id_reporte, $anterior, $nuevo, $observacion);
            Yii::$app->session->setFlash('success', 'Estado actualizado a "' . $nuevo . '".');
        }

        return $this->redirect(['view', 'id_reporte' => $model->id_reporte]);
    }

    public function actionDevolver($id_reporte)
    {
        $model = $this->findModel($id_reporte);

        if ($model->estado !== 'Atendido') {
            Yii::$app->session->setFlash('error', 'Solo se pueden devolver reportes en estado "Atendido".');
            return $this->redirect(['view', 'id_reporte' => $id_reporte]);
        }

        $obs = trim((string) $this->request->post('observacion', ''));
        if ($obs === '') {
            Yii::$app->session->setFlash('error', 'Debes indicar la razón de la devolución.');
            return $this->redirect(['view', 'id_reporte' => $id_reporte]);
        }

        $anterior = $model->estado;
        $model->estado = 'En atención';
        $model->save(false);

        $this->registrarHistorial(
            $model->id_reporte,
            $anterior,
            'En atención',
            'devuelto por admin: ' . $obs
        );

        Yii::$app->session->setFlash('success', 'Reporte devuelto a "En atención".');
        return $this->redirect(['view', 'id_reporte' => $id_reporte]);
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
        if (($model = Reportes::findOne(['id_reporte' => $id_reporte])) !== null) {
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