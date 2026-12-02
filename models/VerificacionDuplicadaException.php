<?php

declare(strict_types=1);

namespace app\models;

/**
 * La ronda ya tiene una verificación registrada (doble envío, recarga o envío concurrente).
 */
final class VerificacionDuplicadaException extends \RuntimeException
{
    public function __construct(public readonly int $idVerificacion)
    {
        parent::__construct('La ronda ya tiene una verificación registrada.');
    }
}
