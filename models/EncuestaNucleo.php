<?php

declare(strict_types=1);

namespace app\models;

/**
 * Reglas de visibilidad y validación de la encuesta pública de satisfacción.
 * Opera sobre arrays (sin base de datos) para poder probarse de forma aislada.
 *
 * Estructura de una pregunta del esquema:
 *   id, clave, tipo ('escala'|'unica'|'multiple'), obligatoria (bool),
 *   condicion: null | ['origen' => id_pregunta, 'operador' => 'alguna_de'|'ninguna_de'|'alguna_excepto', 'opciones' => [id_opcion]],
 *   opciones: [id_opcion => ['id', 'texto', 'valor', 'excluyente' (bool), 'requiere_texto' (bool)]]  (solo activas)
 */
final class EncuestaNucleo
{
    public const TIPO_ESCALA = 'escala';
    public const TIPO_UNICA = 'unica';
    public const TIPO_MULTIPLE = 'multiple';
    public const TIPOS = [self::TIPO_ESCALA, self::TIPO_UNICA, self::TIPO_MULTIPLE];

    public const OP_ALGUNA_DE = 'alguna_de';
    public const OP_NINGUNA_DE = 'ninguna_de';
    public const OP_ALGUNA_EXCEPTO = 'alguna_excepto';
    public const OPERADORES = [self::OP_ALGUNA_DE, self::OP_NINGUNA_DE, self::OP_ALGUNA_EXCEPTO];

    public const MAX_TEXTO_LIBRE = 150;

    /**
     * Evalúa si una condición se cumple con la selección (ids de opción) de la pregunta de origen.
     * Si el origen no se respondió, la condición no se cumple.
     *
     * @param array{operador: string, opciones: int[]} $condicion
     * @param int[] $seleccion
     */
    public static function cumpleCondicion(array $condicion, array $seleccion): bool
    {
        if ($seleccion === []) {
            return false;
        }
        $lista = array_map('intval', $condicion['opciones'] ?? []);
        $comunes = array_intersect($seleccion, $lista);

        return match ($condicion['operador'] ?? '') {
            self::OP_ALGUNA_DE => $comunes !== [],
            self::OP_NINGUNA_DE => $comunes === [],
            self::OP_ALGUNA_EXCEPTO => array_diff($seleccion, $lista) !== [],
            default => false,
        };
    }

    /**
     * @param array<int, array> $esquema preguntas activas ordenadas
     * @param array $post datos enviados: 'p' => [id_pregunta => id_opcion | [id_opcion]], 'otro' => [id_opcion => texto]
     * @return array{errores: array<int, string>, respuestas: array<int, array{aplica: bool, opciones: int[], textos: array<int, string>}>}
     */
    public static function validar(array $esquema, array $post): array
    {
        $enviado = isset($post['p']) && is_array($post['p']) ? $post['p'] : [];
        $otros = isset($post['otro']) && is_array($post['otro']) ? $post['otro'] : [];
        $errores = [];
        $respuestas = [];

        foreach ($esquema as $pregunta) {
            $id = (int) $pregunta['id'];
            $cond = $pregunta['condicion'] ?? null;
            if ($cond !== null) {
                $origen = (int) $cond['origen'];
                $origenAplica = isset($respuestas[$origen]) && $respuestas[$origen]['aplica'];
                $visible = $origenAplica && self::cumpleCondicion($cond, $respuestas[$origen]['opciones']);
                if (!$visible) {
                    // valores enviados para preguntas ocultas se descartan
                    $respuestas[$id] = ['aplica' => false, 'opciones' => [], 'textos' => []];
                    continue;
                }
            }

            $valores = $enviado[$id] ?? $enviado[(string) $id] ?? null;
            $seleccion = self::normalizarSeleccion($pregunta, $valores, $error);
            if ($error !== null) {
                $errores[$id] = $error;
                $respuestas[$id] = ['aplica' => true, 'opciones' => [], 'textos' => []];
                continue;
            }

            if ($seleccion === [] && !empty($pregunta['obligatoria'])) {
                $errores[$id] = 'Falta responder: ' . ($pregunta['texto'] ?? '');
            }

            $textos = [];
            if ($pregunta['tipo'] === self::TIPO_MULTIPLE) {
                $errorExcl = self::validarExcluyentes($pregunta, $seleccion);
                if ($errorExcl !== null) {
                    $errores[$id] = $errorExcl;
                }
            }
            foreach ($seleccion as $idOpcion) {
                if (empty($pregunta['opciones'][$idOpcion]['requiere_texto'])) {
                    continue;
                }
                $crudo = $otros[$idOpcion] ?? $otros[(string) $idOpcion] ?? '';
                $texto = is_string($crudo) ? trim(preg_replace('/\s+/u', ' ', $crudo) ?? '') : '';
                if ($texto === '') {
                    $errores[$id] = 'Describe brevemente el otro problema.';
                } elseif (mb_strlen($texto) > self::MAX_TEXTO_LIBRE) {
                    $errores[$id] = 'La descripción no puede exceder ' . self::MAX_TEXTO_LIBRE . ' caracteres.';
                } else {
                    $textos[$idOpcion] = $texto;
                }
            }

            $respuestas[$id] = ['aplica' => true, 'opciones' => $seleccion, 'textos' => $textos];
        }

        return ['errores' => $errores, 'respuestas' => $respuestas];
    }

    /**
     * Convierte el valor enviado en una lista de ids de opción válidos para la pregunta.
     *
     * @return int[]
     */
    private static function normalizarSeleccion(array $pregunta, mixed $valores, ?string &$error): array
    {
        $error = null;
        if ($valores === null || $valores === '' || $valores === []) {
            return [];
        }

        $multiple = $pregunta['tipo'] === self::TIPO_MULTIPLE;
        if ($multiple !== is_array($valores)) {
            $error = 'La respuesta enviada no es válida.';

            return [];
        }

        $lista = [];
        foreach ($multiple ? $valores : [$valores] as $v) {
            if (!is_scalar($v) || filter_var($v, FILTER_VALIDATE_INT) === false) {
                $error = 'La respuesta enviada no es válida.';

                return [];
            }
            $v = (int) $v;
            if (!isset($pregunta['opciones'][$v])) {
                $error = 'La respuesta enviada no es válida.';

                return [];
            }
            $lista[$v] = $v;
        }

        return array_values($lista);
    }

    /** @param int[] $seleccion */
    private static function validarExcluyentes(array $pregunta, array $seleccion): ?string
    {
        if (count($seleccion) < 2) {
            return null;
        }
        foreach ($seleccion as $idOpcion) {
            if (!empty($pregunta['opciones'][$idOpcion]['excluyente'])) {
                return '«' . $pregunta['opciones'][$idOpcion]['texto'] . '» no se puede combinar con otras opciones.';
            }
        }

        return null;
    }
}
