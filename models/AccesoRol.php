<?php

declare(strict_types=1);

namespace app\models;

use Yii;
use yii\filters\AccessControl;

/**
 * Utilidades comunes de autorización por rol (id_rol).
 */
final class AccesoRol
{
    public const ADMIN = 1;
    public const SERVICIO_SOCIAL = 2;
    public const OPERATIVO = 3;
    public const ALMACEN = 4;

    /**
     * Configuración de AccessControl que solo permite usuarios autenticados con alguno de los roles indicados.
     *
     * @param int[] $roles
     * @param string[]|null $acciones null = todas las acciones
     */
    public static function filtro(array $roles, ?array $acciones = null): array
    {
        $regla = [
            'allow' => true,
            'roles' => ['@'],
            'matchCallback' => static fn () => self::tieneRol($roles),
        ];
        if ($acciones !== null) {
            $regla['actions'] = $acciones;
        }

        return [
            'class' => AccessControl::class,
            'rules' => [$regla],
        ];
    }

    /**
     * @param int[] $roles
     */
    public static function tieneRol(array $roles): bool
    {
        return in_array(self::rolActual(), $roles, true);
    }

    public static function rolActual(): int
    {
        $identity = Yii::$app->user->identity;

        return $identity instanceof User ? (int) $identity->id_rol : 0;
    }

    public static function esAdmin(): bool
    {
        return self::rolActual() === self::ADMIN;
    }

    /**
     * Alumno de servicio social activo vinculado al usuario autenticado.
     */
    public static function alumnoActual(): ?AlumnosServicioSocial
    {
        if (Yii::$app->user->isGuest) {
            return null;
        }

        return AlumnosServicioSocial::findOne([
            'id_usuario' => (int) Yii::$app->user->id,
            'estado' => 1,
        ]);
    }

    /** Área visible para el rol actual en reportes (null = todas). */
    public static function areaReportesVisible(): ?string
    {
        return self::rolActual() === self::OPERATIVO ? 'intendencia' : null;
    }

    public static function puedeVerReporte(Reportes $reporte): bool
    {
        $rol = self::rolActual();
        if ($rol === self::ADMIN) {
            return true;
        }
        if ($rol === self::SERVICIO_SOCIAL) {
            return (int) $reporte->id_usuario_reporta === (int) Yii::$app->user->id;
        }
        if ($rol === self::OPERATIVO) {
            return ($reporte->area_responsable ?? 'intendencia') === 'intendencia';
        }

        return false;
    }

    public static function puedeVerVerificacion(Verificaciones $verificacion): bool
    {
        $rol = self::rolActual();
        if ($rol === self::ADMIN) {
            return true;
        }
        if ($rol === self::SERVICIO_SOCIAL) {
            $alumno = self::alumnoActual();

            return $alumno !== null && (int) $alumno->id_alumno === (int) $verificacion->id_alumno;
        }

        return false;
    }

    /**
     * Indica si el alumno tiene asignado (y vigente en la fecha de la ronda) el turno de la ronda.
     */
    public static function alumnoAsignadoARonda(int $idAlumno, RondasProgramadas $ronda): bool
    {
        return (new \yii\db\Query())
            ->from('{{%alumno_horarios_ss}}')
            ->where([
                'id_alumno' => $idAlumno,
                'id_horario_ss' => (int) $ronda->id_horario_ss,
                'estado' => 1,
            ])
            ->andWhere(['<=', 'fecha_inicio', $ronda->fecha_programada])
            ->andWhere(['or', ['fecha_fin' => null], ['>=', 'fecha_fin', $ronda->fecha_programada]])
            ->exists();
    }
}
