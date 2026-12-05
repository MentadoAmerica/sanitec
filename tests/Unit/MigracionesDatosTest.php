<?php

declare(strict_types=1);

namespace app\tests\Unit;

use app\tests\Support\EsquemaPruebas;
use Codeception\Test\Unit;
use Yii;
use yii\db\Migration;

/**
 * Migraciones de datos nuevas (sanitarios de R2 y normalización a mayúsculas) ejecutadas sobre la base SQLite de
 * pruebas; nunca sobre la base de desarrollo.
 */
final class MigracionesDatosTest extends Unit
{
    private array $usuarios = [];

    protected function _before(): void
    {
        EsquemaPruebas::crear('edificios', 'sanitarios', 'tipos_reporte', 'materiales', 'personal');
        // la migración también normaliza la tabla usuarios compartida con otras pruebas: se restaura al terminar
        $this->usuarios = Yii::$app->db->createCommand('SELECT * FROM usuarios')->queryAll();
    }

    protected function _after(): void
    {
        EsquemaPruebas::eliminar('edificios', 'sanitarios', 'tipos_reporte', 'materiales', 'personal');
        Yii::$app->db->createCommand()->delete('usuarios')->execute();
        foreach ($this->usuarios as $fila) {
            Yii::$app->db->createCommand()->insert('usuarios', $fila)->execute();
        }
    }

    private function migracion(string $archivo, string $clase): Migration
    {
        require_once Yii::getAlias('@app/migrations/' . $archivo . '.php');

        return new $clase(['db' => Yii::$app->db, 'compact' => true]);
    }

    /** @return array{0: mixed, 1: string} resultado de up() y salida impresa */
    private function ejecutar(Migration $m): array
    {
        ob_start();
        $resultado = $m->up();
        $salida = (string) ob_get_clean();

        return [$resultado, $salida];
    }

    private function sembrarR(bool $conR2 = true): void
    {
        $db = Yii::$app->db;
        $db->createCommand()->insert('edificios', ['nombre' => 'R1', 'estado' => 1])->execute();
        if ($conR2) {
            $db->createCommand()->insert('edificios', ['nombre' => 'R2', 'estado' => 1])->execute();
        }
        foreach ([['R1-01', 'Hombres'], ['R1-02', 'Mujeres']] as $i => [$nombre, $tipo]) {
            $db->createCommand()->insert('sanitarios', [
                'id_edificio' => 1, 'nombre' => $nombre, 'tipo' => $tipo, 'ubicacion' => 'Planta baja', 'codigo_qr' => 'SAN-EXISTENTE' . $i, 'estado' => 1,
            ])->execute();
        }
    }

    public function testAgregaSoloLosDosSanitariosDeR2ConQrUnico(): void
    {
        $this->sembrarR();
        $antes = Yii::$app->db->createCommand('SELECT * FROM sanitarios WHERE id_edificio = 1 ORDER BY id_sanitario')->queryAll();

        [$resultado] = $this->ejecutar($this->migracion('m261205_000001_agregar_sanitarios_r2', 'm261205_000001_agregar_sanitarios_r2'));

        verify($resultado)->notSame(false);
        $r2 = Yii::$app->db->createCommand('SELECT * FROM sanitarios WHERE id_edificio = 2 ORDER BY nombre')->queryAll();
        verify(array_column($r2, 'nombre'))->same(['R2-01', 'R2-02']);
        verify(array_column($r2, 'tipo'))->same(['Hombres', 'Mujeres']);
        verify(array_unique(array_column($r2, 'ubicacion')))->same(['PLANTA ALTA']);
        verify(array_unique(array_column($r2, 'estado')))->equals([1]);
        verify(count(array_unique(array_column($r2, 'codigo_qr'))))->equals(2);
        foreach ($r2 as $fila) {
            verify($fila['codigo_qr'])->stringMatchesFormat('SAN-%s');
            verify(strlen($fila['codigo_qr']))->equals(16);
        }
        verify((int) Yii::$app->db->createCommand('SELECT COUNT(*) FROM sanitarios')->queryScalar())->equals(4);
        verify((int) Yii::$app->db->createCommand('SELECT COUNT(*) FROM edificios')->queryScalar())->equals(2);
        // los sanitarios de R1 (ids, tipos y QR) quedan intactos
        verify(Yii::$app->db->createCommand('SELECT * FROM sanitarios WHERE id_edificio = 1 ORDER BY id_sanitario')->queryAll())->same($antes);
    }

    public function testEsIdempotenteYNoDuplica(): void
    {
        $this->sembrarR();
        $m = $this->migracion('m261205_000001_agregar_sanitarios_r2', 'm261205_000001_agregar_sanitarios_r2');
        $this->ejecutar($m);
        $tokens = Yii::$app->db->createCommand("SELECT codigo_qr FROM sanitarios WHERE nombre LIKE 'R2-%' ORDER BY nombre")->queryColumn();

        [$resultado, $salida] = $this->ejecutar($m);

        verify($resultado)->notSame(false);
        verify($salida)->stringContainsString('ya existe');
        verify((int) Yii::$app->db->createCommand('SELECT COUNT(*) FROM sanitarios')->queryScalar())->equals(4);
        verify(Yii::$app->db->createCommand("SELECT codigo_qr FROM sanitarios WHERE nombre LIKE 'R2-%' ORDER BY nombre")->queryColumn())->same($tokens);
    }

    public function testSinEdificioR2SeDetieneSinCrearEdificios(): void
    {
        $this->sembrarR(false);

        [$resultado] = $this->ejecutar($this->migracion('m261205_000001_agregar_sanitarios_r2', 'm261205_000001_agregar_sanitarios_r2'));

        verify($resultado)->same(false);
        verify((int) Yii::$app->db->createCommand('SELECT COUNT(*) FROM edificios')->queryScalar())->equals(1);
        verify((int) Yii::$app->db->createCommand('SELECT COUNT(*) FROM sanitarios')->queryScalar())->equals(2);
    }

    public function testSiR2YaTieneOtrosSanitariosInformaYNoInserta(): void
    {
        $this->sembrarR();
        Yii::$app->db->createCommand()->insert('sanitarios', [
            'id_edificio' => 2, 'nombre' => 'R2-AUX', 'tipo' => 'Mixto', 'ubicacion' => 'X', 'codigo_qr' => 'SAN-AUX', 'estado' => 1,
        ])->execute();

        [, $salida] = $this->ejecutar($this->migracion('m261205_000001_agregar_sanitarios_r2', 'm261205_000001_agregar_sanitarios_r2'));

        verify($salida)->stringContainsString('INCONSISTENCIA');
        verify((int) Yii::$app->db->createCommand('SELECT COUNT(*) FROM sanitarios WHERE id_edificio = 2')->queryScalar())->equals(1);
    }

    public function testNormalizaMayusculasConservandoAcentosYEnie(): void
    {
        $db = Yii::$app->db;
        $db->createCommand()->insert('edificios', ['nombre' => ' Gimnasio ', 'descripcion' => 'Auditorio', 'estado' => 1])->execute();
        $db->createCommand()->insert('sanitarios', [
            'id_edificio' => 1, 'nombre' => 'gim-01', 'tipo' => 'Hombres', 'ubicacion' => 'Planta baja ñandú', 'codigo_qr' => 'SAN-abc123', 'estado' => 1,
        ])->execute();
        $db->createCommand()->insert('materiales', ['nombre' => 'Jabón líquido', 'descripcion' => 'Descripción libre', 'imagen' => 'uploads/Foto.png', 'estado' => 1])->execute();
        $db->createCommand()->insert('tipos_reporte', ['nombre' => 'Obstrucción del WC', 'categoria' => 'mantenimiento', 'area_responsable' => 'recursos_materiales', 'estado' => 1])->execute();
        $db->createCommand()->insert('personal', ['tipo_personal' => 'intendente', 'identificador' => 'int-001', 'estado' => 1])->execute();

        [$resultado] = $this->ejecutar($this->migracion('m261205_000002_normalizar_mayusculas', 'm261205_000002_normalizar_mayusculas'));

        verify($resultado)->notSame(false);
        verify($db->createCommand('SELECT nombre FROM edificios')->queryScalar())->same('GIMNASIO');
        $s = $db->createCommand('SELECT * FROM sanitarios')->queryOne();
        verify($s['nombre'])->same('GIM-01');
        verify($s['ubicacion'])->same('PLANTA BAJA ÑANDÚ');
        // se conservan: tipo interno y token QR
        verify($s['tipo'])->same('Hombres');
        verify($s['codigo_qr'])->same('SAN-abc123');
        $mat = $db->createCommand('SELECT * FROM materiales')->queryOne();
        verify($mat['nombre'])->same('JABÓN LÍQUIDO');
        verify($mat['descripcion'])->same('Descripción libre');
        verify($mat['imagen'])->same('uploads/Foto.png');
        $t = $db->createCommand('SELECT * FROM tipos_reporte')->queryOne();
        verify($t['nombre'])->same('OBSTRUCCIÓN DEL WC');
        verify($t['categoria'])->same('mantenimiento');
        verify($t['area_responsable'])->same('recursos_materiales');
        $p = $db->createCommand('SELECT * FROM personal')->queryOne();
        verify($p['identificador'])->same('INT-001');
        verify($p['tipo_personal'])->same('intendente');
    }

    public function testNoFusionaNiModificaTablasConColisiones(): void
    {
        $db = Yii::$app->db;
        $db->createCommand()->insert('tipos_reporte', ['nombre' => 'Fuga de agua', 'estado' => 1])->execute();
        $db->createCommand()->insert('tipos_reporte', ['nombre' => 'FUGA DE AGUA ', 'estado' => 1])->execute();
        $db->createCommand()->insert('materiales', ['nombre' => 'cloro', 'estado' => 1])->execute();

        [$resultado, $salida] = $this->ejecutar($this->migracion('m261205_000002_normalizar_mayusculas', 'm261205_000002_normalizar_mayusculas'));

        verify($resultado)->notSame(false);
        verify($salida)->stringContainsString('COLISIÓN en tipos_reporte');
        verify($db->createCommand('SELECT nombre FROM tipos_reporte ORDER BY id_tipo_reporte')->queryColumn())->same(['Fuga de agua', 'FUGA DE AGUA ']);
        verify((int) $db->createCommand('SELECT COUNT(*) FROM tipos_reporte')->queryScalar())->equals(2);
        // las demás tablas sí se normalizan
        verify($db->createCommand('SELECT nombre FROM materiales')->queryScalar())->same('CLORO');
    }

    public function testNormalizacionEsRepetibleSinCambios(): void
    {
        Yii::$app->db->createCommand()->insert('edificios', ['nombre' => 'Biblioteca', 'estado' => 1])->execute();
        $m = $this->migracion('m261205_000002_normalizar_mayusculas', 'm261205_000002_normalizar_mayusculas');
        $this->ejecutar($m);

        [, $salida] = $this->ejecutar($m);

        verify($salida)->stringContainsString('edificios: 0 valores actualizados');
    }
}
