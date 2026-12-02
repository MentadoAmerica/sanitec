<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\AccesoRol;
use app\models\CategoriasDano;
use app\models\Esquema;
use app\models\TiposDano;
use app\models\TiposReporte;
use Yii;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * Tipos de daños especiales y sus categorías (solo administrador).
 * No se eliminan registros: se activan o desactivan para conservar el historial de reportes.
 */
class TiposDanoController extends Controller
{
    public function behaviors()
    {
        return [
            'access' => AccesoRol::filtro([AccesoRol::ADMIN]),
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'cambiar-estado' => ['POST'],
                    'categoria-estado' => ['POST'],
                ],
            ],
        ];
    }

    public function actionIndex()
    {
        $filtro = (string) $this->request->get('estado', 'todos');
        $conCategorias = Esquema::tieneColumna('tipos_dano', 'id_categoria_dano');
        $query = TiposDano::find()->with(['tipoReporte']);
        $query->orderBy($conCategorias ? ['orden' => SORT_ASC, 'nombre' => SORT_ASC] : ['nombre' => SORT_ASC]);
        if ($filtro === 'activos') {
            $query->andWhere(['estado' => 1]);
        } elseif ($filtro === 'inactivos') {
            $query->andWhere(['estado' => 0]);
        } else {
            $filtro = 'todos';
        }

        $grupos = [];
        $categorias = $conCategorias
            ? CategoriasDano::find()->orderBy(['orden' => SORT_ASC, 'nombre' => SORT_ASC])->all()
            : [];
        foreach ($categorias as $c) {
            $grupos['c' . $c->id_categoria_dano] = ['categoria' => $c, 'tipos' => []];
        }
        $grupos['sin'] = ['categoria' => null, 'tipos' => []];
        foreach ($query->all() as $t) {
            $clave = $conCategorias && $t->id_categoria_dano ? 'c' . $t->id_categoria_dano : 'sin';
            $grupos[$clave]['tipos'][] = $t;
        }

        return $this->render('@app/views/tipos-reporte/danos-index', [
            'grupos' => $grupos,
            'filtro' => $filtro,
            'conCategorias' => $conCategorias,
        ]);
    }

    public function actionCreate()
    {
        $model = new TiposDano();
        $model->estado = 1;
        $model->prioridad_default = 'normal';
        if ($model->hasAttribute('orden')) {
            $model->orden = (int) TiposDano::find()->max('orden') + 1;
            $model->id_categoria_dano = (int) $this->request->get('id_categoria_dano', 0) ?: null;
        }

        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Tipo de daño creado.');
            return $this->redirect(['index']);
        }

        return $this->render('@app/views/tipos-reporte/dano-form', $this->datosFormulario($model));
    }

    public function actionUpdate($id_tipo_dano)
    {
        $model = $this->findModel((int) $id_tipo_dano);
        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Tipo de daño actualizado. Los reportes ya registrados conservan su información.');
            return $this->redirect(['index']);
        }

        return $this->render('@app/views/tipos-reporte/dano-form', $this->datosFormulario($model));
    }

    public function actionCambiarEstado($id_tipo_dano)
    {
        $model = $this->findModel((int) $id_tipo_dano);
        $model->estado = (int) $model->estado === 1 ? 0 : 1;
        if ($model->save(true, ['estado'])) {
            Yii::$app->session->setFlash('success', $model->estado ? 'Tipo de daño activado.' : 'Tipo de daño desactivado.');
        } else {
            Yii::$app->session->setFlash('error', implode(' ', $model->getFirstErrors()));
        }

        return $this->redirect(['index']);
    }

    // ===================== categorías =====================

    public function actionCategoriaCreate()
    {
        $this->exigirCategorias();
        $model = new CategoriasDano();
        $model->estado = 1;
        $model->orden = (int) CategoriasDano::find()->max('orden') + 1;
        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Categoría creada.');
            return $this->redirect(['index']);
        }

        return $this->render('@app/views/tipos-reporte/categoria-dano-form', ['model' => $model]);
    }

    public function actionCategoriaUpdate($id_categoria_dano)
    {
        $this->exigirCategorias();
        $model = $this->findCategoria((int) $id_categoria_dano);
        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Categoría actualizada.');
            return $this->redirect(['index']);
        }

        return $this->render('@app/views/tipos-reporte/categoria-dano-form', ['model' => $model]);
    }

    public function actionCategoriaEstado($id_categoria_dano)
    {
        $this->exigirCategorias();
        $model = $this->findCategoria((int) $id_categoria_dano);
        $model->estado = (int) $model->estado === 1 ? 0 : 1;
        if ($model->save(true, ['estado'])) {
            Yii::$app->session->setFlash('success', $model->estado
                ? 'Categoría activada.'
                : 'Categoría desactivada; sus tipos activos se mostrarán en «Otros tipos de daño».');
        }

        return $this->redirect(['index']);
    }

    private function datosFormulario(TiposDano $model): array
    {
        $tipos = [];
        foreach (TiposReporte::find()->where(['estado' => 1])->orderBy(['nombre' => SORT_ASC])->all() as $t) {
            $tipos[(int) $t->id_tipo_reporte] = $t->nombre . ' (' . (TiposReporte::AREAS[$t->area_responsable] ?? $t->area_responsable) . ')';
        }
        if ($model->id_tipo_reporte && !isset($tipos[(int) $model->id_tipo_reporte]) && $model->tipoReporte) {
            $tipos[(int) $model->id_tipo_reporte] = $model->tipoReporte->nombre . ' (inactivo)';
        }

        return [
            'model' => $model,
            'tiposReporte' => $tipos,
            'categorias' => $model->hasAttribute('id_categoria_dano') ? CategoriasDano::opciones() : [],
        ];
    }

    private function exigirCategorias(): void
    {
        if (!Esquema::tieneTabla('categorias_dano')) {
            throw new NotFoundHttpException('Las categorías de daño requieren aplicar la migración m261130_000002_reportes_especiales.');
        }
    }

    private function findModel(int $id): TiposDano
    {
        $model = TiposDano::findOne($id);
        if ($model === null) {
            throw new NotFoundHttpException('El tipo de daño no existe.');
        }

        return $model;
    }

    private function findCategoria(int $id): CategoriasDano
    {
        $model = CategoriasDano::findOne($id);
        if ($model === null) {
            throw new NotFoundHttpException('La categoría no existe.');
        }

        return $model;
    }
}
