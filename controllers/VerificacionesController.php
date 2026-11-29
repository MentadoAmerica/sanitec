<?php

namespace app\controllers;

use Yii;
use app\models\Verificaciones;
use app\models\RondasProgramadas;
use app\models\PreguntasVerificacion;
use app\models\RespuestasVerificacion;
use app\models\Reportes;
use app\models\TiposReporte;
use app\models\HistorialReportes;
use app\models\AlumnosServicioSocial;
use app\models\TiposDano;
use app\models\ReportesDanos;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\AccessControl;

class VerificacionesController extends Controller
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
                            return in_array($rol, [1, 2], true);
                        },
                    ],
                ],
            ],
        ];
    }

    public function actionIndex()
    {
        $idUsuario = Yii::$app->user->id;

        $alumno = AlumnosServicioSocial::find()
            ->where(['id_usuario' => $idUsuario, 'estado' => 1])
            ->one();

        if (!$alumno) {
            return $this->render('index', [
                'alumno' => null,
                'verificaciones' => [],
            ]);
        }

        $verificaciones = Verificaciones::find()
            ->where(['id_alumno' => $alumno->id_alumno])
            ->orderBy(['fecha_hora_inicio' => SORT_DESC])
            ->limit(50)
            ->all();

        return $this->render('index', [
            'alumno' => $alumno,
            'verificaciones' => $verificaciones,
        ]);
    }

    public function actionCreate($id_ronda)
    {
        $ronda = RondasProgramadas::findOne($id_ronda);
        if (!$ronda) {
            throw new NotFoundHttpException('La ronda no existe.');
        }

        $existente = Verificaciones::find()
            ->where(['id_ronda' => $id_ronda])
            ->andWhere(['IS NOT', 'fecha_hora_fin', null])
            ->one();
        if ($existente) {
            return $this->redirect(['view', 'id_verificacion' => $existente->id_verificacion]);
        }

        $checklist = Yii::$app->session->get('verif_checklist_' . $id_ronda, []);
        $observaciones = Yii::$app->session->get('verif_observaciones_' . $id_ronda, '');
        $errores = Yii::$app->session->get('verif_errores_' . $id_ronda, []);

        Yii::$app->session->remove('verif_checklist_' . $id_ronda);
        Yii::$app->session->remove('verif_observaciones_' . $id_ronda);
        Yii::$app->session->remove('verif_errores_' . $id_ronda);

        $agrupadas = PreguntasVerificacion::findActivasAgrupadas();

        return $this->render('create', [
            'ronda' => $ronda,
            'agrupadas' => $agrupadas,
            'checklist' => $checklist,
            'observaciones' => $observaciones,
            'errores' => $errores,
        ]);
    }

    public function actionStore()
    {
        $request = Yii::$app->request;
        if (!$request->isPost) {
            return $this->redirect(['rondas-programadas/index']);
        }

        $idRonda = (int) $request->post('id_ronda');
        $ronda = RondasProgramadas::findOne($idRonda);
        if (!$ronda) {
            throw new NotFoundHttpException('La ronda no existe.');
        }

        $existente = Verificaciones::find()
            ->where(['id_ronda' => $idRonda])
            ->andWhere(['IS NOT', 'fecha_hora_fin', null])
            ->exists();
        if ($existente) {
            Yii::$app->session->setFlash('error',
                'Esta ronda ya fue registrada por otro alumno mientras contestabas.');
            return $this->redirect(['/rondas-programadas/index']);
        }

        $checklist = $request->post('checklist', []);
        $observaciones = trim((string) $request->post('observaciones', ''));
        $pin = trim((string) $request->post('pin', ''));

        $preguntas = PreguntasVerificacion::find()
            ->where(['estado' => 1])
            ->orderBy(['orden' => SORT_ASC])
            ->all();

        $errores = [];
        $alumno = null;

        foreach ($preguntas as $p) {
            if ((int) $p->obligatoria === 1 && !isset($checklist[$p->id_pregunta])) {
                $errores[] = [
                    'tipo' => 'pregunta',
                    'id_pregunta' => (int) $p->id_pregunta,
                    'mensaje' => 'Falta responder: ' . $p->pregunta,
                ];
            }
        }

        if ($pin === '') {
            $errores[] = ['tipo' => 'pin', 'mensaje' => 'Debes ingresar tu PIN.'];
        } elseif (!preg_match('/^[0-9]{4,10}$/', $pin)) {
            $errores[] = ['tipo' => 'pin', 'mensaje' => 'El PIN debe ser numérico (4 a 10 dígitos).'];
        } else {
            $alumno = AlumnosServicioSocial::findByPin($pin);
            if (!$alumno) {
                $errores[] = ['tipo' => 'pin', 'mensaje' => 'PIN no reconocido. Verifica con tu coordinador.'];
            }
        }

        if (!empty($errores)) {
            Yii::$app->session->set('verif_checklist_' . $idRonda, $checklist);
            Yii::$app->session->set('verif_observaciones_' . $idRonda, $observaciones);
            Yii::$app->session->set('verif_errores_' . $idRonda, $errores);
            return $this->redirect(['create', 'id_ronda' => $idRonda]);
        }

        $evidenciaFile = \yii\web\UploadedFile::getInstanceByName('evidencia');
        $evidenciaPath = null;
        if ($evidenciaFile !== null) {
            $verificacionTemp = new Verificaciones();
            $verificacionTemp->evidenciaFile = $evidenciaFile;
            if (!$verificacionTemp->validate('evidenciaFile')) {
                Yii::$app->session->setFlash('error',
                    'La evidencia no es válida: '
                    . implode(', ', $verificacionTemp->getErrors('evidenciaFile')));
                Yii::$app->session->set('verif_checklist_' . $idRonda, $checklist);
                Yii::$app->session->set('verif_observaciones_' . $idRonda, $observaciones);
                return $this->redirect(['create', 'id_ronda' => $idRonda]);
            }
            $evidenciaPath = $verificacionTemp->uploadEvidencia();
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $verificacion = new Verificaciones();
            $verificacion->id_ronda = $idRonda;
            $verificacion->id_alumno = $alumno->id_alumno;
            $verificacion->id_sanitario = $ronda->id_sanitario;
            $verificacion->fecha_hora_inicio = date('Y-m-d H:i:s');
            $verificacion->fecha_hora_fin = date('Y-m-d H:i:s');
            $verificacion->observaciones = $observaciones !== '' ? $observaciones : null;
            $verificacion->checklist_json = json_encode($checklist, JSON_UNESCAPED_UNICODE);
            $verificacion->evidencia_foto = $evidenciaPath;
            $verificacion->resultado_general = 'Cumple';
            $verificacion->save(false);

            $reportesCreados = 0;

            foreach ($preguntas as $p) {
                $valor = $checklist[$p->id_pregunta] ?? null;
                if ($valor === null) {
                    continue;
                }

                $r = new RespuestasVerificacion();
                $r->id_verificacion = $verificacion->id_verificacion;
                $r->id_pregunta = $p->id_pregunta;
                $r->respuesta = (string) $valor;
                $r->save(false);

                foreach ($p->getTiposReporteParaRespuesta((string) $valor) as $nombreTipo) {
                    $tipo = TiposReporte::findOne(['nombre' => $nombreTipo, 'estado' => 1]);
                    if (!$tipo) {
                        continue;
                    }

                    $reporte = new Reportes();
                    $reporte->id_sanitario = $ronda->id_sanitario;
                    $reporte->id_tipo_reporte = $tipo->id_tipo_reporte;
                    $reporte->id_verificacion = $verificacion->id_verificacion;
                    $reporte->id_usuario_reporta = Yii::$app->user->id;
                    $reporte->fecha_hora_reporte = date('Y-m-d H:i:s');
                    $opciones = $p->getOptions();
                    $reporte->descripcion = 'DETECTADO EN RONDA: '
                        . mb_strtoupper($p->pregunta, 'UTF-8')
                        . ' → '
                        . mb_strtoupper($opciones[$valor] ?? (string) $valor, 'UTF-8');
                    $reporte->prioridad = $tipo->prioridad ?: 'normal';
                    $reporte->estado = 'Pendiente';
                    $reporte->area_responsable = $tipo->area_responsable ?: 'intendencia';
                    $reporte->evidencia_foto = $evidenciaPath;
                    $reporte->save(false);

                    $h = new HistorialReportes();
                    $h->id_reporte = $reporte->id_reporte;
                    $h->id_usuario = Yii::$app->user->id;
                    $h->estado_anterior = null;
                    $h->estado_nuevo = 'Pendiente';
                    $h->fecha_hora = date('Y-m-d H:i:s');
                    $h->observaciones = 'generado automáticamente desde verificación #'
                        . $verificacion->id_verificacion;
                    $h->save(false);

                    $reportesCreados++;
                }
            }

            // ===== procesar daños inmobiliarios =====
            $danosJson = $request->post('danos_json', '[]');
            $danosArr = json_decode($danosJson, true);

            if (is_array($danosArr) && !empty($danosArr)) {
                foreach ($danosArr as $index => $dano) {
                    $idTipoDano = (int) ($dano['id_tipo_dano'] ?? 0);
                    if ($idTipoDano <= 0) {
                        continue;
                    }

                    $tipoDano = TiposDano::findOne($idTipoDano);
                    if (!$tipoDano) {
                        continue;
                    }

                    // buscar el tipo_reporte equivalente por nombre aproximado
                   // usar el id_tipo_reporte mapeado directamente
                    $idTipoRep = (int) $tipoDano->id_tipo_reporte;
                    if ($idTipoRep <= 0) {
                        // solo si el tipo_dano no está mapeado, usar fallback
                        $fallback = TiposReporte::findOne(['nombre' => 'Otro daño de mantenimiento']);
                        $idTipoRep = $fallback ? (int) $fallback->id_tipo_reporte : 0;
                    }
                    if ($idTipoRep <= 0) {
                        continue;
                    }

                    $tipoReporte = TiposReporte::findOne($idTipoRep);
                    if (!$tipoReporte) {
                        continue;
                    }

                    // foto específica del daño
                    $fotoDanoPath = null;
                    $fotoFile = \yii\web\UploadedFile::getInstanceByName('dano_foto_' . $index);
                    if ($fotoFile !== null) {
                        $dir = Yii::getAlias('@webroot/uploads/reportes/' . date('Y/m'));
                        if (!is_dir($dir)) {
                            mkdir($dir, 0775, true);
                        }
                        $nombreArchivo = Yii::$app->security->generateRandomString(16)
                            . '.' . $fotoFile->extension;
                        $rutaCompleta = $dir . '/' . $nombreArchivo;
                        if ($fotoFile->saveAs($rutaCompleta)) {
                            $fotoDanoPath = 'uploads/reportes/' . date('Y/m') . '/' . $nombreArchivo;
                        }
                    }

                    $rep = new Reportes();
                    $rep->id_sanitario = $ronda->id_sanitario;
                    $rep->id_tipo_reporte = $tipoReporte->id_tipo_reporte;
                    $rep->id_verificacion = $verificacion->id_verificacion;
                    $rep->id_usuario_reporta = Yii::$app->user->id;
                    $rep->fecha_hora_reporte = date('Y-m-d H:i:s');
                    $rep->descripcion = mb_strtoupper(
                        $tipoDano->nombre . ': ' . ($dano['descripcion'] ?? ''),
                        'UTF-8'
                    );
                    $rep->prioridad = $tipoDano->prioridad_default ?: 'normal';
                    $rep->estado = 'Pendiente';
                    $rep->area_responsable = 'recursos_materiales';
                    $rep->evidencia_foto = $fotoDanoPath ?: $evidenciaPath;
                    $rep->save(false);

                    $rd = new ReportesDanos();
                    $rd->id_reporte = $rep->id_reporte;
                    $rd->id_tipo_dano = $idTipoDano;
                    $rd->ubicacion_especifica = $dano['ubicacion'] ?? null;
                    $rd->descripcion = $dano['descripcion'] ?? null;
                    $rd->afecta_uso = $dano['afecta_uso'] ?? 'no_determinado';
                    $rd->antiguedad = $dano['antiguedad'] ?? null;
                    $rd->evidencia_foto = $fotoDanoPath;
                    $rd->save(false);

                    $h = new HistorialReportes();
                    $h->id_reporte = $rep->id_reporte;
                    $h->id_usuario = Yii::$app->user->id;
                    $h->estado_anterior = null;
                    $h->estado_nuevo = 'Pendiente';
                    $h->fecha_hora = date('Y-m-d H:i:s');
                    $h->observaciones = 'daño inmobiliario generado desde verificación #'
                        . $verificacion->id_verificacion;
                    $h->save(false);

                    $reportesCreados++;
                }
            }

            if ($reportesCreados > 0) {
                $verificacion->resultado_general = 'Requiere atención';
                $verificacion->save(false);
            }

            $ronda->estado = 'Completada';
            $ronda->fecha_hora_inicio = $ronda->fecha_hora_inicio ?: date('Y-m-d H:i:s');
            $ronda->fecha_hora_fin = date('Y-m-d H:i:s');
            $ronda->save(false);

            $transaction->commit();

            Yii::$app->session->setFlash('success',
                "Verificación guardada. Reportes generados: {$reportesCreados}."
                . ($evidenciaPath ? ' Foto adjunta.' : ''));

            return $this->redirect(['view', 'id_verificacion' => $verificacion->id_verificacion]);
        } catch (\Throwable $e) {
            $transaction->rollBack();

            if ($evidenciaPath) {
                $archivo = Yii::getAlias('@webroot/' . $evidenciaPath);
                if (is_file($archivo)) {
                    @unlink($archivo);
                }
            }

            Yii::error($e->getMessage() . "\n" . $e->getTraceAsString(), __METHOD__);
            Yii::$app->session->setFlash('error',
                'No se pudo guardar la verificación: ' . $e->getMessage());
            Yii::$app->session->set('verif_checklist_' . $idRonda, $checklist);
            Yii::$app->session->set('verif_observaciones_' . $idRonda, $observaciones);
            return $this->redirect(['create', 'id_ronda' => $idRonda]);
        }
    }

    public function actionView($id_verificacion)
    {
        $model = Verificaciones::findOne($id_verificacion);
        if (!$model) {
            throw new NotFoundHttpException('La verificación no existe.');
        }

        $respuestas = RespuestasVerificacion::find()
            ->where(['id_verificacion' => $id_verificacion])
            ->all();

        $preguntasPorId = [];
        foreach (PreguntasVerificacion::find()->all() as $p) {
            $preguntasPorId[$p->id_pregunta] = $p;
        }

        $reportes = Reportes::find()
            ->where(['id_verificacion' => $id_verificacion])
            ->all();

        $reportesDanos = ReportesDanos::find()
            ->where(['id_reporte' => array_map(function ($r) { return $r->id_reporte; }, $reportes)])
            ->all();

        return $this->render('view', [
            'model' => $model,
            'respuestas' => $respuestas,
            'preguntasPorId' => $preguntasPorId,
            'reportes' => $reportes,
            'reportesDanos' => $reportesDanos,
        ]);
    }
}