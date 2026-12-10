<?php

namespace app\controllers;

use Yii;
use app\models\RondasProgramadas;
use app\models\HorariosServicioSocial;
use app\models\Sanitarios;
use app\models\Edificios;
use app\models\Verificaciones;
use app\models\Reportes;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\db\Query;

class RondasProgramadasController extends Controller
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
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'delete' => ['post'],
                    'agregar-sanitarios' => ['post'],
                    'delete-grupo' => ['post'],
                ],
            ],
        ];
    }

    public function actionIndex()
    {
        $esAdmin = (int) Yii::$app->user->identity->id_rol === 1;
        return $esAdmin ? $this->renderAdminProgramacion() : $this->renderStudentIndex();
    }

    // ===== alumno: rondas del día (sin cambios) =====
    private function renderStudentIndex()
{
    $hoy = date('Y-m-d');
    $ahora = new \DateTime();

    $filas = (new Query())
        ->select([
            'rp.id_ronda', 'rp.estado', 'rp.hora_programada', 'rp.fecha_programada',
            'hss.nombre_turno', 'hss.hora_inicio', 'hss.hora_fin',
            's.id_sanitario', 's.nombre AS sanitario_nombre',
            'e.id_edificio', 'e.nombre AS edificio_nombre',
            'v.id_verificacion', 'v.fecha_hora_fin AS verificacion_fin',
        ])
        ->from(['rp' => '{{%rondas_programadas}}'])
        ->innerJoin(['hss' => '{{%horarios_servicio_social}}'], 'hss.id_horario_ss = rp.id_horario_ss')
        ->innerJoin(['s' => '{{%sanitarios}}'], 's.id_sanitario = rp.id_sanitario')
        ->innerJoin(['e' => '{{%edificios}}'], 'e.id_edificio = s.id_edificio')
        ->leftJoin(['v' => '{{%verificaciones}}'], 'v.id_ronda = rp.id_ronda AND v.fecha_hora_fin IS NOT NULL')
        ->where(['rp.fecha_programada' => $hoy])
        ->orderBy(['hss.hora_inicio' => SORT_ASC, 'e.nombre' => SORT_ASC, 'rp.hora_programada' => SORT_ASC])
        ->all();

    $grupos = [];
    foreach ($filas as $f) {
        // ===== calcular estado_calc para cada sanitario =====
        $inicioRonda = strtotime($f['fecha_programada'] . ' ' . $f['hora_inicio']);
        $finRonda    = strtotime($f['fecha_programada'] . ' ' . $f['hora_fin']);
        $tsAhora     = $ahora->getTimestamp();

        if (!empty($f['id_verificacion']) && !empty($f['verificacion_fin'])) {
            // ya tiene verificación cerrada
            $estadoCalc = [
                'clase' => 'admin-badge-active',
                'etiqueta' => 'Completada',
                'motivo' => 'Registrada a las ' . date('H:i', strtotime($f['verificacion_fin'])),
                'iniciar' => false,
            ];
        } elseif (!empty($f['id_verificacion'])) {
            // verificación abierta (otra persona la está haciendo)
            $estadoCalc = [
                'clase' => 'admin-badge-warning',
                'etiqueta' => 'En curso',
                'motivo' => 'Alguien más está haciendo esta ronda',
                'iniciar' => false,
            ];
        } elseif ($tsAhora < $inicioRonda) {
            // todavía no empieza
            $estadoCalc = [
                'clase' => 'admin-badge-info',
                'etiqueta' => 'Programada',
                'motivo' => 'Disponible a las ' . date('H:i', $inicioRonda),
                'iniciar' => false,
            ];
        } elseif ($tsAhora >= $finRonda) {
            // ya pasó la hora de fin sin verificación
            $estadoCalc = [
                'clase' => 'admin-badge-inactive',
                'etiqueta' => 'Vencida',
                'motivo' => 'La ventana terminó a las ' . date('H:i', $finRonda),
                'iniciar' => false,
            ];
        } else {
            // dentro de la ventana, disponible
            $estadoCalc = [
                'clase' => 'admin-badge-warning',
                'etiqueta' => 'Disponible',
                'motivo' => 'Puedes iniciar hasta las ' . date('H:i', $finRonda),
                'iniciar' => true,
            ];
        }

        $f['estado_calc'] = $estadoCalc;

        // agrupar por turno + edificio + hora_inicio
        $clave = $f['nombre_turno'] . '|' . $f['edificio_nombre'] . '|' . $f['hora_inicio'];
        if (!isset($grupos[$clave])) {
            $grupos[$clave] = [
                'turno' => $f['nombre_turno'],
                'horario' => substr($f['hora_inicio'], 0, 5) . ' - ' . substr($f['hora_fin'], 0, 5),
                'edificio' => $f['edificio_nombre'],
                'id_edificio' => $f['id_edificio'],
                'sanitarios' => [],
            ];
        }
        $grupos[$clave]['sanitarios'][] = $f;
    }

    return $this->render('index', [
        'grupos' => array_values($grupos),
        'fecha' => $hoy,
        'esAdmin' => false,
        'ahora' => $ahora,
    ]);
}

    // ===== admin: calendario semanal =====
    private function renderAdminProgramacion()
    {
        $semanaParam = Yii::$app->request->get('semana');
        $lunes = $this->calcularLunes($semanaParam);
        $domingo = date('Y-m-d', strtotime($lunes . ' +6 days'));

        $filas = (new Query())
            ->select([
                'rp.id_ronda', 'rp.estado', 'rp.fecha_programada', 'rp.hora_programada',
                'hss.id_horario_ss', 'hss.nombre_turno', 'hss.hora_inicio', 'hss.hora_fin',
                's.id_sanitario', 's.nombre AS sanitario_nombre', 's.tipo AS sanitario_tipo',
                'e.id_edificio', 'e.nombre AS edificio_nombre',
            ])
            ->from(['rp' => '{{%rondas_programadas}}'])
            ->innerJoin(['hss' => '{{%horarios_servicio_social}}'], 'hss.id_horario_ss = rp.id_horario_ss')
            ->innerJoin(['s' => '{{%sanitarios}}'], 's.id_sanitario = rp.id_sanitario')
            ->innerJoin(['e' => '{{%edificios}}'], 'e.id_edificio = s.id_edificio')
            ->where(['between', 'rp.fecha_programada', $lunes, $domingo])
            ->orderBy([
                'rp.fecha_programada' => SORT_ASC,
                'hss.hora_inicio' => SORT_ASC,
                'e.nombre' => SORT_ASC,
                'rp.hora_programada' => SORT_ASC,
            ])
            ->all();

        // construir días (lunes a domingo)
        $nombresDia = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
        $hoy = date('Y-m-d');
        $dias = [];
        for ($i = 0; $i < 7; $i++) {
            $fecha = date('Y-m-d', strtotime($lunes . " +{$i} days"));
            $dias[$fecha] = [
                'fecha' => $fecha,
                'nombre' => $nombresDia[$i],
                'dia' => (int) date('j', strtotime($fecha)),
                'mes' => (int) date('n', strtotime($fecha)),
                'esHoy' => $fecha === $hoy,
                'pasado' => $fecha < $hoy,
                'turnos' => [],
            ];
        }

        // llenar los días
        foreach ($filas as $f) {
            $fecha = $f['fecha_programada'];
            if (!isset($dias[$fecha])) {
                continue;
            }
            $turnoNombre = $f['nombre_turno'];
            $claveBloque = $f['id_horario_ss'] . '|' . $f['id_edificio'];

            if (!isset($dias[$fecha]['turnos'][$turnoNombre])) {
                $dias[$fecha]['turnos'][$turnoNombre] = [];
            }
            if (!isset($dias[$fecha]['turnos'][$turnoNombre][$claveBloque])) {
                $dias[$fecha]['turnos'][$turnoNombre][$claveBloque] = [
                    'id_horario_ss' => (int) $f['id_horario_ss'],
                    'horario' => substr($f['hora_inicio'], 0, 5) . ' - ' . substr($f['hora_fin'], 0, 5),
                    'id_edificio' => (int) $f['id_edificio'],
                    'edificio' => $f['edificio_nombre'],
                    'sanitarios' => [],
                ];
            }
            $dias[$fecha]['turnos'][$turnoNombre][$claveBloque]['sanitarios'][] = [
                'id_ronda' => (int) $f['id_ronda'],
                'id_sanitario' => (int) $f['id_sanitario'],
                'nombre' => $f['sanitario_nombre'],
                'tipo' => $f['sanitario_tipo'],
                'estado' => $f['estado'],
            ];
        }

        // convertir a arrays planos para la vista
        $diasFinales = [];
        foreach ($dias as $d) {
            $turnosArr = [];
            foreach ($d['turnos'] as $nombreTurno => $bloques) {
                $turnosArr[] = [
                    'nombre' => $nombreTurno,
                    'bloques' => array_values($bloques),
                ];
            }
            $d['turnos'] = $turnosArr;
            $diasFinales[] = $d;
        }

        // sanitarios por edificio (para el modal de "agregar")
        $sanitariosPorEdificio = [];
        foreach (Sanitarios::find()->where(['estado' => 1])->orderBy(['nombre' => SORT_ASC])->all() as $s) {
            $sanitariosPorEdificio[$s->id_edificio][] = [
                'id_sanitario' => (int) $s->id_sanitario,
                'nombre' => $s->nombre,
                'tipo' => $s->tipo,
            ];
        }

        return $this->render('programacion', [
            'semanaInicio' => $lunes,
            'semanaFin' => $domingo,
            'semanaAnterior' => date('Y-m-d', strtotime($lunes . ' -7 days')),
            'semanaSiguiente' => date('Y-m-d', strtotime($lunes . ' +7 days')),
            'dias' => $diasFinales,
            'sanitariosPorEdificio' => $sanitariosPorEdificio,
        ]);
    }

    private function calcularLunes($fecha = null)
    {
        $ts = $fecha ? strtotime($fecha) : time();
        $dow = (int) date('N', $ts); // 1 = lunes, 7 = domingo
        return date('Y-m-d', strtotime('-' . ($dow - 1) . ' days', $ts));
    }

    // ===== agregar sanitarios a un bloque existente =====
    public function actionAgregarSanitarios()
    {
        if ((int) Yii::$app->user->identity->id_rol !== 1) {
            throw new \yii\web\ForbiddenHttpException('Solo el administrador puede modificar rondas.');
        }

        $request = Yii::$app->request;
        $fecha = (string) $request->post('fecha', '');
        $idHorario = (int) $request->post('id_horario_ss', 0);
        $idEdificio = (int) $request->post('id_edificio', 0);
        $seleccionados = $request->post('sanitarios', []);
        $semana = (string) $request->post('semana', '');

        $redirect = $semana ? ['index', 'semana' => $semana] : ['index'];

        if ($fecha === '' || $idHorario <= 0 || $idEdificio <= 0 || empty($seleccionados) || !is_array($seleccionados)) {
            Yii::$app->session->setFlash('error', 'Faltan datos para agregar sanitarios.');
            return $this->redirect($redirect);
        }
        if ($fecha < date('Y-m-d')) {
            Yii::$app->session->setFlash('error', 'No se puede modificar una ronda de una fecha pasada.');
            return $this->redirect($redirect);
        }

        $turno = HorariosServicioSocial::findOne($idHorario);
        if (!$turno) {
            Yii::$app->session->setFlash('error', 'El turno no existe.');
            return $this->redirect($redirect);
        }

        // verificar que ningún sanitario pertenezca a otro edificio
        $seleccionadosInt = array_map('intval', $seleccionados);
        $sanitariosValidos = Sanitarios::find()
            ->where(['in', 'id_sanitario', $seleccionadosInt])
            ->andWhere(['id_edificio' => $idEdificio])
            ->select('id_sanitario')
            ->column();
        if (count($sanitariosValidos) !== count($seleccionadosInt)) {
            Yii::$app->session->setFlash('error', 'Uno o más sanitarios no pertenecen al edificio seleccionado.');
            return $this->redirect($redirect);
        }

        // validar solapamiento (mismo edificio + mismo día + turno se cruza)
        $overlap = (new Query())
            ->from(['rp' => '{{%rondas_programadas}}'])
            ->innerJoin(['hss' => '{{%horarios_servicio_social}}'], 'hss.id_horario_ss = rp.id_horario_ss')
            ->innerJoin(['s' => '{{%sanitarios}}'], 's.id_sanitario = rp.id_sanitario')
            ->where(['rp.fecha_programada' => $fecha])
            ->andWhere(['s.id_edificio' => $idEdificio])
            ->andWhere(['<>', 'rp.id_horario_ss', $idHorario])
            ->andWhere(['<', 'hss.hora_inicio', $turno->hora_fin])
            ->andWhere(['>', 'hss.hora_fin', $turno->hora_inicio])
            ->exists();

        if ($overlap) {
            $nomEdif = Edificios::find()->select('nombre')->where(['id_edificio' => $idEdificio])->scalar();
            Yii::$app->session->setFlash('error',
                "El edificio {$nomEdif} ya tiene otra ronda que se cruza con este horario en esa fecha.");
            return $this->redirect($redirect);
        }

        $creadas = 0;
        $duplicadas = 0;
        foreach ($seleccionadosInt as $idSanitario) {
            $existe = RondasProgramadas::find()->where([
                'id_sanitario' => $idSanitario,
                'id_horario_ss' => $idHorario,
                'fecha_programada' => $fecha,
            ])->exists();
            if ($existe) {
                $duplicadas++;
                continue;
            }
            $r = new RondasProgramadas();
            $r->id_sanitario = $idSanitario;
            $r->id_horario_ss = $idHorario;
            $r->fecha_programada = $fecha;
            $r->hora_programada = $turno->hora_inicio;
            $r->estado = 'Pendiente';
            if ($r->save(false)) {
                $creadas++;
            }
        }

        $msg = "Sanitarios agregados: {$creadas}.";
        if ($duplicadas > 0) {
            $msg .= " Ya existían: {$duplicadas}.";
        }
        Yii::$app->session->setFlash('success', $msg);
        return $this->redirect($redirect);
    }

    // ===== eliminar 1 sanitario (con redirect a la semana) =====
    public function actionDelete($id_ronda)
    {
        $model = $this->findModel($id_ronda);
        $semana = (string) Yii::$app->request->post('semana', '');
        $redirect = $semana ? ['index', 'semana' => $semana] : ['index'];

        if (Verificaciones::find()->where(['id_ronda' => $id_ronda])->exists()) {
            Yii::$app->session->setFlash('error',
                'Este sanitario ya tiene una verificación registrada y no se puede eliminar.');
            return $this->redirect($redirect);
        }

        $model->delete();
        Yii::$app->session->setFlash('success', 'Sanitario eliminado de la ronda.');
        return $this->redirect($redirect);
    }

    public function actionHistorial()
{
    if ((int) Yii::$app->user->identity->id_rol !== 1) {
        throw new \yii\web\ForbiddenHttpException('Solo el administrador puede ver el historial.');
    }

    $hoy = date('Y-m-d');

    // valores del filtro
    $desde = (string) Yii::$app->request->get('desde', '');
    $hasta = (string) Yii::$app->request->get('hasta', '');

    // si no hay filtro → mostrar últimos 30 días por defecto
    if ($desde === '' && $hasta === '') {
        $desde = date('Y-m-d', strtotime('-30 days'));
        $hasta = $hoy;
    }
    // normalizar
    if ($desde === '') {
        $desde = date('Y-m-d', strtotime('-30 days'));
    }
    if ($hasta === '') {
        $hasta = $hoy;
    }
    // el historial es solo pasado, hasta no puede pasar de hoy
    if ($hasta > $hoy) {
        $hasta = $hoy;
    }

    $filas = (new Query())
        ->select([
            'rp.id_ronda', 'rp.estado', 'rp.fecha_programada', 'rp.hora_programada',
            'hss.id_horario_ss', 'hss.nombre_turno', 'hss.hora_inicio', 'hss.hora_fin',
            's.id_sanitario', 's.nombre AS sanitario_nombre',
            'e.id_edificio', 'e.nombre AS edificio_nombre',
            'v.id_verificacion', 'v.fecha_hora_inicio', 'v.fecha_hora_fin', 'v.resultado_general',
            'a.id_alumno', 'a.matricula',
            'u.nombre AS alumno_nombre', 'u.apellidos AS alumno_apellidos',
        ])
        ->from(['rp' => '{{%rondas_programadas}}'])
        ->innerJoin(['hss' => '{{%horarios_servicio_social}}'], 'hss.id_horario_ss = rp.id_horario_ss')
        ->innerJoin(['s' => '{{%sanitarios}}'], 's.id_sanitario = rp.id_sanitario')
        ->innerJoin(['e' => '{{%edificios}}'], 'e.id_edificio = s.id_edificio')
        ->leftJoin(['v' => '{{%verificaciones}}'], 'v.id_ronda = rp.id_ronda AND v.fecha_hora_fin IS NOT NULL')
        ->leftJoin(['a' => '{{%alumnos_servicio_social}}'], 'a.id_alumno = v.id_alumno')
        ->leftJoin(['u' => '{{%usuarios}}'], 'u.id_usuario = a.id_usuario')
        ->where(['between', 'rp.fecha_programada', $desde, $hasta])
        ->orderBy([
            'rp.fecha_programada' => SORT_DESC,
            'hss.hora_inicio' => SORT_ASC,
            'e.nombre' => SORT_ASC,
            's.nombre' => SORT_ASC,
        ])
        ->all();

    // agrupar por fecha
    $porFecha = [];
    $totalAtendidas = 0;
    $totalReportes = 0;

    foreach ($filas as $f) {
        $fecha = $f['fecha_programada'];
        $atendida = $f['id_verificacion'] !== null;
        $reportes = 0;
        if ($atendida) {
            $reportes = (int) Reportes::find()
                ->where(['id_verificacion' => $f['id_verificacion']])
                ->count();
            $totalAtendidas++;
        }
        $totalReportes += $reportes;

        if (!isset($porFecha[$fecha])) {
            $porFecha[$fecha] = [];
        }
        $porFecha[$fecha][] = [
            'turno' => $f['nombre_turno'],
            'horario' => substr($f['hora_inicio'], 0, 5) . ' - ' . substr($f['hora_fin'], 0, 5),
            'edificio' => $f['edificio_nombre'],
            'sanitario' => $f['sanitario_nombre'],
            'id_ronda' => (int) $f['id_ronda'],
            'id_verificacion' => $f['id_verificacion'],
            'atendida' => $atendida,
            'hora_realizacion' => $f['fecha_hora_inicio'],
            'alumno_nombre' => $f['id_alumno']
                ? trim(($f['alumno_nombre'] ?? '') . ' ' . ($f['alumno_apellidos'] ?? ''))
                : null,
            'matricula' => $f['matricula'],
            'total_reportes' => $reportes,
        ];
    }

    $totalRondas = count($filas);
    $totalNoAtendidas = $totalRondas - $totalAtendidas;

    return $this->render('historial', [
        'porFecha' => $porFecha,
        'desde' => $desde,
        'hasta' => $hasta,
        'hoy' => $hoy,
        'totalRondas' => $totalRondas,
        'totalAtendidas' => $totalAtendidas,
        'totalNoAtendidas' => $totalNoAtendidas,
        'totalReportes' => $totalReportes,
    ]);
}

    // ===== create (igual que antes) =====
    public function actionCreate()
{
    $model = new RondasProgramadas();
    $model->fecha_programada = date('Y-m-d');
    $model->estado = 'Pendiente';

    $turnos = HorariosServicioSocial::find()
        ->where(['estado' => 1])
        ->orderBy(['dia_semana' => SORT_ASC, 'hora_inicio' => SORT_ASC])
        ->all();

    $sanitarios = Sanitarios::find()
        ->alias('s')
        ->select(['s.id_sanitario', 's.nombre', 's.tipo', 'e.nombre AS edificio', 'e.id_edificio'])
        ->innerJoin(['e' => '{{%edificios}}'], 'e.id_edificio = s.id_edificio')
        ->where(['s.estado' => 1])
        ->orderBy(['e.nombre' => SORT_ASC, 's.nombre' => SORT_ASC])
        ->asArray()
        ->all();

    if ($this->request->isPost) {
        // el modelo carga fecha_programada, hora_programada, estado, etc.
        $model->load($this->request->post());

        // estos vienen en la raíz del POST (no son campos del modelo)
        $idHorario = (int) $this->request->post('id_horario_ss', 0);
        $seleccionados = $this->request->post('sanitarios', []);

        $fecha = (string) $model->fecha_programada;
        $estado = (string) ($model->estado ?: 'Pendiente');

        $errores = [];
        if ($fecha === '') {
            $errores[] = 'Selecciona una fecha.';
        }
        if ($idHorario <= 0) {
            $errores[] = 'Selecciona un turno de servicio social.';
        }
        if (empty($seleccionados) || !is_array($seleccionados)) {
            $errores[] = 'Selecciona al menos un sanitario.';
        }

        $turno = $idHorario > 0 ? HorariosServicioSocial::findOne($idHorario) : null;
        if ($idHorario > 0 && !$turno) {
            $errores[] = 'El turno seleccionado no existe.';
        }

        // validar que el turno corresponda al día de la fecha
        if ($turno && $fecha !== '') {
            $dias = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
            $diaFecha = $dias[(int) date('w', strtotime($fecha))];
            if ($turno->dia_semana !== $diaFecha) {
                $errores[] = "El turno seleccionado es para {$turno->dia_semana}, pero la fecha elegida es {$diaFecha}.";
            }
        }

        // validar cruce por edificio
        if (empty($errores) && $turno && $fecha !== '') {
            $seleccionadosInt = array_map('intval', $seleccionados);
            $idsEdificios = Sanitarios::find()
                ->select('id_edificio')
                ->where(['in', 'id_sanitario', $seleccionadosInt])
                ->column();
            $idsEdificios = array_unique(array_map('intval', $idsEdificios));

            foreach ($idsEdificios as $idEdificio) {
                $overlap = (new Query())
                    ->from(['rp' => '{{%rondas_programadas}}'])
                    ->innerJoin(['hss' => '{{%horarios_servicio_social}}'], 'hss.id_horario_ss = rp.id_horario_ss')
                    ->innerJoin(['s' => '{{%sanitarios}}'], 's.id_sanitario = rp.id_sanitario')
                    ->where(['rp.fecha_programada' => $fecha])
                    ->andWhere(['s.id_edificio' => $idEdificio])
                    ->andWhere(['<', 'hss.hora_inicio', $turno->hora_fin])
                    ->andWhere(['>', 'hss.hora_fin', $turno->hora_inicio])
                    ->exists();

                if ($overlap) {
                    $nomEdif = Edificios::find()
                        ->select('nombre')
                        ->where(['id_edificio' => $idEdificio])
                        ->scalar();
                    $errores[] = "El edificio {$nomEdif} ya tiene una ronda que se cruza con este horario.";
                }
            }
        }

        if (empty($errores) && $turno) {
            $creadas = 0;
            $duplicadas = 0;

            foreach ($seleccionados as $idSanitario) {
                $idSanitario = (int) $idSanitario;
                $existe = RondasProgramadas::find()
                    ->where([
                        'id_sanitario' => $idSanitario,
                        'id_horario_ss' => $idHorario,
                        'fecha_programada' => $fecha,
                    ])
                    ->exists();
                if ($existe) {
                    $duplicadas++;
                    continue;
                }

                $r = new RondasProgramadas();
                $r->id_sanitario = $idSanitario;
                $r->id_horario_ss = $idHorario;
                $r->fecha_programada = $fecha;
                $r->hora_programada = $turno->hora_inicio;
                $r->estado = $estado;

                if ($r->save(false)) {
                    $creadas++;
                }
            }

            $msg = "Rondas creadas: {$creadas}.";
            if ($duplicadas > 0) {
                $msg .= " Omitidas por duplicado: {$duplicadas}.";
            }
            Yii::$app->session->setFlash('success', $msg);
            return $this->redirect(['index', 'semana' => $this->calcularLunes($fecha)]);
        }

        foreach ($errores as $e) {
            Yii::$app->session->setFlash('error', $e);
        }
    }

    return $this->render('create', [
        'model' => $model,
        'turnos' => $turnos,
        'sanitarios' => $sanitarios,
    ]);
}

    public function actionUpdate($id_ronda)
    {
        $model = $this->findModel($id_ronda);
        if ($model->fecha_programada < date('Y-m-d')) {
            Yii::$app->session->setFlash('error', 'No se puede editar una ronda de una fecha ya pasada.');
            return $this->redirect(['index']);
        }
        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Ronda actualizada.');
            return $this->redirect(['index', 'semana' => $this->calcularLunes($model->fecha_programada)]);
        }
        $turnos = HorariosServicioSocial::find()->where(['estado' => 1])->all();
        $sanitarios = Sanitarios::find()->where(['estado' => 1])->all();
        return $this->render('update', ['model' => $model, 'turnos' => $turnos, 'sanitarios' => $sanitarios]);
    }

    public function actionView($id_ronda)
    {
        return $this->render('view', ['model' => $this->findModel($id_ronda)]);
    }

    protected function findModel($id_ronda)
    {
        if (($model = RondasProgramadas::findOne(['id_ronda' => $id_ronda])) !== null) {
            return $model;
        }
        throw new NotFoundHttpException('La ronda no existe.');
    }
}
