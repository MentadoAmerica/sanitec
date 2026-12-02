<?php

declare(strict_types=1);

namespace app\models;

use Yii;
use yii\web\UploadedFile;

/**
 * Validación y guardado del cuestionario de daños especiales (segunda pantalla).
 *
 * - Un reporte por tipo de daño y sanitario dentro de la revisión; cada artículo afectado queda en reportes_danos.
 * - Si ya existe un reporte activo del mismo tipo en el sanitario, el alumno decide:
 *     mismo         → observación nueva en el reporte existente (no incrementa artículos)
 *     otro_articulo → agrega los artículos al reporte existente
 *     diferente     → reporte nuevo con justificación
 * - Fotografías múltiples asociadas a un artículo o al tipo de daño, validadas por contenido.
 */
final class ProcesoDanosEspeciales
{
    public const MAX_GRUPOS = 10;
    public const MAX_ARTICULOS_GRUPO = 20;
    public const MAX_ARTICULOS_TOTAL = 50;

    public const DECISIONES = [
        'mismo' => 'Es el mismo daño',
        'otro_articulo' => 'Es otro artículo afectado del mismo tipo',
        'diferente' => 'Es un problema diferente que requiere otro reporte',
    ];

    /** @var array<string, array> grupos normalizados por clave del cliente */
    private array $grupos = [];
    /** @var array<int, array{archivo: UploadedFile, validacion: array, grupo: string, articulo: ?string}> */
    private array $fotos = [];

    public function __construct(
        private readonly Verificaciones $verificacion,
        private readonly int $idUsuario,
    ) {
    }

    /** Datos enviados, normalizados para volver a mostrar el formulario si hay errores. */
    public function datosNormalizados(): array
    {
        $salida = [];
        foreach ($this->grupos as $clave => $g) {
            $salida[] = [
                'clave' => $clave,
                'id_tipo_dano' => $g['id_tipo_dano'],
                'afecta_uso' => $g['afecta_uso'],
                'antiguedad' => $g['antiguedad'],
                'decision' => $g['decision'],
                'id_reporte_existente' => $g['id_reporte_existente'],
                'justificacion' => $g['justificacion'],
                'articulos' => array_map(
                    static fn ($claveA, $a) => ['clave' => $claveA, 'ubicacion' => $a['ubicacion'], 'descripcion' => $a['descripcion']],
                    array_keys($g['articulos']),
                    $g['articulos']
                ),
            ];
        }

        return $salida;
    }

    /** @return string[] */
    public function validar(mixed $gruposPost, mixed $destinosPost): array
    {
        $errores = [];
        if (!is_array($gruposPost) || $gruposPost === []) {
            return ['Registra al menos un tipo de daño con sus artículos afectados.'];
        }
        if (count($gruposPost) > self::MAX_GRUPOS) {
            return ['Puedes registrar como máximo ' . self::MAX_GRUPOS . ' tipos de daño por revisión.'];
        }

        $idSanitario = (int) $this->verificacion->id_sanitario;
        $tiposUsados = [];
        $totalArticulos = 0;
        $n = 0;
        foreach ($gruposPost as $claveG => $g) {
            $n++;
            $claveG = (string) $claveG;
            if (!preg_match('/^[a-z0-9]{1,16}$/', $claveG) || !is_array($g)) {
                $errores[] = "Daño {$n}: datos no válidos.";
                continue;
            }
            $idTipo = (int) ($g['id_tipo_dano'] ?? 0);
            $tipo = TiposDano::findOne(['id_tipo_dano' => $idTipo, 'estado' => 1]);
            $tipoReporte = $tipo !== null && $tipo->id_tipo_reporte
                ? TiposReporte::findOne(['id_tipo_reporte' => (int) $tipo->id_tipo_reporte, 'estado' => 1])
                : null;
            if ($tipo === null) {
                $errores[] = "Daño {$n}: selecciona un tipo de daño activo.";
                continue;
            }
            if ($tipoReporte === null) {
                $errores[] = "Daño {$n} ({$tipo->nombre}): el tipo de daño no tiene un tipo de reporte activo asignado. Avisa al administrador.";
                continue;
            }
            if (isset($tiposUsados[$idTipo])) {
                $errores[] = "«{$tipo->nombre}» aparece más de una vez. Agrega todos sus artículos en el mismo apartado.";
                continue;
            }
            $tiposUsados[$idTipo] = true;

            $etiqueta = "Daño {$n} ({$tipo->nombre})";
            $afecta = $this->texto($g['afecta_uso'] ?? '');
            $antiguedad = $this->texto($g['antiguedad'] ?? '');
            if (!array_key_exists($afecta, ReportesDanos::AFECTA_USO)) {
                $errores[] = "{$etiqueta}: indica el impacto sobre el funcionamiento.";
            }
            if (!array_key_exists($antiguedad, ReportesDanos::ANTIGUEDAD)) {
                $errores[] = "{$etiqueta}: indica la antigüedad o frecuencia observada.";
            }

            $articulos = [];
            $articulosPost = is_array($g['articulos'] ?? null) ? $g['articulos'] : [];
            if ($articulosPost === []) {
                $errores[] = "{$etiqueta}: registra al menos un artículo afectado.";
            }
            if (count($articulosPost) > self::MAX_ARTICULOS_GRUPO) {
                $errores[] = "{$etiqueta}: máximo " . self::MAX_ARTICULOS_GRUPO . ' artículos por tipo.';
                $articulosPost = array_slice($articulosPost, 0, self::MAX_ARTICULOS_GRUPO, true);
            }
            $m = 0;
            foreach ($articulosPost as $claveA => $a) {
                $m++;
                $claveA = (string) $claveA;
                if (!preg_match('/^[a-z0-9]{1,16}$/', $claveA) || !is_array($a)) {
                    $errores[] = "{$etiqueta}, artículo {$m}: datos no válidos.";
                    continue;
                }
                $ubicacion = $this->texto($a['ubicacion'] ?? '');
                $descripcion = $this->texto($a['descripcion'] ?? '');
                if ($ubicacion === '' || mb_strlen($ubicacion) > 255) {
                    $errores[] = "{$etiqueta}, artículo {$m}: indica la ubicación exacta (máximo 255 caracteres).";
                }
                if ($descripcion === '' || mb_strlen($descripcion) > 1000) {
                    $errores[] = "{$etiqueta}, artículo {$m}: describe el daño (máximo 1000 caracteres).";
                }
                $articulos[$claveA] = ['ubicacion' => $ubicacion, 'descripcion' => $descripcion];
            }
            $totalArticulos += count($articulos);

            // detección de reportes activos del mismo tipo en el sanitario (decisión humana obligatoria)
            $activos = ServicioReportes::idsActivos($idSanitario, (int) $tipoReporte->id_tipo_reporte);
            $decision = $this->texto($g['decision'] ?? '');
            $idExistente = (int) ($g['id_reporte_existente'] ?? 0);
            $justificacion = $this->texto($g['justificacion'] ?? '');
            if ($activos !== []) {
                if (!array_key_exists($decision, self::DECISIONES)) {
                    $errores[] = "{$etiqueta}: ya existe un reporte activo de este tipo en el sanitario. Indica si es el mismo daño, otro artículo o un problema diferente.";
                } elseif ($decision !== 'diferente' && !in_array($idExistente, $activos, true)) {
                    $errores[] = "{$etiqueta}: selecciona el reporte existente al que corresponde.";
                } elseif ($decision === 'diferente' && (mb_strlen($justificacion) < 10 || mb_strlen($justificacion) > 1000)) {
                    $errores[] = "{$etiqueta}: explica por qué es un problema diferente (entre 10 y 1000 caracteres).";
                }
                if ($decision === 'diferente' && !in_array($idExistente, $activos, true)) {
                    $idExistente = 0;
                }
            } else {
                $decision = '';
                $idExistente = 0;
                $justificacion = '';
            }

            $this->grupos[$claveG] = [
                'id_tipo_dano' => $idTipo,
                'tipo' => $tipo,
                'tipoReporte' => $tipoReporte,
                'afecta_uso' => $afecta,
                'antiguedad' => $antiguedad,
                'decision' => $decision,
                'id_reporte_existente' => $idExistente,
                'justificacion' => $justificacion,
                'articulos' => $articulos,
            ];
        }

        if ($totalArticulos > self::MAX_ARTICULOS_TOTAL) {
            $errores[] = 'Puedes registrar como máximo ' . self::MAX_ARTICULOS_TOTAL . ' artículos por revisión.';
        }

        return array_merge($errores, $this->validarFotos($destinosPost));
    }

    /** @return string[] */
    private function validarFotos(mixed $destinosPost): array
    {
        $errores = [];
        $destinos = is_array($destinosPost) ? $destinosPost : [];
        $maxFotos = ServicioEvidencias::maxArchivosPeticion();
        $limiteTotal = ServicioEvidencias::limitePeticionBytes();
        $total = 0;
        $contador = 0;

        foreach ($destinos as $clave => $destino) {
            $clave = (string) $clave;
            if (!preg_match('/^[a-z0-9]{1,16}$/', $clave)) {
                continue;
            }
            $archivo = UploadedFile::getInstanceByName('fotos[' . $clave . ']');
            if ($archivo === null || $archivo->error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $contador++;
            if ($contador > $maxFotos) {
                $errores[] = "Puedes adjuntar como máximo {$maxFotos} fotografías.";
                break;
            }
            $validacion = ServicioEvidencias::validar($archivo);
            if ($validacion['error'] !== null) {
                $errores[] = $validacion['error'];
                continue;
            }
            $total += (int) $archivo->size;

            $partes = explode('|', (string) $destino);
            $claveG = $partes[0] ?? '';
            $claveA = ($partes[1] ?? '') !== '' ? $partes[1] : null;
            if (!isset($this->grupos[$claveG]) || ($claveA !== null && !isset($this->grupos[$claveG]['articulos'][$claveA]))) {
                $errores[] = 'Cada fotografía debe asociarse a un daño o artículo registrado.';
                continue;
            }
            $this->fotos[] = ['archivo' => $archivo, 'validacion' => $validacion, 'grupo' => $claveG, 'articulo' => $claveA];
        }
        if ($total > $limiteTotal) {
            $errores[] = 'El tamaño total de las fotografías supera ' . round($limiteTotal / 1048576) . ' MB.';
        }

        return $errores;
    }

    /**
     * Guarda la revisión especial y completa la ronda. Devuelve un resumen.
     *
     * @return array{creados: int, actualizados: int, observaciones: int, fotos: int}
     */
    public function guardar(): array
    {
        $db = Yii::$app->db;
        $transaccion = $db->beginTransaction();
        $resumen = ['creados' => 0, 'actualizados' => 0, 'observaciones' => 0, 'fotos' => 0];
        try {
            $estado = $db->createCommand(
                'SELECT estado_especial FROM {{%verificaciones}} WHERE id_verificacion = :id FOR UPDATE',
                [':id' => (int) $this->verificacion->id_verificacion]
            )->queryScalar();
            if ($estado !== EstadoEspecial::PENDIENTE) {
                throw new VerificacionDuplicadaException((int) $this->verificacion->id_verificacion);
            }

            $idVerif = (int) $this->verificacion->id_verificacion;
            $ahora = date('Y-m-d H:i:s');

            foreach ($this->grupos as $claveG => $g) {
                /** @var TiposDano $tipo */
                $tipo = $g['tipo'];
                $resumenArticulos = $this->resumenArticulos($g);
                $idReporte = 0;
                $idObservacion = null;
                $idsArticulos = [];

                if ($g['decision'] === 'mismo') {
                    $reporte = Reportes::findOne((int) $g['id_reporte_existente']);
                    $idReporte = (int) $reporte->id_reporte;
                    $obs = $this->crearObservacion($idReporte, ObservacionesReporte::TIPO_MISMO_DANO,
                        "Daño observado nuevamente en la verificación #{$idVerif}.\n" . $resumenArticulos, null);
                    $idObservacion = (int) $obs->id_observacion;
                    ServicioReportes::registrarHistorial($idReporte, $reporte->estado, $reporte->estado,
                        "Nueva observación (mismo daño) desde la verificación #{$idVerif}");
                    $resumen['observaciones']++;
                } elseif ($g['decision'] === 'otro_articulo') {
                    $reporte = Reportes::findOne((int) $g['id_reporte_existente']);
                    $idReporte = (int) $reporte->id_reporte;
                    $idsArticulos = $this->crearArticulos($idReporte, $g, $ahora);
                    $obs = $this->crearObservacion($idReporte, ObservacionesReporte::TIPO_ARTICULO_AGREGADO,
                        'Se agregaron ' . count($idsArticulos) . " artículo(s) afectado(s) desde la verificación #{$idVerif}.\n" . $resumenArticulos, null);
                    $idObservacion = (int) $obs->id_observacion;
                    if ($reporte->estado === 'Atendido') {
                        $reporte->estado = 'En atención';
                        $this->guardarModelo($reporte, 'el reporte');
                        ServicioReportes::registrarHistorial($idReporte, 'Atendido', 'En atención',
                            "Se agregó un artículo afectado pendiente desde la verificación #{$idVerif}");
                    } else {
                        ServicioReportes::registrarHistorial($idReporte, $reporte->estado, $reporte->estado,
                            'Artículo(s) afectado(s) agregado(s) desde la verificación #' . $idVerif);
                    }
                    $resumen['actualizados']++;
                } else {
                    /** @var TiposReporte $tipoReporte */
                    $tipoReporte = $g['tipoReporte'];
                    $reporte = ServicioReportes::crear([
                        'id_sanitario' => (int) $this->verificacion->id_sanitario,
                        'id_tipo_reporte' => (int) $tipoReporte->id_tipo_reporte,
                        'id_verificacion' => $idVerif,
                        'id_usuario_reporta' => $this->idUsuario,
                        'descripcion' => 'Daño especial: ' . $tipo->nombre . ' · ' . count($g['articulos'])
                            . ' artículo(s) afectado(s). Ubicaciones: '
                            . implode('; ', array_column($g['articulos'], 'ubicacion')),
                        'prioridad' => $tipo->prioridad_default ?: 'normal',
                        'area_responsable' => $tipoReporte->area_responsable ?: 'recursos_materiales',
                        'origen' => 'cuestionario_especial',
                        'nota_historial' => "generado desde la revisión especial de la verificación #{$idVerif}",
                    ]);
                    $idReporte = (int) $reporte->id_reporte;
                    $idsArticulos = $this->crearArticulos($idReporte, $g, $ahora);
                    if ($g['decision'] === 'diferente') {
                        $obs = $this->crearObservacion($idReporte, ObservacionesReporte::TIPO_JUSTIFICACION,
                            $g['justificacion'], $g['id_reporte_existente'] ?: null);
                        $idObservacion = (int) $obs->id_observacion;
                        $resumen['observaciones']++;
                    }
                    $resumen['creados']++;
                }

                foreach ($this->fotos as $foto) {
                    if ($foto['grupo'] !== $claveG) {
                        continue;
                    }
                    $vinculos = ['id_verificacion' => $idVerif, 'id_reporte' => $idReporte];
                    if ($g['decision'] === 'mismo') {
                        $vinculos['id_observacion'] = $idObservacion;
                    } elseif ($foto['articulo'] !== null && isset($idsArticulos[$foto['articulo']])) {
                        $vinculos['id_reporte_dano'] = $idsArticulos[$foto['articulo']];
                    } elseif ($idObservacion !== null) {
                        $vinculos['id_observacion'] = $idObservacion;
                    }
                    EvidenciasFotograficas::registrar($foto['archivo'], $foto['validacion'], $vinculos);
                    $resumen['fotos']++;
                }
            }

            $this->verificacion->estado_especial = EstadoEspecial::COMPLETADO;
            $this->verificacion->fecha_hora_fin_especial = $ahora;
            $this->verificacion->resultado_general = 'Requiere atención';
            $this->guardarModelo($this->verificacion, 'la verificación');

            $ronda = RondasProgramadas::findOne((int) $this->verificacion->id_ronda);
            if ($ronda !== null) {
                $ronda->estado = 'Completada';
                $ronda->fecha_hora_fin = $ahora;
                $this->guardarModelo($ronda, 'la ronda');
            }

            $transaccion->commit();
            ServicioEvidencias::confirmar();

            return $resumen;
        } catch (\Throwable $e) {
            $transaccion->rollBack();
            ServicioEvidencias::revertir();
            throw $e;
        }
    }

    /** @return array<string, int> clave de artículo => id_reporte_dano */
    private function crearArticulos(int $idReporte, array $g, string $ahora): array
    {
        $ids = [];
        foreach ($g['articulos'] as $claveA => $a) {
            $articulo = new ReportesDanos();
            $articulo->id_reporte = $idReporte;
            $articulo->id_tipo_dano = (int) $g['id_tipo_dano'];
            $articulo->ubicacion_especifica = $a['ubicacion'];
            $articulo->descripcion = $a['descripcion'];
            $articulo->afecta_uso = $g['afecta_uso'];
            $articulo->antiguedad = $g['antiguedad'];
            $articulo->id_verificacion = (int) $this->verificacion->id_verificacion;
            $articulo->id_usuario_registra = $this->idUsuario;
            $articulo->fecha_registro = $ahora;
            $articulo->estado_atencion = 'pendiente';
            $this->guardarModelo($articulo, 'un artículo afectado');
            $ids[(string) $claveA] = (int) $articulo->id_reporte_dano;
        }

        return $ids;
    }

    private function crearObservacion(int $idReporte, string $tipo, string $texto, ?int $idRelacionado): ObservacionesReporte
    {
        $obs = new ObservacionesReporte();
        $obs->id_reporte = $idReporte;
        $obs->tipo = $tipo;
        $obs->observacion = mb_substr($texto, 0, 5000);
        $obs->id_verificacion = (int) $this->verificacion->id_verificacion;
        $obs->id_usuario = $this->idUsuario;
        $obs->id_reporte_relacionado = $idRelacionado;
        $obs->fecha_hora = date('Y-m-d H:i:s');
        $this->guardarModelo($obs, 'la observación');

        return $obs;
    }

    private function resumenArticulos(array $g): string
    {
        $lineas = [];
        $i = 1;
        foreach ($g['articulos'] as $a) {
            $lineas[] = "Artículo {$i}: {$a['ubicacion']} — {$a['descripcion']}";
            $i++;
        }
        $lineas[] = 'Impacto: ' . (ReportesDanos::AFECTA_USO[$g['afecta_uso']] ?? $g['afecta_uso'])
            . ' · Antigüedad: ' . (ReportesDanos::ANTIGUEDAD[$g['antiguedad']] ?? $g['antiguedad']);

        return implode("\n", $lineas);
    }

    private function texto(mixed $valor): string
    {
        return is_string($valor) ? trim($valor) : '';
    }

    private function guardarModelo(\yii\db\ActiveRecord $modelo, string $nombre): void
    {
        if (!$modelo->save()) {
            throw new \RuntimeException('No se pudo guardar ' . $nombre . ': ' . implode(' ', $modelo->getFirstErrors()));
        }
    }
}
