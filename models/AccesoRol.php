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
     * La cuenta compartida de Servicio Social no identifica a un alumno: el alumno responsable se determina por su PIN
     * al guardar la verificación. Para no dar acceso general al historial, la sesión recuerda únicamente los registros
     * que ella misma generó o retomó con PIN (ids, nunca el PIN).
     */
    private const SESION_PREFIJO = 'ss_';
    private const SESION_MAXIMO = 50;

    public static function recordar(string $tipo, int $id): void
    {
        $session = Yii::$app->session;
        $ids = array_values(array_filter((array) $session->get(self::SESION_PREFIJO . $tipo, []), static fn ($v) => (int) $v !== $id));
        $ids[] = $id;
        $session->set(self::SESION_PREFIJO . $tipo, array_slice($ids, -self::SESION_MAXIMO));
    }

    public static function recordado(string $tipo, int $id): bool
    {
        return in_array($id, array_map('intval', (array) Yii::$app->session->get(self::SESION_PREFIJO . $tipo, [])), true);
    }

    /** @return int[] */
    public static function idsRecordados(string $tipo): array
    {
        return array_map('intval', (array) Yii::$app->session->get(self::SESION_PREFIJO . $tipo, []));
    }

    /**
     * Condición de consulta con los reportes que la sesión puede ver (los de sus verificaciones o los que creó).
     *
     * @return array|string condición para where()/andWhere()
     */
    public static function condicionReportesSesion(string $alias = ''): array|string
    {
        $p = $alias === '' ? '' : $alias . '.';
        $reportes = self::idsRecordados('reportes');
        $verificaciones = self::idsRecordados('verificaciones');
        if ($reportes === [] && $verificaciones === []) {
            return '0=1';
        }

        return ['or', [$p . 'id_reporte' => $reportes ?: [0]], [$p . 'id_verificacion' => $verificaciones ?: [0]]];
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
            return self::recordado('reportes', (int) $reporte->id_reporte)
                || ($reporte->id_verificacion !== null && self::recordado('verificaciones', (int) $reporte->id_verificacion));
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

        return $rol === self::SERVICIO_SOCIAL && self::recordado('verificaciones', (int) $verificacion->id_verificacion);
    }
}
