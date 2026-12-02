<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\AccesoRol;
use app\models\Edificios;
use app\models\Esquema;
use app\models\ObservacionesReporte;
use app\models\Reportes;
use app\models\ReportesDanos;
use app\models\Sanitarios;
use app\models\ServicioReportes;
use app\models\TiposDano;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\Expression;
use yii\db\Query;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * Apartado administrativo de reportes especiales (área Recursos Materiales).
 * El detalle, el cambio de estado y la devolución se reutilizan de ReportesController.
 */
class ReportesEspecialesController extends Controller
{
    public function behaviors()
    {
        return [
            'access' => AccesoRol::filtro([AccesoRol::ADMIN]),
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'index' => ['GET'],
                    'cambiar-prioridad' => ['POST'],
                    'atender-articulo' => ['POST'],
                ],
            ],
        ];
    }

    public function actionIndex()
    {
        $r = $this->request;
        $f = [
            'id_edificio' => (int) $r->get('id_edificio', 0),
            'id_sanitario' => (int) $r->get('id_sanitario', 0),
            'id_tipo_dano' => (int) $r->get('id_tipo_dano', 0),
            'prioridad' => (string) $r->get('prioridad', ''),
            'estado' => (string) $r->get('estado', ''),
            'desde' => (string) $r->get('desde', ''),
            'hasta' => (string) $r->get('hasta', ''),
        ];

        $articulos = (new Query())->select(new Expression('COUNT(*)'))->from(['ra' => '{{%reportes_danos}}'])
            ->where('ra.id_reporte = r.id_reporte');
        $ubicaciones = (new Query())
            ->select(new Expression("GROUP_CONCAT(ra2.ubicacion_especifica ORDER BY ra2.id_reporte_dano SEPARATOR '; ')"))
            ->from(['ra2' => '{{%reportes_danos}}'])->where('ra2.id_reporte = r.id_reporte');
        $tiposDano = (new Query())
            ->select(new Expression("GROUP_CONCAT(DISTINCT td.nombre SEPARATOR ', ')"))
            ->from(['ra3' => '{{%reportes_danos}}'])
            ->innerJoin(['td' => '{{%tipos_dano}}'], 'td.id_tipo_dano = ra3.id_tipo_dano')
            ->where('ra3.id_reporte = r.id_reporte');
        $evidencias = Esquema::reportesEspeciales()
            ? (new Query())->select(new Expression('COUNT(*)'))->from(['ev' => '{{%evidencias_fotograficas}}'])->where('ev.id_reporte = r.id_reporte')
            : (new Query())->select(new Expression('COUNT(*)'))->from(['ra4' => '{{%reportes_danos}}'])
                ->where('ra4.id_reporte = r.id_reporte')->andWhere(['IS NOT', 'ra4.evidencia_foto', null]);

        $query = (new Query())
            ->select([
                'r.id_reporte', 'r.estado', 'r.prioridad', 'r.fecha_hora_reporte', 'r.evidencia_foto',
                'tipo_reporte' => 'tr.nombre',
                'sanitario' => 's.nombre',
                'edificio' => 'e.nombre',
                'alumno' => new Expression("TRIM(CONCAT_WS(' ', u.nombre, u.apellidos))"),
                'articulos' => $articulos,
                'ubicaciones' => $ubicaciones,
                'tipos_dano' => $tiposDano,
                'evidencias' => $evidencias,
            ])
            ->from(['r' => '{{%reportes}}'])
            ->innerJoin(['tr' => '{{%tipos_reporte}}'], 'tr.id_tipo_reporte = r.id_tipo_reporte')
            ->innerJoin(['s' => '{{%sanitarios}}'], 's.id_sanitario = r.id_sanitario')
            ->innerJoin(['e' => '{{%edificios}}'], 'e.id_edificio = s.id_edificio')
            ->leftJoin(['u' => '{{%usuarios}}'], 'u.id_usuario = r.id_usuario_reporta')
            ->where(['r.area_responsable' => 'recursos_materiales']);

        if ($f['id_edificio'] > 0) {
            $query->andWhere(['s.id_edificio' => $f['id_edificio']]);
        }
        if ($f['id_sanitario'] > 0) {
            $query->andWhere(['r.id_sanitario' => $f['id_sanitario']]);
        }
        if ($f['id_tipo_dano'] > 0) {
            $query->andWhere(['exists', (new Query())->from(['ra5' => '{{%reportes_danos}}'])
                ->where('ra5.id_reporte = r.id_reporte')->andWhere(['ra5.id_tipo_dano' => $f['id_tipo_dano']])]);
        }
        if (array_key_exists($f['prioridad'], Reportes::PRIORIDADES)) {
            $query->andWhere(['r.prioridad' => $f['prioridad']]);
        } else {
            $f['prioridad'] = '';
        }
        if (in_array($f['estado'], Reportes::ESTADOS, true)) {
            $query->andWhere(['r.estado' => $f['estado']]);
        } else {
            $f['estado'] = '';
        }
        foreach (['desde' => '>=', 'hasta' => '<='] as $campo => $op) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f[$campo])) {
                $query->andWhere([$op, 'r.fecha_hora_reporte', $f[$campo] . ($campo === 'desde' ? ' 00:00:00' : ' 23:59:59')]);
            } else {
                $f[$campo] = '';
            }
        }

        $dataProvider = new ActiveDataProvider([
            'query' => $query->orderBy(['r.fecha_hora_reporte' => SORT_DESC]),
            'pagination' => ['pageSize' => 25],
            'sort' => false,
        ]);

        return $this->render('@app/views/reportes/especiales', [
            'dataProvider' => $dataProvider,
            'filtros' => $f,
            'edificios' => Edificios::find()->orderBy(['nombre' => SORT_ASC])->select(['nombre', 'id_edificio'])->indexBy('id_edificio')->column(),
            'sanitarios' => $this->opcionesSanitarios($f['id_edificio']),
            'tiposDano' => TiposDano::find()->orderBy(['nombre' => SORT_ASC])->select(['nombre', 'id_tipo_dano'])->indexBy('id_tipo_dano')->column(),
        ]);
    }

    public function actionCambiarPrioridad($id_reporte)
    {
        $reporte = $this->findReporte((int) $id_reporte);
        $nueva = (string) $this->request->post('prioridad', '');
        $motivo = trim((string) $this->request->post('motivo', ''));
        if (!array_key_exists($nueva, Reportes::PRIORIDADES)) {
            Yii::$app->session->setFlash('error', 'Selecciona una prioridad válida.');
            return $this->redirect(['/reportes/view', 'id_reporte' => $reporte->id_reporte]);
        }
        if ($reporte->estado === 'Cerrado') {
            Yii::$app->session->setFlash('error', 'Un reporte cerrado no se puede modificar.');
            return $this->redirect(['/reportes/view', 'id_reporte' => $reporte->id_reporte]);
        }
        $anterior = $reporte->prioridad ?: 'normal';
        if ($anterior === $nueva) {
            return $this->redirect(['/reportes/view', 'id_reporte' => $reporte->id_reporte]);
        }

        $transaccion = Yii::$app->db->beginTransaction();
        try {
            $reporte->prioridad = $nueva;
            if (!$reporte->save(true, ['prioridad'])) {
                throw new \RuntimeException(implode(' ', $reporte->getFirstErrors()));
            }
            ServicioReportes::registrarHistorial((int) $reporte->id_reporte, $reporte->estado, $reporte->estado,
                'Prioridad cambiada: ' . (Reportes::PRIORIDADES[$anterior] ?? $anterior) . ' → ' . Reportes::PRIORIDADES[$nueva]
                . ($motivo !== '' ? '. Motivo: ' . mb_substr($motivo, 0, 500) : ''));
            $transaccion->commit();
            Yii::$app->session->setFlash('success', 'Prioridad actualizada.');
        } catch (\Throwable $e) {
            $transaccion->rollBack();
            Yii::error($e->getMessage(), __METHOD__);
            Yii::$app->session->setFlash('error', 'No se pudo actualizar la prioridad.');
        }

        return $this->redirect(['/reportes/view', 'id_reporte' => $reporte->id_reporte]);
    }

    /** Registra (o revierte) la atención individual de un artículo afectado. */
    public function actionAtenderArticulo($id_reporte_dano)
    {
        if (!Esquema::reportesEspeciales()) {
            throw new NotFoundHttpException('Función no disponible hasta aplicar las migraciones pendientes.');
        }
        $articulo = ReportesDanos::findOne((int) $id_reporte_dano);
        if ($articulo === null) {
            throw new NotFoundHttpException('El artículo no existe.');
        }
        $reporte = $this->findReporte((int) $articulo->id_reporte);
        if ($reporte->estado === 'Cerrado') {
            Yii::$app->session->setFlash('error', 'Un reporte cerrado no se puede modificar.');
            return $this->redirect(['/reportes/view', 'id_reporte' => $reporte->id_reporte]);
        }
        $accion = (string) $this->request->post('accion', 'atender');
        $observacion = trim((string) $this->request->post('observacion', ''));
        if (mb_strlen($observacion) > 2000) {
            Yii::$app->session->setFlash('error', 'La observación no puede exceder 2000 caracteres.');
            return $this->redirect(['/reportes/view', 'id_reporte' => $reporte->id_reporte]);
        }

        $transaccion = Yii::$app->db->beginTransaction();
        try {
            if ($accion === 'reabrir') {
                $articulo->estado_atencion = 'pendiente';
                $articulo->fecha_atencion = null;
                $articulo->id_usuario_atiende = null;
                $texto = 'Artículo #' . $articulo->id_reporte_dano . ' marcado nuevamente como pendiente';
            } else {
                $articulo->estado_atencion = 'atendido';
                $articulo->fecha_atencion = date('Y-m-d H:i:s');
                $articulo->id_usuario_atiende = (int) Yii::$app->user->id;
                $texto = 'Artículo #' . $articulo->id_reporte_dano . ' atendido (' . $articulo->ubicacion_especifica . ')';
            }
            if ($observacion !== '') {
                $articulo->observacion_atencion = $observacion;
                $texto .= ': ' . $observacion;
            }
            if (!$articulo->save()) {
                throw new \RuntimeException(implode(' ', $articulo->getFirstErrors()));
            }

            $obs = new ObservacionesReporte();
            $obs->id_reporte = (int) $reporte->id_reporte;
            $obs->tipo = ObservacionesReporte::TIPO_ATENCION;
            $obs->observacion = $texto;
            $obs->id_usuario = (int) Yii::$app->user->id;
            $obs->fecha_hora = date('Y-m-d H:i:s');
            if (!$obs->save()) {
                throw new \RuntimeException(implode(' ', $obs->getFirstErrors()));
            }
            ServicioReportes::registrarHistorial((int) $reporte->id_reporte, $reporte->estado, $reporte->estado, $texto);
            $transaccion->commit();
            Yii::$app->session->setFlash('success', 'Artículo actualizado.');
        } catch (\Throwable $e) {
            $transaccion->rollBack();
            Yii::error($e->getMessage(), __METHOD__);
            Yii::$app->session->setFlash('error', 'No se pudo actualizar el artículo.');
        }

        return $this->redirect(['/reportes/view', 'id_reporte' => $reporte->id_reporte]);
    }

    private function findReporte(int $id): Reportes
    {
        $reporte = Reportes::findOne($id);
        if ($reporte === null) {
            throw new NotFoundHttpException('El reporte no existe.');
        }

        return $reporte;
    }

    /** @return array<int, string> */
    private function opcionesSanitarios(int $idEdificio): array
    {
        $query = Sanitarios::find()->alias('s')
            ->innerJoin(['e' => '{{%edificios}}'], 'e.id_edificio = s.id_edificio')
            ->select(['s.id_sanitario', 's.nombre', 'edificio' => 'e.nombre'])
            ->orderBy(['e.nombre' => SORT_ASC, 's.nombre' => SORT_ASC])
            ->asArray();
        if ($idEdificio > 0) {
            $query->andWhere(['s.id_edificio' => $idEdificio]);
        }
        $opciones = [];
        foreach ($query->all() as $s) {
            $opciones[(int) $s['id_sanitario']] = $s['edificio'] . ' · ' . $s['nombre'];
        }

        return $opciones;
    }
}
