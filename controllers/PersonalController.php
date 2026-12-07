<?php

namespace app\controllers;

use Yii;
use app\models\Personal;
use app\models\PersonalSearch;
use app\models\Usuarios;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;
use yii\filters\AccessControl;
use yii\db\IntegrityException;

class PersonalController extends Controller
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
                ],
            ],
        ];
    }

    public function actionIndex()
    {
        $searchModel = new PersonalSearch();
        $dataProvider = $searchModel->search($this->request->queryParams);

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
        ]);
    }

    public function actionView($id_personal)
    {
        return $this->render('view', [
            'model' => $this->findModel($id_personal),
        ]);
    }

    public function actionCreate()
    {
        $model = new Personal();
        $model->tipo_personal = 'intendente';
        $model->estado = 1;

        if ($this->request->isGet) {
            $idUsuario = $this->request->get('id_usuario');
            if (!empty($idUsuario)) {
                $model->id_usuario = (int) $idUsuario;
            }
        }

        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Registro de personal creado correctamente.');
            return $this->redirect(['index']);
        }

        return $this->render('create', [
            'model' => $model,
            'cuentas' => $this->cuentasDisponibles($model),
        ]);
    }

    public function actionUpdate($id_personal)
    {
        $model = $this->findModel($id_personal);

        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Registro de personal actualizado.');
            return $this->redirect(['index']);
        }

        return $this->render('update', [
            'model' => $model,
            'cuentas' => $this->cuentasDisponibles($model),
        ]);
    }

    public function actionDelete($id_personal)
    {
        $model = $this->findModel($id_personal);

        try {
            $model->delete();
            Yii::$app->session->setFlash('success', 'Registro de personal eliminado.');
        } catch (IntegrityException $e) {
            Yii::$app->session->setFlash('error',
                'No se puede eliminar porque tiene servicios u otros registros asociados. '
                . 'Puedes marcarlo como inactivo.');
        }

        return $this->redirect(['index']);
    }

    /**
     * Devuelve las cuentas de rol admin/intendente activas
     * que AÚN NO tienen un registro de personal asignado.
     * Excluye la cuenta actual cuando se está editando.
     */
    private function cuentasDisponibles(?Personal $modelActual = null): array
    {
        $idActual = $modelActual && $modelActual->id_usuario ? (int) $modelActual->id_usuario : 0;

        $idsUsados = Personal::find()
            ->select('id_usuario')
            ->where(['IS NOT', 'id_usuario', null])
            ->andWhere(['<>', 'id_usuario', $idActual])
            ->column();
        $idsUsados = array_map('intval', $idsUsados);

        $usuarios = Usuarios::find()
            ->where(['estado' => 1])
            ->andWhere(['in', 'id_rol', [1, 3]])
            ->orderBy(['nombre' => SORT_ASC, 'apellidos' => SORT_ASC])
            ->all();

        $cuentas = ['' => 'Sin cuenta (solo tarjeta)'];
        foreach ($usuarios as $u) {
            if (in_array((int) $u->id_usuario, $idsUsados, true)) {
                continue;
            }
            $cuentas[$u->id_usuario] = $u->getNombreCompleto() . ' · ' . $u->correo;
        }
        return $cuentas;
    }

    protected function findModel($id_personal)
    {
        if (($model = Personal::findOne(['id_personal' => $id_personal])) !== null) {
            return $model;
        }
        throw new NotFoundHttpException('El registro de personal no existe.');
    }
}