<?php

namespace app\commands;

use app\models\AlumnosServicioSocial;
use app\models\PinAlumno;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Transición del PIN a HMAC-SHA256 (no elimina el PIN anterior).
 *
 *   php yii pin/estado   muestra si la clave y la columna están listas y cuántos PIN faltan por convertir
 *   php yii pin/hash     calcula el hash de los PIN existentes (requiere SANITEC_PIN_KEY)
 */
class PinController extends Controller
{
    public function actionEstado(): int
    {
        $this->stdout('Clave SANITEC_PIN_KEY: ' . (PinAlumno::clave() !== null ? "configurada\n" : "NO configurada (mínimo 32 caracteres)\n"));
        $this->stdout('Columna pin_hash: ' . (\app\models\Esquema::tieneColumna('alumnos_servicio_social', 'pin_hash') ? "existe\n" : "no existe (falta la migración m261203_000002_pin_hmac)\n"));
        if (!PinAlumno::disponible()) {
            return ExitCode::UNSPECIFIED_ERROR;
        }
        $faltan = (int) AlumnosServicioSocial::find()
            ->where(['and', ['not', ['pin' => null]], ['<>', 'pin', '']])->andWhere(['pin_hash' => null])->count();
        $this->stdout("PIN sin hash: {$faltan}\n");
        $this->stdout($faltan === 0 ? "Búsqueda por hash ACTIVA.\n" : "Búsqueda por hash inactiva hasta convertir todos los PIN.\n");

        return ExitCode::OK;
    }

    public function actionHash(): int
    {
        if (!PinAlumno::disponible()) {
            $this->stderr("Falta la clave SANITEC_PIN_KEY o la columna pin_hash. No se hizo nada.\n");

            return ExitCode::UNSPECIFIED_ERROR;
        }
        $convertidos = 0;
        $errores = 0;
        foreach (AlumnosServicioSocial::find()->where(['and', ['not', ['pin' => null]], ['<>', 'pin', '']])->andWhere(['pin_hash' => null])->each() as $alumno) {
            try {
                AlumnosServicioSocial::updateAll(['pin_hash' => PinAlumno::hash((string) $alumno->pin)], ['id_alumno' => $alumno->id_alumno]);
                $convertidos++;
            } catch (\Throwable $e) {
                $errores++;
                $this->stderr("Alumno #{$alumno->id_alumno}: no se pudo guardar el hash (¿PIN duplicado?).\n");
            }
        }
        $this->stdout("Convertidos: {$convertidos}. Con error: {$errores}.\n");

        return $errores === 0 ? ExitCode::OK : ExitCode::UNSPECIFIED_ERROR;
    }
}
