<?php

namespace app\controllers;

use Yii;
use app\models\AlumnoHorariosSs;
use app\models\HorariosServicioSocial;
use yii\db\Query;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;
use yii\filters\AccessControl;

class HorariosServicioSocialController extends Controller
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
                    'desactivar' => ['POST'],
                ],
            ],
        ];
    }

    public function actionView($id_horario_ss)
    {
        return $this->render('view', [
            'model' => $this->findModel($id_horario_ss),
        ]);
    }

    /**
     * Alumnos inscritos y rondas de un horario, con acceso a sus asignaciones.
     */
    public function actionAsignaciones($id_horario_ss)
    {
        $model = $this->findModel($id_horario_ss);
        $hoy = date('Y-m-d');

        $inscripciones = AlumnoHorariosSs::find()
            ->with(['alumno.usuario'])
            ->where(['id_horario_ss' => $model->id_horario_ss])
            ->orderBy(['estado' => SORT_DESC, 'fecha_inicio' => SORT_DESC, 'id_alumno_horario' => SORT_DESC])
            ->all();

        $rondas = (new Query())
            ->select([
                'rp.id_ronda', 'rp.fecha_programada', 'rp.hora_programada', 'rp.estado',
                's.nombre AS sanitario', 'e.nombre AS edificio',
                'tiene_verificacion' => 'EXISTS (SELECT 1 FROM {{%verificaciones}} v WHERE v.id_ronda = rp.id_ronda)',
            ])
            ->from(['rp' => '{{%rondas_programadas}}'])
            ->innerJoin(['s' => '{{%sanitarios}}'], 's.id_sanitario = rp.id_sanitario')
            ->innerJoin(['e' => '{{%edificios}}'], 'e.id_edificio = s.id_edificio')
            ->where(['rp.id_horario_ss' => $model->id_horario_ss])
            ->orderBy(['rp.fecha_programada' => SORT_DESC, 'rp.hora_programada' => SORT_DESC, 'rp.id_ronda' => SORT_DESC])
            ->limit(100)
            ->all();

        return $this->render('asignaciones', [
            'model' => $model,
            'inscripciones' => $inscripciones,
            'rondas' => $rondas,
            'resumenRondas' => $this->resumenRondas([$model->id_horario_ss], $hoy)[(int) $model->id_horario_ss]
                ?? ['total' => 0, 'proximas' => 0],
            'hoy' => $hoy,
        ]);
    }

    /**
     * Desactiva el horario sin tocar rondas, inscripciones, verificaciones ni reportes.
     */
    public function actionDesactivar($id_horario_ss)
    {
        $model = $this->findModel($id_horario_ss);

        if ((int) $model->estado === 0) {
            Yii::$app->session->setFlash('info', 'El horario ya estaba inactivo.');
        } else {
            $model->updateAttributes(['estado' => 0]);
            Yii::$app->session->setFlash('success', 'Horario desactivado. Sus rondas, inscripciones e historial se conservan.');
        }

        return $this->redirect(['index']);
    }

    /**
     * Total de rondas y rondas pendientes o futuras por horario.
     *
     * @param int[] $ids
     * @return array<int, array{total:int, proximas:int}>
     */
    private function resumenRondas(array $ids, string $hoy): array
    {
        if ($ids === []) {
            return [];
        }

        $filas = (new Query())
            ->select([
                'id_horario_ss',
                'total' => 'COUNT(*)',
                'proximas' => "SUM(CASE WHEN fecha_programada >= :hoy AND LOWER(estado) IN ('pendiente', 'programada', 'en curso') THEN 1 ELSE 0 END)",
            ])
            ->from('{{%rondas_programadas}}')
            ->where(['id_horario_ss' => $ids])
            ->groupBy('id_horario_ss')
            ->addParams([':hoy' => $hoy])
            ->all();

        $resumen = [];
        foreach ($filas as $f) {
            $resumen[(int) $f['id_horario_ss']] = ['total' => (int) $f['total'], 'proximas' => (int) $f['proximas']];
        }

        return $resumen;
    }

  public function actionIndex()
{
    $horarios = HorariosServicioSocial::find()
        ->all();

    // ordenar: primero por turno (Matutino, Vespertino), luego por día, luego por hora_inicio
    $ordenTurno = ['Matutino' => 1, 'Vespertino' => 2];
    $ordenDia = ['Lunes' => 1, 'Martes' => 2, 'Miércoles' => 3, 'Jueves' => 4, 'Viernes' => 5, 'Sábado' => 6, 'Domingo' => 7];

    usort($horarios, function ($a, $b) use ($ordenTurno, $ordenDia) {
        $ta = $ordenTurno[$a->nombre_turno] ?? 99;
        $tb = $ordenTurno[$b->nombre_turno] ?? 99;
        if ($ta !== $tb) {
            return $ta - $tb;
        }
        $da = $ordenDia[$a->dia_semana] ?? 99;
        $db = $ordenDia[$b->dia_semana] ?? 99;
        if ($da !== $db) {
            return $da - $db;
        }
        return strcmp($a->hora_inicio, $b->hora_inicio);
    });

    // agrupar por turno: $porTurno['Matutino'] = [h1, h2, ...]
    $porTurno = [];
    $turnos = [];
    foreach ($horarios as $h) {
        $porTurno[$h->nombre_turno][] = $h;
        $turnos[$h->nombre_turno] = $h->nombre_turno;
    }

    $ids = array_map(static fn ($h) => (int) $h->id_horario_ss, $horarios);
    $hoy = date('Y-m-d');

    $inscritos = [];
    if ($ids !== []) {
        $filas = (new Query())
            ->select(['ahs.id_horario_ss', 'total' => 'COUNT(DISTINCT ahs.id_alumno)'])
            ->from(['ahs' => '{{%alumno_horarios_ss}}'])
            ->innerJoin(['a' => '{{%alumnos_servicio_social}}'], 'a.id_alumno = ahs.id_alumno AND a.estado = 1')
            ->where(['ahs.id_horario_ss' => $ids, 'ahs.estado' => 1])
            ->andWhere(['<=', 'ahs.fecha_inicio', $hoy])
            ->andWhere(['or', ['ahs.fecha_fin' => null], ['>=', 'ahs.fecha_fin', $hoy]])
            ->groupBy('ahs.id_horario_ss')
            ->all();
        foreach ($filas as $f) {
            $inscritos[(int) $f['id_horario_ss']] = (int) $f['total'];
        }
    }

    return $this->render('index', [
        'porTurno' => $porTurno,
        'turnos' => array_values($turnos),
        'inscritos' => $inscritos,
        'rondas' => $this->resumenRondas($ids, $hoy),
    ]);
}

public function actionCreate()
{
    $model = new HorariosServicioSocial();

    if ($this->request->isGet) {
        $turnoGet = $this->request->get('nombre_turno');
        if (in_array($turnoGet, ['Matutino', 'Vespertino'], true)) {
            $model->nombre_turno = $turnoGet;
        }
        $diaGet = $this->request->get('dia_semana');
        if (in_array($diaGet, ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'], true)) {
            $model->dia_semana = $diaGet;
        }
    }

    if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
        Yii::$app->session->setFlash('success', 'Turno de servicio social registrado correctamente.');
        return $this->redirect(['index']);
    }

    return $this->render('create', ['model' => $model]);
}

public function actionUpdate($id_horario_ss)
{
    $model = $this->findModel($id_horario_ss);

    if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
        Yii::$app->session->setFlash('success', 'Turno de servicio social actualizado correctamente.');
        return $this->redirect(['index']);
    }

    return $this->render('update', ['model' => $model]);
}

    public function actionDelete($id_horario_ss)
{
    $model = $this->findModel($id_horario_ss);

    // contar rondas asociadas
    $totalRondas = (int) \app\models\RondasProgramadas::find()
        ->where(['id_horario_ss' => $id_horario_ss])
        ->count();

    if ($totalRondas > 0) {
        Yii::$app->session->setFlash('error',
            "No se puede eliminar este horario porque tiene {$totalRondas} ronda(s) programada(s) asociada(s). "
            . "Puedes desactivarlo en su lugar (Editar → Estado: Inactivo) "
            . "o eliminar primero las rondas en el módulo de Programar rondas.");
        return $this->redirect(['index']);
    }

    try {
        $model->delete();
        Yii::$app->session->setFlash('success', 'Turno de servicio social eliminado correctamente.');
    } catch (\yii\db\IntegrityException $e) {
        Yii::$app->session->setFlash('error',
            'No se puede eliminar este horario porque tiene registros asociados. '
            . 'Puedes desactivarlo en su lugar.');
    }

    return $this->redirect(['index']);
}

    protected function findModel($id_horario_ss)
    {
        if (($model = HorariosServicioSocial::findOne(['id_horario_ss' => $id_horario_ss])) !== null) {
            return $model;
        }
        throw new NotFoundHttpException('El turno solicitado no existe.');
    }
}