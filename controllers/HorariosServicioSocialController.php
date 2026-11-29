<?php

namespace app\controllers;

use Yii;
use app\models\HorariosServicioSocial;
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

  public function actionIndex()
{
    $horarios = HorariosServicioSocial::find()
        ->where(['estado' => 1])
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

    return $this->render('index', [
        'porTurno' => $porTurno,
        'turnos' => array_values($turnos),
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