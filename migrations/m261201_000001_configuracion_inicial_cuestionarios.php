<?php

use yii\db\Migration;
use yii\db\Query;

/**
 * Configuración inicial (una sola vez) de los cuestionarios de Servicio Social:
 *  - cuestionario general: 24 preguntas activas (23 ordinarias + la pregunta de control existente)
 *  - disparadores de reportes por identificador de tipo de reporte
 *  - catálogo de daños especiales: 9 categorías y 27 tipos
 *
 * Solo modifica datos y no elimina registros: las preguntas y tipos que no forman parte de la
 * configuración inicial se desactivan (estado = 0) conservando sus referencias históricas.
 * Una pregunta, tipo de daño o tipo de reporte existente se reutiliza únicamente si su nombre
 * equivale exactamente (sin acentos, mayúsculas ni puntuación) o figura en una lista explícita de
 * equivalencias, y si no cambia el significado de sus respuestas anteriores.
 * Nunca se cambia el área responsable de un tipo de reporte existente.
 * No es reversible: down() no elimina nada.
 */
class m261201_000001_configuracion_inicial_cuestionarios extends Migration
{
    private const CLAVE_CONTROL = 'control_danos_especiales';
    private const INTENDENCIA = 'intendencia';
    private const RECURSOS = 'recursos_materiales';
    private const PRIORIDADES = ['urgente', 'alta', 'normal', 'baja'];
    private const AREAS = [self::INTENDENCIA, self::RECURSOS];
    private const ETIQUETAS_AREA = [self::INTENDENCIA => 'Intendencia', self::RECURSOS => 'Recursos Materiales'];

    /** @var array<string, int> */
    private array $resumen = [
        'preguntas_reutilizadas' => 0, 'preguntas_nuevas' => 0, 'preguntas_desactivadas' => 0,
        'danos_reutilizados' => 0, 'danos_nuevos' => 0, 'danos_desactivados' => 0,
        'categorias_reutilizadas' => 0, 'categorias_nuevas' => 0,
        'tipos_reporte_reutilizados' => 0, 'tipos_reporte_nuevos' => 0,
    ];
    /** @var int[] */
    private array $idsCategorias = [];
    /** @var int[] */
    private array $idsDanos = [];

    public function safeUp()
    {
        $this->exigirEsquema();

        $secciones = $this->cargarSecciones();
        $tipos = $this->configurarTiposReporte();
        $this->configurarPreguntas($secciones, $tipos);
        $this->configurarDanos();
        $this->validar($tipos);

        foreach ($this->resumen as $clave => $valor) {
            echo "    > $clave: $valor\n";
        }
    }

    public function down()
    {
        echo "m261201_000001_configuracion_inicial_cuestionarios no es reversible: revertirla podría eliminar\n"
            . "preguntas, categorías o tipos con información asociada. Los registros se administran desde la interfaz.\n";

        return false;
    }

    // ===== definición de la configuración inicial =====

    /** @return array<string, array{0:string,1:string,2:string}> nombre => [área, prioridad, categoría] */
    private function definicionTiposReporte(): array
    {
        $i = self::INTENDENCIA;
        $r = self::RECURSOS;

        return [
            'Piso sucio' => [$i, 'normal', 'limpieza'],
            'Piso mojado o inseguro' => [$i, 'alta', 'limpieza'],
            'Inodoros sucios' => [$i, 'normal', 'limpieza'],
            'Mingitorios sucios' => [$i, 'normal', 'limpieza'],
            'Lavabos sucios' => [$i, 'normal', 'limpieza'],
            'Espejos sucios' => [$i, 'normal', 'limpieza'],
            'Puertas sucias' => [$i, 'normal', 'limpieza'],
            'Paredes sucias' => [$i, 'normal', 'limpieza'],
            'Mamparas sucias' => [$i, 'normal', 'limpieza'],
            'Papeleras de cubículos que requieren atención' => [$i, 'normal', 'limpieza'],
            'Papeleras de papel de manos que requieren atención' => [$i, 'normal', 'limpieza'],
            'Papeleras sucias' => [$i, 'normal', 'limpieza'],
            'Malos olores' => [$i, 'normal', 'limpieza'],
            'Sanitización no realizada' => [$i, 'normal', 'limpieza'],
            'Falta de papel higiénico' => [$i, 'alta', 'suministros'],
            'Falta de papel de manos' => [$i, 'normal', 'suministros'],
            'Falta de jabón antibacterial' => [$i, 'alta', 'suministros'],
            'Falta de gel antibacterial' => [$i, 'normal', 'suministros'],
            'Inodoros fuera de servicio' => [$r, 'alta', 'mantenimiento'],
            'Mingitorios fuera de servicio' => [$r, 'alta', 'mantenimiento'],
            'Obstrucción en inodoros, mingitorios o desagües' => [$r, 'alta', 'mantenimiento'],
            'Falta de suministro de agua' => [$r, 'alta', 'mantenimiento'],
            'Iluminación deficiente' => [$r, 'alta', 'mantenimiento'],
        ];
    }

    /** Tipos de reporte existentes con el mismo significado (nombre normalizado => equivalentes normalizados). */
    private function equivalenciasTiposReporte(): array
    {
        return [
            'malos olores' => ['mal olor'],
            'falta de papel higienico' => ['falta de papel sanitario'],
            'falta de papel de manos' => ['falta de toallas de papel'],
        ];
    }

    /**
     * Cada pregunta: sección, texto, opciones (en orden), reportes [opción => tipo de reporte].
     * Las respuestas favorables, «No aplica» y «No se pudo verificar» no figuran en reportes.
     * La pregunta de control se procesa aparte.
     *
     * @return array<int, array{seccion:string,pregunta:string,opciones:string[],reportes:array<string,string>}>
     */
    private function definicionPreguntas(): array
    {
        $limpioSucio = ['Limpio', 'Sucio'];
        $siNo = ['Sí', 'No'];
        $siNoNa = ['Sí', 'No', 'No aplica'];
        $grupo4 = ['Todos', 'Algunos', 'Ninguno', 'No aplica'];
        $grupo3 = ['Todos', 'Algunos', 'Ninguno'];
        $papeleras = ['Todas', 'Algunas llenas', 'Desbordadas', 'No aplica'];
        $papel = ['En todos', 'En algunos', 'En ninguno', 'No aplica'];
        $agua = ['En todos', 'En algunos', 'En ninguno'];
        $parcial = ['Algunos', 'Ninguno'];

        $p = static fn (string $s, string $t, array $o, array $r) => [
            'seccion' => $s, 'pregunta' => $t, 'opciones' => $o, 'reportes' => $r,
        ];
        $para = static fn (array $opciones, string $tipo): array => array_fill_keys($opciones, $tipo);

        return [
            $p('limpieza', '¿El piso se encuentra limpio y libre de basura?', $limpioSucio, ['Sucio' => 'Piso sucio']),
            $p('limpieza', '¿El piso se encuentra seco y en condiciones seguras?', $siNo, ['No' => 'Piso mojado o inseguro']),
            $p('limpieza', '¿Los inodoros se encuentran limpios?', $grupo4, $para($parcial, 'Inodoros sucios')),
            $p('limpieza', '¿Los mingitorios se encuentran limpios?', $grupo4, $para($parcial, 'Mingitorios sucios')),
            $p('limpieza', '¿Los lavabos se encuentran limpios?', $grupo3, $para($parcial, 'Lavabos sucios')),
            $p('limpieza', '¿Los espejos se encuentran limpios?', $grupo4, $para($parcial, 'Espejos sucios')),
            $p('limpieza', '¿Las puertas se encuentran libres de suciedad?', $siNo, ['No' => 'Puertas sucias']),
            $p('limpieza', '¿Las paredes se encuentran limpias?', $siNo, ['No' => 'Paredes sucias']),
            $p('limpieza', '¿Las mamparas de los cubículos se encuentran limpias?', $siNoNa, ['No' => 'Mamparas sucias']),
            $p('limpieza', '¿Las papeleras de los cubículos tienen capacidad disponible?', $papeleras,
                $para(['Algunas llenas', 'Desbordadas'], 'Papeleras de cubículos que requieren atención')),
            $p('limpieza', '¿Las papeleras de papel de manos tienen capacidad disponible?', $papeleras,
                $para(['Algunas llenas', 'Desbordadas'], 'Papeleras de papel de manos que requieren atención')),
            $p('limpieza', '¿Las papeleras se encuentran limpias?', $siNoNa, ['No' => 'Papeleras sucias']),
            $p('limpieza', '¿El sanitario presenta malos olores?', ['No', 'Sí'], ['Sí' => 'Malos olores']),
            $p('limpieza', '¿Se realizó la sanitización correspondiente?', ['Sí', 'No', 'No se pudo verificar'],
                ['No' => 'Sanitización no realizada']),

            $p('abastecimiento', '¿Hay papel higiénico disponible en los cubículos?', $papel,
                $para(['En algunos', 'En ninguno'], 'Falta de papel higiénico')),
            $p('abastecimiento', '¿Hay papel para secarse las manos?', $siNoNa, ['No' => 'Falta de papel de manos']),
            $p('abastecimiento', '¿Hay jabón antibacterial disponible?', $siNoNa, ['No' => 'Falta de jabón antibacterial']),
            $p('abastecimiento', '¿Hay gel antibacterial disponible?', $siNoNa, ['No' => 'Falta de gel antibacterial']),

            $p('mantenimiento', '¿Los inodoros funcionan correctamente?', $grupo4, $para($parcial, 'Inodoros fuera de servicio')),
            $p('mantenimiento', '¿Los mingitorios funcionan correctamente?', $grupo4, $para($parcial, 'Mingitorios fuera de servicio')),
            $p('mantenimiento', '¿Se observan obstrucciones en inodoros, mingitorios o desagües?', $siNo,
                ['Sí' => 'Obstrucción en inodoros, mingitorios o desagües']),
            $p('mantenimiento', '¿Hay suministro de agua en los lavabos?', $agua,
                $para(['En algunos', 'En ninguno'], 'Falta de suministro de agua')),
            $p('mantenimiento', '¿La iluminación del sanitario funciona correctamente?', $siNo, ['No' => 'Iluminación deficiente']),
        ];
    }

    private function textoControl(): string
    {
        return '¿Encontraste algún otro daño que requiera atención especial?';
    }

    /** @return array<int, array{0:string,1:array<int, array{0:string,1:string}>}> categoría => [[tipo de daño, prioridad]] */
    private function definicionDanos(): array
    {
        return [
            ['Papeleras', [
                ['Papelera de papel higiénico rota', 'normal'],
                ['Falta de papelera de papel higiénico', 'baja'],
                ['Papelera de papel de manos rota', 'normal'],
                ['Falta de papelera de papel de manos', 'baja'],
            ]],
            ['Puertas y divisiones', [
                ['Puerta de acceso dañada', 'alta'],
                ['Puerta de cubículo dañada', 'alta'],
                ['Cerrojo o cerradura dañada', 'alta'],
                ['Mampara dañada', 'normal'],
            ]],
            ['Espejos', [
                ['Espejo roto', 'alta'],
                ['Espejo desprendido', 'alta'],
            ]],
            ['Dispensadores', [
                ['Dispensador de jabón dañado', 'normal'],
                ['Dispensador de papel higiénico dañado', 'normal'],
                ['Dispensador de papel de manos dañado', 'normal'],
                ['Dispensador de gel antibacterial dañado', 'normal'],
            ]],
            ['Fugas de agua', [
                ['Fuga de agua en inodoro', 'alta'],
                ['Fuga de agua en mingitorio', 'alta'],
                ['Fuga de agua en lavamanos', 'alta'],
                ['Fuga de agua en tubería', 'alta'],
            ]],
            ['Instalaciones hidráulicas', [
                ['Llave de agua dañada', 'alta'],
                ['Lavabo dañado', 'alta'],
                ['Mecanismo de descarga dañado', 'alta'],
            ]],
            ['Iluminación', [
                ['Luminaria fundida', 'normal'],
                ['Luminaria dañada', 'alta'],
            ]],
            ['Infraestructura', [
                ['Piso dañado', 'alta'],
                ['Pared dañada', 'normal'],
                ['Techo dañado', 'alta'],
            ]],
            ['Otros', [
                ['Otro daño no contemplado', 'normal'],
            ]],
        ];
    }

    /**
     * Tipos de daño existentes con el mismo significado (nombre normalizado => equivalentes normalizados).
     * Los tipos genéricos que ahora se dividen (p. ej. «Papelera rota», «Puerta rota», «Fuga de agua»,
     * «Llave o lavabo dañado») y las variantes con otro matiz («roto» frente a «dañado») no son equivalentes:
     * se conservan como registros históricos inactivos.
     */
    private function equivalenciasDanos(): array
    {
        return [
            'otro dano no contemplado' => ['otro dano'],
        ];
    }

    // ===== ejecución =====

    private function exigirEsquema(): void
    {
        $requisitos = [
            'secciones_verificacion' => ['id_seccion', 'clave'],
            'preguntas_verificacion' => ['id_pregunta', 'pregunta', 'id_seccion', 'clave_funcion', 'opciones_json',
                'respuestas_reporte_json', 'respuestas_especial_json', 'orden', 'obligatoria', 'estado', 'categoria'],
            'tipos_reporte' => ['id_tipo_reporte', 'nombre', 'categoria', 'prioridad', 'estado', 'area_responsable'],
            'categorias_dano' => ['id_categoria_dano', 'nombre', 'orden', 'estado'],
            'tipos_dano' => ['id_tipo_dano', 'nombre', 'prioridad_default', 'estado', 'id_tipo_reporte', 'id_categoria_dano', 'orden'],
            'reportes' => ['id_tipo_reporte', 'prioridad'],
        ];
        foreach ($requisitos as $tabla => $columnas) {
            $schema = $this->db->getTableSchema('{{%' . $tabla . '}}', true);
            if ($schema === null) {
                throw new \RuntimeException("Falta la tabla $tabla: aplica antes las migraciones m261130_*.");
            }
            foreach ($columnas as $columna) {
                if ($schema->getColumn($columna) === null) {
                    throw new \RuntimeException("Falta la columna $tabla.$columna: aplica antes las migraciones m261130_*.");
                }
            }
        }
    }

    /** @return array<string, int> */
    private function cargarSecciones(): array
    {
        $secciones = [];
        foreach ((new Query())->select(['id_seccion', 'clave'])->from('{{%secciones_verificacion}}')->all($this->db) as $s) {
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
            $ids[$nombre] = $this->obtenerTipoReporte($existentes, $nombre, $area, $prioridad, $categoria, $alias, true);
        }

        return $ids;
    }

    /**
     * Reutiliza un tipo de reporte equivalente que ya pertenezca al área indicada (nunca cambia el área de un
     * tipo existente) o crea uno nuevo. Si se ajusta la prioridad de un tipo reutilizado, antes se fija la
     * prioridad anterior en sus reportes que no tengan una propia.
     *
     * @param string[] $alias nombres normalizados equivalentes
     */
    private function obtenerTipoReporte(array &$existentes, string $nombre, string $area, string $prioridad, string $categoria, array $alias, bool $ajustarPrioridad): int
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
            if ($ajustarPrioridad && $fila['prioridad'] !== $prioridad) {
                if (!empty($fila['prioridad'])) {
                    $this->db->createCommand(
                        "UPDATE {{%reportes}} SET prioridad = :p WHERE id_tipo_reporte = :id AND (prioridad IS NULL OR prioridad = '')",
                        [':p' => $fila['prioridad'], ':id' => $id]
                    )->execute();
                }
                $cambios['prioridad'] = $prioridad;
            }
            if ($cambios !== []) {
                $this->db->createCommand()->update('{{%tipos_reporte}}', $cambios, ['id_tipo_reporte' => $id])->execute();
                $existentes[$i] = $cambios + $fila;
            }
            $this->resumen['tipos_reporte_reutilizados']++;

            return $id;
        }

        $nombreFinal = $nombre;
        if ($this->nombreTipoReporteUnico() && $this->existeNombreTipoReporte($existentes, $claves[0])) {
            $nombreFinal = $nombre . ' · ' . self::ETIQUETAS_AREA[$area];
        }
        $id = $this->insertar('tipos_reporte', [
            'nombre' => $nombreFinal,
            'categoria' => $categoria,
            'prioridad' => $prioridad,
            'estado' => 1,
            'area_responsable' => $area,
        ]);
        $existentes[] = ['id_tipo_reporte' => $id, 'nombre' => $nombreFinal, 'categoria' => $categoria,
            'prioridad' => $prioridad, 'estado' => 1, 'area_responsable' => $area];
        $this->resumen['tipos_reporte_nuevos']++;

        return $id;
    }

    private function nombreTipoReporteUnico(): bool
    {
        $tabla = $this->db->getTableSchema('{{%tipos_reporte}}', true);
        foreach ($this->db->getSchema()->findUniqueIndexes($tabla) as $columnas) {
            if ($columnas === ['nombre']) {
                return true;
            }
        }

        return false;
    }

    private function existeNombreTipoReporte(array $existentes, string $clave): bool
    {
        foreach ($existentes as $fila) {
            if ($this->normalizar((string) $fila['nombre']) === $clave) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, int> $secciones
     * @param array<string, int> $tipos
     */
    private function configurarPreguntas(array $secciones, array $tipos): void
    {
        $control = (new Query())->from('{{%preguntas_verificacion}}')->where(['clave_funcion' => self::CLAVE_CONTROL])->one($this->db);
        if ($control === false) {
            throw new \RuntimeException('No existe la pregunta de control (' . self::CLAVE_CONTROL . ').');
        }

        $existentes = (new Query())->from('{{%preguntas_verificacion}}')
            ->where(['or', ['clave_funcion' => null], ['<>', 'clave_funcion', self::CLAVE_CONTROL]])
            ->orderBy(['estado' => SORT_DESC, 'id_pregunta' => SORT_ASC])->all($this->db);
        $usadas = [(int) $control['id_pregunta']];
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
                'pregunta' => $def['pregunta'],
                'categoria' => $def['seccion'],
                'id_seccion' => $secciones[$def['seccion']],
                'opciones_json' => json_encode((object) $mapa, JSON_UNESCAPED_UNICODE),
                'respuestas_reporte_json' => $disparadores === [] ? '[]' : json_encode((object) $disparadores, JSON_UNESCAPED_UNICODE),
                'respuestas_especial_json' => null,
                'orden' => $orden,
                'obligatoria' => 1,
                'estado' => 1,
            ];
            if ($previa !== null) {
                $this->db->createCommand()->update('{{%preguntas_verificacion}}', $datos, ['id_pregunta' => $previa['id']])->execute();
                $usadas[] = $previa['id'];
                $this->resumen['preguntas_reutilizadas']++;
            } else {
                $usadas[] = $this->insertar('preguntas_verificacion', $datos);
                $this->resumen['preguntas_nuevas']++;
            }
        }

        $this->configurarControl($control, $secciones['mantenimiento'], ++$orden);

        $this->resumen['preguntas_desactivadas'] = (int) $this->db->createCommand()->update(
            '{{%preguntas_verificacion}}',
            ['estado' => 0],
            ['and', ['estado' => 1], ['not in', 'id_pregunta', $usadas]]
        )->execute();
    }

    /** La pregunta de control conserva su id, su clave funcional y las claves de sus opciones. */
    private function configurarControl(array $control, int $idSeccion, int $orden): void
    {
        $opciones = json_decode((string) $control['opciones_json'], true);
        $opciones = is_array($opciones) ? $opciones : [];
        $claveSi = $claveNo = null;
        foreach ($opciones as $clave => $texto) {
            $n = $this->normalizar((string) $texto);
            if ($n === 'si') {
                $claveSi = (string) $clave;
            } elseif ($n === 'no') {
                $claveNo = (string) $clave;
            }
        }
        if ($claveSi === null) {
            throw new \RuntimeException('La pregunta de control no tiene una opción «Sí» identificable.');
        }
        if ($claveNo === null) {
            $numericas = array_filter(array_keys($opciones), 'is_numeric');
            $claveNo = (string) ($numericas === [] ? 1 : max($numericas) + 1);
        }

        // el cuestionario especial solo se activa con «Sí»; ninguna otra pregunta lo requiere
        $this->db->createCommand()->update('{{%preguntas_verificacion}}', [
            'pregunta' => $this->textoControl(),
            'categoria' => 'mantenimiento',
            'id_seccion' => $idSeccion,
            'opciones_json' => json_encode((object) [$claveSi => 'Sí', $claveNo => 'No'], JSON_UNESCAPED_UNICODE),
            'respuestas_reporte_json' => '[]',
            'respuestas_especial_json' => json_encode([$claveSi]),
            'orden' => $orden,
            'obligatoria' => 1,
            'estado' => 1,
        ], ['id_pregunta' => (int) $control['id_pregunta']])->execute();
        $this->resumen['preguntas_reutilizadas']++;
    }

    /**
     * Una pregunta existente se reutiliza solo si su texto equivale y todas sus opciones anteriores siguen
     * existiendo con el mismo texto (así el significado de las respuestas históricas no cambia).
     *
     * @param array<int, array<string, mixed>> $existentes
     * @param string[] $opcionesNuevas
     * @param int[] $usadas
     * @return array{id:int,opciones:array<string,string>}|null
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
     * Conserva las claves de las opciones existentes con el mismo texto y asigna claves nuevas a las demás.
     *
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

    private function configurarDanos(): void
    {
        $categoriasExistentes = (new Query())->from('{{%categorias_dano}}')
            ->orderBy(['estado' => SORT_DESC, 'id_categoria_dano' => SORT_ASC])->all($this->db);
        $tiposExistentes = (new Query())->from('{{%tipos_dano}}')
            ->orderBy(['estado' => SORT_DESC, 'id_tipo_dano' => SORT_ASC])->all($this->db);
        $reportesExistentes = (new Query())->from('{{%tipos_reporte}}')->all($this->db);
        $equivalencias = $this->equivalenciasDanos();
        $ordenCategoria = 0;
        $ordenTipo = 0;

        foreach ($this->definicionDanos() as [$nombreCategoria, $tipos]) {
            $idCategoria = $this->obtenerCategoria($categoriasExistentes, $nombreCategoria, ++$ordenCategoria);
            $this->idsCategorias[] = $idCategoria;

            foreach ($tipos as [$nombre, $prioridad]) {
                $ordenTipo++;
                $claves = array_merge([$this->normalizar($nombre)], $equivalencias[$this->normalizar($nombre)] ?? []);
                $previo = null;
                foreach ($tiposExistentes as $fila) {
                    if (!in_array((int) $fila['id_tipo_dano'], $this->idsDanos, true)
                        && in_array($this->normalizar((string) $fila['nombre']), $claves, true)) {
                        $previo = $fila;
                        break;
                    }
                }

                if ($previo !== null) {
                    $idTipo = (int) $previo['id_tipo_dano'];
                    $this->db->createCommand()->update('{{%tipos_dano}}', [
                        'nombre' => $nombre,
                        'id_tipo_reporte' => $this->tipoReporteDelDano($previo, $nombre, $reportesExistentes),
                        'id_categoria_dano' => $idCategoria,
                        'orden' => $ordenTipo,
                        'estado' => 1,
                        'prioridad_default' => $prioridad,
                    ], ['id_tipo_dano' => $idTipo])->execute();
                    $this->resumen['danos_reutilizados']++;
                } else {
                    $idTipo = $this->insertar('tipos_dano', [
                        'nombre' => $nombre,
                        'descripcion' => null,
                        'prioridad_default' => $prioridad,
                        'estado' => 1,
                        'id_tipo_reporte' => $this->obtenerTipoReporte($reportesExistentes, $nombre, self::RECURSOS, $prioridad, 'mantenimiento', [], false),
                        'id_categoria_dano' => $idCategoria,
                        'orden' => $ordenTipo,
                    ]);
                    $this->resumen['danos_nuevos']++;
                }
                $this->idsDanos[] = $idTipo;
            }
        }

        $this->resumen['danos_desactivados'] = (int) $this->db->createCommand()->update(
            '{{%tipos_dano}}',
            ['estado' => 0],
            ['and', ['estado' => 1], ['not in', 'id_tipo_dano', $this->idsDanos]]
        )->execute();
    }

    /**
     * Conserva el tipo de reporte actual de un daño reutilizado si ya es de Recursos Materiales; si no, crea o
     * reutiliza uno equivalente de ese área (el tipo anterior y su área no se modifican).
     */
    private function tipoReporteDelDano(array $dano, string $nombre, array &$reportesExistentes): int
    {
        if (!empty($dano['id_tipo_reporte'])) {
            foreach ($reportesExistentes as $fila) {
                if ((int) $fila['id_tipo_reporte'] === (int) $dano['id_tipo_reporte'] && $fila['area_responsable'] === self::RECURSOS) {
                    if ((int) $fila['estado'] !== 1) {
                        $this->db->createCommand()->update('{{%tipos_reporte}}', ['estado' => 1], ['id_tipo_reporte' => (int) $fila['id_tipo_reporte']])->execute();
                    }

                    return (int) $fila['id_tipo_reporte'];
                }
            }
        }

        return $this->obtenerTipoReporte($reportesExistentes, $nombre, self::RECURSOS, (string) $dano['prioridad_default'], 'mantenimiento', [], false);
    }

    private function obtenerCategoria(array &$existentes, string $nombre, int $orden): int
    {
        $clave = $this->normalizar($nombre);
        foreach ($existentes as $fila) {
            if ($this->normalizar((string) $fila['nombre']) === $clave) {
                $id = (int) $fila['id_categoria_dano'];
                $this->db->createCommand()->update('{{%categorias_dano}}', ['orden' => $orden, 'estado' => 1], ['id_categoria_dano' => $id])->execute();
                $this->resumen['categorias_reutilizadas']++;

                return $id;
            }
        }
        $id = $this->insertar('categorias_dano', ['nombre' => $nombre, 'descripcion' => null, 'orden' => $orden, 'estado' => 1]);
        $existentes[] = ['id_categoria_dano' => $id, 'nombre' => $nombre];
        $this->resumen['categorias_nuevas']++;

        return $id;
    }

    /** @param array<string, int> $tipos */
    private function validar(array $tipos): void
    {
        $db = $this->db;
        $activas = (int) (new Query())->from('{{%preguntas_verificacion}}')->where(['estado' => 1])->count('*', $db);
        if ($activas !== 24) {
            throw new \RuntimeException("Se esperaban 24 preguntas activas y hay $activas.");
        }
        $controles = (int) (new Query())->from('{{%preguntas_verificacion}}')->where(['clave_funcion' => self::CLAVE_CONTROL, 'estado' => 1])->count('*', $db);
        if ($controles !== 1) {
            throw new \RuntimeException('Debe existir una sola pregunta de control activa.');
        }
        $maxNormal = (int) (new Query())->from('{{%preguntas_verificacion}}')->where(['estado' => 1])
            ->andWhere(['or', ['clave_funcion' => null], ['<>', 'clave_funcion', self::CLAVE_CONTROL]])->max('orden', $db);
        $ordenControl = (int) (new Query())->select('orden')->from('{{%preguntas_verificacion}}')->where(['clave_funcion' => self::CLAVE_CONTROL])->scalar($db);
        if ($ordenControl <= $maxNormal) {
            throw new \RuntimeException('La pregunta de control debe quedar al final.');
        }
        if ((int) (new Query())->from('{{%preguntas_verificacion}}')->where(['estado' => 1, 'id_seccion' => null])->count('*', $db) > 0) {
            throw new \RuntimeException('Hay preguntas activas sin sección.');
        }

        $esperado = [];
        foreach ($this->definicionTiposReporte() as $nombre => [$area, $prioridad]) {
            $esperado[$tipos[$nombre]] = [$area, $prioridad];
        }
        foreach ((new Query())->from('{{%preguntas_verificacion}}')->where(['estado' => 1])->all($db) as $p) {
            $opciones = json_decode((string) $p['opciones_json'], true);
            $triggers = json_decode((string) $p['respuestas_reporte_json'], true);
            $especiales = $p['respuestas_especial_json'] === null ? [] : json_decode((string) $p['respuestas_especial_json'], true);
            if (!is_array($opciones) || !is_array($triggers) || !is_array($especiales)) {
                throw new \RuntimeException("JSON inválido en la pregunta #{$p['id_pregunta']}.");
            }
            foreach ($opciones as $texto) {
                $n = $this->normalizar((string) $texto);
                if ($n === 'no aplica' || $n === 'no se pudo verificar') {
                    $clave = (string) array_search($texto, $opciones, true);
                    if (array_key_exists($clave, $triggers) || in_array($clave, array_map('strval', $especiales), true)) {
                        throw new \RuntimeException("«$texto» no debe generar reportes (pregunta #{$p['id_pregunta']}).");
                    }
                }
            }
            if ($p['clave_funcion'] !== self::CLAVE_CONTROL && $especiales !== []) {
                throw new \RuntimeException("La pregunta #{$p['id_pregunta']} no debe activar el cuestionario especial.");
            }
            foreach ($triggers as $clave => $lista) {
                if (!array_key_exists((string) $clave, $opciones)) {
                    throw new \RuntimeException("Disparador con opción inexistente en la pregunta #{$p['id_pregunta']}.");
                }
                foreach ((array) $lista as $ref) {
                    $tipo = is_int($ref) ? (new Query())->from('{{%tipos_reporte}}')->where(['id_tipo_reporte' => $ref, 'estado' => 1])->one($db) : false;
                    if ($tipo === false) {
                        throw new \RuntimeException("Disparador inválido en la pregunta #{$p['id_pregunta']}.");
                    }
                    if (!in_array($tipo['area_responsable'], self::AREAS, true) || !in_array($tipo['prioridad'], self::PRIORIDADES, true)) {
                        throw new \RuntimeException("Valores no admitidos en el tipo de reporte #{$ref}.");
                    }
                    if (isset($esperado[$ref]) && $tipo['area_responsable'] !== $esperado[$ref][0]) {
                        throw new \RuntimeException("Área inconsistente en el tipo de reporte #{$ref}.");
                    }
                }
            }
        }

        foreach ($this->idsCategorias as $id) {
            if (!(new Query())->from('{{%categorias_dano}}')->where(['id_categoria_dano' => $id, 'estado' => 1])->exists($db)) {
                throw new \RuntimeException('Falta una categoría de daños activa.');
            }
        }
        if (count($this->idsCategorias) !== 9 || count(array_unique($this->idsCategorias)) !== 9) {
            throw new \RuntimeException('Se esperaban 9 categorías de daños distintas.');
        }
        $danos = (int) (new Query())->from('{{%tipos_dano}}')->where(['estado' => 1])->count('*', $db);
        if ($danos !== 27 || count(array_unique($this->idsDanos)) !== 27) {
            throw new \RuntimeException("Se esperaban 27 tipos de daño activos y hay $danos.");
        }
        foreach ((new Query())->from('{{%tipos_dano}}')->where(['estado' => 1])->all($db) as $d) {
            if (!in_array($d['prioridad_default'], self::PRIORIDADES, true) || !in_array((int) $d['id_categoria_dano'], $this->idsCategorias, true)) {
                throw new \RuntimeException("Configuración inválida en el tipo de daño #{$d['id_tipo_dano']}.");
            }
            $area = (new Query())->select('area_responsable')->from('{{%tipos_reporte}}')->where(['id_tipo_reporte' => $d['id_tipo_reporte'], 'estado' => 1])->scalar($db);
            if ($area !== self::RECURSOS) {
                throw new \RuntimeException("El tipo de daño #{$d['id_tipo_dano']} no tiene un tipo de reporte activo de Recursos Materiales.");
            }
        }
    }

    // ===== utilidades =====

    private function normalizar(string $texto): string
    {
        $texto = mb_strtolower(trim($texto), 'UTF-8');
        $texto = strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $texto));
    }

    /** Inserta una fila y falla de forma explícita si la tabla exige columnas que esta configuración no conoce. */
    private function insertar(string $tabla, array $datos): int
    {
        $schema = $this->db->getTableSchema('{{%' . $tabla . '}}', true);
        foreach ($schema->columns as $columna) {
            if (array_key_exists($columna->name, $datos) || $columna->autoIncrement || $columna->allowNull || $columna->defaultValue !== null) {
                continue;
            }
            throw new \RuntimeException("La tabla $tabla exige un valor para {$columna->name}.");
        }
        $this->db->createCommand()->insert('{{%' . $tabla . '}}', $datos)->execute();

        return (int) $this->db->getLastInsertID();
    }
}
