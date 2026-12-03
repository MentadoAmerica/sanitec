<?php

declare(strict_types=1);

namespace app\tests\Unit;

use app\models\EstadoRonda;
use app\models\LimiteIntentosPin;
use app\models\PinAlumno;
use Codeception\Test\Unit;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Reglas de Servicio Social con cuenta compartida: estados de ronda, tolerancia, PIN y límites de intentos.
 * No usa base de datos (la SQLite de pruebas no contiene las tablas de Servicio Social).
 */
final class ServicioSocialCompartidoTest extends Unit
{
    private function ahora(string $fechaHora): DateTimeImmutable
    {
        return new DateTimeImmutable($fechaHora, new DateTimeZone(EstadoRonda::ZONA));
    }

    /** Ronda del jueves 2026-12-03 en un horario de 10:00 a 11:00. */
    private function fila(array $cambios = []): array
    {
        return array_merge([
            'fecha_programada' => '2026-12-03',
            'hora_inicio' => '10:00:00',
            'hora_fin' => '11:00:00',
            'dia_semana' => 'Jueves',
            'horario_estado' => 1,
            'id_verificacion' => null,
            'estado_especial' => null,
            'estado_ronda' => 'Programada',
        ], $cambios);
    }

    public function testEstadosPorHorario(): void
    {
        $this->assertSame(EstadoRonda::PROXIMA, EstadoRonda::calcular($this->fila(), $this->ahora('2026-12-03 09:59:59'))['codigo']);
        $disponible = EstadoRonda::calcular($this->fila(), $this->ahora('2026-12-03 10:00:00'));
        $this->assertSame(EstadoRonda::DISPONIBLE, $disponible['codigo']);
        $this->assertTrue($disponible['iniciar']);
        $this->assertSame(EstadoRonda::DISPONIBLE, EstadoRonda::calcular($this->fila(), $this->ahora('2026-12-03 11:00:00'))['codigo']);
        $vencida = EstadoRonda::calcular($this->fila(), $this->ahora('2026-12-03 11:00:01'));
        $this->assertSame(EstadoRonda::VENCIDA, $vencida['codigo']);
        $this->assertFalse($vencida['iniciar']);
        $this->assertNotSame('', $vencida['motivo']);
    }

    public function testHorarioInactivoYFechaInconsistenteNoPermitenIniciar(): void
    {
        $inactivo = EstadoRonda::calcular($this->fila(['horario_estado' => 0]), $this->ahora('2026-12-03 10:30:00'));
        $this->assertSame(EstadoRonda::INACTIVO, $inactivo['codigo']);
        $this->assertFalse($inactivo['iniciar']);

        $mal = EstadoRonda::calcular($this->fila(['dia_semana' => 'Miércoles']), $this->ahora('2026-12-03 10:30:00'));
        $this->assertSame(EstadoRonda::INCONSISTENTE, $mal['codigo']);
        $this->assertFalse($mal['iniciar']);
    }

    public function testCompletadaYEnCursoSegunVerificacion(): void
    {
        $ahora = $this->ahora('2026-12-03 10:30:00');
        $completada = EstadoRonda::calcular($this->fila(['id_verificacion' => 7, 'estado_especial' => 'sin_danos']), $ahora);
        $this->assertSame(EstadoRonda::COMPLETADA, $completada['codigo']);
        $this->assertFalse($completada['iniciar']);

        // el especial pendiente sigue retomable aunque haya terminado el horario
        $enCurso = EstadoRonda::calcular($this->fila(['id_verificacion' => 7, 'estado_especial' => 'pendiente']), $this->ahora('2026-12-03 18:00:00'));
        $this->assertSame(EstadoRonda::EN_CURSO, $enCurso['codigo']);
        $this->assertTrue($enCurso['continuar']);
        $this->assertFalse($enCurso['iniciar']);
    }

    public function testRondasDeOtrasFechas(): void
    {
        $this->assertSame(EstadoRonda::VENCIDA, EstadoRonda::calcular($this->fila(['fecha_programada' => '2026-12-02']), $this->ahora('2026-12-03 10:30:00'))['codigo']);
        $this->assertSame(EstadoRonda::PROXIMA, EstadoRonda::calcular($this->fila(['fecha_programada' => '2026-12-04']), $this->ahora('2026-12-03 10:30:00'))['codigo']);
    }

    public function testDiaDeLaFechaUsaLaSemanaEnEspanol(): void
    {
        $this->assertSame('Jueves', EstadoRonda::diaDeFecha('2026-12-03'));
        $this->assertSame('Domingo', EstadoRonda::diaDeFecha('2026-12-06'));
    }

    public function testToleranciaParaTerminarUnaVerificacionIniciada(): void
    {
        $fila = $this->fila();
        $inicio = ['fecha' => '2026-12-03'];
        $enTolerancia = $this->ahora('2026-12-03 11:10:00');
        $estado = EstadoRonda::calcular($fila, $enTolerancia) + ['fila' => $fila];
        $this->assertTrue(EstadoRonda::puedeFinalizar($estado, $inicio, $enTolerancia));
        $this->assertFalse(EstadoRonda::puedeFinalizar($estado, null, $enTolerancia), 'sin inicio registrado por el servidor no hay tolerancia');
        $this->assertFalse(EstadoRonda::puedeFinalizar($estado, ['fecha' => '2026-12-02'], $enTolerancia), 'el inicio de otro día no sirve');

        $fuera = $this->ahora('2026-12-03 11:16:00');
        $estadoFuera = EstadoRonda::calcular($fila, $fuera) + ['fila' => $fila];
        $this->assertFalse(EstadoRonda::puedeFinalizar($estadoFuera, $inicio, $fuera));

        $proxima = $this->ahora('2026-12-03 09:00:00');
        $this->assertFalse(EstadoRonda::puedeFinalizar(EstadoRonda::calcular($fila, $proxima) + ['fila' => $fila], $inicio, $proxima));
    }

    public function testHmacDelPinEsDeterministaYDependeDeLaClave(): void
    {
        $clave = str_repeat('k', 32);
        $a = PinAlumno::hash('012345', $clave);
        $this->assertSame($a, PinAlumno::hash('012345', $clave));
        $this->assertNotSame($a, PinAlumno::hash('012346', $clave));
        $this->assertNotSame($a, PinAlumno::hash('012345', str_repeat('x', 32)));
        $this->assertSame(64, strlen((string) $a));
        $this->assertNotSame('012345', $a);
    }

    public function testFormatoDelPinConservaCerosIniciales(): void
    {
        $this->assertTrue(PinAlumno::formatoValido('004217'));
        $this->assertTrue(PinAlumno::formatoValido('1234'));
        $this->assertFalse(PinAlumno::formatoValido('123'));
        $this->assertFalse(PinAlumno::formatoValido('12345678901'));
        $this->assertFalse(PinAlumno::formatoValido('12ab56'));
    }

    public function testLimitesDeIntentosPorSesionNoBloqueanOtrosDispositivos(): void
    {
        \Yii::$app->set('cache', new \yii\caching\ArrayCache());
        $a = ['sesion' => 'sesion-a', 'ip' => '10.0.0.5'];
        $b = ['sesion' => 'sesion-b', 'ip' => '10.0.0.6'];

        for ($i = 0; $i < LimiteIntentosPin::LIMITES['sesion']['max']; $i++) {
            LimiteIntentosPin::registrarFallo(2, $a);
        }
        $this->assertGreaterThan(0, LimiteIntentosPin::segundosBloqueo(2, $a), 'el dispositivo con demasiados fallos se bloquea');
        $this->assertSame(0, LimiteIntentosPin::segundosBloqueo(2, $b), 'otro dispositivo no queda bloqueado');
        $this->assertNull(LimiteIntentosPin::mensajeBloqueo(2, $b));
        $resultado = LimiteIntentosPin::identificar('123456', 2, $a);
        $this->assertNull($resultado['alumno']);
        $this->assertStringContainsString('Demasiados intentos', (string) $resultado['error']);
    }

    public function testBloqueoPorIpCompartidaEsMasHolgado(): void
    {
        \Yii::$app->set('cache', new \yii\caching\ArrayCache());
        // varios dispositivos con la misma IP: ninguno alcanza su límite de sesión, pero sí el de IP
        for ($i = 0; $i < LimiteIntentosPin::LIMITES['ip']['max']; $i++) {
            LimiteIntentosPin::registrarFallo(2, ['sesion' => 's' . $i, 'ip' => '10.0.0.9']);
        }
        $this->assertGreaterThan(0, LimiteIntentosPin::segundosBloqueo(2, ['sesion' => 'nueva', 'ip' => '10.0.0.9']));
        $this->assertSame(0, LimiteIntentosPin::segundosBloqueo(2, ['sesion' => 'nueva', 'ip' => '10.0.0.77']));
    }

    public function testFormatoInvalidoNoConsumeIntentos(): void
    {
        \Yii::$app->set('cache', new \yii\caching\ArrayCache());
        $ctx = ['sesion' => 'x', 'ip' => '10.0.0.1'];
        $this->assertNotNull(LimiteIntentosPin::identificar('', 2, $ctx)['error']);
        $this->assertNotNull(LimiteIntentosPin::identificar('abc', 2, $ctx)['error']);
        $this->assertSame(0, LimiteIntentosPin::segundosBloqueo(2, $ctx));
    }
}
