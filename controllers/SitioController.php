<?php

declare(strict_types=1);

namespace app\controllers;

use Yii;
use app\models\ContactForm;
use app\models\LoginForm;
use app\models\Materiales;
use app\models\Sanitarios;
use app\models\Servicios;
use app\models\EstadisticasAdministrador;
use yii\captcha\CaptchaAction;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\base\Security;
use yii\mail\MailerInterface;
use yii\web\Controller;
use yii\web\ErrorAction;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use app\models\AlumnosServicioSocial;
use app\models\Personal;
use app\models\User;
use yii\web\ForbiddenHttpException;

class SitioController extends Controller
{
    public function __construct(
        $id,
        $module,
        private readonly MailerInterface $mailer,
        private readonly Security $security,
        $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * {@inheritdoc}
     */
    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'only' => ['logout'],
                'rules' => [
                    [
                        'actions' => ['logout'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'logout' => ['post'],
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function actions(): array
    {
        return [
            'error' => [
                'class' => ErrorAction::class,
            ],
            'captcha' => [
                'class' => CaptchaAction::class,
                'fixedVerifyCode' => YII_ENV_TEST ? 'testme' : null,
                'transparent' => true,
            ],
        ];
    }

    /**
     * Displays homepage.
     *
     * @return string
     */
    public function actionIndex(): string
{
    if (Yii::$app->user->isGuest) {
        return $this->render('index');
    }

    $identity = Yii::$app->user->identity;
    if (!$identity instanceof User) {
        throw new ForbiddenHttpException('La sesión actual no corresponde a una cuenta válida.');
    }
    $rol = (int) $identity->id_rol;

    switch ($rol) {
        case 1:
            return $this->render('admin-dashboard', $this->getAdminDashboardData());
        case 2:
            return $this->render('dashboard-servicio-social', $this->getServicioSocialData($identity));
        case 3:
            return $this->render('dashboard-intendente', $this->getIntendenteData());
        case 4:
            return $this->render('dashboard-almacen', $this->getAlmacenData());
        default:
            return $this->render('index');
    }
}

public function actionEstadisticas(): string
{
    if (!\app\models\AccesoRol::esAdmin()) {
        throw new ForbiddenHttpException('Solo el administrador puede consultar las estadísticas.');
    }

    $periodo = Yii::$app->request->get('periodo', 'mes');
    $desde = Yii::$app->request->get('desde');
    $hasta = Yii::$app->request->get('hasta');
    if (!is_string($periodo) || ($desde !== null && !is_string($desde)) || ($hasta !== null && !is_string($hasta))) {
        throw new \yii\web\BadRequestHttpException('El periodo seleccionado no es válido.');
    }

    $filtros = EstadisticasAdministrador::resolverPeriodo($periodo, $desde, $hasta);

    return $this->render('estadisticas', [
        'filtros' => $filtros,
        'datos' => (new EstadisticasAdministrador($filtros))->obtener(),
    ]);
}

private function getServicioSocialData(User $identity): array
{
    $db = Yii::$app->db;
    $userId = (int) $identity->getId();
    $hoy = \app\models\EstadoRonda::hoy();
    $paramsHoy = [':hoy' => $hoy];
    $diaHoy = \app\models\EstadoRonda::diaDeFecha($hoy);

    // horarios activos de hoy (la cuenta compartida no depende de inscripciones)
    $horariosAsignados = $db->createCommand(
        'SELECT nombre_turno, dia_semana, hora_inicio, hora_fin
         FROM {{%horarios_servicio_social}}
         WHERE estado = 1 AND dia_semana = :dia
         ORDER BY hora_inicio',
        [':dia' => $diaHoy]
    )->queryAll();

    $sinVerificacion = 'NOT EXISTS (SELECT 1 FROM {{%verificaciones}} v WHERE v.id_ronda = rp.id_ronda)';
    $rondasPendientesHoy = (int) $db->createCommand(
        "SELECT COUNT(*) FROM {{%rondas_programadas}} rp
         INNER JOIN {{%horarios_servicio_social}} h ON h.id_horario_ss = rp.id_horario_ss
         WHERE rp.fecha_programada = :hoy AND h.estado = 1 AND $sinVerificacion",
        $paramsHoy
    )->queryScalar();

    $rondasCompletadasHoy = (int) $db->createCommand(
        "SELECT COUNT(*) FROM {{%rondas_programadas}} rp
         WHERE rp.fecha_programada = :hoy AND LOWER(rp.estado) IN ('completada', 'completado')",
        $paramsHoy
    )->queryScalar();

    $rondasPendientes = $db->createCommand(
        "SELECT rp.id_ronda, rp.fecha_programada, rp.hora_programada, rp.estado,
                s.nombre AS sanitario_nombre, e.nombre AS edificio_nombre
         FROM {{%rondas_programadas}} rp
         INNER JOIN {{%horarios_servicio_social}} h ON h.id_horario_ss = rp.id_horario_ss
         INNER JOIN {{%sanitarios}} s ON s.id_sanitario = rp.id_sanitario
         INNER JOIN {{%edificios}} e ON e.id_edificio = s.id_edificio
         WHERE rp.fecha_programada = :hoy AND h.estado = 1 AND $sinVerificacion
         ORDER BY h.hora_inicio ASC, rp.id_ronda ASC
         LIMIT 10",
        $paramsHoy
    )->queryAll();

    $reportesPendientes = (int) $db->createCommand(
        "SELECT COUNT(*) FROM {{%reportes}}
         WHERE id_usuario_reporta = :id_usuario AND LOWER(estado) = 'pendiente'",
        [':id_usuario' => $userId]
    )->queryScalar();
    $reportesEnAtencion = (int) $db->createCommand(
        "SELECT COUNT(*) FROM {{%reportes}}
         WHERE id_usuario_reporta = :id_usuario
           AND LOWER(estado) IN ('en atención', 'en atencion')",
        [':id_usuario' => $userId]
    )->queryScalar();
    $reportesAtendidosHoy = (int) $db->createCommand(
        "SELECT COUNT(*) FROM {{%reportes}}
         WHERE id_usuario_reporta = :id_usuario
           AND DATE(fecha_cierre) = :hoy
           AND LOWER(estado) IN ('atendido', 'cerrado')",
        [':id_usuario' => $userId, ':hoy' => $hoy]
    )->queryScalar();
    $reportesGenerados = (int) $db->createCommand(
        'SELECT COUNT(*) FROM {{%reportes}} WHERE id_usuario_reporta = :id_usuario',
        [':id_usuario' => $userId]
    )->queryScalar();

    // la lista detallada solo incluye los reportes de las verificaciones de esta sesión
    $reportesActivos = (new \yii\db\Query())
        ->select([
            'r.id_reporte', 'r.estado', 'r.fecha_hora_reporte',
            'prioridad_efectiva' => 'COALESCE(NULLIF(r.prioridad, \'\'), tr.prioridad)',
            'tr.nombre AS tipo_nombre', 's.nombre AS sanitario_nombre', 'e.nombre AS edificio_nombre',
        ])
        ->from(['r' => '{{%reportes}}'])
        ->innerJoin(['tr' => '{{%tipos_reporte}}'], 'tr.id_tipo_reporte = r.id_tipo_reporte')
        ->innerJoin(['s' => '{{%sanitarios}}'], 's.id_sanitario = r.id_sanitario')
        ->innerJoin(['e' => '{{%edificios}}'], 'e.id_edificio = s.id_edificio')
        ->where(\app\models\AccesoRol::condicionReportesSesion('r'))
        ->orderBy(['r.fecha_hora_reporte' => SORT_DESC])
        ->limit(5)
        ->all();

    return [
        'nombreAlumno' => $identity->getNombreCompleto(),
        'horariosAsignados' => $horariosAsignados,
        'reportesGenerados' => $reportesGenerados,
        'reportesPendientes' => $reportesPendientes,
        'reportesEnAtencion' => $reportesEnAtencion,
        'reportesAtendidosHoy' => $reportesAtendidosHoy,
        'rondasPendientesHoy' => $rondasPendientesHoy,
        'rondasCompletadasHoy' => $rondasCompletadasHoy,
        'reportesActivos' => $reportesActivos,
        'rondasPendientes' => $rondasPendientes,
    ];
}

private function getIntendenteData(): array
{
    $db = Yii::$app->db;

    $reportesPendientes = $db->createCommand(
        "SELECT r.id_reporte, r.fecha_hora_reporte, r.descripcion,
                COALESCE(NULLIF(r.prioridad, ''), tr.prioridad) AS prioridad_efectiva,
                tr.nombre AS tipo_nombre, tr.categoria,
                s.nombre AS sanitario_nombre, e.nombre AS edificio_nombre
         FROM {{%reportes}} r
         INNER JOIN {{%tipos_reporte}} tr ON tr.id_tipo_reporte = r.id_tipo_reporte
         INNER JOIN {{%sanitarios}} s ON s.id_sanitario = r.id_sanitario
         INNER JOIN {{%edificios}} e ON e.id_edificio = s.id_edificio
         WHERE LOWER(r.estado) = 'pendiente'
           AND r.area_responsable = 'intendencia'
         ORDER BY
             CASE LOWER(COALESCE(NULLIF(r.prioridad, ''), tr.prioridad))
                 WHEN 'urgente' THEN 0
                 WHEN 'alta' THEN 1
                 WHEN 'normal' THEN 2
                 WHEN 'baja' THEN 3
                 ELSE 4
             END ASC,
             r.fecha_hora_reporte ASC"
    )->queryAll();

    $reportesEnAtencion = $db->createCommand(
        "SELECT r.id_reporte, r.fecha_hora_reporte,
                COALESCE(NULLIF(r.prioridad, ''), tr.prioridad) AS prioridad_efectiva,
                tr.nombre AS tipo_nombre,
                s.nombre AS sanitario_nombre, e.nombre AS edificio_nombre
         FROM {{%reportes}} r
         INNER JOIN {{%tipos_reporte}} tr ON tr.id_tipo_reporte = r.id_tipo_reporte
         INNER JOIN {{%sanitarios}} s ON s.id_sanitario = r.id_sanitario
         INNER JOIN {{%edificios}} e ON e.id_edificio = s.id_edificio
         WHERE LOWER(r.estado) IN ('en atención', 'en atencion')
           AND r.area_responsable = 'intendencia'
         ORDER BY r.fecha_hora_reporte ASC"
    )->queryAll();

    $atendidosHoy = (int) $db->createCommand(
        "SELECT COUNT(*) FROM {{%reportes}}
         WHERE DATE(fecha_cierre) = CURDATE()
           AND area_responsable = 'intendencia'
           AND LOWER(estado) IN ('atendido', 'cerrado')"
    )->queryScalar();
    
    return [
        'reportesPendientes' => $reportesPendientes,
        'reportesEnAtencion' => $reportesEnAtencion,
        'totalPendientes' => count($reportesPendientes),
        'totalEnAtencion' => count($reportesEnAtencion),
        'atendidosHoy' => $atendidosHoy,
    ];
}

private function getAlmacenData(): array
{
    $db = Yii::$app->db;

    $horaActual = (int) date('H');
    $turno = $horaActual < 14 ? 'Matutino' : 'Vespertino';

    $materialesBajos = $db->createCommand(
        "SELECT id_material, nombre, stock_actual, stock_minimo, unidad_medida
         FROM {{%materiales}}
         WHERE estado = 1 AND stock_actual <= stock_minimo
         ORDER BY (stock_actual - stock_minimo) ASC, nombre ASC"
    )->queryAll();

    $sinStock = [];
    $bajoStock = [];
    foreach ($materialesBajos as $m) {
        if ((float) $m['stock_actual'] <= 0) {
            $sinStock[] = $m;
        } else {
            $bajoStock[] = $m;
        }
    }

    $entregasHoy = $db->createCommand(
        "SELECT mi.id_movimiento, mi.cantidad, mi.fecha_hora, mi.tipo_movimiento,
                m.nombre AS material_nombre, m.unidad_medida,
                e.nombre AS edificio_nombre
         FROM {{%movimientos_inventario}} mi
         INNER JOIN {{%materiales}} m ON m.id_material = mi.id_material
         LEFT JOIN {{%edificios}} e ON e.id_edificio = mi.id_edificio
         WHERE DATE(mi.fecha_hora) = CURDATE()
           AND (LOWER(mi.tipo_movimiento) LIKE '%entrega%'
                OR LOWER(mi.tipo_movimiento) LIKE '%salida%')
         ORDER BY mi.fecha_hora DESC
         LIMIT 20"
    )->queryAll();

    $edificiosAtendidosHoy = (int) $db->createCommand(
        "SELECT COUNT(DISTINCT id_edificio)
         FROM {{%movimientos_inventario}}
         WHERE DATE(fecha_hora) = CURDATE()
           AND (LOWER(tipo_movimiento) LIKE '%entrega%'
                OR LOWER(tipo_movimiento) LIKE '%salida%')
           AND id_edificio IS NOT NULL"
    )->queryScalar();

    $unidadesEntregadasHoy = (float) $db->createCommand(
        "SELECT COALESCE(SUM(cantidad), 0)
         FROM {{%movimientos_inventario}}
         WHERE DATE(fecha_hora) = CURDATE()
           AND (LOWER(tipo_movimiento) LIKE '%entrega%'
                OR LOWER(tipo_movimiento) LIKE '%salida%')"
    )->queryScalar();

    return [
        'turno' => $turno,
        'sinStock' => $sinStock,
        'bajoStock' => $bajoStock,
        'totalAlertas' => count($sinStock) + count($bajoStock),
        'entregasHoy' => $entregasHoy,
        'totalEntregasHoy' => count($entregasHoy),
        'edificiosAtendidosHoy' => $edificiosAtendidosHoy,
        'unidadesEntregadasHoy' => $unidadesEntregadasHoy,
    ];
}

    private function getAdminDashboardData(): array
    {
        $sanitarios = [
            'total' => (int) Sanitarios::find()->count(),
            'activos' => (int) Sanitarios::find()->where(['estado' => 1])->count(),
            'inactivos' => (int) Sanitarios::find()->where(['estado' => 0])->count(),
        ];
        $totalServicios = (int) Servicios::find()->count();
        $db = Yii::$app->db;
        $totalVerificaciones = (int) $db->createCommand(
            'SELECT COUNT(*) FROM {{%verificaciones}}',
        )->queryScalar();
        $satisfaccion = $db->createCommand(
            'SELECT AVG(calificacion_general) FROM {{%evaluaciones_satisfaccion}}',
        )->queryScalar();
        $satisfaccion = $satisfaccion !== null ? (float) $satisfaccion : null;

        $materialesBajos = Materiales::find()
            ->select(['nombre', 'stock_actual', 'stock_minimo', 'unidad_medida'])
            ->where(['estado' => 1])
            ->andWhere('[[stock_actual]] <= [[stock_minimo]]')
            ->orderBy(['stock_actual' => SORT_ASC, 'nombre' => SORT_ASC])
            ->limit(5)
            ->asArray()
            ->all();
        $totalMaterialesBajos = (int) Materiales::find()
            ->where(['estado' => 1])
            ->andWhere('[[stock_actual]] <= [[stock_minimo]]')
            ->count();

        $reportCounts = ['abierto' => 0, 'en proceso' => 0, 'cerrado' => 0];
        // conteos específicos por área
$totalRM = (int) $db->createCommand(
    "SELECT COUNT(*) FROM {{%reportes}}
     WHERE area_responsable = 'recursos_materiales'
       AND LOWER(estado) NOT IN ('cerrado', 'cerrada')"
)->queryScalar();

$totalIntendencia = (int) $db->createCommand(
    "SELECT COUNT(*) FROM {{%reportes}}
     WHERE area_responsable = 'intendencia'
       AND LOWER(estado) NOT IN ('cerrado', 'cerrada')"
)->queryScalar();

$reportesRMRecientes = $db->createCommand(
    "SELECT r.id_reporte, r.estado, r.prioridad,
            r.fecha_hora_reporte, r.area_responsable,
            tr.nombre AS tipo_nombre,
            s.nombre AS sanitario_nombre,
            e.nombre AS edificio_nombre,
            td.nombre AS tipo_dano_nombre
            FROM {{%reportes}} r
            INNER JOIN {{%tipos_reporte}} tr ON tr.id_tipo_reporte = r.id_tipo_reporte
            INNER JOIN {{%sanitarios}} s ON s.id_sanitario = r.id_sanitario
            INNER JOIN {{%edificios}} e ON e.id_edificio = s.id_edificio
            LEFT JOIN {{%reportes_danos}} rd ON rd.id_reporte = r.id_reporte
            LEFT JOIN {{%tipos_dano}} td ON td.id_tipo_dano = rd.id_tipo_dano
            WHERE r.area_responsable = 'recursos_materiales'
            AND LOWER(r.estado) NOT IN ('cerrado', 'cerrada')
            ORDER BY
                CASE LOWER(r.prioridad)
                    WHEN 'urgente' THEN 0
                    WHEN 'alta' THEN 1
                    WHEN 'normal' THEN 2
                    WHEN 'baja' THEN 3
                    ELSE 4 END ASC,
                r.fecha_hora_reporte ASC
            LIMIT 5"
        )->queryAll();
        foreach ($db->createCommand(
            'SELECT estado, COUNT(*) AS cantidad FROM {{%reportes}} GROUP BY estado',
        )->queryAll() as $reporte) {
            $estado = mb_strtolower(trim($reporte['estado']), 'UTF-8');
            $estado = strtr($estado, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);

            if (in_array($estado, ['cerrado', 'cerrada'], true)) {
                $reportCounts['cerrado'] += (int) $reporte['cantidad'];
            } elseif (in_array($estado, ['en proceso', 'en_proceso'], true)) {
                $reportCounts['en proceso'] += (int) $reporte['cantidad'];
            } else {
                $reportCounts['abierto'] += (int) $reporte['cantidad'];
            }
        }

        $pendientesAbastecimiento = (int) $db->createCommand(
            'SELECT COUNT(*)
             FROM {{%reportes}} r
             INNER JOIN {{%tipos_reporte}} tr ON tr.id_tipo_reporte = r.id_tipo_reporte
             WHERE LOWER(tr.categoria) = :categoria
               AND LOWER(r.estado) NOT IN (:cerrado, :cerrada)',
            [
                ':categoria' => 'abastecimiento',
                ':cerrado' => 'cerrado',
                ':cerrada' => 'cerrada',
            ],
        )->queryScalar();

        $reportesRecientes = $db->createCommand(
            'SELECT
                tr.nombre AS tipo,
                r.estado,
                COALESCE(NULLIF(r.prioridad, \'\'), tr.prioridad) AS prioridad,
                e.nombre AS edificio,
                s.nombre AS sanitario,
                r.fecha_hora_reporte
             FROM {{%reportes}} r
             INNER JOIN {{%tipos_reporte}} tr ON tr.id_tipo_reporte = r.id_tipo_reporte
             INNER JOIN {{%sanitarios}} s ON s.id_sanitario = r.id_sanitario
             INNER JOIN {{%edificios}} e ON e.id_edificio = s.id_edificio
             ORDER BY r.fecha_hora_reporte DESC
             LIMIT 5',
        )->queryAll();

        $serviciosRecientes = $db->createCommand(
            'SELECT
                COALESCE(
                    NULLIF(TRIM(CONCAT_WS(\' \', u.nombre, u.apellidos)), \'\'),
                    p.tipo_personal,
                    \'Personal\'
                ) AS trabajador,
                s.nombre AS sanitario,
                e.nombre AS edificio,
                sv.fecha,
                sv.hora_checkin,
                sv.hora_checkout
             FROM {{%servicios}} sv
             INNER JOIN {{%personal}} p ON p.id_personal = sv.id_personal
             LEFT JOIN {{%usuarios}} u ON u.id_usuario = p.id_usuario
             INNER JOIN {{%sanitarios}} s ON s.id_sanitario = sv.id_sanitario
             INNER JOIN {{%edificios}} e ON e.id_edificio = s.id_edificio
             ORDER BY sv.fecha DESC, sv.hora_checkin DESC
             LIMIT 5',
        )->queryAll();

        $reportesRecursosMateriales = (int) $db->createCommand(
    "SELECT COUNT(*) FROM {{%reportes}}
     WHERE area_responsable = 'recursos_materiales'
       AND LOWER(estado) NOT IN ('cerrado', 'cerrada')"
)->queryScalar();

        return [
            'sanitarios' => $sanitarios,
            'totalServicios' => $totalServicios,
            'totalVerificaciones' => $totalVerificaciones,
            'satisfaccion' => $satisfaccion,
            'totalMaterialesBajos' => $totalMaterialesBajos,
            'reportCounts' => $reportCounts,
            'pendientesAbastecimiento' => $pendientesAbastecimiento,
            'materialesBajos' => $materialesBajos,
            'reportesRecientes' => $reportesRecientes,
            'serviciosRecientes' => $serviciosRecientes,
             'totalRM' => $totalRM,
    'totalIntendencia' => $totalIntendencia,
    'reportesRMRecientes' => $reportesRMRecientes,
        ];
    }

    /**
     * Login action.
     *
     * @return Response|string
     */
    public function actionLogin(): Response|string
    {
        if (!Yii::$app->user->isGuest) {
            return $this->goHome();
        }

        $this->layout = 'main-login';
        $model = new LoginForm();

        if ($model->load($this->request->post()) && $model->login()) {
            return $this->goBack();
        }

        $model->contrasena = '';

        return $this->render('login', ['model' => $model]);
    }

    public function actionRegistro(): Response|string
    {
        throw new NotFoundHttpException('El registro público de cuentas no está disponible.');
    }

    /**
     * Logout action.
     *
     * @return Response
     */
    public function actionLogout(): Response
    {
        Yii::$app->user->logout();

        return $this->goHome();
    }

    /**
     * Displays contact page.
     *
     * @return Response|string
     */
    public function actionContact(): Response|string
    {
        $model = new ContactForm();

        $contact = $model->load($this->request->post()) && $model->contact(
            $this->mailer,
            Yii::$app->params['adminEmail'],
            Yii::$app->params['senderEmail'],
            Yii::$app->params['senderName'],
        );

        if ($contact) {
            Yii::$app->session->setFlash(
                'success',
                'Thank you for contacting us. We will respond to you as soon as possible.',
            );

            return $this->refresh();
        }

        return $this->render('contact', ['model' => $model]);
    }

    /**
     * Displays about page.
     *
     * @return string
     */
    public function actionAbout(): string
    {
        return $this->render('about');
    }
}
