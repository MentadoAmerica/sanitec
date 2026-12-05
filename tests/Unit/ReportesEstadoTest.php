<?php

declare(strict_types=1);

namespace app\tests\Unit;

use app\controllers\ReportesController;
use app\models\Reportes;
use app\models\ServicioReportes;
use app\models\User;
use app\tests\Support\EsquemaPruebas;
use Codeception\Test\Unit;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\MethodNotAllowedHttpException;

/**
 * Cambio de estado de reportes: transiciones por área, cierre con artículos pendientes, devolución, historial,
 * transacción y permisos del controlador (base SQLite de pruebas).
 */
final class ReportesEstadoTest extends Unit
{
    private const TABLAS = ['reportes', 'historial_reportes', 'reportes_danos', 'sanitarios', 'tipos_reporte'];

    private string $metodoAnterior = '';

    protected function _before(): void
    {
        EsquemaPruebas::crear(...self::TABLAS);
        $db = Yii::$app->db;
        $db->createCommand()->insert('sanitarios', ['id_edificio' => 1, 'nombre' => 'R1-01', 'codigo_qr' => 'SAN-T1', 'estado' => 1])->execute();
        $db->createCommand()->insert('tipos_reporte', ['nombre' => 'FUGA', 'estado' => 1])->execute();
        $this->metodoAnterior = $_SERVER['REQUEST_METHOD'] ?? '';
    }

    protected function _after(): void
    {
        $_SERVER['REQUEST_METHOD'] = $this->metodoAnterior;
        Yii::$app->request->setBodyParams([]);
        Yii::$app->user->setIdentity(null);
        Yii::$app->session->removeAllFlashes();
        EsquemaPruebas::eliminar(...self::TABLAS);
    }

    private function reporte(string $estado, string $area = 'intendencia'): int
    {
        Yii::$app->db->createCommand()->insert('reportes', [
            'id_sanitario' => 1, 'id_tipo_reporte' => 1, 'id_usuario_reporta' => 100, 'fecha_hora_reporte' => '2026-12-04 10:00:00',
            'prioridad' => 'normal', 'area_responsable' => $area, 'estado' => $estado,
        ])->execute();

        return (int) Yii::$app->db->getLastInsertID();
    }

    private function estado(int $id): string
    {
        return (string) Yii::$app->db->createCommand('SELECT estado FROM reportes WHERE id_reporte = :i', [':i' => $id])->queryScalar();
    }

    private function historial(int $id): array
    {
        return Yii::$app->db->createCommand('SELECT * FROM historial_reportes WHERE id_reporte = :i ORDER BY id_historial', [':i' => $id])->queryAll();
    }

    private function articulo(int $idReporte, string $atencion): void
    {
        Yii::$app->db->createCommand()->insert('reportes_danos', [
            'id_reporte' => $idReporte, 'ubicacion_especifica' => 'LAVABO 1', 'estado_atencion' => $atencion,
        ])->execute();
    }

    /** @return array<string, array<string, string[]>> */
    public static function transicionesEsperadas(): array
    {
        return [
            'intendencia' => [
                'Pendiente' => ['En atención', 'Atendido', 'Cerrado'],
                'En atención' => ['Atendido', 'Cerrado'],
                'Atendido' => ['Cerrado'],
                'Cerrado' => [],
            ],
            'recursos_materiales' => [
                'Pendiente' => ['En atención'],
                'En atención' => ['Atendido'],
                'Atendido' => ['Cerrado'],
                'Cerrado' => [],
            ],
        ];
    }

    public function testTransicionesPermitidasYRechazadasPorArea(): void
    {
        foreach (self::transicionesEsperadas() as $area => $mapa) {
            foreach ($mapa as $desde => $permitidos) {
                foreach (Reportes::ESTADOS as $hacia) {
                    $id = $this->reporte($desde, $area);
                    $etiqueta = "$area: $desde → $hacia";

                    try {
                        $r = ServicioReportes::cambiarEstado($id, $hacia, 'nota');
                        verify(in_array($hacia, $permitidos, true))->true($etiqueta);
                        verify($r->estado)->same($hacia);
                        verify($this->estado($id))->same($hacia);
                        verify($this->historial($id))->arrayCount(1);
                    } catch (\DomainException $e) {
                        verify(in_array($hacia, $permitidos, true))->false($etiqueta);
                        verify($this->estado($id))->same($desde);
                        verify($this->historial($id))->arrayCount(0);
                    }
                }
            }
        }
    }

    public function testHistorialConservaEstadosObservacionYFecha(): void
    {
        $id = $this->reporte('Pendiente');

        ServicioReportes::cambiarEstado($id, 'En atención', '  se envió al personal  ');

        $h = $this->historial($id);
        verify($h)->arrayCount(1);
        verify($h[0]['estado_anterior'])->same('Pendiente');
        verify($h[0]['estado_nuevo'])->same('En atención');
        verify($h[0]['observaciones'])->same('se envió al personal');
        verify($h[0]['fecha_hora'])->notEmpty();
    }

    public function testCerrarRegistraFechaDeCierre(): void
    {
        $id = $this->reporte('Atendido');

        $r = ServicioReportes::cambiarEstado($id, 'Cerrado');

        verify($r->fecha_cierre)->notEmpty();
    }

    public function testSinCambioEfectivoNoGeneraHistorial(): void
    {
        $id = $this->reporte('Pendiente');

        $this->expectException(\DomainException::class);
        try {
            ServicioReportes::cambiarEstado($id, 'Pendiente');
        } finally {
            verify($this->historial($id))->arrayCount(0);
        }
    }

    public function testNoSePuedeCerrarConArticulosPendientes(): void
    {
        $id = $this->reporte('Atendido', 'recursos_materiales');
        $this->articulo($id, 'pendiente');

        try {
            ServicioReportes::cambiarEstado($id, 'Cerrado');
            $this->fail('Debió rechazar el cierre');
        } catch (\DomainException $e) {
            verify($e->getMessage())->stringContainsString('artículos afectados con atención pendiente');
        }
        verify($this->estado($id))->same('Atendido');
        verify($this->historial($id))->arrayCount(0);

        Yii::$app->db->createCommand()->update('reportes_danos', ['estado_atencion' => 'atendido'], ['id_reporte' => $id])->execute();
        ServicioReportes::cambiarEstado($id, 'Cerrado');
        verify($this->estado($id))->same('Cerrado');
    }

    public function testDevolucionExigeMotivoYEstadoAtendido(): void
    {
        $atendido = $this->reporte('Atendido');
        $pendiente = $this->reporte('Pendiente');

        foreach ([[$atendido, '   '], [$pendiente, 'motivo']] as [$id, $motivo]) {
            try {
                ServicioReportes::cambiarEstado($id, 'En atención', $motivo, true);
                $this->fail('Debió rechazar la devolución');
            } catch (\DomainException $e) {
                verify($e->getMessage())->notEmpty();
            }
        }
        verify($this->estado($atendido))->same('Atendido');
        verify($this->historial($atendido))->arrayCount(0);

        ServicioReportes::cambiarEstado($atendido, 'En atención', 'la fuga persiste', true);
        verify($this->estado($atendido))->same('En atención');
        $h = $this->historial($atendido);
        verify($h)->arrayCount(1);
        verify($h[0]['estado_anterior'])->same('Atendido');
        verify($h[0]['estado_nuevo'])->same('En atención');
        verify($h[0]['observaciones'])->same('devuelto por admin: la fuga persiste');
    }

    public function testSiFallaElHistorialSeRevierteElCambioDeEstado(): void
    {
        $id = $this->reporte('Pendiente');
        Yii::$app->db->createCommand('DROP TABLE historial_reportes')->execute();
        Yii::$app->db->getSchema()->refresh();

        try {
            ServicioReportes::cambiarEstado($id, 'En atención');
            $this->fail('Debió fallar el historial');
        } catch (\DomainException $e) {
            $this->fail('No era un rechazo de negocio: ' . $e->getMessage());
        } catch (\Throwable $e) {
            verify($e)->instanceOf(\Throwable::class);
        }

        verify($this->estado($id))->same('Pendiente');
    }

    public function testElCambioDeEstadoNoSobrescribeUnEstadoModificadoPorOtroProceso(): void
    {
        $id = $this->reporte('Pendiente');
        $viejo = Reportes::findOne($id);
        Yii::$app->db->createCommand()->update('reportes', ['estado' => 'Atendido'], ['id_reporte' => $id])->execute();

        // la actualización condicionada al estado leído no afecta filas cuando el estado ya cambió
        $filas = Reportes::updateAll(['estado' => 'En atención'], ['id_reporte' => $id, 'estado' => $viejo->estado]);

        verify($filas)->same(0);
        verify($this->estado($id))->same('Atendido');
    }

    private function iniciarSesionComo(int $idRol): void
    {
        // en la base de pruebas la tabla "user" no tiene id_rol: se usa una identidad mínima con el rol indicado
        $usuario = new class ($idRol) extends User {
            public $id_rol;

            public function __construct(int $idRol)
            {
                parent::__construct();
                $this->id_rol = $idRol;
            }

            public function getId()
            {
                return 100;
            }
        };
        Yii::$app->user->setIdentity($usuario);
    }

    private function ejecutar(string $accion, int $id, string $metodo, array $datos = [])
    {
        $_SERVER['REQUEST_METHOD'] = $metodo;
        Yii::$app->request->setBodyParams($datos);
        $controlador = new ReportesController('reportes', Yii::$app);
        Yii::$app->controller = $controlador;

        return $controlador->runAction($accion, ['id_reporte' => $id]);
    }

    public function testSoloElAdministradorPuedeCambiarEstados(): void
    {
        $id = $this->reporte('Pendiente');

        foreach ([2, 3, 4, 5] as $rol) {
            $this->iniciarSesionComo($rol);
            foreach (['cambiar-estado', 'devolver', 'update'] as $accion) {
                try {
                    $this->ejecutar($accion, $id, 'POST', ['nuevo_estado' => 'Cerrado', 'observacion' => 'x']);
                    $this->fail("Rol $rol no debió ejecutar $accion");
                } catch (ForbiddenHttpException $e) {
                    verify($e)->instanceOf(ForbiddenHttpException::class);
                }
            }
        }
        verify($this->estado($id))->same('Pendiente');
        verify($this->historial($id))->arrayCount(0);
    }

    public function testCambiarEstadoYDevolverRechazanPeticionesGet(): void
    {
        $id = $this->reporte('Atendido');
        $this->iniciarSesionComo(1);

        foreach (['cambiar-estado', 'devolver'] as $accion) {
            try {
                $this->ejecutar($accion, $id, 'GET', []);
                $this->fail("$accion debió rechazar GET");
            } catch (MethodNotAllowedHttpException $e) {
                verify($e)->instanceOf(MethodNotAllowedHttpException::class);
            }
        }
        verify($this->estado($id))->same('Atendido');
    }

    public function testAdministradorCambiaEstadoYVeMensajes(): void
    {
        $id = $this->reporte('Pendiente');
        $this->iniciarSesionComo(1);

        $this->ejecutar('cambiar-estado', $id, 'POST', ['nuevo_estado' => 'En atención', 'observacion' => 'ok']);
        verify($this->estado($id))->same('En atención');
        verify(Yii::$app->session->getFlash('success'))->stringContainsString('En atención');

        $this->ejecutar('cambiar-estado', $id, 'POST', ['nuevo_estado' => 'Inventado']);
        verify($this->estado($id))->same('En atención');
        verify(Yii::$app->session->getFlash('error'))->stringContainsString('no permitida');

        $this->ejecutar('devolver', $id, 'POST', ['observacion' => '']);
        verify(Yii::$app->session->getFlash('error'))->notEmpty();
        verify($this->historial($id))->arrayCount(1);
    }

    public function testElCierreConArticulosPendientesPorPostDirectoMuestraErrorYNoCambia(): void
    {
        $id = $this->reporte('Atendido', 'recursos_materiales');
        $this->articulo($id, 'pendiente');
        $this->iniciarSesionComo(1);

        $this->ejecutar('cambiar-estado', $id, 'POST', ['nuevo_estado' => 'Cerrado']);

        verify($this->estado($id))->same('Atendido');
        verify(Yii::$app->session->getFlash('error'))->stringContainsString('artículos afectados');
        verify($this->historial($id))->arrayCount(0);
    }

    public function testActualizarUnReporteNoPermiteCambiarElEstado(): void
    {
        $id = $this->reporte('Pendiente');
        $this->iniciarSesionComo(1);

        $this->ejecutar('update', $id, 'POST', ['Reportes' => ['estado' => 'Cerrado', 'fecha_cierre' => '2026-12-05 00:00:00', 'prioridad' => 'alta']]);

        verify($this->estado($id))->same('Pendiente');
        verify(Yii::$app->db->createCommand('SELECT fecha_cierre FROM reportes WHERE id_reporte = :i', [':i' => $id])->queryScalar())->null();
    }
}
