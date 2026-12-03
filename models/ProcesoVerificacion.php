<?php

declare(strict_types=1);

namespace app\models;

use Yii;
use yii\web\UploadedFile;

/**
 * Validación y guardado del cuestionario general de verificación.
 *
 * Modo configurable (migraciones m261130_* aplicadas):
 *   secciones, pregunta de control por clave funcional, respuestas que requieren el cuestionario especial
 *   y revisión especial en una pantalla independiente.
 * Modo heredado (sin migrar): conserva el bloque de daños integrado al formulario, ahora validado en el servidor.
 */
final class ProcesoVerificacion
{
    public const MAX_DANOS_HEREDADO = 10;

    /** @var array<int, PreguntasVerificacion> */
    private array $preguntas;
    private ?PreguntasVerificacion $control;
    private bool $configurable;

    /** @var array<int, string> respuestas válidas id_pregunta => clave */
    private array $respuestas = [];
    private ?UploadedFile $foto = null;
    private ?array $validacionFoto = null;
    private bool $especialRequerido = false;
    /** @var array<int, array{dano: array, tipo: TiposDano, tipoReporte: TiposReporte, foto: ?UploadedFile, validacion: ?array}> */
    private array $danosHeredados = [];

    /** Alumno identificado por su PIN (se asigna en validar()). */
    private ?AlumnosServicioSocial $alumno = null;

    public function __construct(
        private readonly RondasProgramadas $ronda,
        private readonly int $idUsuario,
    ) {
        $this->configurable = Esquema::flujoEspecial();
        $this->control = $this->configurable ? PreguntasVerificacion::findPreguntaControl() : null;
        if ($this->control !== null && (int) $this->control->estado !== 1) {
            $this->control = null;
        }
        $this->preguntas = [];
        foreach (PreguntasVerificacion::findActivasAgrupadas() as $seccion) {
            foreach ($seccion['preguntas'] as $p) {
                $this->preguntas[(int) $p->id_pregunta] = $p;
            }
        }
        if ($this->control !== null) {
            $this->preguntas[(int) $this->control->id_pregunta] = $this->control;
        }
    }

    public function esConfigurable(): bool
    {
        return $this->configurable;
    }

    public function especialRequerido(): bool
    {
        return $this->especialRequerido;
    }

    /**
     * @return array<int, array{tipo: string, mensaje: string, id_pregunta?: int}>
     */
    public function validar(mixed $checklist, string $pin, string $observaciones, mixed $danosJson): array
    {
        $errores = [];
        $checklist = is_array($checklist) ? $checklist : [];

        foreach ($this->preguntas as $id => $p) {
            $valor = $checklist[$id] ?? null;
            if ($valor !== null && !is_string($valor)) {
                $valor = null;
            }
            $valor = $valor !== null ? trim($valor) : null;
            $obligatoria = (int) $p->obligatoria === 1 || $p->esPreguntaControl();
            if ($valor === null || $valor === '') {
                if ($obligatoria) {
                    $errores[] = ['tipo' => 'pregunta', 'id_pregunta' => $id, 'mensaje' => 'Falta responder: ' . $p->pregunta];
                }
                continue;
            }
            if (!array_key_exists($valor, $p->getOptions())) {
                $errores[] = ['tipo' => 'pregunta', 'id_pregunta' => $id, 'mensaje' => 'Respuesta no válida en: ' . $p->pregunta];
                continue;
            }
            $this->respuestas[$id] = $valor;
        }

        if ($this->configurable) {
            $requiereOtras = [];
            foreach ($this->respuestas as $id => $valor) {
                $p = $this->preguntas[$id];
                if (!$p->esPreguntaControl() && $p->requiereEspecial($valor)) {
                    $requiereOtras[] = $p->pregunta;
                }
            }
            $controlSi = $this->control !== null
                && isset($this->respuestas[(int) $this->control->id_pregunta])
                && $this->control->requiereEspecial($this->respuestas[(int) $this->control->id_pregunta]);

            if ($requiereOtras !== [] && $this->control !== null && !$controlSi
                && isset($this->respuestas[(int) $this->control->id_pregunta])) {
                $opciones = $this->control->getOptions();
                $textoSi = $opciones[$this->control->getRespuestasEspeciales()[0] ?? ''] ?? 'Sí';
                $errores[] = [
                    'tipo' => 'pregunta',
                    'id_pregunta' => (int) $this->control->id_pregunta,
                    'mensaje' => 'Tus respuestas en «' . implode('», «', $requiereOtras)
                        . '» requieren el cuestionario de daños especiales. Responde «' . $textoSi . '» en la pregunta final.',
                ];
            }
            $this->especialRequerido = $controlSi || $requiereOtras !== [];
        }

        if (mb_strlen($observaciones) > 5000) {
            $errores[] = ['tipo' => 'general', 'mensaje' => 'Las observaciones no pueden exceder 5000 caracteres.'];
        }

        $foto = UploadedFile::getInstanceByName('evidencia');
        if ($foto !== null && $foto->error !== UPLOAD_ERR_NO_FILE) {
            $validacion = ServicioEvidencias::validar($foto);
            if ($validacion['error'] !== null) {
                $errores[] = ['tipo' => 'foto', 'mensaje' => $validacion['error']];
            } else {
                $this->foto = $foto;
                $this->validacionFoto = $validacion;
            }
        }

        if (!$this->configurable) {
            foreach ($this->validarDanosHeredados($danosJson) as $mensaje) {
                $errores[] = ['tipo' => 'dano', 'mensaje' => $mensaje];
            }
        }

        // el PIN se valida al final para no consumir intentos con formularios incompletos
        if ($errores === []) {
            $identificacion = LimiteIntentosPin::identificar($pin, $this->idUsuario);
            if ($identificacion['error'] !== null) {
                $errores[] = ['tipo' => 'pin', 'mensaje' => $identificacion['error']];
            } else {
                $this->alumno = $identificacion['alumno'];
            }
        } elseif (($bloqueo = LimiteIntentosPin::mensajeBloqueo($this->idUsuario)) !== null) {
            $errores[] = ['tipo' => 'pin', 'mensaje' => $bloqueo];
        }

        return $errores;
    }

    /** Alumno responsable identificado por su PIN (disponible tras validar() sin errores). */
    public function alumno(): ?AlumnosServicioSocial
    {
        return $this->alumno;
    }

    /**
     * Guarda la verificación. Debe llamarse después de validar() sin errores.
     *
     * @throws VerificacionDuplicadaException si la ronda ya tiene verificación
     */
    public function guardar(string $observaciones): Verificaciones
    {
        if ($this->alumno === null) {
            throw new \LogicException('La verificación requiere un alumno identificado por PIN.');
        }
        $db = Yii::$app->db;
        $transaccion = $db->beginTransaction();
        try {
            // serializa los envíos concurrentes sobre la misma ronda
            $db->createCommand('SELECT id_ronda FROM {{%rondas_programadas}} WHERE id_ronda = :id FOR UPDATE',
                [':id' => (int) $this->ronda->id_ronda])->queryScalar();
            $existente = Verificaciones::find()->where(['id_ronda' => (int) $this->ronda->id_ronda])->one();
            if ($existente !== null) {
                throw new VerificacionDuplicadaException((int) $existente->id_verificacion);
            }

            $ahora = date('Y-m-d H:i:s');
            $rutaFoto = $this->foto !== null ? ServicioEvidencias::guardar($this->foto, $this->validacionFoto) : null;

            $verificacion = new Verificaciones();
            $verificacion->id_ronda = (int) $this->ronda->id_ronda;
            $verificacion->id_alumno = (int) $this->alumno->id_alumno;
            $verificacion->id_sanitario = (int) $this->ronda->id_sanitario;
            $verificacion->fecha_hora_inicio = $ahora;
            $verificacion->fecha_hora_fin = $ahora;
            $verificacion->observaciones = $observaciones !== '' ? $observaciones : null;
            $verificacion->checklist_json = json_encode((object) $this->respuestas, JSON_UNESCAPED_UNICODE);
            $verificacion->evidencia_foto = $rutaFoto;
            $verificacion->resultado_general = 'Cumple';
            if ($this->configurable) {
                $verificacion->estado_especial = $this->especialRequerido
                    ? EstadoEspecial::PENDIENTE
                    : EstadoEspecial::SIN_DANOS;
            }
            $this->guardarModelo($verificacion, 'la verificación');

            if ($rutaFoto !== null && $this->configurable) {
                $this->registrarEvidenciaExistente($rutaFoto, ['id_verificacion' => (int) $verificacion->id_verificacion]);
            }

            $reportesCreados = 0;
            foreach ($this->respuestas as $idPregunta => $valor) {
                $p = $this->preguntas[$idPregunta];
                $opciones = $p->getOptions();

                $respuesta = new RespuestasVerificacion();
                $respuesta->id_verificacion = (int) $verificacion->id_verificacion;
                $respuesta->id_pregunta = $idPregunta;
                $respuesta->respuesta = $valor;
                if ($respuesta->hasAttribute('respuesta_texto')) {
                    $respuesta->respuesta_texto = mb_substr($opciones[$valor] ?? $valor, 0, 255);
                }
                $this->guardarModelo($respuesta, 'una respuesta');

                // una opción que envía al cuestionario especial no genera además un reporte general
                if ($this->configurable && $p->requiereEspecial($valor)) {
                    continue;
                }
                foreach ($p->getTiposReporteActivosParaRespuesta($valor) as $tipo) {
                    ServicioReportes::crear([
                        'id_sanitario' => (int) $this->ronda->id_sanitario,
                        'id_tipo_reporte' => (int) $tipo->id_tipo_reporte,
                        'id_verificacion' => (int) $verificacion->id_verificacion,
                        'id_usuario_reporta' => $this->idUsuario,
                        'descripcion' => 'DETECTADO EN RONDA: ' . mb_strtoupper($p->pregunta, 'UTF-8')
                            . ' → ' . mb_strtoupper($opciones[$valor] ?? $valor, 'UTF-8'),
                        'prioridad' => $tipo->prioridad ?: 'normal',
                        'area_responsable' => $tipo->area_responsable ?: 'intendencia',
                        'evidencia_foto' => $rutaFoto,
                        'origen' => 'cuestionario_general',
                        'nota_historial' => 'generado automáticamente desde verificación #' . $verificacion->id_verificacion,
                    ]);
                    $reportesCreados++;
                }
            }

            if (!$this->configurable) {
                $reportesCreados += $this->guardarDanosHeredados($verificacion, $rutaFoto);
            }

            if ($reportesCreados > 0) {
                $verificacion->resultado_general = 'Requiere atención';
                $this->guardarModelo($verificacion, 'la verificación');
            }

            $this->ronda->estado = $this->especialRequerido ? 'En curso' : 'Completada';
            $this->ronda->fecha_hora_inicio = $this->ronda->fecha_hora_inicio ?: $ahora;
            $this->ronda->fecha_hora_fin = $this->especialRequerido ? null : $ahora;
            $this->guardarModelo($this->ronda, 'la ronda');

            $transaccion->commit();
            ServicioEvidencias::confirmar();
            Yii::$app->session->setFlash('success',
                'Verificación general guardada. Reportes generados: ' . $reportesCreados . '.'
                . ($rutaFoto !== null ? ' Foto adjunta.' : ''));

            return $verificacion;
        } catch (\Throwable $e) {
            $transaccion->rollBack();
            ServicioEvidencias::revertir();
            throw $e;
        }
    }

    private function registrarEvidenciaExistente(string $ruta, array $vinculos): void
    {
        $evidencia = new EvidenciasFotograficas();
        $evidencia->ruta = $ruta;
        $evidencia->nombre_original = $this->foto !== null ? mb_substr(basename((string) $this->foto->name), 0, 255) : null;
        $evidencia->mime = (string) $this->validacionFoto['mime'];
        $evidencia->tamano = (int) $this->foto->size;
        $evidencia->ancho = (int) $this->validacionFoto['ancho'];
        $evidencia->alto = (int) $this->validacionFoto['alto'];
        $evidencia->id_usuario_sube = $this->idUsuario;
        $evidencia->fecha_hora = date('Y-m-d H:i:s');
        $evidencia->id_verificacion = $vinculos['id_verificacion'] ?? null;
        $this->guardarModelo($evidencia, 'la evidencia');
    }

    private function guardarModelo(\yii\db\ActiveRecord $modelo, string $nombre): void
    {
        if (!$modelo->save()) {
            throw new \RuntimeException('No se pudo guardar ' . $nombre . ': ' . implode(' ', $modelo->getFirstErrors()));
        }
    }

    // ===================== modo heredado (base sin migrar) =====================

    /** Pregunta de daños del formulario anterior (solo modo heredado). */
    public static function preguntaDanosHeredada(): ?array
    {
        foreach (PreguntasVerificacion::findActivasAgrupadas() as $seccion) {
            foreach ($seccion['preguntas'] as $p) {
                if (mb_stripos($p->pregunta, 'otro daño') === false) {
                    continue;
                }
                foreach ($p->getOptions() as $valor => $texto) {
                    $t = mb_strtolower(trim($texto), 'UTF-8');
                    if ($t === 'sí' || $t === 'si') {
                        return ['id' => (int) $p->id_pregunta, 'valor_si' => (string) $valor];
                    }
                }
            }
        }

        return null;
    }

    /** @return string[] */
    private function validarDanosHeredados(mixed $danosJson): array
    {
        $danos = json_decode(is_string($danosJson) ? $danosJson : '[]', true);
        if (!is_array($danos) || $danos === []) {
            return [];
        }
        $pregunta = self::preguntaDanosHeredada();
        if ($pregunta === null || ($this->respuestas[$pregunta['id']] ?? null) !== $pregunta['valor_si']) {
            return ['Se recibieron daños especiales sin haber respondido «Sí» en la pregunta de daños.'];
        }
        if (count($danos) > self::MAX_DANOS_HEREDADO) {
            return ['Puedes registrar como máximo ' . self::MAX_DANOS_HEREDADO . ' daños por verificación.'];
        }

        $errores = [];
        foreach (array_values($danos) as $i => $dano) {
            $n = $i + 1;
            if (!is_array($dano)) {
                $errores[] = "Daño {$n}: datos no válidos.";
                continue;
            }
            $tipo = TiposDano::findOne(['id_tipo_dano' => (int) ($dano['id_tipo_dano'] ?? 0), 'estado' => 1]);
            $tipoReporte = $tipo !== null && $tipo->id_tipo_reporte
                ? TiposReporte::findOne(['id_tipo_reporte' => (int) $tipo->id_tipo_reporte, 'estado' => 1])
                : null;
            if ($tipo === null || $tipoReporte === null) {
                $errores[] = "Daño {$n}: selecciona un tipo de daño activo.";
                continue;
            }
            $ubicacion = trim((string) (is_string($dano['ubicacion'] ?? null) ? $dano['ubicacion'] : ''));
            $descripcion = trim((string) (is_string($dano['descripcion'] ?? null) ? $dano['descripcion'] : ''));
            $afecta = (string) ($dano['afecta_uso'] ?? '');
            $antiguedad = (string) ($dano['antiguedad'] ?? '');
            if ($ubicacion === '' || mb_strlen($ubicacion) > 255) {
                $errores[] = "Daño {$n}: indica la ubicación (máximo 255 caracteres).";
            }
            if ($descripcion === '' || mb_strlen($descripcion) > 1000) {
                $errores[] = "Daño {$n}: describe el daño (máximo 1000 caracteres).";
            }
            if (!array_key_exists($afecta, ReportesDanos::AFECTA_USO)) {
                $errores[] = "Daño {$n}: selecciona si afecta el uso.";
            }
            if (!array_key_exists($antiguedad, ReportesDanos::ANTIGUEDAD)) {
                $errores[] = "Daño {$n}: selecciona la antigüedad o frecuencia.";
            }
            $foto = UploadedFile::getInstanceByName('dano_foto_' . $i);
            $validacion = null;
            if ($foto !== null && $foto->error !== UPLOAD_ERR_NO_FILE) {
                $validacion = ServicioEvidencias::validar($foto);
                if ($validacion['error'] !== null) {
                    $errores[] = "Daño {$n}: " . $validacion['error'];
                    $foto = null;
                }
            } else {
                $foto = null;
            }
            $this->danosHeredados[] = [
                'dano' => ['ubicacion' => $ubicacion, 'descripcion' => $descripcion, 'afecta_uso' => $afecta, 'antiguedad' => $antiguedad],
                'tipo' => $tipo,
                'tipoReporte' => $tipoReporte,
                'foto' => $foto,
                'validacion' => $validacion,
            ];
        }

        return $errores;
    }

    private function guardarDanosHeredados(Verificaciones $verificacion, ?string $rutaGeneral): int
    {
        $creados = 0;
        foreach ($this->danosHeredados as $item) {
            $rutaDano = $item['foto'] !== null ? ServicioEvidencias::guardar($item['foto'], $item['validacion']) : null;
            $reporte = ServicioReportes::crear([
                'id_sanitario' => (int) $this->ronda->id_sanitario,
                'id_tipo_reporte' => (int) $item['tipoReporte']->id_tipo_reporte,
                'id_verificacion' => (int) $verificacion->id_verificacion,
                'id_usuario_reporta' => $this->idUsuario,
                'descripcion' => mb_strtoupper($item['tipo']->nombre . ': ' . $item['dano']['descripcion'], 'UTF-8'),
                'prioridad' => $item['tipo']->prioridad_default ?: 'normal',
                'area_responsable' => $item['tipoReporte']->area_responsable ?: 'recursos_materiales',
                'evidencia_foto' => $rutaDano ?: $rutaGeneral,
                'origen' => 'cuestionario_especial',
                'nota_historial' => 'daño especial generado desde verificación #' . $verificacion->id_verificacion,
            ]);
            $articulo = new ReportesDanos();
            $articulo->id_reporte = (int) $reporte->id_reporte;
            $articulo->id_tipo_dano = (int) $item['tipo']->id_tipo_dano;
            $articulo->ubicacion_especifica = $item['dano']['ubicacion'];
            $articulo->descripcion = $item['dano']['descripcion'];
            $articulo->afecta_uso = $item['dano']['afecta_uso'];
            $articulo->antiguedad = $item['dano']['antiguedad'];
            $articulo->evidencia_foto = $rutaDano;
            $this->guardarModelo($articulo, 'el detalle del daño');
            $creados++;
        }

        return $creados;
    }
}
