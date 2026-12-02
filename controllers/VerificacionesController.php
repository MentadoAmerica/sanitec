<?php

namespace app\controllers;

use Yii;
use app\models\AccesoRol;
use app\models\AlumnosServicioSocial;
use app\models\CategoriasDano;
use app\models\EstadoEspecial;
use app\models\Esquema;
use app\models\EvidenciasFotograficas;
use app\models\ObservacionesReporte;
use app\models\PreguntasVerificacion;
use app\models\ProcesoDanosEspeciales;
use app\models\ProcesoVerificacion;
use app\models\Reportes;
use app\models\ReportesDanos;
use app\models\RespuestasVerificacion;
use app\models\RondasProgramadas;
use app\models\ServicioEvidencias;
use app\models\ServicioReportes;
use app\models\TiposDano;
use app\models\VerificacionDuplicadaException;
use app\models\Verificaciones;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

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
                        'actions' => ['index', 'view'],
                        'matchCallback' => static fn () => AccesoRol::tieneRol([AccesoRol::ADMIN, AccesoRol::SERVICIO_SOCIAL]),
                    ],
                    [
                        // solo el alumno de servicio social registra verificaciones con su propio PIN
                        'allow' => true,
                        'roles' => ['@'],
                        'actions' => ['create', 'store', 'especial', 'guardar-especial'],
                        'matchCallback' => static fn () => AccesoRol::tieneRol([AccesoRol::SERVICIO_SOCIAL]),
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'store' => ['POST'],
                    'guardar-especial' => ['POST'],
                ],
            ],
        ];
    }

    public function actionIndex()
    {
        if (AccesoRol::esAdmin()) {
            return $this->render('index', [
                'alumno' => null,
                'esAdmin' => true,
                'verificaciones' => Verificaciones::find()
                    ->orderBy(['fecha_hora_inicio' => SORT_DESC])
                    ->limit(100)
                    ->all(),
            ]);
        }

        $alumno = AccesoRol::alumnoActual();

        if (!$alumno) {
            return $this->render('index', [
                'alumno' => null,
                'esAdmin' => false,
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
            'esAdmin' => false,
            'verificaciones' => $verificaciones,
        ]);
    }

    /**
     * Ronda que el alumno autenticado puede verificar (asignación vigente y fecha de hoy).
     */
    private function rondaAutorizada(int $idRonda): array
    {
        $ronda = RondasProgramadas::findOne($idRonda);
        if ($ronda === null) {
            throw new NotFoundHttpException('La ronda no existe.');
        }
        $alumno = AccesoRol::alumnoActual();
        if ($alumno === null) {
            throw new ForbiddenHttpException('Tu cuenta no está vinculada a un alumno activo de servicio social.');
        }
        if (!AccesoRol::alumnoAsignadoARonda((int) $alumno->id_alumno, $ronda)) {
            throw new ForbiddenHttpException('Esta ronda no corresponde a tus turnos asignados.');
        }
        if ((string) $ronda->fecha_programada !== date('Y-m-d')) {
            throw new ForbiddenHttpException('Solo puedes verificar las rondas programadas para hoy.');
        }

        return [$ronda, $alumno];
    }

    public function actionCreate($id_ronda)
    {
        [$ronda] = $this->rondaAutorizada((int) $id_ronda);

        $existente = Verificaciones::find()->where(['id_ronda' => (int) $ronda->id_ronda])->one();
        if ($existente) {
            return $this->redirigirVerificacionExistente($existente);
        }

        $clave = 'verif_' . (int) $ronda->id_ronda;
        $session = Yii::$app->session;
        $checklist = $session->get($clave . '_checklist', []);
        $observaciones = $session->get($clave . '_observaciones', '');
        $errores = $session->get($clave . '_errores', []);
        $danosJson = $session->get($clave . '_danos', '[]');
        $session->remove($clave . '_checklist');
        $session->remove($clave . '_observaciones');
        $session->remove($clave . '_errores');
        $session->remove($clave . '_danos');

        // token de envío único: evita duplicados por doble clic o recarga
        $token = Yii::$app->security->generateRandomString(32);
        $session->set($clave . '_token', $token);

        $configurable = Esquema::flujoEspecial();

        return $this->render('cuestionario', [
            'ronda' => $ronda,
            'secciones' => PreguntasVerificacion::findActivasAgrupadas(),
            'preguntaControl' => $configurable ? PreguntasVerificacion::findPreguntaControl() : null,
            'configurable' => $configurable,
            'danosHeredado' => $configurable ? null : ProcesoVerificacion::preguntaDanosHeredada(),
            'tiposDano' => $configurable ? [] : TiposDano::findActivos(),
            'checklist' => is_array($checklist) ? $checklist : [],
            'observaciones' => (string) $observaciones,
            'errores' => is_array($errores) ? $errores : [],
            'danosJson' => is_string($danosJson) ? $danosJson : '[]',
            'token' => $token,
        ]);
    }

    public function actionStore()
    {
        $request = Yii::$app->request;
        [$ronda, $alumno] = $this->rondaAutorizada((int) $request->post('id_ronda'));
        $clave = 'verif_' . (int) $ronda->id_ronda;
        $session = Yii::$app->session;

        $existente = Verificaciones::find()->where(['id_ronda' => (int) $ronda->id_ronda])->one();
        if ($existente !== null) {
            return $this->redirigirVerificacionExistente($existente);
        }

        $token = (string) $request->post('token_envio', '');
        $tokenSesion = (string) $session->get($clave . '_token', '');
        if ($tokenSesion === '' || !hash_equals($tokenSesion, $token)) {
            $session->setFlash('error', 'El formulario ya fue enviado o expiró. Revisa el estado de la ronda antes de continuar.');
            return $this->redirect(['create', 'id_ronda' => (int) $ronda->id_ronda]);
        }

        $checklist = $request->post('checklist', []);
        $observaciones = trim((string) $request->post('observaciones', ''));
        $pin = trim((string) $request->post('pin', ''));
        $danosJson = $request->post('danos_json', '[]');

        $proceso = new ProcesoVerificacion($ronda, $alumno, (int) Yii::$app->user->id);
        $errores = $proceso->validar($checklist, $pin, $observaciones, $danosJson);

        if ($errores !== []) {
            $session->set($clave . '_checklist', is_array($checklist) ? $checklist : []);
            $session->set($clave . '_observaciones', mb_substr($observaciones, 0, 5000));
            $session->set($clave . '_errores', $errores);
            $session->set($clave . '_danos', is_string($danosJson) ? $danosJson : '[]');
            return $this->redirect(['create', 'id_ronda' => (int) $ronda->id_ronda]);
        }

        try {
            $verificacion = $proceso->guardar($observaciones);
        } catch (VerificacionDuplicadaException $e) {
            return $this->redirigirVerificacionExistente(Verificaciones::findOne($e->idVerificacion));
        } catch (\Throwable $e) {
            Yii::error($e->getMessage() . "\n" . $e->getTraceAsString(), __METHOD__);
            $session->set($clave . '_checklist', is_array($checklist) ? $checklist : []);
            $session->set($clave . '_observaciones', mb_substr($observaciones, 0, 5000));
            $session->set($clave . '_errores', [['tipo' => 'general', 'mensaje' => 'No se pudo guardar la verificación. Intenta de nuevo; si el problema persiste avisa al administrador.']]);
            return $this->redirect(['create', 'id_ronda' => (int) $ronda->id_ronda]);
        }

        $session->remove($clave . '_token');

        if ($proceso->especialRequerido()) {
            $session->setFlash('success', 'Cuestionario general guardado. Completa ahora el cuestionario de daños especiales para terminar la ronda.');
            return $this->redirect(['especial', 'id_verificacion' => (int) $verificacion->id_verificacion]);
        }

        return $this->redirect(['view', 'id_verificacion' => (int) $verificacion->id_verificacion]);
    }

    private function redirigirVerificacionExistente(?Verificaciones $existente)
    {
        if ($existente === null) {
            return $this->redirect(['/rondas-programadas/index']);
        }
        if (!AccesoRol::puedeVerVerificacion($existente)) {
            Yii::$app->session->setFlash('error', 'Esta ronda ya fue registrada por otro alumno.');
            return $this->redirect(['/rondas-programadas/index']);
        }
        if ($existente->hasAttribute('estado_especial') && $existente->estado_especial === EstadoEspecial::PENDIENTE) {
            Yii::$app->session->setFlash('info', 'El cuestionario general ya está guardado. Continúa con la revisión especial.');
            return $this->redirect(['especial', 'id_verificacion' => (int) $existente->id_verificacion]);
        }
        Yii::$app->session->setFlash('info', 'Esta ronda ya tiene una verificación registrada.');

        return $this->redirect(['view', 'id_verificacion' => (int) $existente->id_verificacion]);
    }

    /** Verificación del alumno autenticado con revisión especial pendiente. */
    private function verificacionEspecialPendiente(int $idVerificacion): ?Verificaciones
    {
        if (!Esquema::flujoEspecial()) {
            throw new NotFoundHttpException('El cuestionario especial aún no está habilitado.');
        }
        $verificacion = Verificaciones::findOne($idVerificacion);
        if ($verificacion === null || !AccesoRol::puedeVerVerificacion($verificacion)) {
            throw new NotFoundHttpException('La verificación no existe.');
        }
        if ($verificacion->estado_especial !== EstadoEspecial::PENDIENTE) {
            return null;
        }

        return $verificacion;
    }

    public function actionEspecial($id_verificacion)
    {
        $verificacion = $this->verificacionEspecialPendiente((int) $id_verificacion);
        if ($verificacion === null) {
            Yii::$app->session->setFlash('info', 'Esta verificación no tiene una revisión especial pendiente.');
            return $this->redirect(['view', 'id_verificacion' => (int) $id_verificacion]);
        }

        $clave = 'especial_' . (int) $verificacion->id_verificacion;
        $session = Yii::$app->session;
        $errores = $session->get($clave . '_errores', []);
        $datos = $session->get($clave . '_datos', []);
        $session->remove($clave . '_errores');
        $session->remove($clave . '_datos');
        $token = Yii::$app->security->generateRandomString(32);
        $session->set($clave . '_token', $token);

        $tipos = TiposDano::find()->with(['tipoReporte', 'categoria'])->where(['estado' => 1])
            ->orderBy(['orden' => SORT_ASC, 'nombre' => SORT_ASC])->all();
        $categorias = CategoriasDano::find()->where(['estado' => 1])
            ->orderBy(['orden' => SORT_ASC, 'nombre' => SORT_ASC])->all();

        return $this->render('especial', [
            'verificacion' => $verificacion,
            'tipos' => $tipos,
            'categorias' => $categorias,
            'activos' => ServicioReportes::activosPorTipo((int) $verificacion->id_sanitario),
            'errores' => is_array($errores) ? $errores : [],
            'datos' => is_array($datos) ? $datos : [],
            'token' => $token,
        ]);
    }

    public function actionGuardarEspecial($id_verificacion)
    {
        $verificacion = $this->verificacionEspecialPendiente((int) $id_verificacion);
        if ($verificacion === null) {
            Yii::$app->session->setFlash('info', 'La revisión especial ya fue registrada.');
            return $this->redirect(['view', 'id_verificacion' => (int) $id_verificacion]);
        }
        $request = Yii::$app->request;
        $clave = 'especial_' . (int) $verificacion->id_verificacion;
        $session = Yii::$app->session;

        // si la carga supera post_max_size, PHP descarta todo el formulario
        if ($request->post() === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $session->set($clave . '_errores', ['La carga supera el límite permitido por el servidor. Reduce la cantidad o el tamaño de las fotografías.']);
            return $this->redirect(['especial', 'id_verificacion' => (int) $verificacion->id_verificacion]);
        }

        $token = (string) $request->post('token_envio', '');
        $tokenSesion = (string) $session->get($clave . '_token', '');
        if ($tokenSesion === '' || !hash_equals($tokenSesion, $token)) {
            $session->setFlash('error', 'El formulario ya fue enviado o expiró. Revisa la información antes de enviarla de nuevo.');
            return $this->redirect(['especial', 'id_verificacion' => (int) $verificacion->id_verificacion]);
        }

        $proceso = new ProcesoDanosEspeciales($verificacion, (int) Yii::$app->user->id);
        $errores = $proceso->validar($request->post('grupos', []), $request->post('fotos_destino', []));
        if ($errores !== []) {
            $session->set($clave . '_errores', array_values(array_unique($errores)));
            $session->set($clave . '_datos', $proceso->datosNormalizados());
            return $this->redirect(['especial', 'id_verificacion' => (int) $verificacion->id_verificacion]);
        }

        try {
            $resumen = $proceso->guardar();
        } catch (VerificacionDuplicadaException $e) {
            $session->setFlash('info', 'La revisión especial ya fue registrada.');
            return $this->redirect(['view', 'id_verificacion' => (int) $verificacion->id_verificacion]);
        } catch (\Throwable $e) {
            Yii::error($e->getMessage() . "\n" . $e->getTraceAsString(), __METHOD__);
            $session->set($clave . '_errores', ['No se pudo guardar la revisión especial. Tus datos se conservaron; vuelve a adjuntar las fotografías e inténtalo de nuevo.']);
            $session->set($clave . '_datos', $proceso->datosNormalizados());
            return $this->redirect(['especial', 'id_verificacion' => (int) $verificacion->id_verificacion]);
        }

        $session->remove($clave . '_token');
        $session->setFlash('success', sprintf(
            'Revisión especial guardada. Reportes nuevos: %d · reportes actualizados: %d · observaciones: %d · fotografías: %d. La ronda quedó completada.',
            $resumen['creados'], $resumen['actualizados'], $resumen['observaciones'], $resumen['fotos']
        ));

        return $this->redirect(['view', 'id_verificacion' => (int) $verificacion->id_verificacion]);
    }

    public function actionView($id_verificacion)
    {
        $model = Verificaciones::findOne((int) $id_verificacion);
        if (!$model || !AccesoRol::puedeVerVerificacion($model)) {
            throw new NotFoundHttpException('La verificación no existe.');
        }

        $respuestas = RespuestasVerificacion::find()
            ->where(['id_verificacion' => $model->id_verificacion])
            ->all();

        $preguntasPorId = [];
        foreach (PreguntasVerificacion::find()->all() as $p) {
            $preguntasPorId[$p->id_pregunta] = $p;
        }

        $reportes = Reportes::find()
            ->with(['tipoReporte'])
            ->where(['id_verificacion' => $model->id_verificacion])
            ->all();

        $articulos = ReportesDanos::find()
            ->with(['tipoDano'])
            ->where(Esquema::tieneColumna('reportes_danos', 'id_verificacion')
                ? ['or', ['id_verificacion' => $model->id_verificacion], ['id_reporte' => array_map(static fn ($r) => $r->id_reporte, $reportes)]]
                : ['id_reporte' => array_map(static fn ($r) => $r->id_reporte, $reportes)])
            ->all();

        $evidencias = [];
        $observaciones = [];
        if (Esquema::reportesEspeciales()) {
            $evidencias = EvidenciasFotograficas::find()
                ->where(['id_verificacion' => $model->id_verificacion])
                ->orderBy(['id_evidencia' => SORT_ASC])
                ->all();
            $observaciones = ObservacionesReporte::find()
                ->where(['id_verificacion' => $model->id_verificacion])
                ->all();
        }

        return $this->render('view', [
            'model' => $model,
            'respuestas' => $respuestas,
            'preguntasPorId' => $preguntasPorId,
            'reportes' => $reportes,
            'articulos' => $articulos,
            'evidencias' => $evidencias,
            'observaciones' => $observaciones,
        ]);
    }
}
