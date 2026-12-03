<?php

declare(strict_types=1);

namespace app\models;

use Yii;

/**
 * Estado de una ronda calculado con la información existente (sin columnas nuevas).
 * La referencia de disponibilidad es el horario de Servicio Social; la fecha y la hora
 * se toman siempre de America/Matamoros (no de CURDATE() ni de la zona del servidor).
 */
final class EstadoRonda
{
    public const PROXIMA = 'proxima';
    public const DISPONIBLE = 'disponible';
    public const EN_CURSO = 'en_curso';
    public const COMPLETADA = 'completada';
    public const VENCIDA = 'vencida';
    public const INACTIVO = 'inactivo';
    /** La fecha de la ronda no corresponde al día de su horario (dato inconsistente). */
    public const INCONSISTENTE = 'inconsistente';

    public const ZONA = 'America/Matamoros';
    public const TOLERANCIA_POR_DEFECTO = 15;
    public const DIAS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];

    private const ETIQUETAS = [
        self::PROXIMA => ['Próxima', 'admin-badge-info'],
        self::DISPONIBLE => ['Disponible', 'admin-badge-active'],
        self::EN_CURSO => ['En curso', 'admin-badge-warning'],
        self::COMPLETADA => ['Completada', 'admin-badge-muted'],
        self::VENCIDA => ['Vencida', 'admin-badge-danger'],
        self::INACTIVO => ['Horario inactivo', 'admin-badge-inactive'],
        self::INCONSISTENTE => ['No disponible', 'admin-badge-inactive'],
    ];

    public static function ahora(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone(self::ZONA));
    }

    public static function hoy(): string
    {
        return self::ahora()->format('Y-m-d');
    }

    /** Minutos adicionales tras el fin del horario para terminar una verificación ya iniciada. */
    public static function tolerancia(): int
    {
        $valor = Yii::$app->params['toleranciaRondaMinutos'] ?? self::TOLERANCIA_POR_DEFECTO;

        return max(0, (int) $valor);
    }

    public static function diaDeFecha(string $fecha): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, new \DateTimeZone(self::ZONA));

        return $d === false ? '' : self::DIAS[(int) $d->format('w')];
    }

    /**
     * @param array{fecha_programada: string, hora_inicio: ?string, hora_fin: ?string, dia_semana: ?string,
     *              horario_estado: mixed, id_verificacion: mixed, estado_especial: ?string, estado_ronda: ?string} $f
     * @return array{codigo: string, etiqueta: string, clase: string, motivo: string, iniciar: bool, continuar: bool}
     */
    public static function calcular(array $f, ?\DateTimeImmutable $ahora = null): array
    {
        $ahora ??= self::ahora();
        $hoy = $ahora->format('Y-m-d');
        $hora = $ahora->format('H:i:s');
        $inicio = (string) ($f['hora_inicio'] ?? '');
        $fin = (string) ($f['hora_fin'] ?? '');
        $fecha = (string) $f['fecha_programada'];

        if (!empty($f['id_verificacion'])) {
            if (($f['estado_especial'] ?? null) === EstadoEspecial::PENDIENTE) {
                return self::resultado(self::EN_CURSO, 'Revisión especial pendiente', false, true);
            }

            return self::resultado(self::COMPLETADA, 'Verificación registrada');
        }
        if (in_array(strtolower((string) ($f['estado_ronda'] ?? '')), ['completada', 'completado'], true)) {
            return self::resultado(self::COMPLETADA, 'Ronda marcada como completada');
        }
        if ($fecha < $hoy) {
            return self::resultado(self::VENCIDA, 'No se realizó en su fecha');
        }
        if ($fecha > $hoy) {
            return self::resultado(self::PROXIMA, 'Programada para ' . $fecha);
        }
        if ((int) ($f['horario_estado'] ?? 0) !== 1) {
            return self::resultado(self::INACTIVO, 'El horario está inactivo; no se pueden iniciar verificaciones');
        }
        $dia = (string) ($f['dia_semana'] ?? '');
        if ($dia !== '' && $dia !== self::diaDeFecha($fecha)) {
            return self::resultado(self::INCONSISTENTE, 'La fecha no corresponde al día del horario (' . $dia . ')');
        }
        if ($inicio === '' || $fin === '') {
            return self::resultado(self::INACTIVO, 'La ronda no tiene un horario válido');
        }
        if ($hora < $inicio) {
            return self::resultado(self::PROXIMA, 'Inicia a las ' . substr($inicio, 0, 5));
        }
        if ($hora > $fin) {
            return self::resultado(self::VENCIDA, 'El horario terminó a las ' . substr($fin, 0, 5) . ' sin completarse');
        }

        return self::resultado(self::DISPONIBLE, 'Disponible hasta las ' . substr($fin, 0, 5), true);
    }

    /**
     * Una verificación iniciada válidamente (la sesión registró su apertura mientras estaba disponible) puede
     * guardarse hasta la tolerancia posterior al fin del horario.
     *
     * @param array $estado resultado de calcular()/paraRonda()
     * @param array{fecha?: string}|null $inicioSesion marca de apertura guardada por el servidor en la sesión
     */
    public static function puedeFinalizar(array $estado, ?array $inicioSesion, ?\DateTimeImmutable $ahora = null): bool
    {
        if ($estado['iniciar']) {
            return true;
        }
        $ahora ??= self::ahora();
        $f = $estado['fila'] ?? [];
        if ($inicioSesion === null || ($inicioSesion['fecha'] ?? null) !== $ahora->format('Y-m-d')
            || !in_array($estado['codigo'], [self::VENCIDA, self::INACTIVO], true)
            || ($f['fecha_programada'] ?? null) !== $ahora->format('Y-m-d') || empty($f['hora_fin'])) {
            return false;
        }
        $limite = \DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $f['fecha_programada'] . ' ' . $f['hora_fin'],
            new \DateTimeZone(self::ZONA)
        );

        return $limite !== false && $ahora <= $limite->modify('+' . self::tolerancia() . ' minutes');
    }

    /** Estado de una ronda guardada (carga su horario y su verificación). */
    public static function paraRonda(RondasProgramadas $ronda, ?\DateTimeImmutable $ahora = null): array
    {
        $h = $ronda->horarioSs;
        $v = Verificaciones::find()->where(['id_ronda' => (int) $ronda->id_ronda])->one();
        $fila = [
            'fecha_programada' => (string) $ronda->fecha_programada,
            'hora_inicio' => $h?->hora_inicio,
            'hora_fin' => $h?->hora_fin,
            'dia_semana' => $h?->dia_semana,
            'horario_estado' => $h?->estado,
            'id_verificacion' => $v?->id_verificacion,
            'estado_especial' => $v !== null && $v->hasAttribute('estado_especial') ? $v->estado_especial : null,
            'estado_ronda' => $ronda->estado,
        ];

        return self::calcular($fila, $ahora) + ['fila' => $fila];
    }

    private static function resultado(string $codigo, string $motivo, bool $iniciar = false, bool $continuar = false): array
    {
        [$etiqueta, $clase] = self::ETIQUETAS[$codigo];

        return compact('codigo', 'etiqueta', 'clase', 'motivo', 'iniciar', 'continuar');
    }
}
