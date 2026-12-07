<?php

declare(strict_types=1);

namespace app\models;

use DateTimeImmutable;
use DateTimeZone;
use Yii;
use yii\web\BadRequestHttpException;

/**
 * Consultas agregadas para el panel de estadísticas del administrador.
 */
final class EstadisticasAdministrador
{
    public function __construct(
        private readonly array $filtros,
        private readonly ?DateTimeImmutable $ahora = null,
    ) {
    }

    /**
     * @return array{periodo: string, etiqueta: string, desde: ?string, hasta: ?string, fechaDesde: string, fechaHasta: string}
     */
    public static function resolverPeriodo(
        string $periodo,
        ?string $desde = null,
        ?string $hasta = null,
        ?DateTimeImmutable $ahora = null,
    ): array {
        $zona = new DateTimeZone(EstadoRonda::ZONA);
        $ahora = ($ahora ?? EstadoRonda::ahora())->setTimezone($zona);

        if ($periodo === 'todos') {
            return [
                'periodo' => $periodo,
                'etiqueta' => 'Todos los registros',
                'desde' => null,
                'hasta' => null,
                'fechaDesde' => '',
                'fechaHasta' => '',
            ];
        }

        if ($periodo === 'rango') {
            $inicio = self::fechaPersonalizada($desde, $zona);
            $fin = self::fechaPersonalizada($hasta, $zona);
            if ($inicio > $fin) {
                throw new BadRequestHttpException('La fecha inicial no puede ser posterior a la fecha final.');
            }

            return [
                'periodo' => $periodo,
                'etiqueta' => 'Rango personalizado',
                'desde' => $inicio->format('Y-m-d 00:00:00'),
                'hasta' => $fin->format('Y-m-d 23:59:59'),
                'fechaDesde' => $inicio->format('Y-m-d'),
                'fechaHasta' => $fin->format('Y-m-d'),
            ];
        }

        $inicio = match ($periodo) {
            'hoy' => $ahora->setTime(0, 0),
            'semana' => $ahora->modify('monday this week')->setTime(0, 0),
            'mes' => $ahora->modify('first day of this month')->setTime(0, 0),
            default => throw new BadRequestHttpException('El periodo seleccionado no es válido.'),
        };
        $etiquetas = ['hoy' => 'Hoy', 'semana' => 'Esta semana', 'mes' => 'Este mes'];

        return [
            'periodo' => $periodo,
            'etiqueta' => $etiquetas[$periodo],
            'desde' => $inicio->format('Y-m-d H:i:s'),
            'hasta' => $ahora->format('Y-m-d H:i:s'),
            'fechaDesde' => $inicio->format('Y-m-d'),
            'fechaHasta' => $ahora->format('Y-m-d'),
        ];
    }

    /**
     * @return array{
     *   sanitariosActivos: int,
     *   reportesPendientes: int,
     *   reportesCerrados: int,
     *   totalReportes: int,
     *   reportesPorEstado: array<string, int>,
     *   reportesPorArea: array<string, int>,
     *   encuestas: int,
     *   satisfaccionPromedio: ?float,
     *   respuestasSatisfaccion: int,
     *   distribucionSatisfaccion: array<int, array{valor: int, etiqueta: string, cantidad: int}>,
     *   rondas: array{programadas: int, completadas: int, vencidas: int, cumplimiento: ?float},
     *   sanitariosConMasReportes: array<int, array{sanitario: string, edificio: string, cantidad: int}>
     * }
     */
    public function obtener(): array
    {
        $sanitariosActivos = (int) Yii::$app->db->createCommand(
            'SELECT COUNT(*) FROM {{%sanitarios}} WHERE estado = 1',
        )->queryScalar();

        $reportes = $this->consultarReportes();
        $encuestas = $this->consultarEncuestas();
        $rondas = $this->consultarRondas();

        return [
            'sanitariosActivos' => $sanitariosActivos,
            'reportesPendientes' => max(0, $reportes['total'] - $reportes['cerrados']),
            'reportesCerrados' => $reportes['cerrados'],
            'totalReportes' => $reportes['total'],
            'reportesPorEstado' => $reportes['estados'],
            'reportesPorArea' => $reportes['areas'],
            'encuestas' => $encuestas['total'],
            'satisfaccionPromedio' => $encuestas['promedio'],
            'respuestasSatisfaccion' => $encuestas['validas'],
            'distribucionSatisfaccion' => $encuestas['distribucion'],
            'rondas' => $rondas,
            'sanitariosConMasReportes' => $this->consultarSanitariosConMasReportes(),
        ];
    }

    /** @return array{total: int, cerrados: int, estados: array<string, int>, areas: array<string, int>} */
    private function consultarReportes(): array
    {
        [$where, $params] = $this->rangoSql('r.fecha_hora_reporte', 'reporte');
        $params += [
            ':pendiente' => 'Pendiente',
            ':en_atencion' => 'En atención',
            ':atendido' => 'Atendido',
            ':cerrado' => 'Cerrado',
            ':intendencia' => 'intendencia',
            ':recursos_materiales' => 'recursos_materiales',
        ];
        $fila = Yii::$app->db->createCommand(
            'SELECT COUNT(*) AS total,
                    SUM(CASE WHEN r.estado = :pendiente THEN 1 ELSE 0 END) AS pendiente,
                    SUM(CASE WHEN r.estado = :en_atencion THEN 1 ELSE 0 END) AS en_atencion,
                    SUM(CASE WHEN r.estado = :atendido THEN 1 ELSE 0 END) AS atendido,
                    SUM(CASE WHEN r.estado = :cerrado THEN 1 ELSE 0 END) AS cerrado,
                    SUM(CASE WHEN LOWER(r.area_responsable) = :intendencia THEN 1 ELSE 0 END) AS intendencia,
                    SUM(CASE WHEN LOWER(r.area_responsable) = :recursos_materiales THEN 1 ELSE 0 END) AS recursos_materiales
             FROM {{%reportes}} r' . $where,
            $params,
        )->queryOne();

        return [
            'total' => (int) $fila['total'],
            'cerrados' => (int) $fila['cerrado'],
            'estados' => [
                'Pendiente' => (int) $fila['pendiente'],
                'En atención' => (int) $fila['en_atencion'],
                'Atendido' => (int) $fila['atendido'],
                'Cerrado' => (int) $fila['cerrado'],
            ],
            'areas' => [
                'Intendencia' => (int) $fila['intendencia'],
                'Recursos Materiales' => (int) $fila['recursos_materiales'],
            ],
        ];
    }

    /** @return array{total: int, validas: int, promedio: ?float, distribucion: array<int, array{valor: int, etiqueta: string, cantidad: int}>} */
    private function consultarEncuestas(): array
    {
        [$where, $params] = $this->rangoSql('ev.fecha_hora', 'encuesta');
        if (!Esquema::encuestaV2()) {
            $total = (int) Yii::$app->db->createCommand(
                'SELECT COUNT(*) FROM {{%evaluaciones_satisfaccion}} ev' . $where,
                $params,
            )->queryScalar();

            return ['total' => $total, 'validas' => 0, 'promedio' => null, 'distribucion' => []];
        }

        $total = (int) Yii::$app->db->createCommand(
            'SELECT COUNT(*) FROM {{%evaluaciones_satisfaccion}} ev' . $where,
            $params,
        )->queryScalar();
        $params[':clave_satisfaccion'] = EstadisticasSatisfaccion::CLAVE_SATISFACCION;
        $filas = Yii::$app->db->createCommand(
            'SELECT r.valor_numerico AS valor,
                    MAX(o.texto) AS etiqueta,
                    COUNT(DISTINCT CASE WHEN r.id_respuesta IS NOT NULL THEN ev.id_evaluacion END) AS cantidad
             FROM {{%evaluaciones_satisfaccion}} ev
             LEFT JOIN {{%preguntas_satisfaccion}} p
               ON p.clave = :clave_satisfaccion AND p.version_encuesta = ev.version_encuesta
             LEFT JOIN {{%respuestas_satisfaccion}} r
               ON r.id_evaluacion = ev.id_evaluacion
              AND r.id_pregunta = p.id_pregunta
              AND r.aplica = 1
              AND r.valor_numerico IS NOT NULL
             LEFT JOIN {{%opciones_satisfaccion}} o ON o.id_opcion = r.id_opcion' . $where . '
             GROUP BY r.valor_numerico
             ORDER BY r.valor_numerico',
            $params,
        )->queryAll();

        $validas = 0;
        $suma = 0;
        $distribucion = [];
        foreach ($filas as $fila) {
            if ($fila['valor'] === null || (int) $fila['cantidad'] === 0) {
                continue;
            }
            $valor = (int) $fila['valor'];
            $cantidad = (int) $fila['cantidad'];
            $validas += $cantidad;
            $suma += $valor * $cantidad;
            $distribucion[] = [
                'valor' => $valor,
                'etiqueta' => (string) ($fila['etiqueta'] ?? ('Valor ' . $valor)),
                'cantidad' => $cantidad,
            ];
        }

        return [
            'total' => $total,
            'validas' => $validas,
            'promedio' => $validas > 0 ? round($suma / $validas, 2) : null,
            'distribucion' => $distribucion,
        ];
    }

    /** @return array{programadas: int, completadas: int, vencidas: int, cumplimiento: ?float} */
    private function consultarRondas(): array
    {
        [$where, $params] = $this->rangoSql('rp.fecha_programada', 'ronda');
        $ahora = ($this->ahora ?? EstadoRonda::ahora())->setTimezone(new DateTimeZone(EstadoRonda::ZONA));
        $params[':fecha_hoy'] = $ahora->format('Y-m-d');
        $params[':hora_actual'] = $ahora->format('H:i:s');
        $fila = Yii::$app->db->createCommand(
            "SELECT COUNT(*) AS programadas,
                    SUM(CASE WHEN v.id_verificacion IS NOT NULL
                                  OR LOWER(rp.estado) IN ('completada', 'completado')
                             THEN 1 ELSE 0 END) AS completadas,
                    SUM(CASE WHEN v.id_verificacion IS NULL
                                  AND LOWER(rp.estado) NOT IN ('completada', 'completado')
                                  AND (rp.fecha_programada < :fecha_hoy
                                       OR (rp.fecha_programada = :fecha_hoy
                                           AND COALESCE(h.hora_fin, rp.hora_programada) < :hora_actual))
                             THEN 1 ELSE 0 END) AS vencidas
             FROM {{%rondas_programadas}} rp
             LEFT JOIN {{%verificaciones}} v ON v.id_ronda = rp.id_ronda
             LEFT JOIN {{%horarios_servicio_social}} h ON h.id_horario_ss = rp.id_horario_ss" . $where,
            $params,
        )->queryOne();

        $programadas = (int) $fila['programadas'];
        $completadas = (int) $fila['completadas'];
        $vencidas = (int) $fila['vencidas'];
        $resueltas = $completadas + $vencidas;

        return [
            'programadas' => $programadas,
            'completadas' => $completadas,
            'vencidas' => $vencidas,
            'cumplimiento' => $resueltas > 0 ? round($completadas * 100 / $resueltas, 1) : null,
        ];
    }

    /** @return array<int, array{sanitario: string, edificio: string, cantidad: int}> */
    private function consultarSanitariosConMasReportes(): array
    {
        [$where, $params] = $this->rangoSql('r.fecha_hora_reporte', 'top');
        $filas = Yii::$app->db->createCommand(
            'SELECT s.nombre AS sanitario, e.nombre AS edificio, COUNT(*) AS cantidad
             FROM {{%reportes}} r
             INNER JOIN {{%sanitarios}} s ON s.id_sanitario = r.id_sanitario
             INNER JOIN {{%edificios}} e ON e.id_edificio = s.id_edificio' . $where . '
             GROUP BY s.id_sanitario, s.nombre, e.nombre
             ORDER BY cantidad DESC, e.nombre ASC, s.nombre ASC
             LIMIT 5',
            $params,
        )->queryAll();

        return array_map(static fn (array $fila): array => [
            'sanitario' => (string) $fila['sanitario'],
            'edificio' => (string) $fila['edificio'],
            'cantidad' => (int) $fila['cantidad'],
        ], $filas);
    }

    /** @return array{0: string, 1: array<string, string>} */
    private function rangoSql(string $columna, string $prefijo): array
    {
        if ($this->filtros['desde'] === null || $this->filtros['hasta'] === null) {
            return ['', []];
        }

        return [
            ' WHERE ' . $columna . ' >= :' . $prefijo . '_desde AND ' . $columna . ' <= :' . $prefijo . '_hasta',
            [
                ':' . $prefijo . '_desde' => $this->filtros['desde'],
                ':' . $prefijo . '_hasta' => $this->filtros['hasta'],
            ],
        ];
    }

    private static function fechaPersonalizada(?string $fecha, DateTimeZone $zona): DateTimeImmutable
    {
        if ($fecha === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            throw new BadRequestHttpException('Selecciona fechas válidas para el rango personalizado.');
        }
        $resultado = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, $zona);
        $errores = DateTimeImmutable::getLastErrors();
        if ($resultado === false
            || ($errores !== false && ($errores['warning_count'] > 0 || $errores['error_count'] > 0))
            || $resultado->format('Y-m-d') !== $fecha) {
            throw new BadRequestHttpException('Selecciona fechas válidas para el rango personalizado.');
        }

        return $resultado;
    }
}
