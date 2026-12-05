<?php

namespace app\models;

/**
 * Normalización de textos de identificación y catálogos: recorta espacios y pasa a mayúsculas (UTF-8,
 * conserva acentos y Ñ). Se usa como filtro de las reglas de validación, por lo que se aplica en el servidor.
 */
final class NormalizaTexto
{
    /** Devuelve el texto recortado en mayúsculas; un valor vacío se devuelve como null. */
    public static function mayusculas($valor): ?string
    {
        if (!is_scalar($valor)) {
            return null;
        }
        $texto = trim((string) $valor);

        return $texto === '' ? null : mb_strtoupper($texto, 'UTF-8');
    }
}
