<?php

declare(strict_types=1);

namespace app\models;

use Yii;

/**
 * Carga la encuesta vigente y guarda las respuestas de la encuesta pública (versión 2).
 * No genera reportes operativos: las respuestas quedan como información de satisfacción.
 */
final class EncuestaPublica
{
    /** @return PreguntasSatisfaccion[] preguntas activas de la versión vigente, en orden */
    public static function preguntasVigentes(): array
    {
        return PreguntasSatisfaccion::find()
            ->with(['opciones', 'categorias'])
            ->where([
                'estado' => 1,
                'version_encuesta' => PreguntasSatisfaccion::VERSION_ACTUAL,
                'tipo_respuesta' => EncuestaNucleo::TIPOS,
            ])
            ->orderBy(['orden' => SORT_ASC, 'id_pregunta' => SORT_ASC])
            ->all();
    }

    /** @param PreguntasSatisfaccion[] $preguntas */
    public static function esquema(array $preguntas): array
    {
        return array_map(static fn (PreguntasSatisfaccion $p) => $p->aEsquema(), $preguntas);
    }

    /**
     * Guarda una encuesta ya validada con EncuestaNucleo.
     *
     * @param array<int, array{aplica: bool, opciones: int[], textos: array<int, string>}> $respuestas
     */
    public static function guardar(Sanitarios $sanitario, array $esquema, array $respuestas): EvaluacionesSatisfaccion
    {
        $ahora = new \DateTimeImmutable('now', new \DateTimeZone('America/Matamoros'));
        $escalas = [];

        $transaccion = Yii::$app->db->beginTransaction();
        try {
            $evaluacion = new EvaluacionesSatisfaccion();
            $evaluacion->id_sanitario = (int) $sanitario->id_sanitario;
            $evaluacion->fecha_hora = $ahora->format('Y-m-d H:i:s');
            $evaluacion->turno = EvaluacionesSatisfaccion::resolveTurno($ahora->format('Y-m-d H:i:s'));
            $evaluacion->version_encuesta = PreguntasSatisfaccion::VERSION_ACTUAL;

            foreach ($esquema as $pregunta) {
                $r = $respuestas[$pregunta['id']] ?? ['aplica' => false, 'opciones' => [], 'textos' => []];
                if ($pregunta['tipo'] === EncuestaNucleo::TIPO_ESCALA) {
                    foreach ($r['opciones'] as $idOpcion) {
                        if ($pregunta['opciones'][$idOpcion]['valor'] !== null) {
                            $escalas[] = (int) $pregunta['opciones'][$idOpcion]['valor'];
                        }
                    }
                }
            }
            $evaluacion->calificacion_general = $escalas === [] ? null : (int) round(array_sum($escalas) / count($escalas));

            if (!$evaluacion->save()) {
                throw new \RuntimeException('No se pudo guardar la evaluación: ' . json_encode($evaluacion->errors));
            }

            foreach ($esquema as $pregunta) {
                $r = $respuestas[$pregunta['id']] ?? ['aplica' => false, 'opciones' => [], 'textos' => []];
                foreach (self::filas($pregunta, $r) as $fila) {
                    $modelo = new RespuestasSatisfaccion();
                    $modelo->id_evaluacion = (int) $evaluacion->id_evaluacion;
                    $modelo->id_pregunta = (int) $pregunta['id'];
                    $modelo->attributes = $fila;
                    if (!$modelo->save()) {
                        throw new \RuntimeException('No se pudo guardar una respuesta: ' . json_encode($modelo->errors));
                    }
                }
            }

            $transaccion->commit();

            return $evaluacion;
        } catch (\Throwable $e) {
            $transaccion->rollBack();
            throw $e;
        }
    }

    /**
     * Filas de respuesta de una pregunta. Una pregunta no aplicable queda como aplica = 0 (sin valor ni calificación);
     * una aplicable sin respuesta queda con id_opcion nulo.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function filas(array $pregunta, array $respuesta): array
    {
        if (!$respuesta['aplica']) {
            return [['aplica' => 0, 'id_opcion' => null, 'respuesta' => null, 'valor_numerico' => null, 'texto_libre' => null]];
        }
        if ($respuesta['opciones'] === []) {
            return [['aplica' => 1, 'id_opcion' => null, 'respuesta' => null, 'valor_numerico' => null, 'texto_libre' => null]];
        }

        $filas = [];
        foreach ($respuesta['opciones'] as $idOpcion) {
            $o = $pregunta['opciones'][$idOpcion];
            $filas[] = [
                'aplica' => 1,
                'id_opcion' => $idOpcion,
                // copia del texto al responder: editar la opción después no cambia lo registrado
                'respuesta' => mb_substr($o['texto'], 0, 255),
                'valor_numerico' => $o['valor'],
                'texto_libre' => $respuesta['textos'][$idOpcion] ?? null,
            ];
        }

        return $filas;
    }
}
