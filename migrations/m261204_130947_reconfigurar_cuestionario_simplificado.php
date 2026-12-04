<?php

use yii\db\Migration;
use yii\db\Query;

/**
 * Reconfigura el cuestionario de Servicio Social con 14 preguntas claras
 * (13 regulares + 1 de control) adaptadas de la versión original y de la
 * versión granular de 24 preguntas.
 *
 * - Conserva el catálogo de daños (categorias_dano + tipos_dano) tal como está.
 * - Conserva la pregunta de control (clave_funcion = 'control_danos_especiales')
 *   que activa el formulario especial de daños.
 * - Reutiliza tipos_reporte existentes cuando el nombre normalizado coincide
 *   (evita duplicados); crea los que falten.
 * - Desactiva (estado=0) las preguntas y tipos que no pertenecen a esta
 *   configuración, preservando las respuestas históricas.
 * - No es reversible.
 */
class m261204_130947_reconfigurar_cuestionario_simplificado extends Migration
{
    private const CLAVE_CONTROL = 'control_danos_especiales';
    private const INTENDENCIA = 'intendencia';
    private const RECURSOS = 'recursos_materiales';
    private const PRIORIDADES = ['urgente', 'alta', 'normal', 'baja'];
    private const AREAS = [self::INTENDENCIA, self::RECURSOS];
    private const ETIQUETAS_AREA = [self::INTENDENCIA => 'Intendencia', self::RECURSOS => 'Recursos Materiales'];

    private array $resumen = [
        'preguntas_reutilizadas' => 0, 'preguntas_nuevas' => 0, 'preguntas_desactivadas' => 0,
        'tipos_reporte_reutilizados' => 0, 'tipos_reporte_nuevos' => 0,
    ];

    public function safeUp()
    {
        $this->exigirEsquema();

        $secciones = $this->cargarSecciones();
        $tipos = $this->configurarTiposReporte();
        $this->configurarPreguntas($secciones, $tipos);
        $this->validar();

        foreach ($this->resumen as $clave => $valor) {
            echo "    > $clave: $valor\n";
        }
    }

    public function down()
    {
        echo "reconfigurar_cuestionario_simplificado no es reversible: revertirla podría\n"
            . "eliminar preguntas con respuestas históricas. Administrar desde la interfaz.\n";
        return false;
    }

    // ===== definición de la configuración =====

    /**
     * Tipos de reporte que necesitan las 14 preguntas.
     * Formato: nombre => [área, prioridad, categoría].
     *
     * @return array<string, array{0:string,1:string,2:string}>
     */
    private function definicionTiposReporte(): array
    {
        $i = self::INTENDENCIA;
        $r = self::RECURSOS;

        return [
            // limpieza (intendencia)
            'Piso sucio'                    => [$i, 'normal', 'limpieza'],
            'Piso mojado o inseguro'        => [$i, 'alta',   'limpieza'],
            'Inodoros y mingitorios sucios' => [$i, 'normal', 'limpieza'],
            'Lavabos y espejos sucios'      => [$i, 'normal', 'limpieza'],
            'Malos olores'                  => [$i, 'normal', 'limpieza'],
            'Basurero lleno'                => [$i, 'normal', 'limpieza'],
            // suministros (intendencia)
            'Falta de papel higiénico'      => [$i, 'alta',   'suministros'],
            'Falta de jabón'                => [$i, 'alta',   'suministros'],
            'Falta de toallas de papel'     => [$i, 'normal', 'suministros'],
            // mantenimiento (recursos materiales)
            'Sanitario fuera de servicio'   => [$r, 'alta',   'mantenimiento'],
            'Dispensador dañado'            => [$r, 'normal', 'mantenimiento'],
            'Llave o lavabo dañado'         => [$r, 'alta',   'mantenimiento'],
            'Fuga de agua'                  => [$r, 'alta',   'mantenimiento'],
            'Obstrucción del WC'            => [$r, 'alta',   'mantenimiento'],
            'Puerta o cerrojo dañado'       => [$r, 'normal', 'mantenimiento'],
        ];
    }

    /**
     * Equivalencias con tipos existentes para evitar duplicados.
     * Nombre nuevo normalizado => [nombres existentes normalizados].
     */
    private function equivalenciasTiposReporte(): array
    {
        return [
            'falta de jabon'             => ['falta de jabon antibacterial'],
            'falta de toallas de papel'  => ['falta de papel de manos', 'falta de toallas'],
            'malos olores'               => ['mal olor'],
            'falta de papel higienico'   => ['falta de papel sanitario'],
        ];
    }

    /**
     * 13 preguntas regulares. La pregunta 14 (control) se maneja aparte en
     * configurarControl(). Las opciones favorables / «No aplica» no llevan trigger.
     *
     * @return array<int, array{seccion:string, pregunta:string, opciones:string[], reportes:array<string,string>}>
     */
    private function definicionPreguntas(): array
    {
        return [
            [
                'seccion' => 'limpieza',
                'pregunta' => '¿El piso del sanitario se encuentra limpio y en condiciones seguras?',
                'opciones' => ['Limpio', 'Sucio', 'Mojado o resbaladizo'],
                'reportes' => [
                    'Sucio'                 => 'Piso sucio',
                    'Mojado o resbaladizo'  => 'Piso mojado o inseguro',
                ],
            ],
            [
                'seccion' => 'limpieza',
                'pregunta' => '¿Los inodoros y mingitorios se encuentran limpios?',
                'opciones' => ['Limpios', 'Sucios', 'Fuera de servicio'],
                'reportes' => [
                    'Sucios'            => 'Inodoros y mingitorios sucios',
                    'Fuera de servicio' => 'Sanitario fuera de servicio',
                ],
            ],
            [
                'seccion' => 'limpieza',
                'pregunta' => '¿Los lavabos y espejos se encuentran limpios?',
                'opciones' => ['Sí', 'No'],
                'reportes' => ['No' => 'Lavabos y espejos sucios'],
            ],
            [
                'seccion' => 'limpieza',
                'pregunta' => '¿El sanitario presenta malos olores?',
                'opciones' => ['No', 'Sí, olor moderado', 'Sí, olor fuerte'],
                'reportes' => [
                    'Sí, olor moderado' => 'Malos olores',
                    'Sí, olor fuerte'   => 'Malos olores',
                ],
            ],
            [
                'seccion' => 'limpieza',
                'pregunta' => '¿Los botes de basura se encuentran en condiciones adecuadas?',
                'opciones' => ['Vacíos o con capacidad disponible', 'Llenos', 'Desbordados'],
                'reportes' => [
                    'Llenos'      => 'Basurero lleno',
                    'Desbordados' => 'Basurero lleno',
                ],
            ],
            [
                'seccion' => 'abastecimiento',
                'pregunta' => '¿Hay papel higiénico disponible?',
                'opciones' => ['Sí', 'No', 'No aplica'],
                'reportes' => ['No' => 'Falta de papel higiénico'],
            ],
            [
                'seccion' => 'abastecimiento',
                'pregunta' => '¿Hay jabón disponible para el lavado de manos?',
                'opciones' => ['Sí', 'No', 'No aplica'],
                'reportes' => ['No' => 'Falta de jabón'],
            ],
            [
                'seccion' => 'abastecimiento',
                'pregunta' => '¿Hay toallas de papel o algún medio para secarse las manos?',
                'opciones' => ['Sí', 'No', 'No aplica'],
                'reportes' => ['No' => 'Falta de toallas de papel'],
            ],
            [
                'seccion' => 'abastecimiento',
                'pregunta' => '¿Los dispensadores de materiales funcionan correctamente?',
                'opciones' => ['Sí', 'No', 'No aplica'],
                'reportes' => ['No' => 'Dispensador dañado'],
            ],
            [
                'seccion' => 'mantenimiento',
                'pregunta' => '¿Los lavabos y las llaves de agua funcionan correctamente?',
                'opciones' => ['Sí', 'No', 'No aplica'],
                'reportes' => ['No' => 'Llave o lavabo dañado'],
            ],
            [
                'seccion' => 'mantenimiento',
                'pregunta' => '¿Se observan fugas de agua en tuberías, llaves o sanitarios?',
                'opciones' => ['No', 'Sí'],
                'reportes' => ['Sí' => 'Fuga de agua'],
            ],
            [
                'seccion' => 'mantenimiento',
                'pregunta' => '¿Se observan obstrucciones en inodoros, mingitorios o desagües?',
                'opciones' => ['No', 'Sí'],
                'reportes' => ['Sí' => 'Obstrucción del WC'],
            ],
            [
                'seccion' => 'mantenimiento',
                'pregunta' => '¿Las puertas, cerraduras y accesorios se encuentran en buen estado?',
                'opciones' => ['Sí', 'No', 'No aplica'],
                'reportes' => ['No' => 'Puerta o cerrojo dañado'],
            ],
        ];
    }

    private function textoControl(): string
    {
        return '¿Existe algún otro daño o situación que requiera mantenimiento?';
    }

    // ===== ejecución =====

    private function exigirEsquema(): void
    {
        $requisitos = [
            'secciones_verificacion'  => ['id_seccion', 'clave'],
            'preguntas_verificacion'  => ['id_pregunta', 'pregunta', 'id_seccion', 'clave_funcion',
                'opciones_json', 'respuestas_reporte_json', 'respuestas_especial_json',
                'orden', 'obligatoria', 'estado', 'categoria'],
            'tipos_reporte'           => ['id_tipo_reporte', 'nombre', 'categoria', 'prioridad',
                'estado', 'area_responsable'],
            'categorias_dano'         => ['id_categoria_dano', 'nombre', 'orden', 'estado'],
            'tipos_dano'              => ['id_tipo_dano', 'nombre', 'prioridad_default', 'estado',
                'id_tipo_reporte', 'id_categoria_dano', 'orden'],
        ];
        foreach ($requisitos as $tabla => $columnas) {
            $schema = $this->db->getTableSchema('{{%' . $tabla . '}}', true);
            if ($schema === null) {
                throw new \RuntimeException("Falta la tabla $tabla: corre primero m261201_000001.");
            }
            foreach ($columnas as $columna) {
                if ($schema->getColumn($columna) === null) {
                    throw new \RuntimeException("Falta la columna $tabla.$columna: corre primero m261201_000001.");
                }
            }
        }
    }

    /** @return array<string, int> */
    private function cargarSecciones(): array
    {
        $secciones = [];
        foreach ((new Query())->select(['id_seccion', 'clave'])
                     ->from('{{%secciones_verificacion}}')->all($this->db) as $s) {
            $secciones[$s['clave']] = (int) $s['id_seccion'];
        }
        foreach (['limpieza', 'abastecimiento', 'mantenimiento'] as $clave) {
            if (!isset($secciones[$clave])) {
                throw new \RuntimeException("No existe la sección '$clave'.");
            }
        }
        return $secciones;
    }

    /** @return array<string, int> nombre => id_tipo_reporte */
    private function configurarTiposReporte(): array
    {
        $existentes = (new Query())->from('{{%tipos_reporte}}')
            ->orderBy(['estado' => SORT_DESC, 'id_tipo_reporte' => SORT_ASC])->all($this->db);
        $equivalencias = $this->equivalenciasTiposReporte();
        $ids = [];
        foreach ($this->definicionTiposReporte() as $nombre => [$area, $prioridad, $categoria]) {
            $alias = $equivalencias[$this->normalizar($nombre)] ?? [];
            $ids[$nombre] = $this->obtenerTipoReporte($existentes, $nombre, $area, $prioridad, $categoria, $alias);
        }
        return $ids;
    }

    /**
     * @param string[] $alias
     */
    private function obtenerTipoReporte(array &$existentes, string $nombre, string $area,
        string $prioridad, string $categoria, array $alias): int
    {
        $claves = array_merge([$this->normalizar($nombre)], $alias);
        foreach ($existentes as $i => $fila) {
            if (!in_array($this->normalizar((string) $fila['nombre']), $claves, true)
                || ($fila['area_responsable'] ?: self::INTENDENCIA) !== $area) {
                continue;
            }
            $id = (int) $fila['id_tipo_reporte'];
            $cambios = [];
            if ((int) $fila['estado'] !== 1) {
                $cambios['estado'] = 1;
            }
            if ($fila['prioridad'] !== $prioridad) {
                if (!empty($fila['prioridad'])) {
                    $this->db->createCommand(
                        "UPDATE {{%reportes}} SET prioridad = :p WHERE id_tipo_reporte = :id AND (prioridad IS NULL OR prioridad = '')",
                        [':p' => $fila['prioridad'], ':id' => $id]
                    )->execute();
                }
                $cambios['prioridad'] = $prioridad;
            }
            if ($cambios !== []) {
                $this->db->createCommand()->update('{{%tipos_reporte}}', $cambios,
                    ['id_tipo_reporte' => $id])->execute();
            }
            $this->resumen['tipos_reporte_reutilizados']++;
            return $id;
        }

        $id = $this->insertar('tipos_reporte', [
            'nombre'           => $nombre,
            'categoria'        => $categoria,
            'prioridad'        => $prioridad,
            'estado'           => 1,
            'area_responsable' => $area,
        ]);
        $existentes[] = [
            'id_tipo_reporte'  => $id,
            'nombre'           => $nombre,
            'categoria'        => $categoria,
            'prioridad'        => $prioridad,
            'estado'           => 1,
            'area_responsable' => $area,
        ];
        $this->resumen['tipos_reporte_nuevos']++;
        return $id;
    }

    /**
     * @param array<string, int> $secciones
     * @param array<string, int> $tipos
     */
    private function configurarPreguntas(array $secciones, array $tipos): void
    {
        // 1. asegurar que exista la pregunta de control
        $control = (new Query())->from('{{%preguntas_verificacion}}')
            ->where(['clave_funcion' => self::CLAVE_CONTROL])->one($this->db);

        $existentes = (new Query())->from('{{%preguntas_verificacion}}')
            ->where(['or', ['clave_funcion' => null], ['<>', 'clave_funcion', self::CLAVE_CONTROL]])
            ->orderBy(['estado' => SORT_DESC, 'id_pregunta' => SORT_ASC])->all($this->db);

        $usadas = [];
        if ($control !== false) {
            $usadas[] = (int) $control['id_pregunta'];
        }
        $orden = 0;

        foreach ($this->definicionPreguntas() as $def) {
            $orden++;
            $previa = $this->buscarPreguntaEquivalente($existentes, $def['pregunta'], $def['opciones'], $usadas);

            $mapa = [];
            if ($previa !== null) {
                $mapa = $this->mapearOpciones($previa['opciones'], $def['opciones']);
            } else {
                foreach ($def['opciones'] as $i => $texto) {
                    $mapa[(string) ($i + 1)] = $texto;
                }
            }

            $disparadores = [];
            foreach ($def['reportes'] as $opcion => $nombreTipo) {
                $clave = array_search($opcion, $mapa, true);
                if ($clave === false) {
                    throw new \RuntimeException("La opción «$opcion» no existe en: {$def['pregunta']}");
                }
                $disparadores[(string) $clave][] = $tipos[$nombreTipo];
            }

            $datos = [
                'pregunta'                 => $def['pregunta'],
                'categoria'                => $def['seccion'],
                'id_seccion'               => $secciones[$def['seccion']],
                'opciones_json'            => json_encode((object) $mapa, JSON_UNESCAPED_UNICODE),
                'respuestas_reporte_json'  => $disparadores === [] ? '[]' : json_encode((object) $disparadores, JSON_UNESCAPED_UNICODE),
                'respuestas_especial_json' => null,
                'orden'                    => $orden,
                'obligatoria'              => 1,
                'estado'                   => 1,
            ];

            if ($previa !== null) {
                $this->db->createCommand()->update('{{%preguntas_verificacion}}', $datos,
                    ['id_pregunta' => $previa['id']])->execute();
                $usadas[] = $previa['id'];
                $this->resumen['preguntas_reutilizadas']++;
            } else {
                $usadas[] = $this->insertar('preguntas_verificacion', $datos);
                $this->resumen['preguntas_nuevas']++;
            }
        }

        $this->configurarControl($control, $secciones['mantenimiento'], ++$orden);
        if ($control !== false) {
            // el id ya estaba en $usadas
        } else {
            // la control se creó dentro de configurarControl; recuperar su id
            $controlNuevo = (new Query())->select('id_pregunta')->from('{{%preguntas_verificacion}}')
                ->where(['clave_funcion' => self::CLAVE_CONTROL])->scalar($this->db);
            if ($controlNuevo) {
                $usadas[] = (int) $controlNuevo;
            }
        }

        $this->resumen['preguntas_desactivadas'] = (int) $this->db->createCommand()->update(
            '{{%preguntas_verificacion}}',
            ['estado' => 0],
            ['and', ['estado' => 1], ['not in', 'id_pregunta', $usadas]]
        )->execute();
    }

    private function configurarControl($control, int $idSeccion, int $orden): void
    {
        $datos = [
            'pregunta'                 => $this->textoControl(),
            'categoria'                => 'mantenimiento',
            'id_seccion'               => $idSeccion,
            'opciones_json'            => json_encode((object) ['1' => 'No', '2' => 'Sí'], JSON_UNESCAPED_UNICODE),
            'respuestas_reporte_json'  => '[]',
            'respuestas_especial_json' => json_encode(['2']), // opción "Sí" activa el formulario especial
            'orden'                    => $orden,
            'obligatoria'              => 1,
            'estado'                   => 1,
        ];

        if ($control !== false) {
            $this->db->createCommand()->update('{{%preguntas_verificacion}}', $datos,
                ['id_pregunta' => (int) $control['id_pregunta']])->execute();
            $this->resumen['preguntas_reutilizadas']++;
        } else {
            $datos['clave_funcion'] = self::CLAVE_CONTROL;
            $this->insertar('preguntas_verificacion', $datos);
            $this->resumen['preguntas_nuevas']++;
        }
    }

    /**
     * @param array<int, array<string, mixed>> $existentes
     * @param string[] $opcionesNuevas
     * @param int[] $usadas
     * @return array{id:int, opciones:array<string,string>}|null
     */
    private function buscarPreguntaEquivalente(array $existentes, string $texto, array $opcionesNuevas, array $usadas): ?array
    {
        $clave = $this->normalizar($texto);
        $nuevas = array_map(fn ($t) => $this->normalizar($t), $opcionesNuevas);
        foreach ($existentes as $fila) {
            $id = (int) $fila['id_pregunta'];
            if (in_array($id, $usadas, true) || $this->normalizar((string) $fila['pregunta']) !== $clave) {
                continue;
            }
            $opciones = json_decode((string) $fila['opciones_json'], true);
            if (!is_array($opciones) || $opciones === []) {
                continue;
            }
            $equivalente = true;
            foreach ($opciones as $textoAnterior) {
                if (!in_array($this->normalizar((string) $textoAnterior), $nuevas, true)) {
                    $equivalente = false;
                    break;
                }
            }
            if ($equivalente) {
                return ['id' => $id, 'opciones' => array_map('strval', $opciones)];
            }
        }
        return null;
    }

    /**
     * @param array<string,string> $anteriores
     * @param string[] $nuevas
     * @return array<string,string>
     */
    private function mapearOpciones(array $anteriores, array $nuevas): array
    {
        $porTexto = [];
        foreach ($anteriores as $clave => $texto) {
            $porTexto[$this->normalizar($texto)] = (string) $clave;
        }
        $numericas = array_filter(array_keys($anteriores), 'is_numeric');
        $siguiente = $numericas === [] ? 1 : (int) max($numericas) + 1;
        $mapa = [];
        foreach ($nuevas as $texto) {
            $clave = $porTexto[$this->normalizar($texto)] ?? (string) $siguiente++;
            $mapa[$clave] = $texto;
        }
        return $mapa;
    }

    private function validar(): void
    {
        $db = $this->db;
        $esperadas = count($this->definicionPreguntas()) + 1; // + control

        $activas = (int) (new Query())->from('{{%preguntas_verificacion}}')->where(['estado' => 1])->count('*', $db);
        if ($activas !== $esperadas) {
            throw new \RuntimeException("Se esperaban $esperadas preguntas activas y hay $activas.");
        }

        $controles = (int) (new Query())->from('{{%preguntas_verificacion}}')
            ->where(['clave_funcion' => self::CLAVE_CONTROL, 'estado' => 1])->count('*', $db);
        if ($controles !== 1) {
            throw new \RuntimeException('Debe existir una sola pregunta de control activa.');
        }

        $maxNormal = (int) (new Query())->from('{{%preguntas_verificacion}}')->where(['estado' => 1])
            ->andWhere(['or', ['clave_funcion' => null], ['<>', 'clave_funcion', self::CLAVE_CONTROL]])->max('orden', $db);
        $ordenControl = (int) (new Query())->select('orden')->from('{{%preguntas_verificacion}}')
            ->where(['clave_funcion' => self::CLAVE_CONTROL])->scalar($db);
        if ($ordenControl <= $maxNormal) {
            throw new \RuntimeException('La pregunta de control debe quedar al final.');
        }

        if ((int) (new Query())->from('{{%preguntas_verificacion}}')
                ->where(['estado' => 1, 'id_seccion' => null])->count('*', $db) > 0) {
            throw new \RuntimeException('Hay preguntas activas sin sección.');
        }

        foreach ((new Query())->from('{{%preguntas_verificacion}}')->where(['estado' => 1])->all($db) as $p) {
            $opciones = json_decode((string) $p['opciones_json'], true);
            $triggers = json_decode((string) $p['respuestas_reporte_json'], true);
            $especiales = $p['respuestas_especial_json'] === null
                ? [] : json_decode((string) $p['respuestas_especial_json'], true);
            if (!is_array($opciones) || !is_array($triggers) || !is_array($especiales)) {
                throw new \RuntimeException("JSON inválido en la pregunta #{$p['id_pregunta']}.");
            }
            foreach ($opciones as $clave => $texto) {
                $n = $this->normalizar((string) $texto);
                if ($n === 'no aplica' || $n === 'no se pudo verificar') {
                    if (array_key_exists((string) $clave, $triggers)
                        || in_array((string) $clave, array_map('strval', $especiales), true)) {
                        throw new \RuntimeException("«$texto» no debe generar reportes (pregunta #{$p['id_pregunta']}).");
                    }
                }
            }
            if ($p['clave_funcion'] !== self::CLAVE_CONTROL && $especiales !== []) {
                throw new \RuntimeException("La pregunta #{$p['id_pregunta']} no debe activar el formulario especial.");
            }
            foreach ($triggers as $clave => $lista) {
                if (!array_key_exists((string) $clave, $opciones)) {
                    throw new \RuntimeException("Trigger con opción inexistente en la pregunta #{$p['id_pregunta']}.");
                }
                foreach ((array) $lista as $ref) {
                    $tipo = (new Query())->from('{{%tipos_reporte}}')
                        ->where(['id_tipo_reporte' => $ref, 'estado' => 1])->one($db);
                    if ($tipo === false) {
                        throw new \RuntimeException("Trigger inválido en la pregunta #{$p['id_pregunta']}.");
                    }
                    if (!in_array($tipo['area_responsable'], self::AREAS, true)
                        || !in_array($tipo['prioridad'], self::PRIORIDADES, true)) {
                        throw new \RuntimeException("Valores no admitidos en el tipo de reporte #{$ref}.");
                    }
                }
            }
        }

        // verificar que el catálogo de daños sigue intacto (9 categorías, 27 tipos)
        $categorias = (int) (new Query())->from('{{%categorias_dano}}')->where(['estado' => 1])->count('*', $db);
        if ($categorias !== 9) {
            throw new \RuntimeException("El catálogo de categorías de daño debe tener 9 activas y tiene $categorias.");
        }
        $danos = (int) (new Query())->from('{{%tipos_dano}}')->where(['estado' => 1])->count('*', $db);
        if ($danos !== 27) {
            throw new \RuntimeException("El catálogo de daños debe tener 27 activos y tiene $danos.");
        }
    }

    // ===== utilidades =====

    private function normalizar(string $texto): string
    {
        $texto = mb_strtolower(trim($texto), 'UTF-8');
        $texto = strtr($texto, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ü' => 'u', 'ñ' => 'n',
        ]);
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $texto));
    }

    private function insertar(string $tabla, array $datos): int
    {
        $schema = $this->db->getTableSchema('{{%' . $tabla . '}}', true);
        foreach ($schema->columns as $columna) {
            if (array_key_exists($columna->name, $datos)
                || $columna->autoIncrement
                || $columna->allowNull
                || $columna->defaultValue !== null) {
                continue;
            }
            throw new \RuntimeException("La tabla $tabla exige un valor para {$columna->name}.");
        }
        $this->db->createCommand()->insert('{{%' . $tabla . '}}', $datos)->execute();
        return (int) $this->db->getLastInsertID();
    }
}