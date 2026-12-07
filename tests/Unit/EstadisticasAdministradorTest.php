<?php

declare(strict_types=1);

namespace app\tests\Unit;

use app\controllers\SitioController;
use app\models\EstadisticasAdministrador;
use app\models\LoginForm;
use app\models\User;
use app\tests\Support\EsquemaPruebas;
use Codeception\Test\Unit;
use DateTimeImmutable;
use DateTimeZone;
use Yii;
use yii\base\Security;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

final class EstadisticasAdministradorTest extends Unit
{
    private const TABLAS = [
        'edificios',
        'sanitarios',
        'user',
        'usuarios',
        'reportes',
        'horarios_servicio_social',
        'rondas_programadas',
        'verificaciones',
        'evaluaciones_satisfaccion',
        'preguntas_satisfaccion',
        'respuestas_satisfaccion',
        'opciones_satisfaccion',
    ];

    private DateTimeImmutable $ahora;

    protected function _before(): void
    {
        EsquemaPruebas::crear(...self::TABLAS);
        $this->ahora = new DateTimeImmutable('2026-12-06 15:00:00', new DateTimeZone('America/Matamoros'));
        $db = Yii::$app->db;
        $db->createCommand()->insert('edificios', ['nombre' => 'Edificio R', 'estado' => 1])->execute();
        foreach ([
            ['R1-01', 1],
            ['R1-02', 1],
            ['R1-03', 0],
        ] as [$nombre, $estado]) {
            $db->createCommand()->insert('sanitarios', [
                'id_edificio' => 1,
                'nombre' => $nombre,
                'codigo_qr' => 'QR-' . $nombre,
                'estado' => $estado,
            ])->execute();
        }
    }

    protected function _after(): void
    {
        Yii::$app->user->setIdentity(null);
        EsquemaPruebas::eliminar(...self::TABLAS);
    }

    public function testIndicadoresEstadosAreasSatisfaccionYTopSanitarios(): void
    {
        $hoy = $this->ahora->format('Y-m-d');
        foreach ([
            [1, 'Pendiente', 'intendencia'],
            [1, 'En atención', 'intendencia'],
            [2, 'Atendido', 'recursos_materiales'],
            [2, 'Cerrado', 'recursos_materiales'],
        ] as [$sanitario, $estado, $area]) {
            $this->crearReporte((int) $sanitario, $estado, $area, $hoy . ' 10:00:00');
        }
        $this->crearReporte(1, 'Pendiente', 'intendencia', $this->ahora->modify('-1 day')->format('Y-m-d') . ' 10:00:00');

        Yii::$app->db->createCommand()->insert('preguntas_satisfaccion', [
            'id_pregunta' => 1,
            'pregunta' => '¿Cómo calificas la limpieza general?',
            'clave' => null,
            'version_encuesta' => 1,
        ])->execute();
        Yii::$app->db->createCommand()->insert('preguntas_satisfaccion', [
            'id_pregunta' => 2,
            'pregunta' => '¿Qué tan satisfecho estás?',
            'clave' => 'satisfaccion_general',
            'version_encuesta' => 2,
        ])->execute();
        Yii::$app->db->createCommand()->insert('opciones_satisfaccion', [
            'id_opcion' => 1, 'id_pregunta' => 2, 'texto' => 'Insatisfecho', 'valor' => 2,
        ])->execute();
        Yii::$app->db->createCommand()->insert('opciones_satisfaccion', [
            'id_opcion' => 2, 'id_pregunta' => 2, 'texto' => 'Satisfecho', 'valor' => 4,
        ])->execute();

        $evaluaciones = [
            [1, 1, 5],
            [2, 2, 4],
            [2, 2, 2],
            [2, 1, 5],
        ];
        foreach ($evaluaciones as [$version, $idSanitario, $calificacion]) {
            Yii::$app->db->createCommand()->insert('evaluaciones_satisfaccion', [
                'id_sanitario' => $idSanitario,
                'fecha_hora' => $hoy . ' 11:00:00',
                'calificacion_general' => $calificacion,
                'version_encuesta' => $version,
            ])->execute();
        }
        Yii::$app->db->createCommand()->insert('respuestas_satisfaccion', [
            'id_evaluacion' => 2, 'id_pregunta' => 2, 'id_opcion' => 2, 'valor_numerico' => 4, 'aplica' => 1,
        ])->execute();
        Yii::$app->db->createCommand()->insert('respuestas_satisfaccion', [
            'id_evaluacion' => 3, 'id_pregunta' => 2, 'id_opcion' => 1, 'valor_numerico' => 2, 'aplica' => 1,
        ])->execute();
        Yii::$app->db->createCommand()->insert('respuestas_satisfaccion', [
            'id_evaluacion' => 4, 'id_pregunta' => 2, 'id_opcion' => 2, 'valor_numerico' => 4, 'aplica' => 0,
        ])->execute();
        $filtros = EstadisticasAdministrador::resolverPeriodo('hoy', null, null, $this->ahora);
        $datos = (new EstadisticasAdministrador($filtros, $this->ahora))->obtener();

        verify($datos['sanitariosActivos'])->same(2);
        verify($datos['reportesPendientes'])->same(3);
        verify($datos['reportesCerrados'])->same(1);
        verify($datos['reportesPorEstado'])->equals([
            'Pendiente' => 1, 'En atención' => 1, 'Atendido' => 1, 'Cerrado' => 1,
        ]);
        verify($datos['reportesPorArea'])->equals(['Intendencia' => 2, 'Recursos Materiales' => 2]);
        verify($datos['encuestas'])->same(4);
        verify($datos['respuestasSatisfaccion'])->same(2);
        verify($datos['satisfaccionPromedio'])->same(3.0);
        verify($datos['distribucionSatisfaccion'])->equals([
            ['valor' => 2, 'etiqueta' => 'Insatisfecho', 'cantidad' => 1],
            ['valor' => 4, 'etiqueta' => 'Satisfecho', 'cantidad' => 1],
        ]);
        verify($datos['sanitariosConMasReportes'][0]['sanitario'])->same('R1-01');
        verify($datos['sanitariosConMasReportes'][0]['cantidad'])->same(2);

        $todos = EstadisticasAdministrador::resolverPeriodo('todos', null, null, $this->ahora);
        verify((new EstadisticasAdministrador($todos, $this->ahora))->obtener()['totalReportes'])->same(5);
        $rango = EstadisticasAdministrador::resolverPeriodo('rango', $hoy, $hoy, $this->ahora);
        verify((new EstadisticasAdministrador($rango, $this->ahora))->obtener()['totalReportes'])->same(4);

        $identidad = new User();
        $identidad->id_rol = 1;
        Yii::$app->user->setIdentity($identidad);
        Yii::$app->request->setQueryParams([]);
        $controlador = new SitioController('site', Yii::$app, Yii::$app->mailer, new Security());
        Yii::$app->controller = $controlador;
        $html = $controlador->actionEstadisticas();
        self::assertStringContainsString('Promedio de satisfacción', $html);
        self::assertStringContainsString('Respuestas válidas', $html);
        self::assertStringContainsString('Insatisfecho', $html);
        self::assertStringNotContainsString('La versión 1 no tenía', $html);
    }

    public function testRondasFuturasNoSeCuentanComoVencidas(): void
    {
        $db = Yii::$app->db;
        $db->createCommand()->insert('horarios_servicio_social', [
            'dia_semana' => 'Domingo', 'hora_inicio' => '08:00:00', 'hora_fin' => '14:00:00', 'estado' => 1,
        ])->execute();
        $db->createCommand()->insert('horarios_servicio_social', [
            'dia_semana' => 'Domingo', 'hora_inicio' => '15:00:00', 'hora_fin' => '16:00:00', 'estado' => 1,
        ])->execute();
        $ayer = $this->ahora->modify('-1 day')->format('Y-m-d');
        $hoy = $this->ahora->format('Y-m-d');
        $manana = $this->ahora->modify('+1 day')->format('Y-m-d');
        foreach ([
            [1, $hoy, 1],
            [1, $hoy, 1],
            [2, $hoy, 2],
            [1, $manana, 1],
            [1, $ayer, 1],
        ] as [$sanitario, $fecha, $horario]) {
            $db->createCommand()->insert('rondas_programadas', [
                'id_sanitario' => $sanitario,
                'id_horario_ss' => $horario,
                'fecha_programada' => $fecha,
                'hora_programada' => '08:00:00',
            ])->execute();
        }
        $db->createCommand()->insert('verificaciones', [
            'id_ronda' => 1,
            'fecha_hora_inicio' => $hoy . ' 09:00:00',
        ])->execute();

        $filtros = EstadisticasAdministrador::resolverPeriodo('todos', null, null, $this->ahora);
        $datos = (new EstadisticasAdministrador($filtros, $this->ahora))->obtener();

        verify($datos['rondas'])->equals([
            'programadas' => 5,
            'completadas' => 1,
            'vencidas' => 2,
            'cumplimiento' => 33.3,
        ]);
    }

    public function testPeriodoPersonalizadoValidaFechasYUsaLimitesLocales(): void
    {
        $filtros = EstadisticasAdministrador::resolverPeriodo('rango', '2026-12-01', '2026-12-06', $this->ahora);
        verify($filtros['desde'])->same('2026-12-01 00:00:00');
        verify($filtros['hasta'])->same('2026-12-06 23:59:59');

        $this->expectException(BadRequestHttpException::class);
        EstadisticasAdministrador::resolverPeriodo('rango', '2026-12-01 OR 1=1', '2026-12-06', $this->ahora);
    }

    public function testPeriodoUsaZonaAmericaMatamoros(): void
    {
        $utc = new DateTimeImmutable('2026-12-07 02:30:00', new DateTimeZone('UTC'));
        $filtros = EstadisticasAdministrador::resolverPeriodo('hoy', null, null, $utc);

        verify($filtros['desde'])->same('2026-12-06 00:00:00');
        verify($filtros['hasta'])->same('2026-12-06 20:30:00');
    }

    public function testNoHayDivisionesEntreCeroCuandoNoExistenDatos(): void
    {
        $filtros = EstadisticasAdministrador::resolverPeriodo('hoy', null, null, $this->ahora);
        $datos = (new EstadisticasAdministrador($filtros, $this->ahora))->obtener();

        verify($datos['reportesPendientes'])->same(0);
        verify($datos['encuestas'])->same(0);
        verify($datos['satisfaccionPromedio'])->null();
        verify($datos['respuestasSatisfaccion'])->same(0);
        verify($datos['rondas']['cumplimiento'])->null();
        verify($datos['sanitariosConMasReportes'])->same([]);
    }

    public function testLimitaElRankingASoloCincoSanitarios(): void
    {
        $hoy = $this->ahora->format('Y-m-d');
        for ($i = 4; $i <= 9; $i++) {
            Yii::$app->db->createCommand()->insert('sanitarios', [
                'id_edificio' => 1,
                'nombre' => 'R1-' . $i,
                'codigo_qr' => 'QR-R1-' . $i,
                'estado' => 1,
            ])->execute();
            $idSanitario = (int) Yii::$app->db->getLastInsertID();
            $this->crearReporte($idSanitario, 'Pendiente', 'intendencia', $hoy . ' 10:00:00');
        }

        $filtros = EstadisticasAdministrador::resolverPeriodo('hoy', null, null, $this->ahora);
        $datos = (new EstadisticasAdministrador($filtros, $this->ahora))->obtener();

        verify(count($datos['sanitariosConMasReportes']))->same(5);
    }

    public function testRegistroPublicoBloqueadoYEstadisticasDenegadasASinAdmin(): void
    {
        $controlador = new SitioController('site', Yii::$app, Yii::$app->mailer, new Security());
        try {
            $controlador->actionRegistro();
            self::fail('Se esperaba que la ruta de registro público respondiera como no encontrada.');
        } catch (NotFoundHttpException) {
            self::assertTrue(true);
        }

        $identidad = new User();
        $identidad->id_rol = 2;
        Yii::$app->user->setIdentity($identidad);
        try {
            $controlador->actionEstadisticas();
            self::fail('Se esperaba denegar estadísticas para un usuario que no es administrador.');
        } catch (ForbiddenHttpException) {
            self::assertTrue(true);
        }

        $identidad->id_rol = 1;
        Yii::$app->user->setIdentity($identidad);
        Yii::$app->controller = $controlador;
        $html = $controlador->actionEstadisticas();
        self::assertStringContainsString('Satisfacción de los usuarios', $html);
        self::assertStringContainsString('Sin datos de satisfacción en el periodo seleccionado', $html);
        self::assertStringNotContainsString('Reactivo:', $html);
        self::assertStringNotContainsString('La versión 1 no tenía', $html);
        self::assertStringContainsString('Reportes abiertos', $html);
    }

    public function testLoginUsaCorreoElectronicoYNoMuestraRegistroPublico(): void
    {
        Yii::$app->user->setIdentity(null);
        $controlador = new SitioController('site', Yii::$app, Yii::$app->mailer, new Security());
        Yii::$app->controller = $controlador;
        $controlador->layout = false;
        $uriAnterior = $_SERVER['REQUEST_URI'] ?? null;
        $_SERVER['REQUEST_URI'] = '/index.php?r=site/login';
        try {
            $html = Yii::$app->view->renderFile(
                Yii::getAlias('@app/views/site/login.php'),
                ['model' => new LoginForm()],
                $controlador,
            );

            self::assertStringContainsString('Correo electrónico', $html);
            self::assertStringContainsString('placeholder="correo@ejemplo.com"', $html);
            self::assertStringNotContainsString('Regístrate', $html);
        } finally {
            if ($uriAnterior === null) {
                unset($_SERVER['REQUEST_URI']);
            } else {
                $_SERVER['REQUEST_URI'] = $uriAnterior;
            }
        }
    }

    private function crearReporte(int $sanitario, string $estado, string $area, string $fecha): void
    {
        Yii::$app->db->createCommand()->insert('reportes', [
            'id_sanitario' => $sanitario,
            'id_tipo_reporte' => 1,
            'id_usuario_reporta' => 100,
            'fecha_hora_reporte' => $fecha,
            'area_responsable' => $area,
            'estado' => $estado,
        ])->execute();
    }
}
