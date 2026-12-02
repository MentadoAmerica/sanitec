<?php

declare(strict_types=1);

namespace app\models;

/**
 * Estados de la revisión especial de una verificación (columna verificaciones.estado_especial).
 * null = verificación registrada antes de existir el cuestionario especial.
 */
final class EstadoEspecial
{
    public const SIN_DANOS = 'sin_danos';
    public const PENDIENTE = 'pendiente';
    public const COMPLETADO = 'completado';

    public const ETIQUETAS = [
        self::SIN_DANOS => 'Sin daños especiales',
        self::PENDIENTE => 'Revisión especial pendiente',
        self::COMPLETADO => 'Revisión especial completada',
    ];

    public static function etiqueta(?string $estado): ?string
    {
        return $estado !== null ? (self::ETIQUETAS[$estado] ?? $estado) : null;
    }
}
