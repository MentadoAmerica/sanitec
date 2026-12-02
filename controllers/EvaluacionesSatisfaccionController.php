<?php

namespace app\controllers;

use Yii;
use app\models\CategoriasOpcionesSatisfaccion;
use app\models\Edificios;
use app\models\EncuestaNucleo;
use app\models\EncuestaPublica;
use app\models\Esquema;
use app\models\EstadisticasSatisfaccion;
use app\models\EvaluacionesSatisfaccion;
use app\models\OpcionesSatisfaccion;
use app\models\PreguntasSatisfaccion;
use app\models\RespuestasSatisfaccion;
use app\models\Sanitarios;
use app\models\User;
use yii\data\ActiveDataProvider;
use yii\data\ArrayDataProvider;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\helpers\Inflector;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class EvaluacionesSatisfaccionController extends Controller
{
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    [
                        'allow' => true,
                        'roles' => ['@'],
                        'matchCallback' => function () {
                            return Yii::$app->user->identity instanceof User
                                && (int) Yii::$app->user->identity->id_rol === 1;
                        },
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'index' => ['GET'],
                    'ver' => ['GET'],
                    'preguntas' => ['GET'],
                    'vista-previa' => ['GET'],
                    'crear-pregunta' => ['GET', 'POST'],
                    'editar-pregunta' => ['GET', 'POST'],
                    'alternar-pregunta' => ['POST'],
                    'mover-pregunta' => ['POST'],
                    'categorias' => ['GET'],
                    'guardar-categoria' => ['POST'],
                    'alternar-categoria' => ['POST'],
                ],
            ],
        ];
    }

    // ---------------------------------------------------------------- resultados

    public function actionIndex()
    {
        if (!Esquema::encuestaV2() || $this->request->get('historico')) {
            return $this->listadoClasico();
        }

        $get = $this->request->get();
        $filtros = [
            'desde' => $this->fechaValida($get['desde'] ?? null),
            'hasta' => $this->fechaValida($get['hasta'] ?? null),
            'id_edificio' => (int) ($get['id_edificio'] ?? 0) ?: null,
            'id_sanitario' => (int) ($get['id_sanitario'] ?? 0) ?: null,
        ];
        $est = new EstadisticasSatisfaccion($filtros);

        $secciones = [];
        foreach (EstadisticasSatisfaccion::CLAVES_BASE as $clave) {
            $p = $est->pregunta($clave);
            $secciones[$clave] = $p === null ? null : [
                'pregunta' => $p,
                'dist' => $est->distribucion($p),
                'promedio' => $p->tipo_respuesta === EncuestaNucleo::TIPO_ESCALA ? $est->promedio((int) $p->id_pregunta) : null,
            ];
        }
        $otras = [];
        $adicionales = PreguntasSatisfaccion::find()
            ->where(['version_encuesta' => PreguntasSatisfaccion::VERSION_ACTUAL])
            ->andWhere(['or', ['clave' => null], ['not in', 'clave', EstadisticasSatisfaccion::CLAVES_BASE]])
            ->orderBy(['orden' => SORT_ASC])->all();
        foreach ($adicionales as $p) {
            $otras[] = [
                'pregunta' => $p,
                'dist' => $est->distribucion($p),
                'promedio' => $p->tipo_respuesta === EncuestaNucleo::TIPO_ESCALA ? $est->promedio((int) $p->id_pregunta) : null,
            ];
        }

        $pProblemas = $est->pregunta(EstadisticasSatisfaccion::CLAVE_PROBLEMAS);
        $lista = EvaluacionesSatisfaccion::find()
            ->select(['evaluaciones_satisfaccion.*', 's.nombre AS sanitario_nombre', 'e.nombre AS edificio_nombre'])
            ->leftJoin('{{%sanitarios}} s', 's.id_sanitario = evaluaciones_satisfaccion.id_sanitario')
            ->leftJoin('{{%edificios}} e', 'e.id_edificio = s.id_edificio')
            ->where(['in', 'evaluaciones_satisfaccion.id_evaluacion', $est->evaluaciones()])
            ->orderBy(['fecha_hora' => SORT_DESC])
            ->asArray();

        return $this->render('resultados', [
            'filtros' => $filtros,
            'total' => $est->total(),
            'secciones' => $secciones,
            'otras' => $otras,
            'porEdificio' => $est->agrupado('edificio'),
            'porSanitario' => $est->agrupado('sanitario'),
            'porPeriodo' => $est->agrupado('periodo'),
            'textosOtro' => $pProblemas !== null ? $est->textosLibres((int) $pProblemas->id_pregunta) : [],
            'edificios' => Edificios::find()->orderBy(['nombre' => SORT_ASC])->all(),
            'sanitarios' => Sanitarios::find()->orderBy(['nombre' => SORT_ASC])->all(),
            'hayHistorico' => (int) EvaluacionesSatisfaccion::find()->where(['version_encuesta' => 1])->count() > 0,
            'dataProvider' => new ActiveDataProvider(['query' => $lista, 'pagination' => ['pageSize' => 15]]),
        ]);
    }

    /** Listado de la encuesta anterior (histórico) o, sin migrar, de todas las evaluaciones. */
    private function listadoClasico(): string
    {
        $query = EvaluacionesSatisfaccion::find()
            ->select(['evaluaciones_satisfaccion.*', 's.nombre AS sanitario_nombre', 'e.nombre AS edificio_nombre'])
            ->leftJoin('{{%sanitarios}} s', 's.id_sanitario = evaluaciones_satisfaccion.id_sanitario')
            ->leftJoin('{{%edificios}} e', 'e.id_edificio = s.id_edificio')
            ->orderBy(['fecha_hora' => SORT_DESC]);
        if (Esquema::encuestaV2()) {
            $query->where(['evaluaciones_satisfaccion.version_encuesta' => 1]);
        }

        return $this->render('index', [
            'dataProvider' => new ArrayDataProvider([
                'allModels' => $query->asArray()->all(),
                'pagination' => ['pageSize' => 20],
            ]),
        ]);
    }

    public function actionVer(int $id): string
    {
        $evaluacion = EvaluacionesSatisfaccion::findOne($id);
        if ($evaluacion === null) {
            throw new NotFoundHttpException('La encuesta solicitada no existe.');
        }

        $filas = RespuestasSatisfaccion::find()->where(['id_evaluacion' => $id])->orderBy(['id_pregunta' => SORT_ASC, 'id_respuesta' => SORT_ASC])->all();
        $porPregunta = [];
        foreach ($filas as $f) {
            $porPregunta[(int) $f->id_pregunta][] = $f;
        }
        $preguntas = $porPregunta === [] ? [] : PreguntasSatisfaccion::find()
            ->where(['id_pregunta' => array_keys($porPregunta)])->orderBy(['id_pregunta' => SORT_ASC])->indexBy('id_pregunta')->all();
        uasort($preguntas, static fn ($a, $b) => [(int) ($a->orden ?? 0), $a->id_pregunta] <=> [(int) ($b->orden ?? 0), $b->id_pregunta]);

        return $this->render('ver', [
            'evaluacion' => $evaluacion,
            'sanitario' => $evaluacion->sanitario,
            'preguntas' => $preguntas,
            'respuestas' => $porPregunta,
        ]);
    }

    private function fechaValida(mixed $valor): ?string
    {
        if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }
        $d = \DateTime::createFromFormat('Y-m-d', $valor);

        return $d !== false && $d->format('Y-m-d') === $valor ? $valor : null;
    }

    // ---------------------------------------------------------------- preguntas

    public function actionPreguntas(): string
    {
        if (!Esquema::encuestaV2()) {
            return $this->render('preguntas', [
                'preguntas' => PreguntasSatisfaccion::find()->orderBy(['id_pregunta' => SORT_ASC])->all(),
            ]);
        }

        $vigentes = PreguntasSatisfaccion::find()->with(['preguntaOrigen'])
            ->where(['version_encuesta' => PreguntasSatisfaccion::VERSION_ACTUAL])
            ->orderBy(['orden' => SORT_ASC, 'id_pregunta' => SORT_ASC])->all();

        return $this->render('lista-preguntas', ['vigentes' => $vigentes]);
    }

    public function actionVistaPrevia(): string
    {
        $this->requerirV2();
        $edificio = new Edificios(['nombre' => 'Edificio de ejemplo']);
        $sanitario = new Sanitarios(['nombre' => 'Sanitario de ejemplo']);

        return $this->render('@app/views/encuestas/encuesta-publica', [
            'sanitario' => $sanitario,
            'edificio' => $edificio,
            'preguntas' => EncuestaPublica::preguntasVigentes(),
            'token' => '',
            'tokenFormulario' => '',
            'vistaPrevia' => true,
        ]);
    }

    public function actionCrearPregunta(): Response|string
    {
        $this->requerirV2();
        $model = new PreguntasSatisfaccion([
            'tipo_respuesta' => EncuestaNucleo::TIPO_UNICA,
            'obligatoria' => 1,
            'estado' => 1,
            'version_encuesta' => PreguntasSatisfaccion::VERSION_ACTUAL,
            'orden' => (int) PreguntasSatisfaccion::find()->where(['version_encuesta' => PreguntasSatisfaccion::VERSION_ACTUAL])->max('orden') + 1,
        ]);

        return $this->procesarFormulario($model);
    }

    public function actionEditarPregunta(int $id): Response|string
    {
        $model = PreguntasSatisfaccion::findOne($id);
        if ($model === null) {
            throw new NotFoundHttpException('La pregunta solicitada no existe.');
        }
        if (!Esquema::encuestaV2()) {
            return $this->editarClasica($model);
        }
        if ($model->esHistorica()) {
            Yii::$app->session->setFlash('info', 'Las preguntas de la encuesta anterior se conservan solo como histórico y no se editan.');

            return $this->redirect(['preguntas']);
        }

        return $this->procesarFormulario($model);
    }

    public function actionAlternarPregunta(int $id): Response
    {
        $this->requerirV2();
        $model = $this->findVigente($id);
        $nuevo = (int) $model->estado === 1 ? 0 : 1;
        $model->updateAttributes(['estado' => $nuevo]);

        $mensaje = $nuevo ? 'Pregunta activada.' : 'Pregunta desactivada. Sus respuestas anteriores se conservan.';
        if (!$nuevo) {
            $dependientes = PreguntasSatisfaccion::find()->where(['condicion_origen_id' => $model->id_pregunta, 'estado' => 1])->count();
            if ($dependientes > 0) {
                $mensaje .= " Atención: {$dependientes} pregunta(s) activa(s) dependen de ella y dejarán de mostrarse.";
            }
        }
        Yii::$app->session->setFlash('success', $mensaje);

        return $this->redirect(['preguntas']);
    }

    public function actionMoverPregunta(int $id): Response
    {
        $this->requerirV2();
        $this->findVigente($id);
        $direccion = $this->request->post('direccion') === 'subir' ? -1 : 1;

        $ids = PreguntasSatisfaccion::find()->select('id_pregunta')
            ->where(['version_encuesta' => PreguntasSatisfaccion::VERSION_ACTUAL])
            ->orderBy(['orden' => SORT_ASC, 'id_pregunta' => SORT_ASC])->column();
        $ids = array_map('intval', $ids);
        $pos = array_search($id, $ids, true);
        $destino = $pos === false ? -1 : $pos + $direccion;
        if (isset($ids[$destino])) {
            [$ids[$pos], $ids[$destino]] = [$ids[$destino], $ids[$pos]];
            foreach ($ids as $i => $idPregunta) {
                PreguntasSatisfaccion::updateAll(['orden' => $i + 1], ['id_pregunta' => $idPregunta]);
            }
        }

        return $this->redirect(['preguntas']);
    }

    private function findVigente(int $id): PreguntasSatisfaccion
    {
        $model = PreguntasSatisfaccion::findOne($id);
        if ($model === null || $model->esHistorica()) {
            throw new NotFoundHttpException('La pregunta solicitada no existe o es histórica.');
        }

        return $model;
    }

    private function requerirV2(): void
    {
        if (!Esquema::encuestaV2()) {
            throw new NotFoundHttpException('La nueva encuesta aún no está habilitada: falta aplicar la migración m261202_000001_encuesta_satisfaccion_v2.');
        }
    }

    /** Formulario de alta/edición: pregunta, condición y opciones. */
    private function procesarFormulario(PreguntasSatisfaccion $model): Response|string
    {
        $nueva = $model->isNewRecord;
        $conRespuestas = !$nueva && $model->tieneRespuestas();
        $errores = [];
        $filas = null;

        if ($this->request->isPost) {
            $post = $this->request->post();
            $datos = is_array($post['Pregunta'] ?? null) ? $post['Pregunta'] : [];
            $filas = $this->normalizarOpciones(is_array($post['opciones'] ?? null) ? $post['opciones'] : []);

            $texto = trim((string) ($datos['pregunta'] ?? ''));
            $tipo = $nueva || !$conRespuestas ? (string) ($datos['tipo_respuesta'] ?? '') : (string) $model->tipo_respuesta;
            $cambioTexto = !$nueva && $texto !== trim((string) $model->pregunta);
            $significado = (string) ($post['significado'] ?? '');

            if ($texto === '' || mb_strlen($texto) > 500) {
                $errores[] = 'Escribe el texto de la pregunta (máximo 500 caracteres).';
            }
            if (!in_array($tipo, EncuestaNucleo::TIPOS, true)) {
                $errores[] = 'Selecciona el tipo de respuesta.';
            }
            $orden = (int) ($datos['orden'] ?? 0);
            if ($orden < 1) {
                $errores[] = 'El orden debe ser un número mayor que cero.';
            }
            array_push($errores, ...$this->validarOpciones($tipo, $filas, $model));
            $condicion = $this->leerCondicion($post, $model, $orden, $errores);

            if ($conRespuestas && $cambioTexto && !in_array($significado, ['correccion', 'nueva'], true)) {
                $errores[] = 'Esta pregunta ya tiene respuestas. Indica si el cambio de texto es una corrección menor o si cambia su significado.';
            }
            $reemplazar = $conRespuestas && $significado === 'nueva';
            if ($reemplazar) {
                $dependientes = PreguntasSatisfaccion::find()->where(['condicion_origen_id' => $model->id_pregunta])->count();
                if ($dependientes > 0) {
                    $errores[] = 'No se puede reemplazar: otras preguntas dependen de ella. Crea una pregunta nueva, desactiva esta y ajusta las condiciones de las dependientes.';
                }
            }

            if ($errores === []) {
                try {
                    $destino = $this->persistir($model, [
                        'pregunta' => $texto, 'tipo_respuesta' => $tipo, 'obligatoria' => empty($datos['obligatoria']) ? 0 : 1,
                        'orden' => $orden, 'estado' => empty($datos['estado']) ? 0 : 1,
                    ], $condicion, $filas, $reemplazar);
                    Yii::$app->session->setFlash('success', $reemplazar
                        ? 'Se creó una pregunta nueva y la anterior quedó inactiva con sus respuestas históricas.'
                        : 'La pregunta se guardó. Los cambios aplican solo a encuestas nuevas.');

                    return $this->redirect($destino);
                } catch (\Throwable $e) {
                    Yii::error($e->getMessage() . "\n" . $e->getTraceAsString(), __METHOD__);
                    $errores[] = 'No se pudo guardar la pregunta. Revisa los datos e inténtalo de nuevo.';
                }
            }

            $model->pregunta = $texto;
            $model->tipo_respuesta = $tipo;
            $model->obligatoria = empty($datos['obligatoria']) ? 0 : 1;
            $model->orden = $orden;
            $model->estado = empty($datos['estado']) ? 0 : 1;
            $model->condicion_origen_id = $condicion['origen'] ?? null;
            $model->condicion_operador = $condicion['operador'] ?? null;
            $model->condicion_opciones_json = isset($condicion['opciones']) ? json_encode($condicion['opciones']) : null;
        }

        if ($filas === null) {
            $filas = [];
            foreach ($nueva ? [] : $model->opciones as $o) {
                $filas[] = [
                    'id' => (int) $o->id_opcion, 'texto' => $o->texto, 'id_categoria' => $o->id_categoria, 'valor' => $o->valor,
                    'excluyente' => (int) $o->excluyente, 'requiere_texto' => (int) $o->requiere_texto, 'estado' => (int) $o->estado,
                ];
            }
        }
        foreach ($filas as &$f) {
            $f['con_respuestas'] = $f['id'] !== 0 && RespuestasSatisfaccion::find()->where(['id_opcion' => $f['id']])->exists();
        }
        unset($f);

        $origenes = PreguntasSatisfaccion::find()->with('opciones')
            ->where(['version_encuesta' => PreguntasSatisfaccion::VERSION_ACTUAL])
            ->andWhere(['tipo_respuesta' => EncuestaNucleo::TIPOS])
            ->andFilterWhere(['not', ['id_pregunta' => $model->id_pregunta]])
            ->orderBy(['orden' => SORT_ASC])->all();

        return $this->render('form-pregunta', [
            'model' => $model,
            'errores' => $errores,
            'filas' => $filas,
            'origenes' => $origenes,
            'categorias' => $nueva ? [] : $model->categorias,
            'conRespuestas' => $conRespuestas,
            'condicionIds' => $model->getCondicionOpcionesIds(),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function normalizarOpciones(array $crudo): array
    {
        $filas = [];
        foreach ($crudo as $f) {
            if (!is_array($f)) {
                continue;
            }
            $texto = trim((string) ($f['texto'] ?? ''));
            $id = (int) ($f['id'] ?? 0);
            if ($texto === '' && $id === 0) {
                continue;
            }
            $filas[] = [
                'id' => $id,
                'texto' => $texto,
                'id_categoria' => (int) ($f['id_categoria'] ?? 0) ?: null,
                'valor' => ($f['valor'] ?? '') === '' ? null : (int) $f['valor'],
                'excluyente' => empty($f['excluyente']) ? 0 : 1,
                'requiere_texto' => empty($f['requiere_texto']) ? 0 : 1,
                'estado' => isset($f['estado']) && $f['estado'] === '0' ? 0 : 1,
            ];
        }

        return $filas;
    }

    /** @return string[] */
    private function validarOpciones(string $tipo, array &$filas, PreguntasSatisfaccion $model): array
    {
        $errores = [];
        $activas = array_filter($filas, static fn ($f) => $f['estado'] === 1);
        if (count($activas) < 2) {
            $errores[] = 'Agrega al menos dos opciones activas.';
        }
        $idsPropios = $model->isNewRecord ? [] : array_map('intval', array_column($model->opciones, 'id_opcion'));
        $categoriasValidas = $model->isNewRecord ? [] : array_map('intval', array_column($model->categorias, 'id_categoria'));
        $valores = [];
        foreach ($filas as $i => &$f) {
            if ($f['texto'] === '') {
                $errores[] = 'Hay opciones sin texto.';
            } elseif (mb_strlen($f['texto']) > 255) {
                $errores[] = 'El texto de una opción no puede exceder 255 caracteres.';
            }
            if ($f['id'] !== 0 && !in_array($f['id'], $idsPropios, true)) {
                $errores[] = 'Una opción no pertenece a esta pregunta.';
            }
            if ($f['id_categoria'] !== null && !in_array($f['id_categoria'], $categoriasValidas, true)) {
                $f['id_categoria'] = null;
            }
            if ($tipo === EncuestaNucleo::TIPO_ESCALA) {
                if ($f['valor'] === null) {
                    $f['valor'] = $i + 1;
                }
                if ($f['estado'] === 1) {
                    $valores[] = $f['valor'];
                }
            } else {
                $f['valor'] = null;
            }
            if ($tipo !== EncuestaNucleo::TIPO_MULTIPLE) {
                $f['excluyente'] = 0;
                $f['requiere_texto'] = 0;
            }
        }
        unset($f);
        if ($tipo === EncuestaNucleo::TIPO_ESCALA && count($valores) !== count(array_unique($valores))) {
            $errores[] = 'Los valores numéricos de la escala no pueden repetirse.';
        }

        return array_values(array_unique($errores));
    }

    /** @return array{origen: int, operador: string, opciones: int[]}|null */
    private function leerCondicion(array $post, PreguntasSatisfaccion $model, int $orden, array &$errores): ?array
    {
        $origen = (int) ($post['cond_origen'] ?? 0);
        if ($origen === 0) {
            return null;
        }
        $pregunta = PreguntasSatisfaccion::find()->with('opciones')->where([
            'id_pregunta' => $origen, 'version_encuesta' => PreguntasSatisfaccion::VERSION_ACTUAL,
        ])->one();
        $operador = (string) ($post['cond_operador'] ?? '');
        $ids = array_values(array_unique(array_map('intval', (array) ($post['cond_opciones'] ?? []))));

        if ($pregunta === null || $pregunta->esHistorica() || (!$model->isNewRecord && (int) $pregunta->id_pregunta === (int) $model->id_pregunta)) {
            $errores[] = 'La pregunta de origen de la condición no es válida.';

            return null;
        }
        if ((int) $pregunta->orden >= $orden) {
            $errores[] = 'La pregunta de origen debe estar antes (menor orden) que esta pregunta.';
        }
        if (!in_array($operador, EncuestaNucleo::OPERADORES, true)) {
            $errores[] = 'Selecciona el operador de la condición.';
        }
        $propias = array_map('intval', array_column($pregunta->opciones, 'id_opcion'));
        if ($ids === [] || array_diff($ids, $propias) !== []) {
            $errores[] = 'Selecciona al menos una opción válida para la condición.';
        }

        return ['origen' => $origen, 'operador' => $operador, 'opciones' => $ids];
    }

    /**
     * Guarda la pregunta y sus opciones. Con $reemplazar crea una pregunta nueva y desactiva la anterior
     * (cambio sustancial de significado: las respuestas históricas siguen ligadas a la original).
     *
     * @return array ruta de redirección
     */
    private function persistir(PreguntasSatisfaccion $model, array $datos, ?array $condicion, array $filas, bool $reemplazar): array
    {
        $transaccion = Yii::$app->db->beginTransaction();
        try {
            $categorias = $model->isNewRecord ? [] : $model->categorias;
            if ($reemplazar) {
                $model->updateAttributes(['estado' => 0]);
                $model = new PreguntasSatisfaccion(['version_encuesta' => PreguntasSatisfaccion::VERSION_ACTUAL]);
            }
            $esNueva = $model->isNewRecord;

            $model->pregunta = $datos['pregunta'];
            $model->obligatoria = $datos['obligatoria'];
            $model->orden = $datos['orden'];
            $model->estado = $datos['estado'];
            $model->condicion_origen_id = $condicion['origen'] ?? null;
            $model->condicion_operador = $condicion['operador'] ?? null;
            $model->condicion_opciones_json = $condicion !== null ? json_encode($condicion['opciones']) : null;
            if ($esNueva) {
                $model->tipo_respuesta = $datos['tipo_respuesta'];
                $model->clave = $this->claveUnica($datos['pregunta']);
                $model->categoria = ['escala' => 'calificacion', 'multiple' => 'problemas'][$datos['tipo_respuesta']] ?? 'seleccion';
                $model->escala_min = 1;
                $model->escala_max = 5;
            }
            if (!$model->save(false)) {
                throw new \RuntimeException('No se pudo guardar la pregunta.');
            }

            $mapaCategorias = null;
            if ($reemplazar) {
                $mapaCategorias = [];
                foreach ($categorias as $c) {
                    $copia = new CategoriasOpcionesSatisfaccion([
                        'id_pregunta' => $model->id_pregunta, 'clave' => $c->clave, 'nombre' => $c->nombre,
                        'icono' => $c->icono, 'orden' => $c->orden, 'estado' => $c->estado,
                    ]);
                    $copia->save(false);
                    $mapaCategorias[(int) $c->id_categoria] = (int) $copia->id_categoria;
                }
            }

            $this->sincronizarOpciones($model, $filas, $mapaCategorias);

            $transaccion->commit();

            // las preguntas de selección múltiple nuevas pasan a configurar sus categorías
            if ($esNueva && $datos['tipo_respuesta'] === EncuestaNucleo::TIPO_MULTIPLE && !$reemplazar) {
                return ['categorias', 'id' => $model->id_pregunta];
            }

            return ['preguntas'];
        } catch (\Throwable $e) {
            $transaccion->rollBack();
            throw $e;
        }
    }

    /** @param array<int,int>|null $mapaCategorias solo al clonar una pregunta */
    private function sincronizarOpciones(PreguntasSatisfaccion $model, array $filas, ?array $mapaCategorias): void
    {
        $existentes = $mapaCategorias === null
            ? OpcionesSatisfaccion::find()->where(['id_pregunta' => $model->id_pregunta])->indexBy('id_opcion')->all()
            : [];
        $claves = array_column($existentes, 'clave');
        $enviados = [];

        foreach ($filas as $i => $f) {
            $o = $mapaCategorias === null && $f['id'] !== 0 ? ($existentes[$f['id']] ?? null) : null;
            if ($o === null) {
                $o = new OpcionesSatisfaccion(['id_pregunta' => $model->id_pregunta]);
                $o->clave = $this->claveOpcion($f['texto'], $claves);
                $claves[] = $o->clave;
            }
            $o->texto = $f['texto'];
            $o->id_categoria = $mapaCategorias !== null ? ($mapaCategorias[(int) $f['id_categoria']] ?? null) : $f['id_categoria'];
            $o->valor = $f['valor'];
            $o->orden = $i + 1;
            $o->estado = $f['estado'];
            $o->excluyente = $f['excluyente'];
            $o->requiere_texto = $f['requiere_texto'];
            if (!$o->save()) {
                throw new \RuntimeException('Opción inválida: ' . json_encode($o->errors));
            }
            $enviados[] = (int) $o->id_opcion;
        }

        // las opciones quitadas se eliminan solo si nunca se usaron; si no, se desactivan para conservar el histórico
        foreach ($existentes as $idOpcion => $o) {
            if (in_array((int) $idOpcion, $enviados, true)) {
                continue;
            }
            $enUso = $o->tieneRespuestas() || PreguntasSatisfaccion::find()->where(['like', 'condicion_opciones_json', (string) $idOpcion])->exists();
            if ($enUso) {
                $o->updateAttributes(['estado' => 0]);
            } else {
                $o->delete();
            }
        }
    }

    private function claveUnica(string $texto): string
    {
        $base = substr(Inflector::slug($texto, '_') ?: 'pregunta', 0, 50);
        $clave = $base;
        for ($i = 2; PreguntasSatisfaccion::find()->where(['clave' => $clave])->exists(); $i++) {
            $clave = $base . '_' . $i;
        }

        return $clave;
    }

    /** @param string[] $usadas */
    private function claveOpcion(string $texto, array $usadas): string
    {
        $base = substr(Inflector::slug($texto, '_') ?: 'opcion', 0, 50);
        $clave = $base;
        for ($i = 2; in_array($clave, $usadas, true); $i++) {
            $clave = $base . '_' . $i;
        }

        return $clave;
    }

    // ---------------------------------------------------------------- categorías de opciones

    public function actionCategorias(int $id): string
    {
        $this->requerirV2();

        return $this->render('categorias', ['pregunta' => $this->findVigente($id)]);
    }

    public function actionGuardarCategoria(int $id): Response
    {
        $this->requerirV2();
        $pregunta = $this->findVigente($id);
        $post = $this->request->post();
        $idCategoria = (int) ($post['id_categoria'] ?? 0);

        $categoria = $idCategoria > 0
            ? CategoriasOpcionesSatisfaccion::findOne(['id_categoria' => $idCategoria, 'id_pregunta' => $pregunta->id_pregunta])
            : new CategoriasOpcionesSatisfaccion(['id_pregunta' => $pregunta->id_pregunta]);
        if ($categoria === null) {
            throw new NotFoundHttpException('La categoría solicitada no existe.');
        }
        $categoria->nombre = (string) ($post['nombre'] ?? '');
        $categoria->icono = trim((string) ($post['icono'] ?? '')) ?: null;
        $categoria->orden = (int) ($post['orden'] ?? 0) ?: (int) CategoriasOpcionesSatisfaccion::find()->where(['id_pregunta' => $pregunta->id_pregunta])->max('orden') + 1;
        if ($categoria->isNewRecord) {
            $base = substr(Inflector::slug($categoria->nombre, '_') ?: 'categoria', 0, 50);
            $clave = $base;
            for ($i = 2; CategoriasOpcionesSatisfaccion::find()->where(['id_pregunta' => $pregunta->id_pregunta, 'clave' => $clave])->exists(); $i++) {
                $clave = $base . '_' . $i;
            }
            $categoria->clave = $clave;
        }

        if ($categoria->save()) {
            Yii::$app->session->setFlash('success', 'Categoría guardada.');
        } else {
            Yii::$app->session->setFlash('error', implode(' ', $categoria->getFirstErrors()));
        }

        return $this->redirect(['categorias', 'id' => $pregunta->id_pregunta]);
    }

    public function actionAlternarCategoria(int $id): Response
    {
        $this->requerirV2();
        $categoria = CategoriasOpcionesSatisfaccion::findOne($id);
        if ($categoria === null) {
            throw new NotFoundHttpException('La categoría solicitada no existe.');
        }
        $categoria->updateAttributes(['estado' => (int) $categoria->estado === 1 ? 0 : 1]);

        return $this->redirect(['categorias', 'id' => $categoria->id_pregunta]);
    }

    // ---------------------------------------------------------------- encuesta anterior (sin migrar)

    private function editarClasica(PreguntasSatisfaccion $model): Response|string
    {
        if ($this->request->isPost) {
            $attributes = $this->request->post($model->formName(), []);
            if (!is_array($attributes)) {
                $attributes = [];
            }
            unset($attributes['id_pregunta'], $attributes['categoria'], $attributes['opciones_json'], $attributes['escala_min'], $attributes['escala_max']);
            $model->load([$model->formName() => $attributes]);

            $opcionesArr = json_decode((string) $this->request->post('opciones_json', '[]'), true);

            if (!is_array($opcionesArr) || count($opcionesArr) < 2) {
                $model->addError('opciones_json', 'Agrega al menos dos opciones.');
            } else {
                $opcionesFinales = [];
                $i = 1;
                foreach ($opcionesArr as $fila) {
                    $texto = trim((string) ($fila['texto'] ?? ''));
                    if ($texto === '') {
                        continue;
                    }
                    $opcionesFinales[(string) $i] = $texto;
                    $i++;
                }
                if (count($opcionesFinales) < 2) {
                    $model->addError('opciones_json', 'Agrega al menos dos opciones válidas.');
                } else {
                    $model->opciones_json = json_encode($opcionesFinales, JSON_UNESCAPED_UNICODE);
                    $model->escala_min = 1;
                    $model->escala_max = count($opcionesFinales);
                }
            }

            if (!$model->hasErrors() && $model->save(false)) {
                Yii::$app->session->setFlash('success', 'La pregunta se actualizó correctamente.');

                return $this->redirect(['preguntas']);
            }
        }

        return $this->render('editar-pregunta', ['model' => $model]);
    }
}
