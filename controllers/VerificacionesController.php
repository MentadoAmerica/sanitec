<?php

namespace app\controllers;

use Yii;
use app\models\AccesoRol;
use app\models\AlumnosServicioSocial;
use app\models\CategoriasDano;
use app\models\EstadoEspecial;
use app\models\EstadoRonda;
use app\models\Esquema;
use app\models\EvidenciasFotograficas;
use app\models\LimiteIntentosPin;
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
                        // la cuenta compartida inicia rondas; el alumno responsable se identifica con su PIN
                        'allow' => true,
                        'roles' => ['@'],
                        'actions' => ['create', 'store', 'especial', 'guardar-especial', 'identificar-especial'],
                        'matchCallback' => static fn () => AccesoRol::tieneRol([AccesoRol::SERVICIO_SOCIAL]),
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'store' => ['POST'],
                    'guardar-especial' => ['POST'],
                    'identificar-especial' => ['POST'],
                ],
            ],
        ];
    }

    public function actionIndex()
{
    $esAdmin = AccesoRol::esAdmin();
    $pinFilter = trim((string) Yii::$app->request->get('pin', ''));
    $alumnoFiltrado = null;
    $pinInvalido = false;

    if ($pinFilter !== '') {
        $alumnoFiltrado = AlumnosServicioSocial::find()
            ->where(['pin' => $pinFilter, 'estado' => 1])
            ->one();
        if ($alumnoFiltrado === null) {
            $pinInvalido = true;
        }
    }

    $tienePinUsado = Verificaciones::getDb()
        ->getTableSchema('{{%verificaciones}}', true)
        ->getColumn('pin_usado') !== null;

    // ===== verificaciones realizadas =====
    $query = Verificaciones::find()
        ->with(['sanitario.edificio', 'alumno.usuario'])
        ->orderBy(['fecha_hora_inicio' => SORT_DESC])
        ->limit(300);

    if ($tienePinUsado && $pinFilter !== '' && $alumnoFiltrado !== null) {
        $query->andWhere(['pin_usado' => $pinFilter]);
    }

    $verificaciones = $query->all();

    $verificacionesPorFecha = [];
    $totalRealizadas = 0;
    $totalReportes = 0;

    foreach ($verificaciones as $v) {
        $fecha = date('Y-m-d', strtotime($v->fecha_hora_inicio));
        $reportes = (int) Reportes::find()
            ->where(['id_verificacion' => $v->id_verificacion])
            ->count();

        $san = $v->sanitario;
        $edif = $san && $san->edificio ? $san->edificio->nombre : '';
        $alumno = $v->alumno;

        if (!isset($verificacionesPorFecha[$fecha])) {
            $verificacionesPorFecha[$fecha] = [];
        }
        $verificacionesPorFecha[$fecha][] = [
            'modelo' => $v,
            'hora_inicio' => $v->fecha_hora_inicio,
            'hora_fin' => $v->fecha_hora_fin,
            'sanitario' => $san ? $san->nombre : '—',
            'edificio' => $edif,
            'alumno_nombre' => $v->alumno
                ? trim((string) $v->alumno->nombre . ' ' . (string) $v->alumno->apellidos)
                : null,
            'matricula' => $alumno ? $alumno->matricula : null,
            'pin' => $tienePinUsado ? $v->pin_usado : null,
            'reportes' => $reportes,
        ];
        $totalRealizadas++;
        $totalReportes += $reportes;
    }

    // ===== rondas vencidas sin verificación =====
    $hoy = date('Y-m-d');
    $hace30 = date('Y-m-d', strtotime('-30 days'));

    $noRealizadasRaw = (new \yii\db\Query())
        ->select([
            'rp.id_ronda', 'rp.fecha_programada',
            'hss.nombre_turno', 'hss.hora_inicio', 'hss.hora_fin',
            's.nombre AS sanitario_nombre',
            'e.nombre AS edificio_nombre',
        ])
        ->from(['rp' => '{{%rondas_programadas}}'])
        ->innerJoin(['hss' => '{{%horarios_servicio_social}}'], 'hss.id_horario_ss = rp.id_horario_ss')
        ->innerJoin(['s' => '{{%sanitarios}}'], 's.id_sanitario = rp.id_sanitario')
        ->innerJoin(['e' => '{{%edificios}}'], 'e.id_edificio = s.id_edificio')
        ->leftJoin(['v' => '{{%verificaciones}}'], 'v.id_ronda = rp.id_ronda AND v.fecha_hora_fin IS NOT NULL')
        ->where(['IS', 'v.id_verificacion', null])
        ->andWhere(['<', 'rp.fecha_programada', $hoy])
        ->andWhere(['>=', 'rp.fecha_programada', $hace30])
        ->orderBy(['rp.fecha_programada' => SORT_DESC, 'hss.hora_inicio' => SORT_ASC])
        ->limit(100)
        ->all();

    $noRealizadasPorFecha = [];
    foreach ($noRealizadasRaw as $r) {
        $fecha = $r['fecha_programada'];
        if (!isset($noRealizadasPorFecha[$fecha])) {
            $noRealizadasPorFecha[$fecha] = [];
        }
        $noRealizadasPorFecha[$fecha][] = $r;
    }

    return $this->render('index', [
        'esAdmin' => $esAdmin,
        'alumnoFiltrado' => $alumnoFiltrado,
        'verificacionesPorFecha' => $verificacionesPorFecha,
        'noRealizadasPorFecha' => $noRealizadasPorFecha,
        'pinFilter' => $pinFilter,
        'pinInvalido' => $pinInvalido,
        'totalRealizadas' => $totalRealizadas,
        'totalNoRealizadas' => count($noRealizadasRaw),
        'totalReportes' => $totalReportes,
        'tienePinUsado' => $tienePinUsado,
    ]);
}


    private function ronda(int $idRonda): RondasProgramadas
    {
        $ronda = RondasProgramadas::findOne($idRonda);
        if ($ronda === null) {
            throw new NotFoundHttpException('La ronda no existe.');
        }

        return $ronda;
    }

    private function claveInicio(RondasProgramadas $ronda): string
    {
        return 'verif_' . (int) $ronda->id_ronda . '_inicio';
    }

    /** Impide iniciar rondas que no estén disponibles (también por URL directa). */
    private function exigirDisponible(array $estado): void
    {
        if (!$estado['iniciar']) {
            throw new ForbiddenHttpException('No se puede iniciar esta ronda (' . $estado['etiqueta'] . '). ' . $estado['motivo'] . '.');
        }
    }

    public function actionCreate($id_ronda)
    {
        $ronda = $this->ronda((int) $id_ronda);

        $existente = Verificaciones::find()->where(['id_ronda' => (int) $ronda->id_ronda])->one();
        if ($existente) {
            return $this->redirigirVerificacionExistente($existente);
        }
        $estado = EstadoRonda::paraRonda($ronda);
        $this->exigirDisponible($estado);

        // el servidor registra cuándo se abrió el cuestionario para poder terminarlo dentro de la tolerancia
        $session = Yii::$app->session;
        $inicio = $session->get($this->claveInicio($ronda));
        if (!is_array($inicio) || ($inicio['fecha'] ?? null) !== EstadoRonda::hoy()) {
            $session->set($this->claveInicio($ronda), ['fecha' => EstadoRonda::hoy(), 'ts' => time()]);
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
        $ronda = $this->ronda((int) $request->post('id_ronda'));
        $clave = 'verif_' . (int) $ronda->id_ronda;
        $session = Yii::$app->session;

        $existente = Verificaciones::find()->where(['id_ronda' => (int) $ronda->id_ronda])->one();
        if ($existente !== null) {
            return $this->redirigirVerificacionExistente($existente);
        }

        // disponible, o iniciada válidamente en esta sesión y dentro de la tolerancia posterior al horario
        $estado = EstadoRonda::paraRonda($ronda);
        $inicio = $session->get($this->claveInicio($ronda));
        if (!EstadoRonda::puedeFinalizar($estado, is_array($inicio) ? $inicio : null)) {
            $this->exigirDisponible($estado);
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

        $proceso = new ProcesoVerificacion($ronda, (int) Yii::$app->user->id);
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

        // ===== guardar pin_usado para filtros individuales =====
        // depende de la migración agregar_pin_a_verificaciones
        if ($verificacion->hasAttribute('pin_usado') && $verificacion->id_alumno) {
            $alumnoPin = AlumnosServicioSocial::findOne((int) $verificacion->id_alumno);
            if ($alumnoPin !== null && !empty($alumnoPin->pin)) {
                try {
                    $verificacion->updateAttributes(['pin_usado' => $alumnoPin->pin]);
                } catch (\Throwable $e) {
                    Yii::error('No se pudo guardar pin_usado: ' . $e->getMessage(), __METHOD__);
                }
            }
        }

        $session->remove($clave . '_token');
        $session->remove($this->claveInicio($ronda));
        // la sesión que validó el PIN puede consultar esta verificación y continuar directamente al especial
        AccesoRol::recordar('verificaciones', (int) $verificacion->id_verificacion);

        if ($proceso->especialRequerido()) {
            AccesoRol::recordar('especial', (int) $verificacion->id_verificacion);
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
        if ($existente->hasAttribute('estado_especial') && $existente->estado_especial === EstadoEspecial::PENDIENTE
            && !AccesoRol::esAdmin()) {
            Yii::$app->session->setFlash('info', 'El cuestionario general ya está guardado. Continúa con la revisión especial.');
            return $this->redirect(['especial', 'id_verificacion' => (int) $existente->id_verificacion]);
        }
        Yii::$app->session->setFlash('info', 'Esta ronda ya tiene una verificación registrada.');
        return $this->redirect(['view', 'id_verificacion' => (int) $existente->id_verificacion]);
    }

    /** Verificación con revisión especial pendiente (null si ya no está pendiente). */
    private function verificacionEspecialPendiente(int $idVerificacion): ?Verificaciones
    {
        if (!Esquema::flujoEspecial()) {
            throw new NotFoundHttpException('El cuestionario especial aún no está habilitado.');
        }
        $verificacion = Verificaciones::findOne($idVerificacion);
        if ($verificacion === null) {
            throw new NotFoundHttpException('La verificación no existe.');
        }
        if ($verificacion->estado_especial !== EstadoEspecial::PENDIENTE) {
            return null;
        }

        return $verificacion;
    }

    /**
     * Solo la sesión que validó el PIN del alumno responsable (o que lo volvió a validar) puede continuar un especial.
     * Esto impide que otro alumno complete un especial atribuido a un responsable distinto.
     */
    private function especialAutorizado(Verificaciones $verificacion): bool
    {
        return AccesoRol::recordado('especial', (int) $verificacion->id_verificacion);
    }

    public function actionEspecial($id_verificacion)
    {
        $verificacion = $this->verificacionEspecialPendiente((int) $id_verificacion);
        if ($verificacion === null) {
            Yii::$app->session->setFlash('info', 'Esta verificación no tiene una revisión especial pendiente.');
            return $this->redirect(['/rondas-programadas/index']);
        }
        if (!$this->especialAutorizado($verificacion)) {
            return $this->render('pin-especial', ['verificacion' => $verificacion]);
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

    /** Vuelve a identificar al alumno responsable con su PIN para retomar un especial desde otra sesión. */
    public function actionIdentificarEspecial($id_verificacion)
    {
        $verificacion = $this->verificacionEspecialPendiente((int) $id_verificacion);
        if ($verificacion === null) {
            Yii::$app->session->setFlash('info', 'Esta verificación no tiene una revisión especial pendiente.');
            return $this->redirect(['/rondas-programadas/index']);
        }
        $pin = trim((string) Yii::$app->request->post('pin', ''));
        $resultado = LimiteIntentosPin::identificar($pin, (int) Yii::$app->user->id, null, (int) $verificacion->id_alumno);
        if ($resultado['error'] !== null) {
            Yii::$app->session->setFlash('error', $resultado['error']);
        } else {
            AccesoRol::recordar('especial', (int) $verificacion->id_verificacion);
            AccesoRol::recordar('verificaciones', (int) $verificacion->id_verificacion);
        }

        return $this->redirect(['especial', 'id_verificacion' => (int) $verificacion->id_verificacion]);
    }

    public function actionGuardarEspecial($id_verificacion)
    {
        $verificacion = $this->verificacionEspecialPendiente((int) $id_verificacion);
        if ($verificacion === null) {
            Yii::$app->session->setFlash('info', 'La revisión especial ya fue registrada.');
            return $this->redirect(['/rondas-programadas/index']);
        }
        if (!$this->especialAutorizado($verificacion)) {
            Yii::$app->session->setFlash('error', 'Identifica primero al alumno responsable con su PIN.');
            return $this->redirect(['especial', 'id_verificacion' => (int) $verificacion->id_verificacion]);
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
        if (!$model) {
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