<?php

declare(strict_types=1);

namespace app\models;

use Yii;

/**
 * Operaciones comunes sobre reportes: creación validada, historial y consulta de reportes activos.
 */
final class ServicioReportes
{
    /**
     * Crea un reporte validado. Lanza excepción si no puede guardarse.
     */
    public static function crear(array $datos): Reportes
    {
        $reporte = new Reportes();
        $reporte->id_sanitario = (int) $datos['id_sanitario'];
        $reporte->id_tipo_reporte = (int) $datos['id_tipo_reporte'];
        $reporte->id_verificacion = isset($datos['id_verificacion']) ? (int) $datos['id_verificacion'] : null;
        $reporte->id_usuario_reporta = (int) $datos['id_usuario_reporta'];
        $reporte->fecha_hora_reporte = date('Y-m-d H:i:s');
        $reporte->descripcion = mb_substr((string) ($datos['descripcion'] ?? ''), 0, 5000) ?: null;
        $reporte->prioridad = $datos['prioridad'] ?? 'normal';
        $reporte->estado = 'Pendiente';
        $reporte->area_responsable = $datos['area_responsable'] ?? 'intendencia';
        $reporte->evidencia_foto = $datos['evidencia_foto'] ?? null;
        if ($reporte->hasAttribute('origen')) {
            $reporte->origen = $datos['origen'] ?? 'manual';
        }
        if (!$reporte->save()) {
            throw new \RuntimeException('No se pudo generar el reporte: ' . implode(' ', $reporte->getFirstErrors()));
        }
        self::registrarHistorial((int) $reporte->id_reporte, null, 'Pendiente', (string) ($datos['nota_historial'] ?? 'reporte creado'));

        return $reporte;
    }

    public static function registrarHistorial(int $idReporte, ?string $anterior, ?string $nuevo, ?string $observacion): void
    {
        $h = new HistorialReportes();
        $h->id_reporte = $idReporte;
        $h->id_usuario = Yii::$app->user->isGuest ? null : (int) Yii::$app->user->id;
        $h->estado_anterior = $anterior;
        $h->estado_nuevo = $nuevo;
        $h->fecha_hora = date('Y-m-d H:i:s');
        $h->observaciones = $observacion !== null && trim($observacion) !== '' ? mb_substr(trim($observacion), 0, 5000) : null;
        if (!$h->save()) {
            throw new \RuntimeException('No se pudo registrar el historial: ' . implode(' ', $h->getFirstErrors()));
        }
    }

    /**
     * Reportes activos (Pendiente, En atención o Atendido) de un sanitario, agrupados por tipo de reporte.
     * Incluye ubicaciones y tipos de daño de sus artículos para que el alumno pueda compararlos.
     *
     * @return array<int, array<int, array<string, mixed>>> id_tipo_reporte => lista de reportes
     */
    public static function activosPorTipo(int $idSanitario): array
    {
        $reportes = Reportes::find()
            ->alias('r')
            ->with(['tipoReporte'])
            ->where(['r.id_sanitario' => $idSanitario, 'r.estado' => Reportes::ESTADOS_ACTIVOS])
            ->orderBy(['r.fecha_hora_reporte' => SORT_DESC])
            ->all();

        $resultado = [];
        foreach ($reportes as $r) {
            $articulos = ReportesDanos::find()->with('tipoDano')->where(['id_reporte' => $r->id_reporte])->all();
            $ubicaciones = [];
            $tiposDano = [];
            foreach ($articulos as $a) {
                if ($a->ubicacion_especifica) {
                    $ubicaciones[] = $a->ubicacion_especifica;
                }
                if ($a->tipoDano) {
                    $tiposDano[$a->tipoDano->nombre] = true;
                }
            }
            $resultado[(int) $r->id_tipo_reporte][] = [
                'id_reporte' => (int) $r->id_reporte,
                'tipo' => $tiposDano !== [] ? implode(', ', array_keys($tiposDano)) : ($r->tipoReporte ? $r->tipoReporte->nombre : ''),
                'ubicaciones' => $ubicaciones,
                'descripcion' => (string) $r->descripcion,
                'fecha' => Yii::$app->formatter->asDatetime($r->fecha_hora_reporte, 'php:d/m/Y H:i'),
                'estado' => $r->estado,
                'articulos' => count($articulos),
            ];
        }

        return $resultado;
    }

    /** Ids de reportes activos de un sanitario para un tipo de reporte. @return int[] */
    public static function idsActivos(int $idSanitario, int $idTipoReporte): array
    {
        return array_map('intval', Reportes::find()
            ->select('id_reporte')
            ->where([
                'id_sanitario' => $idSanitario,
                'id_tipo_reporte' => $idTipoReporte,
                'estado' => Reportes::ESTADOS_ACTIVOS,
            ])
            ->column());
    }
}
