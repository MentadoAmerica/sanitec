<?php

declare(strict_types=1);

namespace app\tests\Unit;

use app\models\AlumnosServicioSocial;
use app\tests\Support\EsquemaPruebas;
use Codeception\Test\Unit;
use Yii;

/**
 * Alta y edición de alumnos de Servicio Social sin cuenta individual, y reglas del PIN (base SQLite de pruebas).
 */
final class AlumnosServicioSocialTest extends Unit
{
    protected function _before(): void
    {
        EsquemaPruebas::crear('alumnos_servicio_social');
    }

    protected function _after(): void
    {
        EsquemaPruebas::eliminar('alumnos_servicio_social');
    }

    private function alumno(array $datos): AlumnosServicioSocial
    {
        $a = new AlumnosServicioSocial();
        $a->load(['AlumnosServicioSocial' => $datos]);

        return $a;
    }

    private function insertarHeredado(string $pin, ?string $matricula = null): AlumnosServicioSocial
    {
        Yii::$app->db->createCommand()->insert('alumnos_servicio_social', [
            'nombre' => 'ANTIGUO', 'apellidos' => 'ALUMNO', 'matricula' => $matricula, 'pin' => $pin, 'estado' => 1,
        ])->execute();

        return AlumnosServicioSocial::findOne(['pin' => $pin]);
    }

    public function testAltaSinCuentaGuardaNombreYApellidosEnMayusculas(): void
    {
        $a = $this->alumno(['nombre' => '  josé ', 'apellidos' => 'peña núñez', 'matricula' => '202400001']);

        verify($a->save())->true();
        $a->refresh();
        verify($a->nombre)->equals('JOSÉ');
        verify($a->apellidos)->equals('PEÑA NÚÑEZ');
        verify($a->id_usuario)->null();
        verify($a->getNombreCompleto())->equals('JOSÉ PEÑA NÚÑEZ');
    }

    public function testNombreYApellidosSonObligatoriosYLimitados(): void
    {
        $a = $this->alumno(['nombre' => '   ', 'apellidos' => str_repeat('a', 101)]);

        verify($a->validate())->false();
        verify($a->hasErrors('nombre'))->true();
        verify($a->hasErrors('apellidos'))->true();
    }

    public function testNombreYApellidosSonAtributosSeguros(): void
    {
        $seguros = (new AlumnosServicioSocial())->safeAttributes();

        verify($seguros)->arrayContains('nombre');
        verify($seguros)->arrayContains('apellidos');
        verify($seguros)->arrayContains('regenerarPin');
    }

    public function testPinAutomaticoTieneSeisDigitosYSeGuarda(): void
    {
        $a = $this->alumno(['nombre' => 'Ana', 'apellidos' => 'Lopez']);

        verify($a->save())->true();
        verify($a->pinGenerado)->notNull();
        verify($a->pinGenerado)->stringMatchesFormat('%d');
        verify(strlen((string) $a->pinGenerado))->equals(6);
        verify($a->tienePinGuardado())->true();
    }

    public function testPinManualConservaCerosInicialesYExigeSeisDigitos(): void
    {
        $a = $this->alumno(['nombre' => 'Ana', 'apellidos' => 'Lopez', 'pin' => '000123']);
        verify($a->save())->true();
        verify(AlumnosServicioSocial::findOne($a->id_alumno)->pin)->same('000123');

        foreach (['1234', '12345', '1234567', '12a456'] as $invalido) {
            $b = $this->alumno(['nombre' => 'Beto', 'apellidos' => 'Ruiz', 'pin' => $invalido]);
            verify($b->validate())->false();
            verify($b->hasErrors('pin'))->true();
        }
    }

    public function testPinDuplicadoSeRechaza(): void
    {
        $this->alumno(['nombre' => 'Ana', 'apellidos' => 'Lopez', 'pin' => '111222'])->save();
        $b = $this->alumno(['nombre' => 'Beto', 'apellidos' => 'Ruiz', 'pin' => '111222']);

        verify($b->validate())->false();
        verify($b->getFirstError('pin'))->stringContainsString('ya está asignado');
    }

    public function testRegenerarPinGeneraUnoNuevoDeSeisDigitos(): void
    {
        $a = $this->alumno(['nombre' => 'Ana', 'apellidos' => 'Lopez', 'pin' => '012345']);
        $a->save();

        $a = AlumnosServicioSocial::findOne($a->id_alumno);
        $a->load(['AlumnosServicioSocial' => ['pin' => '', 'regenerarPin' => '1']]);
        verify($a->save())->true();
        $nuevo = AlumnosServicioSocial::findOne($a->id_alumno)->pin;

        verify($nuevo)->notEquals('012345');
        verify($nuevo)->same($a->pinGenerado);
        verify(strlen($nuevo))->equals(6);
    }

    public function testEditarConPinVacioConservaElPinExistente(): void
    {
        $a = $this->alumno(['nombre' => 'Ana', 'apellidos' => 'Lopez', 'pin' => '654321']);
        $a->save();

        $a = AlumnosServicioSocial::findOne($a->id_alumno);
        $a->load(['AlumnosServicioSocial' => ['nombre' => 'ana maria', 'pin' => '']]);
        verify($a->save())->true();
        $a->refresh();

        verify($a->pin)->same('654321');
        verify($a->nombre)->equals('ANA MARIA');
        verify($a->pinGenerado)->null();
    }

    public function testPinAnteriorDeCuatroADiezDigitosSigueValidoSinCambiarlo(): void
    {
        foreach (['1234', '9876543210'] as $pin) {
            $a = $this->insertarHeredado($pin);
            $a->load(['AlumnosServicioSocial' => ['nombre' => 'Renombrado', 'pin' => '']]);

            verify($a->save())->true();
            verify(AlumnosServicioSocial::findOne($a->id_alumno)->pin)->same($pin);
            verify(AlumnosServicioSocial::findByPin($pin)->id_alumno)->equals($a->id_alumno);
        }
    }

    public function testPinNuevoDeCuatroDigitosSobreAlumnoAnteriorSeRechaza(): void
    {
        $a = $this->insertarHeredado('1234');
        $a->load(['AlumnosServicioSocial' => ['pin' => '5678']]);

        verify($a->validate())->false();
        verify($a->hasErrors('pin'))->true();
    }

    public function testMatriculaDebeTenerEntreSeisYDiezDigitosYSerUnica(): void
    {
        foreach (['12345', '12345678901', 'AB123456'] as $invalida) {
            $a = $this->alumno(['nombre' => 'Ana', 'apellidos' => 'Lopez', 'matricula' => $invalida]);
            verify($a->validate())->false();
            verify($a->hasErrors('matricula'))->true();
        }

        verify($this->alumno(['nombre' => 'Ana', 'apellidos' => 'Lopez', 'matricula' => '202400001'])->save())->true();
        $duplicada = $this->alumno(['nombre' => 'Beto', 'apellidos' => 'Ruiz', 'matricula' => '202400001']);
        verify($duplicada->validate())->false();
        verify($duplicada->getFirstError('matricula'))->stringContainsString('ya está registrada');
    }

    public function testMatriculaEsOpcional(): void
    {
        $a = $this->alumno(['nombre' => 'Ana', 'apellidos' => 'Lopez']);

        verify($a->save())->true();
        verify($a->matricula)->null();
    }

    public function testIdentificacionPorPinSoloEncuentraAlumnosActivos(): void
    {
        $a = $this->alumno(['nombre' => 'Ana', 'apellidos' => 'Lopez', 'pin' => '246810']);
        $a->save();
        verify(AlumnosServicioSocial::findByPin('246810')->id_alumno)->equals($a->id_alumno);

        Yii::$app->db->createCommand()->update('alumnos_servicio_social', ['estado' => 0], ['id_alumno' => $a->id_alumno])->execute();
        verify(AlumnosServicioSocial::findByPin('246810'))->null();
    }
}
