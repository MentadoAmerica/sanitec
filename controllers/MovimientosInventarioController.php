<?php

namespace app\controllers;

use Yii;
use app\models\MovimientosInventario;
use app\models\MovimientosInventarioSearch;
use app\models\Materiales;
use app\models\Personal;
use app\models\Edificios;
use app\models\Sanitarios;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\AccessControl;
use yii\data\ActiveDataProvider;
use yii\db\Expression;

class MovimientosInventarioController extends Controller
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
                            $rol = (int) Yii::$app->user->identity->id_rol;
                            return in_array($rol, [1, 4], true);
                        },
                    ],
                ],
            ],
        ];
    }

    public function actionIndex()
{
    $searchModel = new MovimientosInventarioSearch();
    $dataProvider = $searchModel->search($this->request->queryParams);
    $dataProvider->sort->defaultOrder = ['fecha_hora' => SORT_DESC];

    // tipo (opcional)
    $tipo = $this->request->get('tipo');
    if ($tipo === 'entrada') {
        $dataProvider->query->andWhere(['like', 'tipo_movimiento', 'entrada']);
    } elseif ($tipo === 'salida') {
        $dataProvider->query->andWhere(['or',
            ['like', 'tipo_movimiento', 'entrega'],
            ['like', 'tipo_movimiento', 'salida'],
        ]);
    } else {
        $tipo = null;
    }

    // fechas (opcionales)
    $desde = $this->request->get('desde');
    $hasta = $this->request->get('hasta');
    if (!empty($desde)) {
        $dataProvider->query->andWhere(['>=', 'fecha_hora', $desde . ' 00:00:00']);
    }
    if (!empty($hasta)) {
        $dataProvider->query->andWhere(['<=', 'fecha_hora', $hasta . ' 23:59:59']);
    }

    // materiales (opcional, múltiple)
    $materialesSeleccionados = $this->request->get('materiales', []);
    if (!is_array($materialesSeleccionados)) {
        $materialesSeleccionados = [];
    }
    $materialesSeleccionados = array_map('intval', array_filter($materialesSeleccionados));
    if (!empty($materialesSeleccionados)) {
        $dataProvider->query->andWhere(['in', 'id_material', $materialesSeleccionados]);
    }

    // filtro legacy de un solo material (viniendo del catálogo)
    $idMaterial = $this->request->get('id_material');
    $material = null;
    if (!empty($idMaterial)) {
        $dataProvider->query->andWhere(['id_material' => (int) $idMaterial]);
        $material = Materiales::findOne((int) $idMaterial);
    }

    $materialesFiltro = Materiales::find()
        ->where(['estado' => 1])
        ->orderBy(['nombre' => SORT_ASC])
        ->all();

    return $this->render('index', [
        'searchModel' => $searchModel,
        'dataProvider' => $dataProvider,
        'tipo' => $tipo,
        'desde' => $desde,
        'hasta' => $hasta,
        'material' => $material,
        'materialesFiltro' => $materialesFiltro,
        'materialesSeleccionados' => $materialesSeleccionados,
    ]);
}

    public function actionView($id_movimiento)
    {
        return $this->render('view', [
            'model' => $this->findModel($id_movimiento),
        ]);
    }

    public function actionCreate($tipo = 'entrada')
{
    if (!in_array($tipo, ['entrada', 'salida'], true)) {
        $tipo = 'entrada';
    }
    if ($tipo === 'salida') {
        return $this->redirect(['create-salida']);
    }

    $model = new MovimientosInventario();
    $model->tipo_movimiento = 'Entrada por compra';
    $model->fecha_hora = date('Y-m-d H:i:s');

    if ($this->request->isPost) {
        $loaded = $model->load($this->request->post());

        if (!$loaded) {
            Yii::$app->session->setFlash('error',
                'El formulario no envió los datos correctamente (revisar nombres de campos).');
        } else {
            $model->id_usuario_registra = Yii::$app->user->id;

            $db = Yii::$app->db;
            $transaction = $db->beginTransaction();
            try {
                if (!$model->validate()) {
                    // guardar los errores como flash para que se vean arriba del form
                    $texto = [];
                    foreach ($model->getErrors() as $attr => $errs) {
                        foreach ($errs as $e) {
                            $texto[] = $attr . ': ' . $e;
                        }
                    }
                    throw new \Exception(implode(' · ', $texto));
                }

                $model->save(false);

                $material = Materiales::findOne($model->id_material);
                if ($material) {
                    $material->stock_actual = (float) $material->stock_actual + (float) $model->cantidad;
                    $material->save(false);
                }

                $transaction->commit();
                Yii::$app->session->setFlash('success', 'Entrada registrada correctamente.');
                return $this->redirect(['index']);
            } catch (\Throwable $e) {
                $transaction->rollBack();
                Yii::$app->session->setFlash('error', 'No se pudo guardar: ' . $e->getMessage());
            }
        }
    }

    return $this->render('create', [
        'model' => $model,
        'tipo' => $tipo,
    ]);
}

    /**
 * pantalla de salida accesible: tarjetas de material, contadores +/−,
 * receptor con tarjetas, observaciones rápidas y confirmación.
 */
public function actionCreateSalida()
{
    $materiales = Materiales::find()
        ->where(['estado' => 1])
        ->orderBy(['nombre' => SORT_ASC])
        ->all();

    // ===== receptores = usuarios con rol Personal Operativo (3) =====
    $receptores = \app\models\Usuarios::find()
        ->where(['id_rol' => 3, 'estado' => 1])
        ->orderBy(['nombre' => SORT_ASC, 'apellidos' => SORT_ASC])
        ->all();

    $opcionesPersonal = [];
    foreach ($receptores as $u) {
        $opcionesPersonal[] = [
            'id' => (int) $u->id_usuario,
            'nombre' => $u->getNombreCompleto(),
            'correo' => $u->correo,
        ];
    }

    $obsFrecuentes = [
        'entrega_completa' => 'Entrega completa',
        'entrega_parcial' => 'Entrega parcial',
        'material_danado' => 'Material dañado',
        'material_pendiente' => 'Material pendiente de entregar',
        'otro' => 'Otro',
    ];

    return $this->render('create-salida', [
        'materiales' => $materiales,
        'opcionesPersonal' => $opcionesPersonal,
        'obsFrecuentes' => $obsFrecuentes,
    ]);
}

/**
 * procesa el POST de create-salida: crea un movimiento por cada material
 * seleccionado con su cantidad, y actualiza el stock de cada uno.
 */
public function actionStoreSalida()
{
    $request = Yii::$app->request;
    if (!$request->isPost) {
        return $this->redirect(['create-salida']);
    }

    $materialesPost = $request->post('materiales', []);
    $idUsuarioReceptor = (int) $request->post('id_usuario_receptor', 0);
    $obsSeleccionadas = $request->post('observaciones_rapidas', []);
    $obsTexto = trim((string) $request->post('observaciones_texto', ''));

    $obsLabels = [
        'entrega_completa' => 'Entrega completa',
        'entrega_parcial' => 'Entrega parcial',
        'material_danado' => 'Material dañado',
        'material_pendiente' => 'Material pendiente de entregar',
        'otro' => 'Otro',
    ];
    $obsPartes = [];
    foreach ((array) $obsSeleccionadas as $clave) {
        if (isset($obsLabels[$clave])) {
            $obsPartes[] = $obsLabels[$clave];
        }
    }
    if ($obsTexto !== '') {
        $obsPartes[] = $obsTexto;
    }
    $observacionesFinal = !empty($obsPartes) ? implode(' · ', $obsPartes) : null;

    // validar materiales
    $items = [];
    foreach ((array) $materialesPost as $idMaterial => $info) {
        $idMaterial = (int) $idMaterial;
        $cantidad = isset($info['cantidad']) ? (float) $info['cantidad'] : 0;
        if ($cantidad <= 0) {
            continue;
        }
        $items[$idMaterial] = $cantidad;
    }

    if (empty($items)) {
        Yii::$app->session->setFlash('error', 'Selecciona al menos un material con cantidad mayor a cero.');
        return $this->redirect(['create-salida']);
    }

    // validar receptor
    if ($idUsuarioReceptor <= 0) {
        Yii::$app->session->setFlash('error', 'Selecciona a la persona que recibe el material.');
        return $this->redirect(['create-salida']);
    }

    $usuarioReceptor = \app\models\Usuarios::findOne($idUsuarioReceptor);
    if (!$usuarioReceptor || (int) $usuarioReceptor->id_rol !== 3 || !$usuarioReceptor->estado) {
        Yii::$app->session->setFlash('error', 'El receptor seleccionado no es válido.');
        return $this->redirect(['create-salida']);
    }

    // resolver id_personal_receptor si el usuario tiene registro de personal
    $idPersonalReceptor = null;
    $personal = \app\models\Personal::find()
        ->where(['id_usuario' => $idUsuarioReceptor, 'estado' => 1])
        ->one();
    if ($personal !== null) {
        $idPersonalReceptor = (int) $personal->id_personal;
    }

    // validar stock
    $errores = [];
    $materialesCargados = [];
    foreach ($items as $idMaterial => $cantidad) {
        $m = Materiales::findOne($idMaterial);
        if (!$m) {
            $errores[] = "Material #{$idMaterial} no existe.";
            continue;
        }
        if ((float) $m->stock_actual < $cantidad) {
            $errores[] = "{$m->nombre}: solo hay "
                . rtrim(rtrim(number_format((float) $m->stock_actual, 2, '.', ','), '0'), '.')
                . " {$m->unidad_medida} disponibles.";
        }
        $materialesCargados[$idMaterial] = $m;
    }

    if (!empty($errores)) {
        Yii::$app->session->setFlash('error', implode(' · ', $errores));
        return $this->redirect(['create-salida']);
    }

    $transaction = Yii::$app->db->beginTransaction();
    try {
        $creados = 0;
        foreach ($items as $idMaterial => $cantidad) {
            $material = $materialesCargados[$idMaterial];

            $mov = new MovimientosInventario();
            $mov->id_material = $idMaterial;
            $mov->id_usuario_registra = Yii::$app->user->id;
            $mov->id_usuario_receptor = $idUsuarioReceptor;
            $mov->id_personal_receptor = $idPersonalReceptor;
            $mov->tipo_movimiento = 'Entrega a intendente';
            $mov->cantidad = $cantidad;
            $mov->fecha_hora = date('Y-m-d H:i:s');
            $mov->observaciones = $observacionesFinal;
            $mov->save(false);

            $material->stock_actual = (float) $material->stock_actual - $cantidad;
            $material->save(false);

            $creados++;
        }

        $transaction->commit();
        Yii::$app->session->setFlash('success',
            "Entrega registrada: {$creados} material(es) a {$usuarioReceptor->getNombreCompleto()}.");
        return $this->redirect(['index']);
    } catch (\Throwable $e) {
        $transaction->rollBack();
        Yii::error($e->getMessage(), __METHOD__);
        Yii::$app->session->setFlash('error', 'No se pudo registrar la entrega: ' . $e->getMessage());
        return $this->redirect(['create-salida']);
    }
}

  public function actionExport()
{
    $formato = $this->request->get('formato', 'csv');
    $tipo = $this->request->get('tipo');
    $desde = $this->request->get('desde');
    $hasta = $this->request->get('hasta');
    $idMaterial = $this->request->get('id_material');
    $materialesSeleccionados = $this->request->get('materiales', []);

    if (!is_array($materialesSeleccionados)) {
        $materialesSeleccionados = [];
    }
    $materialesSeleccionados = array_map('intval', array_filter($materialesSeleccionados));

    $query = MovimientosInventario::find()
        ->alias('mi')
        ->select([
            'mi.id_movimiento',
            'mi.tipo_movimiento',
            'mi.cantidad',
            'mi.fecha_hora',
            'm.nombre AS material',
            'm.unidad_medida',
            'e.nombre AS edificio',
            'p.nombre AS personal_nombre',
            'p.apellidos AS personal_apellidos',
            'p.tipo_personal',
            'p.identificador',
            'u.nombre AS usuario_nombre',
            'u.apellidos AS usuario_apellidos',
        ])
        ->leftJoin(['m' => Materiales::tableName()], 'm.id_material = mi.id_material')
        ->leftJoin(['e' => Edificios::tableName()], 'e.id_edificio = mi.id_edificio')
        ->leftJoin(['p' => Personal::tableName()], 'p.id_personal = mi.id_personal_receptor')
        ->leftJoin(['u' => '{{%usuarios}}'], 'u.id_usuario = mi.id_usuario_registra');

    // los mismos filtros que el index
    if ($tipo === 'entrada') {
        $query->andWhere(['like', 'mi.tipo_movimiento', 'entrada']);
    } elseif ($tipo === 'salida') {
        $query->andWhere(['or',
            ['like', 'mi.tipo_movimiento', 'entrega'],
            ['like', 'mi.tipo_movimiento', 'salida'],
        ]);
    }
    if (!empty($desde)) {
        $query->andWhere(['>=', 'mi.fecha_hora', $desde . ' 00:00:00']);
    }
    if (!empty($hasta)) {
        $query->andWhere(['<=', 'mi.fecha_hora', $hasta . ' 23:59:59']);
    }
    if (!empty($idMaterial)) {
        $query->andWhere(['mi.id_material' => (int) $idMaterial]);
    }
    if (!empty($materialesSeleccionados)) {
        $query->andWhere(['in', 'mi.id_material', $materialesSeleccionados]);
    }

    $rows = $query->orderBy(['mi.fecha_hora' => SORT_DESC])->asArray()->all();

    $receptorTexto = function ($r) {
        $nombre = trim((string) ($r['personal_nombre'] ?? '') . ' ' . (string) ($r['personal_apellidos'] ?? ''));
        if ($nombre !== '') return $nombre;
        if (!empty($r['tipo_personal'])) return ucfirst($r['tipo_personal']) . ' · ' . ($r['identificador'] ?? '');
        return '';
    };

    if ($formato === 'csv') {
    $filename = 'movimientos_' . date('Ymd_His') . '.csv';

    $handle = fopen('php://temp', 'r+');
    if ($handle === false) {
        Yii::$app->session->setFlash('error', 'No se pudo preparar el archivo CSV.');
        return $this->redirect(['index']);
    }

    // BOM UTF-8 para que Excel abra bien los acentos
    fputs($handle, "\xEF\xBB\xBF");

    // firma completa: stream, campos, separador, comillas, escape
    fputcsv($handle, ['ID', 'Fecha', 'Tipo', 'Material', 'Unidad', 'Cantidad', 'Edificio', 'Receptor', 'Registrado por'], ',', '"', '\\');

    foreach ($rows as $r) {
        fputcsv($handle, [
            $r['id_movimiento'],
            $r['fecha_hora'],
            $r['tipo_movimiento'],
            $r['material'],
            $r['unidad_medida'],
            $r['cantidad'],
            $r['edificio'],
            $receptorTexto($r),
            trim(($r['usuario_nombre'] ?? '') . ' ' . ($r['usuario_apellidos'] ?? '')),
        ], ',', '"', '\\');
    }

    rewind($handle);
    $contenido = stream_get_contents($handle);
    fclose($handle);

    return Yii::$app->response->sendContentAsFile(
        $contenido,
        $filename,
        ['mimeType' => 'text/csv; charset=utf-8']
    );
}

  if ($formato === 'pdf') {
    $this->layout = false;
    return $this->render('export-pdf', [
        'rows' => $rows,
        'tipo' => $tipo,
        'desde' => $desde,
        'hasta' => $hasta,
        'receptorTexto' => $receptorTexto,
    ]);
}
    

    return $this->redirect(['index']);
}
    protected function findModel($id_movimiento)
    {
        if (($model = MovimientosInventario::findOne(['id_movimiento' => $id_movimiento])) !== null) {
            return $model;
        }
        throw new NotFoundHttpException('El movimiento solicitado no existe.');
    }
}