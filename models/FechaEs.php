<?php

declare(strict_types=1);

namespace app\models;

use Yii;

/**
 * Formatos de fecha en español que no dependen de la extensión intl ni de la configuración regional del servidor.
 * Solo presentan la fecha: no modifican valores almacenados ni la zona horaria de la aplicación.
 */
final class FechaEs
{
    private const DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    private const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto',
        'septiembre', 'octubre', 'noviembre', 'diciembre'];

    /** Ejemplo: «Martes 1 de diciembre de 2026». */
    public static function larga(?string $fecha = null): string
    {
        $f = self::fecha($fecha);
        $texto = self::DIAS[(int) $f->format('w')] . ' ' . (int) $f->format('j') . ' de '
            . self::MESES[(int) $f->format('n')] . ' de ' . $f->format('Y');

        return mb_strtoupper(mb_substr($texto, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($texto, 1, null, 'UTF-8');
    }

    /** Ejemplo: «Martes 01/12/2026». */
    public static function diaYFecha(?string $fecha = null): string
    {
        $f = self::fecha($fecha);
        $dia = self::DIAS[(int) $f->format('w')];

        return mb_strtoupper(mb_substr($dia, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($dia, 1, null, 'UTF-8') . ' ' . $f->format('d/m/Y');
    }

    private static function fecha(?string $fecha): \DateTimeImmutable
    {
        $zona = new \DateTimeZone(Yii::$app->timeZone);
        try {
            return new \DateTimeImmutable($fecha === null || $fecha === '' ? 'now' : $fecha, $zona);
        } catch (\Exception) {
            return new \DateTimeImmutable('now', $zona);
        }
    }
}
